<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
ini_set('display_errors','0');
I18n::cli();
try {
    $cfg=configuration();
    I18n::cli($cfg['storage']);
    ensure($argc===3 && in_array($argv[1],['--inspect','--copy'],true),'Utiliser --inspect ou --copy suivi du chemin de la copie d’origine');
    $lock=fopen($cfg['storage'].'/.maintenance.lock','c');
    ensure($lock && flock($lock,LOCK_EX|LOCK_NB),'Maintenance en cours');
    echo encode(LegacyCopy::run($argv[2],$cfg['storage'],$argv[1]==='--copy')),PHP_EOL;
} catch (\Throwable $e) {
    fwrite(STDERR,I18n::t($e instanceof Problem?$e->getMessage():'Échec de la copie du dossier initial. Garder la source et isoler la destination incomplète.').PHP_EOL);
    exit(1);
}
