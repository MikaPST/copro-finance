<?php
declare(strict_types=1);
// Vérification explicite. Exécuter dans le service web uniquement.
if (PHP_SAPI!=='cli') exit(1);
require __DIR__.'/health.php';
// Avant l’installation, la sonde de santé n’a pas encore chargé le portail.
try {
    require_once dirname(__DIR__).'/app/bootstrap.php';
    \CoproFinance\Smtp::loadMailer([]);
    healthCheck(class_exists(\PHPMailer\PHPMailer\SMTP::class),'Transport SMTP fourni');
} catch (Throwable) {
    healthCheck(false,'Chargement du transport SMTP fourni');
}
healthCheck(!is_writable(__DIR__.'/../public/index.php'),'Code en lecture seule');
healthCheck(!is_writable(__DIR__.'/../public'),'Racine publique en lecture seule');
healthCheck(!is_readable('/run/secrets/root'),'Isolation du compte SQL de maintenance');
$origin=\CoproFinance\Environment::get('PORTAL');
$host=parse_url($origin,PHP_URL_HOST);
$port=parse_url($origin,PHP_URL_PORT);
$authority=$host.($port?':'.$port:'');
foreach (['app/bootstrap.php','bin/finance.php','config/local.php','.htaccess'] as $path) {
    [$status]=webProbe($path,$authority);
    healthCheck(in_array($status,[403,404],true),'Racine web limitée à public/');
}
if (file_exists($config)) {
    echo "Installation détectée, schéma $driver vérifié en lecture seule.".PHP_EOL;
} elseif (str_starts_with($origin,'http://127.0.0.1:') || \CoproFinance\Environment::lanOrigin()!==null) {
    if ($port===80) $authority=$host;
    [$status,$body]=webProbe('',$authority);
    healthCheck($status===200 && is_string($body) && str_contains($body,'id="install-form"'),'Assistant d’installation');
    echo "Assistant disponible, profil $driver.".PHP_EOL;
} else {
    echo 'Vérifiez aussi l’ouverture de l’assistant depuis l’adresse HTTPS du mandataire.'.PHP_EOL;
}
echo 'Contrôles du service web réussis.'.PHP_EOL;
