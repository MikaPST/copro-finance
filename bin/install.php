<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
try {
    ensure($argc===2 && $argv[1]==='prepare','Utilisation : php bin/install.php prepare');
    $code=Installer::prepare();
    fwrite(STDOUT,"Code privé pour la première installation\n".$code."\nOuvrez le portail. Gardez ce code confidentiel jusqu’à la fin de l’installation.\n");
} catch (\Throwable $e) {
    fwrite(STDERR,$e instanceof Problem?$e->getMessage()."\n":"Préparation impossible. Vérifiez les chemins privés et les droits.\n");
    exit(1);
}
