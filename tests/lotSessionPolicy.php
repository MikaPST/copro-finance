<?php
declare(strict_types=1);
namespace CoproFinance;

(static function (string $dir): void {
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->installSchema();
    $s->db->exec("DROP TABLE portal_session_policy; DELETE FROM schema_migrations WHERE version='018.sql'");
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $save=fn($minutes,$rev)=>$s->tx(fn()=>SessionPolicy::save($admin,['minutes'=>$minutes,'rev'=>$rev]));
    $now=time();
    ok(SessionPolicy::cutoff($s,$now)>=$now-1800,'la mise à jour ne réactive pas les anciennes sessions expirées');
    SessionPolicy::prepare($s);
    ok(SessionPolicy::settings($s)===['minutes'=>360,'rev'=>0],'six heures proposées sur une installation existante');
    // Installation antérieure à la session simulée.
    $s->run("UPDATE schema_migrations SET changed=? WHERE version='018.sql'",[gmdate('c',$now-86400)]);
    rejects(403,fn()=>SessionPolicy::save($cs,['minutes'=>30,'rev'=>0]),'réglage réservé à l’administration');
    foreach ([0,14,31,361,'30',true,null] as $choice) {
        rejects(422,fn()=>$save($choice,0),'durée invalide refusée');
    }
    $accounts=new LocalAccounts($s,true);
    $auth=new LocalAuth($s,$accounts);
    $session=new \ReflectionMethod(LocalAuth::class,'session');
    $id=Identity::LOCAL_MIN+1;
    $s->run("INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until)
        VALUES(?,'Test','local@example.test','administrator','!',0)",[$id]);
    $original=$_COOKIE;
    try {
        $cookie=bin2hex(random_bytes(32));
        $_COOKIE['__Host-CoproFinance']=$cookie;
        $s->run('INSERT INTO accounts.sessions(digest,account,rev,created,last_seen) VALUES(?,?,1,?,?)',
            [hash('sha256',$cookie),$id,$now-24000,$now-21540]);
        ok($session->invoke($auth,false)!==null,'un compte local reste connecté après 5 h 59 sans activité');
        ok((int)$s->one('SELECT last_seen FROM accounts.sessions')['last_seen']===$now-21540
            && !SessionPolicy::activeRequest('state',false) && !SessionPolicy::activeRequest('syndicList',false)
            && !SessionPolicy::activeRequest('syndicInbox',false) && !SessionPolicy::activeRequest('branding',false)
            && !SessionPolicy::activeRequest('mcpSettings',false) && SessionPolicy::activeRequest('sessionActivity',true),
            'aucune prolongation par les actualisations automatiques ou les réglages chargés en différé');
        $s->run('UPDATE accounts.sessions SET last_seen=?',[$now-21600]);
        ok($session->invoke($auth,true)===null,'reconnexion après six heures même à la reprise de la saisie');
        $s->run('UPDATE accounts.sessions SET last_seen=?',[$now-3600]);
        ok($session->invoke($auth,true)!==null && $s->one('SELECT last_seen FROM accounts.sessions')['last_seen']>=$now,
            'la saisie avant expiration repousse le délai');
        $s->run('UPDATE accounts.sessions SET created=?',[$now-28800]);
        ok($session->invoke($auth,true)===null,'limite absolue de huit heures même en activité');
        $s->run('UPDATE accounts.sessions SET created=?,last_seen=?',[$now-2000,$now-1000]);
        ok($save(15,0)===['minutes'=>15,'rev'=>1],'délai réduit par l’administrateur');
        rejects(409,fn()=>$save(360,0),'choix périmé refusé');
        $save(360,1);
        ok($session->invoke($auth,false)===null,'rallonger le délai ne réactive pas une session déjà expirée');
        ok((int)$s->one('SELECT count(*) AS n FROM audit')['n']===2,'seules les modifications effectives sont tracées');
    } finally {$_COOKIE=$original;}
})($root.'/session-policy');
