<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="<?= \CoproFinance\I18n::code() ?>" <?= $brandAttrs ?><?= \CoproFinance\Installer::dockerLan()?' data-http-lan':'' ?> data-default-name="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['name']) ?>" data-default-residence="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['residence']) ?>">
<head>
<meta charset="utf-8">
<?= \CoproFinance\I18n::scripts(false,'portal') ?>
<script src="<?= \CoproFinance\WebAssets::url('theme.js') ?>"></script>
<?php if ($financeUser->admin): ?>
<meta name="copro-finance-version" content="<?= $brandEscape(require dirname(__DIR__).'/version.php') ?>">
<?php endif; ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $appName ?> · <?= $residence ?></title>
<?= \CoproFinance\WebAssets::favicon() ?>
<?= \CoproFinance\WebAssets::styles(
    'style','finance','compare','review','exercise','patrimoine','assembly',
    'documents','actions','task-labels','task-dashboard','task-carry','task-share','meeting',
    'document-intake','history','syndic','mcp','accounts','admin','branding',
    'contacts','language-settings'
) ?>
<?= \CoproFinance\WebAssets::module('app') ?>
</head>
<body>
<a href="#main" class="skip"><?= \CoproFinance\I18n::html('Aller au contenu') ?></a>
<aside id="rail">
<div class="brand">
<img src="<?= $appLogo ?>" width="42" height="42" alt="">
<div><strong><?= $wordmark ?></strong><small><?= $residence ?></small></div>
</div>
<nav id="nav" aria-label="<?= \CoproFinance\I18n::html('Menu principal') ?>"></nav><div id="account"></div>
</aside>
<div id="workspace">
<header>
<button id="menu" aria-label="<?= \CoproFinance\I18n::html('Menu') ?>" aria-controls="rail" aria-expanded="false"></button>
<img class="mobile-logo" src="<?= $appLogo ?>" width="30" height="30" alt="<?= $residence ?>">
<span id="crumb"></span><select id="year" aria-label="<?= \CoproFinance\I18n::html('Exercice actif') ?>"></select><button id="sync" aria-live="polite" type="button"><?= \CoproFinance\I18n::html('Connexion…') ?></button><div id="tools">
 <button id="theme-switch" type="button" aria-label="<?= \CoproFinance\I18n::html('Changer de thème') ?>" hidden>
  <svg aria-hidden="true" viewBox="0 0 24 24"><path class="moon" d="M19 16A9 9 0 0 1 8 4a9 9 0 1 0 11 12z"/>
  <g class="sun"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></g></svg>
 </button>
</div>
</header>
<div class="print-brand"><img src="<?= $appLogo ?>" width="36" height="36" alt=""><?= $appName ?> · <?= $residence ?></div>
<main id="main" tabindex="-1">
 <div class="portal-opening">
  <div class="opening-panel">
   <div class="opening-brand"><img src="<?= $appLogo ?>" alt="" width="44" height="44"><strong><?= $wordmark ?></strong></div>
   <svg class="opening-scene" viewBox="0 0 360 138" aria-hidden="true" focusable="false">
    <circle cx="238" cy="63" r="44" fill="var(--brand-light)"/>
    <path d="M0 126Q82 52 190 96T360 83V138H0" fill="currentColor" opacity=".12"/>
    <path d="M0 117Q146 146 260 107T360 114V138H0" fill="currentColor" opacity=".24"/>
    <g fill="#fff" opacity=".7"><path d="M50 54a9 9 0 0 1 11-8 13 13 0 0 1 25 3 6 6 0 0 1 8 5Zm215-10a7 7 0 0 1 7-6 10 10 0 0 1 19 2 6 6 0 0 1 7 4Z"/></g>
    <g fill="var(--brand-deep)"><rect x="248" y="75" width="31" height="47" rx="16"/><rect x="69" y="84" width="25" height="40" rx="13"/></g>
    <path d="M100 133V68l80-14v79Z" fill="#e1ede9"/>
    <path d="M148 133V35l81 11v87Z" fill="#fffaf0"/>
    <path d="m229 46 21 9v78h-21ZM148 35l-13 9v89h13Z" fill="#acd1c7"/>
    <g fill="var(--brand-deep)">
     <path d="M97 66l38-7v6l-38 7Zm36-24 15-10 82 11 23 10v6l-24-10-81-11-15 10Z"/>
     <path d="M109 78h17v16h-17zm0 28h17v18h-17zm48-53h14v16h-14zm24 3h14v13h-14zm24 3h14v10h-14zm-48 21h14v17h-14zm24 0h14v17h-14zm24 0h14v17h-14zm-48 29h14v17h-14zm24 0h14v24h-14zm24 0h14v17h-14Z"/>
    </g>
    <path d="M94 96h41m10-26h86m-86 29h86" fill="none" stroke="var(--brand-tone)" stroke-width="5"/>
    <path class="opening-windows" fill="var(--brand-light)" d="M157 53h14v16h-14zm48 27h14v17h-14zm-96 26h17v18h-17z"/>
    <path stroke="var(--brand-deep)" stroke-width="3" d="M81 120v14m182-17v17m-195-1h210"/>
    <path fill="currentColor" d="M47 135a11 11 0 0 1 17-9 13 13 0 0 1 23-3 10 10 0 0 1 16 12Zm183 0a13 13 0 0 1 21-10 20 20 0 0 1 35-2 11 11 0 0 1 18 12Z"/>
   </svg>
   <div class="opening-status" role="status">
    <h1><?= $residence ?></h1>
    <p><?= \CoproFinance\I18n::html('Ouverture de votre espace…') ?></p>
    <div class="opening-track" aria-hidden="true"></div>
   </div>
  </div>
  <div class="opening-delay"><?= \CoproFinance\I18n::html('Le chargement prend plus de temps que prévu.') ?> <a href=""><?= \CoproFinance\I18n::html('Réessayer') ?></a></div>
  <noscript><?= \CoproFinance\I18n::html('Activez JavaScript pour ouvrir le portail.') ?></noscript>
 </div>
</main>
</div>
<dialog id="dialog" aria-labelledby="modalTitle"></dialog>
<div id="notice" role="alert" hidden></div>
</body></html>
