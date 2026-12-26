<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

final readonly class Reply {
    public function __construct(
        public int $status = 200, public array $body = [], public ?string $location = null, public ?string $challenge = null
    ) {}
}

final class ProtocolError extends \RuntimeException {
    public function __construct(string $reason = 'invalid_request', int $status = 400, public ?string $challenge = null) {
        parent::__construct($reason, $status);
    }
}

/** Un seul client confidentiel, flux code avec PKCE S256, sans jeton de renouvellement. */
final class Provider {
    private const HEX = '/\A[a-f0-9]{64}\z/';
    private const BASIC = 'Basic realm="Copro Finance"';
    private const BEARER = 'Bearer realm="Copro Finance", error="invalid_token"';

    public static function dispatch(): never {
        nocache_headers();
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        $body = file_get_contents('php://input', false, null, 0, 32769);
        $reply = self::handle(wp_unslash($_SERVER), $body === false ? '' : $body);
        if ($reply->location !== null) {
            wp_redirect($reply->location, 302, 'Copro Finance Connect');
            exit;
        }
        status_header($reply->status);
        if ($reply->challenge !== null) header('WWW-Authenticate: '.$reply->challenge);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode((object)$reply->body, JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function handle(#[\SensitiveParameter] array $server, #[\SensitiveParameter] string $body = ''): Reply {
        try {
            if (!is_ssl()) throw new ProtocolError('invalid_request', 403);
            $settings = Link::settings();
            if (!$settings) throw new ProtocolError('temporarily_unavailable', 503);
            $issuer = Link::issuer();
            if ($settings['issuer'] !== $issuer || Link::address($settings['portal']) !== $settings['portal']
                || strtolower($server['HTTP_HOST'] ?? '') !== parse_url($issuer, PHP_URL_HOST)) {
                throw new ProtocolError('invalid_request', 403);
            }
            [$path, $query] = array_pad(explode('?', $server['REQUEST_URI'] ?? '', 2), 2, '');
            if ($path !== (parse_url($issuer, PHP_URL_PATH) ?? '').'/') throw new ProtocolError();
            $params = self::params($query);
            $route = $params['copro_finance'] ?? '';
            unset($params['copro_finance']);
            if ($route !== 'authorize' && $params) throw new ProtocolError();
            $post = in_array($route, ['token', 'revoke', 'membership', 'directory', 'principal'], true);
            if (($server['REQUEST_METHOD'] ?? '') !== ($post ? 'POST' : 'GET')) {
                throw new ProtocolError('invalid_request', 405);
            }
            if ($post) {
                if (strtolower(trim(explode(';', $server['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') {
                    throw new ProtocolError('invalid_request', 415);
                }
                self::authenticate($server, $settings);
                $params = self::params($body, $route === 'directory' ? 32768 : 4096);
            } elseif ($body !== '') {
                throw new ProtocolError();
            }
            $reply = match ($route) {
                'configuration' => self::discovery($issuer),
                'jwks' => new Reply(body: ['keys' => [$settings['jwk']]]),
                'authorize' => self::authorize($params, $settings),
                'token' => self::token($params, $settings),
                'userinfo' => self::userinfo($server, $settings),
                'revoke' => self::revoke($params, $settings),
                'directory' => RoleDirectory::handle($params, $settings),
                'membership' => self::membership($params, $settings),
                'principal' => Authority::recover($params, $settings),
                default => throw new ProtocolError('invalid_request', 404),
            };
            if (in_array($route, ['userinfo', 'directory', 'membership'], true)
                && ($server['HTTP_X_COPRO_FINANCE_PROFILES'] ?? '') !== '2') {
                return new Reply($reply->status, ProfileIds::previousReply($reply->body), $reply->location, $reply->challenge);
            }
            return $reply;
        } catch (ProtocolError $e) {
            return new Reply($e->getCode(), ['error' => $e->getMessage()], challenge: $e->challenge);
        } catch (\Throwable) {
            // Aucun en-tête, jeton, message SQL ou contenu de session dans les erreurs publiques.
            return new Reply(503, ['error' => 'temporarily_unavailable']);
        }
    }

    private static function discovery(string $issuer): Reply {
        $url = $issuer.'/?copro_finance=';
        return new Reply(body: [
            'issuer' => $issuer, 'authorization_endpoint' => $url.'authorize',
            'token_endpoint' => $url.'token', 'userinfo_endpoint' => $url.'userinfo',
            'jwks_uri' => $url.'jwks', 'revocation_endpoint' => $url.'revoke',
            'response_types_supported' => ['code'], 'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'], 'subject_types_supported' => ['public'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
            'revocation_endpoint_auth_methods_supported' => ['client_secret_basic'],
            'id_token_signing_alg_values_supported' => ['RS256'], 'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => ['openid', 'profile'],
            'claims_supported' => ['iss', 'aud', 'sub', 'iat', 'exp', 'nonce', 'wp_id', 'name', 'copro_role', 'version', 'copro_connect_version', 'copro_authority'],
        ]);
    }

    /** PHP écrase les doublons en remplissant $_GET et $_POST. Lire les paramètres d’origine. */
    private static function params(#[\SensitiveParameter] string $encoded, int $limit = 4096): array {
        if (strlen($encoded) > $limit || preg_match('/%(?![0-9a-f]{2})/i', $encoded)) throw new ProtocolError();
        $params = [];
        foreach (explode('&', $encoded) as $pair) {
            $parts = explode('=', $pair, 2);
            if (count($parts) !== 2) throw new ProtocolError();
            $key = urldecode($parts[0]);
            if (!preg_match('/\A[a-z_]{1,32}\z/', $key) || isset($params[$key])) throw new ProtocolError();
            $params[$key] = urldecode($parts[1]);
        }
        return $params;
    }

    private static function header(#[\SensitiveParameter] array $server): string {
        $direct = $server['HTTP_AUTHORIZATION'] ?? '';
        $redirect = $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($direct !== '' && $redirect !== '' && $direct !== $redirect) throw new ProtocolError();
        $header = $direct !== '' ? $direct : $redirect;
        if (strlen($header) > 512) throw new ProtocolError();
        return $header;
    }

    private static function authenticate(#[\SensitiveParameter] array $server, array $settings): void {
        $failure = new ProtocolError('invalid_client', 401, self::BASIC);
        $header = self::header($server);
        $native = isset($server['PHP_AUTH_USER']) || isset($server['PHP_AUTH_PW']);
        $credentials = ($server['PHP_AUTH_USER'] ?? '').':'.($server['PHP_AUTH_PW'] ?? '');
        if ($header !== '') {
            if (!preg_match('/\ABasic +([a-z0-9+\/=]+)\z/i', $header, $match)
                || ($decoded = base64_decode($match[1], true)) === false
                || ($native && !hash_equals($credentials, $decoded))) throw $failure;
            $credentials = $decoded;
        }
        if (!preg_match('/\A([a-zA-Z0-9]{16,80}):([a-zA-Z0-9]{48,128})\z/', $credentials, $parts)
            || !hash_equals($settings['client_id'], $parts[1])
            || !hash_equals($settings['secret_hash'], Link::digest($parts[2]))) throw $failure;
        try { Departures::prepare($settings, $parts[2]); } catch (\Throwable) {
            // Le contrôle par lots reste disponible même sans enregistrement de la clé de notification.
        }
    }

    private static function authorize(array $params, array $settings): Reply {
        $redirect = $settings['portal'].Link::CALLBACK;
        if (count($params) !== 8 || ($params['client_id'] ?? '') !== $settings['client_id']
            || ($params['redirect_uri'] ?? '') !== $redirect || ($params['response_type'] ?? '') !== 'code'
            || ($params['scope'] ?? '') !== 'openid profile' || ($params['code_challenge_method'] ?? '') !== 'S256'
            || !preg_match('/\A[a-zA-Z0-9_-]{43}\z/', $params['code_challenge'] ?? '')
            || !preg_match(self::HEX, $params['state'] ?? '') || !preg_match(self::HEX, $params['nonce'] ?? '')) {
            throw new ProtocolError();
        }
        if (!is_user_logged_in()) {
            $url = $settings['issuer'].'/?copro_finance=authorize&'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            $login = wp_login_url($url);
            $parts = parse_url($login);
            if (($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== parse_url($settings['issuer'], PHP_URL_HOST)
                || isset($parts['user']) || isset($parts['port']) || preg_match('/[\x00-\x20\\\\]/', $login)) {
                throw new ProtocolError('access_denied', 403);
            }
            return new Reply(302, location: $login);
        }
        $session = Access::session($settings['client_id']);
        if (!$session || !Access::active($session, $settings['client_id'])) {
            return new Reply(302, location: $redirect.'&error=access_denied&state='.$params['state']);
        }
        $data = $session + ['nonce' => $params['nonce'], 'challenge' => $params['code_challenge']];
        $code = Grants::issue('code', $settings['jwk']['kid'], $data, min(time() + 60, $session['limit']));
        return new Reply(302, location: $redirect.'&code='.$code.'&state='.$params['state']);
    }

    private static function token(#[\SensitiveParameter] array $params, array $settings): Reply {
        $kid = $settings['jwk']['kid'];
        if (($params['grant_type'] ?? '') === 'refresh_token') {
            if (count($params) !== 2 || !preg_match(self::HEX, $params['refresh_token'] ?? '')) {
                throw new ProtocolError('invalid_grant');
            }
            // Le client est authentifié avant toute consommation. Un seul échange peut aboutir.
            $session = Grants::read('refresh', $kid, $params['refresh_token']);
            if (!$session) throw new ProtocolError('invalid_grant');
            Grants::revoke($kid, $session['access']);
            unset($session['access']);
            if (!Access::active($session, $settings['client_id'])) throw new ProtocolError('invalid_grant');
            return self::issueTokens($settings, $session, true);
        }
        if (($params['grant_type'] ?? '') !== 'authorization_code') throw new ProtocolError('unsupported_grant_type');
        $renewable = ($params['copro_session'] ?? '') === 'renewable';
        if (count($params) !== ($renewable ? 5 : 4) || ($params['redirect_uri'] ?? '') !== $settings['portal'].Link::CALLBACK
            || !preg_match(self::HEX, $params['code'] ?? '')
            || !preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $params['code_verifier'] ?? '')) {
            throw new ProtocolError('invalid_grant');
        }
        $session = Grants::read('code', $kid, $params['code']);
        if (!$session || !hash_equals($session['challenge'], Link::base64url(hash('sha256', $params['code_verifier'], true)))
            || !Access::active($session, $settings['client_id'])) throw new ProtocolError('invalid_grant');
        $session['limit'] = min($session['limit'], time() + 28800);
        return self::issueTokens($settings, $session, $renewable);
    }

    private static function issueTokens(array $settings, #[\SensitiveParameter] array $session, bool $renewable): Reply {
        $kid = $settings['jwk']['kid'];
        $now = time();
        $expires = min($now + 1800, $session['limit']);
        if ($expires <= $now) throw new ProtocolError('invalid_grant');
        $body = ['token_type' => 'Bearer', 'expires_in' => $expires - $now];
        if (isset($session['nonce'])) {
            $body['id_token'] = Link::idToken($settings, $session['sub'], $session['nonce'], $now, $expires);
        }
        unset($session['nonce'], $session['challenge']);
        $body['access_token'] = Grants::issue('token', $kid, $session, $expires);
        if ($renewable) {
            $session['access'] = $body['access_token'];
            $body['refresh_token'] = Grants::issue('refresh', $kid, $session, $session['limit']);
            $body['refresh_expires_in'] = $session['limit'] - $now;
        }
        return new Reply(body: $body);
    }

    private static function userinfo(#[\SensitiveParameter] array $server, array $settings): Reply {
        $failure = new ProtocolError('invalid_token', 401, self::BEARER);
        if (!preg_match('/\A(?i:Bearer) +([a-f0-9]{64})\z/', self::header($server), $match)) throw $failure;
        $kid = $settings['jwk']['kid'];
        $session = Grants::read('token', $kid, $match[1]);
        if (!$session) throw $failure;
        if (!Access::active($session, $settings['client_id'])) {
            Grants::revoke($kid, $match[1]);
            throw $failure;
        }
        $user = get_userdata($session['wp_id']);
        $name = trim((string)preg_replace('/\p{Cc}+/u', ' ', wp_strip_all_tags((string)$user->display_name, true)));
        if ($name === '' || strlen($name) > 1000) throw $failure;
        $profile = [
            'sub' => $session['sub'], 'wp_id' => $session['wp_id'], 'name' => $name, 'copro_role' => ProfileIds::current($session['copro_role']),
        ];
        if ($session['copro_role'] === 'administrator') {
            // La révision de l’habilitation MCP est indépendante du numéro de l’extension.
            $profile['version'] = $session['version'];
            $file = dirname(__DIR__).'/copro-finance-connect.php';
            $profile['copro_connect_version'] = get_file_data($file, ['release' => 'Version'])['release'] ?? '';
            $profile['copro_authority'] = Authority::state($session['wp_id']);
        }
        return new Reply(body: $profile);
    }

    private static function revoke(#[\SensitiveParameter] array $params, array $settings): Reply {
        if (array_diff(array_keys($params), ['token', 'token_type_hint']) || ($params['token'] ?? '') === '') {
            throw new ProtocolError();
        }
        if (preg_match(self::HEX, $params['token'])) {
            $kid = $settings['jwk']['kid'];
            // Une révocation du renouvellement emporte aussi son dernier accès.
            $session = Grants::read('refresh', $kid, $params['token']);
            Grants::revoke($kid, $session['access'] ?? $params['token']);
        }
        return new Reply();
    }

    /** Vérification ciblée de comptes déjà liés par le portail. Aucune recherche par nom ou adresse. */
    private static function membership(array $params, array $settings): Reply {
        $departure = ($params['purpose'] ?? '') === 'departures';
        if ($departure || ($params['purpose'] ?? '') === 'contacts') {
            // Le client authentifié doit déjà connaître chaque couple identifiant / sujet.
            // Ni annuaire, ni coordonnées, ni création de droit à la consultation du carnet.
            if (count($params) !== ($departure ? 3 : 2) || !isset($params['accounts'])
                || ($departure && !preg_match(self::HEX, $params['challenge'] ?? ''))) throw new ProtocolError();
            $pairs = explode(',', $params['accounts']);
            if (count($pairs) > 64) throw new ProtocolError();
            $subjects = [];
            foreach ($pairs as $pair) {
                if (!preg_match('/\A([1-9][0-9]{0,11}):([a-f0-9]{32})\z/', $pair, $m)
                    || isset($subjects[$m[1]])) throw new ProtocolError();
                $subjects[(int)$m[1]] = $m[2];
            }
            if ($departure) {
                $retired = [];
                foreach ($subjects as $id => $subject) {
                    if (Departures::retired($id, $subject, $settings['client_id'])) $retired[] = $subject;
                }
                return new Reply(body: ['retired'=>$retired, 'challenge'=>$params['challenge']]);
            }
            $bindings = [];
            foreach ($subjects as $id => $subject) {
                $profile = Access::profile($id, $settings['client_id']);
                if (!$profile || !hash_equals($profile['sub'], $subject)) continue;
                $bindings[] = ['sub' => $subject, 'version' => $profile['version'], 'role' => $profile['copro_role']];
            }
            return new Reply(body: ['bindings' => $bindings]);
        }
        if (!in_array($params['purpose'] ?? '', ['mcp', 'mcp_council', 'reminder'], true)) throw new ProtocolError();
        $denied = new ProtocolError('access_denied', 403);
        $reminder = $params['purpose'] === 'reminder';
        // Refuser aussi les demandes d'un portail ancien qui ne vérifie pas la version.
        if (!$reminder && ($params['binding'] ?? '') !== 'version') throw $denied;
        if (count($params) !== ($reminder ? 3 : 4)) throw new ProtocolError();
        if (!preg_match('/\A[1-9][0-9]{0,11}\z/', $params['wp_id'] ?? '')
            || !preg_match('/\A[a-f0-9]{32}\z/', $params['sub'] ?? '')) throw $denied;
        $profile = Access::profile((int)$params['wp_id'], $settings['client_id']);
        $roles = match ($params['purpose']) {
            'mcp' => ['administrator'],
            'mcp_council' => [ProfileIds::COUNCIL],
            'reminder' => ['administrator', ProfileIds::COUNCIL],
        };
        if (!$profile || !hash_equals($profile['sub'], $params['sub']) || !in_array($profile['copro_role'], $roles, true)) {
            throw $denied;
        }
        if ($profile['copro_role'] === 'administrator') $profile['copro_authority'] = Authority::state($profile['wp_id']);
        if ($reminder) {
            unset($profile['version']);
            $address = get_userdata($profile['wp_id'])->user_email;
            if (!is_email($address)) throw $denied;
            $profile['email'] = $address;
        }
        return new Reply(body: $profile);
    }
}
