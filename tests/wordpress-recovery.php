<?php
declare(strict_types=1);
namespace CoproFinance;
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$dir=sys_get_temp_dir().'/cf-relink-'.identifier();
if (!mkdir($dir,0700)) exit(2);
$path=$dir.'/local.php';
putenv('COPRO_FINANCE_CONFIG='.$path);
function must(bool $ok,string $label): void {
    if (!$ok) throw new \RuntimeException($label);
    echo 'OK · '.$label.PHP_EOL;
}
function refused(callable $fn,int $code,string $label): void {
    try {$fn();} catch (Problem $e) {must($e->getCode()===$code,$label);return;}
    throw new \RuntimeException($label);
}
try {
    $old=['issuer'=>'https://login.example.test','client_id'=>identifier(),'client_secret'=>identifier().identifier()];
    $new=['issuer'=>$old['issuer'],'client_id'=>identifier(),'client_secret'=>identifier().identifier()];
    $cfg=['storage'=>$dir,'database'=>['driver'=>'sqlite'],'auth_mode'=>'wordpress_oidc','portal'=>'https://portal.example.test','oidc'=>$old];
    $format=static fn(array $cfg)=>"<?php\nreturn ".var_export($cfg,true).";\n";
    $body=$format($cfg);
    file_put_contents($path,$body);
    $s=new Store($dir,true);
    $s->installSchema();
    $sub=identifier();
    $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[Identity::OIDC_MIN+5,$old['issuer'],$sub,9,'administrator']);
    $profile=['copro_role'=>'administrator','version'=>identifier(),'wp_id'=>9,'sub'=>$sub];
    $r=new WordPressRecovery($s,$cfg);
    $code=WordPressRecovery::prepare();
    $proof=hash_hmac('sha256',$body.encode($new),$code);
    $other=['issuer'=>'https://autre.example.test']+$new;
    refused(fn()=>$r->verify($other,$proof),403,'Changement de site refusé');
    refused(fn()=>$r->verify(['client_id'=>identifier()]+$new,$proof),403,'Identifiants modifiés refusés');
    foreach ([['wp_id'=>7],['sub'=>identifier()],['copro_role'=>Identity::COUNCIL_ROLE]] as $change) {
        refused(fn()=>$r->apply($new,$proof,$change+$profile),403,'Compte, sujet ou rôle différent refusé');
    }
    refused(fn()=>$r->apply($new,$proof,array_diff_key($profile,['version'=>0])),403,'Absence de version refusée');
    $s->run('UPDATE oidc_accounts SET last_role=?',[Identity::COUNCIL_ROLE]);
    refused(fn()=>$r->apply($new,$proof,$profile),403,'Aucun accès administrateur antérieur');
    $s->run('UPDATE oidc_accounts SET last_role=?',['administrator']);
    $newCode=WordPressRecovery::prepare();
    refused(fn()=>$r->apply($new,$proof,$profile),403,'Renouvellement du code pendant le parcours');
    must(file_get_contents($path)===$body && !$s->one('SELECT * FROM audit'),'Aucune modification sur refus');
    $proof=hash_hmac('sha256',$body.encode($new),$newCode);
    file_put_contents($path,$body."// édition manuelle\n");
    refused(fn()=>$r->apply($new,$proof,$profile),409,'Configuration personnalisée protégée');
    file_put_contents($path,$body);
    $r->apply($new,$proof,$profile);
    must(file_get_contents($path)===$format(array_replace($cfg,['oidc'=>$new])),'Seuls les deux paramètres attendus ont changé');
    must(!file_exists($dir.'/wordpress-repair.key'),'Code consommé');
    refused(fn()=>$r->apply($new,$proof,$profile),403,'Rejeu refusé');
    $audit=encode($s->all('SELECT * FROM audit'));
    foreach([$newCode,$new['client_secret'],$new['client_id'],$sub] as $private) if(str_contains($audit,$private)) throw new \RuntimeException('Donnée privée dans la trace');
    must(count($s->all('SELECT * FROM audit'))===1,'Journal sans secret');
} finally {
    unset($r,$s);
    foreach(['wordpress-repair.key','local.php','local.php.lock','finance.sqlite','finance.sqlite-wal','finance.sqlite-shm'] as $name) {
        if (is_file($dir.'/'.$name)) unlink($dir.'/'.$name);
    }
    rmdir($dir);
}
