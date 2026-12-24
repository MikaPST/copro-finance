<?php
declare(strict_types=1);
// Génération hors du conteneur web. Les fichiers ne sont jamais intégrés à l’image.
if (PHP_SAPI!=='cli') exit(1);
require_once dirname(__DIR__).'/app/Services/Environment.php';
umask(0077);
function refuse(string $message): never {
    fwrite(STDERR,$message.PHP_EOL);
    exit(1);
}
$driver=$argv[1]??'sqlite';
if (count($argv)>2) refuse('Indiquez un seul mode d’installation.');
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
foreach ($names as $name) {
    $target=$directory.'/'.$name;
    $file=fopen($target,'xb');
    if (!$file || fwrite($file,bin2hex(random_bytes(32)))!==64 || !fclose($file)
        || (PHP_OS_FAMILY!=='Windows' && !chmod($target,0444))) {
        refuse('Échec de préparation. Vérifiez le dossier privé avant toute installation.');
    }
}
echo "Secrets créés dans $directory".PHP_EOL;
if ($driver==='sqlite' && $base==='/var/lib/copro-finance') {
    echo "Démarrez le portail avec le même volume en suivant la commande docker run du README.".PHP_EOL;
    echo "Pour lire le code privé après le démarrage, utilisez la commande suivante.".PHP_EOL;
    echo "docker exec copro-finance cat $directory/installation".PHP_EOL;
    exit(0);
}
echo 'Ouvrez uniquement le fichier installation pour saisir le code dans l’assistant.'.PHP_EOL;
echo 'Commande de démarrage depuis la racine du projet'.PHP_EOL;
echo ($driver==='sqlite'?'docker compose':'docker compose -f compose.yaml -f compose.mariadb.yaml')." up -d --wait\n";
