<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$count=0;
function check(bool $ok,string $label): void {
    global $count;
    if (!$ok) throw new \RuntimeException($label);
    $count++;
}
function refused(callable $fn,int $code): void {
    try {$fn();} catch (Problem $e) {check($e->getCode()===$code,$e->getMessage());return;}
    throw new \RuntimeException("Refus $code attendu");
}
function editRef(array $row,string $kind='personal'): array {
    return ['id'=>$row['id'],'rev'=>$row['rev'],'kind'=>$kind];
}
function byKind(Contacts $book,string $kind): array {
    return array_values(array_filter($book->listing()['cards'],fn($c)=>$c['kind']===$kind));
}
$root=sys_get_temp_dir().'/contacts-'.identifier();
if (!mkdir($root,0700)) exit(2);
$s=new Store($root,true);
$s->installSchema();
$password=identifier();
LocalAccounts::installAdmin($s,'gestion@example.test','Gestion de test',$password);
$accounts=new LocalAccounts($s);
$admin=LocalAccounts::identity($accounts->user($s->one('SELECT id FROM accounts.users')['id']));
$staff=new Contacts(new Portal($s,$admin));
$book=function(int $index,string $role) use ($s) {
    $id=Identity::LOCAL_MIN+$index;
    $s->run("INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)",
        [$id,'Membre fictif','test'.$index.'@example.test',$role,'!']);
    return new Contacts(new Portal($s,new Identity($id,[$role],local:true)));
};
$a=$book(1,ProfileIds::OWNER);
$b=$book(2,ProfileIds::OWNER);
$c=$book(3,ProfileIds::COUNCIL);
$syndic=$book(4,ProfileIds::MANAGER);
$person=['id'=>'','rev'=>0,'op'=>'save','kind'=>'personal','share'=>[],
    'details'=>['firstName'=>'Lise','lastName'=>'Exemple','email'=>'personnel@example.test','phone'=>'01 99 00 12 05']];
$pro=['kind'=>'professional','details'=>['company'=>'Atelier fictif','position'=>'Électricité','mobile'=>'+33 6 39 98 00 01']]+$person;
$agency=['kind'=>'syndic','details'=>['company'=>'Cabinet de test','email'=>'cabinet@example.test']]+$person;

// Premier accès après la mise à jour d'une résidence sans exercice.
$s->run('DROP TABLE portal_contacts');
$s->run("DELETE FROM schema_migrations WHERE version='021.sql'");
check(!$a->listing()['cards'] && !$s->hasTable('portal_contacts'),'Lecture sans écriture sur un schéma précédent');
$a->save($person);
$mine=$a->listing()['mine'];
check($mine['kind']==='owner' && !$mine['share'],'Fiche personnelle sans partage facultatif par défaut');
check(byKind($staff,'owner')[0]['member']===true,'Fiche non partagée visible et administrable');
foreach ([$c,$b,$syndic] as $other) {
    check(!$other->listing()['cards'],'Aucune liste implicite des utilisateurs');
    refused(fn()=>$other->save(editRef($mine)+$person),403);
    refused(fn()=>$other->save(editRef($mine)+['op'=>'delete']),403);
    refused(fn()=>$other->save(editRef($mine,'member')+$person),403);
}
refused(fn()=>$a->save($person),409);
refused(fn()=>$a->save(['account_id'=>123]+$person),422);
refused(fn()=>$a->save(['share'=>['owners']]+$person),403);
refused(fn()=>$syndic->save($person),403);
refused(fn()=>$a->save($pro),403);
refused(fn()=>$a->save($agency),403);
refused(fn()=>$staff->save(['kind'=>'member']+$person),422);
refused(fn()=>$staff->save(editRef($mine,'member')+['share'=>['syndic']]+$person),403);
refused(fn()=>$c->save(['share'=>['owners']]+$pro),403);
refused(fn()=>$c->save(['share'=>['syndic']]+$agency),403);
foreach ([['email'=>"a@example.test\nb@example.test"],['mobile'=>'x'],['phone'=>'123'],['account'=>5],['email'=>'','phone'=>'']] as $bad) {
    refused(fn()=>$b->save(['details'=>$bad+$person['details']]+$person),422);
}
$a->save(editRef($mine)+['share'=>['syndic']]+$person);
refused(fn()=>$a->save(editRef($mine)+$person),409);
check(count(byKind($staff,'owner'))===1 && !$c->listing()['cards'] && !$b->listing()['cards'],'Syndic et administration');
check(array_keys($syndic->listing()['cards'][0])===['kind','details'],'Aucun identifiant ou choix de partage transmis au lecteur');
$a->save(editRef($a->listing()['mine'])+['share'=>['council']]+$person);
check(!byKind($syndic,'owner') && count(byKind($c,'owner'))===1 && !byKind($b,'owner'),'Retrait syndic et partage conseil');
$c->save(['share'=>['owners','syndic']]+$person);
check(count(byKind($a,'council'))===1 && count(byKind($syndic,'council'))===1 && count(byKind($staff,'council'))===1,'Groupes du conseiller indépendants');
$before=$c->listing()['mine'];
$staff->save(editRef($before,'member')+['details'=>['firstName'=>'Lou']+$person['details']]+$person);
$after=$c->listing()['mine'];
check($after['details']['firstName']==='Lou' && $after['kind']==='council' && !$after['share'],'Correction administrative sans transfert de profil');
check(!byKind($syndic,'council') && !byKind($a,'council'),'Accord à renouveler après correction');
refused(fn()=>$c->save(editRef($before)+$person),409);
$c->save(editRef($after)+['share'=>['syndic']]+$person);
$staff->save(editRef($c->listing()['mine'],'member')+['op'=>'delete']);
check(!$c->listing()['mine'] && !byKind($syndic,'council'),'Suppression administrative sans suppression du compte');
$c->save($pro);
$tech=byKind($c,'professional')[0];
check(!byKind($a,'professional') && byKind($staff,'professional')[0]['id']===$tech['id'],'Prestataire géré par le conseil et l’administration, invisible aux copropriétaires');
check(byKind($syndic,'professional')===[['kind'=>'professional','details'=>$tech['details']]] && !$syndic->listing()['manage'],'Prestataire visible en lecture seule par le syndic');
refused(fn()=>$syndic->save($pro),403);
refused(fn()=>$syndic->save(editRef($tech,'professional')+$pro),403);
refused(fn()=>$syndic->save(editRef($tech,'professional')+['op'=>'delete']),403);
refused(fn()=>$staff->save(editRef($tech,'member')+['op'=>'delete']),403);
refused(fn()=>$staff->save(editRef($tech,'syndic')+$agency),403);
refused(fn()=>$b->save(editRef($tech)+$person),403);
$staff->save($agency);
foreach ([$staff,$c,$a,$b,$syndic] as $reader) {
    $agencies=byKind($reader,'syndic');
    check(count($agencies)===1 && $agencies[0]['details']['email']==='cabinet@example.test','Cabinet visible à tous dès la création');
}
unset($reader);
check(!isset(byKind($a,'syndic')[0]['id']) && !isset(byKind($syndic,'syndic')[0]['id']),'Cabinet en lecture seule pour le syndic et les copropriétaires');
$row=byKind($c,'syndic')[0];
$c->save(editRef($row,'syndic')+['details'=>['phone'=>'01 99 00 12 09']+$agency['details']]+$agency);
check(byKind($syndic,'syndic')[0]['details']['phone']==='01 99 00 12 09','Correction visible dans l’espace syndic');
refused(fn()=>$a->save(editRef($row,'syndic')+$agency),403);
refused(fn()=>$syndic->save(editRef($row,'syndic')+$agency),403);
refused(fn()=>$c->save(editRef($row,'syndic')+['share'=>['owners']]+$agency),403);
$update=function(string $role,bool $enabled=true) use ($accounts,$admin,$password){
    $user=$accounts->user(Identity::LOCAL_MIN+1);
    $accounts->manage($admin,'localUserUpdate',['role'=>$role,'enabled'=>$enabled,'adminPassword'=>$password]+$user);
};
$update(ProfileIds::COUNCIL);
check(byKind($staff,'council')[0]['id']===$mine['id'],'Changement de mandat visible en administration');
$promoted=new Contacts(new Portal($s,LocalAccounts::identity($accounts->user(Identity::LOCAL_MIN+1))));
$now=$promoted->listing()['mine'];
check($now['kind']==='council' && $now['id']===$mine['id'] && !$now['share'],'Promotion locale sans transfert de partage');
$mandate=['details'=>['position'=>'Vice-présidente']+$person['details']]+$person;
$promoted->save(editRef($now)+['share'=>['owners']]+$mandate);
check($promoted->listing()['mine']['details']['position']==='Vice-présidente','Fonction du conseil conservée');
refused(fn()=>$b->save($mandate),422);
$update(ProfileIds::OWNER);
check($a->listing()['mine']['kind']==='owner' && !$a->listing()['mine']['share'],'Retour copropriétaire');
check(!isset($a->listing()['mine']['details']['position']),'Fin de mandat sans ancienne fonction');
$a->save(editRef($a->listing()['mine'])+['share'=>['syndic']]+$person);
$update(ProfileIds::OWNER,false);
check(byKind($staff,'inactive')[0]['id']===$mine['id'],'Désactivation locale et maintien pour administration');
check(!byKind($syndic,'owner'),'Désactivation locale');
$portal=new Portal($s,$admin);
$portal->create(['id'=>'2040-2041','title'=>'Résidence fictive','start'=>'2040-09-01','end'=>'2041-08-31']);
$backup=Backups::create($s);
$zip=new \ZipArchive();
check($zip->open($root.'/backups/'.$backup['file'])===true,'Sauvegarde lisible');
$bytes=$zip->getFromName('finance.sqlite');
$zip->close();
check(!str_contains($bytes,'personnel@example.test') && str_contains($bytes,'cabinet@example.test'),'Sauvegarde sans fiches personnelles');
file_put_contents($root.'/check.sqlite',$bytes);
$selected=new \PDO('sqlite:'.$root.'/check.sqlite');
Backups::selectExercises($selected,['2040-2041']);
check(!$selected->query('SELECT 1 FROM portal_contacts')->fetchColumn(),'Aucune fiche dans un transfert d’exercice');
check(!str_contains(encode($s->all('SELECT * FROM audit')),'personnel@example.test'),'Aucune coordonnée dans le journal');

// Le portail ne communique aucun détail de fiche à WordPress.
$client=new class extends OidcClient {
    public array $versions=[];
    public bool $offline=false;
    public function __construct() {}
    public function contactBindings(array $subjects): array {
        if ($this->offline) throw new Problem(502,'Indisponible');
        return array_intersect_key($this->versions,array_flip($subjects));
    }
};
$issuer='https://residence.example.test';
$wp=function(int $id,string $role) use ($s,$client,$issuer) {
    $account=Identity::OIDC_MIN+$id;
    $sub=identifier();
    $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[$account,$issuer,$sub,$id,$role]);
    $client->versions[$sub]=['version'=>identifier(),'role'=>$role];
    return new Contacts(new Portal($s,new Identity($account,[$role],oidc:true)),$client,$issuer);
};
$owner=$wp(1,ProfileIds::OWNER);
$viewer=$wp(2,ProfileIds::COUNCIL);
$manager=$wp(3,ProfileIds::MANAGER);
check(byKind($manager,'professional')===byKind($syndic,'professional') && !byKind($owner,'professional'),'Même visibilité des prestataires avec WordPress et les comptes locaux');
$shared=['share'=>['council']]+$person;
$owner->save($shared);
check(count(byKind($viewer,'owner'))===1 && !byKind($c,'owner'),'Aucune confusion des modes de connexion');
$client->offline=true;
check(!$owner->listing()['canShare'] && !byKind($viewer,'owner') && $owner->listing()['mine']!==null,'Connect indisponible');
check(count(byKind($owner,'syndic'))===1,'Le cabinet reste accessible si la vérification des partages est indisponible');
refused(fn()=>$owner->save(editRef($owner->listing()['mine'])+$shared),409);
$client->offline=false;
$client->versions[array_key_first($client->versions)]['version']=identifier();
check(!byKind($viewer,'owner') && !$owner->listing()['mine']['share'],'Retrait et retour sans réactivation silencieuse');
$owner->save(editRef($owner->listing()['mine'])+['op'=>'delete']);
check($owner->listing()['mine']===null,'Suppression personnelle');
$staff->save(editRef($tech,'professional')+['op'=>'delete']);
check(!byKind($c,'professional') && !byKind($manager,'professional') && !byKind($syndic,'professional'),'Suppression professionnelle visible aussi pour le syndic');
$selected=null;
unset($other,$owner,$viewer,$manager,$portal,$wp,$book,$accounts,$update,$staff,$a,$b,$c,$syndic,$promoted,$s);
gc_collect_cycles();
unlink($root.'/backups/'.$backup['file']);
rmdir($root.'/backups');
foreach (['accounts.sqlite','finance.sqlite','check.sqlite'] as $file) unlink($root.'/'.$file);
if (is_file($root.'/local-access.sqlite')) unlink($root.'/local-access.sqlite');
if (!rmdir($root)) throw new \RuntimeException('Le dossier temporaire du carnet contient encore des fichiers.');
echo "Carnet · $count contrôles de droits, de confidentialité et de reprise validés.",PHP_EOL;
