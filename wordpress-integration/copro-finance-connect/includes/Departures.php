<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

/** Un départ est distinct d'une fin de session ou d'un changement de rôle. */
final class Departures {
    private const OPTION = 'copro_finance_connect_departure_key';
    private static array $pending = [];

    /** Une clé de notification distincte, uniquement après authentification du client. */
    public static function prepare(array $settings, #[\SensitiveParameter] string $secret): void {
        $kid = $settings['jwk']['kid'];
        $record = get_option(self::OPTION, null);
        if (($record['kid'] ?? '') === $kid) return;
        $key = hash_hmac('sha256', 'copro-finance:departure:v1:'.$settings['client_id'], $secret, true);
        update_option(self::OPTION, ['kid'=>$kid, 'key'=>Link::seal($key, 'departure:'.$kid)], false);
    }

    public static function clear(): void {
        delete_option(self::OPTION);
    }

    public static function remember(int $id): void {
        try {
            $sub = Access::subject($id);
            if ($sub) self::$pending[get_current_blog_id()][$id] = $sub;
        } catch (\Throwable) {
            // Une extension de profils indisponible ne doit pas bloquer la suppression WordPress.
        }
    }

    public static function absent(int $id): bool {
        global $wpdb;
        // Une erreur SQL, un filtre ou un profil non autorisé ne prouvent jamais un départ.
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->users} WHERE ID = %d", $id));
        return empty($wpdb->last_error) && ($count === '0' || $count === 0);
    }

    public static function deleted(int $id): void {
        $site = get_current_blog_id();
        $sub = self::$pending[$site][$id] ?? null;
        unset(self::$pending[$site][$id]);
        if (!$sub) return;
        try {
            if (self::absent($id)) {
                Authority::retire($id, $sub);
                self::notify($id, $sub);
            }
        } catch (\Throwable) {
            // Le portail rattrape une notification manquée par la liaison authentifiée.
        }
    }

    private static function inactive(object $user): bool {
        return !empty($user->spam) || !empty($user->deleted) || !empty($user->user_status);
    }

    public static function suspended(int $id): void {
        try {
            $user = get_userdata($id);
            if (!$user || $user->ID !== $id || !self::inactive($user)) return;
            $sub = Access::subject($id);
            if (!$sub) return;
            Access::revoke($id);
            Access::replaceSubject($id);
            Authority::retire($id, $sub, Access::subject($id));
            self::notify($id, $sub);
        } catch (\Throwable) {
            // Le rattrapage vérifie aussi le statut si la notification n'a pas abouti.
        }
    }

    private static function notify(int $id, string $sub): void {
        $settings = Link::settings();
        $saved = get_option(self::OPTION, null);
        if (!$settings || $settings['issuer'] !== Link::issuer() || ($saved['kid'] ?? '') !== $settings['jwk']['kid']) return;
        $portal = Link::address($settings['portal']);
        $key = Link::open($saved['key'], 'departure:'.$saved['kid']);
        $event = json_encode(['time'=>time(),'wp_id'=>$id,'sub'=>$sub], JSON_THROW_ON_ERROR);
        $proof = hash_hmac('sha256', $settings['issuer']."\n".$portal."\n".$event, $key);
        wp_safe_remote_post($portal.'/?action=wordpressDeparture', [
            'timeout'=>4, 'redirection'=>0, 'sslverify'=>true, 'limit_response_size'=>512,
            'headers'=>['Content-Type'=>'application/json','X-Copro-Departure'=>$proof], 'body'=>$event,
        ]);
    }

    /** Rattrapage des comptes supprimés avant mise à jour ou pendant une indisponibilité. */
    public static function retired(int $id, string $sub, string $client): bool {
        global $wpdb;
        $user = get_userdata($id);
        if (!$user) return self::absent($id);
        if ($user->ID !== $id || !empty($wpdb->last_error)) return false;
        $current = Access::subject($id);
        if (!$current || !empty($wpdb->last_error)) return false;
        if (!hash_equals($current, $sub)) return true;
        if (Access::excluded($id, $client) || self::inactive($user)) return true;
        if (!is_multisite() || is_user_member_of_blog($id)) return false;
        // Un retrait de sous-site doit être confirmé dans la base du site courant.
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
            $id, $wpdb->get_blog_prefix().'capabilities'));
        return empty($wpdb->last_error) && ($count === '0' || $count === 0);
    }
}
