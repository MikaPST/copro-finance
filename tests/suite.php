<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$n=0;
function ok(bool $pass,string $label): void {
    global $n;
    if (!$pass) throw new \RuntimeException('ÉCHEC '.$label);
    echo 'OK ',++$n,' ', $label,PHP_EOL;
}
function rejects(int $code,callable $fn,string $label): void {
    try {$fn();} catch (Problem $e) {ok($e->getCode()===$code,$label.' ('.$e->getCode().')');return;}
    throw new \RuntimeException('Refus absent : '.$label);
}
$root=dirname(__DIR__).'/.tools/test-'.identifier();
$year='2040-2041';
$dir=$root.'/exercises/'.$year;
mkdir($dir.'/documents',0700,true);
$v=decode(file_get_contents(__DIR__.'/fixtures/analyse.example.json'));
$v['items'][0]['notes']='SECRET_INITIAL';
$v['items'][0]['answer']='réponse de départ';
$v['generalNotes']='SECRET_GENERAL';
$v['documentChecks'][0]=true;
$v['sources']=['Pièce interne'=>'prive.pdf'];
$v['items'][0]['references']=[['file'=>'prive.pdf','page'=>1,'label'=>'Annexe confidentielle']];
file_put_contents($dir.'/documents/prive.pdf',"%PDF-1.4\n%Document fictif\n%%EOF");
file_put_contents($dir.'/analyse.json',encode($v));
$s=new Store($root,true);
$s->db->exec('CREATE TABLE fields(exercise TEXT,field TEXT,value TEXT,rev INTEGER,PRIMARY KEY(exercise,field));CREATE TABLE history(exercise TEXT,field TEXT,value TEXT,author INTEGER,changed TEXT,rev INTEGER)');
foreach (['1:answer'=>'','doc:0'=>false,'1:notes'=>'SECRET_SQL','1:status'=>'En cours'] as $f=>$val) {
    $s->run('INSERT INTO fields VALUES(?,?,?,?)',[$year,$f,encode($val),7]);
    $s->run('INSERT INTO history VALUES(?,?,?,?,?,?)',[$year,$f,encode($val),17,'2040-01-05T00:00:00Z',7]);
}
$before=$s->all('SELECT * FROM history');
ok(Migration::run($s,true)[$year]['fields']===4 && !$s->one("SELECT 1 FROM sqlite_master WHERE name='exercises'") && !is_dir($root.'/vault'),'simulation sans schéma ni pièce ajoutée');
ok(Migration::run($s,false)[$year]['history']===4 && $s->all('SELECT exercise,field,value,author,changed,rev FROM history')===$before,'historique inchangé');
ok(!$s->one('SELECT rowid FROM history WHERE author_name IS NOT NULL OR author_role IS NOT NULL'),
    'auteurs V3 conservés sans identité rétroactive');
ok(Migration::run($s,false)[$year]['result']==='inchangé' && count($s->all('SELECT * FROM files'))===1,'migration idempotente');
$fields=Fields::read($s,$year,$v);
ok($fields['doc:0']['value']===false && $fields['1:answer']['value']==='' && $fields['1:answer']['author']===17 && $fields['1:answer']['rev']===7,'surcharges vides, auteur et révision');
$admin=new Identity(1,['administrator']);
$editor=new Identity(2,['copro_finance_coproprietaire','copro_finance_conseil_syndical']);
$reader=new Identity(3,['copro_finance_coproprietaire']);
$agItem=['title'=>'Éclairage du hall','date'=>'2041-01-10','proposal'=>'Comparer les devis'];
$agMinimal=Records::validate($s,$year,'assembly',$agItem);
ok($agMinimal===($agItem+['share'=>false]),
    'AG · sujet et proposition datés, sans origine ni PDF, privés par défaut');
ok(Records::validate($s,$year,'assembly',$agMinimal,true)===$agMinimal,'AG · relecture sans origine');
ok(Records::validate($s,$year,'assembly',$agItem+['source'=>'Réunion du conseil'],true)['source']==='Réunion du conseil',
    'AG · origine antérieure conservée');
rejects(422,fn()=>Records::validate($s,$year,'assembly',$agItem+['document'=>identifier()]),'AG · PDF inconnu');
rejects(422,fn()=>Records::validate($s,$year,'assembly',array_diff_key($agItem,['proposal'=>1])),'AG · proposition obligatoire');
rejects(422,fn()=>Records::validate($s,$year,'budget',['category'=>'Entretien','version'=>'Initial','amount'=>'120','date'=>'2041-01-10']),
    'Budget · origine toujours obligatoire');
foreach ([[],['subscriber'],['contributor'],['editor'],['author'],['subscriber','contributor'],
    ['subscriber','editor'],['conseiller_syndical'],['copro_finance_syndic','administrator'],
    ['copro_finance_syndic','subscriber'],['copro_finance_syndic','copro_finance_coproprietaire'],['copro_finance_syndic','copro_finance_conseil_syndical']] as $roles) {
    rejects(403,fn()=>new Identity(4,$roles),'rôle non admis · '.implode(' + ',$roles));
}
ok((new Identity(3,['subscriber','copro_finance_coproprietaire']))->roleLabel==='Copropriétaire',
    'rôle Copropriétaire attribué à un ancien abonné');
ok((new Identity(2,['contributor','copro_finance_conseil_syndical']))->edit,
    'rôle Conseil syndical attribué à un ancien contributeur');
$syndicUser=new Identity(4,['copro_finance_syndic']);
ok($syndicUser->syndic && !$syndicUser->admin && !$syndicUser->edit && $syndicUser->roleLabel==='Syndic','profil du syndic distinct des copropriétaires et du conseil');
ok($admin->roleLabel==='Administrateur' && $editor->roleLabel==='Conseil syndical' && $reader->roleLabel==='Copropriétaire','statuts des trois profils et priorité du Conseil');
ok(Access::mode(['auth_mode'=>'local'])==='local' && Access::mode(['auth_mode'=>'wordpress_oidc'])==='wordpress_oidc','Deux modes de connexion explicites');
foreach ([[],['auth_mode'=>'wordpress'],['auth_mode'=>'wordpress_strict'],['auth_mode'=>'invalid']] as $cfg) {
    rejects(503,fn()=>Access::mode($cfg),'Aucun repli sur une session ou un autre fournisseur');
}
$save=fn($u,$f,$v,$r)=>$s->tx(fn()=>Fields::save($s,$u,$year,['field'=>$f,'value'=>$v,'rev'=>$r]));
rejects(403,fn()=>$save($reader,'1:answer','test',7),'lecteur');
ok($save($editor,'1:answer','test',7)['rev']===8,'édition du Conseil');
rejects(409,fn()=>$save($admin,'1:answer','écrasement',7),'concurrence même champ');
ok($save($admin,'1:status','Traité',7)['rev']===8,'champs distincts');
rejects(422,fn()=>$save($admin,'doc:0','true',7),'type booléen');
rejects(404,fn()=>Vault::child($dir,'../analyse.json'),'chemin transversal');
rejects(422,fn()=>Vault::inspect($dir.'/analyse.json'),'type non PDF');
foreach (glob(__DIR__.'/lot*.php') as $test) require $test;
echo "$n contrôles validés\n";
