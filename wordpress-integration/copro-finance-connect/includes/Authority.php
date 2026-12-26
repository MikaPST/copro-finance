<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

/** Politique par liaison. Une affectation individuelle reste liée au sujet, jamais au seul numéro WordPress. */
final class Authority {
    public const OPERATIONS = ['claim','adminPolicy','adminProfile','transfer'];
    private const DEFAULTS = ['', 'administrator', ProfileIds::COUNCIL, ProfileIds::OWNER];

    public static function initial(int $id): array {
        return ['id'=>$id, 'sub'=>Access::ensureSubject($id), 'rule'=>null, 'choices'=>[],
            'defaultProfile'=>'', 'defaultRule'=>bin2hex(random_bytes(16)), 'notify'=>false,
            'revision'=>bin2hex(random_bytes(32))];
    }

    private static function policy(array $settings): ?array {
        if (!array_key_exists('administration', $settings)) return null;
        $a = $settings['administration'];
        if (!is_int($a['id'] ?? null) || $a['id'] < 0 || $a['id'] >= 1000000000000
            || !is_string($a['sub'] ?? null) || ($a['id'] === 0 ? $a['sub'] !== '' : !preg_match('/\A[a-f0-9]{32}\z/', $a['sub']))
            || !array_key_exists('rule', $a) || ($a['rule'] !== null && (!is_string($a['rule']) || !preg_match('/\A[a-f0-9]{32}\z/', $a['rule'])))
            || !is_array($a['choices'] ?? null)
            || !is_string($a['revision'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $a['revision'])
            || !is_string($a['defaultRule'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/', $a['defaultRule'])
            || !in_array($a['defaultProfile'] ?? null, self::DEFAULTS, true) || !is_bool($a['notify'] ?? null)) {
            throw new \RuntimeException('Politique indisponible.');
        }
        return $a;
    }

    public static function wpAdmin(object $user): bool {
        return in_array('administrator', $user->roles, true) || user_can($user, 'manage_options');
    }

    private static function capable(int $id): bool {
        $user = Access::eligibleUser($id);
        return $user && Access::role($id) === 'administrator' && user_can($user, 'promote_users')
            && user_can($user, 'list_users') && user_can($user, 'edit_users');
    }

    private static function binding(?array $entry, int $id): bool {
        return $entry && ($entry['id'] ?? null) === $id && is_string($entry['sub'] ?? null)
            && $entry['sub'] === Access::subject($id);
    }

    public static function isPrincipal(int $id): bool {
        return self::binding(self::policy(Link::settings() ?? []), $id);
    }

    private static function reserved(?array $a, int $id): bool {
        return ($a['id'] ?? null) === $id || isset($a['choices'][$id]);
    }

    /** Un ancien administrateur avec limitation explicite ne peut la lever par un simple changement de rôle. */
    public static function protectedUser(object $user): bool {
        $a = self::policy(Link::settings() ?? []);
        return self::wpAdmin($user) || self::reserved($a, $user->ID);
    }

    public static function canConfigure(): bool {
        $settings = Link::settings();
        $id = get_current_user_id();
        return $settings && self::isPrincipal($id) && Access::canManage($id)
            && (Access::profile($id, $settings['client_id'])['copro_role'] ?? '') === 'administrator';
    }

    public static function canEditOrdinary(int $target): bool {
        $id = get_current_user_id();
        $user = get_userdata($target);
        $settings = Link::settings();
        return $user && $id !== $target && !self::protectedUser($user) && Access::canManage($target)
            && $settings && (Access::profile($id, $settings['client_id'])['copro_role'] ?? '') === 'administrator';
    }

    public static function state(int $id): string {
        if (self::policy(Link::settings() ?? []) === null) return 'legacy';
        return self::isPrincipal($id) ? 'principal' : 'delegate';
    }

    public static function summary(int $id, string $client): array {
        $a = self::policy(Link::settings() ?? []);
        return ['state'=>self::state($id), 'self'=>$id, 'defaultProfile'=>$a['defaultProfile'] ?? '',
            'notify'=>$a['notify'] ?? false, 'revision'=>$a['revision'] ?? hash('sha256','legacy:'.$client)];
    }

    /** null laisse fonctionner uniquement les comptes ordinaires et les autorisations antérieures à la migration. */
    public static function decision(object $user, string $client, mixed $grant): ?array {
        $settings = Link::settings();
        if (($settings['client_id'] ?? null) !== $client) return ['source'=>'unavailable'];
        $a = self::policy($settings);
        $id = $user->ID;
        if (!$a) {
            if (self::wpAdmin($user) && Access::role($id) !== 'administrator') return ['source'=>'admin'];
            return null;
        }
        $principal = self::binding($a, $id);
        $choice = $a['choices'][$id] ?? null;
        $explicit = self::binding($choice, $id);
        // Une identité manquante ou remplacée ne permet jamais de contourner un choix explicite.
        if (!$principal && !$explicit && self::reserved($a, $id)) return ['source'=>'admin'];
        if (!$principal && !$explicit && !self::wpAdmin($user)) return null;
        if (!self::wpAdmin($user)) return ['source'=>'admin'];
        if (!$principal && !$explicit) {
            $profile = $a['defaultProfile'];
            if ($profile === '' || ($profile === 'administrator' && !self::capable($id))) return ['source'=>'admin'];
            return ['source'=>'rule','profile'=>$profile,'rule'=>$a['defaultRule']];
        }
        $profile = $principal ? 'administrator' : ($choice['profile'] ?? '');
        $rule = $principal ? $a['rule'] : ($choice['rule'] ?? null);
        if (!is_string($profile) || !isset(Access::ROLES[$profile]) || ($profile === 'administrator' && !self::capable($id))
            || (!$principal && (!is_string($rule) || !preg_match('/\A[a-f0-9]{32}\z/', $rule)))
            || ($grant['client'] ?? '') !== $client || ($grant['role'] ?? '') !== $profile
            || ($grant['rule'] ?? null) !== $rule || !is_string($grant['version'] ?? null)
            || !preg_match('/\A[a-f0-9]{32}\z/', $grant['version'])) return ['source'=>'admin'];
        return ['source'=>'manual','profile'=>$profile,'rule'=>$rule];
    }

    public static function fields(object $user, object $actor, array $decision): array {
        $id = $user->ID;
        $a = self::policy(Link::settings() ?? []);
        $principal = self::binding($a, $id);
        $admin = self::protectedUser($user);
        $manual = self::reserved($a, $id);
        return ['wpAdmin'=>$admin, 'formerAdmin'=>$admin && !self::wpAdmin($user), 'principal'=>$principal,
            'adminChoice'=>$manual ? ($decision['profile'] ?? '') : 'inherit',
            'canAssign'=>$admin && !$principal && $id !== $actor->ID && self::isPrincipal($actor->ID)
                && user_can($actor, 'edit_user', $id)
                && !in_array($decision['source'], ['unavailable','blocked','excluded'], true)];
    }

    private static function validateChoice(string $op, array $p, array $row): void {
        if (!$row['canAssign']) throw new ProtocolError('access_denied', 403);
        if ($row['stamp'] !== ($p['stamp'] ?? null)) throw new ProtocolError('stale', 409);
        if ($op === 'transfer') {
            if ($row['adminChoice'] !== 'administrator' || !self::capable($row['id'])) {
                throw new ProtocolError('access_denied', 403);
            }
            return;
        }
        $value = $p['profile'] ?? null;
        $user = Access::eligibleUser($row['id']);
        if (!$user || !is_string($value) || ($value !== '' && $value !== 'inherit' && !isset(Access::ROLES[$value]))
            || $row['adminChoice'] === $value || (!self::wpAdmin($user) && $value !== 'inherit')
            || ($value === 'administrator' && !self::capable($row['id']))) throw new ProtocolError('invalid_rule', 422);
    }

    public static function check(array $p, object $actor, string $client): array {
        $op = $p['op'];
        $info = self::summary($actor->ID, $client);
        $keys = match ($op) {
            'claim'=>['revision'], 'adminPolicy'=>['revision','defaultProfile','notify'],
            'adminProfile'=>['id','stamp','profile'], 'transfer'=>['id','stamp'],
        };
        if (array_diff(array_keys($p), ['op', ...$keys])) throw new ProtocolError();
        if ($info['state'] !== ($op === 'claim' ? 'legacy' : 'principal')) throw new ProtocolError('access_denied', 403);
        if ($op === 'claim' || $op === 'adminPolicy') {
            if (($p['revision'] ?? '') !== $info['revision']) throw new ProtocolError('stale', 409);
            if ($op === 'adminPolicy' &&
                (!in_array($p['defaultProfile'] ?? null, self::DEFAULTS, true) || !is_bool($p['notify'] ?? null)
                || ($p['defaultProfile'] === $info['defaultProfile'] && $p['notify'] === $info['notify']))) {
                throw new ProtocolError('invalid_rule', 422);
            }
            return ['op'=>$op];
        }
        if (!is_int($p['id'] ?? null) || $p['id'] < 1 || $p['id'] >= 1000000000000) throw new ProtocolError();
        $row = RoleDirectory::member($p['id'], $actor, $client);
        self::validateChoice($op, $p, $row);
        return ['op'=>$op, 'member'=>$row];
    }

    private static function result(string $op, int $id, array $a, string $client): array {
        return ['applied'=>$op,'id'=>$id,'profile'=>Access::decision($id, $client)['profile'] ?? '',
            'sub'=>Access::subject($id) ?? '', 'defaultProfile'=>$a['defaultProfile'],'notify'=>$a['notify']];
    }

    /** Le ticket a été consommé, l’identité et les droits des deux parties relus sous verrou. */
    public static function apply(array $p, object $actor, string $client): array {
        $op = $p['op'];
        $id = $p['id'] ?? $actor->ID;
        $settings = Link::settings();
        if (($settings['client_id'] ?? null) !== $client) throw new ProtocolError('stale', 409);
        $a = $op === 'claim' ? self::initial($id) : self::policy($settings);
        if (!$a) throw new ProtocolError('stale', 409);
        if ($op === 'adminPolicy') {
            if ($a['defaultProfile'] !== $p['defaultProfile']) {
                $a['defaultProfile'] = $p['defaultProfile'];
                $a['defaultRule'] = bin2hex(random_bytes(16));
            }
            $a['notify'] = $p['notify'];
        } elseif ($op === 'adminProfile') {
            $profile = $p['profile'];
            if ($profile === '' || $profile === 'inherit') {
                if (!Access::revoke($id)) throw new ProtocolError('temporarily_unavailable', 503);
            }
            if ($profile === 'inherit') {
                unset($a['choices'][$id]);
            } else {
                $sub = Access::ensureSubject($id);
                $rule = bin2hex(random_bytes(16));
                if ($profile !== '') Access::prepareGrant($id, $client, $profile, $rule);
                $a['choices'][$id] = compact('id','sub','profile','rule');
            }
        } elseif ($op === 'transfer') {
            $a['choices'][$actor->ID] = ['id'=>$actor->ID, 'sub'=>$a['sub'], 'profile'=>'', 'rule'=>null];
            unset($a['choices'][$id]);
            $a['id'] = $id;
            $a['sub'] = Access::ensureSubject($id);
            $a['rule'] = bin2hex(random_bytes(16));
            Access::prepareGrant($id, $client, 'administrator', $a['rule']);
        }
        $a['revision'] = bin2hex(random_bytes(32));
        Link::saveAuthority($settings, $a);
        return self::result($op, $id, $a, $client);
    }

    /** Effacer le sujet retiré. Un compte suspendu reste refusé même si les administrateurs ont un accès par défaut. */
    public static function retire(int $id, string $sub, ?string $replacement = null): void {
        try {
            $a = self::policy(Link::settings() ?? []);
            $user = $replacement ? get_userdata($id) : null;
            $suspendedAdmin = $user && self::wpAdmin($user);
            if (!$a || (!self::reserved($a, $id) && !$suspendedAdmin)) return;
            RoleDirectory::locked(static function () use ($id, $sub, $replacement, $suspendedAdmin) {
                $settings = Link::settings();
                $a = self::policy($settings ?? []);
                if (!$a) return;
                if ($a['id'] === $id && $a['sub'] === $sub) {
                    $a['id'] = 0;
                    $a['sub'] = '';
                    $a['rule'] = null;
                } elseif (($a['choices'][$id]['sub'] ?? null) === $sub) {
                    unset($a['choices'][$id]);
                } elseif (!$suspendedAdmin || self::reserved($a, $id)) {
                    return;
                }
                if ($replacement !== null) {
                    $a['choices'][$id] = ['id'=>$id, 'sub'=>$replacement, 'profile'=>'', 'rule'=>null];
                }
                $a['revision'] = bin2hex(random_bytes(32));
                Link::saveAuthority($settings, $a);
            });
        } catch (\Throwable) {
            // Le contrôle du sujet refuse également les autorisations devenues obsolètes.
        }
    }

    /** Refuser la récupération en cas de doute sur la présence d’un titulaire existant. */
    private static function canRecover(array $settings): bool {
        global $wpdb;
        $client = $settings['client_id'];
        $a = self::policy($settings);
        if ($a) {
            $id = $a['id'];
            if ($id === 0 && $a['sub'] === '') return true;
            $user = get_userdata($id);
            if (!empty($wpdb->last_error)) return false;
            if (!$user) return Departures::absent($id);
            $sub = Access::subject($id);
            if (!$sub || !empty($wpdb->last_error)) return false;
            if ($sub !== $a['sub']) return true;
            if (is_multisite() && !is_user_member_of_blog($id)) return Departures::retired($id, $sub, $client);
            if (!empty($user->spam) || !empty($user->deleted) || !empty($user->user_status)) return true;
            if (self::wpAdmin($user)) {
                // Une panne de lecture ou un filtre tiers n’est pas une preuve de perte de propriété.
                return !metadata_exists('user', $id, '_copro_finance_connect_'.get_current_blog_id().'_access')
                    && empty($wpdb->last_error);
            }
            return empty($wpdb->last_error);
        }
        // Un ancien titulaire encore autorisé doit utiliser la désignation depuis le portail.
        for ($offset=0; $offset<10000; $offset+=100) {
            $ids = get_users(['fields'=>'ID', 'orderby'=>'ID','order'=>'ASC', 'offset'=>$offset,'number'=>100,
                'meta_key'=>'_copro_finance_connect_'.get_current_blog_id().'_access']);
            if (!is_array($ids) || !empty($wpdb->last_error)) return false;
            foreach ($ids as $id) {
                if ((Access::profile((int)$id, $client)['copro_role'] ?? '') === 'administrator'
                    || !empty($wpdb->last_error)) return false;
            }
            if (count($ids)<100) return true;
        }
        return false;
    }

    /** Réservé au client authentifié par le secret serveur. Aucun compte n’est choisi à la connexion. */
    public static function recover(array $p, array $settings): Reply {
        return RoleDirectory::locked(static function () use ($p, $settings) {
            $op = $p['op'] ?? '';
            if (!in_array($op, ['inspect','recover'], true) || count($p) !== ($op === 'inspect' ? 2 : 3)
                || !is_string($p['id'] ?? null) || !preg_match('/\A[1-9][0-9]{0,11}\z/', $p['id'])) throw new ProtocolError();
            if ($settings !== Link::settings()) throw new ProtocolError('stale', 409);
            $client = $settings['client_id'];
            $id = (int)$p['id'];
            $user = Access::eligibleUser($id);
            if (!$user || !self::capable($id) || Access::blocked($id) || Access::excluded($id, $client)) {
                throw new ProtocolError('access_denied', 403);
            }
            $current = self::isPrincipal($id) && (Access::profile($id, $client)['copro_role'] ?? '') === 'administrator';
            $available = !$current && self::canRecover($settings);
            $sub = Access::subject($id) ?? '';
            $name = RoleDirectory::displayName($user);
            $stamp = hash('sha256', json_encode([$id,$sub,$name,$user->roles,$user->user_registered ?? '',
                $available,$client,$settings['jwk']['kid'],$settings['administration']['revision'] ?? null], JSON_THROW_ON_ERROR));
            if ($op === 'inspect') return new Reply(body: compact('available','id','name','stamp','sub','current'));
            if (!$available) throw new ProtocolError('access_denied', 403);
            if (!hash_equals($stamp, $p['stamp'] ?? '')) throw new ProtocolError('stale', 409);
            $a = self::initial($id);
            $a['rule'] = bin2hex(random_bytes(16));
            Access::prepareGrant($id, $client, 'administrator', $a['rule']);
            Link::saveAuthority($settings, $a);
            return new Reply(body: self::result('recover', $id, $a, $client));
        });
    }

    /** Inclut les capacités individuelles et les rôles personnalisés limités au site courant. */
    public static function capabilitiesChanged(mixed $metaId, int $id, string $key): void {
        global $wpdb;
        if ($key === $wpdb->prefix.'capabilities') self::roleChanged($id);
    }

    public static function roleChanged(int $id): void {
        try {
            $settings = Link::settings();
            $a = self::policy($settings ?? []);
            if (!$a || self::binding($a, $id)) return;
            $key = '_copro_finance_connect_'.get_current_blog_id().'_admin_notice';
            $user = get_userdata($id);
            if (!$user || !self::wpAdmin($user)) {
                delete_user_meta($id, $key);
                return;
            }
            if (!$a['notify'] || !Access::eligibleUser($id) || !self::binding($a, $a['id'])
                || (Access::profile($a['id'], $settings['client_id'])['copro_role'] ?? '') !== 'administrator') return;
            $recipient = get_userdata($a['id'])->user_email ?? '';
            if (!is_email($recipient)) return;
            $current = get_user_meta($id, $key, true);
            if ($current === $settings['client_id']) return;
            if ($current !== '') delete_user_meta($id, $key, $current);
            if (!add_user_meta($id, $key, $settings['client_id'], true)) return;
            $message = 'Copro Finance Connect a détecté des droits d’administration WordPress pour le compte n° '.$id.'.'
                ."\n\nVérifiez son profil dans Copro Finance → Administration → Utilisateurs et connexion → Accès WordPress.";
            if (!wp_mail($recipient, 'Copro Finance · Nouvel administrateur WordPress', $message)) {
                delete_user_meta($id, $key, $settings['client_id']);
            }
        } catch (\Throwable) {
            // Le transport de messagerie ne doit pas bloquer la gestion des comptes WordPress.
        }
    }
}
