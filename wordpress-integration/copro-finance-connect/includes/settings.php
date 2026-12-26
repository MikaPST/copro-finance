<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;
?>
<div class="wrap cfc">
    <h1>Copro Finance Connect</h1>
    <?php if (self::$error !== ''): ?>
        <div class="notice notice-error inline"><p><?php echo esc_html(self::$error); ?></p></div>
    <?php elseif (self::$notice !== ''): ?>
        <div class="notice notice-success inline"><p><?php echo esc_html(self::$notice); ?></p></div>
    <?php endif; ?>
    <?php if (!is_ssl() || !Link::available()) { echo '</div>'; return; } ?>
    <section class="cfc-panel">
        <div class="cfc-title">
            <h2><?php echo $settings ? 'Liaison au portail' : 'Relier votre portail'; ?></h2>
            <span class="cfc-state <?php echo $settings ? 'cfc-on' : ''; ?>"><?php echo $settings ? 'Configurée' : 'À configurer'; ?></span>
        </div>
        <?php if (!$settings): ?>
            <p>Les personnes autorisées se connecteront à Copro Finance depuis votre site WordPress.
                Elles garderont leur mot de passe et, si elle est activée, leur double authentification.</p>
            <?php self::copy('issuer', 'Adresse WordPress', $issuer); ?>
            <?php if ($canCreate): ?>
                <?php self::form('create', null); ?>
                <input type="hidden" name="cfc_issuer" value="<?php echo esc_attr($issuer); ?>">
                <div class="cfc-field">
                    <label for="cfc-portal">Adresse du portail Copro Finance</label>
                    <input type="url" name="cfc_portal" id="cfc-portal" required maxlength="512" placeholder="https://finance.example.org"
                        <?php if ($preset): ?>readonly value="<?php echo esc_attr($preset['portal']); ?>"<?php endif; ?>
                        aria-describedby="cfc-portal-help" spellcheck="false" autocomplete="off">
                    <p class="description" id="cfc-portal-help"><?php echo $preset
                        ? 'Ce paquet est réservé à cette adresse. Vérifiez le site WordPress et le portail avant d’autoriser la liaison.'
                        : 'Indiquez le domaine HTTPS du portail sans chemin, port ni paramètres.'; ?></p>
                    <output id="cfc-preview" for="cfc-portal"></output>
                </div>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    Je crée la liaison avec ce compte WordPress et je confirmerai la connexion avec le même compte.
                    Il devient automatiquement l’administrateur principal du portail. Les autres administrateurs WordPress n’auront aucun accès par défaut.</label>
                <button class="button button-primary" type="submit">Créer la liaison</button>
                </form>
            <?php elseif ($presetValid): ?>
                <p>La création nécessite un compte Administrateur WordPress sans autre rôle Copro Finance et une adresse WordPress valide.</p>
            <?php endif; ?>
        <?php else: ?>
            <p>Portail autorisé <strong><?php echo esc_html($settings['portal']); ?></strong></p>
            <p>Dans l’assistant de Copro Finance, choisissez la connexion WordPress puis renseignez les trois valeurs de la liaison.</p>
            <?php self::copy('issuer', 'Adresse WordPress', $settings['issuer']); ?>
            <?php self::copy('client', 'Identifiant client', $settings['client_id']); ?>
            <?php if ($secret !== null): ?>
                <div class="cfc-secret">
                    <strong>Copiez maintenant le secret dans Copro Finance.</strong>
                    <p>Il ne sera plus visible après avoir quitté cette page. Ne l’envoyez pas par e-mail.</p>
                    <?php self::copy('secret', 'Secret client', $secret); ?>
                </div>
            <?php else: ?>
                <p class="description">Le secret client reste masqué. En cas de perte, renouvelez-le ci-dessous.</p>
            <?php endif; ?>
            <details><summary>Vérifier les adresses OpenID Connect</summary>
                <?php self::copy('return', 'Seule adresse de retour acceptée', $settings['portal'].Link::CALLBACK); ?>
                <?php self::copy('configuration', 'Configuration du fournisseur', $settings['issuer'].'/?copro_finance=configuration'); ?>
            </details>
        <?php endif; ?>
        <p id="cfc-feedback" role="status" aria-live="polite"></p>
    </section>
    <section class="cfc-panel">
        <h2>Autoriser les comptes</h2>
        <p>Dans le portail, ouvrez <strong>Administration → Utilisateurs et connexion → Gérer les accès WordPress</strong>.
            Associez les rôles aux profils, excluez les comptes nécessaires et vérifiez les changements avant validation.</p>
        <p>Le rôle <code>subscriber</code> reste verrouillé par défaut. Si les inscriptions publiques sont fermées,
            vous pouvez le débloquer dans le portail pour le seul profil <strong>Copropriétaire</strong>.
            Vérifiez aussi les formulaires d’inscription de vos autres extensions.</p>
        <p>Vous seul pouvez gérer les accès des autres administrateurs WordPress depuis l’onglet <strong>Comptes</strong> du portail.</p>
        <p>Pour attribuer individuellement un profil à un compte sans droits d’administration WordPress, ouvrez la fiche de la personne dans
            <a href="<?php echo esc_url(admin_url('users.php')); ?>">Comptes</a>.
            Choisissez le même profil que son rôle WordPress dans <strong>Copro Finance Connect → Accès au portail</strong>.</p>
        <dl class="cfc-roles">
            <dt>Administrateur</dt><dd>Gère les réglages, les comptes et les exercices du portail.</dd>
            <dt>Conseil syndical</dt><dd>Prépare les comptes et les échanges avec le syndic.</dd>
            <dt>Copropriétaire</dt><dd>Consulte les publications qui lui sont destinées.</dd>
            <dt>Syndic</dt><dd>Utilise uniquement la boîte d’échanges. Ce compte doit avoir un seul rôle WordPress.</dd>
        </dl>
        <p class="description">À la connexion, le portail reçoit les identifiants du compte, le nom affiché et le profil autorisé.
            Si les rappels sont activés, WordPress communique au portail l’adresse e-mail des administrateurs et membres du Conseil qui y sont abonnés.</p>
    </section>
    <?php if ($settings): ?>
        <section class="cfc-panel">
            <h2>Gérer la liaison</h2>
            <details>
                <summary>Renouveler le secret et la clé de signature</summary>
                <?php self::form('rotate', $settings); ?>
                <p>Les connexions en cours seront interrompues. L’identifiant client et les autorisations sont conservés.</p>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    Je remplacerai le secret dans Copro Finance dès son renouvellement.</label>
                <button class="button" type="submit">Renouveler le secret</button>
                </form>
            </details>
            <details>
                <summary>Désactiver la liaison ou changer de portail</summary>
                <?php self::form('disable', $settings); ?>
                <p>La désactivation révoque tous les accès au portail. Les comptes et leurs rôles WordPress sont conservés.
                    Une nouvelle liaison demandera de réautoriser chaque personne.</p>
                <label class="cfc-confirm"><input type="checkbox" name="cfc_confirm" value="yes" required>
                    Je confirme la désactivation pour tous les comptes.</label>
                <button class="button cfc-danger" type="submit">Désactiver la liaison</button>
                </form>
            </details>
        </section>
    <?php endif; ?>
</div>
