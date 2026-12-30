<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="<?= \CoproFinance\I18n::code() ?>" <?= $brandAttrs ?> data-theme="auto">
<head>
<meta charset="utf-8">
<?= \CoproFinance\I18n::scripts(false,'portal') ?>
<script src="<?= \CoproFinance\WebAssets::url('theme.js') ?>"></script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= \CoproFinance\I18n::html('Espace syndic') ?> · <?= $appName ?></title>
<?= \CoproFinance\WebAssets::favicon() ?>
<?= \CoproFinance\WebAssets::styles(
    'style','syndic','branding','patrimoine','contacts','language-settings'
) ?>
<?= \CoproFinance\WebAssets::module('syndic') ?>
</head>
<body class="syndic-portal">
<a href="#main" class="skip"><?= \CoproFinance\I18n::html('Aller aux questions') ?></a>
<div class="syndic-banner">
 <div class="syndic-width">
  <div class="brand"><img src="<?= $appLogo ?>" width="42" height="42" alt="">
   <div><strong><?= $wordmark ?></strong><small><?= $residence ?></small></div>
  </div>
  <div class="syndic-header-actions">
   <button id="syndic-theme" type="button" aria-pressed="false"><?= \CoproFinance\I18n::html('Mode sombre') ?></button>
   <div id="syndic-account"></div>
  </div>
 </div>
</div>
<main id="main" class="syndic-width" tabindex="-1">
 <nav class="ct-navigation" aria-label="<?= \CoproFinance\I18n::html('Espace syndic') ?>">
  <a href="#questions"><?= \CoproFinance\I18n::html('Questions du conseil') ?></a>
  <a href="#contacts"><?= \CoproFinance\I18n::html('Contacts partagés') ?></a>
 </nav>
 <div id="syndic-questions">
 <div class="row sx-intro">
  <div><div class="eyebrow"><?= \CoproFinance\I18n::html('Espace syndic') ?></div>
   <h1><?= \CoproFinance\I18n::html('Questions du conseil syndical') ?></h1>
   <p><?= \CoproFinance\I18n::html('Retrouvez les questions qui vous sont adressées et répondez au conseil.') ?></p>
  </div>
  <button type="button" id="syndic-refresh"><?= \CoproFinance\I18n::html('Actualiser') ?></button>
 </div>
 <div id="syndic-inbox" aria-busy="true"><?= \CoproFinance\I18n::html('Chargement des questions…') ?></div>
 </div>
 <div id="syndic-contacts" hidden></div>
</main>
<dialog id="dialog" aria-labelledby="modalTitle"></dialog>
<div id="notice" role="status" hidden></div>
</body></html>
