<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="fr" <?= $brandAttrs ?> data-default-name="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['name']) ?>" data-default-residence="<?= $brandEscape(\CoproFinance\Branding::DEFAULTS['residence']) ?>">
<head>
<meta charset="utf-8">
<?php if ($financeUser->admin): ?>
<meta name="copro-finance-version" content="<?= $brandEscape(require dirname(__DIR__).'/version.php') ?>">
<?php endif; ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $appName ?> · <?= $residence ?></title>
<link rel="stylesheet" href="/assets/style.css">
<link rel="stylesheet" href="/assets/finance.css">
<link rel="stylesheet" href="/assets/compare.css">
<link rel="stylesheet" href="/assets/review.css">
<link rel="stylesheet" href="/assets/exercise.css">
<link rel="stylesheet" href="/assets/patrimoine.css">
<link rel="stylesheet" href="/assets/assembly.css">
<link rel="stylesheet" href="/assets/documents.css">
<link rel="stylesheet" href="/assets/actions.css">
<link rel="stylesheet" href="/assets/task-labels.css">
<link rel="stylesheet" href="/assets/task-dashboard.css">
<link rel="stylesheet" href="/assets/task-carry.css">
<link rel="stylesheet" href="/assets/task-share.css">
<link rel="stylesheet" href="/assets/meeting.css">
<link rel="stylesheet" href="/assets/document-intake.css">
<link rel="stylesheet" href="/assets/history.css">
<link rel="stylesheet" href="/assets/syndic.css">
<link rel="stylesheet" href="/assets/mcp.css">
<link rel="stylesheet" href="/assets/accounts.css">
<link rel="stylesheet" href="/assets/admin.css">
<link rel="stylesheet" href="/assets/branding.css">
<link rel="stylesheet" href="/assets/contacts.css">
<script type="module" src="/assets/app.js"></script>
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
