<?php
declare(strict_types=1);
namespace CoproFinance;

final class Mcp {
    private const VALID_FOR=900;
    private const MAX_EXPENSES=1000;

    private static function selection(Store $store): array {
        $row=$store->hasTable('mcp_settings')
            ? $store->one('SELECT enabled,destination,rev FROM mcp_settings WHERE id=1') : null;
        return ['enabled'=>(bool)($row['enabled']??false),'destination'=>$row['destination']??null,'rev'=>$row['rev']??0];
    }

    public static function settings(Portal $portal,array $config): array {
        $portal->user->administrator();
        $settings=self::selection($portal->s);
        $destinations=array_values(McpDestinations::catalog($portal->s,$config));
        $exercises=array_map(static fn($year)=>array_intersect_key($year,['id'=>1,'title'=>1,'state'=>1,'rev'=>1]),$portal->years());
        $local=PHP_SAPI==='cli-server';
        $sandbox=$local && ($config['mcp_sandbox']??false)===true;
        $demoPort=$local?($config['mcp_demo_port']??0):0;
        $demoUrl=$demoPort>0 && $demoPort<=65535?"http://127.0.0.1:$demoPort/?exercise=2040-2041#admin":null;
        return $settings+['destinations'=>$destinations,'exercises'=>$exercises,'sandbox'=>$sandbox,'demoUrl'=>$demoUrl,
            'sandboxUrl'=>$sandbox?McpDestinations::sandboxUrl($config):null];
    }

    public static function testDestination(Portal $portal,array $config,array $input): array {
        $portal->user->administrator();
        $id=plain($input['destination']??null,40);
        $destination=McpDestinations::forRequest($portal->s,$config,$id);
        ensure($destination!==null,'Destination MCP indisponible.',404);
        McpClient::test($destination);
        $portal->s->tx(fn()=>$portal->s->audit('',$portal->user,'test MCP',$id));
        return ['ready'=>true];
    }

    public static function save(Portal $portal,array $config,array $input): array {
        $portal->user->administrator();
        $old=self::selection($portal->s);
        ensure(($input['rev']??null)===$old['rev'],'La configuration a changé. Rouvrez les paramètres.',409);
        $enabled=$input['enabled']??null;
        $destination=$input['destination']??null;
        ensure(is_bool($enabled) && ($destination===null || is_string($destination)),'Configuration MCP invalide.');
        ensure($destination===null || isset(McpDestinations::catalog($portal->s,$config)[$destination]),'Choisissez une destination MCP autorisée.');
        ensure(!$enabled || $destination!==null,'Choisissez une destination avant l’activation.');
        if ($enabled!==$old['enabled'] || $destination!==$old['destination']) {
            if (!$portal->s->one("SELECT 1 FROM schema_migrations WHERE version='010.sql'")) {
                ensure((bool)$portal->s->one("SELECT 1 FROM schema_migrations WHERE version='007.sql'"),
                    'Mettez le schéma à jour avant la configuration du connecteur.',409);
                $portal->s->schema();
            }
            $rev=$old['rev']+1;
            $portal->s->run('INSERT INTO mcp_settings VALUES(1,?,?,?) ON CONFLICT(id) DO UPDATE SET
                enabled=excluded.enabled,destination=excluded.destination,rev=excluded.rev',[(int)$enabled,$destination,$rev]);
            $portal->s->run('DELETE FROM mcp_previews');
            $portal->s->audit('',$portal->user,'configuration MCP',$destination??'',$rev);
        }
        return self::settings($portal,$config);
    }

    public static function preview(Portal $portal,array $config,array $input): array {
        $portal->user->administrator();
        $years=$input['exercises']??null;
        ensure(is_array($years) && array_is_list($years) && count($years)>=1 && count($years)<=5,
            'Choisissez entre un et cinq exercices.');
        $selected=[];
        foreach ($years as $year) {
            ensure(is_string($year) && preg_match('/^\d{4}-\d{4}$/D',$year) && !isset($selected[$year]),'Exercice invalide ou dupliqué.');
            $selected[$year]=true;
        }
        $store=$portal->s;
        [$settings,$destination,$snapshots]=$store->tx(function() use($portal,$config,$input,$years) {
            $settings=self::selection($portal->s);
            ensure(($input['rev']??null)===$settings['rev'],'La configuration a changé. Relancez l’aperçu.',409);
            $destination=$settings['enabled']?McpDestinations::forRequest($portal->s,$config,(string)$settings['destination']):null;
            ensure($settings['enabled'] && $destination!==null,'Le connecteur MCP est désactivé ou sa destination est indisponible.',409);
            $snapshots=[];
            foreach ($years as $year) $snapshots[$year]=self::snapshot($portal,$year);
            return [$settings,$destination,$snapshots];
        },false);
        $outgoing=array_column(array_values($snapshots),'outgoing');
        $count=array_sum(array_map(static fn($year)=>count($year['expenses']),$outgoing));
        ensure($count<=self::MAX_EXPENSES,'La sélection dépasse 1 000 dépenses. Analysez moins d’exercices à la fois.',413);
        $corrections=$count?McpClient::corrections($destination,$outgoing):[];
        $proposals=self::proposals($corrections,$snapshots);
        return $store->tx(function() use($portal,$store,$settings,$snapshots,$proposals) {
            $exercises=array_map(static fn($snapshot)=>$snapshot['rev'],$snapshots);
            self::current($store,$settings['rev'],$exercises);
            $store->run('DELETE FROM mcp_previews WHERE author=? OR expires<=?',[$portal->user->id,time()]);
            $token=null;
            if ($proposals) {
                $token=identifier();
                $diff=array_map(static fn($proposal)=>array_intersect_key($proposal,
                    ['id'=>1,'exercise'=>1,'record'=>1,'rev'=>1,'before'=>1,'after'=>1]),$proposals);
                $store->run('INSERT INTO mcp_previews VALUES(?,?,?,?,?,?)',[$portal->user->id,hash('sha256',$token),
                    time()+self::VALID_FOR,$settings['rev'],encode($exercises),encode($diff)]);
            }
            foreach ($exercises as $year=>$rev) $store->audit($year,$portal->user,'aperçu MCP',$settings['destination'],$rev);
            return ['token'=>$token,'proposals'=>array_map(static fn($proposal)=>array_diff_key($proposal,['record'=>1,'rev'=>1]),$proposals),
                'expiresIn'=>self::VALID_FOR];
        });
    }

    public static function apply(Portal $portal,array $config,array $input): array {
        $portal->user->administrator();
        ensure(($input['confirm']??null)===true,'Confirmez les corrections sélectionnées.');
        $ids=$input['ids']??null;
        $token=plain($input['token']??null,32);
        ensure(preg_match('/^[a-f0-9]{32}$/D',$token) && is_array($ids) && array_is_list($ids) && count($ids)>=1 && count($ids)<=100,
            'Sélection de corrections invalide.');
        $store=$portal->s;
        $settings=self::selection($store);
        ensure($settings['enabled'] && isset(McpDestinations::catalog($store,$config)[$settings['destination']]),
            'Le connecteur MCP est désactivé ou sa destination est indisponible.',409);
        $preview=$store->one('SELECT * FROM mcp_previews WHERE author=? AND token_hash=? AND expires>?',
            [$portal->user->id,hash('sha256',$token),time()]);
        ensure($preview!==null,'Aperçu expiré ou déjà utilisé. Relancez l’analyse.',409);
        self::current($store,$preview['settings_rev'],decode($preview['exercises']));
        $proposals=array_column(decode($preview['proposals']),null,'id');
        $chosen=[];
        foreach ($ids as $id) {
            ensure(is_string($id) && isset($proposals[$id]) && !isset($chosen[$id]),'Correction inconnue ou dupliquée.');
            $chosen[$id]=$proposals[$id];
        }
        $batch=identifier();
        foreach ($chosen as $change) {
            $year=$change['exercise'];
            $id=$change['record'];
            $row=$store->one("SELECT data,rev FROM records WHERE exercise=? AND kind='expense' AND id=? AND deleted=0",[$year,$id]);
            ensure($row && $row['rev']===$change['rev'],'Une dépense a changé. Relisez un nouvel aperçu.',409);
            $data=decode($row['data']);
            ensure($data['category']===$change['before'],'Le poste de la dépense a changé.',409);
            $before=$data;
            $data['category']=$change['after'];
            Records::validate($store,$year,'expense',$data,true);
            // Preserve all stored attributes, including historical source fields.
            $rev=$row['rev']+1;
            $store->run("UPDATE records SET data=?,rev=?,author=?,changed=? WHERE exercise=? AND kind='expense' AND id=?",
                [encode($data),$rev,$portal->user->id,now(),$year,$id]);
            $store->change($year,$portal->user,'expense:'.$id,$before,$data,$rev,$batch);
            $store->audit($year,$portal->user,'correction MCP','expense:'.$id,$rev);
        }
        $store->run('DELETE FROM mcp_previews WHERE author=?',[$portal->user->id]);
        return ['applied'=>count($chosen)];
    }

    private static function current(Store $store,int $settingsRev,array $exercises): void {
        $settings=self::selection($store);
        ensure($settings['enabled'] && $settings['rev']===$settingsRev,'La configuration a changé. Relancez l’aperçu.',409);
        foreach ($exercises as $year=>$revision) {
            $exercise=$store->one('SELECT state,rev FROM exercises WHERE id=?',[$year]);
            ensure($exercise && $exercise['state']==='Brouillon' && $exercise['rev']===$revision,
                'Un exercice a changé. Relisez un nouvel aperçu.',409);
        }
    }

    private static function snapshot(Portal $portal,string $year): array {
        $view=$portal->view($year);
        $exercise=$view['exercise'];
        ensure($exercise['state']==='Brouillon','Seuls les exercices en brouillon peuvent être analysés par le connecteur.',409);
        $restricted=DocumentLibrary::restricted($portal->s,$year);
        $documents=array_column($view['records']['document']??[],'data','id');
        $totals=Finance::totals($view);
        $posts=$labels=[];
        foreach ($totals['byCategory'] as $row) {
            if (!preg_match('/^(\d{3,8})(?=\s|[·-]|$)/u',$row['category'],$match)) continue;
            $code=$match[1];
            if (str_starts_with($code,'671')) continue;
            if (array_key_exists($code,$labels)) {$labels[$code]=null;unset($posts[$code]);continue;}
            $labels[$code]=$row['category'];
            $posts[$code]=['code'=>$code,'budgetCents'=>$row['values'][$totals['referenceIndex']]??null];
        }
        $entries=$expenses=[];
        foreach ($view['records']['expense']??[] as $row) {
            $entry=$row['data'];
            $account=$entry['accountCode']??'';
            if (!preg_match('/^6\d{7}$/D',$account) || str_starts_with($account,'671') ||
                !in_array($entry['type'],['Facture','Avoir'],true) || !in_array($entry['nature']??'Charge',['','Charge'],true) ||
                !empty($entry['work']) || !empty($entry['transferGroup']) || !empty($entry['garageShare']) ||
                !empty($entry['matched']) || !empty($entry['reconciliation']) || self::restricted($entry,$documents,$restricted)) continue;
            if (!preg_match('/^(\d{3,8})(?=\s|[·-]|$)/u',$entry['category'],$match) || !isset($posts[$match[1]])) continue;
            ensure(count($entries)<self::MAX_EXPENSES,'L’exercice dépasse 1 000 dépenses éligibles.',413);
            $id='e'.(count($entries)+1);
            $entries[$id]=$row;
            $expenses[]=['id'=>$id,'accountCode'=>$account,'postCode'=>$match[1]];
        }
        return ['rev'=>$exercise['rev'],'labels'=>$labels,'entries'=>$entries,'outgoing'=>['id'=>$year,
            'start'=>$exercise['start'],'end'=>$exercise['end'],'version'=>$totals['referenceVersion'],
            'posts'=>array_values($posts),'expenses'=>$expenses]];
    }

    private static function restricted(array $entry,array $documents,array $restrictions): bool {
        foreach ([$entry,...($entry['references']??[])] as $ref) {
            $file=$ref['file']??($documents[$ref['document']??'']['file']??'');
            if (isset($restrictions[$file])) return true;
        }
        return false;
    }

    private static function proposals(array $corrections,array $snapshots): array {
        $results=$seen=[];
        foreach ($corrections as $correction) {
            ensure(is_array($correction) && !array_diff(array_keys($correction),['exercise','expense','category','reason']),
                'Le service MCP a proposé une opération hors périmètre.',502);
            $year=$correction['exercise']??null;
            $expense=$correction['expense']??null;
            $category=$correction['category']??null;
            ensure(is_string($year) && is_string($expense) && is_string($category) && !isset($seen[$year][$expense]),
                'Le service MCP a proposé une correction dupliquée ou invalide.',502);
            $row=$snapshots[$year]['entries'][$expense]??null;
            $target=$snapshots[$year]['labels'][$category]??null;
            ensure($row && is_string($target) && $row['data']['category']!==$target && str_starts_with($row['data']['accountCode'],$category),
                'Le service MCP a proposé un poste incompatible avec le compte.',502);
            $reason=$correction['reason']??'';
            ensure(is_string($reason) && strlen($reason)<=600 && !preg_match('/[\x00-\x1f]/',$reason),
                'Le motif de la proposition MCP est invalide.',502);
            $seen[$year][$expense]=true;
            $results[]=['id'=>identifier(),'exercise'=>$year,'record'=>$row['id'],'rev'=>$row['rev'],
                'before'=>$row['data']['category'],'after'=>$target,'reason'=>$reason,'reference'=>$row['data']['reference'],
                'accountCode'=>$row['data']['accountCode'],'date'=>$row['data']['date'],'amountCents'=>$row['data']['amount']];
        }
        return $results;
    }
}
