<?php
use CoproFinance\I18n;
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tr = static fn(string $key): string => $escape(I18n::t($key));
$change = $login['screen'] === 'password';
$forgot = $login['screen'] === 'forgot';
$redeem = $login['screen'] === 'redeem';
$connected = $login['screen'] === 'connected';
$repair = $login['screen']==='repair';
$connect = $repair || in_array($login['screen'],['oidc','verification','redirect'],true);
$title = match($login['screen']) {
    'password','redeem' => 'Nouveau mot de passe',
    'forgot' => 'Mot de passe oublié',
    'connected' => 'Session déjà ouverte',
    'repair' => 'Rétablir la liaison',
    'verification' => 'Vérification WordPress',
    default => 'Connexion'
};
$passwordFields = [
    'current' => ['Mot de passe actuel', 'le mot de passe actuel'],
    'password' => ['Nouveau mot de passe', 'le nouveau mot de passe'],
    'repeated' => ['Confirmer le mot de passe', 'la confirmation du mot de passe'],
];
if (!$change) unset($passwordFields['current']);
if (!$change && !$redeem) $passwordFields=$forgot?[]:['password'=>['Mot de passe','le mot de passe']];
?>
<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="<?= I18n::code() ?>" <?= $brandAttrs ?> data-theme="light">
<head>
<meta charset="utf-8">
<?= I18n::scripts() ?>
<script src="<?= \CoproFinance\WebAssets::url('theme.js') ?>"></script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $tr($title) ?> · <?= $appName ?></title>
<?= \CoproFinance\WebAssets::favicon() ?>
<meta name="color-scheme" content="light dark">
<script src="<?= \CoproFinance\WebAssets::url('login.js') ?>"></script>
<link rel="stylesheet" href="<?= \CoproFinance\WebAssets::url('style.css') ?>">
<link rel="stylesheet" href="<?= \CoproFinance\WebAssets::url('login.css') ?>">
<link rel="stylesheet" href="<?= \CoproFinance\WebAssets::url('branding.css') ?>">
<?php if ($repair): ?>
<link rel="stylesheet" href="<?= \CoproFinance\WebAssets::url('wordpress-repair.css') ?>">
<script src="<?= \CoproFinance\WebAssets::url('wordpress-repair.js') ?>" defer></script>
<?php endif ?>
</head>
<body class="login-page<?= $repair?' login-repair':'' ?>">
<svg class="login-hills" viewBox="0 0 1440 900" preserveAspectRatio="none" aria-hidden="true" focusable="false">
 <path fill="currentColor" opacity=".065" d="M0 278Q195 150 377 179T895 94Q1130 5 1240 0H0Z"/>
 <path fill="currentColor" opacity=".065" d="M0 190Q128 93 305 114T780 0H0Z"/>
 <path fill="currentColor" opacity=".10" d="M0 519C257 530 308 799 681 765S1205 421 1440 480V900H0Z"/>
 <path fill="currentColor" opacity=".12" d="M0 614C295 648 271 870 676 824S1188 530 1440 589V900H0Z"/>
 <path fill="currentColor" opacity=".11" d="M0 801Q258 713 501 835T1100 801Q1282 765 1440 671V900H0Z"/>
 <g stroke="white" opacity=".53" stroke-width="1.25">
  <path d="M0 305C290 99 476 341 907 128Q1120 22 1376 0"/>
  <path d="M0 555C262 589 330 823 717 777S1214 480 1440 533"/>
 </g>
</svg>
<main class="login-panel">
 <div class="login-cover">
  <div class="brand">
   <img src="<?= $appLogo ?>" width="44" height="44" alt="">
   <strong><?= $wordmark ?></strong>
  </div>
  <?php require __DIR__.'/landscape.php' ?>
  <div class="login-location">
   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10a8 8 0 1 1 16 0c0 6-8 12-8 12S4 16 4 10Z"/><circle cx="12" cy="10" r="3"/></svg>
   <?= $residence ?>
  </div>
 </div>

 <div class="login-content">
  <button class="login-theme" type="button" aria-label="<?= $tr('Passer au thème sombre') ?>" title="<?= $tr('Passer au thème sombre') ?>" hidden>
   <svg class="moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 14.1A9 9 0 0 1 9.9 3.2a9 9 0 1 0 10.9 10.9Z"/></svg>
   <svg class="sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
  </button>
  <div class="eyebrow">
   <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3M12 14v3"/></svg>
   <?= $tr($repair?'Assistance administrateur':'Espace privé') ?>
  </div>
  <h1><?= $tr($title) ?></h1>
  <?php if (\CoproFinance\Installer::dockerLan()): ?>
   <p role="note"><strong><?= $tr('HTTP local') ?></strong> <?= $tr('· Connexion non chiffrée. Utilisez uniquement un réseau de confiance.') ?></p>
  <?php endif ?>
  <?php if ($login['screen']==='login' && $login['message']===''): ?>
   <p id="login-intro"><?= $tr('Accédez à l’espace de votre copropriété.') ?></p>
  <?php elseif ($forgot): ?>
   <p><?= $tr('Saisissez l’adresse e-mail de votre compte pour recevoir un lien de réinitialisation.') ?></p>
  <?php elseif ($redeem): ?>
   <p id="redeem-intro" hidden><?= $tr('Ce changement déconnectera vos autres appareils.') ?></p>
   <p role="alert" id="redeem-error" hidden></p>
   <noscript><?= $tr('Activez JavaScript, puis rouvrez le lien de votre e-mail.') ?></noscript>
  <?php endif ?>
  <?php if ($login['message'] !== ''): ?><p role="status"><?= $tr($login['message']) ?></p><?php endif ?>
  <?php if ($login['error'] !== ''): ?><p role="alert"><?= $tr($login['error']) ?></p><?php endif ?>
  <?php if ($connect): ?>
   <?php if ($login['screen']==='redirect'): ?>
    <p><?= $tr('Vérification de votre compte administrateur sur WordPress…') ?></p>
    <a class="btn button-confirm connect-login" id="repair-continue" rel="noreferrer" href="<?= $escape($login['location']) ?>"><?= $tr('Continuer avec WordPress') ?></a>
   <?php elseif ($repair): ?>
    <?php require __DIR__.'/wordpress-repair.php' ?>
   <?php elseif ($login['screen']==='oidc'): ?>
    <p><?= $tr('Utilisez le compte WordPress autorisé par votre résidence.') ?></p>
    <a class="btn button-confirm connect-login" href="/?action=oidcLogin"><?= $tr('Continuer avec WordPress') ?>
     <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
    </a>
    <details class="login-help"<?= $login['error']!==''?' open':'' ?>><summary><?= $tr('Besoin d’aide ?') ?></summary>
     <p><?= $tr('Votre mot de passe reste sur le site WordPress. Si l’accès est refusé, demandez à votre administrateur de vérifier le profil associé à votre compte.') ?></p>
     <p><?= $tr('Pour mettre à jour l’extension, remplacez le ZIP dans WordPress en gardant l’extension active.') ?></p>
     <?php if (empty($login['ready'])): ?><a class="repair-link" href="/?action=wordpressRepair"><?= $tr('Administrateur · Rétablir la liaison') ?></a><?php endif ?>
    </details>
    <?php if (!empty($login['ready'])): ?><a class="repair-link" href="/?action=wordpressRepair"><?= $tr('Administrateur · Rétablir la liaison') ?></a><?php endif ?>
   <?php endif ?>
  <?php elseif ($connected): ?>
   <a class="btn button-confirm connect-login" href="/"><?= $tr('Retour à mon espace') ?></a>
  <?php else: ?>
  <form method="post" id="login-form" action="/?action=<?= $escape($login['screen']) ?>"<?= $redeem?' hidden':'' ?>>
   <input type="hidden" name="nonce" value="<?= $escape($login['nonce']) ?>">
   <?php if (!$change && !$redeem): ?>
    <div>
     <label for="email"><?= $tr('Adresse e-mail') ?></label>
     <div class="login-field">
      <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="m3 6 9 7 9-7"/></svg>
      <input type="email" name="email" id="email" value="<?= $escape($login['email']) ?>" autocomplete="username" maxlength="254" autocapitalize="none" spellcheck="false" required>
     </div>
    </div>
   <?php endif ?>
   <?php foreach ($passwordFields as $name => [$label, $target]): $new = ($change || $redeem) && $name !== 'current'; ?>
    <div>
     <label for="<?= $name ?>"><?= $tr($label) ?></label>
     <div class="login-field">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="5"/><path d="M11.5 11.5 21 2m-5 5 3 3m-1-5 3 3"/></svg>
      <input type="password" id="<?= $name ?>" name="<?= $name ?>" required autocapitalize="none" spellcheck="false" autocorrect="off" autocomplete="<?= $new ? 'new-password' : 'current-password' ?>"
        <?= $new ? 'minlength="15" maxlength="128" aria-describedby="password-length"' : '' ?>>
      <button type="button" class="login-eye" aria-label="<?= $tr('Afficher '.$target) ?>" data-hide="<?= $tr('Masquer '.$target) ?>" aria-controls="<?= $name ?>" hidden>
       <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12Q12-4 22 12 12 28 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-line" d="M3 3l18 18"/></svg>
      </button>
     </div>
     <?php if ($new && $name === 'password'): ?><small id="password-length"><?= $tr('Entre 15 et 128 caractères.') ?></small><?php endif ?>
    </div>
   <?php endforeach ?>
   <button class="button-confirm" type="submit">
    <span><?= $tr($forgot ? 'Envoyer le lien' : (($change || $redeem) ? 'Enregistrer le mot de passe' : 'Se connecter')) ?></span>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
   </button>
  </form>
  <?php if ($change): ?>
   <form method="post" action="/?action=logout" id="logout-form">
    <input type="hidden" name="nonce" value="<?= $escape($login['nonce']) ?>">
    <button type="submit"><?= $tr('Se déconnecter') ?></button>
   </form>
  <?php elseif ($forgot || $redeem): ?>
   <a class="login-link" href="/"><?= $tr('Retour à la connexion') ?></a>
  <?php elseif (!empty($login['canRecover'])): ?>
   <a class="login-link" id="forgot-link" href="/?action=forgot"><?= $tr('Mot de passe oublié ?') ?></a>
  <?php else: ?>
   <details class="login-help">
    <summary><?= $tr('Mot de passe oublié ?') ?></summary>
    <p><?= $tr('Contactez l’administrateur de la résidence pour demander un nouveau mot de passe.') ?></p>
   </details>
  <?php endif ?>
  <?php endif ?>
 </div>
</main>
</body>
</html>
