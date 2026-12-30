<?php
declare(strict_types=1);
namespace CoproFinance;

/** Créations uniquement, sur liste blanche. Aucun changement de statut de l’exercice ou de partage. */
final class McpDrafts {
    private const LEGACY=['action','assembly','question'];
    public const FINANCE=['expense','budget'];
    public const KINDS=['creer_action'=>'action','creer_point_ag'=>'assembly','creer_question'=>'question',
        'creer_contrat'=>'contract','creer_travaux'=>'work','creer_economie'=>'saving',
        'ajouter_depenses'=>'expense','ajouter_budgets'=>'budget',McpWorks::ADD=>'expense',McpActionImport::ADD=>'action'];

    public static function requiresProof(string $tool): bool {
        return $tool===McpWorks::ADD || $tool===McpActionImport::ADD;
    }

    /** Les anciennes clés conservent leurs créations et ne gagnent pas la lecture des synthèses. */
    public static function modes(array $policy): array {
        if (isset($policy['featureModes'])) return $policy['featureModes'];
        if (!in_array($policy['mode']??null,['direct','propose'],true)) return [];
        return array_fill_keys($policy['creations']??self::LEGACY,$policy['mode']);
    }

    public static function permissions(array $policy): array {
        return array_keys(array_filter(self::modes($policy),static fn($mode)=>in_array($mode,['direct','propose'],true)));
    }

    public static function pending(Portal $portal,array $names): array {
        $portal->user->administrator();
        $rows=$portal->s->all("SELECT r.id,r.exercise,r.kind,r.payload,r.created,r.admin
            FROM mcp_draft_requests r JOIN mcp_read_access g ON g.admin=r.admin JOIN exercises e ON e.id=r.exercise
            WHERE r.state='pending' AND g.expires>? AND e.state<>'Archivé' ORDER BY r.created,r.id", [time()]);
        $items=[];
        foreach ($rows as $row) {
            $row['member']=$names[$row['admin']]??($row['admin']===$portal->user->id?$portal->user->name:I18n::t('Administrateur'));
            $row['data']=decode($row['payload']);
            // Traduire le titre généré pour l’affichage uniquement. Le lot signé reste inchangé.
            if (in_array($row['kind'],self::FINANCE,true) && isset($row['data']['lines'])) {
                $n=count($row['data']['lines']);
                $row['data']['title']=I18n::t($row['kind']==='budget'?'Budget':'Dépenses').' · '.
                    str_replace('{count}',(string)$n,I18n::t($n===1?'{count} ligne':'{count} lignes'));
            }
            unset($row['admin'],$row['payload']);
            $items[]=$row;
        }
        return $items;
    }

    /** À vérifier dans la même transaction que l'enregistrement, y compris au moment de la décision. */
    private static function allowed(Store $s,array $ctx,string $year,string $kind): string {
        $mode=self::modes($ctx)[$kind]??null;
        ensure(in_array($mode,['direct','propose'],true) && in_array($kind,self::KINDS,true)
            && in_array($year,array_column($ctx['scope'],'id'),true),'Création non autorisée.',403);
        $exercise=$s->year($year);
        ensure($exercise['state']==='Brouillon','Seul un exercice en brouillon accepte les créations par un assistant.',409);
        if (in_array($kind,self::FINANCE,true)) ensure($ctx['kpi'] && $ctx['documents'],'Autorisez les KPI et les PDF.',403);
        else Modules::check($s,$kind);
        if (in_array($kind,['expense','budget','work'],true))
            ensure($exercise['actual_status']!=='Approuvé','Le réalisé a déjà été approuvé.',409);
        if ($kind==='action') ensure(!ActionShare::indicator($s,$year,true),
            'Le tableau est partagé. Les actions de l’assistant restent bloquées tant que ce partage est actif.',409);
        return $mode;
    }

    private static function fields(Store $s,array $ctx,string $year,string $kind,array $args,bool $preview,?string $work): array {
        if (in_array($kind,self::FINANCE,true)) return McpEntries::prepare($s,$ctx,$year,$kind,$args,$preview,$work);
        $map=match ($kind) {
            'action'=>['description'=>'description','echeance'=>'due','priorite'=>'priority'],
            'assembly'=>['proposition'=>'proposal','date'=>'date'],
            'question'=>['poste'=>'category','constat'=>'finding','question'=>'question','priorite'=>'priority'],
            'contract'=>['prestataire'=>'supplier','debut'=>'start','fin'=>'end','renouvellement'=>'renewal','preavis'=>'notice','echeance'=>'due'],
            'work'=>['decision'=>'decision','date'=>'date','datePrevue'=>'plannedDate','budgetVoteCentimes'=>'amount'],
            'saving'=>['periode'=>'period','reference'=>'baseline','methode'=>'method','gainCentimes'=>'amount'],
        };
        ensure(!array_diff(array_keys($args),['exercice','requete','titre','document','page',...array_keys($map)]),'Champ non pris en charge.');
        $data=['title'=>trim(plain($args['titre']??null,500))];
        if (array_key_exists('document',$args) || array_key_exists('page',$args)) {
            $source=McpDocuments::source($s,$ctx,$year,$args['document']??null);
            $data+=McpDocuments::link($source,$args['page']??null);
        }
        foreach ($map as $key=>$target) {
            if (!array_key_exists($key,$args)) continue;
            $data[$target]=$target==='amount'?McpEntries::amount($args[$key]):trim(plain($args[$key],8000));
        }
        if ($kind==='work' && isset($data['amount'])) ensure(isset($data['document']),'Un budget voté doit être justifié par une page du procès-verbal.');
        $data+=match ($kind) {
            'action'=>['status'=>'À faire','priority'=>'Normale'],
            'assembly'=>['share'=>false],
            'question'=>['source'=>'Assistant MCP','share'=>false,'priority'=>'Normale'],
            'contract'=>[],
            'work'=>['status'=>isset($data['amount'])?'Voté':'À étudier','source'=>'Assistant MCP','share'=>false],
            'saving'=>['status'=>'Estimé','source'=>'Assistant MCP','share'=>false],
        };
        return Records::validate($s,$year,$kind,$data,true);
    }

    private static function create(Portal $portal,string $year,string $kind,array $data): void {
        $exercise=$portal->s->year($year);
        foreach ($data['lines']??[$data] as $entry) {
            if (in_array($kind,self::FINANCE,true)) McpEntries::checkDate($exercise,$entry['date']);
            // Records attend des euros à la saisie. Les propositions et les outils utilisent des centimes.
            if (isset($entry['amount'])) $entry['amount']=number_format($entry['amount']/100,2,'.','');
            $record=Records::save($portal,$year,['kind'=>$kind,'rev'=>0,'data'=>$entry]);
            $portal->s->audit($year,$portal->user,'création MCP '.$kind,$record['id']);
        }
    }

    public static function submit(Store $s,array $ctx,string $tool,array $args,bool $preview=false): array {
        $year=plain($args['exercice']??null,9);
        $key=plain($args['requete']??null,80);
        ensure(preg_match('/\A[a-zA-Z0-9_-]{8,80}\z/',$key)===1,'Identifiant de requête invalide.');
        $kind=self::KINDS[$tool]??throw new Problem(422,'Outil inconnu.');
        $mode=self::allowed($s,$ctx,$year,$kind);
        $revision=$s->year($year)['rev'];
        if (array_key_exists('revisionAttendue',$args)) ensure(is_int($args['revisionAttendue']),'Révision numérique requise.');
        $expected=$args['revisionAttendue']??null;
        unset($args['revisionAttendue']);
        $work=null;
        if ($tool===McpWorks::ADD) {
            $work=McpWorks::resolve($s,$ctx,$year,$args['chantier']??null);
            unset($args['chantier']);
        }
        $import=$tool===McpActionImport::ADD;
        if ($import) ensure(($ctx['featureModes']['action']??null)==='direct','Import direct des actions non autorisé.',403);
        $signed=self::requiresProof($tool);
        if ($signed && !$preview) {
            $proof=$args['preuveSimulation']??null;
            ensure(is_string($proof) && $expected!==null,'Reprenez revisionAttendue et preuveSimulation de verifier_ajout.');
            unset($args['preuveSimulation']);
        }
        $data=$import?McpActionImport::prepare($s,$year,$args):self::fields($s,$ctx,$year,$kind,$args,$preview,$work);
        $extended=$signed || ($kind==='expense' && array_intersect(['Provision','Régularisation'],array_column($data['lines'],'type')));
        ensure(!$extended || $preview || $expected!==null,'Simulez le lot avec verifier_ajout et indiquez revisionAttendue.');
        $request=hash('sha256',encode([$ctx['grant'],$key]));
        $fingerprint=hash('sha256',encode([$year,$kind,$data]));
        if ($signed) {
            // La simulation est en lecture seule. La preuve lie le lot validé (chantier et pages compris)
            // à la demande et à la révision, sans enregistrer de réservation ni divulguer l’accès interne.
            $signature=hash_hmac('sha256',encode(['mcp:simulation:v1',$tool,$request,$fingerprint,$expected??$revision]),$ctx['grant']);
            ensure($preview || hash_equals($signature,$proof),'Simulation différente. Relancez verifier_ajout.',409);
        }
        $previous=$s->one('SELECT fingerprint,state FROM mcp_draft_requests WHERE request_key=?',[$request]);
        if ($previous) {
            ensure(hash_equals($previous['fingerprint'],$fingerprint),'Identifiant de demande déjà utilisé pour une autre opération.',409);
            if (!$preview) return ['exercice'=>$year,'mode'=>$mode,'etat'=>$previous['state'],'dejaRecue'=>true];
        }
        $u=$ctx['user'];
        ensure($expected===null || $revision===$expected,'Le brouillon a changé. Vérifiez à nouveau la saisie.',409);
        $same=$s->one("SELECT state FROM mcp_draft_requests WHERE admin=? AND fingerprint=? AND state IN ('pending','applied')",
            [$u->id,$fingerprint]);
        $direct=$mode==='direct';
        if ($preview || $extended || (!$direct && Records::uniqueKey($kind,$data['lines'][0]??$data)!==null)) {
            $check=McpChecks::compare($s,$ctx,$year,$kind,$data);
            if (!$preview) ensure(!$check['doublonsBloquants'],'Une ligne existe déjà ou figure dans vos propositions en attente. Vérifiez le lot.',409);
        }
        if ($preview) {
            $receivable=!$previous && !$same && !$check['doublonsBloquants'];
            return ['exercice'=>$year,'simulation'=>true,'revisionAttendue'=>$revision,'mode'=>$mode,
                'demandeExistante'=>$previous['state']??$same['state']??null,
                'recevable'=>$receivable,
                'limite'=>$import
                    ? I18n::t('Titres comparés dans ce lot et parmi les actions et propositions du compte. Vérifiez les cartes des autres membres dans le portail.')
                    : I18n::t('Les doublons suivent les règles de saisie. Les ressemblances couvrent le lot, les fiches du compte et les charges du même PDF si le détail est autorisé. Vérifier les résultats avant tout ajout.')]
                +($signed && $receivable?['preuveSimulation'=>$signature]:[])+$check;
        }
        ensure(!$same,'Cette demande identique existe déjà.',409);
        $id=identifier();
        $state=$direct?'applied':'pending';
        $s->run('INSERT INTO mcp_draft_requests(id,admin,exercise,request_key,fingerprint,state,kind,payload,created)
            VALUES(?,?,?,?,?,?,?,?,?)',[$id,$u->id,$year,$request,$fingerprint,$state,$kind,$direct?'{}':encode($data),now()]);
        if ($direct) self::create(new Portal($s,$u),$year,$kind,$data);
        else $s->audit($year,$u,'proposition MCP '.$kind,$id);
        return ['exercice'=>$year,'mode'=>$mode,'etat'=>$state,'dejaRecue'=>false,'nombre'=>count($data['lines']??[$data])];
    }

    public static function decide(Portal $portal,array $config,array $input): array {
        $portal->user->administrator();
        ensure(($input['confirm']??null)===true && is_bool($input['accept']??null)
            && !array_diff(array_keys($input),['id','confirm','accept']),'Confirmez votre décision.');
        $id=plain($input['id']??null,32);
        $s=$portal->s;
        ensure($s->hasTable('mcp_draft_requests'),'Proposition indisponible.',409);
        $r=$s->one("SELECT * FROM mcp_draft_requests WHERE id=? AND state='pending'",[$id]);
        ensure((bool)$r,'Proposition absente ou déjà traitée.',409);
        $year=$r['exercise'];
        $accept=$input['accept'];
        if ($accept) {
            $ctx=McpAccess::forDecision($s,$config,(int)$r['admin']);
            ensure(self::allowed($s,$ctx,$year,$r['kind'])==='propose','Délégation indisponible.',403);
            $data=decode($r['payload']);
            ensure(hash_equals($r['fingerprint'],hash('sha256',encode([$year,$r['kind'],$data]))),'Proposition modifiée.',409);
            McpDocuments::recheck($s,$ctx,$year,$data['lines']??[$data]);
            if ($r['kind']==='expense' && array_column($data['lines'],'transferGroup')) {
                // La décision est une nouvelle transaction. Une autre paire peut avoir été ajoutée depuis la proposition.
                McpChecks::availableTransfers($s,$year,$data['lines']);
            }
            self::create($portal,$year,$r['kind'],$data);
        }
        $s->run("UPDATE mcp_draft_requests SET state=?,payload='{}' WHERE id=?",[$accept?'applied':'rejected',$id]);
        $s->audit($year,$portal->user,$accept?'validation proposition MCP':'refus proposition MCP',$id);
        return McpAccess::settings($portal,$config);
    }
}
