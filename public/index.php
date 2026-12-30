<?php
declare(strict_types=1);
use CoproFinance\{Access,Api,I18n,Language,LocalAccounts,LocalAuth,Portal,Problem,Store};
use function CoproFinance\{configuration,ensure,encode};

ini_set('display_errors','0');
ob_start();
define('COPRO_FINANCE_ASSET_NONCE',base64_encode(random_bytes(18)));
function finance_headers(): void {
    header_remove('Access-Control-Allow-Origin');
    header_remove('Access-Control-Allow-Credentials');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    $nonce=COPRO_FINANCE_ASSET_NONCE;
    header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self'; img-src 'self' data:");
}
finance_headers();
$streaming=false;
// Garder le verrou partagé jusqu’à la fin de la requête, avant tout chargement du portail.
$docker=getenv('COPRO_FINANCE_DOCKER');
if (($docker===false?getenv('ORIGINE_DOCKER'):$docker)!=='1') {
    $gate=dirname(__DIR__).'/app/update.lock';
    $financeGate=@fopen($gate,'rb');
    if (!$financeGate || !flock($financeGate,LOCK_SH|LOCK_NB) || is_file(dirname(__DIR__).'/.copro-updating')) {
        http_response_code(503);
        header('Retry-After: 60');
        if (($_GET['action']??null)==='updates') {
            header('Retry-After: 15');
            header('Content-Type: application/json; charset=utf-8');
            exit('{"error":"Maintenance en cours.","details":{"maintenance":true}}');
        }
        exit('Maintenance en cours. Réessayez dans une minute.');
    }
}
try {
    $appPath=getenv('COPRO_FINANCE_APP') ?: getenv('ORIGINE_APP') ?: dirname(__DIR__).'/app';
    require $appPath.'/bootstrap.php';
    if (!is_file(CoproFinance\Installer::path())) {
        CoproFinance\Installer::serve();
        exit;
    }
    $financeConfig=configuration();
    I18n::use(Language::site($financeConfig['storage']));
    $financeAction=$_GET['action']??'';
    ensure(is_string($financeAction),'Action invalide',400);
    ensure(!in_array($financeAction,['installCheck','installApply','installOidcStart','installOidcStatus','installOidcPlugin'],true),'L’installation est déjà terminée.',409);
    $financeBearer=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
    if ($financeAction==='mcp') {
        unset($_SERVER['HTTP_AUTHORIZATION'],$_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    } elseif (preg_match('/^Bearer\s+ofr_/i',$financeBearer)) {
        throw new Problem(403,'Jeton réservé à la lecture MCP');
    }
    if ($financeAction==='publicActions') CoproFinance\ActionShare::serve($financeConfig);
    $financeMode=Access::mode($financeConfig);
    if ($financeAction==='mcp') CoproFinance\McpServer::serve($financeConfig,$financeBearer);
    Access::localOrigin($financeConfig);
    if ($financeMode==='wordpress_oidc' && $financeAction==='wordpressMailBrand') {
        ensure($_SERVER['REQUEST_METHOD']==='GET','Méthode interdite',405);
        // Même identité publique que sur l’écran de connexion. Aucun compte ni réglage SMTP.
        $appearance=CoproFinance\Branding::current();
        header('Content-Type: application/json; charset=utf-8');
        echo encode(['name'=>$appearance['name'],'theme'=>$appearance['theme'],
            'logo'=>base64_encode(CoproFinance\Branding::mailLogo())]);
        exit;
    }
    $financeStore=new Store($financeConfig['storage'],database:$financeConfig['database']??null);
    if ($financeMode==='wordpress_oidc' && $financeAction==='wordpressDeparture') {
        CoproFinance\WordPressDepartures::receive($financeStore,$financeConfig);
        http_response_code(204);
        exit;
    }
    $financeAccounts=$financeMode==='local'?new LocalAccounts($financeStore,cfg:$financeConfig):null;
    $financeAuth=$financeAccounts?new LocalAuth($financeStore,$financeAccounts):new CoproFinance\OidcAuth($financeStore);
    $financeUser=$financeAuth->current($financeConfig,$financeAction);
    I18n::use(Language::forUser($financeConfig['storage'],$financeUser->id));
    if ($financeAction==='') {
        ensure($_SERVER['REQUEST_METHOD']==='GET','Méthode interdite',405);
        header('Content-Type: text/html; charset=UTF-8');
        require $appPath.($financeUser->syndic?'/Views/syndic.php':'/Views/shell.php');
    } else {
        $financeApi=new Api(new Portal($financeStore,$financeUser),$financeConfig,$financeAccounts,
            $financeAuth instanceof CoproFinance\OidcAuth ? $financeAuth : null,$financeGate??null);
        $progress=null;
        if ($financeAction==='updatesStep' && ($_SERVER['HTTP_ACCEPT']??'')==='application/x-ndjson'
            && function_exists('ignore_user_abort') && function_exists('flush') && function_exists('ob_flush')) {
            // Une seule requête autorisée. Aucune autre lecture du portail pendant le verrou exclusif.
            $progress=static function(string $phase,int $percent=0) use (&$streaming): void {
                if (!$streaming) {
                    ignore_user_abort(true);
                    header('Content-Type: application/x-ndjson; charset=UTF-8');
                    header('X-Accel-Buffering: no');
                    // Si PHP tamponne déjà la sortie, retirer uniquement notre tampon supplémentaire.
                    if (ob_get_level()===2 && ob_list_handlers()[0]==='default output handler') ob_end_clean();
                    $streaming=true;
                }
                echo encode(['phase'=>$phase,'percent'=>$percent])."\n";
                ob_flush();
                flush();
            };
        }
        $financeResult=$financeApi->dispatch($financeAction,$progress);
        if ($streaming) echo encode(['result'=>$financeResult])."\n";
        else {
            header('Content-Type: application/json; charset=UTF-8');
            echo encode($financeResult);
        }
    }
} catch (Throwable $e) {
    ob_clean();
    $code=$e instanceof Problem?$e->getCode():500;
    if (isset($financeApi) && $_SERVER['REQUEST_METHOD']==='POST') {
        try {$financeApi->portal->s->audit('', $financeUser,'refus','',null,(string)$code);} catch (Throwable) {}
    }
    if ($streaming) {
        echo encode(['error'=>I18n::t('Réponse de maintenance incomplète. Vérifiez le statut du portail.')])."\n";
        exit;
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    $message=$e instanceof Problem?$e->getMessage():'Service indisponible';
    echo json_encode(['error'=>class_exists(I18n::class,false)?I18n::t($message):$message,'status'=>$code,'details'=>$e instanceof Problem?$e->details:[]]);
}
