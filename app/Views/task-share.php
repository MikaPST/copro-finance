<!doctype html>
<html lang="<?= \CoproFinance\I18n::code() ?>">
<head>
<meta charset="utf-8">
<?= \CoproFinance\I18n::scripts(false,'shared') ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= \CoproFinance\I18n::html('Suivi des actions · Lecture seule') ?></title>
<?= \CoproFinance\WebAssets::favicon() ?>
<?= \CoproFinance\WebAssets::styles(
    'style','task-labels','task-share'
) ?>
<?= \CoproFinance\WebAssets::module('task-public') ?>
</head>
<body class="task-guest"><main id="shared-board" aria-live="polite"><?= \CoproFinance\I18n::html('Ouverture du tableau…') ?></main></body>
</html>
