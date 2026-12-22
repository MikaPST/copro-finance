<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';

function lifecycleCheck(bool $valid,string $label): void {
    if (!$valid) throw new \RuntimeException('Échec · '.$label);
    echo 'OK · ',$label,PHP_EOL;
}

function lifecycleRejects(int $status,callable $call,string $label): void {
    try { $call(); }
    catch (Problem $error) {
        lifecycleCheck($error->getCode()===$status,$label);
        return;
    }
    throw new \RuntimeException('Refus absent · '.$label);
}


$root=dirname(__DIR__).'/.tools/lifecycle-'.identifier();
mkdir($root,0700);
$store=new Store($root,true);
$store->tx(fn()=>$store->schema());
$admin=new Portal($store,new Identity(Identity::LOCAL_MIN+18,['administrator'],'Éva Auteur',local:true));
$editor=new Portal($store,new Identity(Identity::LOCAL_MIN+19,['copro_finance_conseil_syndical'],'Conseil',local:true));
$reader=new Portal($store,new Identity(20,['copro_finance_coproprietaire'],'Lecteur'));
$_COOKIE['__Host-CoproFinance']=bin2hex(random_bytes(32));
$config=['auth_mode'=>'local','portal'=>'https://finance.example.test'];
$api=new Api($admin,$config);
$_SERVER['REQUEST_METHOD']='GET';
$_GET=[];
$empty=$api->dispatch('state');
lifecycleCheck($empty['view']===null && $empty['lifecycle']['deletions']===[],'état initial sans exercice');
lifecycleRejects(405,fn()=>$api->dispatch('deleteExercise'),'route de suppression réservée à POST');
$create=function(string $year,?string $copy=null) use ($store,$admin): void {
    [$start,$end]=explode('-',$year);
    $store->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Exercice fictif','start'=>$start.'-07-01',
        'end'=>$end.'-06-30','copy'=>$copy]));
};
$revision=fn(string $year)=>(int)$store->year($year)['rev'];
$transition=fn(string $year,string $state,bool $confirm=true)=>
    $store->tx(fn()=>$admin->transition($year,['state'=>$state,'rev'=>$revision($year),'confirm'=>$confirm]));
$delete=fn(string $year)=>ExerciseLifecycle::delete($admin,$year,
    ['rev'=>$revision($year),'confirm'=>true,'identifier'=>$year]);

$model='2040-2041';
$draft='2041-2042';
$create($model);
$store->tx(function() use ($store,$model) {
    $initial=decode($store->year($model)['initial']);
    $initial['budgetRows']=[['Poste modèle',50,null,null]];
    $initial['documents']=['Justificatif modèle'];
    $initial['documentChecks']=[true];
    $store->run('UPDATE exercises SET initial=? WHERE id=?',[encode($initial),$model]);
});
$create($draft,$model);
$store->tx(fn()=>Exports::generate($admin,$draft,'report'));
$info=ExerciseLifecycle::state($admin,$draft);
$_GET=['exercise'=>$draft];
$endpoint=$api->dispatch('state');
lifecycleCheck(isset($endpoint['lifecycle']) && !isset($endpoint['view']['lifecycle']),'cycle en dehors de view');
lifecycleCheck(!isset((new Api($editor,$config))->dispatch('state')['lifecycle']),'cycle absent de la réponse Conseil');
lifecycleCheck($info['canDelete'] && !$info['hasData'] && !$info['everPublished'] &&
    $info['counts']===['records'=>0,'files'=>0,'fields'=>0],'copie des seuls libellés, export sans donnée');
lifecycleRejects(403,fn()=>ExerciseLifecycle::state($editor,$draft),'cycle réservé à l’administrateur');
lifecycleRejects(403,fn()=>ExerciseLifecycle::delete($reader,$draft,['rev'=>1,'confirm'=>true]),'lecteur interdit de suppression');
lifecycleRejects(400,fn()=>ExerciseLifecycle::delete($admin,$draft,['rev'=>1]),'confirmation requise');
lifecycleCheck(ExerciseLifecycle::delete($admin,$draft,['rev'=>1,'confirm'=>true])===['deleted'=>$draft],
    'brouillon vide supprimé par confirmation');
lifecycleCheck(isset(ExerciseLifecycle::state($admin,'')['deletions'][0]) &&
    ExerciseLifecycle::state($admin,'')['deletions'][0]['author_name']==='Éva Auteur',
    'journal nominatif disponible sans sélection');

$create($draft,$model);
lifecycleRejects(409,fn()=>ExerciseLifecycle::delete($admin,$draft,['rev'=>1,'confirm'=>true]),
    'ancienne révision refusée après recréation');
$pdf=$root.'/test.pdf';
file_put_contents($pdf,"%PDF-1.4\n%Document fictif\n%%EOF");
$upload=fn(string $year)=>$store->tx(fn()=>Records::save($admin,$year,['kind'=>'document','rev'=>0,
    'data'=>['title'=>'Document fictif','category'=>'Test','share'=>true]],$pdf));
$other=$upload($model);
$own=$upload($draft);
$fileId=fn(string $year,string $id)=>$store->one('SELECT id FROM files WHERE exercise=? AND document=?',[$year,$id])['id'];
$otherPath=$root.'/vault/'.$fileId($model,$other['id']);
$ownPath=$root.'/vault/'.$fileId($draft,$own['id']);
$store->tx(function() use ($admin,$store,$draft) {
    Fields::save($store,$admin->user,$draft,['field'=>'general','value'=>'Note fictive','rev'=>0]);
    $store->run('INSERT INTO notifications VALUES(?,?,?,?,?,?)',[Identity::LOCAL_MIN+18,$draft,'test',now(),0,0]);
    $store->run('INSERT INTO imports VALUES(?,?,?,1)',[$draft,'test','lot-test']);
});
$rev=$revision($draft);
$info=ExerciseLifecycle::state($admin,$draft);
lifecycleCheck($info['hasData'] && $info['counts']===['records'=>1,'files'=>1,'fields'=>1],
    'comptage des données réelles du brouillon');
lifecycleRejects(400,fn()=>ExerciseLifecycle::delete($admin,$draft,['rev'=>$rev,'confirm'=>true,'identifier'=>$draft.' ']),
    'identifiant demandé sans correction implicite');
lifecycleCheck(is_file($ownPath),'aucun retrait de PDF en cas de refus');
$delete($draft);
lifecycleCheck(!file_exists($ownPath) && is_file($otherPath),'seul le fichier de l’exercice supprimé est retiré');
foreach (['records','files','fields','history','events','imports','notifications'] as $table) {
    lifecycleCheck(!$store->one("SELECT 1 FROM $table WHERE exercise=?",[$draft]),'purge des données liées · '.$table);
}
$create($draft);
lifecycleCheck($revision($draft)>$rev && !$admin->view($draft)['records'] &&
    !$store->one('SELECT 1 FROM fields WHERE exercise=?',[$draft]),'nouvel exercice sans résurrection');

$transition($draft,'En validation');
lifecycleRejects(409,fn()=>$transition($draft,'Archivé'),'validation en cours à renvoyer en brouillon avant archive');
lifecycleRejects(409,fn()=>$delete($draft),'exercice en validation non supprimable');
$transition($draft,'Brouillon');
lifecycleRejects(422,fn()=>$transition($draft,'Archivé',false),'confirmation de l’archive');
$transition($draft,'Archivé');
lifecycleRejects(409,fn()=>$delete($draft),'brouillon archivé protégé');
lifecycleRejects(403,fn()=>$upload($draft),'archive figée en écriture');

$transition($model,'En validation');
$transition($model,'Publié');
$store->tx(fn()=>Fields::save($store,$admin->user,$model,['field'=>'general','value'=>'Retouche','rev'=>0]));
$info=ExerciseLifecycle::state($admin,$model);
lifecycleCheck($store->year($model)['state']==='Brouillon' && $info['everPublished'] && !$info['canDelete'],
    'publication antérieure protégée pendant les retouches');
lifecycleRejects(409,fn()=>$delete($model),'publication conservée');
$transition($model,'Archivé');
lifecycleRejects(404,fn()=>$reader->view($model),'archive retirée de la vue copropriétaire');
lifecycleCheck(is_file(Vault::resolve($store,$model,$admin->view($model),$other['id'],null,true)),
    'archive et PDF conservés pour consultation administrateur');
echo "Cycle des exercices vérifié sur base isolée.\n";
