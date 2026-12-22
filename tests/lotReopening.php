<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $base=$root.'/reopening';
    mkdir($base,0700);
    $s=new Store($base,true);
    $s->installSchema();
    $accounts=new LocalAccounts($s,true);
    $cfg=['auth_mode'=>'local'];
    $roles=['administrator',Identity::COUNCIL_ROLE,Identity::COUNCIL_ROLE,'copro_finance_coproprietaire','copro_finance_syndic'];
    foreach ($roles as $i=>$role) {
        $id=Identity::LOCAL_MIN+$i+1;
        $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',
            [$id,'Fictif '.$i,'conseil'.$i.'@example.invalid',$role,'inutilisé']);
        $portals[]=new Portal($s,LocalAccounts::identity($accounts->user($id)));
    }
    [$admin,$member,$other,$reader,$syndic]=$portals;
    $first='2041-2042';
    $second='2042-2043';
    $transition=fn($p,$year,$state,$opts=[])=>$s->tx(fn()=>$p->transition($year,$opts+[
        'rev'=>$s->year($year)['rev'],'state'=>$state,'confirm'=>true]));
    foreach ([$first,$second] as $year) {
        $admin->create(['id'=>$year,'title'=>'Vérification','start'=>substr($year,0,4).'-10-01','end'=>substr($year,5).'-09-30']);
        $s->tx(fn()=>Records::save($admin,$year,['kind'=>'budget','rev'=>0,'data'=>['category'=>'Eau','version'=>'Initial',
            'date'=>substr($year,0,4).'-11-01','amount'=>'327,52','source'=>'Exemple']]));
        $transition($admin,$year,'En validation');
        $transition($admin,$year,'Publié');
    }
    $settings=fn($p)=>ExerciseReopening::settings($p,$first,$cfg);
    $save=fn($p,$ids,$opts=[])=>$s->tx(fn()=>ExerciseReopening::save($p,$first,$cfg,$opts+['members'=>$ids,
        'rev'=>$s->year($first)['rev'],'confirm'=>true,'before'=>$settings($admin)['selected']]));
    $before=$s->year($first);
    $public=$reader->view($first);
    $amounts=Finance::totals($admin->view($first));
    $snapshots=$s->all('SELECT * FROM publications ORDER BY exercise,rev');
    $one=$member->user->id;
    $two=$other->user->id;
    $s->db->exec("DROP TABLE exercise_reopen_access; DELETE FROM schema_migrations WHERE version='020.sql'");
    ok($settings($admin)['selected']===[] && array_column($settings($admin)['members'],'id')===[$one,$two],
        'sans migration, liste du conseil limitée aux comptes actifs et aucun droit implicite');
    foreach ([$member,$other,$reader,$syndic] as $p) {
        rejects(403,fn()=>$settings($p),'liste des membres réservée à l’administration');
        rejects(403,fn()=>$save($p,[$one]),'délégation réservée à l’administration');
        rejects(403,fn()=>$transition($p,$first,'Brouillon'),'réouverture interdite par défaut');
    }
    rejects(422,fn()=>$transition($admin,$first,'Brouillon',['confirm'=>false]),'accord explicite même pour un administrateur');
    rejects(409,fn()=>$transition($admin,$first,'Brouillon',['rev'=>1]),'publication obsolète');
    rejects(422,fn()=>$save($admin,[$one],['confirm'=>false]),'accord explicite pour une délégation');
    rejects(409,fn()=>$save($admin,[$one],['rev'=>1]),'exercice modifié avant la délégation');
    rejects(403,fn()=>$save($admin,[$reader->user->id]),'aucune délégation à un copropriétaire');
    rejects(403,fn()=>$save($admin,[(string)$one]),'identifiant de compte strict');
    $save($admin,[$two,$one]);
    ok($settings($admin)['selected']===[$one,$two] && $s->year($first)===$before,'sélection multiple sans modification des comptes');
    rejects(409,fn()=>$save($admin,[],['before'=>[]]),'protection des modifications simultanées');
    $save($admin,[$one]);
    rejects(403,fn()=>$transition($other,$first,'Brouillon'),'révocation immédiate');
    rejects(403,fn()=>$transition($member,$second,'Brouillon'),'délégation limitée à un exercice');
    rejects(403,fn()=>$transition($member,$first,'Archivé'),'aucun droit d’archivage');
    rejects(403,fn()=>$transition($member,$first,'Publié',['refresh'=>true]),'aucun droit de publication');
    rejects(403,fn()=>$member->metadata($first,[]),'aucun droit de modifier la période');
    rejects(422,fn()=>$transition($member,$first,'Brouillon',['confirm'=>false]),'accord explicite du membre choisi');
    rejects(409,fn()=>$transition($member,$first,'Brouillon',['rev'=>1]),'révision contrôlée pour le conseil');
    $transition($member,$first,'Brouillon');
    ok($s->year($first)===array_replace($before,['state'=>'Brouillon','rev'=>$before['rev']+1])
        && $amounts===Finance::totals($admin->view($first)),'seuls le statut et la révision changent');
    ok($reader->view($first)===$public && $reader->years()[1]['state']==='Publié' &&
        $s->all('SELECT * FROM publications ORDER BY exercise,rev')===$snapshots,'même instantané pour le lecteur');
    ok(!ExerciseLifecycle::state($admin,$first)['canDelete'] && !ExerciseReopening::allowed($s,$first,$other->user)
        && !ExerciseReopening::allowed($s,$first,$member->user),'délégations consommées et suppression interdite');
    ok((int)$s->one("SELECT author FROM audit WHERE exercise=? AND action='Retour en brouillon'",[$first])['author']===$one,
        'auteur de la réouverture tracé');
    rejects(409,fn()=>$transition($admin,$first,'Publié'),'validation toujours nécessaire');
    rejects(409,fn()=>$save($admin,[$one]),'pas de délégation sur un brouillon');
    $transition($admin,$first,'En validation');
    rejects(403,fn()=>$transition($member,$first,'Brouillon'),'validation réservée aux administrateurs');
    $transition($admin,$first,'Publié');
    rejects(403,fn()=>$transition($member,$first,'Brouillon'),'aucun report sur une autre publication');
    $save($admin,[$one]);
    ExerciseReopening::invalidateAccount($s,$one);
    rejects(403,fn()=>$transition($member,$first,'Brouillon'),'délégation invalidée en cas de changement du compte');
    $wp=['auth_mode'=>'wordpress_oidc','oidc'=>['issuer'=>'https://conseil.example.org',
        'client_id'=>str_repeat('a',16),'client_secret'=>str_repeat('b',48)]];
    $wpId=Identity::OIDC_MIN+3;
    $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[$wpId,$wp['oidc']['issuer'],'fictif',309,Identity::COUNCIL_ROLE]);
    $wpAdmin=new Portal($s,new Identity(Identity::OIDC_MIN+1,['administrator'],oidc:true));
    $wpMember=new Portal($s,new Identity($wpId,[Identity::COUNCIL_ROLE],oidc:true));
    $wpSettings=ExerciseReopening::settings($wpAdmin,$first,$wp);
    ok($wpSettings['members']===[['id'=>$wpId,'name'=>'WordPress n° 309']],'annuaire limité au site WordPress actif');
    $s->tx(fn()=>ExerciseReopening::save($wpAdmin,$first,$wp,['confirm'=>true,'rev'=>$wpSettings['rev'],'members'=>[$wpId],'before'=>[]]));
    rejects(403,fn()=>$transition(new Portal($s,new Identity($wpId,['copro_finance_coproprietaire'],oidc:true)),$first,'Brouillon'),
        'un identifiant autorisé ne suffit pas sans le rôle du conseil');
    $transition($wpMember,$first,'Brouillon');
    ok($s->year($first)['state']==='Brouillon','conseiller WordPress fictif habilité');
    $transition($admin,$second,'Archivé');
    rejects(409,fn()=>$transition($admin,$second,'Brouillon'),'archive protégée');
})($root);
