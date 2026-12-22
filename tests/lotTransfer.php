<?php
namespace CoproFinance;

$origin=$root.'/transfer-source';
$destination=$root.'/transfer-destination';
mkdir($origin,0700);
mkdir($destination,0700);
$source=new Store($origin,true);
$target=new Store($destination,true);
$source->tx(fn()=>$source->schema());
$target->tx(fn()=>$target->schema());
$actor=new Identity(1,['administrator'],'Test transfert');
$owner=new Portal($source,$actor);
$syndicUser=new Portal($source,new Identity(4,['copro_finance_syndic']));
$readerUser=new Portal($target,new Identity(3,['copro_finance_coproprietaire']));
$first='2046-2047';
$other='2047-2048';
$fixture=$origin.'/test.pdf';
file_put_contents($fixture,"%PDF-1.4\n% Pièce de contrôle fictive\n%%EOF");
$document=$source->tx(function() use ($source,$owner,$first,$other,$fixture) {
    foreach ([$first,$other] as $id) {
        [$start,$end]=explode('-',$id);
        $owner->create(['id'=>$id,'title'=>'Test '.$id,'start'=>$start.'-10-01','end'=>$end.'-09-30']);
        $saved=Records::save($owner,$id,['kind'=>'document','rev'=>0,'data'=>[
            'title'=>'PDF '.$id,'category'=>'Test','share'=>true
        ]],$fixture);
        $documents[$id]=$saved['id'];
    }
    return $documents[$first];
});
$file=$owner->view($first)['records']['document'][0]['data']['file'];
$topic=$source->tx(fn()=>Records::save($owner,$first,['kind'=>'question','rev'=>0,'data'=>[
    'title'=>'Question fictive','category'=>'Contrôle','priority'=>'Normale','finding'=>'Constat fictif',
    'question'=>'Question fictive','source'=>'Test'
]]))['id'];
foreach (['En validation','Publié'] as $status) {
    $source->tx(fn()=>$owner->transition($first,['state'=>$status,'rev'=>$source->year($first)['rev'],'confirm'=>true]));
}
$shared=$source->tx(fn()=>Syndic::manage($owner,$first,['topic'=>$topic,'rev'=>0,'op'=>'open',
    'title'=>'Titre remis','question'=>'Question remise','attachments'=>[['document'=>$document,'file'=>$file,'page'=>1]]]));
$source->tx(fn()=>Syndic::reply($syndicUser,['id'=>$shared['id'],'rev'=>1,'answer'=>'Réponse fictive'],
    [['path'=>$fixture,'title'=>'retour.pdf']]));
$source->run('INSERT INTO preferences(user,mail) VALUES(4,1)');
$pair=sodium_crypto_box_keypair();
$publicKey=base64_encode(sodium_crypto_box_publickey($pair));
$backup=Backups::create($source,$publicKey,[$first]);
$bundle=$source->root.'/backups/'.$backup['file'];
ok($backup['exercises']===[$first] && str_ends_with($bundle,'.zip.sealed') && !is_file(substr($bundle,0,-7)),
    'export sélectif livré uniquement chiffré');
$preview=ExerciseTransfer::import($target,$bundle,$pair);
ok(array_column($preview['exercises'],'id')===[$first] && $preview['exercises'][0]['pdf']===2 &&
    !$preview['imported'] && $preview['conflicts']===[] && !$target->all('SELECT * FROM exercises'),
    'aperçu sélectif avec PDF et aucune écriture métier');
rejects(409,fn()=>ExerciseTransfer::import($target,$bundle,$pair,str_repeat('0',64)),'confirmation liée à l’archive');
rejects(422,fn()=>ExerciseTransfer::import($target,$bundle,sodium_crypto_box_keypair()),'clé incorrecte refusée');
$imported=ExerciseTransfer::import($target,$bundle,$pair,$preview['sha256']);
$restored=new Portal($target,$actor);
ok($imported['imported'] && $target->year($first)['state']==='Brouillon' &&
    !$target->one('SELECT id FROM exercises WHERE id=?',[$other]) && !$target->all('SELECT * FROM preferences'),
    'import de l’exercice choisi en brouillon');
ok(hash_file('sha256',Vault::resolve($target,$first,$restored->view($first),$document,$file,true))===hash_file('sha256',$fixture),
    'PDF restauré sous sa version originale');
rejects(404,fn()=>$readerUser->view($first),'aucune publication réactivée à l’import');
$old=Syndic::forExercise($restored,$first)[0];
$newSyndic=new Portal($target,$syndicUser->user);
ok($old['status']==='withdrawn' && $old['history'][0]['received'][0]['title']==='retour.pdf'
    && Syndic::inbox($newSyndic)===[],'échanges restaurés en privé avec les PDF reçus');
ok(hash_file('sha256',Syndic::receivedPdf($restored,$first,$old['history'][0]['received'][0]['id']))===hash_file('sha256',$fixture),
    'fichier attaché à l’historique restauré');
$duplicate=ExerciseTransfer::import($target,$bundle,$pair);
ok($duplicate['conflicts']===[$first],'aperçu signale un exercice déjà présent');
rejects(409,fn()=>ExerciseTransfer::import($target,$bundle,$pair,$preview['sha256']),'import ne remplace pas l’exercice existant');
ok(!glob($destination.'/.transfer-*') && $target->all('PRAGMA foreign_key_check')===[],
    'migration cohérente et fichiers de travail nettoyés');
