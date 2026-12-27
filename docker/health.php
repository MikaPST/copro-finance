<?php
declare(strict_types=1);
// Sonde interne au conteneur. Aucune sortie de configuration dans docker inspect.
if (PHP_SAPI!=='cli') exit(1);
require_once dirname(__DIR__).'/app/Services/Environment.php';
ini_set('display_errors','0');
ini_set('log_errors','0');
function healthCheck(bool $valid,string $label): void {
    if (!$valid) {
        fwrite(STDERR,'Contrôle en échec · '.$label.PHP_EOL);
        exit(1);
    }
}
function webProbe(string $path,string $host): array {
    $curl=curl_init('http://127.0.0.1:8080/'.$path);
    curl_setopt_array($curl,[
        CURLOPT_HTTPHEADER=>['Host: '.$host],CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>3,CURLOPT_PROXY=>'',
    ]);
    $body=curl_exec($curl);
    return [curl_getinfo($curl,CURLINFO_RESPONSE_CODE),$body];
}
$root=dirname(__DIR__);
$storage=\CoproFinance\Environment::get('STORAGE');
$config=\CoproFinance\Environment::get('CONFIG');
healthCheck(PHP_VERSION_ID>=80500 && PHP_INT_SIZE===8 && in_array('argon2id',password_algos(),true),'PHP');
foreach (['pdo_mysql','pdo_sqlite','mysqli','gd','curl','openssl','fileinfo','mbstring','iconv','SimpleXML','zip','sodium'] as $name) {
    healthCheck(extension_loaded($name),$name);
}
healthCheck(function_exists('imagepng') && function_exists('imagejpeg'),'GD PNG et JPEG');
foreach (['app/bootstrap.php','app/Http/Installer.php','app/Views/install.php','app/Views/landscape.php',
    'app/Auth/OidcAuth.php','app/Services/ConnectPlugin.php','wordpress-integration/copro-finance-connect/copro-finance-connect.php',
    'app/Services/Contacts.php','public/assets/contacts.css','public/assets/contacts.js','migrations/021.sql','migrations/mariadb/021.sql',
    'public/index.php','public/.htaccess','public/assets/app.js','public/assets/install.js','public/assets/install.css',
    'public/assets/recognition/fra.traineddata','migrations/001.sql','bin/finance.php','bin/install.php'] as $path) {
    healthCheck(is_readable($root.'/'.$path),$path);
}
healthCheck((bool)glob($root.'/migrations/mariadb/*.sql'),'Schéma MariaDB');
healthCheck(is_string($config) && is_writable(dirname($config)) &&
    is_string($storage) && is_dir($storage) && is_writable($storage),'Volume privé');
if (($argv[1]??'')==='--build') {
    require_once $root.'/app/Services/ConnectPlugin.php';
    $plugin=$root.'/'.\CoproFinance\ConnectPlugin::DIR;
    foreach (\CoproFinance\ConnectPlugin::FILES as $file) {
        healthCheck(is_readable($plugin.$file),'Connect · '.$file);
    }
    require_once $plugin.'includes/Palette.php';
    require_once $plugin.'includes/MailLayout.php';
    foreach (array_keys(\CoproFinance\Connect\Palette::THEMES) as $theme) {
        foreach (['smtp','maintenance','reminder','invitation','password'] as $kind) {
            $asset=\CoproFinance\Connect\MailLayout::artwork($kind,$theme);
            healthCheck(is_readable($root.'/public/assets/brand/'.$asset),$asset);
        }
    }
    foreach (['.git','.env','config','var','output','tests','vendor'] as $path) {
        healthCheck(!file_exists($root.'/'.$path),'Exclusion de '.$path);
    }
    healthCheck(!file_exists($config) && count(scandir($storage))===2,'Image sans données');
    exit(0);
}
$driver=\CoproFinance\Environment::get('DB_DRIVER');
healthCheck(in_array($driver,['sqlite','mariadb'],true),'Moteur de stockage');
healthCheck(!is_readable('/run/secrets/root') && !is_readable('/run/db-admin/root'),'Séparation des secrets');
if ($driver==='mariadb') {
    $dbSecret=\CoproFinance\Environment::get('DB_PASSWORD_FILE');
    healthCheck(is_string($dbSecret) && is_file($dbSecret) && is_readable($dbSecret),'Secret SQL');
}
[$status,$content]=webProbe('robots.txt','localhost');
healthCheck($status===200 && is_string($content) && str_contains($content,'Disallow: /'),'Serveur web');
if (!file_exists($config)) {
    healthCheck(!is_link($config) && !file_exists($config.'.pending') && !file_exists($config.'.installed')
        && count(scandir($storage))===2,'Installation interrompue ou configuration absente');
    $code=\CoproFinance\Environment::get('INSTALL_TOKEN_FILE');
    healthCheck(is_string($code) && is_file($code) && is_readable($code) && filesize($code)>=32,'Code d’installation');
    return;
}
try {
    require $root.'/app/bootstrap.php';
    $settings=CoproFinance\configuration();
    healthCheck(($settings['database']['driver']??'sqlite')===$driver,'Correspondance du volume et du moteur');
    $store=new CoproFinance\Store($storage,false,true,$settings['database']??null);
    healthCheck($store->hasTable('exercises'),'Schéma de l’application');
} catch (Throwable) {
    healthCheck(false,'Configuration ou base de données');
}
