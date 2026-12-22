<?php
namespace CoproFinance;
$legacy=$root.'/legacy';
mkdir($legacy.'/exercises/'.$year,0700,true);
$raw=file_get_contents(__DIR__.'/fixtures/analyse.example.json');
file_put_contents($legacy.'/exercises/'.$year.'/analyse.json',$raw);
$old=new Store($legacy,true);
$old->db->exec('CREATE TABLE fields(exercise TEXT,field TEXT,value TEXT,rev INTEGER,PRIMARY KEY(exercise,field));CREATE TABLE history(exercise TEXT,field TEXT,value TEXT,author INTEGER,changed TEXT,rev INTEGER)');
$old->db->exec('PRAGMA journal_mode=WAL');
$old->run('INSERT INTO fields VALUES(?,?,?,?)',[$year,'1:notes',encode('réponse fictive'),9]);
$old->run('INSERT INTO history VALUES(?,?,?,?,?,?)',[$year,'1:notes',encode('réponse fictive'),5,now(),9]);
$inventory=LegacyCopy::run($legacy,$root,false);
ok($inventory['fields'][$year]===1 && !isset($inventory['directory']),'inventaire V3 en lecture seule');
$cloned=LegacyCopy::run($legacy,$root,true);
ok($cloned['dryRun'][$year]['history']===1 && !$old->one("SELECT 1 FROM sqlite_master WHERE name='exercises'"),'copie cohérente en WAL et simulation sur copie');
$count=count(glob($root.'/vault/*'));
rejects(409,fn()=>$s->tx(function() use ($s,$year,$dir) {
    Vault::put($s,$year,identifier(),$dir.'/documents/prive.pdf');
    throw new Problem(409,'Échec simulé');
}),'échec après dépôt');
ok(count(glob($root.'/vault/*'))===$count,'annulation de la pièce physique');
rejects(413,fn()=>Vault::inspect($root.'/absent.pdf'),'fichier absent');
