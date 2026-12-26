<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
require dirname(__DIR__).'/app/bootstrap.php';
try {
    $cfg=configuration();
    ensure(Access::mode($cfg)==='wordpress_oidc','Ce portail utilise des comptes locaux.');
    $lock=maintenanceLock($cfg['storage']);
    $store=new Store($cfg['storage'],database:$cfg['database']??null);
    if ($argc===1) {
        $code=WordPressAuthority::issue($store);
        fwrite(STDOUT,"Code privé d’administration de Copro Finance · un seul usage pendant 10 minutes\n\n    ".$code."\n\n");
        fwrite(STDOUT,"Utilisez ce code dans la confirmation de vos accès WordPress sur le portail. Ne le partagez pas.\n");
        exit;
    }
    ensure($argc===3 && $argv[1]==='recover' && preg_match('/^[1-9][0-9]{0,11}$/D',$argv[2]),
        'Utilisez php bin/owner.php ou, en cas de perte du titulaire, php bin/owner.php recover NUMERO_WORDPRESS.');
    $id=(int)$argv[2];
    $settings=OidcClient::settings($cfg['oidc']);
    WordPressAuthority::recover($store,new OidcClient($settings,$cfg['portal']),$settings['issuer'],$id,
        static function(string $name) use($id) {
            fwrite(STDOUT,"Confirmer le compte n° $id ($name) comme administrateur principal ?\nUn transfert interrompu conserve les autres délégations. Une reprise après perte du titulaire les retire.\n");
            fwrite(STDOUT,"Pour confirmer, saisissez REPRENDRE $id puis Entrée. Toute autre réponse annule l’opération.\n");
            return trim((string)fgets(STDIN))==="REPRENDRE $id";
        });
    fwrite(STDOUT,"Titulaire rétabli. Reconnectez-vous et contrôlez les accès WordPress.\n");
} catch (\Throwable $e) {
    fwrite(STDERR,($e instanceof Problem?$e->getMessage():'Échec de l’opération. Vérifiez la configuration privée et la liaison.')."\n");
    exit(1);
}
