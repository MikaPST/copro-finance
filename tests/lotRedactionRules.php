<?php
declare(strict_types=1);
namespace CoproFinance;

// Installation 015 et copies fictives. Les accords ne survivent qu'à un dépôt confirmé.
(static function(string $dir): void {
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->installSchema();
    $s->db->exec("DROP TABLE document_redactions; DELETE FROM schema_migrations WHERE version='016.sql'");
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $admin=new Portal($s,new Identity(1,['administrator']));
    $year='2040-2041';
    $next='2041-2042';
    foreach ([$year,$next] as $id) {
        $s->tx(fn()=>$admin->create(['id'=>$id,'title'=>'Test masquage','start'=>substr($id,0,4).'-10-01','end'=>substr($id,5).'-09-30']));
    }
    $pdf=$dir.'/test.pdf';
    $make=static function(string $name) use ($pdf): string {
        file_put_contents($pdf,"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 2 /Kids [3 0 R 6 0 R] >>\nendobj\n% SECRET_$name\n%%EOF");
        return hash_file('sha256',$pdf);
    };
    $save=static function(string $name,mixed $rules,array $options=[],?Portal $actor=null,?string $id=null) use($s,$cs,$pdf,$make,$year): array {
        $id??=$year;
        $p=$options+['type'=>'document','title'=>'SECRET_'.$name,'hash'=>$make($name),'confirm'=>true,
            'destination'=>$id,'rev'=>$s->year($id)['rev'],'pages'=>2,'items'=>[],
            'copy'=>['count'=>10,'kept'=>[4,9],'reviewed'=>true],'redactionRules'=>$rules];
        return $s->tx(fn()=>DocumentIntake::apply($actor??$cs,$id,$p,$pdf));
    };
    $manage=fn($op,$key,$rev,$actor=null)=>$s->tx(fn()=>DocumentModels::manage($actor??$cs,$year,
        ['scope'=>'redaction','op'=>$op,'key'=>$key,'rev'=>$rev]));
    $models=fn()=>array_values(array_filter(DocumentModels::list($cs),fn($r)=>$r['scope']==='redaction'));
    $snapshot=fn()=>[$s->year($year)['rev'],$s->all('SELECT id,rev FROM records'),$s->all('SELECT id FROM files'),
        $s->one('SELECT count(*) n FROM audit'),glob($dir.'/vault/*'),DocumentModels::list($cs)];
    $stale=static function(callable $fn,string $label): void {
        try {$fn();} catch (Problem $e) {
            ok($e->getCode()===409 && $e->details===['staleRedaction'=>true],$label);
            return;
        }
        throw new \RuntimeException('Conflit de masquage absent · '.$label);
    };
    $key=hash('sha256','page fictive');
    $rule=['page'=>2,'key'=>$key,'code'=>'representative','rev'=>0];
    $second=['page'=>1,'key'=>hash('sha256','autre page'),'code'=>'identity','rev'=>0];
    $save('sans règle',[]);
    $before=$snapshot();
    foreach (['copro_finance_coproprietaire','copro_finance_syndic'] as $role) {
        $other=new Portal($s,new Identity(3,[$role]));
        rejects(403,fn()=>$save('refus',[$rule],[],$other),'aucune correction par '.$role);
        rejects(403,fn()=>$manage('delete',$key,1,$other),'aucun oubli par '.$role);
        rejects(403,fn()=>DocumentModels::list($other),'aucun accès aux corrections pour '.$role);
    }
    rejects(422,fn()=>$save('original',[$rule],['copy'=>null]),'correction interdite sur le PDF original');
    rejects(422,fn()=>$save('refus',[$rule],['confirm'=>false]),'validation finale exigée pour la correction');
    rejects(422,fn()=>$save('refus',[$rule],['copy'=>['count'=>2,'kept'=>[1,2],'reviewed'=>false]]),'aucune correction sans relecture');
    foreach (['postal','recipient','personal','form','votes','address','autre'] as $code) {
        rejects(422,fn()=>$save('refus',[['code'=>$code]+$rule]),'alerte non mémorisable · '.$code);
    }
    foreach ([
        'hors copie'=>[['page'=>9]+$rule], 'index zéro'=>[['page'=>0]+$rule], 'index texte'=>[['page'=>'2']+$rule],
        'révision texte'=>[['rev'=>'0']+$rule], 'révision négative'=>[['rev'=>-1]+$rule],
        'empreinte non canonique'=>[['key'=>strtoupper($key)]+$rule], 'empreinte de la copie'=>[['key'=>$make('refus')]+$rule],
        'empreinte connue'=>[['key'=>$make('sans règle')]+$rule], 'contenu interdit'=>[$rule+['text'=>'SECRET_TEXTE']],
        'page répétée'=>[$rule,['page'=>2]+$second], 'même clé et codes différents'=>[$rule,['key'=>$key]+$second],
        'trop de pages'=>[$rule,$second,$rule], 'liste incorrecte'=>['clé'=>$rule], 'absence de liste'=>null
    ] as $case=>$rules) rejects(422,fn()=>$save('refus',$rules),'correction invalide · '.$case);
    rejects(422,fn()=>$save('refus',[$rule],['title'=>'']),'échec du dépôt après la demande de mémorisation');
    ok($before===$snapshot() && !$s->hasTable('document_redactions') && !$s->one("SELECT 1 FROM schema_migrations WHERE version='016.sql'"),
        'lecture 015 possible, aucun fichier, règle, audit ni migration après un refus');

    $save('validé',[$rule,['page'=>1]+$rule]);
    $list=$models();
    ok(count($list)===1 && $list[0]===['key'=>$key,'scope'=>'redaction','type'=>'representative','category'=>'',
        'account'=>'','enabled'=>true,'rev'=>1,'year'=>$year,'changed'=>$list[0]['changed']] && DocumentModels::list($admin)===$list,
        'migration 016, une correction partagée pour deux pages identiques');
    $before=$snapshot();
    rejects(409,fn()=>$save('validé',[$second]),'aucune nouvelle correction lors du rejet d’un doublon');
    rejects(409,fn()=>DocumentModels::checkSuggestions($cs,[['key'=>$key,'rev'=>1]]),'un faux positif ne valide pas une suggestion comptable');
    rejects(409,fn()=>$s->tx(fn()=>DocumentModels::manage($cs,$year,['op'=>'disable','key'=>$key,'rev'=>1])),
        'une opération de classement ne peut pas suspendre une correction');
    $stale(fn()=>$save('refus',[['code'=>'identity']+$rule]),'changement d’alerte refusé');
    $stale(fn()=>$save('refus',[$second,['rev'=>2]+$rule]),'lot de corrections périmé');
    ok($before===$snapshot(),'lot en conflit sans dépôt ni correction résiduelle');
    $save('même lot',[$rule]);
    $reuse=['rev'=>1]+$rule;
    $save('autre exercice',[$reuse],[],$admin,$next);
    ok($models()===$list && $s->one("SELECT count(*) n FROM audit WHERE target='faux positif de masquage'")['n']===1,
        'réutilisation idempotente dans le lot et dans un autre exercice de la résidence');
    foreach (['En validation','Publié'] as $status) {
        $s->tx(fn()=>$admin->transition($next,['state'=>$status,'rev'=>$s->year($next)['rev'],'confirm'=>true]));
    }
    $method=$_SERVER['REQUEST_METHOD']??null;
    $previous=$_GET;
    $cookies=$_COOKIE;
    try {
        $_SERVER['REQUEST_METHOD']='GET';
        $_GET=['exercise'=>$next];
        $_COOKIE['__Host-CoproFinance']=bin2hex(random_bytes(32));
        $api=fn($role)=>(new Api(new Portal($s,new Identity(Identity::LOCAL_MIN+4,[$role],local:true)),['auth_mode'=>'local']))->dispatch('state');
        $public=$api('copro_finance_coproprietaire');
        ok(!isset($public['documentModels']) && !str_contains(encode($public),$key)
            && !str_contains($s->one('SELECT body FROM publications WHERE exercise=?',[$next])['body'],$key),
            'la publication et la vue du copropriétaire ne contiennent aucune empreinte de correction');
        ok($api('copro_finance_conseil_syndical')['documentModels']===$list,'le Conseil retrouve la même correction sur un autre exercice');
        rejects(403,fn()=>$api('copro_finance_syndic'),'vue des corrections interdite au syndic');
    } finally {
        $_COOKIE=$cookies;
        $_GET=$previous;
        if ($method===null) unset($_SERVER['REQUEST_METHOD']);
        else $_SERVER['REQUEST_METHOD']=$method;
    }
    $s->tx(fn()=>$admin->transition($next,['state'=>'Archivé','rev'=>$s->year($next)['rev'],'confirm'=>true]));
    rejects(403,fn()=>$save('archive',[$second],[],$cs,$next),'aucune correction depuis un exercice archivé');
    rejects(403,fn()=>$s->tx(fn()=>DocumentModels::manage($admin,$next,['scope'=>'redaction','op'=>'disable','key'=>$key,'rev'=>1])),
        'aucune gestion des corrections depuis une archive');
    $state=$cs->view($year);
    $disabled=$manage('disable',$key,1,$admin);
    ok(!$disabled[0]['enabled'] && $disabled[0]['rev']===2 && $cs->view($year)===$state,
        'suspension explicite sans modification de l’exercice');
    $stale(fn()=>$manage('enable',$key,1),'gestion concurrente refusée');
    $stale(fn()=>$save('suspendue',[$rule]),'un nouvel accord ne réactive pas une correction suspendue');
    $stale(fn()=>$save('suspendue',[$reuse]),'réutilisation suspendue pendant la relecture');
    $stale(fn()=>$save('suspendue',[['rev'=>2]+$rule]),'suspension effective même avec la révision actuelle');
    $active=$manage('enable',$key,2);
    ok($active[0]['enabled'] && $active[0]['rev']===3,'réactivation explicite par le Conseil');
    $stale(fn()=>$save('périmée',[$reuse]),'ancienne révision refusée après réactivation');
    ok($manage('delete',$key,3)===[],'oubli de la correction');
    $stale(fn()=>$save('oubliée',[['rev'=>3]+$rule]),'une relecture en attente ne recrée pas la correction oubliée');
    $save('nouvel accord',[$rule,$second],['learn'=>[['key'=>$key,'scope'=>'type','rev'=>0,'index'=>0]]]);
    ok(count(DocumentModels::list($admin))===3 && count($models())===2 && min(array_column($models(),'rev'))>3,
        'accord explicite après oubli, coexistence du classement et du masquage');
    $modelOp=['key'=>$key,'rev'=>1,'op'=>'disable'];
    rejects(422,fn()=>$s->tx(fn()=>DocumentModels::manage($cs,$year,['scope'=>'inconnu']+$modelOp)),
        'une portée inconnue ne vise jamais le classement');
    $saved=$models();
    $s->tx(fn()=>DocumentModels::manage($cs,$year,$modelOp));
    ok($models()===$saved && !$s->one('SELECT enabled FROM document_models WHERE `key`=?',[$key])['enabled'],
        'à clé identique, la gestion du classement reste indépendante des corrections');
    $audit=encode($s->all('SELECT * FROM audit'));
    ok(!str_contains($audit,$key) && !str_contains($audit,$second['key']) &&
        !str_contains($audit.encode($s->all('SELECT * FROM document_redactions')),'SECRET_'),
        'ni empreinte de correction dans le journal ni contenu de la pièce dans la mémoire');
    $restored=Backups::restore($s,Backups::create($s)['file']);
    $full=new Store($dir.'/'.$restored['directory']);
    ok(DocumentModels::list(new Portal($full,$admin->user))===DocumentModels::list($admin),
        'sauvegarde complète de la résidence avec ses corrections');
    $keys=sodium_crypto_box_keypair();
    $archive=Backups::create($s,base64_encode(sodium_crypto_box_publickey($keys)),[$year]);
    mkdir($dir.'/export',0700);
    Backups::extractTransfer($dir.'/backups/'.$archive['file'],$keys,$dir.'/export');
    $export=new Store($dir.'/export');
    ok(!$export->one('SELECT 1 FROM document_redactions') && !str_contains(file_get_contents($dir.'/export/finance.sqlite'),$key)
        && count($models())===2,'aucune empreinte dans la sauvegarde sélective, source inchangée');
    mkdir($dir.'/autre',0700);
    $other=new Store($dir.'/autre',true);
    $other->installSchema();
    $other->db->exec("DROP TABLE document_redactions; DELETE FROM schema_migrations WHERE version='016.sql'");
    $restored=ExerciseTransfer::import($other,$dir.'/backups/'.$archive['file'],$keys,$archive['sha256']);
    ok($restored['imported'] && !DocumentModels::list(new Portal($other,$cs->user)) && !$other->hasTable('document_redactions'),
        'import sélectif vers une résidence 015 sans transmission des règles de la résidence source');

    $s->tx(function() use ($s,$year,$models) {
        for ($i=count($models());$i<500;$i++) {
            $s->run("INSERT INTO document_redactions VALUES(?,'identity',1,1,?,?)",[hash('sha256','masque-'.$i),$year,now()]);
        }
    });
    $stale(fn()=>$save('limite',[['key'=>hash('sha256','en trop')]+$rule]),'limite de 500 corrections sans éviction');
    $save('sans apprentissage',[],['learn'=>[['key'=>hash('sha256','nouveau modèle'),'scope'=>'type','rev'=>0,'index'=>0]]]);
    ok(count(DocumentModels::list($admin))===502,'le quota de masquage ne bloque pas la mémorisation d’un classement');
})($root.'/redaction-rules');
