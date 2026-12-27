<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $base=$root.'/mcp-works';
    mkdir($base,0700);
    $s=new Store($base,true);
    $s->installSchema();
    $accounts=new LocalAccounts($s,true);
    $id=Identity::LOCAL_MIN+1;
    $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',
        [$id,'PRIVE_ADMIN','travaux@example.invalid','administrator','inutilisé']);
    $admin=new Portal($s,LocalAccounts::identity($accounts->user($id)));
    $cfg=['auth_mode'=>'local','portal'=>'https://exemple.invalid'];
    $first='2041-2042';
    $second='2042-2043';
    $outside='2043-2044';
    foreach ([$first,$second,$outside] as $year)
        $admin->create(['id'=>$year,'title'=>'PRIVE_EXERCICE','start'=>substr($year,0,4).'-10-01','end'=>substr($year,5).'-09-30']);
    $upload=static function(string $year,string $name) use($base,$s,$admin): array {
        $path=$base.'/piece.pdf';
        file_put_contents($path,"%PDF-1.4\n%Document fictif $name\n%%EOF");
        $data=['title'=>$name,'category'=>'Essai'];
        $doc=$s->tx(fn()=>Records::save($admin,$year,['kind'=>'document','rev'=>0,'data'=>$data],$path,
            copy:['originalPages'=>[1,2,3],'originalCount'=>3]));
        $file=$s->one('SELECT id FROM files WHERE exercise=? AND document=?',[$year,$doc['id']])['id'];
        return ['exercise'=>$year,'id'=>$doc['id'],'file'=>$file];
    };
    $minutes=$upload($first,'PRIVE_PV');
    $statement=$upload($first,'PRIVE_RELEVE');
    $hidden=$upload($first,'PRIVE_NON_AUTORISE');
    $another=$upload($second,'PRIVE_AUTRE');
    $save=fn($year,$kind,$data)=>$s->tx(fn()=>Records::save($admin,$year,['kind'=>$kind,'rev'=>0,'data'=>$data]));
    $work=['title'=>'PRIVE_CHANTIER','decision'=>'PRIVE_DECISION','status'=>'À étudier','source'=>'PRIVE_SOURCE','date'=>'2041-12-09'];
    $vote=['status'=>'Voté','amount'=>'1100.00','document'=>$minutes['id'],'references'=>[
        ['document'=>$minutes['id'],'file'=>$minutes['file'],'page'=>2],['document'=>$hidden['id'],'file'=>$hidden['file'],'page'=>1],
    ]]+$work;
    $site=$save($first,'work',$vote)['id'];
    // Une ancienne référence saisie manuellement peut dépasser la dernière page de la copie.
    $save($first,'work',['references'=>[['document'=>$minutes['id'],'file'=>$minutes['file'],'page'=>4]]]+$work);
    $save($second,'work',['date'=>'2042-12-09']+$work);
    $ordinary=['category'=>'Eau','amount'=>'15.00','date'=>'2041-12-10','type'=>'Facture',
        'supplier'=>'PRIVE_ENTREPRISE','reference'=>'PRIVE_COURANT','source'=>'PRIVE_SOURCE'];
    $save($first,'expense',$ordinary);

    // Même connexion en lecture seule que le transport MCP pour la liste et la simulation.
    $read=new Store($base,readOnly:true);
    $policy=['exercises'=>[$first,$second],'days'=>7,'kpi'=>true,'documents'=>[$minutes,$statement,$another],
        'confirm'=>true,'confirmDirect'=>true];
    $issue=static function(array $args) use($s,$admin,$cfg,$policy): string {
        $args+=['grant'=>McpAccess::settings($admin,$cfg)['grant']]+$policy;
        return $s->tx(fn()=>McpAccess::issue($admin,$cfg,$args))['token'];
    };
    $context=fn($token)=>McpAccess::context($s,$cfg,'Bearer '.$token,$accounts);
    $catalog=fn($token)=>array_column(McpTools::catalog($read,$context($token)),null,'name');
    $call=static function($token,$name,$args) use($s,$read,$context): array {
        $write=McpTools::writes($name);
        $db=$write?$s:$read;
        // Les objets imbriqués du JSON-RPC restent des stdClass.
        return $db->tx(fn()=>McpTools::call($db,$context($token),$name,(array)json_decode(encode($args))),$write);
    };
    $list='lister_chantiers';
    $add='ajouter_depenses_travaux';
    $year=['exercice'=>$first];
    $sites=fn($token,$exercise)=>array_column($call($token,$list,['exercice'=>$exercise])['structuredContent']['chantiers'],null,'etat');
    $both=['work'=>'direct','expense'=>'direct'];
    $reading=['work'=>'read','expense'=>'read'];
    foreach ([
        'ancienne clé directe'=>['mode'=>'direct','creations'=>['work','expense']],
        'travaux seuls'=>['featureModes'=>['work'=>'direct']],
        'dépenses seules'=>['featureModes'=>['expense'=>'direct']],
        'sans indicateurs'=>['featureModes'=>$reading,'kpi'=>false],
    ] as $label=>$args) {
        $key=$issue($args);
        ok(!array_intersect([$list,$add],array_keys($catalog($key))),'aucun nouvel outil de travaux · '.$label);
        rejects(422,fn()=>$call($key,$list,$year),'liste indisponible · '.$label);
    }
    $key=$issue(['featureModes'=>$reading,'documents'=>[]]);
    $summary=$sites($key,$first);
    ok(count($summary)===2 && $summary['Voté']['budgetVoteCentimes']===110000 && !$summary['Voté']['sources']
        && $summary['À étudier']['budgetVoteCentimes']===null && $summary['À étudier']['depensesCentimes']===null
        && $summary['À étudier']['ecritures']===0 && !isset($catalog($key)[$add]),'lecture croisée sans PDF, montants inconnus distincts de zéro');
    foreach ([['work'=>'read'],['work'=>'propose'],['expense'=>'read'],['expense'=>'propose']] as $level) {
        $key=$issue(['featureModes'=>$level+$both]);
        $tools=$catalog($key);
        ok(isset($tools[$list]) && !isset($tools[$add]) && !$sites($key,$first)['Voté']['sources'],
            'sans détail, liste sans page et ajout interdit · '.key($level).' '.current($level));
        rejects(422,fn()=>$call($key,'verifier_ajout',['outil'=>$add,'arguments'=>$year]),'aucune simulation avec un seul droit direct');
        rejects(403,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$context($key),$add,['requete'=>'droits-croises']+$year)),
            'le service de création vérifie les deux droits directs');
    }

    $documents=fn($token,$exercise)=>array_column($call($token,'lister_pdf',['exercice'=>$exercise])['structuredContent']['documents'],'document','titre');
    $direct=['featureModes'=>$both,'detail'=>true];
    $old=$issue($direct);
    $oldSite=$sites($old,$first)['Voté']['chantier'];
    $oldPdf=$documents($old,$first)['PRIVE_RELEVE'];
    $key=$issue($direct);
    $tools=$catalog($key);
    $schema=$tools[$add]['inputSchema'];
    $lineSchema=$schema['properties']->lignes['items'];
    ok($tools[$list]['annotations']['readOnlyHint'] && !McpTools::writes($list) && !$tools[$add]['annotations']['readOnlyHint']
        && McpTools::writes($add) && in_array($add,$tools['verifier_ajout']['inputSchema']['properties']->outil['enum'],true)
        && !array_diff(['chantier','document','lignes','revisionAttendue','preuveSimulation'],$schema['required'])
        && in_array('compte',$lineSchema['required'],true) && !$schema['additionalProperties'] && !$lineSchema['additionalProperties'],
        'catalogue des travaux, simulation et preuve obligatoires à la création');
    $response=$call($key,$list,$year);
    $summary=$sites($key,$first);
    $target=$summary['Voté']['chantier'];
    $pdf=$documents($key,$first);
    $otherSite=$sites($key,$second)['À étudier']['chantier'];
    $otherPdf=$documents($key,$second)['PRIVE_AUTRE'];
    ok($response['structuredContent']['nombre']===2 && preg_match('/^[a-f0-9]{64}$/D',$target) && $target!==$oldSite
        && $summary['Voté']['sources']===[['document'=>$pdf['PRIVE_PV'],'page'=>2]]
        && !str_contains(encode($response),'PRIVE_') && !str_contains(encode($response),'2041-12-09')
        && !array_filter([$site,$minutes['id'],$minutes['file'],$hidden['id'],$hidden['file'],$key],fn($value)=>str_contains(encode($response),$value)),
        'codes par clé, aucun texte libre, date de vote ou identifiant interne, seules les pages autorisées sortent');
    ok($summary['À étudier']['sources']===[],'une page hors de la copie autorisée reste absente de la liste des chantiers');
    rejects(403,fn()=>$call($key,$list,['exercice'=>$outside]),'liste des chantiers hors périmètre');
    rejects(422,fn()=>$call($key,$list,['titre'=>true]+$year),'aucun détail supplémentaire sur demande');

    $invoice=['page'=>1,'date'=>'2042-01-19','type'=>'Facture','poste'=>'67100100 · Travaux','compte'=>'67100100',
        'fournisseur'=>'PRIVE_ENTREPRISE','reference'=>'PRIVE_POSE','montantCentimes'=>85000];
    $fee=['page'=>2,'poste'=>'67100000 · Honoraires sur travaux','compte'=>'67100000','reference'=>'PRIVE_HON','montantCentimes'=>2600]+$invoice;
    $credit=['page'=>3,'type'=>'Avoir','reference'=>'PRIVE_AVOIR','montantCentimes'=>-1000]+$invoice;
    $batch=['requete'=>'travaux-fictifs','chantier'=>$target,'document'=>$pdf['PRIVE_RELEVE'],'lignes'=>[$invoice,$fee,$credit]]+$year;
    $simulate=fn($args)=>$call($key,'verifier_ajout',['outil'=>$add,'arguments'=>$args])['structuredContent'];
    $send=fn($args)=>$call($key,$add,$args)['structuredContent'];
    $receipt=fn($preview)=>array_intersect_key($preview,['revisionAttendue'=>1,'preuveSimulation'=>1]);
    $diagnose=fn()=>$call($key,'diagnostiquer_exercice',$year)['structuredContent'];
    $works=fn()=>$admin->view($first)['records']['work'];
    $original=$works();
    $before=$diagnose();
    foreach ([$site,$oldSite,$otherSite,str_repeat('0',64)] as $code)
        rejects(403,fn()=>$simulate(['chantier'=>$code]+$batch),'chantier interne, périmé, d’un autre exercice ou inconnu');
    foreach ([$statement['file'],$oldPdf,$otherPdf,McpDocuments::code($context($key),$hidden)] as $code)
        rejects(403,fn()=>$simulate(['document'=>$code]+$batch),'PDF interne, périmé, d’un autre exercice ou non sélectionné');
    rejects(403,fn()=>$simulate(['exercice'=>$outside]+$batch),'ajout hors des exercices de la clé');
    foreach (['chantier','document','lignes'] as $field)
        rejects(422,fn()=>$simulate(array_diff_key($batch,[$field=>1])),'champ obligatoire du lot de travaux · '.$field);
    foreach (['work'=>$site,'titre'=>'Titre','budgetVoteCentimes'=>110000,'decision'=>'Vote','mode'=>'direct'] as $field=>$value)
        rejects(422,fn()=>$simulate([$field=>$value]+$batch),'aucune modification de chantier ou de droits · '.$field);
    foreach ([[],array_fill(0,26,$invoice)] as $lines)
        rejects(422,fn()=>$simulate(['lignes'=>$lines]+$batch),'lot de travaux hors limites');
    foreach ([
        ['compte'=>null],['compte'=>67100100],['compte'=>'6710010'],['compte'=>'67100000'],
        ['compte'=>'60100000','poste'=>'60100000 · Eau'],['poste'=>'Travaux'],['poste'=>'671 · Travaux'],
        ['poste'=>'671001000'],['poste'=>'67100100x'],['type'=>'Provision'],['type'=>'Régularisation','nature'=>'Charge'],
        ['montantCentimes'=>-1],['montantCentimes'=>0],['montantCentimes'=>1.5],['type'=>'Avoir'],
        ['date'=>'2042-10-01'],['page'=>0],['page'=>4],['reference'=>' '],['fournisseur'=>''],
        ['chantier'=>$target],['work'=>$site],['share'=>true],['matched'=>true],['document'=>$pdf['PRIVE_PV']],
    ] as $bad) rejects(422,fn()=>$simulate(['lignes'=>[$fee,$bad+$invoice]]+$batch),'ligne de travaux invalide · '.key($bad));
    $ordinaryArgs=array_diff_key($batch,['chantier'=>1]);
    rejects(422,fn()=>$call($key,'ajouter_depenses',$ordinaryArgs),'les comptes 671 restent exclus des dépenses courantes');
    rejects(422,fn()=>$call($key,'ajouter_depenses',['lignes'=>[['poste'=>'Eau','compte'=>'60100000']+$invoice]]+$batch),
        'aucun chantier par le canal des dépenses courantes');
    $duplicate=['lignes'=>[$invoice,['reference'=>'prive_pose']+$fee]]+$batch;
    $overlap=['lignes'=>[$invoice,['reference'=>'PRIVE_COURANT']+$fee]]+$batch;
    foreach ([$duplicate,$overlap] as $conflict) {
        $check=$simulate($conflict);
        ok(!$check['recevable'] && $check['doublonsBloquants']===[2] && !isset($check['preuveSimulation']),
            'aucune preuve en cas de doublon dans le lot ou avec une charge courante');
    }

    $check=$simulate($batch);
    ok($check['simulation'] && $check['recevable'] && $check['mode']==='direct' && $check['nombre']===3
        && $check['totalCentimes']===86600 && $check['impactTravauxCentimes']===86600 && $check['impactChargesCentimes']===0
        && $check['revisionAttendue']===$before['exercice']['rev'] && preg_match('/^[a-f0-9]{64}$/D',$check['preuveSimulation'])
        && !str_contains(encode($check),'PRIVE_') && !$s->one('SELECT 1 FROM mcp_draft_requests') && $diagnose()===$before,
        'simulation des factures et avoir, effet sur travaux seul et aucune requête réservée');
    $ready=$receipt($check)+$batch;
    foreach (['revisionAttendue','preuveSimulation'] as $field)
        rejects(422,fn()=>$send(array_diff_key($ready,[$field=>1])),'création impossible sans '.$field);
    foreach ([
        'preuveSimulation'=>str_repeat('0',64),'chantier'=>$summary['À étudier']['chantier'],'document'=>$pdf['PRIVE_PV'],
        'requete'=>'travaux-modifies','lignes'=>[$invoice,$fee,['montantCentimes'=>-999]+$credit],
    ] as $field=>$value) rejects(409,fn()=>$send([$field=>$value]+$ready),'simulation incompatible avec le lot · '.$field);
    $save($first,'expense',['reference'=>'PRIVE_CONCURRENTE']+$ordinary);
    rejects(409,fn()=>$send($ready),'travaux après modification du brouillon');
    $before=$diagnose();
    rejects(409,fn()=>$send(['revisionAttendue'=>$before['exercice']['rev']]+$ready),'reprise de la preuve avec une révision actualisée à la main');
    $ready=$receipt($simulate($batch))+$batch;
    $ctx=$context($key);
    $toggle=fn($enabled)=>$s->tx(fn()=>Modules::save($admin,['enabled'=>['work'=>$enabled]+Modules::settings($s)['enabled'],
        'rev'=>Modules::settings($s)['rev'],'confirm'=>true]));
    $toggle(false);
    ok(!array_intersect([$list,$add],array_keys($catalog($key))),'désactivation des deux outils avec le module Travaux');
    rejects(403,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$ctx,$add,$ready)),'module désactivé après la simulation');
    $toggle(true);
    $s->run("UPDATE records SET deleted=1 WHERE kind='work' AND id=?",[$site]);
    ok(!isset($sites($key,$first)['Voté']),'chantier retiré de la liste dès sa suppression');
    rejects(403,fn()=>$send($ready),'chantier retiré après la simulation');
    $s->run("UPDATE records SET deleted=0 WHERE kind='work' AND id=?",[$site]);
    $s->run("UPDATE records SET deleted=1 WHERE kind='document'");
    ok(!isset($catalog($key)[$add]) && !$sites($key,$first)['Voté']['sources'],'retrait des PDF et des pages de la liste');
    rejects(403,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$ctx,$add,$ready)),'PDF retiré après la simulation');
    $s->run("UPDATE records SET deleted=0 WHERE kind='document'");
    foreach ([['Publié','À vérifier'],['Brouillon','Approuvé']] as [$state,$status]) {
        $s->run('UPDATE exercises SET state=?,actual_status=? WHERE id=?',[$state,$status,$first]);
        rejects(409,fn()=>$send($ready),'travaux sur exercice publié ou réalisé approuvé malgré un autre brouillon accessible');
    }
    $s->run("UPDATE exercises SET state='Brouillon',actual_status='À vérifier' WHERE id=?",[$first]);
    ok(!$s->one('SELECT 1 FROM mcp_draft_requests') && $diagnose()===$before && $works()===$original,
        'aucune écriture ou réservation après les refus');

    $result=$send($ready);
    ok($result['etat']==='applied' && $result['nombre']===3 && !$result['dejaRecue'] && $send($ready)['dejaRecue'],
        'création directe du lot et renvoi identique avec la révision initiale');
    $after=$diagnose();
    $expected=$before['indicateurs'];
    $expected['travauxDepenses']=86600;
    $coverage=$before['justificatifs'];
    $coverage['lignes']['travaux']=['total'=>3,'avecPage'=>3,'sansPage'=>0];
    $summary=$sites($key,$first);
    ok($after['indicateurs']===$expected && $after['controles']===$before['controles'] && $after['justificatifs']===$coverage
        && $works()===$original && $summary['Voté']['budgetVoteCentimes']===110000 && $summary['Voté']['depensesCentimes']===86600
        && $summary['Voté']['ecritures']===3 && $summary['À étudier']['depensesCentimes']===null,
        'vote et charges courantes inchangés, trois justificatifs sur le seul chantier choisi');
    $entries=array_column(array_column($admin->view($first)['records']['expense'],'data'),null,'reference');
    foreach ($batch['lignes'] as $line) {
        $stored=$entries[$line['reference']];
        ok($stored['work']===$site && $stored['accountCode']===$line['compte'] && $stored['type']===$line['type']
            && $stored['amount']===$line['montantCentimes'] && !$stored['share'] && !$stored['matched']
            && $stored['references']===[['document'=>$statement['id'],'page'=>$line['page'],'file'=>$statement['file']]],
            'dépense privée, signée en centimes et liée à la page du relevé · '.$line['type']);
    }
    $retry=['requete'=>'autre-demande','lignes'=>[['reference'=>'PRIVE_INEDITE']+$invoice,$fee]]+$batch;
    $conflict=$simulate($retry);
    ok(!$conflict['recevable'] && $conflict['doublonsBloquants']===[2] && !isset($conflict['preuveSimulation']),
        'doublon en fin de lot de travaux après création');
    rejects(409,fn()=>$send($receipt($conflict)+$retry+$receipt($ready)),'la preuve du premier lot ne valide pas un recoupement');
    ok($diagnose()===$after && count($admin->view($first)['records']['expense'])===5 && $works()===$original,
        'aucun ajout partiel, chantier ni vote supplémentaire');
})($root);
