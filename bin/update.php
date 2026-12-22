<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
require dirname(__DIR__).'/app/bootstrap.php';
try {
    $cmd=$argv[1]??'--scheduled';
    ensure(count($argv)<=2 && in_array($cmd,['--scheduled','--check','--apply'],true),
        'Utilisez --scheduled, --check ou --apply.');
    ensure(!Updates::docker(),'Mettez à jour le conteneur depuis son hôte.');
    $cfg=configuration();
    $lock=fopen($cfg['storage'].'/.maintenance.lock','c');
    ensure($lock && flock($lock,LOCK_EX|LOCK_NB),'Maintenance déjà en cours.',409);
    $s=new Store($cfg['storage'],database:$cfg['database']??null);
    if ($cmd==='--scheduled' && !Updates::info($s)['automatic']) {
        echo "Mise à jour automatique désactivée.\n";
        exit(0);
    }
    $status=Updates::check($s);
    $from=$status['current'];
    $to=$status['latest'];
    echo "Version installée $from · GitHub $to\n";
    if ($cmd==='--check') exit(0);
    if (!$status['available']) {
        Updates::report($s,'current');
    } elseif ($cmd==='--scheduled' && !$status['compatible']) {
        Updates::report($s,'manual');
        echo "Nouvelle série disponible. Consultez les notes de version.\n";
    } else {
        (new ReleaseInstaller(dirname(__DIR__),Updates::client()))->apply(
            $s,$from,$to,$cfg['backup_public_key']??null,$cmd==='--scheduled');
        Updates::report($s,'installed');
        echo "Copro Finance $to installé. Contrôlez le portail et le cache PHP.\n";
    }
} catch (\Throwable $e) {
    if (isset($s) && $cmd!=='--check') {
        try {Updates::report($s,'failed');} catch (\Throwable) {}
    }
    fwrite(STDERR,($e instanceof Problem?$e->getMessage():'Mise à jour interrompue. Vérifiez la livraison et les droits des fichiers.').PHP_EOL);
    exit(1);
}
