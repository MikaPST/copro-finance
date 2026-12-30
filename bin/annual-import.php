<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';

I18n::cli();
try {
    [$file,$storage,$actor,$token]=array_pad(array_slice($argv,1),4,null);
    ensure(is_string($file) && is_file($file) && !is_link($file) && filesize($file)<=8388608,'Lot JSON indisponible ou supérieur à 8 Mio');
    ensure(is_string($actor) && ctype_digit($actor) && (int)$actor>0,'Identifiant d’auteur WordPress requis');
    ensure($token===null || preg_match('/^[a-f0-9]{64}$/D',$token)===1,'Code de confirmation invalide');
    $root=is_string($storage)?realpath($storage):false;
    $folder=realpath(dirname($file));
    $public=strtolower(realpath(dirname(__DIR__).'/public').DIRECTORY_SEPARATOR);
    foreach ([$root,$folder] as $location) {
        ensure($location && is_dir($location) && !str_starts_with(strtolower($location.DIRECTORY_SEPARATOR),$public),
            'Stockage et pièces attendus dans des dossiers privés');
    }
    I18n::cli($root);
    $lot=decode(file_get_contents($file));
    ensure(is_array($lot),'Objet JSON attendu');
    $cfg=is_file(Installer::path())?configuration():null;
    $database=$cfg && $cfg['storage']===$root?($cfg['database']??null):null;
    $lock=maintenanceLock($root);
    $portal=new Portal(new Store($root,database:$database),new Identity((int)$actor,['administrator']));
    echo encode(AnnualImport::run($portal,$lot,$folder,$token)),PHP_EOL;
} catch (\Throwable $e) {
    fwrite(STDERR,I18n::t($e instanceof Problem?$e->getMessage():'Erreur technique durant l’import local.').PHP_EOL);
    exit(1);
}
