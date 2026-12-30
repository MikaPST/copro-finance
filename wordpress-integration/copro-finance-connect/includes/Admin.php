<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

final class Admin {
    private const PAGE = 'copro-finance-connect';
    private static ?string $secret = null;
    private static string $notice = '';
    private static string $error = '';
    private static array $pending = [];

    public static function register(string $file): void {
        add_filter('gettext_with_context', [I18n::class, 'role'], 10, 4);
        add_filter('all_plugins', static function (array $plugins) use ($file): array {
            $key = plugin_basename($file);
            if (isset($plugins[$key]['Description'])) {
                $plugins[$key]['Description'] = I18n::t($plugins[$key]['Description']);
            }
            return $plugins;
        });
        add_action('admin_notices', [self::class, 'withdrawalNotice']);
        add_action('admin_menu', static function () use ($file): void {
            $hook = add_options_page('Copro Finance Connect', 'Copro Finance Connect', 'manage_options',
                self::PAGE, [self::class, 'screen']);
            if (!$hook) return;
            add_action('load-'.$hook, [self::class, 'load']);
            add_action('admin_enqueue_scripts', static function (string $current) use ($file, $hook): void {
                if ($current !== $hook) return;
                $version = get_file_data($file, ['release'=>'Version'])['release'];
                wp_enqueue_style(self::PAGE, plugins_url('admin.css', $file), [], $version);
                wp_enqueue_script(self::PAGE, plugins_url('admin.js', $file), [], $version, true);
            });
        });
        add_action('show_user_profile', [self::class, 'profile']);
        add_action('edit_user_profile', [self::class, 'profile']);
        add_action('user_profile_update_errors', [self::class, 'checkProfile'], 10, 3);
        add_action('profile_update', [self::class, 'saveProfile']);
    }

    private static function field(string $name): string {
        return is_string($_POST[$name] ?? null) ? wp_unslash($_POST[$name]) : '';
    }

    private static function nonce(string $action, ?array $settings): string {
        return 'copro-finance-connect:'.$action.':'.($settings['jwk']['kid'] ?? 'new');
    }

    private static function withdrawalError(int $id): string {
        $message = I18n::t('Retrait de l’accès à Copro Finance non confirmé.').' ';
        if (Access::blocked($id)) {
            $user = get_userdata($id);
            if ($user && Authority::protectedUser($user)) {
                return $message.I18n::t('Le connecteur bloque ce compte. Faites vérifier les droits d’écriture et le retrait sur le serveur WordPress.');
            }
            return $message.I18n::t('Le connecteur bloque ce compte. Corrigez le problème d’écriture puis enregistrez « Accès désactivé » avant toute nouvelle autorisation.');
        }
        return $message.I18n::t('L’accès peut encore être actif. Suspendez la liaison et vérifiez les droits d’écriture de WordPress.');
    }

    /** Les événements automatiques de WordPress n’ont pas toujours de formulaire à qui signaler un échec. */
    public static function withdrawalNotice(): void {
        if (!is_ssl() || !Access::canManage(get_current_user_id()) || !Authority::isPrincipal(get_current_user_id())) return;
        $id = (int)get_transient(Access::REVOKE_NOTICE);
        if ($id < 1) return;
        delete_transient(Access::REVOKE_NOTICE);
        $account = strtr(I18n::t('Compte WordPress n° {id}.'), ['{id}'=>(string)$id]);
        echo '<div class="notice notice-error"><p>'.esc_html($account.' '.self::withdrawalError($id)).'</p></div>';
    }

    public static function load(): void {
        if (!Access::canManage(get_current_user_id())) wp_die(I18n::html('Accès à la liaison refusé.'));
        self::$error = self::$notice = '';
        self::$secret = null;
        nocache_headers();
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        if (!is_ssl() || !Link::available()) {
            self::$error = 'Ouvrez ces réglages en HTTPS avec PHP 64 bits et OpenSSL activé.';
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
        $action = self::field('cfc_action');
        $settings = Link::settings();
        if ($settings && !Authority::canConfigure()) wp_die(I18n::html('La gestion de cette liaison est réservée à l’administrateur principal de Copro Finance.'));
        if (!in_array($action, $settings ? ['rotate','disable'] : ['create'], true)
            || self::field('cfc_confirm') !== 'yes'
            || !wp_verify_nonce(self::field('cfc_nonce'), self::nonce($action, $settings))) {
            self::$error = 'Cette demande a expiré ou la confirmation manque. Rechargez les réglages.';
            return;
        }
        try {
            if ($action === 'create') {
                if (self::field('cfc_issuer') !== Link::issuer()) {
                    throw new \InvalidArgumentException('L’adresse WordPress a changé. Rechargez les réglages.');
                }
                self::$secret = Link::create(self::field('cfc_portal'), get_current_user_id());
                self::$notice = 'Liaison créée. Votre compte est administrateur principal de Copro Finance.';
            } elseif ($action === 'rotate') {
                self::$secret = Link::rotate();
                self::$notice = 'Secret et clé de signature renouvelés. Mettez à jour le secret dans Copro Finance.';
            } else {
                Link::disable();
                self::$notice = 'Liaison désactivée. Les accès du portail sont révoqués.';
            }
        } catch (\InvalidArgumentException $e) {
            self::$error = $e->getMessage();
        } catch (\Throwable) {
            self::$error = 'Impossible de modifier la liaison. Vérifiez le rôle administrateur, la configuration OpenSSL et l’accès à la base.';
        }
    }

    private static function copy(string $id, string $label, string $value): void {
        $label = I18n::t($label);
        ?>
        <div class="cfc-field">
            <label for="cfc-<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
            <div class="cfc-row">
                <input id="cfc-<?php echo esc_attr($id); ?>" type="text" readonly autocomplete="off"
                    spellcheck="false" value="<?php echo esc_attr($value); ?>">
                <button class="button" type="button" data-cfc-copy="cfc-<?php echo esc_attr($id); ?>"
                    aria-label="<?php echo esc_attr(I18n::t('Copier').' · '.$label); ?>"><?php echo I18n::html('Copier'); ?></button>
            </div>
        </div>
        <?php
    }

    private static function form(string $action, ?array $settings): void {
        echo '<form method="post" action="'.esc_url(admin_url('options-general.php?page='.self::PAGE)).'">';
        echo '<input type="hidden" name="cfc_action" value="'.esc_attr($action).'">';
        wp_nonce_field(self::nonce($action, $settings), 'cfc_nonce', false);
    }

    public static function screen(): void {
        if (!Access::canManage(get_current_user_id())) wp_die(I18n::html('Accès à la liaison refusé.'));
        $settings = Link::settings();
        $secret = self::$secret;
        self::$secret = null;
        if ($settings && !Authority::canConfigure()) {
            echo '<div class="wrap"><h1>Copro Finance Connect</h1><p>'.I18n::html('La gestion de cette liaison est réservée à l’administrateur principal de Copro Finance.').'</p>';
            if (Authority::state(get_current_user_id()) === 'legacy') {
                echo '<p>'.I18n::html('La liaison est antérieure à cette version. Ouvrez le portail pour désigner l’administrateur principal.').'</p>';
            }
            echo '</div>';
            return;
        }
        $issuer = '';
        try {
            $issuer = Link::issuer();
        } catch (\InvalidArgumentException) {
            self::$error = 'Vérifiez l’adresse web du site WordPress dans Réglages → Général. Elle doit utiliser HTTPS sans port ni paramètres.';
        }
        if ($settings && $issuer !== $settings['issuer']) {
            self::$error = 'L’adresse du site WordPress a changé. Désactivez la liaison avant de la recréer avec la nouvelle adresse.';
        }
        $preset = null;
        $presetValid = true;
        try {
            $preset = Link::preset();
            if ($preset && $settings && ($preset['issuer'] !== $settings['issuer'] || $preset['portal'] !== $settings['portal'])) {
                self::$error = 'Les adresses du paquet diffèrent de la liaison actuelle. La liaison existante a été conservée. Pour changer de portail, désactivez-la puis créez la nouvelle liaison.';
            } elseif ($preset && $preset['issuer'] !== $issuer) {
                self::$error = strtr(I18n::t('Ce paquet est destiné au site WordPress {issuer}. Vérifiez les adresses dans Copro Finance.'),
                    ['{issuer}'=>$preset['issuer']]);
                $presetValid = false;
            }
        } catch (\InvalidArgumentException $e) {
            self::$error = $e->getMessage();
            $presetValid = false;
        }
        $canCreate = Access::role(get_current_user_id()) === 'administrator' && $issuer !== '' && $presetValid;
        require __DIR__.'/settings.php';
    }

    public static function profile(object $user): void {
        $id = (int)$user->ID;
        $settings = Link::settings();
        if (!$settings || !is_ssl() || !Authority::canEditOrdinary($id)) return;
        $decision = Access::decision($id, $settings['client_id']);
        $selection = match ($decision['source']) {
            'manual' => $decision['profile'],
            'rule','none','conflict' => 'auto',
            default => '',
        };
        ?>
        <h2>Copro Finance Connect</h2>
        <table class="form-table" role="presentation"><tr>
            <th><label for="cfc-profile"><?= I18n::html('Accès au portail') ?></label></th>
            <td>
                <?php if (Access::blocked($id)): ?>
                    <p class="notice notice-error inline"><?php echo esc_html(self::withdrawalError($id)); ?></p>
                <?php endif; ?>
                <?php wp_nonce_field(self::nonce('profile-'.$id, $settings), 'cfc_profile_nonce', false); ?>
                <select id="cfc-profile" name="cfc_profile" aria-describedby="cfc-help">
                    <option value="" <?php selected($selection, ''); ?>><?= I18n::html('Accès désactivé') ?></option>
                    <option value="auto" <?php selected($selection, 'auto'); ?>><?= I18n::html('Suivre les règles de Copro Finance') ?></option>
                    <?php foreach (Access::ROLES as $role => $label): ?>
                        <?php if ($role === 'administrator') continue; ?>
                        <option value="<?php echo esc_attr($role); ?>" <?php selected($selection, $role); ?>><?= I18n::html($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description" id="cfc-help"><?= I18n::html('Gérez les règles et les exclusions dans Copro Finance, sous Administration → Utilisateurs et connexion.') ?>
                    <?= I18n::html('Un profil attribué ici est prioritaire sur les règles et doit correspondre au rôle WordPress du compte.') ?>
                    <?= I18n::html('Les accès des administrateurs WordPress sont réservés au portail.') ?>
                    <?= I18n::html('Le Syndic doit avoir ce seul rôle et accède uniquement à sa boîte d’échanges.') ?></p>
            </td>
        </tr></table>
        <?php
    }

    /** Valider avant l’enregistrement de WordPress, attribuer seulement si celui-ci réussit. */
    public static function checkProfile(object $errors, bool $update, object $user): void {
        if (!$update || !isset($_POST['cfc_profile_nonce'])) return;
        $id = (int)($user->ID ?? 0);
        $settings = Link::settings();
        if (!$settings || !is_ssl() || !Authority::canEditOrdinary($id) || !is_string($_POST['cfc_profile'] ?? null)
            || !wp_verify_nonce(self::field('cfc_profile_nonce'), self::nonce('profile-'.$id, $settings))) {
            $errors->add('cfc_denied', I18n::t('Copro Finance Connect ne peut pas valider cette demande. Rechargez le profil.'));
            return;
        }
        $requested = self::field('cfc_profile');
        if ($requested !== '' && Access::blocked($id)) {
            $errors->add('cfc_withdrawal', self::withdrawalError($id));
            return;
        }
        $role = $user->role ?? Access::role($id);
        if ($requested === 'administrator' || ($requested !== '' && $requested !== 'auto'
            && (!isset(Access::ROLES[$requested]) || $role !== $requested))) {
            $errors->add('cfc_role', I18n::t('Le profil Copro Finance doit correspondre au rôle WordPress. Le Syndic ne peut cumuler aucun rôle.'));
            return;
        }
        self::$pending[$id] = [$settings['client_id'], $requested, $errors];
    }

    public static function saveProfile(int $id): void {
        if (!isset(self::$pending[$id])) return;
        [$client, $requested, $errors] = self::$pending[$id];
        unset(self::$pending[$id]);
        if ($errors->has_errors()) return;
        $user = get_userdata($id);
        if ($user && Authority::protectedUser($user)) return;
        if (!Authority::canEditOrdinary($id) || $client !== (Link::settings()['client_id'] ?? null)) {
            wp_die(I18n::html('Droits de gestion modifiés. Vérifiez l’accès à Copro Finance.'));
        }
        if ($requested === '') {
            if (Access::excluded($id, $client) && !Access::blocked($id)) return;
            if (!Access::revoke($id)) wp_die(self::withdrawalError($id));
            if (Access::role($id) !== 'administrator') {
                try { Access::exclude($id, $client, true); }
                catch (\Throwable) { wp_die(I18n::html('Exclusion non confirmée. Vérifiez le compte dans Copro Finance.')); }
            }
            return;
        }
        try {
            if ($requested === 'auto') {
                if (in_array(Access::decision($id, $client)['source'], ['manual', 'excluded'], true)) {
                    if (!Access::revoke($id)) throw new \RuntimeException();
                    Access::exclude($id, $client, false);
                }
                return;
            }
            Access::allow($id, $client, $requested);
        } catch (\Throwable) {
            if (!Access::revoke($id)) wp_die(self::withdrawalError($id));
            wp_die(I18n::html('Profil WordPress enregistré. L’accès à Copro Finance a été refusé. Vérifiez le rôle unique et l’état du compte.'));
        }
    }
}
