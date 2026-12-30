<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

/** Stockage court, partagé entre processus. Ni transients ni cache de pages pour les jetons. */
final class Grants {
    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix.'copro_finance_grants';
    }

    public static function install(): void {
        global $wpdb;
        if (!function_exists('dbDelta')) require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            digest char(64) NOT NULL,
            expires bigint(20) unsigned NOT NULL,
            payload text NOT NULL,
            PRIMARY KEY  (digest),
            KEY expires (expires)
        ) $charset;");
        if ($wpdb->get_var("SELECT COUNT(*) FROM $table") === null) {
            wp_die(I18n::html('La table temporaire de Copro Finance Connect n’a pas pu être créée.'));
        }
    }

    public static function cleanup(): void {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM '.self::table().' WHERE expires <= %d', time()));
    }

    public static function clear(): void {
        global $wpdb;
        $wpdb->query('DELETE FROM '.self::table());
    }

    private static function digest(string $kind, string $kid, #[\SensitiveParameter] string $value): string {
        return hash('sha256', $kind.':'.$kid.':'.$value);
    }

    public static function issue(string $kind, string $kid, #[\SensitiveParameter] array $session, int $expires): string {
        global $wpdb;
        $value = bin2hex(random_bytes(32));
        $digest = self::digest($kind, $kid, $value);
        $payload = Link::seal(json_encode($session, JSON_THROW_ON_ERROR), $digest.':'.$expires);
        if ($wpdb->insert(self::table(), compact('digest', 'expires', 'payload'), ['%s', '%d', '%s']) !== 1) {
            throw new \RuntimeException('Stockage indisponible.');
        }
        return $value;
    }

    public static function read(string $kind, string $kid, #[\SensitiveParameter] string $value): ?array {
        global $wpdb;
        $digest = self::digest($kind, $kid, $value);
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT payload, expires FROM $table WHERE digest = %s AND expires > %d", $digest, time()));
        if (!$row) return null;
        // Le DELETE doit affecter exactement une ligne. Deux lecteurs concurrents ne peuvent
        // donc pas valider le même code, même s’ils ont tous deux obtenu la ligne au SELECT.
        if (in_array($kind, ['code', 'review', 'refresh'], true) && $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE digest = %s AND expires > %d", $digest, time()
        )) !== 1) return null;
        $plain = Link::open($row->payload, $digest.':'.$row->expires);
        return json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
    }

    public static function revoke(string $kid, #[\SensitiveParameter] string $value): void {
        global $wpdb;
        $digest = self::digest('token', $kid, $value);
        if ($wpdb->delete(self::table(), ['digest' => $digest]) === false) {
            throw new \RuntimeException('Révocation indisponible.');
        }
    }
}
