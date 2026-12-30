<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
I18n::cli();
try {
    ensure($argc===2 && $argv[1]==='prepare','Utilisation : php bin/install.php prepare');
    $code=Installer::prepare();
    fwrite(STDOUT,I18n::t('Code privé pour la première installation')."\n".$code."\n".
        I18n::t('Ouvrez le portail. Gardez ce code confidentiel jusqu’à la fin de l’installation.')."\n");
} catch (\Throwable $e) {
    fwrite(STDERR,I18n::t($e instanceof Problem?$e->getMessage():'Préparation impossible. Vérifiez les chemins privés et les droits.')."\n");
    exit(1);
}
