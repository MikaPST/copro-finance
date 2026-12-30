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
I18n::cli();
try {
    $cmd=$argv[1]??'--scheduled';
    ensure(count($argv)<=2 && in_array($cmd,['--scheduled','--check','--apply','--worker'],true),
        'Utilisez --scheduled, --check, --apply ou --worker.');
    ensure(!Updates::docker(),'Mettez à jour le conteneur depuis son hôte.');
    $cfg=configuration();
    I18n::cli($cfg['storage']);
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
        echo I18n::t('Mise à jour automatique désactivée ou demande en cours.'),"\n";
        exit(0);
    }
    ensure($cmd!=='--apply' || !Updates::active($info['job']),'Traitez ou annulez la demande en cours.',409);
    $report=$cmd!=='--check';
    $status=Updates::check($s);
    $from=$status['current'];
    $to=$status['latest'];
    echo strtr(I18n::t('Version installée {from} · GitHub {to}'),['{from}'=>$from,'{to}'=>$to]),"\n";
    if ($cmd==='--check') {
        Updates::notify($s,$cfg,$status);
        exit(0);
    }
    if (!$status['available']) {
        Updates::report($s,'current');
    } elseif ($cmd==='--scheduled' && !$status['compatible']) {
        Updates::report($s,'manual');
        Updates::notify($s,$cfg,$status);
        echo I18n::t($status['manualCompatible']?'Nouvelle série disponible. Confirmez la mise à jour dans l’administration.'
            :'Nouvelle version majeure. Consultez les notes de version.'),"\n";
    } else {
        (new ReleaseInstaller(dirname(__DIR__),Updates::client()))->apply(
            $s,$from,$to,$cfg['backup_public_key']??null,$cmd==='--scheduled');
        Updates::report($s,'installed',$from,$to);
        Updates::notify($s,$cfg,$status);
        echo strtr(I18n::t('Copro Finance {to} installé. Contrôlez le portail et le cache PHP.'),['{to}'=>$to]),"\n";
    }
} catch (\Throwable $e) {
    if (!empty($report)) {
        try {Updates::report($s,'failed');} catch (\Throwable) {}
    }
    fwrite(STDERR,I18n::t($e instanceof Problem?$e->getMessage():'Mise à jour interrompue. Vérifiez la livraison et les droits des fichiers.').PHP_EOL);
    exit(1);
}
