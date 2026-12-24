<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

// Quatre profils fictifs dans un répertoire neuf pour le test navigateur du carnet.
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$root=realpath($argv[1]??'');
$url=$argv[2]??'';
ensure($root && preg_match('/^cf-contacts-[a-zA-Z0-9_-]+$/D',basename($root))
    && count(scandir($root))===2 && preg_match('~^http://127\.0\.0\.1:[0-9]+$~D',$url),'Environnement de test attendu.');
$password=stream_get_contents(STDIN);
$s=new Store($root,true);
$s->installSchema();
LocalAccounts::installAdmin($s,'administrator@example.test','Élise Martin',$password);
$accounts=new LocalAccounts($s);
$admin=LocalAccounts::identity($accounts->user($s->one('SELECT id FROM accounts.users')['id']));
$profiles=[ProfileIds::COUNCIL=>'Conseil de test',ProfileIds::OWNER=>'Noé Petit',ProfileIds::MANAGER=>'Syndic de test'];
$id=Identity::LOCAL_MIN;
foreach ($profiles as $role=>$name) {
    if (++$id===$admin->id) $id++;
    $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',
        [$id,$name,$role.'@example.test',$role,password_hash($password,PASSWORD_ARGON2ID)]);
}
$portal=new Portal($s,$admin);
$year='2040-2041';
$portal->create(['id'=>$year,'title'=>'Résidence fictive','start'=>'2040-07-01','end'=>'2041-06-30']);
foreach (['En validation','Publié'] as $state) {
    $portal->transition($year,['state'=>$state,'rev'=>$s->year($year)['rev'],'confirm'=>true]);
}
$config=['storage'=>$root,'auth_mode'=>'local','portal'=>$url,'mail'=>false];
ensure(file_put_contents($root.'/config.php','<?php return '.var_export($config,true).';')!==false,'Configuration de test indisponible.');
