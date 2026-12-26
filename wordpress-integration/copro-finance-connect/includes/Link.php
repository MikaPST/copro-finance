<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

/** Une liaison confidentielle par site. Toutes les adresses proviennent de sa configuration. */
final class Link {
    private const OPTION = 'copro_finance_connect_v1';
    public const CALLBACK = '/?action=oidcCallback';

    public static function available(): bool {
        return PHP_INT_SIZE >= 8 && extension_loaded('openssl')
            && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
    }

    public static function address(string $input, bool $pathAllowed = false): string {
        $url = trim($input);
        if (str_ends_with($url, '/')) $url = substr($url, 0, -1);
        if (strlen($url) > 512 || !preg_match('~\Ahttps://([A-Za-z0-9.-]+\.[A-Za-z][A-Za-z0-9-]+)((?:/[a-zA-Z0-9._-]+)*)\z~D', $url, $parts)
            || !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || preg_match('/\.(?:localhost|local|localdomain|internal|intranet|lan|home|home\.arpa|onion)\z/i', $parts[1])
            || (!$pathAllowed && $parts[2] !== '') || preg_match('~/(?:\.|\.\.)(?:/|$)~', $parts[2])) {
            throw new \InvalidArgumentException('Adresse HTTPS incorrecte.');
        }
        return 'https://'.strtolower($parts[1]).$parts[2];
    }

    public static function issuer(): string {
        return self::address(home_url(), true);
    }

    public static function settings(): ?array {
        $settings = get_option(self::OPTION, null);
        return is_array($settings) ? $settings : null;
    }

    /** La requête a pu lire l’option en cache avant la fin d’une autre validation. */
    public static function refresh(): void {
        wp_cache_delete(self::OPTION, 'options');
    }

    /** Un ZIP personnalisé ne transporte que deux URL publiques. Aucun paramètre de confiance implicite. */
    public static function preset(): ?array {
        $file = dirname(__DIR__).'/preset.json';
        if (!file_exists($file) && !is_link($file)) return null;
        $invalid = new \InvalidArgumentException('Le fichier preset.json est invalide. Téléchargez de nouveau l’extension depuis le portail.');
        if (is_link($file) || !is_readable($file) || !is_file($file)) throw $invalid;
        $raw = file_get_contents($file, false, null, 0, 4097);
        if ($raw === false || strlen($raw) > 4096) throw $invalid;
        $preset = json_decode($raw, true, 4);
        // json_decode conserverait silencieusement la dernière occurrence d’une propriété répétée.
        if (!is_array($preset) || count($preset) !== 3 || preg_match_all('/"\s*:/', $raw) !== 3
            || ($preset['version'] ?? null) !== 1
            || !is_string($preset['issuer'] ?? null) || !is_string($preset['portal'] ?? null)
            || $preset['issuer'] !== self::address($preset['issuer'], true)
            || $preset['portal'] !== self::address($preset['portal'])
            || $preset['issuer'] === $preset['portal']) throw $invalid;
        return $preset;
    }

    public static function create(string $portal, int $adminId): string {
        $portal = self::address($portal);
        $issuer = self::issuer();
        $preset = self::preset();
        if ($preset && ($preset['issuer'] !== $issuer || $preset['portal'] !== $portal)) {
            throw new \InvalidArgumentException('Ce paquet est réservé à un autre site WordPress ou portail Copro Finance.');
        }
        if ($portal === $issuer) {
            throw new \InvalidArgumentException('Le portail et le site WordPress doivent avoir des adresses distinctes.');
        }
        if (self::settings() !== null || $adminId !== get_current_user_id()
            || Access::role($adminId) !== 'administrator' || !Access::canManage($adminId)) {
            throw new \RuntimeException('Création de la liaison refusée.');
        }
        $client = bin2hex(random_bytes(16));
        [$settings, $secret] = self::credentials($issuer, $portal, $client);
        $settings['administration'] = Authority::initial($adminId);
        if (!add_option(self::OPTION, $settings, '', false)) {
            throw new \RuntimeException('Liaison déjà créée.');
        }
        try {
            Access::allow($adminId, $client, 'administrator');
        } catch (\Throwable $e) {
            delete_option(self::OPTION);
            throw $e;
        }
        return $secret;
    }

    public static function rotate(): string {
        $previous = self::settings();
        if (!$previous || $previous['issuer'] !== self::issuer() || !Authority::canConfigure()) {
            throw new \RuntimeException('Liaison à recréer.');
        }
        [$settings, $secret] = self::credentials($previous['issuer'], $previous['portal'], $previous['client_id']);
        $settings['administration'] = $previous['administration'];
        RoleDirectory::locked(static function () use ($previous, $settings) {
            if (self::settings() !== $previous || !Authority::canConfigure()) throw new \RuntimeException('Liaison modifiée.');
            if (!update_option(self::OPTION, $settings, false)) throw new \RuntimeException('Renouvellement impossible.');
            // Le nouveau kid isole déjà les nouveaux jetons, y compris pendant une requête concurrente.
            Grants::clear();
        });
        return $secret;
    }

    public static function disable(): void {
        $previous = self::settings();
        RoleDirectory::locked(static function () use ($previous) {
            if (!$previous || self::settings() !== $previous || !Authority::canConfigure() || !delete_option(self::OPTION)) {
                throw new \RuntimeException('Désactivation impossible.');
            }
            Departures::clear();
            Grants::clear();
        });
    }

    /** Conserver le titulaire et la politique dans la même option que la liaison. */
    public static function saveAuthority(array $current, array $policy): void {
        if (self::settings() !== $current) throw new ProtocolError('stale', 409);
        $current['administration'] = $policy;
        if (!update_option(self::OPTION, $current, false) || self::settings() !== $current) {
            throw new \RuntimeException('Enregistrement des autorisations non confirmé.');
        }
    }

    private static function credentials(string $issuer, string $portal, string $client): array {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072];
        // Certains PHP Windows ne repèrent pas le fichier fourni avec leur distribution.
        $ini = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (PHP_OS_FAMILY === 'Windows' && !getenv('OPENSSL_CONF') && is_file($ini)) $options['config'] = $ini;
        $key = openssl_pkey_new($options);
        if (!$key || !openssl_pkey_export($key, $pem, null, $options) || !($details = openssl_pkey_get_details($key))) {
            throw new \RuntimeException('Génération de la clé impossible.');
        }
        $secret = bin2hex(random_bytes(32));
        $kid = bin2hex(random_bytes(16));
        return [[
            'issuer' => $issuer, 'portal' => $portal, 'client_id' => $client,
            'secret_hash' => self::digest($secret), 'created' => time(),
            'jwk' => [
                'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid,
                'n' => self::base64url($details['rsa']['n']), 'e' => self::base64url($details['rsa']['e']),
            ],
            'key' => self::seal($pem, 'sign:'.$kid),
        ], $secret];
    }

    public static function digest(#[\SensitiveParameter] string $secret): string {
        // Secret aléatoire de 256 bits, jamais choisi par un utilisateur.
        return hash_hmac('sha256', 'copro-finance-client:'.$secret, wp_salt('auth'));
    }

    public static function base64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function key(): string {
        return hash_hkdf('sha256', wp_salt('secure_auth'), 32, 'copro-finance-connect:v1:'.get_current_blog_id());
    }

    public static function seal(#[\SensitiveParameter] string $data, string $context): string {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($data, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
        if ($cipher === false) throw new \RuntimeException('Chiffrement impossible.');
        return base64_encode($iv.$tag.$cipher);
    }

    public static function open(string $data, string $context): string {
        $raw = base64_decode($data, true);
        if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('Enregistrement invalide.');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), $context);
        if ($plain === false) throw new \RuntimeException('Enregistrement illisible.');
        return $plain;
    }

    public static function idToken(array $settings, string $sub, string $nonce, int $now, int $limit): string {
        $kid = $settings['jwk']['kid'];
        $header = ['typ' => 'JWT', 'alg' => 'RS256', 'kid' => $kid];
        $claims = [
            'iss' => $settings['issuer'], 'aud' => $settings['client_id'], 'sub' => $sub,
            'iat' => $now, 'exp' => min($now + 300, $limit), 'nonce' => $nonce,
        ];
        $message = self::base64url(json_encode($header, JSON_THROW_ON_ERROR)).'.'
            .self::base64url(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $pem = self::open($settings['key'], 'sign:'.$kid);
        if (!openssl_sign($message, $signature, $pem, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Signature impossible.');
        }
        return $message.'.'.self::base64url($signature);
    }
}
