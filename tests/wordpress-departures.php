<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
require 'app/bootstrap.php';
$driver=getenv('TEST_COPRO_DEPARTURES');
if ($driver!==false) {
    $installed=configuration();
    ensure(Environment::get('DOCKER')==='1' && in_array($driver,['sqlite','mariadb'],true)
        && $installed['auth_mode']==='local' && $installed['portal']==='http://127.0.0.1:8589'
        && $installed['storage']===realpath(Environment::get('STORAGE'))
        && $installed['database']['driver']===$driver,'Conteneur de recette attendu.');
    $s=new Store($installed['storage'],database:$installed['database']);
    new LocalAccounts($s); // Rattacher la base des comptes dans ce nouveau processus SQLite.
    ensure(array_column($s->all('SELECT email FROM accounts.users'),'email')===['admin@example.test']
        && array_column($s->all('SELECT id FROM exercises'),'id')===['2040-2041']
        && !$s->one('SELECT id FROM oidc_accounts LIMIT 1') && !$s->one('SELECT id FROM records LIMIT 1'),
        'Réservé au conteneur fictif du carnet.');
} else {
    $root=sys_get_temp_dir().'/departures-'.identifier();
    ensure(mkdir($root,0700),'Répertoire neuf attendu.');
    $s=new Store($root,true);
    $s->installSchema();
}
final class DepartureFixture extends OidcClient {
    public string $mode='ok';
    public array $retired=[];
    public int $calls=0;
    protected function request(string $endpoint,#[\SensitiveParameter] array $headers=[],
        #[\SensitiveParameter] ?array $form=null): array {
        ensure($endpoint==='membership' && $form['purpose']==='departures' && count($headers)===1,'Requête inattendue.');
        ++$this->calls;
        $pairs=explode(',',$form['accounts']);
        ensure(count($pairs)<=64 && count(array_unique(array_map('intval',$pairs)))===count($pairs),'Lot invalide.');
        if ($this->mode==='offline') throw new Problem(503,'Indisponible');
        $list=array_map(static fn($v)=>explode(':',$v)[1],$pairs);
        return ['challenge'=>$this->mode==='stale'?'':$form['challenge'],'retired'=>match($this->mode){
            'foreign'=>[identifier()], 'duplicate'=>[$list[0],$list[0]],
            default=>array_values(array_intersect($this->retired,$list)),
        }];
    }
}
function refused(callable $fn,int $code): void {
    try {$fn();} catch (Problem $e) {ensure($e->getCode()===$code,'Refus inattendu.');return;}
    throw new \LogicException('Un refus était attendu.');
}
$issuer='https://login.example.test';
$clientId=identifier();
$secret=bin2hex(random_bytes(32));
$cfg=['portal'=>'https://finance.example.test','auth_mode'=>'wordpress_oidc',
    'oidc'=>['issuer'=>$issuer,'client_id'=>$clientId,'client_secret'=>$secret]];
$client=new DepartureFixture($cfg['oidc'],$cfg['portal']);
$id=Identity::OIDC_MIN+12;
$year='2050-2051';
$sub=identifier();
$add=static fn(int $account,int $wp,string $subject)=>$s->run(
    'INSERT INTO oidc_accounts(id,issuer,subject,wp_id,last_role) VALUES(?,?,?,?,?)',
    [$account,$issuer,$subject,$wp,Identity::COUNCIL_ROLE]);
$add($id,12,$sub);
$add($id+1,12,identifier());
$s->run('INSERT INTO exercises(id,title,initial) VALUES(?,?,?)',[$year,'Recette fictive','{}']);
$s->run('INSERT INTO records(exercise,kind,id,data,rev,author,changed) VALUES(?,?,?,?,?,?,?)',
    [$year,'expense',identifier(),'{"montant":1234}',1,$id,now()]);
$s->run("UPDATE exercises SET actual_status='Complet' WHERE id=?",[$year]);
$s->run('INSERT INTO audit(exercise,action,target,author,changed,result,author_name) VALUES(?,?,?,?,?,?,?)',
    [$year,'contact.creation','compte:'.$id,$id,now(),'OK','Personne fictive']);
$s->run('INSERT INTO preferences(user) VALUES(?)',[$id]);
$s->run('INSERT INTO notifications(user,exercise,target,due) VALUES(?,?,?,?)',[$id,$year,'x',now()]);
$s->run('INSERT INTO exercise_reopen_access(exercise,member) VALUES(?,?)',[$year,$id]);
$s->run('INSERT INTO review_drafts(exercise,actor,slot,revision,expires,sealed) VALUES(?,?,?,?,?,?)',
    [$year,$id,hash('sha256','draft'),identifier(),time()+60,'x']);
$s->run('INSERT INTO portal_contacts(id,account_id,kind,details) VALUES(?,?,?,?)',
    [identifier(),$id,'council','{"position":"Vice-présidente"}']);
$s->run('INSERT INTO oidc_sessions(digest,account,expires,role,secret) VALUES(?,?,?,?,?)',
    [hash('sha256','session'),$id,time()+600,Identity::COUNCIL_ROLE,'x']);
foreach ([$id,$id+1] as $account) {
    $s->run('INSERT INTO mcp_read_access(admin,grant_id,token_hash,expires) VALUES(?,?,?,?)',
        [$account,identifier(),hash('sha256',(string)$account),time()+600]);
}
$s->run('INSERT INTO mcp_grant_options(admin,issuer,delegated,claimed,policy) VALUES(?,?,?,?,?)',[$id+1,$id,1,1,'{}']);
$client->mode='offline';
WordPressDepartures::refresh($s,$client,$issuer,true);
foreach (['stale','foreign','duplicate'] as $mode) {
    $client->mode=$mode;
    refused(fn()=>WordPressDepartures::sync($s,$client,$issuer),502);
}
$key=hash_hmac('sha256','copro-finance:departure:v1:'.$clientId,$secret,true);
$send=static function(string $body,string $extra='') use ($key,$issuer,$cfg,$s) {
    $mac=hash_hmac('sha256',$issuer."\n".$cfg['portal']."\n".$body,$key);
    WordPressDepartures::notice($s,$cfg,$body.$extra,$mac);
};
$event=['time'=>time(),'wp_id'=>12,'sub'=>$sub];
refused(fn()=>$send(encode($event),' '),403);
refused(fn()=>$send(encode(['time'=>time()-310]+$event)),403);
$send(encode(['wp_id'=>13]+$event));
$send(encode(['sub'=>identifier()]+$event));
ensure($s->one('SELECT id FROM portal_contacts WHERE account_id=?',[$id])!==null,'Départ non confirmé.');
$send(encode($event));
$send(encode($event));
foreach (['oidc_accounts'=>'id','oidc_sessions'=>'account','mcp_read_access'=>'admin',
    'exercise_reopen_access'=>'member','portal_contacts'=>'account_id','review_drafts'=>'actor',
    'preferences'=>'user','notifications'=>'user'] as $table=>$field) {
    ensure(!$s->one("SELECT 1 FROM $table WHERE $field=?",[$id]),'Trace résiduelle dans '.$table);
}
ensure(!$s->one('SELECT 1 FROM mcp_read_access WHERE admin=?',[$id+1])
    && $s->one('SELECT 1 FROM oidc_accounts WHERE id=?',[$id+1])
    && $s->one("SELECT 1 FROM audit WHERE author=-1 AND author_name='Ancien membre' AND target='Ancien membre'")
    && $s->one("SELECT 1 FROM exercises WHERE id=? AND actual_status='Complet'",[$year])
    && $s->one('SELECT data FROM records WHERE exercise=? AND author=-1',[$year])['data']==='{"montant":1234}',
    'Délégation, compte réattribué, historique ou comptabilité incorrects.');
for ($n=1;$n<=65;++$n) {
    $subject=identifier();
    $add($id+1+$n,100+$n,$subject);
    if ($n===65) $client->retired[]=$subject;
}
$client->mode='ok';
$client->calls=0;
ensure(WordPressDepartures::sync($s,$client,$issuer)===1 && $client->calls===2
    && !$s->one('SELECT 1 FROM oidc_accounts WHERE wp_id=165'),'Rattrapage multi-lots incorrect.');
echo 'Départs WordPress · notification, rejeu, erreur réseau, lots, délégations et conservation des charges vérifiés.',PHP_EOL;
