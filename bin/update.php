<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
$root=dirname(__DIR__);
$gate=@fopen($root.'/app/update.lock','rb');
if (!$gate || !flock($gate,LOCK_SH|LOCK_NB) || is_file($root.'/.copro-updating')) {
    fwrite(STDERR,"Maintenance en cours ou interrompue. Vérifiez le portail.\n");
    exit(1);
}
require $root.'/app/bootstrap.php';
try {
    $cmd=$argv[1]??'--scheduled';
    ensure(count($argv)<=2 && in_array($cmd,['--scheduled','--check','--apply','--worker'],true),
        'Utilisez --scheduled, --check, --apply ou --worker.');
    ensure(!Updates::docker(),'Mettez à jour le conteneur depuis son hôte.');
    $cfg=configuration();
    $lock=maintenanceLock($cfg['storage']);
    fclose($gate);
    $s=new Store($cfg['storage'],database:$cfg['database']??null);
    if ($cmd==='--worker') {
        Updates::work($s,$cfg['backup_public_key']??null);
        $status=Updates::info($s);
        if (($status['job']['status']??null)==='installed') Updates::notify($s,$cfg,$status);
        exit(0);
    }
    $info=Updates::info($s);
    if ($cmd==='--scheduled' && (!$info['automatic'] || Updates::active($info['job']))) {
        echo "Mise à jour automatique désactivée ou demande en cours.\n";
        exit(0);
    }
    ensure($cmd!=='--apply' || !Updates::active($info['job']),'Traitez ou annulez la demande en cours.',409);
    $report=$cmd!=='--check';
    $status=Updates::check($s);
    $from=$status['current'];
    $to=$status['latest'];
    echo "Version installée $from · GitHub $to\n";
    if ($cmd==='--check') {
        Updates::notify($s,$cfg,$status);
        exit(0);
    }
    if (!$status['available']) {
        Updates::report($s,'current');
    } elseif ($cmd==='--scheduled' && !$status['compatible']) {
        Updates::report($s,'manual');
        Updates::notify($s,$cfg,$status);
        echo $status['manualCompatible']?"Nouvelle série disponible. Confirmez la mise à jour dans l’administration.\n"
            :"Nouvelle version majeure. Consultez les notes de version.\n";
    } else {
        (new ReleaseInstaller(dirname(__DIR__),Updates::client()))->apply(
            $s,$from,$to,$cfg['backup_public_key']??null,$cmd==='--scheduled');
        Updates::report($s,'installed',$from,$to);
        Updates::notify($s,$cfg,$status);
        echo "Copro Finance $to installé. Contrôlez le portail et le cache PHP.\n";
    }
} catch (\Throwable $e) {
    if (!empty($report)) {
        try {Updates::report($s,'failed');} catch (\Throwable) {}
    }
    fwrite(STDERR,($e instanceof Problem?$e->getMessage():'Mise à jour interrompue. Vérifiez la livraison et les droits des fichiers.').PHP_EOL);
    exit(1);
}
