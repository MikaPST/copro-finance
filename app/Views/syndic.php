<?php require __DIR__.'/brand.php'; ?>
<!doctype html>
<html lang="fr" <?= $brandAttrs ?> data-theme="auto">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Espace syndic · <?= $appName ?></title>
<link rel="stylesheet" href="/assets/style.css">
<link rel="stylesheet" href="/assets/syndic.css">
<link rel="stylesheet" href="/assets/branding.css">
<script type="module" src="/assets/syndic.js"></script>
</head>
<body class="syndic-portal">
<a href="#main" class="skip">Aller aux questions</a>
<div class="syndic-banner">
 <div class="syndic-width">
  <div class="brand"><img src="<?= $appLogo ?>" width="42" height="42" alt="">
   <div><strong><?= $wordmark ?></strong><small><?= $residence ?></small></div>
  </div>
  <div class="syndic-header-actions">
   <button id="syndic-theme" type="button" aria-pressed="false">Mode sombre</button>
   <div id="syndic-account"></div>
  </div>
 </div>
</div>
<main id="main" class="syndic-width" tabindex="-1">
 <div class="row sx-intro">
  <div><div class="eyebrow">Espace syndic</div>
   <h1>Questions du conseil syndical</h1>
   <p>Retrouvez les questions qui vous sont adressées et répondez au conseil.</p>
  </div>
  <button type="button" id="syndic-refresh">Actualiser</button>
 </div>
 <div id="syndic-inbox" aria-busy="true">Chargement des questions…</div>
</main>
<dialog id="dialog" aria-labelledby="modalTitle"></dialog>
<div id="notice" role="status" hidden></div>
</body></html>
