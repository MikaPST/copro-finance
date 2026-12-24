# Contribuer à Copro Finance

Merci de proposer un exemple court avec une résidence fictive, la version utilisée et le résultat attendu. Pour une anomalie de confidentialité ou d’accès, suivez le [canal privé](SECURITY.md).

## Préparer une modification

- Utilisez une copie de travail et une base éphémère. Gardez configurations, comptes, pièces et archives de résidences hors du dépôt.
- Rédigez les libellés et la documentation en français. Préservez le clavier, les thèmes clair et sombre, le mobile et le mode lecture seule.
- Pour chaque modification de calcul, ajoutez des exemples au centime, un cas nul et un cas sans donnée. Pour chaque évolution de schéma, couvrez SQLite et MariaDB.
- Vérifiez les droits sur le serveur et le contenu des publications et des exports. Les tests de lecture PDF utilisent des pièces synthétiques.

## Vérifier les changements

Depuis la racine des **sources** avec PHP 8.5, ses [extensions](docs/installation.md) et Node.js 24, exécutez les contrôles utiles à votre modification.

```sh
php tests/suite.php
node tests/syndic-tables.mjs
node tests/pdf-signature.mjs
node tests/document-batches.mjs
node tests/docs.mjs
```

Pour les vues, prévoyez un navigateur récent et vérifiez les deux thèmes, le clavier et un écran de 360 pixels. Travaillez exclusivement avec une résidence fictive. Pour le serveur MCP, combinez plusieurs modes sur un même compte et vérifiez les refus depuis les outils du client.

Examinez les captures avant de les inclure dans une contribution. Ajoutez un résumé des contrôles exécutés et de leurs limites. Pour préparer les distributions, partez d’une copie propre des sources dans un répertoire neuf et utilisez `php bin/package.php` puis `php tests/package.php`. Les ZIP et les empreintes SHA-256 sont créés dans `dist/`.

Lors d’un changement de version, régénérez les badges du README avec `node tests/docs.mjs --badges`. Vérifiez le résultat avec `node tests/docs.mjs` et les règles de migration avec `php tests/compatibility.php`.

Pour le lecteur PDF, exécutez aussi `node tests/document-batches.mjs` et `node tests/redaction-memory.mjs`. Avec Google Chrome, Playwright et pdf-lib disponibles, `node tests/collective-pdf.cjs` vérifie le masquage et `node tests/collective-optimisation.cjs` simule un document dense de 139 pages. Ces tests créent leurs PDF fictifs en mémoire.

Consultez la [recette détaillée](docs/recette.md), les [licences](NOTICE.md) et les [notes de version](CHANGELOG.md).
