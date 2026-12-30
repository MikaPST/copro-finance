<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
I18n::cli();
try {
    ensure($argc===3,'Fichier chiffré et destination nécessaires');
    ensure(is_file($argv[1]) && !is_link($argv[1]),'Archive chiffrée indisponible',404);
    $pair=Backups::credential($argv[1],rtrim(fgets(STDIN,2048)?:'',"\r\n"));
    try {Backups::unseal($argv[1],$pair,$argv[2]);}
    finally {sodium_memzero($pair);}
    echo I18n::t('Archive vérifiée'),"\n";
} catch (\Throwable) {
    fwrite(STDERR,I18n::t('Échec du déchiffrement ou de la vérification de l’archive.')."\n");
    exit(1);
}
