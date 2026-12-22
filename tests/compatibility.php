<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
use CoproFinance\Environment;
use CoproFinance\Connect\ProfileIds;
require dirname(__DIR__).'/app/Services/Environment.php';
require dirname(__DIR__).'/wordpress-integration/copro-finance-connect/includes/ProfileIds.php';

function expectCompatibility(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
}
// Paramètres fictifs limités au processus de test.
foreach (['DOCKER','CONFIG','STORAGE','PORTAL','INSTALL_TOKEN_FILE'] as $key) {
    putenv('COPRO_FINANCE_'.$key);
    putenv('ORIGINE_'.$key);
}
putenv('ORIGINE_CONFIG=/example/legacy.php');
expectCompatibility(Environment::get('CONFIG')==='/example/legacy.php','Lecture de la configuration précédente');
putenv('COPRO_FINANCE_CONFIG=/example/current.php');
expectCompatibility(Environment::get('CONFIG')==='/example/current.php','Priorité de la configuration actuelle');
putenv('COPRO_FINANCE_CONFIG=');
expectCompatibility(Environment::get('CONFIG')==='','Priorité de la valeur vide');
putenv('COPRO_FINANCE_CONFIG');
putenv('ORIGINE_CONFIG');
$old=['storage'=>'/var/lib/origine/storage','public'=>'/var/www/origine/public'];
expectCompatibility(Environment::containerPaths($old)===$old,'Installation classique inchangée');
putenv('COPRO_FINANCE_DOCKER=1');
$mapped=['storage'=>'/var/lib/copro-finance/storage','public'=>'/var/www/copro-finance/public'];
expectCompatibility(Environment::containerPaths($old)===$mapped && Environment::containerPaths($mapped)===$mapped,'Volume Docker remonté');
putenv('ORIGINE_CONFIG=/var/lib/origine/local.php');
expectCompatibility(Environment::containerPaths($old)['storage']===$old['storage'],'Ancien montage Docker');
$custom=['storage'=>'/example/data','public'=>'/example/www'];
expectCompatibility(Environment::containerPaths($custom)===$custom,'Chemins personnalisés');

foreach (['origine_conseil_syndical'=>ProfileIds::COUNCIL,'origine_coproprietaire'=>ProfileIds::OWNER,
          'origine_syndic'=>ProfileIds::MANAGER,'administrator'=>'administrator','subscriber'=>'subscriber',
          'origine_conseil_libre'=>'origine_conseil_libre'] as $legacy=>$current) {
    expectCompatibility(ProfileIds::current($legacy)===$current && ProfileIds::current($current)===$current &&
        ProfileIds::previous($current)===$legacy, 'Correspondance de profil');
    $reply=ProfileIds::previousReply(['roles'=>[['role'=>$current,'profile'=>$current]],
        'changes'=>[['next'=>$current]],'member'=>['name'=>$current,'copro_role'=>$current]]);
    expectCompatibility($reply===['roles'=>[['role'=>$current,'profile'=>$legacy]],
        'changes'=>[['next'=>$legacy]],'member'=>['name'=>$current,'copro_role'=>$legacy]],'Annuaire et droits');
}
echo "Migration · configuration, volumes et profils vérifiés.\n";
