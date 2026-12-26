<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;
require_once __DIR__.'/ProfileIds.php';

/** Les droits individuels et les règles sont liés au portail du site courant. */
final class Access {
    public const REVOKE_NOTICE = 'copro_finance_connect_revoke_notice';
    public const ROLES = [
        'administrator' => 'Administrateur',
        ProfileIds::COUNCIL => 'Conseil syndical',
        ProfileIds::OWNER => 'Copropriétaire',
        ProfileIds::MANAGER => 'Syndic',
    ];

    public static function registerRoles(): void {
        foreach (self::ROLES as $slug => $label) {
            if ($slug !== 'administrator' && !get_role($slug) && !get_role(ProfileIds::previous($slug))) {
                add_role($slug, $label, $slug === ProfileIds::MANAGER ? [] : ['read' => true]);
            }
        }
    }

    public static function defaultRole(mixed $role): mixed {
        return is_string($role) && isset(self::ROLES[ProfileIds::current($role)]) && $role !== 'administrator' ? 'subscriber' : $role;
    }

    public static function canManage(int $target): bool {
        return current_user_can('manage_options') && current_user_can('promote_users')
            && current_user_can('edit_user', $target);
    }

    private static function meta(string $field): string {
        return '_copro_finance_connect_'.get_current_blog_id().'_'.$field;
    }

    public static function eligibleUser(int $id): ?object {
        if ($id < 1 || $id >= 1000000000000) return null;
        $user = get_userdata($id);
        if (!$user || $user->ID !== $id || !empty($user->spam) || !empty($user->deleted)
            || !empty($user->user_status) || !is_array($user->roles)
            || (is_multisite() && !is_user_member_of_blog($id))) return null;
        return apply_filters('copro_finance_connect_user_allowed', true, $user) === true ? $user : null;
    }

    public static function role(int $id): ?string {
        $user = self::eligibleUser($id);
        return $user ? self::directRole($user) : null;
    }

    private static function directRole(object $user): ?string {
        $profile = null;
        foreach ($user->roles as $role) {
            if (!is_string($role)) return null;
            $role = ProfileIds::current($role);
            if (!isset(self::ROLES[$role])) continue;
            if ($profile !== null) return null;
            $profile = $role;
        }
        if ($profile === null || ($profile === ProfileIds::MANAGER && count($user->roles) !== 1)
            || ($profile === 'administrator' && !user_can($user, 'manage_options'))) return null;
        return $profile;
    }

    public static function excluded(int $id, string $client): bool {
        return get_user_meta($id, self::meta('excluded'), true) === $client;
    }

    /** Refus prioritaire, indépendant des changements de rôle et sans effet sur la session WordPress. */
    public static function exclude(int $id, string $client, bool $exclude): void {
        if ($client !== (Link::settings()['client_id'] ?? null)) throw new \RuntimeException('Liaison modifiée.');
        if (self::excluded($id, $client) === $exclude) return;
        $key = self::meta('excluded');
        if ($exclude) {
            if (!update_user_meta($id, $key, $client) || !self::excluded($id, $client)) {
                throw new \RuntimeException('Exclusion non confirmée.');
            }
            return;
        }
        // Invalider les anciennes sessions avant de lever le refus, y compris pour un droit individuel.
        $grant = get_user_meta($id, self::meta('access'), true);
        if (is_array($grant) && ($grant['client'] ?? '') === $client) {
            $grant['version'] = bin2hex(random_bytes(16));
            if (!update_user_meta($id, self::meta('access'), $grant)
                || get_user_meta($id, self::meta('access'), true) !== $grant) {
                throw new \RuntimeException('Réactivation refusée.');
            }
        }
        // Une levée d'exclusion ne réattribue jamais la fiche et les droits supprimés,
        // même si le portail était hors ligne pendant toute l'exclusion.
        if (self::subject($id)) self::replaceSubject($id);
        if (!delete_user_meta($id, $key, $client) || self::excluded($id, $client)) {
            throw new \RuntimeException('Réactivation non confirmée.');
        }
    }

    /** Lecture sans provisionnement, partagée entre l’annuaire et le contrôle de chaque session. */
    public static function decision(int $id, string $client): array {
        if (self::blocked($id)) return ['source' => 'blocked'];
        if (self::excluded($id, $client)) return ['source' => 'excluded'];
        $user = self::eligibleUser($id);
        if (!$user) return ['source' => 'unavailable'];
        $grant = get_user_meta($id, self::meta('access'), true);
        $assigned = Authority::decision($user, $client, $grant);
        if ($assigned !== null) return $assigned;
        if (is_array($grant) && ($grant['client'] ?? '') === $client && !isset($grant['rule'])) {
            $role = self::directRole($user);
            if (!$role || !is_string($grant['role'] ?? null) || $role !== ProfileIds::current($grant['role']) || !self::subject($id)
                || !is_string($grant['version'] ?? null) || !preg_match('/\A[0-9a-f]{32}\z/', $grant['version'])) {
                return ['source' => 'unavailable'];
            }
            return ['profile' => $role, 'source' => 'manual'];
        }
        return RoleDirectory::matchRoles($user, $client);
    }

    public static function allow(int $id, string $client, string $role): void {
        if (!self::canManage($id) || self::role($id) !== $role || $client !== (Link::settings()['client_id'] ?? null)
            || ($role === 'administrator' ? ($id !== get_current_user_id() || !Authority::isPrincipal($id)) : !Authority::canEditOrdinary($id))) {
            throw new \RuntimeException('Autorisation refusée.');
        }
        // Ne jamais réutiliser l’ancienne version après un retrait incertain, même lors d’une nouvelle liaison.
        if (self::blocked($id) && !self::revoke($id)) throw new \RuntimeException('Retrait non confirmé.');
        self::exclude($id, $client, false);
        if (self::decision($id, $client)['source'] === 'manual' && self::profile($id, $client)) return;
        self::grant($id, $client, $role);
    }

    public static function ensureSubject(int $id): string {
        // Stable lors d'un changement de rôle ou de liaison. Renouvelé après une exclusion.
        // La suppression du compte WordPress efface ses métadonnées, même si son numéro est réutilisé.
        $key = self::meta('subject');
        if (get_user_meta($id, $key, true) === '') add_user_meta($id, $key, bin2hex(random_bytes(16)), true);
        return self::subject($id) ?? throw new \RuntimeException('Identifiant indisponible.');
    }

    /** Pour les délégations, le droit préparé ne vaut qu’après validation de sa règle dans la liaison. */
    public static function prepareGrant(int $id, string $client, string $role, ?string $rule): void {
        self::ensureSubject($id);
        $grant = ['client' => $client, 'role' => $role, 'version' => bin2hex(random_bytes(16))];
        if ($rule !== null) $grant['rule'] = $rule;
        if (!update_user_meta($id, self::meta('access'), $grant)
            || get_user_meta($id, self::meta('access'), true) !== $grant) {
            throw new \RuntimeException('Autorisation indisponible.');
        }
    }

    private static function grant(int $id, string $client, string $role, ?string $rule = null): void {
        self::prepareGrant($id, $client, $role, $rule);
        if (self::profile($id, $client) === null) throw new \RuntimeException('Autorisation indisponible.');
    }

    public static function replaceSubject(int $id): void {
        $new = bin2hex(random_bytes(16));
        if (!update_user_meta($id, self::meta('subject'), $new) || self::subject($id) !== $new) {
            throw new \RuntimeException('Renouvellement de l’identité impossible.');
        }
    }

    public static function subject(int $id): ?string {
        $subject = get_user_meta($id, self::meta('subject'), true);
        return is_string($subject) && preg_match('/\A[0-9a-f]{32}\z/', $subject) ? $subject : null;
    }

    /** Verrou indépendant de la métadonnée, sans échéance et propre à ce site et à ce compte. */
    public static function blocked(int $id): bool {
        return get_option(self::meta('blocked_'.$id), false) !== false;
    }

    private static function notify(int $id, bool $pending): void {
        try {
            if ($pending) set_transient(self::REVOKE_NOTICE, $id, DAY_IN_SECONDS);
            elseif ((int)get_transient(self::REVOKE_NOTICE) === $id) delete_transient(self::REVOKE_NOTICE);
        } catch (\Throwable) {
            // Une indisponibilité des notifications ne doit pas interrompre WordPress.
        }
    }

    /** Les événements de rôle et de suppression de compte doivent pouvoir se terminer, même en cas d’incident. */
    public static function revoke(int $id): bool {
        global $wpdb;
        if ($id < 1 || $id >= 1000000000000) return false;
        $key = self::meta('access');
        $lock = self::meta('blocked_'.$id);
        try {
            // WordPress renvoie aussi false si le droit était déjà absent. Relire dans tous les cas,
            // y compris si un filtre a répondu true sans supprimer la métadonnée.
            $removed = !metadata_exists('user', $id, $key) || delete_user_meta($id, $key);
            wp_cache_delete($id, 'user_meta');
            $absent = !metadata_exists('user', $id, $key) && empty($wpdb->last_error);
            if ($removed && $absent && (!self::blocked($id) || (delete_option($lock) && !self::blocked($id)))) {
                self::notify($id, false);
                return true;
            }
        } catch (\Throwable) {
            // Une exception de stockage ne confirme pas le retrait.
        }
        $locked = false;
        try {
            update_option($lock, '1', false);
            $locked = self::blocked($id);
        } catch (\Throwable) {
            // Ne jamais annoncer un blocage dont l’enregistrement n’a pas pu être vérifié.
        }
        self::notify($id, true);
        if (function_exists('error_log')) error_log('Copro Finance Connect · retrait non confirmé · site '.get_current_blog_id()
            .' · compte '.$id.($locked ? ' · accès bloqué' : ' · blocage non confirmé, suspendre la liaison'));
        return false;
    }

    public static function profile(int $id, string $client, ?string $version = null): ?array {
        if ($client !== (Link::settings()['client_id'] ?? null) || self::blocked($id)) return null;
        $decision = self::decision($id, $client);
        $role = $decision['profile'] ?? null;
        if (!$role) return null;
        $grant = get_user_meta($id, self::meta('access'), true);
        if (!is_array($grant) || ($grant['client'] ?? null) !== $client || !is_string($grant['role'] ?? null)
            || ProfileIds::current($grant['role']) !== $role
            || !is_string($grant['version'] ?? null) || !preg_match('/\A[0-9a-f]{32}\z/', $grant['version'])
            || ($grant['rule'] ?? null) !== ($decision['rule'] ?? null)
            || ($version !== null && $version !== $grant['version'])) return null;
        $subject = self::subject($id);
        if (!$subject) return null;
        return ['sub' => $subject, 'wp_id' => $id, 'copro_role' => $role, 'version' => $grant['version']];
    }

    public static function session(string $client): ?array {
        $id = get_current_user_id();
        $cookie = wp_parse_auth_cookie('', 'logged_in');
        if (!$id || !is_array($cookie) || !is_string($cookie['token'] ?? null) || $cookie['token'] === ''
            || filter_var($cookie['expiration'] ?? null, FILTER_VALIDATE_INT) <= time()
            || wp_validate_auth_cookie('', 'logged_in') !== $id) return null;
        $profile = self::profile($id, $client);
        if (!$profile && $client === (Link::settings()['client_id'] ?? null)) {
            $decision = self::decision($id, $client);
            if ($decision['source'] === 'rule') {
                self::grant($id, $client, $decision['profile'], $decision['rule']);
                $profile = self::profile($id, $client);
            }
        }
        if (!$profile) return null;
        return $profile + ['session' => $cookie['token'], 'limit' => (int)$cookie['expiration']];
    }

    /** Vérification serveur à chaque échange et à chaque lecture de userinfo. */
    public static function active(#[\SensitiveParameter] array &$session, string $client): bool {
        if ($session['limit'] <= time()) return false;
        $profile = self::profile($session['wp_id'], $client, $session['version']);
        if (!$profile || $session['sub'] !== $profile['sub'] || !is_string($session['copro_role'] ?? null)
            || ProfileIds::current($session['copro_role']) !== $profile['copro_role']) return false;
        $wp = \WP_Session_Tokens::get_instance($session['wp_id'])->get($session['session']);
        if (!is_array($wp) || filter_var($wp['expiration'] ?? null, FILTER_VALIDATE_INT) <= time()) return false;
        // Un gestionnaire WordPress peut raccourcir la session côté serveur après émission du cookie.
        $session['limit'] = min($session['limit'], (int)$wp['expiration']);
        return true;
    }
}
