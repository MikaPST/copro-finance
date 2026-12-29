<?php
declare(strict_types=1);
use CoproFinance\{Access,Environment,Installer,MailTemplate,Problem};
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';

function assertLan(bool $valid,string $label): void {
    if (!$valid) throw new RuntimeException($label);
}
function refusedLan(Closure $check): void {
    try { $check(); } catch (Problem $e) {
        assertLan(in_array($e->getCode(),[403,422],true),'Code de refus');
        return;
    }
    throw new RuntimeException('Origine non autorisée acceptée');
}
$_SERVER=['HTTP_HOST'=>'192.168.10.20:8589','REMOTE_ADDR'=>'192.168.10.30'];
$portal='http://'.$_SERVER['HTTP_HOST'];
$local=['portal'=>$portal,'auth_mode'=>'local'];
$link=fn($url)=>MailTemplate::render('Essai','Accès','Bienvenue','Compte','Message',link:$url);
putenv('COPRO_FINANCE_DOCKER=1');
foreach (['DB_DRIVER','DB_HOST','DB_PASSWORD_FILE','PORT'] as $name) {
    putenv('COPRO_FINANCE_'.$name);
    putenv('ORIGINE_'.$name);
}
assertLan(Environment::get('DB_DRIVER')==='sqlite','Moteur sans variables SQL');
putenv('COPRO_FINANCE_DB_HOST=db');
assertLan(Environment::get('DB_DRIVER')==='mariadb','Hôte SQL configuré');
putenv('COPRO_FINANCE_DB_HOST');
putenv('COPRO_FINANCE_PORTAL='.$portal);
foreach (['','0','true','yes'] as $off) {
    putenv('COPRO_FINANCE_ALLOW_HTTP_LAN='.$off);
    assertLan(!Installer::dockerLan(),'Opt-in explicite');
    refusedLan(fn()=>Access::localOrigin($local));
}
putenv('COPRO_FINANCE_ALLOW_HTTP_LAN=1');
putenv('COPRO_FINANCE_DOCKER=0');
refusedLan(fn()=>Access::localOrigin($local));
putenv('COPRO_FINANCE_DOCKER=1');
foreach (['10.0.0.1','172.16.0.1','172.31.255.254','192.168.1.1'] as $ip) {
    foreach (['',':80',':1',':8589',':65535'] as $port) {
        putenv('COPRO_FINANCE_PORTAL=http://'.$ip.$port);
        $_SERVER['HTTP_HOST']=$ip.($port===':80'?'':$port);
        assertLan(Installer::dockerLan() && Environment::lanOrigin()==='http://'.$_SERVER['HTTP_HOST'],'IPv4 privée et port');
    }
}
foreach (['172.15.0.1','172.32.0.1','192.169.1.1','192.168.0.256','10.1.1.01','0.0.0.0','127.0.0.1',
    '169.254.1.2','203.0.113.8','[::1]','localhost','10.1.1.1:0','10.1.1.1:65536','10.1.1.1:080',
    '10.1.1.1/','10.1.1.1#','10.1.1.1?','10.1.1.1@host','10.1.1.1.example.org',"10.1.1.1\n"] as $invalid) {
    putenv('COPRO_FINANCE_PORTAL=http://'.$invalid);
    assertLan(Environment::lanOrigin()===null,'Adresse LAN non canonique');
}
putenv('COPRO_FINANCE_PORTAL='.$portal);
$_SERVER['HTTP_HOST']='192.168.10.20:8589';
foreach (['203.0.113.8','127.0.0.2','::1',''] as $peer) {
    $_SERVER['REMOTE_ADDR']=$peer;
    $_SERVER['HTTP_X_FORWARDED_FOR']='10.0.0.8';
    refusedLan(fn()=>Access::localOrigin($local));
}
$_SERVER['REMOTE_ADDR']='172.17.0.1';
assertLan(Access::localOrigin($local)===$portal,'Accès local');
refusedLan(fn()=>Access::localOrigin(['portal'=>$portal,'auth_mode'=>'wordpress_oidc']));
refusedLan(fn()=>Access::localOrigin(['portal'=>'http://192.168.10.20','auth_mode'=>'local']));
$link($portal.'/?action=redeem#activation='.str_repeat('a',64));
refusedLan(fn()=>$link('http://192.168.10.21:8589/'));
refusedLan(fn()=>$link($portal.'/autre'));
$_SERVER['HTTPS']='on';
refusedLan(fn()=>Access::localOrigin($local));
$_SERVER['HTTP_HOST']='finance.example.test';
$tls=['portal'=>'https://finance.example.test','auth_mode'=>'wordpress_oidc'];
assertLan(Access::localOrigin($tls)===$tls['portal'],'HTTPS conservé');
unset($_SERVER['HTTPS']);
refusedLan(fn()=>Access::localOrigin($tls));
putenv('COPRO_FINANCE_ALLOW_HTTP_LAN');
putenv('COPRO_FINANCE_PORTAL');
$_SERVER=['REMOTE_ADDR'=>'192.168.10.11','HTTP_HOST'=>'192.168.10.20:8080'];
$fresh=['portal'=>'http://192.168.10.20:8080','auth_mode'=>'local'];
assertLan(Environment::lanOrigin()===$fresh['portal'] && Access::localOrigin($fresh)===$fresh['portal'],'Ouverture sans variables');
foreach (['localhost:8080','127.0.0.1:8080','10.1.1.2:8080'] as $allowed) {
    $_SERVER['HTTP_HOST']=$allowed;
    assertLan(Installer::dockerLan() && Environment::lanOrigin()==='http://'.$allowed,'Accès local automatique');
}
foreach (['192.168.10.20:8589','example.org:8080','10.0.0.2:08080','127.0.0.2:8080',
    '0.0.0.0:8080','192.168.10.20:8080/','203.0.113.8:8080','localhost.example.org:8080'] as $invalid) {
    $_SERVER['HTTP_HOST']=$invalid;
    $_SERVER['HTTP_X_FORWARDED_HOST']='192.168.10.20:8080';
    assertLan(!Installer::dockerLan() && !Installer::dockerLoopback(),'Hôte automatique refusé');
}
$_SERVER['HTTP_HOST']='192.168.10.20:8080';
$_SERVER['REMOTE_ADDR']='203.0.113.10';
refusedLan(fn()=>Access::localOrigin($fresh));
$_SERVER['REMOTE_ADDR']='172.17.0.1';
putenv('COPRO_FINANCE_PORTAL=auto');
putenv('COPRO_FINANCE_ALLOW_HTTP_LAN=0');
refusedLan(fn()=>Access::localOrigin($fresh));
putenv('COPRO_FINANCE_ALLOW_HTTP_LAN=1');
putenv('COPRO_FINANCE_PORT=9090');
refusedLan(fn()=>Access::localOrigin($fresh));
$_SERVER['HTTP_HOST']='10.0.0.2:9090';
assertLan(Installer::dockerLan(),'Port de publication personnalisé');
putenv('COPRO_FINANCE_PORT=8589');
$_SERVER['HTTP_HOST']='192.168.10.20:8589';
assertLan(Installer::dockerLan(),'Port 8589 explicite pour une installation neuve');
putenv('COPRO_FINANCE_PORT');
putenv('COPRO_FINANCE_PORTAL');
Environment::containerPaths($local);
assertLan(Access::localOrigin($local)===$portal,'Conservation du port des installations 1.5.16');
putenv('COPRO_FINANCE_PORT=8080');
refusedLan(fn()=>Access::localOrigin($local));
putenv('COPRO_FINANCE_PORT');
$_SERVER['HTTP_HOST']='192.168.10.20:8080';
refusedLan(fn()=>Access::localOrigin($local));
$_SERVER['HTTP_HOST']='192.168.10.21:8589';
refusedLan(fn()=>Access::localOrigin($local));
unset($_SERVER['HTTP_HOST']);
assertLan(Environment::lanOrigin()===$portal,'Adresse confirmée utilisable hors requête');
$link($portal.'/');
refusedLan(fn()=>$link('http://192.168.10.21:8589/'));
echo "Origine Docker, IP privée, port, session locale, liens et HTTPS vérifiés.\n";
