<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
ini_set('zend.exception_ignore_args','1');
require dirname(__DIR__).'/app/bootstrap.php';

function syndicCheck(bool $valid,string $label): void {
    if (!$valid) throw new \RuntimeException('Échec · '.$label);
    echo 'OK · ',$label,PHP_EOL;
}

function syndicRejects(int $status,callable $call,string $label): void {
    try { $call(); }
    catch (Problem $error) {
        syndicCheck($error->getCode()===$status && !$error->details,$label);
        return;
    }
    throw new \RuntimeException('Refus absent · '.$label);
}


function runSyndicChecks(string $root): void {
    $store=new Store($root,true);
    $store->tx(fn()=>$store->schema());
    $admin=new Portal($store,new Identity(Identity::LOCAL_MIN+1,['administrator'],'Admin de test',local:true));
    $editor=new Portal($store,new Identity(Identity::LOCAL_MIN+2,['copro_finance_conseil_syndical'],'Conseil de test',local:true));
    $reader=new Portal($store,new Identity(Identity::LOCAL_MIN+3,['copro_finance_coproprietaire'],local:true));
    $syndic=new Portal($store,new Identity(Identity::LOCAL_MIN+4,['copro_finance_syndic'],'Syndic de test',local:true));
    syndicCheck($syndic->user->syndic && !$syndic->user->edit && !$syndic->user->admin,'rôle réservé au syndic');
    foreach (['administrator','contributor','copro_finance_conseil_syndical','subscriber','copro_finance_coproprietaire','autre_rôle'] as $role) {
        syndicRejects(403,fn()=>new Identity(4,['copro_finance_syndic',$role]),'rôle mixte refusé · '.$role);
    }
    $_COOKIE['__Host-CoproFinance']=bin2hex(random_bytes(32));
    $config=['auth_mode'=>'local','portal'=>'https://finance.example.test'];
    $api=new Api($syndic,$config);
    $boardApi=new Api($editor,$config);
    $year='2040-2041';
    $draft='2041-2042';
    foreach ([$year,$draft] as $id) {
        [$start,$end]=explode('-',$id);
        $store->tx(fn()=>$admin->create(['id'=>$id,'title'=>'Exercice fictif','start'=>$start.'-10-01','end'=>$end.'-09-30']));
    }
    $payload=['kind'=>'question','rev'=>0,'data'=>['title'=>'Titre interne','category'=>'Contrôle',
        'priority'=>'Normale','finding'=>'Constat confidentiel','question'=>'Question interne','source'=>'Source fictive','share'=>false]];
    $topic=$store->tx(fn()=>Records::save($editor,$year,$payload))['id'];
    $legacy=decode(file_get_contents(__DIR__.'/fixtures/analyse.example.json'));
    $store->tx(fn()=>$store->run('UPDATE exercises SET initial=? WHERE id=?',[encode($legacy),$draft]));
    foreach (['En validation','Publié'] as $status) {
        $store->tx(fn()=>$admin->transition($year,['state'=>$status,'rev'=>$store->year($year)['rev'],'confirm'=>true]));
    }
    $published=$store->year($year);
    $_GET=[];
    $_SERVER['REQUEST_METHOD']='GET';
    $inbox=$api->dispatch('syndicInbox');
    syndicCheck($inbox===['user'=>['id'=>Identity::LOCAL_MIN+4,'name'=>'Syndic de test','role'=>'Syndic','syndic'=>true],
        'language'=>['site'=>'fr','personal'=>null,'effective'=>'fr','canChange'=>false,'needsProof'=>false],
        'nonce'=>LocalAuth::nonce('finance-'),'authMode'=>'local','logout'=>'/?action=logout',
        'logoutNonce'=>LocalAuth::nonce('account'),'rows'=>[]],
        'ouverture sans exercice, aucune mise à disposition automatique');
    foreach (['state','read','dashboard','compare','history','pdf','export','notifications','technical','projection','syndicList','syndicManage','save','create'] as $action) {
        syndicRejects(403,fn()=>$api->dispatch($action),'route interdite au syndic · '.$action);
    }
    syndicRejects(403,fn()=>$boardApi->dispatch('syndicInbox'),'boîte réservée au syndic');
    syndicRejects(405,fn()=>$api->dispatch('syndicReply'),'réponse réservée à POST');
    syndicRejects(403,fn()=>$syndic->view($year),'projection publiée interdite au syndic');
    syndicRejects(403,fn()=>$syndic->years(),'liste des exercices interdite au syndic');
    $_GET=['exercise'=>$year];
    syndicRejects(400,fn()=>$api->dispatch('syndicInbox'),'sélection d’un exercice interdite');
    syndicRejects(403,fn()=>(new Api($reader,$config))->dispatch('syndicList'),'liste de suivi réservée au Conseil et à l’administration');
    $_SERVER['REQUEST_METHOD']='POST';
    syndicRejects(400,fn()=>$api->dispatch('syndicReply'),'réponse sans exercice dans l’URL');
    $_GET=[];
    $_SERVER['HTTP_X_FINANCE_NONCE']=LocalAuth::nonce('finance-'.$year);
    syndicRejects(403,fn()=>$api->dispatch('syndicReply'),'jeton d’exercice refusé pour la réponse');
    $_SERVER['HTTP_X_FINANCE_NONCE']=$inbox['nonce'];
    syndicRejects(415,fn()=>$api->dispatch('syndicReply'),'jeton de la boîte accepté avant le contrôle du JSON');
    $_SERVER['REQUEST_METHOD']='GET';

    $manage=fn(string $id,array $p)=>$store->tx(fn()=>Syndic::manage($editor,$id,$p));
    $reply=fn(array $p)=>$store->tx(fn()=>Syndic::reply($syndic,$p));
    $open=['op'=>'open','topic'=>$topic,'title'=>'Titre pour le syndic','question'=>'Texte revu pour le syndic','rev'=>0];
    syndicRejects(404,fn()=>$manage($draft,$open),'question d’un autre exercice rejetée');
    syndicRejects(422,fn()=>$manage($year,array_diff_key($open,['question'=>true])),'texte de mise à disposition obligatoire');
    $shared=$manage($year,$open);
    $id=$shared['id'];
    syndicCheck($shared===['ok'=>true,'id'=>$id,'rev'=>1,'status'=>'open'] && $id!==$topic && strlen($id)===32,
        'question V4 mise à disposition sous un identifiant opaque');
    $inboxRow=$api->dispatch('syndicInbox')['rows'][0];
    syndicCheck($inboxRow===['id'=>$id,'exercise'=>$year,'title'=>$open['title'],'question'=>$open['question'],
        'status'=>'open','answer'=>null,'rev'=>1,'changed'=>$inboxRow['changed'],'attachments'=>[],'received'=>[]],
        'projection syndic limitée au texte revu');
    $_GET=['exercise'=>$year];
    syndicCheck($boardApi->dispatch('syndicList')['rows'][0]['topic']===$topic,'rattachement à l’analyse visible au Conseil');
    $_GET=[];
    $answer=['id'=>$id,'rev'=>1,'answer'=>'Réponse confidentielle de test'];
    syndicRejects(409,fn()=>$manage($year,$open),'mise à disposition concurrente rejetée');
    syndicRejects(422,fn()=>$reply(array_replace($answer,['answer'=>'  '])),'réponse vide refusée');
    syndicCheck($reply($answer)===['ok'=>true],'réponse enregistrée');
    syndicRejects(409,fn()=>$reply($answer),'réponse concurrente rejetée');
    syndicRejects(409,fn()=>$reply(array_replace($answer,['rev'=>2])),'réponse reçue en lecture seule');
    $change=['topic'=>$topic,'op'=>'reopen','rev'=>2,'question'=>'Précision demandée'];
    $reopened=$manage($year,$change);
    $inboxRow=$api->dispatch('syndicInbox')['rows'][0];
    syndicCheck($reopened['rev']===3 && $inboxRow['question']===$change['question']
        && $inboxRow['answer']===$answer['answer'] && $inboxRow['status']==='open','complément avec réponse précédente préremplie');
    $reply(array_replace($answer,['rev'=>3,'answer'=>'Réponse complétée']));
    $closed=$manage($year,['op'=>'close','topic'=>$topic,'rev'=>4]);
    syndicCheck($closed['status']==='closed','traité en lecture seule');
    $withdrawn=$manage($year,['op'=>'withdraw','topic'=>$topic,'rev'=>5]);
    syndicCheck($withdrawn['status']==='withdrawn' && $api->dispatch('syndicInbox')['rows']===[]
        && Syndic::forExercise($editor,$year)[0]['answer']==='Réponse complétée','retrait de la boîte et suivi interne');
    syndicRejects(404,fn()=>$reply(array_replace($answer,['rev'=>6])),'lien retiré inutilisable');
    $sharedAgain=$manage($year,array_replace($open,['rev'=>6]));
    $current=$api->dispatch('syndicInbox')['rows'][0];
    syndicCheck($sharedAgain['id']!==$id && $sharedAgain['rev']===7 && $current['answer']===null && !array_key_exists('history',$current),
        'nouvelle mise à disposition avec un nouvel identifiant et sans ancienne réponse');
    $_GET=['exercise'=>$year];
    $history=$boardApi->dispatch('syndicList')['rows'][0]['history'];
    syndicCheck(count($history)===2 &&
        $history[0]===['question'=>$change['question'],'answer'=>'Réponse complétée','changed'=>$history[0]['changed'],'rev'=>4] &&
        $history[1]===['question'=>$open['question'],'answer'=>$answer['answer'],'changed'=>$history[1]['changed'],'rev'=>2] &&
        strcmp($history[0]['changed'],$history[1]['changed'])>=0,'versions privées datées avec le texte exact de chaque question');
    $_GET=[];
    syndicRejects(404,fn()=>$reply(array_replace($answer,['rev'=>7])),'ancien lien toujours inutilisable');
    $audit=encode($store->all("SELECT * FROM audit WHERE action LIKE 'syndic %'"));
    syndicCheck(str_contains($audit,'Syndic de test') && str_contains($audit,'Conseil de test')
        && !str_contains($audit,$open['question']) && !str_contains($audit,$answer['answer'])
        && !str_contains($audit,'Réponse complétée'),'audit nominatif et aucun contenu d’échange dans les traces');
    syndicCheck($store->year($year)===$published && $admin->view($year)['fields'][$topic.':answer']['value']===''
        && !str_contains(encode($admin->published($year)),$open['question']),'publication, révision et champs collectifs inchangés');
    $store->tx(fn()=>$admin->transition($year,['state'=>'Archivé','rev'=>$published['rev'],'confirm'=>true]));
    syndicCheck($api->dispatch('syndicInbox')['rows']===[] && count(Syndic::forExercise($editor,$year))===1,
        'archive masquée au syndic, suivi du Conseil en lecture');
    syndicRejects(404,fn()=>$reply(['id'=>$sharedAgain['id'],'rev'=>7,'answer'=>'Test']),'réponse interdite en archive');
    syndicRejects(403,fn()=>$manage($year,['op'=>'withdraw','topic'=>$topic,'rev'=>7]),'modification interdite en archive');

    $sharedLegacy=$manage($draft,array_replace($open,['topic'=>'1']));
    syndicCheck($sharedLegacy['rev']===1 && ExerciseLifecycle::state($admin,$draft)['hasData'],'question V3 compatible');
    $reply(['id'=>$sharedLegacy['id'],'rev'=>1,'answer'=>'Réponse fictive V3']);
    ExerciseLifecycle::delete($admin,$draft,['rev'=>$store->year($draft)['rev'],'confirm'=>true,'identifier'=>$draft]);
    syndicCheck($api->dispatch('syndicInbox')['rows']===[] &&
        !$store->one('SELECT id FROM syndic_exchanges WHERE exercise=?',[$draft]) &&
        !$store->one('SELECT rev FROM syndic_answers WHERE exercise=?',[$draft]) &&
        count($store->all('SELECT rev FROM syndic_answers WHERE exercise=?',[$year]))===2,
        'suppression du brouillon limitée à ses échanges');
}

$root=dirname(__DIR__).'/.tools/syndic-'.identifier();
mkdir($root,0700,true);
try {
    runSyndicChecks($root);
} finally {
    if (is_file($root.'/finance.sqlite')) unlink($root.'/finance.sqlite');
    rmdir($root);
}
