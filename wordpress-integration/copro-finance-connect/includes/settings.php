<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;
?>
<div class="wrap cfc" lang="<?= esc_attr(I18n::language()) ?>"
     data-cfc-copied="<?= esc_attr(I18n::t('Copie effectuée.')) ?>"
     data-cfc-selected="<?= esc_attr(I18n::t('Valeur sélectionnée. Utilisez la commande Copier du navigateur.')) ?>"
     data-cfc-hidden="<?= esc_attr(I18n::t('Secret masqué. Renouvelez-le si nécessaire.')) ?>"
     data-cfc-callback="<?= esc_attr(I18n::t('Adresse de retour autorisée')) ?>">
    <h1>Copro Finance Connect</h1>
    <?php if (self::$error !== ''): ?>
        <div class="notice notice-error inline"><p><?= I18n::html(self::$error) ?></p></div>
    <?php elseif (self::$notice !== ''): ?>
        <div class="notice notice-success inline"><p><?= I18n::html(self::$notice) ?></p></div>
    <?php endif; ?>
    <?php if (!is_ssl() || !Link::available()) { echo '</div>'; return; } ?>
    <section class="cfc-panel">
        <div class="cfc-title">
            <h2><?= I18n::html($settings ? 'Liaison au portail' : 'Relier votre portail') ?></h2>
            <span class="cfc-state <?php echo $settings ? 'cfc-on' : ''; ?>"><?= I18n::html($settings ? 'Configurée' : 'À configurer') ?></span>
        </div>
        <?php if (!$settings): ?>
            <p><?= I18n::html('Les personnes autorisées se connecteront à Copro Finance depuis votre site WordPress. Elles garderont leur mot de passe et, si elle est activée, leur double authentification.') ?></p>
            <?php self::copy('issuer', 'Adresse WordPress', $issuer); ?>
            <?php if ($canCreate): ?>
                <?php self::form('create', null); ?>
                <input type="hidden" name="cfc_issuer" value="<?php echo esc_attr($issuer); ?>">
                <div class="cfc-field">
                    <label for="cfc-portal"><?= I18n::html('Adresse du portail Copro Finance') ?></label>
                    <input type="url" name="cfc_portal" id="cfc-portal" required maxlength="512" placeholder="https://finance.example.org"
                        <?php if ($preset): ?>readonly value="<?php echo esc_attr($preset['portal']); ?>"<?php endif; ?>
                        aria-describedby="cfc-portal-help" spellcheck="false" autocomplete="off">
                    <p class="description" id="cfc-portal-help"><?= I18n::html($preset
                        ? 'Ce paquet est réservé à cette adresse. Vérifiez le site WordPress et le portail avant d’autoriser la liaison.'
                        : 'Indiquez le domaine HTTPS du portail sans chemin, port ni paramètres.') ?></p>
                    <output id="cfc-preview" for="cfc-portal"></output>
                </div>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    <?= I18n::html('Je crée la liaison avec ce compte WordPress et je confirmerai la connexion avec le même compte.') ?>
                    <?= I18n::html('Il devient automatiquement l’administrateur principal du portail. Les autres administrateurs WordPress n’auront aucun accès par défaut.') ?></label>
                <button class="button button-primary" type="submit"><?= I18n::html('Créer la liaison') ?></button>
                </form>
            <?php elseif ($presetValid): ?>
                <p><?= I18n::html('La création nécessite un compte Administrateur WordPress sans autre rôle Copro Finance et une adresse WordPress valide.') ?></p>
            <?php endif; ?>
        <?php else: ?>
            <p><?= I18n::html('Portail autorisé') ?> <strong><?php echo esc_html($settings['portal']); ?></strong></p>
            <p><?= I18n::html('Dans l’assistant de Copro Finance, choisissez la connexion WordPress puis renseignez les trois valeurs de la liaison.') ?></p>
            <?php self::copy('issuer', 'Adresse WordPress', $settings['issuer']); ?>
            <?php self::copy('client', 'Identifiant client', $settings['client_id']); ?>
            <?php if ($secret !== null): ?>
                <div class="cfc-secret">
                    <strong><?= I18n::html('Copiez maintenant le secret dans Copro Finance.') ?></strong>
                    <p><?= I18n::html('Il ne sera plus visible après avoir quitté cette page. Ne l’envoyez pas par e-mail.') ?></p>
                    <?php self::copy('secret', 'Secret client', $secret); ?>
                </div>
            <?php else: ?>
                <p class="description"><?= I18n::html('Le secret client reste masqué. En cas de perte, renouvelez-le ci-dessous.') ?></p>
            <?php endif; ?>
            <details><summary><?= I18n::html('Vérifier les adresses OpenID Connect') ?></summary>
                <?php self::copy('return', 'Seule adresse de retour acceptée', $settings['portal'].Link::CALLBACK); ?>
                <?php self::copy('configuration', 'Configuration du fournisseur', $settings['issuer'].'/?copro_finance=configuration'); ?>
            </details>
        <?php endif; ?>
        <p id="cfc-feedback" role="status" aria-live="polite"></p>
    </section>
    <section class="cfc-panel">
        <h2><?= I18n::html('Autoriser les comptes') ?></h2>
        <p><?= strtr(I18n::html('Dans le portail, ouvrez {menu}.'), [
            '{menu}'=>'<strong>'.I18n::html('Administration → Utilisateurs et connexion → Gérer les accès WordPress').'</strong>',
        ]) ?>
            <?= I18n::html('Associez les rôles aux profils, excluez les comptes nécessaires et vérifiez les changements avant validation.') ?></p>
        <p><?= strtr(I18n::html('Le rôle {role} reste verrouillé par défaut. Si les inscriptions publiques sont fermées, vous pouvez le débloquer dans le portail pour le seul profil {profile}.'), [
            '{role}'=>'<code>subscriber</code>', '{profile}'=>'<strong>'.I18n::html('Copropriétaire').'</strong>',
        ]) ?>
            <?= I18n::html('Vérifiez aussi les formulaires d’inscription de vos autres extensions.') ?></p>
        <p><?= strtr(I18n::html('Vous seul pouvez gérer les accès des autres administrateurs WordPress depuis l’onglet {tab} du portail.'), [
            '{tab}'=>'<strong>'.I18n::html('Comptes').'</strong>',
        ]) ?></p>
        <p><?= strtr(I18n::html('Pour attribuer individuellement un profil à un compte sans droits d’administration WordPress, ouvrez la fiche de la personne dans {users}.'), [
            '{users}'=>'<a href="'.esc_url(admin_url('users.php')).'">'.I18n::html('Comptes WordPress').'</a>',
        ]) ?>
            <?= strtr(I18n::html('Choisissez le même profil que son rôle WordPress dans {menu}.'), [
                '{menu}'=>'<strong>Copro Finance Connect → '.I18n::html('Accès au portail').'</strong>',
            ]) ?></p>
        <dl class="cfc-roles">
            <dt><?= I18n::html('Administrateur') ?></dt><dd><?= I18n::html('Gère les réglages, les comptes et les exercices du portail.') ?></dd>
            <dt><?= I18n::html('Conseil syndical') ?></dt><dd><?= I18n::html('Prépare les comptes et les échanges avec le syndic.') ?></dd>
            <dt><?= I18n::html('Copropriétaire') ?></dt><dd><?= I18n::html('Consulte les publications qui lui sont destinées.') ?></dd>
            <dt><?= I18n::html('Syndic') ?></dt><dd><?= I18n::html('Utilise uniquement la boîte d’échanges. Ce compte doit avoir un seul rôle WordPress.') ?></dd>
        </dl>
        <p class="description"><?= I18n::html('À la connexion, le portail reçoit les identifiants du compte, le nom affiché et le profil autorisé.') ?>
            <?= I18n::html('Si les rappels sont activés, WordPress communique au portail l’adresse e-mail des administrateurs et membres du Conseil qui y sont abonnés.') ?></p>
    </section>
    <?php if ($settings): ?>
        <section class="cfc-panel">
            <h2><?= I18n::html('Gérer la liaison') ?></h2>
            <details>
                <summary><?= I18n::html('Renouveler le secret et la clé de signature') ?></summary>
                <?php self::form('rotate', $settings); ?>
                <p><?= I18n::html('Les connexions en cours seront interrompues. L’identifiant client et les autorisations sont conservés.') ?></p>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    <?= I18n::html('Je remplacerai le secret dans Copro Finance dès son renouvellement.') ?></label>
                <button class="button" type="submit"><?= I18n::html('Renouveler le secret') ?></button>
                </form>
            </details>
            <details>
                <summary><?= I18n::html('Désactiver la liaison ou changer de portail') ?></summary>
                <?php self::form('disable', $settings); ?>
                <p><?= I18n::html('La désactivation révoque tous les accès au portail. Les comptes et leurs rôles WordPress sont conservés. Une nouvelle liaison demandera de réautoriser chaque personne.') ?></p>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    <?= I18n::html('Je confirme la désactivation pour tous les comptes.') ?></label>
                <button class="button cfc-danger" type="submit"><?= I18n::html('Désactiver la liaison') ?></button>
                </form>
            </details>
        </section>
    <?php endif; ?>
</div>
