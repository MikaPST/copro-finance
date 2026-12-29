<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

// Recette par entrée standard dans le conteneur web jetable, après installation par HTTP.
// Les scripts de test restent hors de l’image et les écritures dans son volume privé.
$driver=getenv('TEST_COPRO_CONTACTS');
if (PHP_SAPI!=='cli' || getenv('COPRO_FINANCE_DOCKER')!=='1' || !in_array($driver,['sqlite','mariadb'],true)) exit(1);
require 'app/bootstrap.php';
$cfg=configuration();
ensure($cfg['portal']==='http://127.0.0.1:8080' && $cfg['auth_mode']==='local'
    && $cfg['database']['driver']===$driver && $cfg['storage']===realpath(Environment::get('STORAGE')),
    'Installation de test Docker attendue.');
$s=new Store($cfg['storage'],database:$cfg['database']);
$accounts=new LocalAccounts($s);
$users=$s->all('SELECT id,name,email,role FROM accounts.users');
ensure(count($users)===1 && $users[0]['name']==='Recette fictive' && $users[0]['email']==='admin@example.test'
    && $users[0]['role']==='administrator' && !$s->one('SELECT 1 FROM exercises LIMIT 1')
    && !$s->one('SELECT 1 FROM files LIMIT 1'),'Réservé à la base fictive neuve de la CI.');
$directory=$accounts->manage(LocalAccounts::identity($accounts->user($users[0]['id'])),'localUsers',[]);
ensure($directory['users'][0]['firstName']==='Recette' && $directory['users'][0]['lastName']==='fictive'
    && $directory['canInvite']===false,'Prénom, nom ou mode de remise incorrect après installation.');
$account=$accounts->user($users[0]['id']);
foreach (['Recette locale','Recette'] as $name) {
    $accounts->editProfile($account,'localProfileName',['rev'=>$account['rev'],'firstName'=>$name,'lastName'=>'fictive']);
    $account=$accounts->user($account['id']);
    $profile=$accounts->profile($account);
    ensure($profile['firstName']===$name && $profile['lastName']==='fictive' && $profile['role']==='Administrateur'
        && $profile['email']==='admin@example.test','Identité du premier compte local.');
}
ensure($s->hasTable('portal_contacts') && $s->one("SELECT 1 FROM schema_migrations WHERE version='021.sql'")
    && !$s->one('SELECT 1 FROM portal_contacts LIMIT 1'),'Migration 021 attendue sur un carnet vierge.');
$admin=LocalAccounts::identity($accounts->user($users[0]['id']));
$portal=new Portal($s,$admin);
$staff=new Contacts($portal);
// Identités sans moyen de connexion, indépendantes du compte créé par l’assistant.
$base=$admin->id<Identity::LOCAL_MIN+4?Identity::LOCAL_MIN+4:Identity::LOCAL_MIN;
$reader=static fn(int $id,string $role)=>new Contacts(new Portal($s,new Identity($base+$id,[$role],local:true)));
$owner=$reader(1,ProfileIds::OWNER);
$council=$reader(2,ProfileIds::COUNCIL);
$manager=$reader(3,ProfileIds::MANAGER);
$cards=static fn(Contacts $c)=>array_column($c->listing()['cards'],null,'kind');
$refused=static function(Contacts $actor,array $change,int $code): void {
    try { $actor->save($change); }
    catch (Problem $e) { if ($e->getCode()===$code) return; throw $e; }
    throw new \RuntimeException("Écriture acceptée malgré le refus $code attendu.");
};
$new=['id'=>'','rev'=>0,'op'=>'save','share'=>[]];
$pro=['kind'=>'professional','details'=>['company'=>'Atelier fictif','position'=>'Électricité','email'=>'atelier@example.test']]+$new;
$council->save($pro);
$tech=$cards($council)['professional'];
ensure(!$cards($owner) && $manager->listing()['cards']===[['kind'=>'professional','details'=>$tech['details']]]
    && !$manager->listing()['manage'],'Prestataire en lecture seule pour le syndic et invisible aux copropriétaires.');
$change=['id'=>$tech['id'],'rev'=>$tech['rev'],'details'=>['phone'=>'01 99 00 12 09']+$pro['details']]+$pro;
$refused($owner,$change,403);
$refused($manager,$pro,403);
$refused($manager,$change,403);
$refused($manager,['kind'=>'professional','op'=>'delete','id'=>$tech['id'],'rev'=>$tech['rev']],403);
$staff->save($change);
$refused($council,$change,409);
ensure($cards($manager)['professional']['details']['phone']==='01 99 00 12 09','Correction du prestataire visible au syndic.');
$staff->save(['kind'=>'syndic','details'=>['company'=>'Cabinet fictif','email'=>'cabinet@example.test']]+$new);
$owner->save(['kind'=>'personal','share'=>['council'],'details'=>[
    'firstName'=>'Lou','lastName'=>'Exemple','email'=>'personnel@example.test']]+$new);
$s->schema();
foreach ([$owner,$council,$staff,$manager] as $actor) {
    ensure($cards($actor)['syndic']['details']['email']==='cabinet@example.test','Cabinet visible par tous après relecture du schéma.');
}
ensure(isset($cards($council)['owner'],$cards($staff)['owner']) && !isset($cards($manager)['owner']),'Partage personnel réservé au groupe choisi et à l’administration.');

// La restauration des deux moteurs ouvre une copie SQLite dans un répertoire neuf.
$portal->create(['id'=>'2040-2041','title'=>'Résidence fictive','start'=>'2040-09-01','end'=>'2041-08-31']);
$backup=Backups::create($s);
$restored=Backups::restore($s,$backup['file']);
$copy=new Store($s->root.'/'.$restored['directory']);
ensure(array_column($copy->all('SELECT kind FROM portal_contacts ORDER BY kind'),'kind')===['professional','syndic']
    && !str_contains(file_get_contents($copy->root.'/finance.sqlite'),'personnel@example.test'),'Sauvegarde sans fiche personnelle.');
Backups::selectExercises($copy->db,['2040-2041']);
ensure(!$copy->one('SELECT 1 FROM portal_contacts LIMIT 1') && count($s->all('SELECT id FROM portal_contacts'))===3,
    'Le transfert exclut le carnet et préserve la base de départ.');
$current=$cards($staff)['professional'];
$council->save(['kind'=>'professional','op'=>'delete','id'=>$current['id'],'rev'=>$current['rev']]);
ensure(!isset($cards($manager)['professional']),'Retrait du prestataire visible au syndic.');
echo "Carnet Docker · $driver · schéma 021, droits, révisions, restauration et transfert vérifiés.",PHP_EOL;
