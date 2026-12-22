<?php
namespace CoproFinance;
$pair=sodium_crypto_box_keypair();
$backup=Backups::create($s,base64_encode(sodium_crypto_box_publickey($pair)));
$path=$root.'/backups/'.$backup['file'];
Backups::unseal($path.'.sealed',$pair,$root.'/clair.zip');
ok(hash_file('sha256',$root.'/clair.zip')===$backup['sha256'],'chiffrement et déchiffrement local');
rejects(422,fn()=>Backups::unseal($path.'.sealed',$pair,$root.'/clair.zip'),'destination de déchiffrement existante');
ok(hash_file('sha256',$root.'/clair.zip')===$backup['sha256'],'destination existante préservée');
$truncated=$root.'/incomplet.sealed';
file_put_contents($truncated,substr(file_get_contents($path.'.sealed'),0,-5));
rejects(422,fn()=>Backups::unseal($truncated,$pair,$root.'/incomplet.zip'),'archive chiffrée incomplète');
ok(!file_exists($root.'/incomplet.zip') && !glob($root.'/.of-unseal-*'),'aucune sortie partielle après déchiffrement refusé');
$restore=Backups::restore($s,$backup['file']);
$copy=new Store($root.'/'.$restore['directory']);
foreach (['fields','history','exercises','records','publications','files'] as $table) {
    ok($s->all("SELECT * FROM $table ORDER BY rowid")===$copy->all("SELECT * FROM $table ORDER BY rowid"),'restauration '.$table);
}
ok(Migration::run($copy,true)[$year]['result']==='inchangé','simulation après restauration');
rejects(422,fn()=>Backups::restore($s,'../../interdit.zip'),'chemin de restauration');
$s->run("INSERT INTO audit(exercise,action,target,rev,author,changed,result) VALUES('','ancien','',NULL,0,'2000-01-01','OK')");
ok(Backups::purge($s)['audit']===1,'purge tracée');
file_put_contents($root.'/invalide.xlsx',Sheets::archive(fn($z)=>$z->addFromString('../test','interdit')));
rejects(422,fn()=>Sheets::read($root.'/invalide.xlsx','xlsx'),'entrée ZIP transversale');
$zip=new \ZipArchive();
$zip->open($xlsx);
$zip->addFromString('xl/worksheets/sheet1.xml','<worksheet><f>1+2</f></worksheet>');
$zip->close();
rejects(422,fn()=>Sheets::read($xlsx,'xlsx'),'formule XLSX');
$failed=$root.'/echec';
mkdir($failed.'/exercises/'.$year,0700,true);
file_put_contents($failed.'/exercises/'.$year.'/analyse.json','{');
$bad=new Store($failed,true);
rejects(422,fn()=>Migration::run($bad,false),'échec migration JSON invalide');
ok(!$bad->one("SELECT 1 FROM sqlite_master WHERE name='exercises'"),'schéma annulé après échec');
