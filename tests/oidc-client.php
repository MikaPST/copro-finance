<?php
declare(strict_types=1);
namespace CoproFinance;

if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
if (!extension_loaded('openssl') || !extension_loaded('curl')) throw new \RuntimeException('Activez OpenSSL et cURL.');

// Doubles limités à ce processus CLI. Les options de la vraie méthode request() sont observées
// sans résoudre de domaine, sans ouvrir de connexion et sans écrire de clé sur disque.
function gethostbynamel(string $host): array|false {
    if ($host!=='login.example.test.') throw new \RuntimeException('Nom DNS inattendu.');
    return $GLOBALS['addresses'];
}
function curl_init(string $url): object {
    $base=$GLOBALS['base'];
    $endpoint=substr($url,strlen($base));
    if (!str_starts_with($url,$base) || !isset($GLOBALS['answers'][$endpoint])) throw new \RuntimeException('URL inattendue.');
    return (object)(['endpoint'=>$endpoint]+($GLOBALS['override'][$endpoint]??[])+[
        'status'=>200,'mime'=>'application/json; charset=UTF-8','body'=>encode($GLOBALS['answers'][$endpoint]),
    ]);
}
function curl_setopt_array(object $handle,array $options): bool {
    // Vérifier aussi les options dans libcurl sur une poignée sans URL, jamais exécutée.
    if (!\curl_setopt_array(\curl_init(),$options)) return false;
    $handle->write=$options[CURLOPT_WRITEFUNCTION];
    unset($options[CURLOPT_WRITEFUNCTION]);
    $GLOBALS['calls'][]=['endpoint'=>$handle->endpoint,'options'=>$options];
    return true;
}
function curl_exec(object $handle): bool {
    if ($handle->body===false) return false;
    foreach (str_split($handle->body,4096) as $chunk) {
        if (($handle->write)($handle,$chunk)!==strlen($chunk)) return false;
    }
    return true;
}
function curl_getinfo(object $handle,int $option): mixed {
    return match ($option) {CURLINFO_RESPONSE_CODE=>$handle->status,CURLINFO_CONTENT_TYPE=>$handle->mime};
}

// Les lecteurs PEM stricts attendent SubjectPublicKeyInfo. Vérifier le format
// fourni au lecteur de PHP avant toute conversion par la bibliothèque locale.
function openssl_pkey_get_public(string $pem): \OpenSSLAsymmetricKey|false {
    $GLOBALS['publicPem']=$pem;
    return \openssl_pkey_get_public($pem);
}

$count=0;
function check(bool $valid,string $label): void {
    if (!$valid) throw new \RuntimeException($label);
    ++$GLOBALS['count'];
}
function denied(int $status,callable $run,string $label): void {
    try {$run();}
    catch (Problem $problem) {
        foreach ($GLOBALS['secrets'] as $s) {
            if (str_contains($problem->getMessage().encode($problem->details),$s)) throw new \RuntimeException('Secret exposé.');
        }
        check($problem->getCode()===$status,$label.' · statut reçu '.$problem->getCode());
        return;
    }
    throw new \RuntimeException('Refus attendu · '.$label);
}
function b64(string $bytes): string {
    return strtr(rtrim(base64_encode($bytes),'='),'+/','-_');
}

$issuer='https://login.example.test/coop/WP-6.7_1';
$base=$issuer.'/?copro_finance=';
$portal='https://finance.example.test';
$callback=$portal.'/?action=oidcCallback';
$config=['issuer'=>$issuer,'client_id'=>'CoproFinanceTest01','client_secret'=>str_repeat('SecretFictif',5)];
$basic='Authorization: Basic '.base64_encode($config['client_id'].':'.$config['client_secret']);
$token=str_repeat('a',64);
$nonce=str_repeat('b',64);
$verifier=str_repeat('c',64);
$code=str_repeat('d',64);
$state=str_repeat('e',64);
$sub=str_repeat('1',32);
$email='compte@example.test';
$secrets=[$token,$nonce,$verifier,$code,$state,$config['client_secret'],$basic,$email];
check(OidcClient::issuer($issuer.'/')===$issuer && OidcClient::issuer($portal)===$portal,
    'Émetteur validé sans identifiants avant la liaison');
denied(422,fn()=>OidcClient::issuer('https://localhost/'),'Émetteur local avant la liaison');
check(OidcClient::settings(['issuer'=>$issuer.'/','transport'=>'inexistant']+$config)===$config,
    'Suppression du slash final et conservation des trois seuls paramètres');
foreach (['http://login.example.test','https://localhost','https://intranet.local','https://internal.lan',
    'https://auth.internal','https://name.localhost','https://home.home.arpa','https://127.0.0.1','https://[::1]',
    'https://2130706433','https://0x7f.0x0.0x0.0x1','https://user:pass@login.example.test',
    'https://login.example.test:443','https://bad_.example.test','https://-bad.example.test',
    $issuer.'//',$issuer.'/a/../b',$issuer.'/.',$issuer.'/%2e%2e',$issuer.'?query=1',$issuer.'#fragment',
    $issuer."\r\n",$issuer.' vers',$issuer.'\\chemin',null,[]] as $bad) {
    denied(422,fn()=>OidcClient::settings(['issuer'=>$bad]+$config),'Émetteur invalide');
}
foreach (['client_id'=>[null,[],str_repeat('i',15),str_repeat('i',81),$config['client_id'].'_'],
    'client_secret'=>[null,[],str_repeat('s',47),str_repeat('s',129),$config['client_secret']."\n"]] as $key=>$invalid) {
    foreach ($invalid as $bad) denied(422,fn()=>OidcClient::settings([$key=>$bad]+$config),'Paramètre '.$key);
}
foreach ([$portal.'/',$portal.'/directory','http://finance.example.test','https://127.0.0.1',$portal.':8443'] as $bad) {
    denied(503,fn()=>new OidcClient($config,$bad),'Origine du portail');
}

$options=['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>3072];
$cnf=dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
if (is_file($cnf)) $options['config']=$cnf;
$private=openssl_pkey_new($options);
check($private!==false,'Clé de signature éphémère');
$rsa=openssl_pkey_get_details($private)['rsa'];
$kid=bin2hex(random_bytes(16));
$jwk=['kid'=>$kid,'kty'=>'RSA','alg'=>'RS256','use'=>'sig','n'=>b64($rsa['n']),'e'=>b64($rsa['e'])];
$jose=['alg'=>'RS256','kid'=>$kid,'typ'=>'JWT'];
$now=time();
$claims=['iss'=>$issuer,'aud'=>$config['client_id'],'sub'=>$sub,'iat'=>$now,'exp'=>$now+300,'nonce'=>$nonce];
$sign=static function(array $changes=[],array $headers=[]) use ($claims,$jose,$private): string {
    $data=b64(encode($headers+$jose)).'.'.b64(encode($changes+$claims));
    if (!openssl_sign($data,$sig,$private,OPENSSL_ALGO_SHA256)) throw new \RuntimeException('Signature de test impossible.');
    return $data.'.'.b64($sig);
};
$jwt=$sign();
$secrets[]=$jwt;
$configuration=['issuer'=>$issuer,'authorization_endpoint'=>$base.'authorize','token_endpoint'=>$base.'token',
    'userinfo_endpoint'=>$base.'userinfo','jwks_uri'=>$base.'jwks','revocation_endpoint'=>$base.'revoke',
    'response_types_supported'=>['code'],'id_token_signing_alg_values_supported'=>['RS256'],
    'code_challenge_methods_supported'=>['S256'],'token_endpoint_auth_methods_supported'=>['client_secret_basic'],
    'scopes_supported'=>['openid','profile'],'grant_types_supported'=>['authorization_code'],
    'revocation_endpoint_auth_methods_supported'=>['client_secret_basic'],'subject_types_supported'=>['public']];
$issued=['token_type'=>'Bearer','access_token'=>$token,'id_token'=>$jwt,'expires_in'=>1800,'scope'=>'openid profile'];
$profile=['sub'=>$sub,'wp_id'=>21,'name'=>'Conseil fictif','copro_role'=>Identity::COUNCIL_ROLE];
$admin=['sub'=>$sub,'wp_id'=>21,'copro_role'=>'administrator'];
$version=bin2hex(random_bytes(16));
$jwks=['keys'=>[['kid'=>'old']+$jwk,$jwk]];
$answers=['configuration'=>$configuration,'token'=>$issued,'jwks'=>$jwks,'userinfo'=>$profile+['email'=>$email],
    'membership'=>$admin+['email'=>$email,'version'=>$version],'revoke'=>(object)[]];
$addresses=['11.22.33.44'];
$calls=$override=[];
$client=new OidcClient($config,$portal);
$login=fn()=>$client->authorize($state,$nonce,$verifier);
$exchange=fn()=>$client->exchange($code,$nonce,$verifier);
$refresh=fn()=>$client->profile($token);
$remind=fn()=>$client->membership(21,$sub,'reminder');
$mcp=fn()=>$client->membership(21,$sub,'mcp');
$councilMcp=fn()=>$client->membership(21,$sub,'mcp_council');
$logout=fn()=>$client->revoke($token);
foreach ([fn()=>$client->authorize('x',$nonce,$verifier),fn()=>$client->authorize($state,'x',$verifier),
    fn()=>$client->authorize($state,$nonce,'x'),fn()=>$client->exchange(strtoupper($code),$nonce,$verifier),
    fn()=>$client->exchange($code,'',$verifier),fn()=>$client->exchange($code,$nonce,$verifier.'x'),
    fn()=>$client->profile($token."\r\n"),fn()=>$client->revoke('')] as $run) denied(401,$run,'Valeur opaque invalide');
foreach ([[0,$sub,'mcp'],[Identity::LOCAL_MIN,$sub,'mcp'],[21,'?','reminder'],[21,$sub,'unknown']] as $params) {
    denied(403,fn()=>$client->membership(...$params),'Demande d’habilitation incorrecte');
}
$directoryChange=fn(array $entry)=>$client->directory($token,['op'=>'rules','revision'=>$state,'changes'=>[$entry+['slug'=>'subscriber']]]);
foreach ([['profile'=>'copro_finance_coproprietaire'],['profile'=>'copro_finance_coproprietaire','unlock'=>'true'],
    ['profile'=>'copro_finance_syndic','unlock'=>true],['profile'=>'copro_finance_conseil_syndical','unlock'=>true],
    ['profile'=>'administrator','unlock'=>true]] as $attempt) {
    denied(422,fn()=>$directoryChange($attempt),'Abonné protégé dès le portail');
}
check(!$calls,'Aucun appel réseau pour les paramètres incorrects');
$url=$login();
parse_str(parse_url($url,PHP_URL_QUERY),$query);
check(str_starts_with($url,$base.'authorize&') && $query===['copro_finance'=>'authorize','response_type'=>'code',
    'client_id'=>$config['client_id'],'redirect_uri'=>$callback,'scope'=>'openid profile','state'=>$state,'nonce'=>$nonce,
    'code_challenge_method'=>'S256','code_challenge'=>b64(hash('sha256',$verifier,true))],'Autorisation et PKCE');
check(!str_contains($url,$verifier) && !str_contains($url,$config['client_secret']),'Aucun secret dans la redirection');
$before=time();
$result=$exchange();
check($publicPem===openssl_pkey_get_details($private)['key'],'Clé publique au format SPKI identique à celle du fournisseur');
check($result['expires']>=$before+1800 && $result['expires']<=time()+1800 && $result===['profile'=>$profile,
    'token'=>$token,'expires'=>$result['expires']],'Signature, échéance absolue et profil sans courriel');
check($mcp()===$admin+['version'=>$version] && $remind()===$admin+['email'=>$email],
    'Version limitée à MCP et courriel limité aux rappels');
$logout();
check(array_column($calls,'endpoint')===['configuration','configuration','token','jwks','userinfo','membership',
    'membership','revoke'],'Ordre des requêtes');
foreach ($calls as $i=>$call) {
    $opts=$call['options'];
    $headers=$opts[CURLOPT_HTTPHEADER];
    $protocol=defined('CURLOPT_PROTOCOLS_STR')?$opts[CURLOPT_PROTOCOLS_STR]==='https':$opts[CURLOPT_PROTOCOLS]===CURLPROTO_HTTPS;
    check($protocol && $opts[CURLOPT_RESOLVE]===['login.example.test:443:11.22.33.44']
        && $opts[CURLOPT_IPRESOLVE]===CURL_IPRESOLVE_V4 && $opts[CURLOPT_PROXY]==='' && $opts[CURLOPT_FOLLOWLOCATION]===false
        && $opts[CURLOPT_SSL_VERIFYHOST]===2 && $opts[CURLOPT_SSL_VERIFYPEER]===true
        && $opts[CURLOPT_CONNECTTIMEOUT]===4 && $opts[CURLOPT_TIMEOUT]===8,'TLS, épinglage et délais');
    $form=match($i) {
        2=>['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$callback,'code_verifier'=>$verifier],
        5=>['wp_id'=>'21','sub'=>$sub,'purpose'=>'mcp','binding'=>'version'],
        6=>['wp_id'=>'21','sub'=>$sub,'purpose'=>'reminder'],
        7=>['token'=>$token,'token_type_hint'=>'access_token'],
        default=>null,
    };
    if ($form===null) {
        check(!isset($opts[CURLOPT_POSTFIELDS]) && $headers===($i===4?['Authorization: Bearer '.$token,
            'Accept: application/json','X-Copro-Finance-Profiles: 2']:['Accept: application/json']),'GET et restriction du Bearer à UserInfo');
    } else {
        parse_str($opts[CURLOPT_POSTFIELDS],$sent);
        check($sent===$form && $opts[CURLOPT_POST]===true && $headers===[$basic,'Accept: application/json',
            ...($i===5 || $i===6?['X-Copro-Finance-Profiles: 2']:[]),
            'Content-Type: application/x-www-form-urlencoded'],'Formulaire exact et authentification Basic');
    }
}

$withRefresh=fn()=>$client->exchange($code,$nonce,$verifier,true);
check(!isset($withRefresh()['refresh']),'Ancienne extension compatible, durée courte');
$answers['configuration']['grant_types_supported'][]='refresh_token';
$answers['token']+=['refresh_token'=>str_repeat('f',64),'refresh_expires_in'=>28800];
$long=$withRefresh();
check($long['refresh']===str_repeat('f',64) && $long['until']-$long['expires']===27000,'Renouvellement proposé pour huit heures maximum');
check(str_contains($calls[count($calls)-3]['options'][CURLOPT_POSTFIELDS],'copro_session=renewable'),'Option demandée explicitement au connecteur');
$answers['token']['refresh_token']=str_repeat('1',64);
$rotated=$client->renew($long['refresh']);
check($rotated['refresh']===str_repeat('1',64) && end($calls)['options'][CURLOPT_POSTFIELDS]===
    'grant_type=refresh_token&refresh_token='.$long['refresh'],'Rotation par formulaire authentifié');
foreach ([['refresh_token'=>$long['refresh']],['refresh_token'=>$token],['refresh_token'=>null],['refresh_expires_in'=>28801],
    ['refresh_expires_in'=>1799],['expires_in'=>1801]] as $bad) {
    $answers['token']=$bad+['refresh_token'=>str_repeat('1',64),'refresh_expires_in'=>28800]+$issued;
    denied(401,fn()=>$client->renew($long['refresh']),'Renouvellement invalide');
}
$answers['token']=$issued;
$answers['configuration']=$configuration;
foreach (['issuer'=>$issuer.'/','authorization_endpoint'=>$base.'token','token_endpoint'=>'https://other.example.test/',
    'userinfo_endpoint'=>$base.'userinfo&more=1','jwks_uri'=>'http://127.0.0.1/','revocation_endpoint'=>null,
    'response_types_supported'=>['token'],'id_token_signing_alg_values_supported'=>['HS256'],
    'code_challenge_methods_supported'=>['plain'],'token_endpoint_auth_methods_supported'=>['none'],
    'scopes_supported'=>['openid'],'grant_types_supported'=>['password'],'response_modes_supported'=>['fragment'],
    'revocation_endpoint_auth_methods_supported'=>['none']] as $field=>$bad) {
    $calls=[];
    $answers['configuration']=[$field=>$bad]+$configuration;
    denied(502,$exchange,'Découverte · '.$field);
    check(array_column($calls,'endpoint')===['configuration'],'Aucun justificatif envoyé après découverte refusée');
}
$answers['configuration']=$configuration;
foreach ([['access_token'=>'incorrect'],['token_type'=>'Basic'],['expires_in'=>0],['expires_in'=>1801],
    ['expires_in'=>'1800'],['scope'=>'openid profile email'],['id_token'=>null],['id_token'=>'x.y.z'],
    ['id_token'=>$jwt.'='],['id_token'=>$jwt.'.x'],['id_token'=>str_repeat('x',8193)]] as $change) {
    $answers['token']=$change+$issued;
    denied(401,$exchange,'Réponse de jeton invalide');
}
[$head,$payload,$signature]=explode('.',$jwt);
$answers['token']=['id_token'=>$head.'.'.b64(encode(['sub'=>str_repeat('2',32)]+$claims)).'.'.$signature]+$issued;
$calls=[];
denied(401,$exchange,'Signature altérée');
check(array_column($calls,'endpoint')===['configuration','token','jwks'],'Aucun accès UserInfo avant validation de la signature');
foreach ([['alg'=>'none'],['alg'=>'HS256'],['typ'=>'at+jwt'],['crit'=>['b64']],['jku'=>'https://other.example.test'],
    ['jwk'=>$jwk],['kid'=>''],['kid'=>null],['kid'=>'absent']] as $change) {
    $answers['token']=['id_token'=>$sign([],$change)]+$issued;
    denied(401,$exchange,'En-tête JOSE inattendu');
}
foreach ([['iss'=>$issuer.'/'],['sub'=>null],['aud'=>'other'],['aud'=>[$config['client_id'],'other']],
    ['aud'=>(object)[$config['client_id']]],
    ['azp'=>'other'],['nonce'=>$state],['nonce'=>null],['iat'=>$now+120],['iat'=>(string)$now],['iat'=>$now-301],
    ['exp'=>$now],['exp'=>$now+301],['exp'=>(string)($now+300)],['nbf'=>$now+200],['at_hash'=>'incorrect']] as $change) {
    $answers['token']=['id_token'=>$sign($change)]+$issued;
    denied(401,$exchange,'Revendication signée incorrecte');
}
$answers['token']=['id_token'=>$sign(['aud'=>[$config['client_id']],'azp'=>$config['client_id'],
    'at_hash'=>b64(substr(hash('sha256',$token,true),0,16))])]+$issued;
check($exchange()['profile']===$profile,'Audience unique et at_hash corrects');
$answers['token']=$issued;
unset($answers['token']['scope']);
check($exchange()['profile']===$profile,'Périmètre inchangé omis de la réponse du fournisseur');
$answers['token']=$issued;
foreach ([[],[$jwk,$jwk],[['kid'=>'other']+$jwk],[['use'=>'enc']+$jwk],[['alg'=>'RS512']+$jwk],
    [['kty'=>'EC']+$jwk],[['key_ops'=>['sign']]+$jwk],[['d'=>'interdit']+$jwk],[['e'=>'AA']+$jwk],
    [['n'=>'non-canonique=']+$jwk],[['n'=>b64(str_repeat("\xFF",128))]+$jwk]] as $keys) {
    $answers['jwks']=['keys'=>$keys];
    denied(401,$exchange,'Jeu de clés invalide ou ambigu');
}
$answers['jwks']=$jwks;
$answers['userinfo']=['sub'=>str_repeat('3',32)]+$profile;
denied(401,$exchange,'UserInfo et jeton de sujets différents');
foreach ([['wp_id'=>0],['wp_id'=>Identity::LOCAL_MIN],['wp_id'=>'21'],['name'=>' '],['name'=>"Nom\r\n"],
    ['name'=>str_repeat('N',1001)],['sub'=>''],['copro_role'=>'subscriber'],['copro_role'=>['administrator']]] as $change) {
    $answers['userinfo']=$change+$profile;
    denied(403,$refresh,'Profil incorrect');
}
foreach (array_keys(Identity::ROLE_LABELS) as $role) {
    $answers['userinfo']=array_replace($profile,['copro_role'=>$role]);
    check($refresh()===$answers['userinfo'],'Rôle · '.$role);
    $current=$answers['userinfo'];
    $answers['userinfo']['copro_role']=\CoproFinance\Connect\ProfileIds::previous($role);
    check($refresh()===$current,'Ancienne extension · profil normalisé sans modifier les droits');
    $answers['userinfo']=$current;
    $answers['membership']=['copro_role'=>$role,'email'=>$email,'version'=>$version]+$admin;
    if ($role!=='administrator') denied(403,$mcp,'MCP historique réservé aux administrateurs');
    if ($role!==Identity::COUNCIL_ROLE) denied(403,$councilMcp,'Délégation réservée aux conseillers');
    else check($councilMcp()===['sub'=>$sub,'wp_id'=>21,'copro_role'=>$role,'version'=>$version],
        'Contrôle d’une délégation versionnée sans e-mail');
    if (in_array($role,['administrator',Identity::COUNCIL_ROLE],true)) {
        check($remind()['email']===$email,'Rappel autorisé');
    } else denied(403,$remind,'Rappel interdit');
}
foreach ([[],['version'=>null],['version'=>[]],['version'=>''],['version'=>str_repeat('G',32)],
    ['version'=>$version."\n"],['version'=>substr($version,1)]] as $change) {
    $answers['membership']=$admin+$change;
    denied(403,$mcp,'MCP exige une version valide de l’habilitation');
    $answers['userinfo']=$admin+['name'=>'Test']+$change;
    check(!isset($refresh()['version']),'Ancienne extension ou version invalide, aucun droit MCP depuis la session');
}
$answers['userinfo']=$admin+['name'=>'Test','version'=>$version];
check($refresh()['version']===$version,'Version de l’habilitation de la session administrateur');
check(!isset($refresh()['connectVersion']),'Un connecteur ancien ne transmet aucun numéro de logiciel');
foreach ([null,false,[],123,'1.2','1.2.3-beta','1.2.3<script>',$version] as $invalid) {
    $answers['userinfo']['copro_connect_version']=$invalid;
    check(!isset($refresh()['connectVersion']) && $refresh()['version']===$version,'Numéro absent ou invalide ignoré sans couper la session');
}
$answers['userinfo']['copro_connect_version']='1.6.0';
denied(403,$refresh,'Connect 1.6 exige un statut de responsabilité pour un administrateur');
$answers['userinfo']['copro_authority']='unexpected';
denied(403,$refresh,'Responsabilité inconnue refusée');
foreach (['principal','delegate','legacy'] as $level) {
    $answers['userinfo']['copro_authority']=$level;
    check($refresh()['authority']===$level,'État d’administration reçu de WordPress · '.$level);
}
foreach (['1.1.1'=>'update','1.2.0'=>'update',ConnectPlugin::VERSION=>'current','1.10.0'=>'newer','2.0.0'=>'newer','inconnu'=>'unknown'] as $active=>$expected) {
    $answers['userinfo']['copro_connect_version']=$active;
    $status=ConnectPlugin::status($issuer,$refresh()['connectVersion']??null);
    check($status===['installed'=>$expected==='unknown'?null:$active,'available'=>ConnectPlugin::VERSION,
        'status'=>$expected,'adminUrl'=>$issuer.'/wp-admin/'],'Statut du connecteur et sous-répertoire WordPress · '.$expected);
}
$answers['userinfo']=$profile+['version'=>$version,'copro_connect_version'=>ConnectPlugin::VERSION];
check($refresh()===$profile,'Aucune version pour le Conseil');
foreach ([['wp_id'=>22],['sub'=>str_repeat('3',32)],['email'=>null],['email'=>"a@example.test\nBcc: x@example.test"]] as $change) {
    $answers['membership']=$change+$admin+['email'=>$email];
    denied(403,$remind,'Identité ou courriel de rappel incorrect');
}
$calls=[];
$catalog=['roles'=>[],'total'=>0,'revision'=>$state];
$view=fn()=>$client->directory($token,['op'=>'roles']);
foreach (['closed','protected','review','network'] as $policy) {
    $answers['directory']=$catalog+['subscriber'=>$policy,'internal'=>'privé'];
    check($view()===$catalog+['subscriber'=>$policy],'État du verrou transmis seul');
}
foreach ([$catalog,$catalog+['subscriber'=>'inconnu']] as $legacy) {
    $answers['directory']=$legacy;
    check($view()===$catalog,'Ancien connecteur sans déblocage');
}
$calls=[];
$override=['revoke'=>['body'=>'','mime'=>null]];
$logout();
$override=['revoke'=>['body'=>'','status'=>204]];
$logout();
check(array_column($calls,'endpoint')===['revoke','revoke'],'Révocation sans corps');
foreach ([[401,['status'=>401]],[403,['status'=>403]],[502,['status'=>302]],[502,['status'=>500]],
    [502,['mime'=>'text/html']],[502,['body'=>'[]']],[502,['body'=>false]],[502,['body'=>'{']],
    [502,['body'=>encode(['error'=>$token])]],[502,['body'=>encode($profile+['x'=>str_repeat('x',65536)])]]] as [$status,$reply]) {
    $override=['userinfo'=>$reply];
    denied($status,$refresh,'Réponse HTTP refusée');
}
$override=['token'=>['status'=>400,'body'=>encode(['error_description'=>$config['client_secret']])]];
denied(401,$exchange,'Erreur de code sans exposition du corps');
$override=$calls=[];
// Validation du compte de première installation. Seules les données fictives de la session
// temporaire sont écrites sur disque. Le fournisseur et cURL restent simulés en mémoire.
$dir=sys_get_temp_dir().'/cf-oidc-session-'.bin2hex(random_bytes(10));
if (!mkdir($dir,0700)) throw new \RuntimeException('Dossier de test indisponible.');
try {
    $flow=new OidcFlow($portal,bin2hex(random_bytes(32)),true,$dir);
    $csrf=bin2hex(random_bytes(16));
    $_SERVER['REQUEST_METHOD']='GET';
    $_SERVER['REQUEST_URI']='/?action=oidcCallback';
    $begin=static function() use ($flow,$config,$csrf,$sign,$code,$issued,&$answers): void {
        parse_str(parse_url($flow->begin($config,$csrf),PHP_URL_QUERY),$query);
        $_COOKIE['__Host-CFSetup']=session_id();
        $_GET=['state'=>$query['state'],'code'=>$code];
        $answers['token']=['id_token'=>$sign(['nonce'=>$query['nonce']])]+$issued;
    };
    $answers['userinfo']=$admin+['name'=>'Test'];
    $begin();
    denied(403,fn()=>$flow->finish(),'Installation bloquée avec une extension sans version');
    check(end($calls)['endpoint']==='revoke','Jeton du test refusé révoqué');
    denied(403,fn()=>$flow->receipt($config,$csrf,true),'Aucune preuve conservée après le refus');
    $answers['userinfo']['version']=$version;
    $begin();
    $flow->finish();
    check($flow->receipt($config,$csrf,true)===['status'=>'verified','name'=>'Test'],'Confirmation sans version exposée');
    $answers['userinfo']['version']=bin2hex(random_bytes(16));
    denied(403,fn()=>$flow->receipt($config,$csrf,true),'Habilitation changée avant confirmation');
    unset($answers['userinfo']['version']);
    denied(403,fn()=>$flow->receipt($config,$csrf,true),'Version disparue avant confirmation');
    $flow->clear();
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) session_destroy();
    foreach (glob($dir.'/.connect/sess_*') as $file) unlink($file);
    if (is_dir($dir.'/.connect')) rmdir($dir.'/.connect');
    rmdir($dir);
}
$contact=['sub'=>$sub,'version'=>$version,'role'=>'administrator'];
$answers['membership']=['bindings'=>[$contact]];
check($client->contactBindings([21=>$sub])===[$sub=>['version'=>$version,'role'=>'administrator']],'Liaison de la fiche du contact');
foreach ([[$contact,$contact],[['sub'=>str_repeat('0',32)]+$contact],[['version'=>'']+$contact],[['role'=>'inconnu']+$contact]] as $bad) {
    $answers['membership']=['bindings'=>$bad];
    denied(502,fn()=>$client->contactBindings([21=>$sub]),'Refus de liaison de contact incorrecte');
}
$answers['membership']=['bindings'=>[]];
$calls=[];
check(!$client->contactBindings(array_fill(1,65,$sub)) && count($calls)===2,'Contrôle du carnet par lots de 64');
$calls=[];
foreach ([false,[],['127.0.0.1'],['11.22.33.44','192.168.0.9'],['10.1.1.1'],['100.64.0.1'],['169.254.169.254'],
    ['172.16.0.1'],['0.0.0.0'],['192.88.99.1'],['224.0.0.1'],['::1']] as $addresses) {
    denied(502,$refresh,'Adresse non publique ou résolution ambiguë');
}
check(!$calls,'Aucune connexion vers une adresse non publique');
echo "Client OpenID Connect · $count contrôles validés sur données fictives, sans réseau.",PHP_EOL;
