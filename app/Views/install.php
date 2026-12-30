<?php
use CoproFinance\I18n;
require __DIR__.'/brand.php';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tr = static fn(string $key): string => $escape(I18n::t($key));
// Les textes statiques sont les seuls éléments remplacés lors d'un changement de langue.
$text = static fn(string $key): string => '<span data-install-text="'.$escape($key).'">'.$tr($key).'</span>';
$attribute = static fn(string $key,string $name): string => $name.'="'.$tr($key).'" data-install-'.$name.'="'.$escape($key).'"';
$docker = $setup['docker'];
$fixed = $setup['driver'];
$mysql = $setup['hasMysql'];
$prerequisite = $setup['prerequisiteError'];
if (!$prerequisite && $fixed==='mariadb' && !$mysql) $prerequisite = 'Extension PHP manquante · pdo_mysql';
$steps = ['Mode d’installation', 'Base de données', 'Connexion', 'Récapitulatif'];
$short = ['Mode', 'Base', 'Accès', 'Résumé'];
$themeSwitch = static function() use ($attribute): void { ?>
 <button class="install-theme" type="button" <?= $attribute('Passer au thème sombre', 'aria-label') ?> <?= $attribute('Passer au thème sombre', 'title') ?>>
  <svg class="moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 14.1A9 9 0 0 1 9.9 3.2a9 9 0 1 0 10.9 10.9Z"/></svg>
  <svg class="sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
 </button>
<?php };
$secret = static function(string $name, string $label, string $autocomplete = 'off') use ($escape,$tr,$text,$attribute): void { ?>
 <div class="install-secret">
  <span class="install-secret-name">
   <label for="<?= $escape($name) ?>"><?= $text($label) ?></label>
   <?php if ($name==='token'): ?>
    <button id="install-code-info" type="button" aria-haspopup="dialog" aria-controls="install-code-help" <?= $attribute('Aide sur le code d’installation', 'aria-label') ?>>
     <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4.5 2.6C12.5 12.2 12 12.8 12 14m0 3h.01"/></svg>
     <?= $text('Aide') ?>
    </button>
   <?php endif ?>
  </span>
  <div>
   <input type="password" id="<?= $escape($name) ?>" name="<?= $escape($name) ?>" autocomplete="<?= $escape($autocomplete) ?>"
          autocapitalize="none" spellcheck="false" required<?= $name === 'admin_password' ? ' aria-describedby="password-rule"' : '' ?>>
   <button type="button" aria-controls="<?= $escape($name) ?>" aria-label="<?= $tr('Afficher le champ') ?> <?= $tr($label) ?>">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12Q12-4 22 12Q12 28 2 12Z"/><circle cx="12" cy="12" r="3.5"/><path class="slash" d="M3 3l18 18"/></svg>
   </button>
  </div>
 </div>
<?php }; ?>
<!doctype html>
<html lang="<?= I18n::code() ?>" data-theme="light" data-app-name="<?= $appName ?>">
<head>
<meta charset="utf-8">
<?= I18n::scripts(true) ?>
<script src="<?= \CoproFinance\WebAssets::url('theme.js') ?>"></script>
<meta name="color-scheme" content="light dark">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $tr('Installation') ?> · <?= $appName ?></title>
<?= \CoproFinance\WebAssets::favicon() ?>
<?= \CoproFinance\WebAssets::styles(
    'style','install'
) ?>
<?= \CoproFinance\WebAssets::module('install') ?>
</head>
<body class="install-page">
<main class="install-panel">
 <aside class="install-cover">
  <div class="brand"><img src="<?= $appLogo ?>" width="38" height="38" alt=""><strong><?= $wordmark ?></strong></div>
  <nav <?= $attribute('Étapes de l’installation', 'aria-label') ?>>
   <ol>
   <?php foreach ($steps as $i => $label): ?>
    <li><button type="button" data-go="<?= $i ?>" <?= $attribute($label, 'aria-label') ?> <?= $i===0 ? 'aria-current="step"' : 'disabled' ?>>
     <span aria-hidden="true"><?= $i+1 ?></span><?= $text($label) ?><?= $text($short[$i]) ?>
    </button></li>
   <?php endforeach ?>
   </ol>
  </nav>
  <?php require __DIR__.'/landscape.php' ?>
 </aside>
 <div class="install-main">
  <noscript><?= $tr('Activez JavaScript pour vérifier les paramètres et lancer l’installation.') ?></noscript>
  <div class="install-meta">
   <span id="install-step" class="eyebrow"><?= strtr($tr('Étape {step} sur {total}'),['{step}'=>'1','{total}'=>'4']) ?></span>
   <span><?= $text('Première installation') ?></span>
   <?php $themeSwitch() ?>
  </div>
  <form id="install-form" method="post" action="/?action=installCheck" autocomplete="off" data-driver="<?= $escape($fixed) ?>"<?= $docker ? ' data-docker' : '' ?> novalidate>
   <input type="hidden" name="csrf" value="<?= $escape($setup['csrf']) ?>">
   <fieldset id="install-fields">
    <section data-panel="0" aria-labelledby="hosting-title">
     <div class="install-language">
      <label for="install-locale"><?= $text('Langue du portail') ?></label>
      <select id="install-locale" name="locale" required>
       <?php foreach (I18n::names() as $code=>$name): ?>
        <option value="<?= $escape($code) ?>" lang="<?= $escape($code) ?>"<?= $code===I18n::code()?' selected':'' ?>><?= $escape($name) ?></option>
       <?php endforeach ?>
      </select>
     </div>
     <h1 id="hosting-title" tabindex="-1"><?= $text($fixed ? 'Installer avec Docker' : 'Quelle installation vous convient ?') ?></h1>
     <div class="install-guide-head">
      <p><?= $text($fixed ? 'Le conteneur fournit les réglages de la base.' : 'Les deux modes offrent les mêmes fonctionnalités.') ?></p>
      <button id="install-compare-open" type="button" aria-haspopup="dialog" aria-controls="install-compare">
       <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M12 4v16M3 9h18M6 13h3m6 0h3m-12 3h3m6 0h3"/></svg>
       <?= $text('Comment choisir ?') ?>
      </button>
     </div>
     <?php if ($prerequisite): ?>
      <p id="install-prerequisite" role="alert"><b><?php [$reason,$extension]=array_pad(explode(' · ',$prerequisite,2),2,''); ?><?= $text($reason) ?><?= $extension!==''?' · '.$escape($extension):'' ?></b>
       <?php if (str_contains($prerequisite,'pdo_sqlite')): ?><?= $text('Les sauvegardes nécessitent SQLite, y compris avec MariaDB.') ?><?php endif ?>
       <?= $text('Faites corriger la configuration du serveur puis rechargez cette page.') ?></p>
     <?php endif ?>
     <fieldset class="install-choices install-modes" <?= $attribute('Mode d’installation', 'aria-label') ?>>
     <?php if ($fixed): ?>
      <label class="mode-preset"><input type="radio" name="hosting" value="docker" checked hidden <?= $prerequisite ? 'disabled' : '' ?>>
       <span><span class="mode-title"><b>Docker</b><em><?= $fixed==='sqlite' ? 'SQLite' : 'MariaDB' ?></em></span>
        <small><?= $text('Ce moteur est déjà configuré. Pour le changer avant l’installation, modifiez la configuration Docker et relancez le conteneur.') ?></small>
       </span>
      </label>
     <?php else: ?>
      <label><input type="radio" name="hosting" value="light" <?= $prerequisite ? 'disabled' : 'checked' ?>>
       <span>
        <span class="mode-title"><b><?= $text('Installation simplifiée') ?></b><em>SQLite</em><span class="mode-badge" hidden><?= $text('Recommandé') ?></span></span>
        <small><?= $text($docker ? 'Pour un usage courant, avec un seul conteneur et un volume local persistant.' : 'Pour un usage courant. La base est créée sur le disque local de votre serveur.') ?></small>
       </span>
      </label>
      <label><input type="radio" name="hosting" value="shared" <?= $mysql && !$prerequisite ? '' : 'disabled' ?>>
       <span>
        <span class="mode-title"><b><?= $text('Installation avec serveur de données') ?></b><em>MariaDB</em><span class="mode-badge" hidden><?= $text('Recommandé') ?></span>
         <?php if (!$mysql): ?><span class="mode-unavailable"><?= $text('Indisponible') ?></span><?php endif ?>
        </span>
        <small><?= $text($mysql ? 'Fortement conseillée pour des saisies simultanées fréquentes. Prévoyez une base dédiée.' : 'Activez l’extension PHP pdo_mysql sur le serveur pour utiliser MariaDB.') ?></small>
       </span>
      </label>
     <?php endif ?>
     </fieldset>
     <?php if (!empty($setup['lan'])): ?>
      <div class="install-tip" role="note"><b><?= $text('HTTP sur le réseau local') ?></b>
       <p><?= $text('Les mots de passe et les documents circulent sans chiffrement. Réservez cet accès à un réseau privé de confiance. WordPress et le serveur MCP nécessitent HTTPS.') ?></p>
      </div>
     <?php endif ?>
     <div class="install-grid">
      <label><?= $text('Adresse du portail') ?><input type="url" name="portal" value="<?= $escape($setup['portal']) ?>" placeholder="https://finance.example.org" spellcheck="false" required></label>
      <?php $secret('token', 'Code d’installation') ?>
     </div>
    </section>
    <section data-panel="1" aria-labelledby="database-title" hidden>
     <h1 id="database-title" tabindex="-1"><?= $text('Votre base de données') ?></h1>
     <p><?= $text('La base regroupe les exercices, les budgets et les dépenses. Les PDF restent dans un dossier privé.') ?></p>
     <fieldset class="install-choices install-engine" <?= $attribute('Moteur de base de données', 'aria-label') ?>>
      <label><input type="radio" name="driver" value="mariadb" hidden <?= !$mysql ? 'disabled' : ($fixed==='mariadb' ? 'checked' : '') ?>>
       <span><b>MariaDB</b>
        <small><?php if (!$mysql): ?><?= $text('Activez l’extension PHP pdo_mysql sur le serveur.') ?>
        <?php elseif ($fixed==='mariadb'): ?><?= $text('Docker fournit le compte et le mot de passe de la base.') ?>
        <?php else: ?><?= $text('Prévoyez une base vide et un compte dédié à') ?> <?= $appName ?>.<?php endif ?></small></span>
      </label>
      <label><input type="radio" name="driver" value="sqlite" hidden <?= $fixed!=='mariadb' ? 'checked' : '' ?>>
       <span><b>SQLite</b><small><?= $text($docker ? 'Utilisez un seul conteneur web et un volume local persistant.' : 'La base sera créée dans le dossier privé. Aucun serveur de base de données à configurer.') ?></small></span>
      </label>
     </fieldset>
     <?php if ($fixed!=='mariadb'): ?>
      <fieldset id="database-settings" class="install-grid" <?= $attribute('Connexion à MariaDB', 'aria-label') ?>>
       <label><?= $text('Hôte de la base') ?><input type="text" name="host" placeholder="db.example.org" autocapitalize="none" spellcheck="false" required></label>
       <label><?= $text('Port') ?><input type="number" name="port" inputmode="numeric" min="1" max="65535" value="3306" required></label>
       <label><?= $text('Nom de la base') ?><input type="text" name="name" autocapitalize="none" spellcheck="false" required></label>
       <label><?= $text('Utilisateur de la base') ?><input type="text" name="user" autocapitalize="none" spellcheck="false" required></label>
       <?php $secret('password', 'Mot de passe de la base') ?>
       <label><?= $text('Certificat TLS') ?> <span class="install-optional"><?= $text('(facultatif)') ?></span><input type="text" name="ca" placeholder="/path/to/ca.pem" autocapitalize="none" spellcheck="false"></label>
      </fieldset>
     <?php endif ?>
     <div class="install-tip"><b><?= $text('Dossier privé sur le serveur') ?></b><?= $text($setup['storage']) ?></div>
    </section>
    <section data-panel="2" aria-labelledby="access-title" hidden>
     <h1 id="access-title" tabindex="-1"><?= $text('Comment se connecter ?') ?></h1>
     <p><?= $text('Tous les membres de la résidence utiliseront le même mode de connexion.') ?></p>
     <fieldset class="install-choices access-choices" <?= $attribute('Mode de connexion', 'aria-label') ?>>
      <label><input type="radio" name="auth_mode" value="local" checked>
       <span><b><?= $text('Comptes locaux') ?></b><small><?= $text('Gérez les comptes et les profils dans') ?> <?= $appName ?>.</small></span>
      </label>
      <label><input type="radio" name="auth_mode" value="wordpress_oidc">
       <span><b>WordPress</b> <em id="wordpress-lock" hidden><?= $text('HTTPS requis') ?></em><small><?= $text('Utilisez les comptes de votre site avec l’extension Copro Finance Connect.') ?></small></span>
      </label>
     </fieldset>
     <div id="wordpress-https" aria-labelledby="https-title" hidden>
      <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 4v3"/></svg>
      <div>
       <h2 id="https-title"><?= $text('Ouvrez d’abord') ?> <?= $appName ?> <?= $text('en HTTPS') ?></h2>
       <p><?= $text('Cette page est ouverte en HTTP. Pour utiliser WordPress, les deux sites doivent être en HTTPS. Les champs de connexion apparaîtront dans l’assistant sécurisé.') ?></p>
       <?php if ($setup['desktop'] && getenv('COPRO_HTTPS_LAUNCHER')): ?>
        <p><?= $text('Pour cet essai sur PC, ouvrez le lanceur') ?> <b><?= $escape(getenv('COPRO_HTTPS_LAUNCHER')) ?></b> <?= $text('puis reprenez l’installation dans la fenêtre Chrome dédiée.') ?></p>
       <?php else: ?>
        <p><?= $text('Faites configurer le certificat HTTPS du portail puis ouvrez son adresse sécurisée. Changer le texte du champ « Adresse du portail » ne suffit pas.') ?></p>
       <?php endif ?>
       <details>
        <summary><?= $text('Comment relier mon site WordPress ?') ?></summary>
        <ol>
         <li><?= $text('Dans') ?> <?= $appName ?><?= $text(', indiquez l’adresse de WordPress et téléchargez Copro Finance Connect.') ?></li>
         <li><?= $text('Dans WordPress, installez et activez le ZIP, puis ouvrez') ?> <b><?= $text('Réglages → Copro Finance Connect') ?></b> <?= $text('et cliquez sur') ?> <b><?= $text('Créer la liaison') ?></b>.</li>
         <li><?= $text('Revenez ici en HTTPS pour coller l’identifiant client et le secret client fournis par l’extension.') ?></li>
         <li><?= $text('Testez la connexion et confirmez votre compte administrateur.') ?></li>
        </ol>
       </details>
       <button type="button" id="wordpress-use-local"><?= $text('Utiliser les comptes locaux') ?></button>
      </div>
     </div>
     <fieldset id="local-settings">
      <h2><?= $text('Premier administrateur') ?></h2>
      <div class="install-grid">
       <label><?= $text('Prénom') ?><input type="text" name="admin_first_name" autocomplete="given-name" maxlength="100" required></label>
       <label><?= $text('Nom') ?><input type="text" name="admin_name" autocomplete="family-name" maxlength="100" required></label>
       <label><?= $text('Adresse e-mail') ?><input type="email" name="admin_email" autocomplete="email" autocapitalize="none" spellcheck="false" required></label>
       <?php $secret('admin_password', 'Mot de passe', 'new-password') ?>
       <?php $secret('admin_confirm', 'Confirmer le mot de passe', 'new-password') ?>
      </div>
      <small id="password-rule"><?= $text('Choisissez entre 15 et 128 caractères.') ?></small>
     </fieldset>
     <fieldset id="wordpress-settings" aria-labelledby="wordpress-title" hidden disabled>
      <h2 id="wordpress-title"><?= $text('Relier votre site WordPress') ?></h2>
      <div id="oidc-settings">
       <section class="connect-step" aria-labelledby="connect-prepare">
        <h3 id="connect-prepare"><span>1</span> <?= $text('Préparer l’extension') ?> <em><?= $appName ?></em></h3>
        <?php if ($setup['desktop']): ?>
         <p class="connect-reminder"><?= $text('Ce ZIP est réservé au portail local. Utilisez un WordPress de test. Pour la mise en ligne, générez un nouveau ZIP depuis le portail définitif.') ?></p>
        <?php endif ?>
        <div class="connect-download">
         <label><?= $text('Adresse HTTPS du site WordPress') ?><input type="url" name="oidc_issuer" placeholder="https://www.example.org" aria-describedby="oidc-address-help" autocapitalize="none" spellcheck="false" maxlength="513" required></label>
         <button id="oidc-download" type="button" aria-describedby="oidc-zip-info">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
          <span><?= $text('Télécharger Copro Finance Connect (.zip)') ?></span>
         </button>
        </div>
        <p id="oidc-address-help"><?= $text('Utilisez l’adresse publique de WordPress, sans') ?> <code>/wp-admin</code>.</p>
        <p id="oidc-zip-info"><?= $text('Version') ?> <?= $escape(\CoproFinance\ConnectPlugin::VERSION) ?> <?= $text('· Les deux adresses sont préremplies dans le ZIP, sans aucun secret.') ?></p>
        <p id="oidc-download-status" role="status"></p>
        <details>
         <summary><?= $text('Vous avez déjà le ZIP standard ?') ?></summary>
         <p><?= $text('Indiquez l’adresse WordPress ci-dessus. Pour le ZIP standard, collez cette adresse du portail dans les réglages de l’extension.') ?></p>
         <div class="code-help-command" id="oidc-portal" hidden>
          <code id="oidc-origin"></code>
          <button type="button" id="oidc-copy" <?= $attribute('Copier l’origine HTTPS du portail', 'aria-label') ?> aria-live="polite"><?= $text('Copier') ?></button>
         </div>
        </details>
       </section>
       <section class="connect-step connect-step-wp" aria-labelledby="connect-link">
        <h3 id="connect-link"><span>2</span> <?= $text('Installer et créer la liaison') ?> <em>WordPress</em></h3>
        <p><?= $text('Dans un autre onglet, ouvrez') ?> <b><?= $text('Extensions → Ajouter une extension → Téléverser une extension') ?></b><?= $text('. Sélectionnez le ZIP, installez-le et activez-le.') ?></p>
        <p><?= $text('Dans') ?> <b><?= $text('Réglages → Copro Finance Connect') ?></b><?= $text(', vérifiez les deux adresses, autorisez votre compte à administrer le portail puis cliquez sur') ?> <b><?= $text('Créer la liaison') ?></b>.</p>
        <p><?= $text('Avec Connect 1.6 ou ultérieur, utilisez ce même compte pour confirmer la première connexion. Il devient automatiquement') ?> <b><?= $text('administrateur principal') ?></b><?= $text('. Les autres administrateurs WordPress restent sans accès au portail par défaut.') ?></p>
        <p class="connect-reminder"><?= $text('Gardez cet onglet ouvert. Le secret client s’affiche une seule fois.') ?></p>
       </section>
       <fieldset id="oidc-controls" class="connect-step" aria-labelledby="oidc-fields-title">
        <h3 id="oidc-fields-title"><span>3</span> <?= $text('Coller les deux valeurs fournies') ?> <em><?= $appName ?></em></h3>
        <p id="oidc-credentials-help"><?= $text('Après « Créer la liaison », copiez ici les deux valeurs affichées par l’extension. Ne saisissez jamais votre mot de passe WordPress dans ces champs.') ?></p>
        <div class="install-grid">
         <label><?= $text('Identifiant client') ?><input type="text" name="oidc_client_id" autocomplete="off" aria-describedby="oidc-credentials-help" autocapitalize="none" spellcheck="false" required></label>
         <?php $secret('oidc_client_secret', 'Secret client') ?>
        </div>
       </fieldset>
       <section class="connect-step" aria-labelledby="connect-test-title">
        <h3 id="connect-test-title"><span>4</span> <?= $text('Vérifier l’accès administrateur') ?> <em><?= $appName ?></em></h3>
        <div class="oidc-test-row">
         <button id="oidc-test" type="button" aria-describedby="oidc-status">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6m0-6L10 14m0-9H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-5"/></svg>
          <span><?= $text('Tester la connexion') ?></span>
         </button>
         <p id="oidc-status" role="status"></p>
        </div>
        <details>
         <summary><?= $text('Autoriser les autres comptes après l’installation') ?></summary>
         <p><?= $text('Dans le portail, ouvrez') ?> <b><?= $text('Administration → Utilisateurs et connexion → Gérer les comptes') ?></b><?= $text('. Vérifiez les exclusions avant de valider. Avec Connect 1.6 ou ultérieur, seul le titulaire peut autoriser un autre administrateur WordPress dans cette fenêtre.') ?></p>
        </details>
       </section>
      </div>
     </fieldset>
    </section>
    <section data-panel="3" aria-labelledby="summary-title" hidden>
     <h1 id="summary-title" tabindex="-1"><?= $text('Vérifiez votre installation') ?></h1>
     <p><?= $text('Relisez vos choix. Vous pouvez encore revenir à une étape pour la modifier.') ?></p>
     <dl id="install-summary"></dl>
     <div class="install-tip"><b><?= $text('Vérifications effectuées') ?></b><ul id="install-checks"></ul></div>
     <label class="install-confirm"><input type="checkbox" name="confirm" required><?= $text('Je confirme ces réglages et la création des tables de la base de données.') ?></label>
    </section>
   </fieldset>
   <p role="alert" id="install-error" tabindex="-1" hidden></p>
   <div class="install-actions">
    <button id="prev" type="button" hidden><span aria-hidden="true">←</span> <?= $text('Retour') ?></button>
    <button id="next" type="submit" class="button-confirm" disabled><span><?= $text('Continuer') ?></span> <span aria-hidden="true">→</span></button>
   </div>
  </form>
  <section id="installed" aria-labelledby="done-title" hidden>
   <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
   <h1 id="done-title" tabindex="-1"><?= $text('Installation terminée') ?></h1>
   <p><?= $appName ?> <?= $text('est prêt. Connectez-vous avec votre compte administrateur pour créer un exercice ou importer une sauvegarde.') ?></p>
   <a id="open-portal" class="btn button-confirm" href="/"><?= $text('Accéder au portail') ?> <span aria-hidden="true">→</span></a>
  </section>
 </div>
</main>
<dialog id="install-compare" aria-labelledby="compare-title" aria-describedby="install-advice">
 <form method="dialog">
  <div class="code-help-header">
   <h2 id="compare-title"><?= $text('SQLite ou MariaDB ?') ?></h2>
   <?php $themeSwitch() ?>
   <button <?= $attribute('Fermer le comparatif', 'aria-label') ?> autofocus><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg></button>
  </div>
  <?php if (!$prerequisite): ?>
   <div class="compare-guide">
    <label for="install-usage"><?= $text($docker?'Usage prévu sous Docker':'Usage prévu') ?></label>
    <select id="install-usage" aria-describedby="install-advice">
     <option value="standard" data-install-text="<?= $escape('Consultation et saisies occasionnelles') ?>"><?= $tr('Consultation et saisies occasionnelles') ?></option>
     <option value="concurrent" data-install-text="<?= $escape('Saisies simultanées fréquentes') ?>"><?= $tr('Saisies simultanées fréquentes') ?></option>
     <option value="dedicated" <?= $fixed==='mariadb' ? 'selected' : '' ?> data-install-text="<?= $escape('Base MariaDB dédiée déjà prévue') ?>"><?= $tr('Base MariaDB dédiée déjà prévue') ?></option>
    </select>
    <?php if (!$fixed): ?><button id="install-follow" type="button" class="button-confirm" hidden><?= $text('Suivre le conseil') ?></button><?php endif ?>
    <span id="install-advice" role="status"></span>
   </div>
  <?php else: ?>
   <p id="install-advice"><?= $text('Vérifiez les prérequis PHP avant l’installation.') ?></p>
  <?php endif ?>
  <?php if ($fixed): ?>
   <details id="docker-choice">
    <summary><?= $text($fixed==='sqlite' ? 'SQLite est configuré. Comment installer MariaDB sous Docker ?' : 'MariaDB est configuré. Comment installer SQLite sous Docker ?') ?></summary>
    <p><?= $text('Pour une installation neuve avec Docker Compose, arrêtez le service actuel. Dans un dossier vide, enregistrez le fichier') ?> <b><?= $fixed==='sqlite'?'compose.mariadb.yaml':'compose.yaml' ?></b> <?= $text('de la livraison sous le nom') ?> <b>compose.yaml</b><?= $text('. Conservez vos réglages réseau dans le fichier .env.') ?></p>
    <code>docker compose up -d --wait</code>
    <code>docker compose exec web copro-code</code>
    <p><?= $text('Rouvrez l’assistant avec le nouveau code. Cette procédure ne transfère aucune donnée existante.') ?></p>
   </details>
  <?php endif ?>
  <table <?= $attribute('Comparatif des modes d’installation', 'aria-label') ?>>
   <thead><tr>
    <th scope="col"><?= $text('À comparer') ?></th>
    <th scope="col">SQLite <span class="mode-badge" data-advice="light" hidden><?= $text('Recommandé') ?></span></th>
    <th scope="col">MariaDB <span class="mode-badge" data-advice="shared" hidden><?= $text('Recommandé') ?></span></th>
   </tr></thead>
   <tbody>
    <tr><th scope="row"><?= $text('Installation') ?></th><td><?= $text('Fichier créé automatiquement.') ?></td><td><?= $text('Base vide et compte dédié requis.') ?></td></tr>
    <tr><th scope="row"><?= $text('Consultation') ?></th><td><?= $text('Plusieurs lecteurs en même temps.') ?></td><td><?= $text('Plusieurs lecteurs en même temps.') ?></td></tr>
    <tr><th scope="row"><?= $text('Modifications') ?></th><td><?= $text('Les saisies sont enregistrées à tour de rôle.') ?></td><td><?= $text('Plusieurs saisies en parallèle.') ?></td></tr>
    <tr><th scope="row"><?= $text('Entretien') ?></th><td><?= $text('Sauvegarder la base et les pièces.') ?></td><td><?= $text('Gérer aussi le serveur de données.') ?></td></tr>
    <tr><th scope="row"><?= $text('Hébergement mutualisé') ?></th><td><?= $text('Disque local avec verrouillage fiable à confirmer.') ?></td><td><?= $text('Base dédiée et pilote PHP à confirmer auprès de l’hébergeur.') ?></td></tr>
    <tr><th scope="row">Docker</th><td><?= $text('Un conteneur web et un volume local persistant.') ?></td><td><?= $text('Un service de base de données avec son propre volume.') ?></td></tr>
    <tr><th scope="row"><?= $text('Serveur dédié ou NAS') ?></th><td><?= $text('Application et fichier sur la même machine, hors partage réseau.') ?></td><td><?= $text('Serveur de données local ou accessible sur le réseau privé.') ?></td></tr>
   </tbody>
  </table>
  <div class="compare-example">
   <b><?= $text('Et pour 200 logements ?') ?></b>
   <p><?= $text('SQLite peut suffire si cinq membres du conseil font leurs saisies à des moments différents. Si plusieurs personnes modifient souvent les comptes en parallèle, privilégiez MariaDB.') ?></p>
  </div>
  <p class="compare-note"><?= $text('Les mêmes indicateurs sont disponibles dans les deux cas. Les PDF sont stockés à part, dans un dossier privé.') ?></p>
  <button class="button-confirm"><?= $text('Retour à l’installation') ?></button>
 </form>
</dialog>
<dialog id="install-code-help" aria-labelledby="code-help-title" aria-describedby="code-help-intro">
 <form method="dialog">
  <div class="code-help-header">
   <h2 id="code-help-title"><?= $text('Où trouver le code d’installation ?') ?></h2>
   <?php $themeSwitch() ?>
   <button <?= $attribute('Fermer l’aide', 'aria-label') ?> autofocus><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg></button>
  </div>
  <p id="code-help-intro"><?= $text('Ce code à usage unique est distinct du mot de passe administrateur.') ?></p>
  <div class="code-help-location">
   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h7l2 3h9v12H3zM3 10h18"/></svg>
   <div>
   <?php if ($docker): ?>
    <h3><?= $text('Sur la machine qui héberge Docker') ?></h3>
    <p><?= $text('Dans le dossier du projet, affichez le code en privé puis collez-le dans l’assistant.') ?></p>
    <code>docker compose exec web copro-code</code>
    <p><?= $text('Avec Docker seul, utilisez le nom de votre conteneur.') ?></p>
    <code>docker exec copro-finance copro-code</code>
   <?php elseif ($setup['externalKey']): ?>
    <h3><?= $text('Code fourni par l’hébergement') ?></h3>
    <p><?= $text('Demandez à la personne qui gère le serveur de consulter le fichier privé défini par') ?> <code>COPRO_FINANCE_INSTALL_TOKEN_FILE</code>.</p>
   <?php elseif ($setup['desktop']): ?>
    <h3><?= $text('Sur ce PC') ?></h3>
    <p><?= $text('Dans le dossier de l’application, ouvrez ce fichier avec le Bloc-notes.') ?></p>
    <code><?= $escape(getenv('COPRO_DESKTOP_HELP')) ?>/installation.key</code>
    <p><?= $text('Copiez la ligne entière dans le champ « Code d’installation ».') ?></p>
   <?php else: ?>
    <h3><?= $text('Sur votre hébergement') ?></h3>
    <p><?= $text('Dans le gestionnaire de fichiers, ouvrez le dossier privé de configuration. Le fichier se trouve par défaut ici.') ?></p>
    <code>config/installation.key</code>
    <p><?= $text('Copiez son contenu dans « Code d’installation ». Si un prestataire a préparé le site, demandez-lui le code.') ?></p>
   <?php endif ?>
   </div>
  </div>
  <?php if (!$docker && !$setup['externalKey']): ?>
   <h3><?= $text($setup['desktop'] ? 'Pour une future installation chez un hébergeur' : 'Le fichier n’existe pas encore ?') ?></h3>
   <details name="install-method">
    <summary><?= $text('Hébergement mutualisé sans terminal') ?></summary>
    <ol>
     <li><?= $text('Avec un gestionnaire de mots de passe, générez une suite aléatoire de') ?> <b><?= $text('64 caractères') ?></b> <?= $text('en utilisant les chiffres de 0 à 9 et les lettres de a à f.') ?></li>
     <li><?= $text('Dans le gestionnaire de fichiers de l’hébergeur, ouvrez') ?> <code>config</code><?= $text(', à côté du dossier') ?> <code>public</code>.</li>
     <li><?= $text('Créez') ?> <code>installation.key</code> <?= $text('sans extension') ?> <code>.txt</code><?= $text('. Enregistrez uniquement le code en texte brut, puis collez le même code dans l’assistant.') ?></li>
    </ol>
   </details>
   <details name="install-method">
    <summary><?= $text('Avec un terminal ou un accès SSH') ?></summary>
    <p><?= $text('À la racine de') ?> <?= $appName ?><?= $text(', utilisez le même compte que le site et lancez') ?> <b><?= $text('une seule') ?></b> <?= $text('des deux commandes.') ?></p>
    <h3><?= $text('Avec PHP (recommandé)') ?></h3>
    <div class="code-help-command"><code>php bin/install.php prepare</code><button type="button" aria-live="polite" <?= $attribute('Copier la commande PHP', 'aria-label') ?>><?= $text('Copier') ?></button></div>
    <h3><?= $text('Sous Linux avec OpenSSL') ?></h3>
    <div class="code-help-command"><code>(umask 077 &amp;&amp; set -C &amp;&amp; code=$(openssl rand -hex 32) &amp;&amp; printf '%s\n' "$code" &gt; config/installation.key &amp;&amp; cat config/installation.key)</code><button type="button" aria-live="polite" <?= $attribute('Copier la commande Linux avec OpenSSL', 'aria-label') ?>><?= $text('Copier') ?></button></div>
    <p><?= $text('Collez le code affiché dans l’assistant. Si le fichier existe déjà, retrouvez le code dans') ?> <code>config/installation.key</code>.</p>
   </details>
  <?php endif ?>
  <p class="code-help-safety"><?= $text('Gardez ce code secret et son fichier hors du dossier public du site.') ?></p>
  <button class="button-confirm"><?= $text('Retour à l’installation') ?></button>
 </form>
</dialog>
</body>
</html>
