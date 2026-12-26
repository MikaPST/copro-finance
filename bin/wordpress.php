<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
require dirname(__DIR__).'/app/bootstrap.php';
try {
    if ($argc===2 && $argv[1]==='sync') {
        $cfg=configuration();
        $lock=maintenanceLock($cfg['storage']);
        ensure(Access::mode($cfg)==='wordpress_oidc','Portail WordPress requis.');
        $s=new Store($cfg['storage'],database:$cfg['database']??null);
        $client=new OidcClient($cfg['oidc'],$cfg['portal']);
        $count=WordPressDepartures::sync($s,$client,OidcClient::issuer($cfg['oidc']['issuer']));
        fwrite(STDOUT,"Synchronisation WordPress terminée. Comptes retirés · $count\n");
        exit;
    }
    ensure($argc===2 && $argv[1]==='prepare','Utilisation : php bin/wordpress.php prepare | sync');
    $code=WordPressRecovery::prepare();
    fwrite(STDOUT,"Code privé de réparation WordPress · valable 15 minutes\n\n    ".$code."\n\n");
    fwrite(STDOUT,"Dans le navigateur du portail, ouvrez ".configuration()['portal']."/?action=wordpressRepair\n");
    fwrite(STDOUT,"Copiez le code uniquement dans ce formulaire. Ne le communiquez à personne.\n");
    fwrite(STDOUT,"Aucun réglage ne change avant la validation par votre compte WordPress.\n");
} catch (\Throwable $e) {
    $failure=($argv[1]??null)==='sync'?'Synchronisation impossible. Vérifiez la liaison et la version de Connect.':'Préparation impossible. Vérifiez le dossier privé de l’installation.';
    fwrite(STDERR,($e instanceof Problem?$e->getMessage():$failure)."\n");
    exit(1);
}
