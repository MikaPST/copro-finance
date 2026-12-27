<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use CoproFinance\Connect\ProfileIds;
use CoproFinance\WordPressAuthority as Authority;

function verifyAuthority(bool $ok,string $label): void {
    if (!$ok) throw new \RuntimeException($label);
    echo "OK · $label\n";
}
function authorityRefusal(callable $fn,int $code,string $label): void {
    try {$fn();} catch (Problem $e) {verifyAuthority($e->getCode()===$code,$label);return;}
    throw new \RuntimeException($label);
}
final class DirectoryDouble extends OidcClient {
    public array $answer=[];
    public bool $interrupted=false;
    public array $requests=[];
    protected function request(string $endpoint,#[\SensitiveParameter] array $headers=[],
        #[\SensitiveParameter] ?array $form=null): array {
        if ($endpoint==='principal') return $this->answer;
        if ($endpoint!=='directory') throw new \RuntimeException('Appel inattendu');
        $q=json_decode($form['request'],true);
        $this->requests[]=$q;
        if (isset($q['proof'])) throw new \RuntimeException('La preuve ne doit jamais être envoyée à WordPress');
        if ($q['op']==='apply') {
            if ($this->interrupted) throw new Problem(503,'Interruption simulée');
            return $this->answer;
        }
        $out=['review'=>bin2hex(random_bytes(32)),'op'=>$q['op']];
        if (isset($q['id'])) $out['member']=['id'=>$q['id'],'stamp'=>$q['stamp'],'name'=>'Exemple','roles'=>['administrator'],
            'profile'=>'','source'=>'admin','canEdit'=>false,'wpAdmin'=>true,'principal'=>false,'adminChoice'=>'inherit','canAssign'=>true];
        return $out;
    }
}
$dir=sys_get_temp_dir().'/cf-principal-'.identifier();
if (!mkdir($dir,0700)) exit(2);
putenv('COPRO_FINANCE_CONFIG='.$dir.'/local.php');
try {
    $issuer='https://wordpress.example.test';
    $c=new DirectoryDouble(['issuer'=>$issuer,'client_id'=>identifier(),'client_secret'=>identifier().identifier()],'https://portal.example.test');
    $s=new Store($dir,true);
    $s->installSchema();
    $account=static fn(int $id,string $authority)=>['copro_role'=>'administrator','wp_id'=>$id,'sub'=>identifier(),
        'connectVersion'=>'1.6.0','authority'=>$authority];
    $a=$account(45,'principal');
    $b=$account(8,'delegate');
    $d=$account(16,'delegate');
    $legacy=['authority'=>'legacy']+$a;
    foreach ([$a,$b,$d] as $u) {
        $id=Identity::OIDC_MIN+$u['wp_id'];
        $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[$id,$issuer,$u['sub'],$u['wp_id'],'administrator']);
        $s->run('INSERT INTO oidc_sessions (digest,account,expires,role,secret) VALUES(?,?,?,?,?)',
            [identifier().identifier(),$id,time()+600,'administrator','test']);
    }
    $sessions=static fn()=>count($s->all('SELECT * FROM oidc_sessions'));
    Authority::check($s,$issuer,$legacy);
    verifyAuthority(!file_exists($dir.'/.wordpress-authority.json'),'Une connexion antérieure ne vaut jamais désignation');
    authorityRefusal(fn()=>Authority::install($s,$issuer,$b),403,'Compte secondaire refusé à l’installation');
    Authority::install($s,$issuer,$a);
    Authority::check($s,$issuer,$a,true);
    authorityRefusal(fn()=>Authority::install($s,$issuer,$a),403,'Installation unique');
    authorityRefusal(fn()=>Authority::check($s,$issuer,$b),403,'Aucun accès par défaut');
    authorityRefusal(fn()=>Authority::check($s,$issuer,['sub'=>identifier()]+$a),403,'Numéro WordPress réutilisé');
    authorityRefusal(fn()=>Authority::check($s,$issuer,['authority'=>'principal']+$b),403,'Autre principal refusé localement');
    authorityRefusal(fn()=>Authority::check($s,$issuer,$legacy),403,'Ancien connecteur refusé après désignation');
    authorityRefusal(fn()=>Authority::check($s,'https://different.example.test',$a),403,'Émetteur distinct refusé');
    // Deuxième cas, la base d’une installation antérieure ne contient aucune politique locale.
    unlink($dir.'/.wordpress-authority.json');
    $token=bin2hex(random_bytes(32));
    $stamp=bin2hex(random_bytes(32));
    $send=static fn(array $actor,array $p,string $session='test')=>Authority::directory($s,$c,$issuer,$token,$actor,$session,$p);
    $apply=static fn(array $ticket,string $proof)=>['op'=>'apply','review'=>$ticket['review'],'confirm'=>true,'proof'=>$proof];
    $confirm=static fn(array $ticket)=>['op'=>'apply','review'=>$ticket['review'],'confirm'=>true];
    $change=['op'=>'adminProfile','id'=>8,'stamp'=>$stamp,'profile'=>'administrator'];
    $council=['profile'=>ProfileIds::COUNCIL]+$change;
    $unbound=$send($a,$council);
    verifyAuthority($unbound['requiresProof'],'Sans titulaire local, pas de dispense');
    authorityRefusal(fn()=>$send($a,$confirm($unbound)),403,'Titulaire non établi localement');
    $claim=['op'=>'claim','revision'=>$stamp];
    $ticket=$send($legacy,$claim);
    verifyAuthority($ticket['requiresProof'],'Une désignation exige une preuve');
    authorityRefusal(fn()=>$send($legacy,$confirm($ticket)),403,'Désignation sans clé');
    $key=Authority::issue($s);
    $request=$apply($ticket,$key);
    authorityRefusal(fn()=>$send($legacy,$request,'autre'),409,'Aperçu lié à une seule session');
    authorityRefusal(fn()=>$send($legacy,$apply($ticket,'incorrect')),403,'Preuve erronée');
    touch($dir.'/administrator.key',time()-601);
    authorityRefusal(fn()=>$send($legacy,$request),403,'Preuve expirée');
    $c->answer=['applied'=>'claim','id'=>45,'sub'=>$a['sub'],'profile'=>'administrator','defaultProfile'=>'','notify'=>false];
    $request=$apply($ticket,Authority::issue($s));
    $done=$send($legacy,$request);
    verifyAuthority($done===['applied'=>'claim','id'=>45] && $sessions()===1 && !is_file($dir.'/administrator.key'),
        'Désignation, retrait des autres sessions, preuve consommée et réponse minimale');
    authorityRefusal(fn()=>$send($legacy,$request),409,'Confirmation non rejouable');
    authorityRefusal(fn()=>$send($a,$claim),403,'Désignation impossible une fois le titulaire établi');
    authorityRefusal(fn()=>$send($a,['id'=>45]+$change),403,'Impossible de modifier son propre profil');
    authorityRefusal(fn()=>$send($a,['id'=>45]+$council),403,'Impossible de se rétrograder');
    foreach ([ProfileIds::COUNCIL,ProfileIds::OWNER,ProfileIds::MANAGER,''] as $profile) {
        $ticket=$send($a,['profile'=>$profile]+$change);
        $direct=$confirm($ticket);
        verifyAuthority($ticket['requiresProof']===false,'Choix individuel sans clé');
        authorityRefusal(fn()=>$send($a,$direct,'autre'),409,'Choix lié à la session');
        authorityRefusal(fn()=>$send($a,['confirm'=>false]+$direct),409,'Confirmation explicite obligatoire');
        authorityRefusal(fn()=>$send($a,$direct+['profile'=>'administrator']),409,'Le choix ne peut pas changer à la confirmation');
        $c->answer=['applied'=>'adminProfile','id'=>8,'sub'=>$b['sub'],'profile'=>$profile]+$c->answer;
        verifyAuthority($send($a,$direct)===['applied'=>'adminProfile','id'=>8],'Choix appliqué sans fichier');
        authorityRefusal(fn()=>$send($a,$direct),409,'Le choix ne peut pas être rejoué');
        authorityRefusal(fn()=>Authority::check($s,$issuer,$b),403,'Pas de droit administrateur implicite');
    }
    $c->answer['profile']=ProfileIds::COUNCIL;
    $send($a,$apply($send($a,$council),Authority::issue($s)));
    verifyAuthority(!is_file($dir.'/administrator.key'),'Clé fournie par un ancien écran consommée');
    $ticket=$send($a,$change);
    verifyAuthority($ticket['requiresProof'],'Une délégation exige une preuve');
    authorityRefusal(fn()=>$send($a,$confirm($ticket)),403,'Délégation sans clé');
    authorityRefusal(fn()=>$send($a,$confirm($ticket)+['requiresProof'=>false]),409,'Dispense imposée par le client refusée');
    $c->answer['profile']='administrator';
    authorityRefusal(fn()=>$send($a,$apply($ticket,$request['proof'])),403,'Ancienne preuve refusée pour une nouvelle opération');
    $send($a,$apply($ticket,Authority::issue($s)));
    Authority::check($s,$issuer,$b);
    authorityRefusal(fn()=>Authority::check($s,$issuer,$b,true),403,'Pas de droit réservé au principal pour le délégué');
    $policy=['op'=>'adminPolicy','revision'=>$stamp,'defaultProfile'=>'administrator','notify'=>false];
    $transfer=['op'=>'transfer','id'=>8,'stamp'=>$stamp];
    foreach ([$change,$council,$transfer,$policy] as $q) authorityRefusal(fn()=>$send($b,$q),403,'Délégué refusé pour '.$q['op']);
    foreach ([$transfer,$policy,['profile'=>'inherit']+$change] as $q) {
        $ticket=$send($a,$q);
        verifyAuthority($ticket['requiresProof'],'Preuve nécessaire pour '.$q['op']);
        authorityRefusal(fn()=>$send($a,$confirm($ticket)),403,'Changement protégé sans clé');
    }
    $c->answer=['applied'=>'adminPolicy','id'=>45,'sub'=>$a['sub'],'defaultProfile'=>'administrator']+$c->answer;
    $send($a,$apply($send($a,$policy),Authority::issue($s)));
    Authority::check($s,$issuer,$d);
    $s->run('INSERT INTO oidc_sessions (digest,account,expires,role,secret) VALUES(?,?,?,?,?)',
        [identifier().identifier(),Identity::OIDC_MIN+16,time()+600,'administrator','test']);
    $c->answer['notify']=true;
    $send($a,$apply($send($a,['notify'=>true]+$policy),Authority::issue($s)));
    verifyAuthority($sessions()===2,'La notification seule ne ferme pas de session');
    $c->answer=['applied'=>'adminProfile','id'=>16,'sub'=>$d['sub'],'profile'=>'']+$c->answer;
    $direct=$confirm($send($a,['id'=>16,'profile'=>'']+$change));
    authorityRefusal(fn()=>$send($b,$direct),403,'Le délégué ne peut pas confirmer le choix du titulaire');
    $send($a,$direct);
    authorityRefusal(fn()=>Authority::check($s,$issuer,$d),403,'Exception individuelle prioritaire');
    verifyAuthority($sessions()===1,'La restriction retire la session du compte concerné');
    $c->interrupted=true;
    $p=$apply($send($a,$transfer),Authority::issue($s));
    authorityRefusal(fn()=>$send($a,$p),503,'Perte de réponse pendant un transfert');
    $c->answer=['available'=>false,'id'=>8,'name'=>'Exemple','stamp'=>$stamp,'sub'=>$b['sub'],'current'=>true];
    $yes=static fn(string $name)=>$name==='Exemple';
    authorityRefusal(fn()=>Authority::recover($s,$c,$issuer,8,fn()=>false),409,'Reprise annulée');
    Authority::recover($s,$c,$issuer,8,$yes);
    Authority::check($s,$issuer,['authority'=>'principal']+$b,true);
    authorityRefusal(fn()=>Authority::check($s,$issuer,['authority'=>'delegate']+$a),403,'Ancien principal retiré');
    authorityRefusal(fn()=>Authority::check($s,$issuer,$d),403,'Autres limitations préservées');
    authorityRefusal(fn()=>Authority::recover($s,$c,$issuer,8,$yes),403,'Un titulaire actif ne peut pas être remplacé');
    verifyAuthority(!str_contains(json_encode($c->requests),$request['proof']),'Aucun code local transmis');
} finally {
    unset($send,$sessions,$s);
    foreach (new \FilesystemIterator($dir) as $f) if ($f->isFile()) unlink($f->getPathname());
    rmdir($dir);
}
