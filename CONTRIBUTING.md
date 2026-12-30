# Contribuer à Copro Finance

Merci de proposer un exemple court avec une résidence fictive, la version utilisée et le résultat attendu. Pour une anomalie de confidentialité ou d’accès, suivez le [canal privé](SECURITY.md).

## Préparer une modification

- Utilisez une copie de travail et une base éphémère. Gardez configurations, comptes, pièces et archives de résidences hors du dépôt.
- Maintenez ensemble le [README anglais](README.md) et le [README français](docs/README.fr.md). Gardez les commandes et les variables identiques. Pour chaque fonctionnalité ou changement de procédure, actualisez les pages concernées du [wiki anglais](docs/wiki/README.md) et du [wiki français](docs/wiki/README.fr.md) dans le même changement. Conservez les liens existants et le sélecteur de langue en tête de chaque page. Déclarez les nouvelles paires dans `tests/docs.mjs` et leurs fichiers dans `bin/package.php`. Les notices techniques détaillées restent en français.
- Préservez le clavier, les thèmes clair et sombre, le mobile et le mode lecture seule.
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

Examinez les captures avant de les inclure dans une contribution. Ajoutez un résumé des contrôles exécutés et de leurs limites.

## Préparer une release

Avant le commit et le tag, lancez `node tests/docs.mjs --prepare-release` à la racine des sources. La commande actualise les badges et l’empreinte SHA-256 du script Linux dans les deux README. L’ancienne option `--badges` reste disponible. Conservez `bin/install-linux.sh` en UTF-8 sans BOM avec des fins de ligne LF. Relisez le script et incluez les deux README dans le même commit.

Vérifiez la documentation avec `node tests/docs.mjs` et les migrations avec `php tests/compatibility.php`. GitHub Actions contrôle l’empreinte indépendamment et refuse tout décalage.

Dans une copie propre, `php bin/package.php` synchronise aussi l’empreinte avant de créer les ZIP et leurs sommes de contrôle dans `dist/`. Utilisez `--frozen-readme` pour refuser toute correction, comme en CI. Terminez par `php tests/package.php`.

Pour le lecteur PDF, exécutez aussi `node tests/document-batches.mjs` et `node tests/redaction-memory.mjs`. Avec Google Chrome, Playwright et pdf-lib disponibles, `node tests/collective-pdf.cjs` vérifie le masquage et `node tests/collective-optimisation.cjs` simule un document dense de 139 pages. Ces tests créent leurs PDF fictifs en mémoire.

Consultez la [recette détaillée](docs/recette.md), les [licences](NOTICE.md) et les [notes de version](CHANGELOG.md).
