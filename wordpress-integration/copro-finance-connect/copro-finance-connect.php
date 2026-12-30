<?php
/**
 * Plugin Name: Copro Finance Connect
 * Description: Relie un portail Copro Finance à WordPress par OpenID Connect. Autorisations individuelles ou par rôle et exclusions par compte.
 * Version: 1.6.2
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Update URI: https://github.com/MikaPST/copro-finance
 */
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;

require_once __DIR__.'/includes/I18n.php';
require_once __DIR__.'/includes/Link.php';
require_once __DIR__.'/includes/Access.php';
require_once __DIR__.'/includes/Authority.php';
require_once __DIR__.'/includes/Palette.php';
require_once __DIR__.'/includes/MailLayout.php';
require_once __DIR__.'/includes/AdminNotice.php';
require_once __DIR__.'/includes/Departures.php';
require_once __DIR__.'/includes/Grants.php';
require_once __DIR__.'/includes/Provider.php';
require_once __DIR__.'/includes/RoleDirectory.php';
require_once __DIR__.'/includes/Admin.php';
require_once __DIR__.'/includes/GitHubRelease.php';
require_once __DIR__.'/includes/Updates.php';

Updates::register(__FILE__);

register_activation_hook(__FILE__, static function (bool $network = false): void {
    if ($network) wp_die(I18n::html('Activez Copro Finance Connect séparément sur le site WordPress de la résidence.'));
    if (!Link::available()) wp_die(I18n::html('Copro Finance Connect requiert PHP 64 bits et son extension OpenSSL avec AES-256-GCM.'));
    Grants::install();
    Access::registerRoles();
    if (is_multisite() && get_main_site_id() === get_current_blog_id()) RoleDirectory::networkRegistrationChanged();
    if (!wp_next_scheduled('copro_finance_connect_cleanup')) {
        wp_schedule_event(time() + 3600, 'hourly', 'copro_finance_connect_cleanup');
    }
});

register_deactivation_hook(__FILE__, static function (): void {
    // Une désactivation technique par un autre administrateur ne réinitialise pas le titulaire.
    if (Authority::canConfigure()) Link::disable();
    else Grants::clear();
    wp_clear_scheduled_hook('copro_finance_connect_cleanup');
    if (is_multisite() && get_main_site_id() === get_current_blog_id()) RoleDirectory::networkRegistrationChanged();
});

add_action('copro_finance_connect_cleanup', [Grants::class, 'cleanup']);
add_action('delete_user', [Departures::class, 'remember'], 5, 1);
add_action('wpmu_delete_user', [Departures::class, 'remember'], 5, 1);
add_action('deleted_user', [Departures::class, 'deleted'], 10, 1);
add_action('make_spam_user', [Departures::class, 'suspended'], 10, 1);
add_action('profile_update', [Departures::class, 'suspended'], 10, 1);
add_filter('option_default_role', [Access::class, 'defaultRole']);
foreach (['add', 'update', 'delete'] as $event) {
    add_action($event.'_option_users_can_register', [RoleDirectory::class, 'registrationChanged'], 10, $event === 'update' ? 2 : 0);
    add_action($event.'_site_option_registration', [RoleDirectory::class, 'networkRegistrationChanged'], 10, 0);
}
foreach (['set_user_role', 'add_user_role', 'remove_user_role', 'remove_user_from_blog', 'delete_user'] as $hook) {
    add_action($hook, [Access::class, 'revoke']);
}
foreach (['set_user_role', 'add_user_role', 'remove_user_role', 'user_register'] as $hook) {
    add_action($hook, [Authority::class, 'roleChanged'], 20, 1);
}
foreach (['added_user_meta', 'updated_user_meta', 'deleted_user_meta'] as $hook) {
    add_action($hook, [Authority::class, 'capabilitiesChanged'], 20, 3);
}

if (isset($_GET['copro_finance'])) {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    // L’en-tête Basic authentifie uniquement le client du portail.
    add_filter('application_password_is_api_request', '__return_false', PHP_INT_MAX);
    add_action('init', [Provider::class, 'dispatch'], 1);
}
if (is_admin()) Admin::register(__FILE__);
