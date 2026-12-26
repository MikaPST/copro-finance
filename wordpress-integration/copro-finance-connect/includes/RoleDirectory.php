<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

/** Extension privée de la liaison. Aucune liste ni modification au moyen du seul secret client. */
final class RoleDirectory {
    private const OPTION = 'copro_finance_connect_rules';
    private const LOCK = 'copro_finance_connect_rules_lock';
    private const PAGE = 20;
    private const SUBSCRIBER_SCOPE = 'copro_finance_connect_registration_revision';
    private const READER = ProfileIds::OWNER;
    private const CLOSED = [false, 0, '0'];
    private const PROFILES = [ProfileIds::COUNCIL, ProfileIds::OWNER, ProfileIds::MANAGER];

    // Une réouverture, même brève, rend caducs les aperçus et les droits des abonnés.
    public static function registrationChanged(mixed $before = null, mixed $after = null): void {
        if (in_array($before, self::CLOSED, true) && in_array($after, self::CLOSED, true)) return;
        update_option(self::SUBSCRIBER_SCOPE, bin2hex(random_bytes(16)), false);
    }

    public static function networkRegistrationChanged(): void {
        update_site_option(self::SUBSCRIBER_SCOPE, bin2hex(random_bytes(16)));
    }

    private static function observesNetworkRegistration(): bool {
        if (!is_multisite()) return true;
        $main = get_main_site_id();
        if (!$main) return false;
        if ($main === get_current_blog_id()) return true;
        // Les réglages réseau peuvent changer sans qu’une requête atteigne le sous-site.
        $plugins = get_blog_option($main, 'active_plugins', []);
        return is_array($plugins)
            && in_array(plugin_basename(dirname(__DIR__).'/copro-finance-connect.php'), $plugins, true);
    }

    private static function subscriberScope(): ?string {
        if (!in_array(get_option('users_can_register', null), self::CLOSED, true)) return null;
        if (is_multisite() && (get_site_option('registration') !== 'none' || !self::observesNetworkRegistration())) return null;
        return self::registrationRevision();
    }

    private static function registrationRevision(): ?string {
        $site = get_option(self::SUBSCRIBER_SCOPE, 'initial');
        $network = is_multisite() ? get_site_option(self::SUBSCRIBER_SCOPE, 'initial') : 'single';
        if (!is_string($site) || !is_string($network)) return null;
        return $site.'.'.$network;
    }

    private static function storedRules(string $client): array {
        $state = get_option(self::OPTION, []);
        return ($state['client'] ?? null) === $client && is_array($state['rules'] ?? null) ? $state['rules'] : [];
    }

    private static function rules(string $client): array {
        $rules = self::storedRules($client);
        foreach ($rules as $slug => $rule) {
            if (is_string($rule['profile'] ?? null)) $rules[$slug]['profile'] = ProfileIds::current($rule['profile']);
        }
        if (isset($rules['subscriber'])) {
            $scope = self::subscriberScope();
            // Une extension ou le réseau peut autoriser l’inscription sans modifier l’option locale.
            if ($scope === null && isset($rules['subscriber']['scope'])
                && $rules['subscriber']['scope'] === self::registrationRevision()) {
                self::registrationChanged();
            }
            // Un ancien réglage ne vaut jamais consentement à cette exception.
            if ($scope === null || ($rules['subscriber']['scope'] ?? null) !== $scope
                || ($rules['subscriber']['profile'] ?? null) !== self::READER) unset($rules['subscriber']);
        }
        return $rules;
    }

    private static function protection(string $slug): string {
        if ($slug === 'administrator' || !empty(get_role($slug)->capabilities['manage_options'])) return 'admin';
        if ($slug === 'subscriber' || $slug === get_option('default_role', 'subscriber')) return 'default';
        return '';
    }

    private static function validRule(string $slug, string $profile): bool {
        if (!in_array($profile, self::PROFILES, true) || !get_role($slug)) return false;
        $lock = self::protection($slug);
        if ($slug === 'subscriber') {
            return $lock !== 'admin' && $profile === self::READER && self::subscriberScope() !== null;
        }
        $dedicated = ProfileIds::current($slug);
        return $lock === '' && (!isset(Access::ROLES[$dedicated]) || $profile === $dedicated);
    }

    public static function matchRoles(object $user, string $client): array {
        if (in_array('administrator', $user->roles, true) || user_can($user, 'manage_options')) return ['source' => 'admin'];
        $rules = self::rules($client);
        $match = null;
        $profiles = [];
        foreach ($user->roles as $slug) {
            if (!is_string($slug)) return ['source' => 'unavailable'];
            $dedicated = ProfileIds::current($slug);
            if (isset(Access::ROLES[$dedicated])) $profiles[$dedicated] = true;
            if (!isset($rules[$slug])) continue;
            $rule = $rules[$slug];
            if (!is_string($rule['id'] ?? null) || !self::validRule($slug, $rule['profile'] ?? '')) {
                return ['source' => 'unavailable'];
            }
            $profiles[$rule['profile']] = true;
            $match = ['profile' => $rule['profile'], 'rule' => $rule['id'], 'source' => 'rule'];
        }
        if (count($profiles) > 1 || (isset($profiles[ProfileIds::MANAGER]) && count($user->roles) !== 1)) {
            return ['source' => 'conflict'];
        }
        return $match ?? ['source' => 'none'];
    }

    private static function text(string $name): string {
        return trim((string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', wp_strip_all_tags($name, true)));
    }

    private static function catalog(string $client): array {
        $rules = self::rules($client);
        $counts = count_users();
        $rows = [];
        foreach (wp_roles()->get_names() as $slug => $name) {
            $slug = (string)$slug;
            if (!preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_.-]{0,119}\z/', $slug)) continue;
            $rows[] = [
                'slug' => $slug, 'label' => self::text(translate_user_role($name)),
                'count' => (int)($counts['avail_roles'][$slug] ?? 0),
                'profile' => $rules[$slug]['profile'] ?? '', 'lock' => self::protection($slug),
                'dedicated' => in_array(ProfileIds::current($slug), self::PROFILES, true),
            ];
        }
        $scope = self::subscriberScope();
        $review = !isset($rules['subscriber']) && isset(self::storedRules($client)['subscriber']);
        return ['roles' => $rows, 'total' => (int)($counts['total_users'] ?? 0),
            'subscriber' => $scope === null ? (self::observesNetworkRegistration() ? 'protected' : 'network') : ($review ? 'review' : 'closed'),
            'revision' => hash('sha256', json_encode([$rules, $rows, $scope], JSON_THROW_ON_ERROR))];
    }

    public static function displayName(object $user): string {
        $name = self::text((string)$user->display_name);
        return $name === '' || strlen($name) > 300 || str_contains($name, '@') ? 'Compte n° '.$user->ID : $name;
    }

    public static function member(int $id, object $admin, string $client): array {
        $user = get_userdata($id);
        if (!$user || (is_multisite() && !is_user_member_of_blog($id))) throw new ProtocolError('stale', 409);
        $decision = Access::decision($id, $client);
        $fields = Authority::fields($user, $admin, $decision);
        $row = [
            'id' => $id, 'name' => self::displayName($user), 'roles' => array_values($user->roles),
            'source' => $decision['source'], 'profile' => $decision['profile'] ?? '',
            'canEdit' => $id !== $admin->ID && !$fields['wpAdmin'] && user_can($admin, 'edit_user', $id)
                && !in_array($decision['source'], ['blocked','unavailable'], true),
        ] + $fields;
        // Détecter un changement de rôle, d’identité ou d’autorisation entre la liste et la confirmation.
        $row['stamp'] = hash('sha256', json_encode([$row, $user->user_registered ?? '', $decision,
            self::rules($client), $fields['wpAdmin'] ? [Authority::summary($admin->ID, $client)['revision'],Access::subject($id)] : null],
            JSON_THROW_ON_ERROR));
        return $row;
    }

    private static function members(array $p, object $admin, string $client): array {
        $page = $p['page'] ?? 1;
        $search = $p['search'] ?? '';
        $role = $p['role'] ?? '';
        if (!is_int($page) || $page < 1 || $page > 50000 || !is_string($search) || strlen($search) > 200
            || !is_string($role) || ($role !== '' && !get_role($role))) throw new ProtocolError();
        $args = ['fields' => 'ID', 'orderby' => 'ID', 'order' => 'ASC',
            'number' => self::PAGE + 1, 'offset' => ($page - 1) * self::PAGE];
        if ($role !== '') $args['role'] = $role;
        $search = trim(str_replace('*', '', $search));
        if (preg_match('/\A#?([1-9][0-9]{0,11})\z/', $search, $m)) $args['include'] = [(int)$m[1]];
        elseif ($search !== '') {
            $args['search'] = '*'.$search.'*';
            $args['search_columns'] = ['display_name'];
        }
        $ids = get_users($args);
        $rows = [];
        foreach (array_slice($ids, 0, self::PAGE) as $id) $rows[] = self::member((int)$id, $admin, $client);
        return ['members' => $rows, 'more' => count($ids) > self::PAGE];
    }

    private static function check(array $p, object $admin, string $client): array {
        if (in_array($p['op'] ?? '', Authority::OPERATIONS, true)) return Authority::check($p, $admin, $client);
        if (($p['op'] ?? '') === 'exception') {
            if (!is_int($p['id'] ?? null) || $p['id'] < 1 || !is_bool($p['exclude'] ?? null)) throw new ProtocolError();
            $row = self::member($p['id'], $admin, $client);
            if (!$row['canEdit']) throw new ProtocolError('access_denied', 403);
            if ($row['stamp'] !== ($p['stamp'] ?? null) || ($row['source'] === 'excluded') === $p['exclude']) {
                throw new ProtocolError('stale', 409);
            }
            return ['member' => $row, 'exclude' => $p['exclude']];
        }
        if (($p['op'] ?? '') !== 'rules' || !is_array($p['changes'] ?? null)
            || !$p['changes'] || count($p['changes']) > 100) throw new ProtocolError();
        $catalog = self::catalog($client);
        if (($p['revision'] ?? '') !== $catalog['revision']) throw new ProtocolError('stale', 409);
        $roles = array_column($catalog['roles'], null, 'slug');
        $changes = [];
        foreach ($p['changes'] as $entry) {
            $slug = $entry['slug'] ?? null;
            $profile = $entry['profile'] ?? null;
            if (is_string($profile)) $profile = ProfileIds::current($profile);
            if (!is_string($slug) || !isset($roles[$slug]) || isset($changes[$slug]) || !is_string($profile)
                || ($slug === 'subscriber' && $profile !== '' && ($entry['unlock'] ?? null) !== true)
                || $roles[$slug]['profile'] === $profile || ($profile !== '' && !self::validRule($slug, $profile))) {
                throw new ProtocolError('invalid_rule', 422);
            }
            $changes[$slug] = $roles[$slug] + ['next' => $profile];
        }
        return ['changes' => array_values($changes)];
    }

    public static function locked(callable $run): mixed {
        // Une seule validation à la fois, puis relecture de la décision côté WordPress.
        if ((int)get_option(self::LOCK, PHP_INT_MAX) < time()) delete_option(self::LOCK);
        if (!add_option(self::LOCK, time() + 30, '', false)) throw new ProtocolError('stale', 409);
        try {
            Link::refresh();
            wp_cache_delete(self::OPTION, 'options');
            return $run();
        } finally {
            delete_option(self::LOCK);
        }
    }

    private static function apply(array $p, array $settings, array $session): array {
        return self::locked(static function() use ($p, $settings, $session) {
            if (Link::settings() !== $settings) throw new ProtocolError('stale', 409);
            $client = $settings['client_id'];
            wp_cache_delete($session['wp_id'], 'user_meta');
            if (is_int($p['id'] ?? null)) wp_cache_delete($p['id'], 'user_meta');
            $admin = self::administrator($session, $client);
            $review = self::check($p, $admin, $client);
            if (isset($review['op'])) return Authority::apply($p, $admin, $client);
            if (isset($review['member'])) {
                Access::exclude($p['id'], $client, $p['exclude']);
                return ['applied' => $p['exclude'] ? 'exclude' : 'restore', 'id' => $p['id']];
            }
            $rules = self::rules($client);
            foreach ($review['changes'] as $entry) {
                $slug = $entry['slug'];
                if ($entry['next'] === '') {
                    unset($rules[$slug]);
                    continue;
                }
                $rules[$slug] = ['profile' => $entry['next'], 'id' => bin2hex(random_bytes(16))];
                if ($slug === 'subscriber') {
                    $rules[$slug]['scope'] = self::subscriberScope() ?? throw new ProtocolError('stale', 409);
                }
            }
            if (!update_option(self::OPTION, ['client' => $client, 'rules' => $rules], false)
                || self::rules($client) !== $rules) throw new \RuntimeException('Écriture non confirmée.');
            return ['applied' => 'rules', 'count' => count($review['changes'])];
        });
    }

    private static function administrator(?array &$session, string $client): object {
        if (!$session || !Access::active($session, $client) || $session['copro_role'] !== 'administrator'
            || !($admin = get_userdata($session['wp_id'])) || !user_can($admin, 'manage_options')
            || !user_can($admin, 'list_users') || !user_can($admin, 'promote_users') || !user_can($admin, 'edit_users')) {
            throw new ProtocolError('access_denied', 403);
        }
        return $admin;
    }

    public static function handle(#[\SensitiveParameter] array $params, #[\SensitiveParameter] array $settings): Reply {
        $kid = $settings['jwk']['kid'];
        $client = $settings['client_id'];
        $token = $params['token'] ?? '';
        if (count($params) !== 2 || !preg_match('/\A[a-f0-9]{64}\z/', $token)) throw new ProtocolError();
        $session = Grants::read('token', $kid, $token);
        $admin = self::administrator($session, $client);
        $p = json_decode($params['request'] ?? '', true, 6);
        if (!is_array($p)) throw new ProtocolError();
        $op = $p['op'] ?? '';
        if ($op === 'roles') return new Reply(body: self::catalog($client) + ['authority'=>Authority::summary($admin->ID, $client)]);
        if ($op === 'members') return new Reply(body: self::members($p, $admin, $client));
        $owner = hash('sha256', $token);
        if ($op === 'apply') {
            if (($p['confirm'] ?? false) !== true || !is_string($p['review'] ?? null)
                || !preg_match('/\A[a-f0-9]{64}\z/', $p['review'])) throw new ProtocolError();
            $review = Grants::read('review', $kid, $p['review']);
            if (!$review || $review['owner'] !== $owner) throw new ProtocolError('stale', 409);
            return new Reply(body: self::apply($review['request'], $settings, $session));
        }
        $preview = self::check($p, $admin, $client);
        $ticket = Grants::issue('review', $kid, ['owner' => $owner, 'request' => $p], min(time()+300, $session['limit']));
        return new Reply(body: $preview + ['review' => $ticket]);
    }
}
