<?php
declare(strict_types=1);
// Les codes sont créés au démarrage ou par l'ancienne commande de préparation.
use CoproFinance\Environment;
if (PHP_SAPI!=='cli') exit(1);
require_once dirname(__DIR__).'/app/Services/Environment.php';
umask(0077);
function refuse(string $message): never {
    fwrite(STDERR,$message.PHP_EOL);
    exit(1);
}
function present(string $path): bool {
    return file_exists($path) || is_link($path);
}
function writeSecret(string $path,int $mode): void {
    $file=@fopen($path,'xb');
    if (!$file || fwrite($file,bin2hex(random_bytes(32)))!==64 || !fclose($file)
        || (PHP_OS_FAMILY!=='Windows' && !chmod($path,$mode))) {
        refuse('Échec de préparation. Vérifiez le dossier privé avant toute installation.');
    }
}
function prepareDatabase(string $app,string $admin): void {
    // Deux volumes distincts. Seul MariaDB reçoit le second en lecture seule.
    $files=[$app.'/application',$admin.'/root'];
    if (present($files[0]) || present($files[1])) {
        foreach ($files as $file) {
            if (is_link($file) || !is_file($file) || !is_readable($file) || filesize($file)!==64) {
                refuse('Secrets MariaDB incomplets. Restaurez les deux volumes de mots de passe.');
            }
        }
        return;
    }
    foreach ([$app,$admin] as $dir) {
        if (is_link($dir) || !is_dir($dir) || !is_writable($dir) || count(scandir($dir))!==2) {
            refuse('Volumes de mots de passe indisponibles ou déjà utilisés.');
        }
    }
    foreach ($files as $file) writeSecret($file,0444);
}
/** Préparer uniquement un montage neuf. Aucune reprise implicite d’un dossier partiellement restauré. */
function prepareDirectories(): void {
    $base=Environment::DOCKER_ROOT;
    $storage=$base.'/storage';
    if (Environment::get('STORAGE')!==$storage ||
        !in_array(Environment::get('CONFIG'),[$base.'/local.php',$base.'/config/local.php'],true) ||
        !in_array(Environment::get('INSTALL_TOKEN_FILE'),[$base.'/installation.key',$base.'/config/installation.key'],true)) return;
    if (!is_dir($base) || is_link($base) || !is_readable($base) || (!present($base.'/config') && !is_writable($base))) {
        refuse('Droits insuffisants. Le compte www-data (UID 33) doit pouvoir accéder au dossier monté et écrire dans config/, documents/ et storage/.');
    }
    $entries=array_diff(scandir($base),['.','..']);
    if (!present($base.'/config')) {
        // Les volumes nommés neufs sont préremplis par Docker avec storage/ vide.
        if (array_diff($entries,['storage']) || (present($storage) &&
            (is_link($storage) || !is_dir($storage) || !is_readable($storage) || count(scandir($storage))!==2))) return;
        foreach (['storage','documents','config'] as $name) {
            $dir=$base.'/'.$name;
            if (!present($dir) && !mkdir($dir,0700)) refuse('Création des dossiers privés impossible.');
        }
    }
    foreach (['storage','documents','config'] as $name) {
        $dir=$base.'/'.$name;
        if (is_link($dir) || !is_dir($dir) || !is_readable($dir) || !is_writable($dir)) {
            refuse("Dossier privé incomplet ou droits insuffisants sur $name/. Vérifiez les droits en lecture et écriture de www-data (UID 33) et le montage.");
        }
    }
    foreach (['local.php','local.php.pending','local.php.installed','installation.key','storage/vault'] as $legacy) {
        if (present($base.'/'.$legacy)) refuse('Deux configurations Docker détectées. Rétablissez le montage initial.');
    }
    if (!present($base.'/config/local.php') && count(scandir($base.'/documents'))!==2) {
        refuse('Des pièces sont présentes sans configuration. Restaurez le dossier config.');
    }
}
function preparePortal(bool $show): void {
    if (!$show) {
        $driver=Environment::get('DB_DRIVER');
        if (!in_array($driver,['sqlite','mariadb'],true)) refuse('Choisissez sqlite ou mariadb pour COPRO_FINANCE_DB_DRIVER.');
        if ($driver==='mariadb') {
            $password=Environment::get('DB_PASSWORD_FILE');
            if (!Environment::get('DB_HOST') || !Environment::get('DB_NAME') || !Environment::get('DB_USER')
                || !$password || !is_file($password) || !is_readable($password)) {
                refuse('Configuration MariaDB incomplète. Vérifiez les variables COPRO_FINANCE_DB_HOST, DB_NAME, DB_USER et DB_PASSWORD_FILE. Aucun basculement vers SQLite.');
            }
        }
        prepareDirectories();
    }
    $config=Environment::get('CONFIG');
    $storage=Environment::get('STORAGE');
    $code=Environment::get('INSTALL_TOKEN_FILE');
    if (!$config || !$storage || !$code) refuse('Configuration Docker incomplète.');
    if (present($config) || present($config.'.pending') || present($config.'.installed')) {
        if ($show) refuse('Installation déjà effectuée ou interrompue. Vérifiez la configuration existante.');
        return;
    }
    if ($show) {
        $value=is_file($code) && !is_link($code)?@file_get_contents($code,false,null,0,1025):false;
        if (!is_string($value) || !preg_match('/\A[^\r\n\x00]{32,1024}\r?\n?\z/D',$value)) {
            refuse('Code d’installation absent ou illisible.');
        }
        echo rtrim($value,"\r\n").PHP_EOL;
        return;
    }
    // Ne jamais remplacer un code existant ni créer un secret fourni par l'hébergeur.
    if (present($code) || $code!==dirname($config).'/installation.key') return;
    if (!is_dir($storage) || is_link($storage) || count(scandir($storage))!==2 ||
        array_diff(scandir(dirname($config)),['.','..','storage'])) {
        refuse('Volume privé non vide. Restaurez la configuration avant de démarrer.');
    }
    writeSecret($code,0600);
}
$driver=$argv[1]??'sqlite';
if (count($argv)>2) refuse('Indiquez un seul mode d’installation.');
if (in_array($driver,['--start','--code','--database'],true)) {
    if (Environment::get('DOCKER')!=='1') refuse('Commande réservée au conteneur.');
    if ($driver==='--database') prepareDatabase('/run/secrets','/run/db-admin');
    else preparePortal($driver==='--code');
    exit(0);
}
if ($driver==='--choisir') {
    echo "Quelle installation Docker souhaitez-vous ?\n";
    echo "1. SQLite · Installation simplifiée pour un usage courant (par défaut)\n";
    echo "2. MariaDB · Fortement conseillée pour des saisies simultanées fréquentes\n";
    echo 'Votre choix [1/2] ';
    $answer=fgets(STDIN);
    if ($answer===false) refuse('Aucun choix reçu. Aucun fichier créé.');
    $driver=match(strtolower(trim($answer))) {
        '', '1', 'sqlite'=>'sqlite',
        '2', 'mariadb'=>'mariadb',
        default=>refuse('Choix invalide. Relancez la commande et tapez 1 ou 2.'),
    };
}
if (!in_array($driver,['mariadb','sqlite'],true)) {
    refuse('Utilisez php docker/prepare.php --choisir ou indiquez sqlite ou mariadb.');
}
$parent=\CoproFinance\Environment::get('SECRETS_DIR')?:dirname(__DIR__).'/var';
if (is_link($parent) || (!is_dir($parent) && !mkdir($parent,0700))) refuse('Dossier privé inaccessible.');
$base=realpath($parent);
if ($base===false) refuse('Dossier privé introuvable.');
$public=realpath(dirname(__DIR__).'/public');
if ($public!==false && str_starts_with(strtolower($base.DIRECTORY_SEPARATOR),strtolower($public.DIRECTORY_SEPARATOR))) {
    refuse('Choisissez un dossier privé hors de la racine publique.');
}
$directory=$base.'/docker-'.$driver;
if (file_exists($directory) || is_link($directory) || !mkdir($directory,0700)) {
    refuse('Ce dossier existe déjà ou est inaccessible. Conservez les secrets d’origine et vérifiez le dossier.');
}
// Compose monte chaque fichier séparément. Le répertoire parent reste privé (0700).
// Les services www-data et mysql utilisent des identifiants Unix différents.
$names=$driver==='sqlite'?['installation']:['installation','application','root'];
foreach ($names as $name) writeSecret($directory.'/'.$name,0444);
echo "Secrets créés dans $directory".PHP_EOL;
if ($driver==='sqlite' && $base==='/var/lib/copro-finance') {
    echo "Démarrez le portail avec le même volume en suivant la commande docker run du README.".PHP_EOL;
    echo "Pour lire le code privé après le démarrage, utilisez la commande suivante.".PHP_EOL;
    echo "docker exec copro-finance cat $directory/installation".PHP_EOL;
    exit(0);
}
echo 'Ouvrez uniquement le fichier installation pour saisir le code dans l’assistant.'.PHP_EOL;
echo 'Ces fichiers sont destinés aux anciens modèles Compose avec secrets externes.'.PHP_EOL;
