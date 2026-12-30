<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
require dirname(__DIR__).'/app/bootstrap.php';
I18n::cli();
try {
    $cfg=configuration();
    I18n::cli($cfg['storage']);
    if (($argv[1]??'')==='language') {
        ensure(Access::mode($cfg)==='local','Pour WordPress, confirmez le titulaire dans les accès WordPress.');
        ensure($argc===3 && preg_match('/^[1-9][0-9]{12}$/D',$argv[2]),
            'Utilisez php bin/owner.php language IDENTIFIANT_LOCAL.');
        $id=(int)$argv[2];
        $lock=maintenanceLock($cfg['storage']);
        $store=new Store($cfg['storage'],database:$cfg['database']??null);
        $account=(new LocalAccounts($store))->user($id);
        ensure($account && $account['role']==='administrator' && $account['enabled'] && !$account['temporary_until'],
            'Administrateur local actif introuvable.',403);
        fwrite(STDOUT,strtr(I18n::t('Confirmer le compte local n° {id} pour la langue commune du portail ?'),['{id}'=>$id])."\n".
            strtr(I18n::t('Saisissez CONFIRMER {id} puis Entrée. Toute autre réponse annule l’opération.'),['{id}'=>$id])."\n");
        ensure(trim((string)fgets(STDIN))==="CONFIRMER $id",'Confirmation annulée.');
        Language::confirmLocalPrincipal($store,$id);
        fwrite(STDOUT,I18n::t('Titulaire confirmé. Actualisez la rubrique Administration.')."\n");
        exit;
    }
    ensure(Access::mode($cfg)==='wordpress_oidc','Ce portail utilise des comptes locaux.');
    $lock=maintenanceLock($cfg['storage']);
    $store=new Store($cfg['storage'],database:$cfg['database']??null);
    if ($argc===1) {
        $code=WordPressAuthority::issue($store);
        fwrite(STDOUT,I18n::t('Code privé d’administration de Copro Finance · un seul usage pendant 10 minutes')."\n\n    ".$code."\n\n");
        fwrite(STDOUT,I18n::t('Utilisez ce code dans la confirmation de vos accès WordPress sur le portail. Ne le partagez pas.')."\n");
        exit;
    }
    ensure($argc===3 && $argv[1]==='recover' && preg_match('/^[1-9][0-9]{0,11}$/D',$argv[2]),
        'Utilisez php bin/owner.php ou, en cas de perte du titulaire, php bin/owner.php recover NUMERO_WORDPRESS.');
    $id=(int)$argv[2];
    $settings=OidcClient::settings($cfg['oidc']);
    WordPressAuthority::recover($store,new OidcClient($settings,$cfg['portal']),$settings['issuer'],$id,
        static function(string $name) use($id) {
            fwrite(STDOUT,strtr(I18n::t('Confirmer le compte n° {id} ({name}) comme administrateur principal ?'),['{id}'=>$id,'{name}'=>$name])."\n".
                I18n::t('Un transfert interrompu conserve les autres délégations. Une reprise après perte du titulaire les retire.')."\n");
            fwrite(STDOUT,strtr(I18n::t('Pour confirmer, saisissez REPRENDRE {id} puis Entrée. Toute autre réponse annule l’opération.'),['{id}'=>$id])."\n");
            return trim((string)fgets(STDIN))==="REPRENDRE $id";
        });
    fwrite(STDOUT,I18n::t('Titulaire rétabli. Reconnectez-vous et contrôlez les accès WordPress.')."\n");
} catch (\Throwable $e) {
    fwrite(STDERR,I18n::t($e instanceof Problem?$e->getMessage():'Échec de l’opération. Vérifiez la configuration privée et la liaison.')."\n");
    exit(1);
}
