<?php
$localTest=PHP_SAPI==='cli-server' && (bool)getenv('COPRO_DESKTOP_HELP');
$repairMethods = [
    'hosting'=>['Hébergement mutualisé','M3 4h18v6H3zM3 14h18v6H3zM7 7h.1M7 17h.1M11 7h6M11 17h6'],
    'ssh'=>['SSH','M3 4h18v16H3zM7 9l3 3-3 3M13 15h4'],
    'docker'=>['Docker','M4 13h16c-1 5-4 7-9 7-4 0-7-2-8-7M6 13V9h4v4M10 13V5h4v8M10 9h4M14 13V9h4v4M19 11l2-2'],
];
$repairCommands = [
    'ssh'=>'php bin/wordpress.php prepare',
    'sqlite'=>'docker compose exec -T web php bin/wordpress.php prepare',
    'mariadb'=>'docker compose -f compose.yaml -f compose.mariadb.yaml exec -T web php bin/wordpress.php prepare',
];
$copyIcon='<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 5V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h1"/></svg>';
?>
<div class="repair-wizard" id="repair-wizard">
 <ol class="repair-steps" aria-label="<?= $tr('Étapes de réparation') ?>">
  <li<?= !$login['ready']?' aria-current="step"':'' ?>><span>1</span><?= $tr('Accès au serveur') ?></li>
  <li<?= $login['ready']?' aria-current="step"':'' ?>><span>2</span><?= $tr('Liaison WordPress') ?></li>
 </ol>
 <section id="repair-access" aria-label="<?= $tr('Préparer le code') ?>" <?= $login['ready']?'hidden':'' ?>>
  <p><?= $tr('Choisissez comment accéder au serveur de votre portail pour obtenir un code de réparation.') ?></p>
  <div class="repair-tabs" role="tablist" aria-label="<?= $tr('Méthode d’accès au serveur') ?>" hidden>
   <?php foreach ($repairMethods as $key=>[$label,$path]): ?>
    <button type="button" role="tab" id="tab-<?= $key ?>" aria-controls="panel-<?= $key ?>"
     aria-selected="<?= $key==='hosting'?'true':'false' ?>" tabindex="<?= $key==='hosting'?0:-1 ?>">
     <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $path ?>"/></svg>
     <span><?= $tr($label) ?></span>
    </button>
   <?php endforeach ?>
  </div>
  <div id="panel-hosting" role="tabpanel" aria-labelledby="tab-hosting">
   <h2><?= $tr('Créez votre fichier de réparation') ?></h2>
   <p><?= $tr('Le code est généré dans ce navigateur. Gardez cet onglet ouvert pour le retrouver à l’étape suivante.') ?></p>
   <button id="repair-download" type="button" class="button-confirm" hidden>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
    <span><?= $tr('Générer et télécharger le fichier .key') ?></span>
   </button>
   <div id="repair-generated" hidden>
    <label for="repair-value"><?= $tr('Votre code privé') ?></label>
    <div class="repair-field">
     <input id="repair-value" type="password" readonly autocomplete="off" spellcheck="false">
     <button type="button" id="repair-show" aria-label="<?= $tr('Afficher le code') ?>" title="<?= $tr('Afficher le code') ?>" aria-controls="repair-value">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12Q12-4 22 12 12 28 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-line" d="M3 3l18 18"/></svg>
     </button>
     <button type="button" data-copy="repair-value" aria-label="<?= $tr('Copier le code') ?>"><?= $copyIcon ?> <span><?= $tr('Copier') ?></span></button>
    </div>
    <small><?= $tr('Le fichier et le code contiennent la même valeur. Ne les partagez pas.') ?></small>
   </div>
   <noscript><p><?= $tr('Activez JavaScript pour générer le fichier, ou utilisez la commande SSH ou Docker indiquée plus bas.') ?></p></noscript>
   <div class="repair-guide">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 6a2 2 0 0 1 2-2h6l2 3h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2ZM2 10h20"/></svg>
    <div>
     <h3><?= $tr('Déposez le fichier chez votre hébergeur') ?></h3>
     <p><?= $tr('Avec le gestionnaire de fichiers ou SFTP, placez') ?> <strong>wordpress-repair.key</strong> <?= $tr('à côté de') ?> <strong>local.php</strong><?= $tr(', dans le dossier privé du portail (') ?><?= $localTest?'<code>'.htmlspecialchars(getenv('COPRO_DESKTOP_HELP'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'/</code> '.$tr('sur ce PC'):'<code>config/</code> '.$tr('par défaut') ?>).</p>
     <p><?= $tr('Gardez le nom exact du fichier. Ne le placez jamais dans') ?> <code>public/</code> <?= $tr('ni dans WordPress.') ?></p>
    </div>
   </div>
  </div>
  <?php foreach (['ssh','docker'] as $method): ?>
   <div id="panel-<?= $method ?>" role="tabpanel" aria-labelledby="tab-<?= $method ?>">
    <?php if ($method==='ssh'): ?>
     <h2><?= $tr('Générez le code par SSH') ?></h2>
     <p><?= $tr('Connectez-vous au serveur du portail. Ouvrez le dossier du projet qui contient') ?> <code>bin/</code> <?= $tr('et exécutez cette commande avec le compte du service.') ?></p>
    <?php else: ?>
     <h2><?= $tr('Générez le code avec Docker Compose') ?></h2>
     <p><?= $tr('Sur le serveur, ouvrez le dossier qui contient') ?> <code>compose.yaml</code><?= $tr('. Utilisez le même projet Compose qu’au démarrage du portail.') ?></p>
     <label class="repair-driver" hidden><?= $tr('Base de données') ?>
      <select id="repair-driver"><option value="sqlite">SQLite</option><option value="mariadb">MariaDB</option></select>
     </label>
    <?php endif ?>
    <?php foreach ($method==='ssh'?['ssh']:['sqlite','mariadb'] as $type): ?>
     <div class="repair-command" data-command="<?= $type ?>">
      <?php if ($method==='docker'): ?><noscript><?= $type==='sqlite'?'SQLite':'MariaDB' ?></noscript><?php endif ?>
      <code id="command-<?= $type ?>"><?= $repairCommands[$type] ?></code>
      <button type="button" data-copy="command-<?= $type ?>" aria-label="<?= $tr('Copier la commande') ?>" hidden><?= $copyIcon ?> <span><?= $tr('Copier') ?></span></button>
     </div>
    <?php endforeach ?>
    <p><?= $tr('Copiez le code affiché dans le terminal. La commande crée déjà le fichier sur le serveur.') ?></p>
    <?php if ($method==='ssh'): ?>
     <details>
      <summary><?= $tr('Configuration personnalisée') ?></summary>
      <p><?= $tr('Si votre hébergeur utilise') ?> <code>COPRO_FINANCE_CONFIG</code><?= $tr(', reprenez le même chemin privé que le portail pour lancer la commande.') ?></p>
     </details>
    <?php endif ?>
   </div>
  <?php endforeach ?>
  <?php if ($localTest && getenv('COPRO_REPAIR_LAUNCHER')): ?>
   <details><summary><?= $tr('Sur le PC de test Windows') ?></summary>
    <p><?= $tr('Dans le dossier du projet, ouvrez') ?> <strong><?= htmlspecialchars(getenv('COPRO_REPAIR_LAUNCHER'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></strong><?= $tr(', puis copiez le code affiché dans la fenêtre.') ?></p>
   </details>
  <?php endif ?>
  <div class="repair-footer">
   <span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><?= $tr('Code valable 15 min') ?></span>
   <button type="button" id="repair-check" hidden><span><?= $tr('Vérifier le dépôt') ?></span>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
   </button>
   <noscript><a href="/?action=wordpressRepair"><?= $tr('Vérifier le dépôt') ?></a></noscript>
  </div>
  <p role="status" id="repair-status" aria-live="polite"></p>
  <details>
   <summary><?= $tr('Le fichier n’est pas détecté ?') ?></summary>
   <p><?= $tr('Les 15 minutes commencent à la date de modification du fichier sur le serveur. Vérifiez le dossier, le nom sans suffixe « (1) » ou « .txt » et les droits de lecture du portail. Si le code a expiré, rechargez cette page pour en générer un nouveau.') ?></p>
   <p><?= $tr('Déposez uniquement un fichier que vous avez généré vous-même ici. Supprimez la copie téléchargée après utilisation et le fichier du serveur si vous abandonnez la réparation.') ?></p>
  </details>
 </section>
 <section id="repair-connection" aria-label="<?= $tr('Vérifier la liaison') ?>" <?= !$login['ready']?'hidden':'' ?>>
  <?php if (!$login['ready']): ?><template id="repair-fields"><?php endif ?>
  <form id="login-form" class="repair-form" method="post" action="/?action=wordpressRepair" autocomplete="off">
   <label><?= $tr('Code de réparation du portail') ?>
    <input type="password" name="repair_code" required maxlength="64" autocomplete="off" spellcheck="false" aria-describedby="repair-origin">
   </label>
   <small id="repair-origin"><?= $tr('Utilisez le code du terminal ou le contenu du fichier wordpress-repair.key.') ?></small>
   <div class="repair-note">
    <?= $tr('Dans WordPress, ouvrez') ?> <strong><?= $tr('Réglages → Copro Finance Connect') ?></strong><?= $tr('. Vérifiez l’adresse du portail, puis copiez les deux valeurs de la liaison.') ?>
   </div>
   <label><?= $tr('Identifiant client') ?>
    <input name="client_id" required maxlength="80" autocomplete="off" spellcheck="false" autocapitalize="none">
   </label>
   <label><?= $tr('Secret client') ?>
    <input type="password" name="client_secret" required maxlength="128" autocomplete="new-password" spellcheck="false">
   </label>
   <p><?= $tr('Une fois votre compte administrateur vérifié, le portail remplacera ses identifiants et révoquera les anciennes sessions et les clés de lecture MCP. Vos exercices seront conservés.') ?></p>
   <button type="submit" class="button-confirm"><?= $tr('Vérifier et rétablir avec WordPress') ?></button>
  </form>
  <?php if (!$login['ready']): ?></template><?php endif ?>
  <button type="button" class="repair-back" id="repair-back" hidden><?= $tr('Revenir au choix de la méthode') ?></button>
 </section>
 <a class="repair-link" href="/"><?= $tr('Retour à la connexion') ?></a>
</div>
