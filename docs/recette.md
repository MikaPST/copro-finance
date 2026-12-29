# Vérifier une distribution de Copro Finance

[Contribuer](../CONTRIBUTING.md) · [Installer](installation.md) · [Déploiement Docker](docker.md)

Utilisez un dossier neuf, des comptes fictifs, un stockage jetable et des documents de démonstration. Ne branchez aucun environnement de production aux essais. Les commandes de test s’exécutent à la racine des sources de développement. Les ZIP à installer ne contiennent pas le dossier de tests.

## Contrôles automatisés

Pour préparer une nouvelle version, [actualisez les badges et le SHA-256 du script Linux](../CONTRIBUTING.md#préparer-une-release) avant de figer les sources. La recette ci-dessous vérifie le README sans le réécrire.

Avec PHP 8.5 64 bits, les [extensions nécessaires](installation.md), Python 3, Node.js 24 et Docker Compose disponibles, lancez les tests sur une copie de travail vierge. Ces commandes sont prévues pour un terminal Linux.

```sh
set -eu
mkdir -p .tools
php tests/suite.php
php tests/lifecycle.php
php tests/syndic.php
php tests/task-report.php
php tests/action-photos-docker.php
php tests/installation-recovery.php
php tests/wordpress-recovery.php
php tests/connect-plugin.php
php tests/oidc-client.php
php tests/oidc-access.php
for test in tests/*.mjs; do node "$test"; done
php bin/package.php --frozen-readme
php tests/package.php
php tests/updates.php
version="$(php -r 'echo require "app/version.php";')"
python3 tests/compose.py "dist/Copro-Finance-$version.zip"
```

Le [workflow de validation](https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml) vérifie aussi le contenu du dépôt et les empreintes des deux ZIP. Sur Linux amd64, il construit une image, l’exporte et la recharge. Il installe ensuite le portail avec SQLite et MariaDB avec la référence du registre et celle de l’image hors ligne.

## Vérifications manuelles

| Parcours | Résultat attendu |
|---|---|
| Première visite | Installation sans exercice ni compte préchargé. Un code expiré ou incorrect est refusé. |
| Dépenses | Une facture de 60 € et un avoir de 6 € donnent 54 € de charges. Un montant de travaux reste hors du total courant. |
| Import | Contrôler période, totaux et page justificative. Une colonne ambiguë ou un total incohérent déclenche une alerte. |
| Masquage | Vérifier une page, fermer et reprendre avec le PDF d’origine. Contrôler la copie obtenue, y compris les pages écartées. |
| Publication | Un copropriétaire ne consulte que les éléments publiés et les pièces explicitement partagées. Rouvrir un brouillon ne modifie pas le bilan déjà en ligne. |
| WordPress | Utiliser un site HTTPS de démonstration. Contrôler le rôle par défaut, le blocage individuel et le retrait des droits. Vérifier la mise à jour sans désinstallation. |
| Administration | Vérifier le numéro de version et le lien GitHub sur ordinateur et mobile. Contrôler les thèmes clair et sombre et la navigation au clavier. |
| Sauvegarde | Restaurer dans un nouveau dossier et comparer exercices, totaux et justificatifs. Conserver les clés séparément. |

## Vérifier les accès aux assistants IA

Sur un compte de test, autorisez les contrats en lecture seule, les actions en proposition et les questions en direct. Laissez les travaux désactivés. Avec `lire_synthese`, vérifiez l’absence de texte libre et de montants. Vérifiez la validation des actions, l’ajout de la question sans envoi et le refus des travaux. Recommencez sur un exercice publié et vérifiez que seule la lecture reste disponible.

Simulez les ajouts avec `verifier_ajout`. Vérifiez les doublons, les conflits de révision et le rejet d’une pièce remplacée. Confirmez que les anciens accès ne donnent aucun droit sur une rubrique supplémentaire.

### Contrôler un lot de dépenses

1. Sur un brouillon vide couvrant mars 2041, autorisez les indicateurs, un PDF fictif de trois pages et les propositions de dépenses. Reprenez [les quatre lignes de l’exemple](api.md#ajouter-des-dépenses-ou-des-budgets). Vérifiez la présence d’une page, d’un compte et d’un couple fournisseur et référence distinct pour chaque ligne.
2. Simulez sans `revisionAttendue`. Vérifiez `nombre` à 4, `totalCentimes` à 42 000, `impactChargesCentimes` à 12 000, `provisionsCentimes` à 30 000 et `pairesTransfert` à 1. Le brouillon et les propositions restent vides.
3. Vérifiez le refus du lot sans révision à la création ou avec une révision périmée. Testez aussi le refus d’une provision nulle, d’une estimation créditrice positive, d’un compte commençant par 671 sur une régularisation et d’une paire incomplète ou déséquilibrée.
4. Refaites la simulation du lot correct et transmettez sa révision. Contrôlez les quatre lignes et les pages avant acceptation, puis les 120 € de charges et les 300 € de provisions dans **Dépenses**. Avec `lire_mois`, vérifiez les 120 € du parking avant réaffectation, les −24 € de part garages et les 96 € nets. Vérifiez le refus de réutiliser le même groupe pour une autre paire dans cet exercice.
5. Recommencez en écriture directe sur un autre brouillon fictif. Vérifiez aussi qu’un lot limité à une facture et un avoir reste accepté sans compte ni révision. Révoquez les accès de démonstration après l’essai.

## Avant la mise en service

Vérifiez sur l’hébergement cible le certificat HTTPS, la confidentialité du stockage, les règles de cache, les envois de courriels et le retour arrière. Une exécution réussie sur données fictives ne valide pas les comptes de votre résidence. Consultez le [guide d’exploitation](exploitation.md) et les [contrôles de sécurité](securite.md).
