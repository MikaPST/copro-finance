<?php
declare(strict_types=1);
// WordPress simulé, exclusivement en CLI. Un seul processus, aucune base ni clé sur disque.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(1);
define('ABSPATH', __DIR__.'/fictif/');
define('DAY_IN_SECONDS', 86400);

function get_file_data(string $file,array $headers): array {
    if ($headers!==['release'=>'Version'] || basename($file)!=='copro-finance-connect.php') {
        throw new RuntimeException('Fichier d’extension inattendu');
    }
    preg_match('/^\s*\* Version: (\S+)\s*$/m',file_get_contents($file),$match);
    return ['release'=>$match[1]??''];
}

final class ConnectDatabase {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public PDO $db;
    public ?Closure $afterRead = null;
    public function __construct() {
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
    public function get_charset_collate(): string {return '';}
    public function prepare(string $sql, mixed ...$args): string {
        return preg_replace_callback('/%[ds]/', function ($match) use (&$args) {
            $v = array_shift($args);
            return $match[0] === '%d' ? (string)(int)$v : $this->db->quote($v);
        }, $sql);
    }
    public function query(string $sql): int|false {return $this->db->exec($sql);}
    public function insert(string $table, array $row, array $format): int|false {
        return $this->query($this->prepare("INSERT INTO $table (digest, expires, payload) VALUES (%s, %d, %s)", ...array_values($row)));
    }
    public function delete(string $table, array $where): int|false {
        return $this->query($this->prepare("DELETE FROM $table WHERE digest = %s", $where['digest']));
    }
    public function get_row(string $sql): ?object {
        $result = $this->db->query($sql)->fetch(PDO::FETCH_OBJ) ?: null;
        if ($result && $this->afterRead) {
            $next = $this->afterRead;
            $this->afterRead = null;
            $next();
        }
        return $result;
    }
    public function get_var(string $sql): mixed {return $this->db->query($sql)->fetchColumn();}
}
function dbDelta(string $sql): void {
    $sql = str_replace('bigint(20) unsigned', 'integer', $sql);
    $GLOBALS['wpdb']->query(preg_replace('/,\s*KEY expires \(expires\)/', '', $sql));
}
function register_activation_hook($file, $callback): void {$GLOBALS['connectActivate'] = $callback;}
function register_deactivation_hook($file, $callback): void {$GLOBALS['connectDeactivate'] = $callback;}
function add_action($name, $function, $priority = 10, $args = 1): void {$GLOBALS['connectHooks'][$name][] = $function;}
function add_filter($name, $function, $priority = 10, $args = 1): void {add_action($name, $function, $priority, $args);}
function apply_filters(string $name, mixed $value, ...$args): mixed {
    foreach ($GLOBALS['connectHooks'][$name] ?? [] as $function) $value = $function($value, ...$args);
    return $value;
}
function wp_next_scheduled(...$args): bool {return false;}
function wp_schedule_event(...$args): void {}
function wp_clear_scheduled_hook(...$args): void {}
function wp_die(string $message): never {throw new RuntimeException($message);}
function is_admin(): bool {return true;}
function is_ssl(): bool {return $GLOBALS['connectHttps'];}
function is_multisite(): bool {return $GLOBALS['connectMultisite'] ?? false;}
function is_user_member_of_blog(int $id): bool {return ($GLOBALS['connectOtherSite'] ?? 0) !== $id;}
function get_site_option(string $key, mixed $fallback = false): mixed {return $GLOBALS['connectNetwork'][$key] ?? $fallback;}
function update_site_option(string $key, mixed $value): bool {
    $old=get_site_option($key);
    $GLOBALS['connectNetwork'][$key]=$value;
    if ($old!==$value) foreach ($GLOBALS['connectHooks']['update_site_option_'.$key] ?? [] as $hook) $hook();
    return true;
}
function home_url(): string {return $GLOBALS['connectHome'];}
function get_current_blog_id(): int {return $GLOBALS['connectBlog'] ?? 1;}
function get_main_site_id(): int {return $GLOBALS['connectMainSite'] ?? 1;}
function get_blog_option(int $site, string $key, mixed $fallback = false): mixed {
    return $GLOBALS['connectSiteOptions'][$site][$key] ?? $fallback;
}
function plugin_basename(string $file): string {return basename(dirname($file)).'/'.basename($file);}
function get_current_user_id(): int {return $GLOBALS['connectUser'];}
function get_user_locale(int $id = 0): string {
    return $GLOBALS['connectLocales'][$id ?: get_current_user_id()] ?? $GLOBALS['connectSiteLocale'] ?? 'fr_FR';
}
function get_userdata(int $id): object|false {return $GLOBALS['connectUsers'][$id] ?? false;}
function wp_roles(): object {
    return new class {
        public function get_names(): array {return array_map(fn($r)=>$r['label'],$GLOBALS['connectRoles']);}
    };
}
function translate_user_role(string $label): string {return $label;}
function count_users(): array {
    $users=$GLOBALS['connectUsers'];
    return ['total_users'=>count($users),'avail_roles'=>array_count_values(array_merge(...array_column($users,'roles')))];
}
function get_users(array $args): array {
    return array_slice(array_keys($GLOBALS['connectUsers']),$args['offset'],$args['number']);
}
function get_role(string $role): mixed {
    $record=$GLOBALS['connectRoles'][$role] ?? null;
    return $record ? (object)['capabilities'=>$record['caps']] : null;
}
function add_role(string $role, string $label, array $caps): void {$GLOBALS['connectRoles'][$role] = compact('label','caps');}
function user_can(object $user, string $cap): bool {return in_array('administrator', $user->roles, true);}
function current_user_can(string $cap, ...$params): bool {
    return get_current_user_id() > 0 && user_can(get_userdata(get_current_user_id()), $cap);
}
function get_option(string $key, mixed $fallback = false): mixed {return $GLOBALS['connectOptions'][$key] ?? $fallback;}
function add_option(string $key, mixed $value, string $unused, bool $autoload): bool {
    if ($autoload || isset($GLOBALS['connectOptions'][$key])) return false;
    return update_option($key, $value, $autoload);
}
function update_option(string $key, mixed $value, bool $autoload): bool {
    if ($autoload || !empty($GLOBALS['connectOptionsReadOnly'])) return false;
    $hook=isset($GLOBALS['connectOptions'][$key])?'update_option_':'add_option_';
    $old=get_option($key,null);
    $GLOBALS['connectOptions'][$key] = $value;
    if ($old!==$value) foreach ($GLOBALS['connectHooks'][$hook.$key] ?? [] as $callback) $callback($old,$value);
    return true;
}
function delete_option(string $key): bool {
    if (!empty($GLOBALS['connectOptionsReadOnly']) || !isset($GLOBALS['connectOptions'][$key])) return false;
    unset($GLOBALS['connectOptions'][$key]);
    foreach ($GLOBALS['connectHooks']['delete_option_'.$key] ?? [] as $callback) $callback();
    return true;
}
function set_transient(string $key, mixed $value, int $ttl): bool {
    $GLOBALS['connectTransient'][$key] = $value;
    return true;
}
function get_transient(string $key): mixed {return $GLOBALS['connectTransient'][$key] ?? false;}
function delete_transient(string $key): bool {unset($GLOBALS['connectTransient'][$key]); return true;}
function wp_cache_delete(int $id, string $group): bool {
    if ($group !== 'user_meta') throw new RuntimeException('Cache inattendu');
    unset($GLOBALS['connectCachedMeta'][$id]);
    return true;
}
function metadata_exists(string $type, int $id, string $key): bool {
    if ($type !== 'user') throw new RuntimeException('Métadonnée inattendue');
    $GLOBALS['wpdb']->last_error = $GLOBALS['connectReadError'] ?? '';
    if ($GLOBALS['wpdb']->last_error !== '') return false;
    return isset(($GLOBALS['connectCachedMeta'][$id] ?? $GLOBALS['connectMeta'][$id] ?? [])[$key]);
}
function get_user_meta(int $id, string $key, bool $single): mixed {return $GLOBALS['connectMeta'][$id][$key] ?? '';}
function add_user_meta(int $id, string $key, mixed $value, bool $unique): bool {
    if ($unique && isset($GLOBALS['connectMeta'][$id][$key])) return false;
    return update_user_meta($id, $key, $value);
}
function update_user_meta(int $id, string $key, mixed $value): bool {$GLOBALS['connectMeta'][$id][$key] = $value; return true;}
function delete_user_meta(int $id, string $key): bool {
    $override = apply_filters('delete_user_metadata', null, $id, $key, '', false);
    if ($override !== null) return (bool)$override;
    if (!isset($GLOBALS['connectMeta'][$id][$key])) return false;
    unset($GLOBALS['connectMeta'][$id][$key]);
    return true;
}
function wp_salt(string $scheme): string {return hash('sha512', 'fictif-'.$scheme);}
function wp_login_url(string $url): string {return home_url().'/wp-login.php?redirect_to='.urlencode($url);}
function is_user_logged_in(): bool {return get_current_user_id() !== 0;}
function wp_parse_auth_cookie(string $name, string $scheme): array|false {
    if ($scheme !== 'logged_in' || $name !== '') return false;
    return $GLOBALS['connectCookies'][get_current_user_id()] ?? false;
}
function wp_validate_auth_cookie(string $name, string $scheme): int|false {
    $cookie = wp_parse_auth_cookie($name, $scheme);
    return $cookie && $cookie['valid'] ? get_current_user_id() : false;
}
final class WP_Session_Tokens {
    public function __construct(private int $id) {}
    public static function get_instance(int $id): self {return new self($id);}
    public function get(string $token): ?array {return $GLOBALS['connectSessions'][$this->id][$token] ?? null;}
}
function is_email(string $email): string|false {return filter_var($email, FILTER_VALIDATE_EMAIL);}
function wp_strip_all_tags(string $text, bool $remove = false): string {return strip_tags($text);}
function wp_unslash(mixed $value): mixed {return $value;}
function wp_create_nonce(string $id): string {return hash('sha256', get_current_user_id().'-'.$id);}
function wp_verify_nonce(string $nonce, string $id): bool {return hash_equals(wp_create_nonce($id), $nonce);}
function wp_nonce_field(string $id, string $name = '_wpnonce', ...$args): void {
    echo '<input type="hidden" name="'.$name.'" value="'.wp_create_nonce($id).'">';
}
function esc_attr(string $s): string {return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');}
function esc_html(string $s): string {return esc_attr($s);}
function esc_url(string $s): string {return esc_attr($s);}
function admin_url(string $path): string {return home_url().'/wp-admin/'.$path;}
function checked(mixed $a, mixed $b = true): void {if ($a === $b) echo 'checked';}
function selected(mixed $a, mixed $b): void {if ($a === $b) echo 'selected';}
function nocache_headers(): void {}

$GLOBALS['connectHome'] = 'https://login.example.test/wordpress';
$GLOBALS['connectUser'] = 1;
$GLOBALS['connectHttps'] = true;
$GLOBALS['wpdb'] = new ConnectDatabase();
foreach ([1 => 'administrator', 2 => 'copro_finance_conseil_syndical', 3 => 'copro_finance_coproprietaire',
    4 => 'copro_finance_syndic', 5 => 'subscriber', 6 => 'administrator'] as $connectId => $connectRole) {
    $GLOBALS['connectUsers'][$connectId] = (object)['ID' => $connectId, 'roles' => [$connectRole],
        'display_name' => 'Compte fictif '.$connectId, 'user_email' => 'compte'.$connectId.'@example.test'];
    $GLOBALS['connectCookies'][$connectId] = ['valid' => true, 'token' => 'session-fictive-'.$connectId, 'expiration' => (string)(time() + 7200)];
    $GLOBALS['connectSessions'][$connectId]['session-fictive-'.$connectId] = ['expiration' => time() + 7200];
}
require_once dirname(__DIR__).'/wordpress-integration/copro-finance-connect/copro-finance-connect.php';
($GLOBALS['connectActivate'])();
