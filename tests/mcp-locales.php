<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('zend.exception_ignore_args','1');
require_once dirname(__DIR__).'/app/bootstrap.php';

// Aucun appel à une destination MCP. Toutes les autorisations sont créées sur un portail fictif.
(static function(): void {
    $assert=static function(bool $ok,string $why): void {
        if (!$ok) throw new \RuntimeException('MCP '.I18n::code().' · '.$why);
    };
    $tokens=static function(string $value): array {
        $value=preg_replace('/(?<=\d)[\h.,](?=\d{3}\b)/u','',$value);
        preg_match_all('/\b(?:[a-z]+_[a-z_]+|revisionAttendue|preuveSimulation|requete|exercice\.rev|EUR|null(?= =)|[0-9]+)\b/u',$value,$m);
        sort($m[0]);
        return $m[0];
    };
    $catalogue=decode(file_get_contents(dirname(__DIR__).'/app/Locales/mcp.json'));
    foreach ($catalogue as $source=>$translations) {
        $assert(count($translations)===5 && array_is_list($translations),$source);
        foreach (['en','it','es','de','pt'] as $i=>$code) {
            $text=I18n::t($source,$code);
            $assert($text===$translations[$i] && $text!==$source && $tokens($text)===$tokens($source),$source.' · '.$code);
            foreach (['Provision','Régularisation','Ventilation interne'] as $type) {
                if (str_contains($source,$type)) $assert(str_contains($text,$type),$code.' · valeur attendue · '.$type);
            }
        }
    }

    $dir=sys_get_temp_dir().'/cf-mcp-'.identifier();
    $assert(mkdir($dir,0700),'création temporaire');
    $original=I18n::code();
    try {
        $s=new Store($dir,true);
        $s->installSchema();
        $id=LocalAccounts::installAdmin($s,'admin@example.test','Dépenses',identifier());
        $accounts=new LocalAccounts($s);
        $admin=new Portal($s,LocalAccounts::identity($accounts->user($id)));
        Language::install($dir,'de',$id);
        $config=['auth_mode'=>'local','portal'=>'https://portail.example.test','storage'=>$dir];
        $year='2040-2041';
        $empty='2041-2042';
        foreach ([$year,$empty] as $y) {
            $s->tx(fn()=>$admin->create(['id'=>$y,'title'=>'Test','start'=>substr($y,0,4).'-10-01','end'=>substr($y,5).'-09-30']));
        }
        $pdf="%PDF-1.4\n%Document fictif\n%%EOF";
        $path=$dir.'/document.pdf';
        file_put_contents($path,$pdf);
        $doc=['exercise'=>$year,'id'=>'A','file'=>Vault::put($s,$year,'A',$path)];
        $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed) VALUES (?, 'document',?,?,1,?,?)",
            [$year,$doc['id'],encode(['title'=>'Budget','version'=>1,'file'=>$doc['file'],'share'=>false]),$id,now()]);
        $modes=['budget'=>'propose']+array_fill_keys(array_values(McpDrafts::KINDS),'direct');
        $grant=$s->tx(fn()=>McpAccess::issue($admin,$config,['days'=>1,'grant'=>null,'confirm'=>true,'exercises'=>[$year,$empty],
            'kpi'=>true,'documents'=>[$doc],'featureModes'=>$modes,'confirmDirect'=>true,'detail'=>true]));
        $context=fn()=>McpAccess::context($s,$config,'Bearer '.$grant['token'],$accounts);
        $assert(Language::forUser($dir,$context()['user']->id)==='de','langue par défaut du portail');
        $call=static function(string $tool,array $args) use ($s,$context,$assert): array {
            $out=$s->tx(fn()=>McpTools::call($s,$context(),$tool,$args));
            $assert(!$out['isError'] && $out['content'][0]['text']===encode($out['structuredContent']),'réponses cohérentes · '.$tool);
            return $out['structuredContent'];
        };
        I18n::use('fr');
        $yearArgs=['exercice'=>$year];
        $codePdf=$call('lister_pdf',$yearArgs)['documents'][0]['document'];
        $ref=$yearArgs+['document'=>$codePdf];
        $line=['page'=>1,'date'=>'2040-11-10','poste'=>'602 · Électricité','montantCentimes'=>12345];
        $invoice=['type'=>'Facture','fournisseur'=>'Réunion','reference'=>'Test']+$line;
        $call('ajouter_depenses',$ref+['requete'=>'une-facture','lignes'=>[$invoice]]);
        $budget=$ref+['requete'=>'une-proposition','lignes'=>[['version'=>'Initial']+$line]];
        $call('ajouter_budgets',$budget);
        $pending=$s->one('SELECT payload,fingerprint FROM mcp_draft_requests WHERE kind=?',['budget']);
        $sample=$call('lire_postes',$yearArgs);
        $explain=['poste'=>$sample['postes'][0]['poste'],'revision'=>$sample['exercice']['rev']]+$yearArgs;
        $simulation=['outil'=>'importer_actions','arguments'=>$yearArgs+['requete'=>'test-actions',
            'actions'=>[['titre'=>'Dépenses','statut'=>'À faire','priorite'=>'Haute']]]];
        // Le protocole est testé en mémoire. Seules les descriptions et les indications humaines peuvent varier.
        $rpc=new \ReflectionMethod(McpServer::class,'respond');
        $base=null;
        foreach (array_keys(I18n::names()) as $code) {
            Language::save($s,$admin->user,['locale'=>$code]);
            $ctx=$context();
            I18n::use(Language::forUser($dir,$ctx['user']->id));
            $assert(I18n::code()===$code && Language::site($dir)==='de','langue privée');
            $response=fn($method,$args=[])=>$rpc->invoke(null,$s,$ctx,42,$method,(object)$args);
            $init=$response('initialize',['protocolVersion'=>'2025-11-25']);
            $assert($init['result']['protocolVersion']==='2025-11-25' && $init['id']===42 && $init['jsonrpc']==='2.0','protocole');
            $error=$response('unknown')['error'];
            $assert($error===['code'=>-32601,'message'=>I18n::t('Méthode inconnue')],'erreur de protocole');
            $tools=decode(encode($response('tools/list')['result']['tools']));
            $assert(count($tools)===22,'catalogue complet');
            $resource=$s->tx(fn()=>McpTools::call($s,$ctx,'lire_pdf',$ref))['content'][1]['resource'];
            $assert($resource['blob']===base64_encode($pdf) && $resource['uri']==='copro-finance://pdf/'.$codePdf,'PDF et identifiant');
            $proposal=McpDrafts::pending($admin,[])[0];
            $assert($proposal['member']==='Dépenses' && $proposal['data']['title']===I18n::t('Budget').' · '.
                str_replace('{count}','1',I18n::t('{count} ligne')),'titre généré et nom du membre');
            $assert($call('ajouter_budgets',$budget)['dejaRecue'] && $s->one('SELECT payload,fingerprint FROM mcp_draft_requests WHERE kind=?',['budget'])===$pending,
                'idempotence et proposition inchangée');
            $payload=[
                'tools'=>$tools,'instructions'=>$init['result']['instructions'],
                'listing'=>$call('lister_exercices',[]),'pdf'=>$call('lister_pdf',$yearArgs),
                'empty'=>$call('diagnostiquer_exercice',['exercice'=>$empty]),'diagnostic'=>$call('diagnostiquer_exercice',$yearArgs),
                'details'=>$call('expliquer_poste',$explain),'preview'=>$call('verifier_ajout',$simulation),
                'summary'=>decode(encode($call('lire_synthese',$yearArgs+['fonctionnalite'=>'expense']))),
            ];
            $assert($payload['pdf']['documents'][0]['titre']==='Budget' && $payload['details']['lignes'][0]['montant']===12345 &&
                $payload['details']['lignes'][0]['type']==='Facture' && isset($payload['preview']['preuveSimulation']),'données métier');
            $messages=[];
            array_walk_recursive($payload,static function(&$v,$key) use (&$messages) {
                if (is_string($v) && in_array($key,['description','instructions','vue','unite','absence','message','limite'],true)) {
                    $messages[]=$v;
                    $v=null;
                }
            });
            if ($code==='fr') {
                $base=$payload;
                $french=$messages;
            } else {
                $assert($base===$payload && count($messages)===count($french),'schémas, valeurs, autorisations et preuves invariants');
                foreach ($messages as $i=>$text) {
                    $assert($text!==$french[$i] && $tokens($text)===$tokens($french[$i]),'texte non traduit ou identifiant modifié · '.$french[$i]);
                }
            }
        }
        echo 'MCP · '.count($catalogue)." libellés, 6 langues, 22 outils, paramètres, diagnostics et simulations OK\n";
    } finally {
        I18n::use($original);
        unset($s,$admin,$accounts,$call,$context,$response);
        $items=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        unset($items);
        rmdir($dir);
    }
})();
