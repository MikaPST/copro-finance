<?php
declare(strict_types=1);
namespace CoproFinance\Connect {
    function wp_cache_delete(int|string $key, string $group): bool {
        return $group==='options' || \wp_cache_delete($key,$group);
    }
    function user_can(object $user, string $cap, ...$args): bool {
        return ($cap === 'manage_options' && $user->ID === ($GLOBALS['connectElevated'] ?? null)) || \user_can($user,$cap,...$args);
    }
    function wp_safe_remote_get(string $url, array $args): array {
        $GLOBALS['brandRequests'][]=[$url,$args];
        return ['body'=>json_encode($GLOBALS['testMailBrand']??null)];
    }
    function is_wp_error(mixed $value): bool {return false;}
    function wp_remote_retrieve_response_code(array $res): int {return 200;}
    function wp_remote_retrieve_body(array $res): string {return $res['body'];}
    function remove_action(string $name,callable $fn): void {
        foreach ($GLOBALS['connectHooks'][$name] as $i=>$action) if ($action===$fn) unset($GLOBALS['connectHooks'][$name][$i]);
    }
    function wp_mail(string $to, string $subject, string $message, array $headers=[]): bool {
        $mailer=new class {
            public string $Body,$AltBody;
            public array $assets=[];
            public function addStringEmbeddedImage(string $png,string $id): bool {
                $this->assets[$id]=hash('sha256',$png);
                return true;
            }
        };
        $mailer->Body=$message;
        foreach ($GLOBALS['connectHooks']['phpmailer_init']??[] as $fn) $fn($mailer);
        $GLOBALS['connectMail'][] = compact('to','subject','headers')+
            ['message'=>$mailer->Body,'alt'=>$mailer->AltBody??'','assets'=>$mailer->assets];
        return true;
    }
    function error_log(string $message): bool {$GLOBALS['connectLog'][] = $message; return true;}
    // Double du seul fichier facultatif. Le ZIP et l’extension de travail restent intacts.
    function fakePreset(string $path): bool {
        return basename($path) === 'preset.json' && isset($GLOBALS['testPreset']);
    }
    function file_exists(string $path): bool {return fakePreset($path) || \file_exists($path);}
    function is_readable(string $path): bool {return fakePreset($path) || \is_readable($path);}
    function is_file(string $path): bool {return fakePreset($path) || \is_file($path);}
    function file_get_contents(string $path, ...$args): string|false {
        return fakePreset($path) ? $GLOBALS['testPreset'] : \file_get_contents($path, ...$args);
    }
}
namespace {
use CoproFinance\Connect\{Access, Admin, Authority, Grants, Link, Provider, Reply};

require __DIR__.'/connect-plugin-fixture.php';
require_once __DIR__.'/../app/Services/ConnectPlugin.php';
const PORTAL = 'https://finance.example.test';
const CALLBACK = PORTAL.'/?action=oidcCallback';
const ISSUER = 'https://login.example.test/wordpress';
$count = 0;
function check(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    ++$GLOBALS['count'];
}
function refused(callable $fn, string $test): void {
    try {$fn();} catch (InvalidArgumentException|RuntimeException) {check(true, $test); return;}
    throw new RuntimeException($test);
}
function withdrawalFailure(int $id, bool $blocked): void {
    try {Admin::saveProfile($id);}
    catch (RuntimeException $error) {
        $notice = $error->getMessage();
        check(str_contains($notice, 'Retrait de l’accès à Copro Finance non confirmé.')
            && str_contains($notice, $blocked ? 'bloque ce compte' : 'peut encore être actif'),
            'Le formulaire signale précisément le retrait incertain');
        return;
    }
    throw new RuntimeException('Le formulaire a annoncé le succès du retrait.');
}
function screen(): string {
    ob_start();
    Admin::screen();
    return ob_get_clean();
}
function callProvider(string $endpoint, array $params = [], string $auth = '', array $server = [], string $extra = ''): Reply {
    $form = http_build_query($params, '', '&', PHP_QUERY_RFC3986).$extra;
    $post = in_array($endpoint, ['token', 'revoke', 'membership','directory','principal'], true);
    $uri = '/wordpress/?copro_finance='.$endpoint.(!$post && $form !== '' ? '&'.$form : '');
    return Provider::handle($server + [
        'HTTP_X_COPRO_FINANCE_PROFILES'=>'2',
        'REQUEST_METHOD' => $post ? 'POST' : 'GET', 'REQUEST_URI' => $uri, 'HTTP_HOST' => 'login.example.test',
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_AUTHORIZATION' => $auth,
    ], $post ? $form : '');
}
function authorize(array $changes = []): Reply {
    return callProvider('authorize', $changes + $GLOBALS['request']);
}
function code(): string {
    $out = authorize();
    if (!$out->location || !preg_match('~\A'.preg_quote(CALLBACK, '~').'&code=([0-9a-f]{64})&state='.$GLOBALS['request']['state'].'\z~', $out->location, $m)) {
        throw new RuntimeException('Code ou état inattendu.');
    }
    return $m[1];
}
function exchange(string $code, array $changes = [], ?string $auth = null, array $server = [], string $extra = ''): Reply {
    return callProvider('token', $changes + ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK,
        'code_verifier' => $GLOBALS['verifier']], $auth ?? $GLOBALS['basic'], $server, $extra);
}
function login(): array {
    $response = exchange(code());
    if ($response->status !== 200) throw new RuntimeException('Échange refusé.');
    return $response->body;
}
function userinfo(string $token): Reply {return callProvider('userinfo', [], 'Bearer '.$token);}
function membership(array $params): Reply {return callProvider('membership', $params, $GLOBALS['basic']);}
function decode64(string $encoded): string {return base64_decode(strtr($encoded, '-_', '+/'), true);}

check(count($connectRoles) === 3 && $connectRoles['copro_finance_syndic']['caps'] === [], 'Rôles dédiés');
check(apply_filters('option_default_role', 'copro_finance_coproprietaire') === 'subscriber', 'Aucun rôle métier par défaut');
check(Link::settings() === null && callProvider('configuration')->status === 503, 'Aucune liaison à l’activation');
check(str_contains(screen(), 'Créer la liaison'), 'Réglages disponibles');
foreach (['http://finance.example.test', 'https://x.local', 'https://127.0.0.1', 'https://x.y', 'https://a@b.test',
    'https://finance.example.test/path', PORTAL.'?x', PORTAL.'#a', PORTAL.':443', PORTAL.'//'] as $url) {
    refused(fn() => Link::address($url), 'URL portail refusée');
}
refused(fn() => Link::address('https://x.example.test/a/../b', true), 'Traversée refusée');
check(Link::address(ISSUER.'/', true) === ISSUER, 'Émetteur en sous-répertoire');
$preset = ['version' => 1, 'issuer' => ISSUER, 'portal' => PORTAL];
foreach (['{', '{"version":0,'.substr(json_encode($preset), 1), json_encode(['version' => '1'] + $preset),
    json_encode($preset + ['secret' => 'interdit']),
    json_encode(['portal' => 'https://x.test/non'] + $preset), json_encode(['issuer' => PORTAL] + $preset),
    str_repeat(' ', 4097)] as $testPreset) {
    refused(fn() => Link::create(PORTAL, 1), 'Paquet personnalisé invalide');
}
$testPreset = json_encode($preset);
check(str_contains(screen(), 'readonly value="'.PORTAL.'"'), 'Domaine prérempli et verrouillé');
refused(fn() => Link::create('https://autre.example.test', 1), 'Portail imposé côté serveur');
$connectHome = 'https://autre.example.test';
refused(fn() => Link::create(PORTAL, 1), 'Émetteur imposé côté serveur');
$connectHome = ISSUER;
$connectUser = 2;
refused(fn() => Link::create(PORTAL, 2), 'Création refusée au Conseil');
$connectUser = 1;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['cfc_action' => 'create', 'cfc_portal' => PORTAL, 'cfc_issuer' => ISSUER, 'cfc_nonce' => 'faux'];
Admin::load();
check(!Link::settings(), 'Pas de liaison sans confirmation');
$_POST['cfc_confirm'] = 'yes';
Admin::load();
check(!Link::settings(), 'Pas de liaison sans nonce valide');
$_POST['cfc_nonce'] = wp_create_nonce('copro-finance-connect:create:new');
Admin::load();
$settings = Link::settings();
check($settings['portal'] === PORTAL && $settings['issuer'] === ISSUER, 'Adresses administrateur');
$html = screen();
check((bool)preg_match('/id="cfc-secret"[^>]+value="([a-f0-9]{64})"/', $html, $matches), 'Secret copiable');
$secret = $matches[1];
check(!str_contains(screen(), $secret) && !str_contains(serialize($connectOptions), $secret), 'Secret affiché une seule fois');
check(!str_contains(serialize($connectOptions), 'PRIVATE KEY'), 'Clé privée chiffrée');
check(!str_contains($html, $settings['key']) && !str_contains($html, $settings['secret_hash']), 'Stockage privé absent de la page');
require __DIR__.'/connect-plugin-language.php';
$testPreset = json_encode(['portal' => 'https://change.example.test'] + $preset);
check(str_contains(screen(), 'liaison existante a été conservée') && Link::settings() === $settings, 'Aucun remplacement silencieux');
unset($testPreset);
$client = $settings['client_id'];
check(preg_match('/^[a-f0-9]{32}$/D', $client) === 1, 'Identifiant client');
check(Access::profile(1, $client)['copro_role'] === 'administrator' && !Access::profile(6, $client), 'Un seul administrateur autorisé explicitement');
refused(fn() => Link::create(PORTAL, 1), 'Seconde liaison bloquée');
$basic = 'Basic '.base64_encode($client.':'.$secret);
$metadata = callProvider('configuration')->body;
foreach (['authorization_endpoint' => 'authorize', 'token_endpoint' => 'token', 'userinfo_endpoint' => 'userinfo',
    'jwks_uri' => 'jwks', 'revocation_endpoint' => 'revoke'] as $field => $route) {
    check($metadata[$field] === ISSUER.'/?copro_finance='.$route, 'Adresse '.$route);
}
check($metadata['issuer'] === ISSUER && $metadata['id_token_signing_alg_values_supported'] === ['RS256']
    && $metadata['code_challenge_methods_supported'] === ['S256'] && $metadata['response_types_supported'] === ['code'], 'Découverte OIDC');
$jwk = callProvider('jwks')->body['keys'][0];
check(array_keys($jwk) === ['kty','use','alg','kid','n','e'] && $jwk['e'] === 'AQAB' && strlen(decode64($jwk['n'])) === 384, 'JWKS public RSA 3072');
$connectHttps = false;
check(callProvider('configuration')->status === 403, 'HTTPS obligatoire');
$connectHttps = true;
foreach ([['HTTP_HOST' => 'evil.example.test'], ['REQUEST_URI' => '/?copro_finance=configuration'],
    ['REQUEST_METHOD' => 'POST'], ['REQUEST_URI' => '/wordpress/?copro_finance=configuration&copro_finance=token']] as $server) {
    check(callProvider('configuration', [], '', $server)->status >= 400, 'Requête hors périmètre');
}
$verifier = bin2hex(random_bytes(32));
$request = ['client_id' => $client, 'scope' => 'openid profile', 'response_type' => 'code', 'redirect_uri' => CALLBACK,
    'state' => bin2hex(random_bytes(32)), 'nonce' => bin2hex(random_bytes(32)), 'code_challenge_method' => 'S256',
    'code_challenge' => Link::base64url(hash('sha256', $verifier, true))];
foreach ([['client_id' => 'x'], ['scope' => 'openid'], ['response_type' => 'token'], ['state' => 'a'], ['nonce' => ''],
    ['code_challenge_method' => 'plain'], ['code_challenge' => $verifier], ['redirect_uri' => CALLBACK.'&other=1'],
    ['redirect_uri' => PORTAL.'.other.test/?action=oidcCallback'], ['prompt' => 'none']] as $bad) {
    $res = authorize($bad);
    check($res->status === 400 && !$res->location, 'Autorisation invalide sans redirection');
}
check(callProvider('authorize', $request, '', [], '&state='.$request['state'])->status === 400, 'Doublon rejeté');
$connectUser = 0;
$redirect = authorize()->location;
check(str_starts_with($redirect, ISSUER.'/wp-login.php?redirect_to=')
    && str_contains(urldecode($redirect), ISSUER.'/?copro_finance=authorize&'), 'Parcours de connexion WordPress');
foreach ([2,3,4,5,6] as $connectUser) {
    check(authorize()->location === CALLBACK.'&error=access_denied&state='.$request['state'], 'Profil sans autorisation');
}
$connectUser = 1;
$connectCookies[1]['valid'] = false;
check(str_contains(authorize()->location, 'error=access_denied'), 'Cookie invalide');
$connectCookies[1]['valid'] = true;
$code = code();
check(exchange($code, [], '')->status === 401, 'Basic obligatoire');
check(exchange($code, [], 'Basic '.base64_encode($client.':'.str_repeat('b', 64)))->status === 401, 'Secret incorrect');
check(exchange($code, [], null, ['CONTENT_TYPE' => 'application/json'])->status === 415, 'Formulaire obligatoire');
check(exchange($code, [], null, [], '&code='.$code)->status === 400, 'Code en double');
check(exchange($code, ['redirect_uri' => CALLBACK.'/'])->status === 400, 'Retour exact lors de l’échange');
check(exchange($code, ['code_verifier' => str_repeat('x', 64)])->status === 400, 'PKCE vérifié');
check(exchange($code)->status === 400, 'Code consommé en cas de vérificateur incorrect');
$code = code();
$winner = null;
// Deux échanges lisent la même ligne avant le premier DELETE. Un seul peut valider l’échange.
$wpdb->afterRead = static function () use (&$winner, $code): void {$winner = exchange($code);};
$loser = exchange($code);
check($winner->status === 200 && $loser->status === 400, 'Consommation atomique');
check(exchange($code)->status === 400, 'Pas de rejeu');
$tokens = $winner->body;
$token = $tokens['access_token'];
check($tokens['token_type'] === 'Bearer' && $tokens['expires_in'] === 1800 && strlen($token) === 64, 'Jeton Bearer court');
[$header, $payload, $signature] = explode('.', $tokens['id_token']);
$jose = json_decode(decode64($header), true);
$claims = json_decode(decode64($payload), true);
check($jose['alg'] === 'RS256' && $jose['kid'] === $jwk['kid'] && $claims['aud'] === $client && $claims['iss'] === ISSUER
    && $claims['nonce'] === $request['nonce'] && $claims['exp'] - $claims['iat'] === 300 && strlen($claims['sub']) === 32,
    'Identité, audience, émetteur, nonce et durée de signature');
$public = openssl_pkey_get_details(openssl_pkey_get_private(Link::open($settings['key'], 'sign:'.$jwk['kid'])));
check($public['rsa']['n'] === decode64($jwk['n']) && openssl_verify($header.'.'.$payload, decode64($signature),
    $public['key'], OPENSSL_ALGO_SHA256) === 1, 'Signature RSA vérifiée par OpenSSL');
$stored = serialize($wpdb->db->query('SELECT * FROM wp_copro_finance_grants')->fetchAll());
check(!str_contains($stored, $token) && !str_contains($stored, $code) && !str_contains($stored, 'session-fictive'), 'Aucun jeton lisible en base');
$connectUser = 0;
$account = userinfo($token)->body;
$version = Access::profile(1, $client)['version'];
check(preg_match('/\A[0-9a-f]{32}\z/', $version) && $account === ['sub' => $claims['sub'], 'wp_id' => 1,
    'name' => 'Compte fictif 1', 'copro_role' => 'administrator', 'version' => $version,
    'copro_connect_version' => \CoproFinance\ConnectPlugin::VERSION, 'copro_authority'=>'principal'], 'Version de l’extension et habilitation administrateur distinctes, sans cookie ni courriel');
check(!isset($metadata['copro_connect_version']),'Aucun numéro de connecteur dans la découverte publique');
check(callProvider('userinfo')->status === 401 && callProvider('userinfo', ['access_token' => $token])->status === 400,
    'Bearer uniquement dans l’en-tête');
$connectUsers[1]->display_name = 'Nouveau nom';
check(userinfo($token)->body['name'] === 'Nouveau nom', 'Nom relu');
$selector = ['wp_id' => 1, 'sub' => $account['sub']];
$lookup = $selector + ['purpose' => 'mcp', 'binding' => 'version'];
$contactQuery = ['purpose'=>'contacts','accounts'=>'1:'.$account['sub']];
check(callProvider('membership',$contactQuery)->status===401,'Contacts réservés au client authentifié');
check(membership($contactQuery)->body===['bindings'=>[['sub'=>$account['sub'],'version'=>$account['version'],'role'=>'administrator']]],
    'Contacts sans nom, courriel ni annuaire');
check(membership(['accounts'=>'1:'.str_repeat('f',32)]+$contactQuery)->body===['bindings'=>[]],'Aucune recherche par identifiant seul');
foreach (['1','', $contactQuery['accounts'].','.$contactQuery['accounts']] as $invalid) {
    check(membership(['accounts'=>$invalid]+$contactQuery)->status===400,'Paire invalide ou dupliquée');
}
check(membership(['extra'=>'x']+$contactQuery)->status===400,'Refus des paramètres de contact supplémentaires');
$departure=['purpose'=>'departures','challenge'=>bin2hex(random_bytes(32))]+$contactQuery;
check(membership($departure)->body===['retired'=>[],'challenge'=>$departure['challenge']],'Identité active conservée');
check(membership(['challenge'=>'incorrect']+$departure)->status===400,'Défi indispensable au rattrapage');
check(membership(['accounts'=>implode(',',array_fill(0,65,$contactQuery['accounts']))]+$departure)->status===400,'Lot trop grand refusé');
check(membership(['accounts'=>'1:'.$account['sub'].',1:'.$account['sub']]+$departure)->status===400,'Départ en double refusé');
check(callProvider('membership',$departure)->status===401,'Aucun contrôle de départ sans authentification');
$connectUsers[1]->user_status=1;
check(membership($departure)->body['retired']===[$account['sub']],'Suspension reconnue');
$connectUsers[1]->user_status=0;
$wpdb->last_error='lecture indisponible';
check(!\CoproFinance\Connect\Departures::retired(1,str_repeat('f',32),$client),'Échec de lecture sans suppression');
$wpdb->last_error='';
check(callProvider('membership', $lookup)->status === 401, 'Authentification du service');
check(membership($selector + ['purpose' => 'mcp'])->status === 403, 'Ancien portail sans contrôle de version refusé');
check(membership(['binding' => 'other'] + $lookup)->status === 403, 'Contrat de version inconnu');
check(membership($lookup)->body === array_diff_key($account, ['name' => 1,'copro_connect_version' => 1]), 'MCP administrateur sans courriel ni numéro du connecteur');
check(membership(['purpose' => 'reminder'] + $selector)->body === ['sub' => $account['sub'], 'wp_id' => 1,
    'copro_role' => 'administrator', 'copro_authority'=>'principal', 'email' => 'compte1@example.test'], 'Rappel administrateur sans version');
check(membership(['purpose' => 'reminder'] + $lookup)->status === 400, 'Aucun paramètre de liaison MCP sur un rappel');
foreach ([['sub' => str_repeat('0', 32)], ['wp_id' => 6], ['wp_id' => 0], ['wp_id' => 1000000000000]] as $bad) {
    check(membership($bad + $lookup)->status === 403, 'Aucune recherche sans identité connue');
}
check(membership(['purpose' => 'list'] + $lookup)->status === 400, 'Aucun annuaire');
check(callProvider('revoke', ['token' => $token])->status === 401 && userinfo($token)->status === 200, 'Révocation authentifiée');
foreach ([1,2] as $round) check(callProvider('revoke', ['token' => $token, 'token_type_hint' => 'access_token'], $basic)->status === 200, 'Révocation idempotente');
check(userinfo($token)->status === 401, 'Accès révoqué');
$connectUser = 1;
$native = exchange(code(), [], '', ['PHP_AUTH_USER' => $client, 'PHP_AUTH_PW' => $secret]);
check($native->status === 200, 'PHP_AUTH_USER et PHP_AUTH_PW');
$code = code();
$wpdb->query('UPDATE wp_copro_finance_grants SET expires=0');
check(exchange($code)->status === 400 && userinfo($native->body['access_token'])->status === 401, 'Codes et jetons expirés');
Grants::cleanup();
check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_copro_finance_grants') === 0, 'Nettoyage');
$connectCookies[1]['expiration'] = (string)(time() + 40);
$short = login();
check($short['expires_in'] <= 40, 'Expiration de la session WordPress prioritaire');
$connectCookies[1]['expiration'] = (string)(time() - 1);
check(str_contains(authorize()->location, 'error=access_denied'), 'Cookie expiré');
$connectCookies[1]['expiration'] = (string)(time() + 7200);
$connectSessions[1]['session-fictive-1']['expiration'] = time() + 25;
check(login()['expires_in'] <= 25, 'Durée serveur WordPress prioritaire');
$connectSessions[1]['session-fictive-1']['expiration'] = time() + 7200;
$longLogin = static fn() => exchange(code(), ['copro_session' => 'renewable'])->body;
$refresh = static fn(string $value) => callProvider('token', ['grant_type' => 'refresh_token', 'refresh_token' => $value], $GLOBALS['basic']);
check(in_array('refresh_token', $metadata['grant_types_supported'], true) && !isset($tokens['refresh_token']),
    'Renouvellement sur demande explicite du portail');
$long = $longLogin();
check($long['expires_in'] === 1800 && $long['refresh_expires_in'] <= 7200 && $long['refresh_expires_in'] > 3600,
    'Durées distinctes bornées par WordPress');
check(userinfo($long['refresh_token'])->status === 401 && $refresh($long['access_token'])->status === 400,
    'Accès et renouvellement non interchangeables');
check(callProvider('token', ['grant_type'=>'refresh_token','refresh_token'=>$long['refresh_token']], '')->status === 401,
    'Le renouvellement exige le client authentifié');
$renewed = $refresh($long['refresh_token'])->body;
check($renewed['refresh_token'] !== $long['refresh_token'] && !isset($renewed['id_token'])
    && $refresh($long['refresh_token'])->status === 400 && userinfo($long['access_token'])->status === 401
    && userinfo($renewed['access_token'])->status === 200,'Rotation à usage unique et remplacement de l’accès');
callProvider('revoke', ['token'=>$renewed['refresh_token'],'token_type_hint'=>'refresh_token'], $basic);
check($refresh($renewed['refresh_token'])->status === 400 && userinfo($renewed['access_token'])->status === 401,
    'La déconnexion révoque les deux jetons');
$long = $longLogin();
$connectUsers[1]->spam = 1;
check($refresh($long['refresh_token'])->status === 400,'Un compte suspendu ne peut pas prolonger sa session');
$connectUsers[1]->spam = 0;
$long = $longLogin();
$code = code();
$active = login()['access_token'];
unset($connectSessions[1]['session-fictive-1']);
check($refresh($long['refresh_token'])->status === 400,'La fermeture de session WordPress interdit le renouvellement');
check(exchange($code)->status === 400 && userinfo($active)->status === 401, 'Fermeture de session WordPress');
$connectSessions[1]['session-fictive-1'] = ['expiration' => time() + 7200];
foreach (['spam', 'deleted', 'user_status'] as $flag) {
    $active = login()['access_token'];
    $connectUsers[1]->$flag = 1;
    check(membership($contactQuery)->body===['bindings'=>[]],'Contact désactivé invisible');
    check(userinfo($active)->status === 401 && membership($lookup)->status === 403, 'Compte désactivé · '.$flag);
    unset($connectUsers[1]->$flag);
}
$active = login()['access_token'];
$connectUsers[1]->roles[] = 'copro_finance_conseil_syndical';
check(userinfo($active)->status === 401 && !Access::role(1), 'Profils multiples refusés');
$connectUsers[1]->roles = ['administrator'];
foreach ([2,3,4] as $id) {
    $role = $connectUsers[$id]->roles[0];
    Access::allow($id, $client, $role);
    $connectUser = $id;
    $active = login()['access_token'];
    $profile = userinfo($active)->body;
    $previous = callProvider('userinfo', [], 'Bearer '.$active, ['HTTP_X_COPRO_FINANCE_PROFILES'=>''])->body;
    check($previous === array_replace($profile, ['copro_role'=>\CoproFinance\Connect\ProfileIds::previous($role)]),
        'Ancien portail · mêmes droits et même identité pour '.$role);
    check($profile['copro_role'] === $role && $profile['wp_id'] === $id && !array_key_exists('version', $profile)
        && !array_key_exists('copro_connect_version', $profile),
        'Rôle sans version '.$role);
    $candidate = ['wp_id' => $id, 'sub' => $profile['sub']];
    check(membership($candidate + ['purpose' => 'mcp', 'binding' => 'version'])->status === 403, 'Accès MCP historique réservé aux administrateurs');
    $delegated = membership($candidate + ['purpose' => 'mcp_council', 'binding' => 'version']);
    check($delegated->status === ($id === 2 ? 200 : 403) && isset($delegated->body['version']) === ($id === 2)
        && !isset($delegated->body['email']), 'Le contrôle délégué ne reconnaît que les profils du conseil');
    check(membership($candidate + ['purpose' => 'mcp_council'])->status === 403, 'Version exigée pour une délégation');
    $reminder = membership($candidate + ['purpose' => 'reminder']);
    check($reminder->status === ($id === 2 ? 200 : 403) && !array_key_exists('version', $reminder->body), 'Destinataires de rappels');
    $connectUser = 1;
}
$connectUsers[4]->roles[] = 'subscriber';
check(!Access::role(4) && userinfo($active)->status === 401, 'Syndic sans cumul');
$connectUsers[4]->roles = ['copro_finance_syndic'];
refused(fn() => Access::allow(5, $client, 'administrator'), 'Aucune promotion par le portail');
$connectUser = 2;
$active = login()['access_token'];
$sub = userinfo($active)->body['sub'];
$connectUsers[2]->roles = ['subscriber'];
check(userinfo($active)->status === 401, 'Retrait de rôle effectif');
($connectHooks['set_user_role'][0])(2);
$connectUsers[2]->roles = ['copro_finance_conseil_syndical'];
check(!Access::profile(2, $client), 'Réattribution du rôle sans autorisation implicite');
$connectUser = 1;
$errors = new class {
    public array $messages = [];
    public function add(string $code, string $message): void {$this->messages[] = $code;}
    public function has_errors(): bool {return $this->messages !== [];}
};
$_POST = ['cfc_profile_nonce' => 'invalide', 'cfc_profile' => 'copro_finance_conseil_syndical'];
Admin::checkProfile($errors, true, $connectUsers[2]);
Admin::saveProfile(2);
check(!Access::profile(2, $client) && $errors->messages === ['cfc_denied'], 'Nonce de profil requis');
$_POST['cfc_profile_nonce'] = wp_create_nonce('copro-finance-connect:profile-2:'.$jwk['kid']);
Admin::checkProfile($errors, true, $connectUsers[2]);
Admin::saveProfile(2);
check(!Access::profile(2, $client), 'Un profil WordPress en erreur ne valide pas les droits');
$errors->messages = [];
$_POST['cfc_profile'] = 'administrator';
Admin::checkProfile($errors, true, $connectUsers[2]);
check($errors->messages === ['cfc_role'], 'Profil du portail différent du rôle WordPress');
$errors->messages = [];
$_POST['cfc_profile'] = 'copro_finance_conseil_syndical';
Admin::checkProfile($errors, true, $connectUsers[2]);
check(!Access::profile(2, $client), 'Aucun changement avant succès de WordPress');
Admin::saveProfile(2);
check(Access::profile(2, $client)['sub'] === $sub, 'Sujet stable après retrait et nouvelle autorisation');
$connectUser = 2;
$active = login()['access_token'];
$connectUser = 1;
$_POST['cfc_profile'] = '';
Admin::checkProfile($errors, true, $connectUsers[2]);
Admin::saveProfile(2);
check(!Access::profile(2, $client), 'Révocation depuis le profil');
check(Access::revoke(2) && !Access::blocked(2) && empty($connectLog), 'Droit déjà absent sans fausse alerte');
Access::allow(2, $client, 'copro_finance_conseil_syndical');
check(userinfo($active)->status === 401, 'Pas de résurrection après retrait');
unset($connectMeta[2]);
Access::allow(2, $client, 'copro_finance_conseil_syndical');
check(Access::profile(2, $client)['sub'] !== $sub, 'Numéro WordPress réutilisé sans réattribution du sujet');

// Une extension WordPress peut court-circuiter la suppression, y compris en annonçant un succès.
$accessKey = '_copro_finance_connect_1_access';
add_filter('delete_user_metadata', static function ($value, $id, $key) use ($accessKey) {
    if ($key !== $accessKey || ($GLOBALS['denyDeleteFor'] ?? 0) !== $id) return $value;
    if ($GLOBALS['deleteReply'] === 'exception') throw new RuntimeException($GLOBALS['secret']);
    if ($GLOBALS['deleteReply'] === true) $GLOBALS['connectCachedMeta'][$id] = [];
    return $GLOBALS['deleteReply'];
}, 10, 3);
$denyDeleteFor = 1;
$deleteReply = false;
$beforeWithdrawal = login()['access_token'];
$duringWithdrawal = login()['access_token'];
$pendingCode = code();
$_POST = ['cfc_profile_nonce' => wp_create_nonce('copro-finance-connect:profile-1:'.$jwk['kid']), 'cfc_profile' => ''];
Admin::checkProfile($errors, true, $connectUsers[1]);
Admin::saveProfile(1);
check($errors->messages===['cfc_denied'] && Access::profile(1,$client), 'Retrait du principal interdit sur sa fiche WordPress');
$errors->messages=[];
check(!Access::revoke(1), 'Un retrait automatique refusé ne passe pas inaperçu');
check($connectMeta[1][$accessKey]['version'] === $version && Access::blocked(1)
    && !Access::profile(1, $client), 'Blocage indépendant de la ligne dont la suppression est refusée');
check(userinfo($duringWithdrawal)->status === 401 && exchange($pendingCode)->status === 400
    && membership($lookup)->status === 403 && membership($selector + ['purpose'=>'reminder'])->status === 403,
    'Blocage de la session, du code en cours, de MCP et des rappels');
check(str_contains(authorize()->location, 'error=access_denied'), 'Aucune nouvelle session pendant le blocage');
check(!Access::blocked(2) && Access::profile(2, $client) !== null, 'Autre compte inchangé');
$connectBlog = 2;
check(!Access::blocked(1), 'Blocage limité au site WordPress concerné');
$connectBlog = 1;
$connectUser = 2;
ob_start();
Admin::withdrawalNotice();
check(ob_get_clean() === '', 'Aucune alerte communiquée au Conseil');
$connectUser = 1;
ob_start();
($connectHooks['admin_notices'][0])();
$alert = ob_get_clean();
check(str_contains($alert, 'Retrait de l’accès') && !str_contains($alert, $version), 'Alerte visible dans l’administration');
ob_start();
Admin::profile($connectUsers[1]);
check(ob_get_clean()==='', 'Aucun formulaire de modification sur la fiche du titulaire');
$_POST['cfc_profile'] = 'administrator';
Admin::checkProfile($errors, true, $connectUsers[1]);
check($errors->messages === ['cfc_denied'], 'Réautorisation interdite tant que le retrait reste à confirmer');
$errors->messages = [];
refused(fn() => Access::allow(1, $client, 'administrator'), 'Réautorisation directe également vérifiée');
$deleteReply = true;
check(!Access::revoke(1) && Access::blocked(1), 'Succès apparent sans suppression refusé après invalidation du cache');
$denyDeleteFor = 0;
$connectOptionsReadOnly = true;
check(!Access::revoke(1) && Access::blocked(1) && !isset($connectMeta[1][$accessKey]),
    'Échec de suppression du verrou signalé après retrait de la métadonnée');
$connectOptionsReadOnly = false;
check(Access::revoke(1), 'Retrait confirmé par le connecteur');
check(!Access::blocked(1) && !Access::profile(1, $client), 'Nouvel enregistrement du retrait confirmé');
ob_start();
Admin::withdrawalNotice();
check(ob_get_clean() === '', 'L’alerte de retrait disparaît dès sa confirmation');
Access::allow(1,$client,'administrator');
$renewed = membership($lookup)->body;
check($renewed['sub'] === $account['sub'] && $renewed['version'] !== $version
    && $renewed['version'] === userinfo(login()['access_token'])->body['version'],
    'Sujet conservé et version MCP renouvelée après réautorisation');
check(userinfo($beforeWithdrawal)->status === 401, 'Ancienne session inutilisable après réautorisation');

// Les retraits automatiques ne doivent pas interrompre une opération native WordPress.
$denyDeleteFor = 2;
$deleteReply = 'exception';
foreach (['set_user_role','add_user_role','remove_user_role','remove_user_from_blog','delete_user'] as $hook) {
    $previous = Access::profile(2, $client)['version'];
    check(in_array([Access::class, 'revoke'], $connectHooks[$hook], true), 'Révocation enregistrée sur '.$hook);
    Access::revoke(2);
    check(Access::blocked(2) && !Access::profile(2, $client), 'Retrait non confirmé par '.$hook);
    $denyDeleteFor = 0;
    Access::allow(2, $client, 'copro_finance_conseil_syndical');
    check(!Access::blocked(2) && Access::profile(2, $client)['version'] !== $previous, 'Nouvelle version après '.$hook);
    $denyDeleteFor = 2;
}
$deleteReply = false;
$_POST = ['cfc_profile_nonce' => wp_create_nonce('copro-finance-connect:profile-2:'.$jwk['kid']),
    'cfc_profile' => 'copro_finance_conseil_syndical'];
Admin::checkProfile($errors, true, $connectUsers[2]);
$connectUsers[2]->roles = ['subscriber'];
withdrawalFailure(2, true);
$connectUsers[2]->roles = ['copro_finance_conseil_syndical'];
check(!Access::profile(2, $client), 'Le retrait de secours après changement de rôle est vérifié');
$denyDeleteFor = 0;
$connectReadError = $secret;
check(!Access::revoke(2) && Access::blocked(2), 'Relecture impossible traitée comme un retrait incertain');
unset($connectReadError);
Access::allow(2, $client, 'copro_finance_conseil_syndical');
$denyDeleteFor = 2;
$connectOptionsReadOnly = true;
$_POST['cfc_profile'] = '';
Admin::checkProfile($errors, true, $connectUsers[2]);
withdrawalFailure(2, false);
check(str_contains(end($connectLog), 'blocage non confirmé'), 'Alerte explicite si les deux écritures sont impossibles');
foreach ([$secret, $version, $client, $account['sub'], $duringWithdrawal, $beforeWithdrawal, $pendingCode] as $private) {
    check(!str_contains(implode("\n", $connectLog), $private), 'Trace sans secret ni donnée d’identité');
}
$denyDeleteFor = 0;
$connectOptionsReadOnly = false;
check(Access::revoke(2) && !Access::profile(2, $client), 'Retrait effectif dès le rétablissement du stockage');
// Annuaire d’une résidence fictive. Ni la lecture ni l’aperçu ne créent de droits.
function directoryRequest(string $token, array $p, ?string $auth = null): Reply {
    return callProvider('directory',['token'=>$token,'request'=>json_encode($p,JSON_THROW_ON_ERROR)], $auth ?? $GLOBALS['basic']);
}
function directoryApply(string $token, array $p): Reply {
    $preview=directoryRequest($token,$p);
    check($preview->status===200 && isset($preview->body['review']), 'Aperçu obligatoire');
    return directoryRequest($token,['op'=>'apply','review'=>$preview->body['review'],'confirm'=>true]);
}
$connectUser=1;
$adminToken=login()['access_token'];
$rolesView=['op'=>'roles'];
$membersView=['op'=>'members'];
add_role('administrator','Administrateur',['manage_options'=>true]);
add_role('subscriber','Copropriétaire',[]);
update_option('default_role','subscriber',false);
update_option('users_can_register','0',false);
add_role('parc','Résidents',[]);
add_role('comite','Comité',[]);
$connectUsers[5]->roles=['parc'];
$connectUsers[5]->display_name='nom@example.test';
$connectUsers[2]->roles=['copro_finance_conseil_syndical'];
Access::allow(2,$client,'copro_finance_conseil_syndical');
$connectUser=2;
$other=login()['access_token'];
$connectUser=1;
check(directoryRequest($adminToken,$rolesView,'')->status===401,'Secret de liaison obligatoire');
check(directoryRequest(str_repeat('0',64),$rolesView)->status===403,'Session administrative obligatoire');
check(directoryRequest($other,$membersView)->status===403,'Conseil exclu de l’annuaire');
$catalog=directoryRequest($adminToken,$rolesView)->body;
$members=directoryRequest($adminToken,$membersView)->body;
check($catalog['total']===6 && !str_contains(json_encode($members),'@'),'Effectifs sans adresse e-mail');
$accountRow=static function(int $id) use($adminToken,$membersView):array {
    return array_column(directoryRequest($adminToken,$membersView)->body['members'],null,'id')[$id];
};
$exception=static function(int $id,bool $exclude) use($accountRow):array {
    return ['op'=>'exception','id'=>$id,'stamp'=>$accountRow($id)['stamp'],'exclude'=>$exclude];
};
check(directoryRequest($adminToken,$exception(1,true))->status===403 &&
    directoryRequest($adminToken,$exception(6,true))->status===403,'Administrateurs protégés');
$rule=static function(string $slug,string $profile) use($adminToken,$rolesView):array {
    $revision=directoryRequest($adminToken,$rolesView)->body['revision'];
    return ['op'=>'rules','revision'=>$revision,'changes'=>[compact('slug','profile')]];
};
foreach ([['administrator','copro_finance_coproprietaire'],['subscriber','copro_finance_coproprietaire'],
    ['parc','administrator'],['copro_finance_syndic','copro_finance_conseil_syndical'],['absent','copro_finance_syndic']] as $pair) {
    check(directoryRequest($adminToken,$rule(...$pair))->status===422,'Règle protégée ou invalide');
}
// Ce rôle conserve son identifiant technique même après renommage dans WordPress.
$connectUsers[5]->roles=['subscriber'];
$subscriber=static function(string $profile='copro_finance_coproprietaire') use($rule):array {
    $p=$rule('subscriber',$profile);
    $p['changes'][0]['unlock']=true;
    return $p;
};
$stateOfSubscribers=static fn()=>directoryRequest($adminToken,$rolesView)->body['subscriber'];
check($stateOfSubscribers()==='closed' && $accountRow(5)['profile']==='', 'Abonné par défaut fermé, aucun droit implicite');
foreach (['administrator','copro_finance_conseil_syndical','copro_finance_syndic'] as $profile) {
    check(directoryRequest($adminToken,$subscriber($profile))->status===422,'Abonné limité à la lecture');
}
$notExplicit=$subscriber();
$notExplicit['changes'][0]['unlock']='true';
check(directoryRequest($adminToken,$notExplicit)->status===422,'Le déblocage exige un consentement booléen explicite');
$connectRoles['subscriber']['caps']=['manage_options'=>true];
check(directoryRequest($adminToken,$subscriber())->status===422,'Rôle administrateur renommé toujours protégé');
$connectRoles['subscriber']['caps']=[];
$preview=directoryRequest($adminToken,$subscriber())->body;
check($preview['changes'][0]['count']===1 && $preview['changes'][0]['next']==='copro_finance_coproprietaire'
    && $accountRow(5)['profile']==='','Aperçu de l’effectif sans autorisation');
update_option('users_can_register',1,false);
check($stateOfSubscribers()==='protected' && directoryRequest($adminToken,$subscriber())->status===422,
    'Inscriptions publiques ouvertes, déblocage interdit');
update_option('users_can_register',0,false);
check(directoryRequest($adminToken,['op'=>'apply','review'=>$preview['review'],'confirm'=>true])->status===409,
    'Même une réouverture temporaire invalide un ancien aperçu');
check(directoryApply($adminToken,$exception(5,true))->status===200 &&
    directoryApply($adminToken,$subscriber())->status===200 && $accountRow(5)['source']==='excluded',
    'Exclusion préservée pendant le déblocage');
check(directoryApply($adminToken,$exception(5,false))->status===200 &&
    $accountRow(5)['profile']==='copro_finance_coproprietaire','Levée de l’exclusion, seul le profil lecteur est attribué');
update_option('users_can_register','0',false);
check($accountRow(5)['profile']==='copro_finance_coproprietaire','Une réécriture du réglage fermé ne retire pas les droits');
$connectUser=5;
$reader=login()['access_token'];
$idle=login()['access_token'];
$connectUser=1;
check(userinfo($reader)->body['copro_role']==='copro_finance_coproprietaire','Connexion de l’abonné en lecture seule');
update_option('users_can_register','1',false);
check(userinfo($reader)->status===401 && $accountRow(5)['profile']==='' && userinfo($other)->status===200,
    'Réouverture, retrait de session limité à l’abonné');
update_option('users_can_register','0',false);
check($stateOfSubscribers()==='review' && $accountRow(5)['profile']==='' && !Access::profile(5,$client),
    'Nouvelle fermeture sans rétablissement automatique de la règle');
check(directoryApply($adminToken,$subscriber())->status===200 && userinfo($idle)->status===401,
    'Une ancienne session restée inactive ne peut pas reprendre après revalidation');
check(directoryApply($adminToken,$rule('subscriber',''))->status===200 && $accountRow(5)['profile']==='',
    'Reverrouillage manuel du rôle');
update_option('default_role','parc',false);
check(directoryRequest($adminToken,$rule('parc','copro_finance_coproprietaire'))->status===422,'Autre rôle par défaut protégé');
update_option('users_can_register','1',false);
check(directoryRequest($adminToken,$subscriber())->status===422,'Abonné protégé même s’il n’est plus le rôle par défaut');
delete_option('users_can_register');
check(directoryRequest($adminToken,$subscriber())->status===422,'Absence de réglage, pas de déblocage');
update_option('default_role','subscriber',false);
update_option('users_can_register',false,false);
$connectMultisite=true;
foreach (['all','user','blog','inconnu'] as $networkMode) {
    update_site_option('registration',$networkMode);
    check(directoryRequest($adminToken,$subscriber())->status===422,'Réseau avec inscription ou état incertain');
}
update_site_option('registration','none');
check(directoryApply($adminToken,$subscriber())->status===200 && $accountRow(5)['profile']==='copro_finance_coproprietaire',
    'Réseau fermé, activation explicite');
$connectOtherSite=5;
check(Access::decision(5,$client)['source']==='unavailable','Adhésion au site de la résidence obligatoire');
$connectOtherSite=0;
update_site_option('registration','user');
update_site_option('registration','none');
check($stateOfSubscribers()==='review' && $accountRow(5)['profile']==='','Réactivation réseau après validation uniquement');
check(directoryApply($adminToken,$subscriber())->status===200,'Réactivation explicite sur réseau fermé');
$connectNetwork['registration']='all';
check($accountRow(5)['profile']==='','Inscriptions observées sans notification locale');
$connectNetwork['registration']='none';
check($stateOfSubscribers()==='review' && $accountRow(5)['profile']==='','Suspension conservée même sans notification locale');
$connectMainSite=2;
check($stateOfSubscribers()==='network' && directoryRequest($adminToken,$subscriber())->status===422,
    'Sous-site sans observation sur le site principal, déblocage refusé');
$connectSiteOptions[2]['active_plugins']=['copro-finance-connect/copro-finance-connect.php'];
check($stateOfSubscribers()!=='network','Le sous-site peut utiliser le même connecteur actif sur le site principal');
check(directoryApply($adminToken,$subscriber())->status===200,'Activation explicite depuis le sous-site observé');
$connectUser=5;
$subsiteSession=login()['access_token'];
$connectUser=1;
check(userinfo($subsiteSession)->status===200,'Session du sous-site autorisée');
$connectSiteOptions[2]['active_plugins']=[];
check(userinfo($subsiteSession)->status===401 && $stateOfSubscribers()==='network',
    'Retrait de l’observateur, fermeture immédiate de l’accès abonné');
$connectSiteOptions[2]['active_plugins']=['copro-finance-connect/copro-finance-connect.php'];
check($stateOfSubscribers()==='review' && !Access::profile(5,$client),'Le retour de l’observateur exige une revalidation');
$connectMainSite=1;
$connectMultisite=false;
$connectUsers[5]->roles=['parc'];
Access::revoke(5);
$map=$rule('parc','copro_finance_coproprietaire');
$proposal=directoryRequest($adminToken,$map)->body;
check($accountRow(5)['source']==='none' && !Access::profile(5,$client),'Proposition sans effet');
$apply=['op'=>'apply','review'=>$proposal['review']];
check(directoryRequest($adminToken,$apply)->status===400,'Confirmation explicite obligatoire');
$apply['confirm']=true;
check(directoryRequest($adminToken,$apply)->status===200 && directoryRequest($adminToken,$apply)->status===409,'Aperçu à usage unique');
check(directoryRequest($adminToken,$map)->status===409,'Ancienne version refusée');
check($accountRow(5)['source']==='rule' && !Access::profile(5,$client),'Aucun droit provisionné par la consultation');
$connectUser=5;
$visitor=login()['access_token'];
$old=login()['access_token'];
$connectUser=1;
check(userinfo($visitor)->body['copro_role']==='copro_finance_coproprietaire','Connexion par rôle personnalisé');
check(directoryApply($adminToken,$exception(5,true))->status===200 && userinfo($visitor)->status===401,'Exclusion immédiate');
check(directoryApply($adminToken,$exception(5,false))->status===200 && userinfo($old)->status===401,'Pas de reprise de session');
check(directoryApply($adminToken,$exception(2,true))->status===200 && userinfo($other)->status===401 &&
    directoryApply($adminToken,$exception(2,false))->status===200 && $accountRow(2)['source']==='manual','Droit individuel suspendu et rétabli');
check(directoryApply($adminToken,$rule('comite','copro_finance_conseil_syndical'))->status===200,'Seconde correspondance');
$stale=$exception(5,true);
$connectUsers[5]->roles=['parc','comite'];
check($accountRow(5)['source']==='conflict' && directoryRequest($adminToken,$stale)->status===409,'Conflit et compte modifié refusés');
$connectUsers[5]->roles=['parc'];
check(directoryApply($adminToken,$exception(5,true))->status===200,'Exclusion avant changement de rôle');
$connectUsers[5]->roles=['comite'];
Access::revoke(5);
check($accountRow(5)['source']==='excluded','Exclusion conservée après changement de rôle');
check(directoryApply($adminToken,$exception(5,false))->status===200 && $accountRow(5)['profile']==='copro_finance_conseil_syndical','Règle actuelle à la levée de l’exclusion');
$connectUser=5;
$old=login()['access_token'];
$connectUser=1;
check(directoryApply($adminToken,$rule('comite',''))->status===200 &&
    directoryApply($adminToken,$rule('comite','copro_finance_conseil_syndical'))->status===200 &&
    userinfo($old)->status===401,'Le retrait puis rétablissement de la règle invalide la session');
$active = login()['access_token'];
$code = code();
$_POST = ['cfc_action' => 'rotate', 'cfc_confirm' => 'yes', 'cfc_nonce' => wp_create_nonce('copro-finance-connect:rotate:new')];
Admin::load();
check(Link::settings() === $settings, 'Formulaire périmé sans renouvellement');
require __DIR__.'/connect-authority.php';
$active = login()['access_token'];
$code = code();
$newSecret = Link::rotate();
$newSettings = Link::settings();
check($newSettings['client_id'] === $client && $newSettings['jwk']['kid'] !== $jwk['kid'] && $newSecret !== $secret,
    'Nouveau secret et nouvelle clé, même client');
check(userinfo($active)->status === 401 && exchange($code)->status === 401, 'Ancien jeton et ancien secret invalidés');
$basic = 'Basic '.base64_encode($client.':'.$newSecret);
check(exchange($code)->status === 400 && userinfo(login()['access_token'])->body['sub'] === $account['sub'], 'Anciens codes invalides, sujet conservé');
$_POST = ['cfc_action' => 'disable', 'cfc_confirm' => 'yes',
    'cfc_nonce' => wp_create_nonce('copro-finance-connect:disable:'.$newSettings['jwk']['kid'])];
Admin::load();
check(!Link::settings() && !Access::profile(1, $client) && callProvider('userinfo')->status === 503, 'Désactivation');
Link::create(PORTAL, 1);
$next = Link::settings();
check($next['client_id'] !== $client && Access::profile(1, $next['client_id'])['sub'] === $account['sub']
    && !Access::profile(2, $next['client_id']), 'Nouvelle liaison avec réautorisation obligatoire');
check(Access::decision(5,$next['client_id'])['source']==='none','Règles liées au seul portail autorisé');
($connectDeactivate)();
check(!Link::settings(), 'Désactivation de l’extension');
echo "Copro Finance Connect · $count contrôles fictifs validés.",PHP_EOL;
}
