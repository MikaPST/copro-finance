<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="fr" <?= $brandAttrs ?><?= \CoproFinance\Installer::dockerLan()?' data-http-lan':'' ?> data-default-name="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['name']) ?>" data-default-residence="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['residence']) ?>">
<head>
<meta charset="utf-8">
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
    'contacts'
) ?>
<?= \CoproFinance\WebAssets::module('app') ?>
</head>
<body>
<a href="#main" class="skip">Aller au contenu</a>
<aside id="rail">
<div class="brand">
<img src="<?= $appLogo ?>" width="42" height="42" alt="">
<div><strong><?= $wordmark ?></strong><small><?= $residence ?></small></div>
</div>
<nav id="nav" aria-label="Menu principal"></nav><div id="account"></div>
</aside>
<div id="workspace">
<header>
<button id="menu" aria-label="Menu" aria-controls="rail" aria-expanded="false"></button>
<img class="mobile-logo" src="<?= $appLogo ?>" width="30" height="30" alt="<?= $residence ?>">
<span id="crumb"></span><select id="year" aria-label="Exercice actif"></select><button id="sync" aria-live="polite" type="button">Connexion…</button><div id="tools"></div>
</header>
<div class="print-brand"><img src="<?= $appLogo ?>" width="36" height="36" alt=""><?= $appName ?> · <?= $residence ?></div>
<main id="main" tabindex="-1"><h1>Ouverture du dossier…</h1></main>
</div>
<dialog id="dialog" aria-labelledby="modalTitle"></dialog>
<div id="notice" role="alert" hidden></div>
</body></html>
