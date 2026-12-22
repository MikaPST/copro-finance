<div align="center">
  <img src="public/assets/brand/copro.png" width="72" alt="">
  <h1>Copro Finance</h1>
  <p><strong>De la première facture au bilan présenté en assemblée générale.</strong></p>
  <p>Un portail libre en français pour le conseil syndical, les copropriétaires et le syndic.<br>
  À héberger sur votre serveur, avec ou sans WordPress.</p>
  <p><a href="https://github.com/MikaPST/copro-finance/releases/latest"><strong>Télécharger</strong></a> &nbsp;·&nbsp;
  <a href="#installer-copro-finance"><strong>Installer</strong></a> &nbsp;·&nbsp;
  <a href="docs/wiki/README.md"><strong>Ouvrir le wiki</strong></a> &nbsp;·&nbsp;
  <a href="docs/utilisation.md">Guide complet</a> &nbsp;·&nbsp;
  <a href="CHANGELOG.md">Nouveautés</a></p>
  <p>
    <a href="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml"><img alt="Tests des deux distributions" src="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml/badge.svg?branch=main"></a>
    <a href="https://github.com/MikaPST/copro-finance/releases/latest"><img alt="Version du portail" src="docs/badges/version.svg"></a>
    <a href="LICENSE"><img alt="Portail sous licence AGPL 3.0 uniquement" src="docs/badges/licence.svg"></a>
  </p>
  <p>
    <a href="docs/installation.md"><img alt="Portail PHP 8.5 en 64 bits" src="docs/badges/php.svg"></a>
    <a href="docs/stockage.md"><img alt="Stockage SQLite ou MariaDB" src="docs/badges/stockage.svg"></a>
    <a href="#docker"><img alt="Image Docker pour Linux amd64" src="docs/badges/docker.svg"></a>
    <a href="docs/installation.md#copro-finance-connect"><img alt="Extension facultative pour WordPress 6.4 et plus" src="docs/badges/wordpress.svg"></a>
  </p>
</div>

[![Tableau de bord avec le budget voté, les dépenses, leur répartition et l’électricité du parking](docs/captures/portail/vue-ensemble.png)](docs/captures/portail/vue-ensemble.png)

<p align="center"><em>Démonstration avec des données fictives. Toutes les captures peuvent être agrandies.</em></p>

## Où en sont les comptes ?

La résidence de démonstration a voté un budget de **58 800 €**. Les 32 factures enregistrées représentent **52 125 €**, soit **88,65 %** du budget. Peut-on parler de **6 675 €** d’économies ? Le conseil peut vérifier les factures manquantes, comparer les postes et demander une explication au syndic avant de conclure.

| [Retrouver une dépense](docs/captures/portail/depenses.png) | [Vérifier ses justificatifs](docs/captures/portail/documents.png) |
|:---|:---|
| [![Tickets de dépenses par poste](docs/captures/portail/depenses.png)](docs/captures/portail/depenses.png) | [![Bibliothèque de PDF et suivi des indicateurs](docs/captures/portail/documents.png)](docs/captures/portail/documents.png) |
| Chaque ticket réunit une date, un poste et un montant. Un lien ouvre la page de la pièce quand elle est disponible. | Déposez les PDF, relisez les propositions puis contrôlez l’exercice de destination avant d’enregistrer. |

<details>
<summary><strong>Explorer le budget, trois exercices comparés, la revue et les chantiers</strong></summary>

| [Budget par poste](docs/wiki/comptes.md) | [Évolution sur trois exercices](docs/wiki/comptes.md) |
|:---|:---|
| [![Montants prévus et consommés](docs/captures/portail/budgets.png)](docs/captures/portail/budgets.png) | [![Comparaison des budgets et des dépenses](docs/captures/portail/comparatifs.png)](docs/captures/portail/comparatifs.png) |
| **Quatre sujets de revue** | **Deux chantiers à suivre** |
| [![Questions et justificatifs attendus](docs/captures/portail/revue.png)](docs/captures/portail/revue.png) | [![Devis et factures par chantier](docs/captures/portail/travaux.png)](docs/captures/portail/travaux.png) |

</details>

## Du document à la décision

1. **Rassembler les pièces.** La lecture des PDF et la reconnaissance des scans en français se font dans le navigateur. Les alertes aident à retirer une page ou à masquer une zone avant de créer une copie collective.
2. **Contrôler les chiffres.** Budgets, dépenses et travaux restent distincts. Les comparatifs signalent les écarts de durée et de périmètre. Une donnée absente reste identifiable.
3. **Préparer le Conseil.** Ouvrez un sujet de revue, demandez une précision au syndic, préparez une réunion et suivez les décisions sur le tableau des actions. Contrats, travaux et économies peuvent être activés selon les besoins.
4. **Informer les copropriétaires.** Après validation, publiez les indicateurs, les graphiques et le bilan PDF. Les justificatifs restent privés jusqu’à un partage explicite. Modifier le brouillon ne change pas la publication en ligne.

> La lecture automatique peut se tromper, en particulier sur les scans dégradés, les signatures et les tableaux inhabituels. Vérifiez les montants et chaque page conservée. [Comment contrôler un import](docs/wiki/import-et-publication.md)

[![Suivi des actions du conseil syndical par statut et par étiquette](docs/captures/portail/actions.png)](docs/captures/portail/actions.png)

<details>
<summary><strong>Voir le portail sur téléphone et l’assistant de première installation</strong></summary>
<p align="center">
  <a href="docs/captures/portail/mobile.png"><img src="docs/captures/portail/mobile.png" width="23%" alt="Indicateurs sur téléphone"></a>
  &nbsp;
  <a href="docs/captures/portail/installation.png"><img src="docs/captures/portail/installation.png" width="73%" alt="Choix entre SQLite et MariaDB"></a>
</p>
</details>

## Installer Copro Finance

Retrouvez les [fichiers prêts à installer et leurs empreintes SHA-256](https://github.com/MikaPST/copro-finance/releases/latest). Choisissez l’archive de l’application adaptée à votre hébergement. Les archives « Source code » sont destinées au développement.

Deux distributions suivent **la même version**. Dans les fichiers de la livraison, remplacez `VERSION` par le numéro choisi. Le portail PHP est livré prêt à l’emploi, sans compilation. L’extension WordPress est facultative.

| | Installation classique | Docker |
|---|---|---|
| Version 1.3.0 | [Télécharger le ZIP classique](https://github.com/MikaPST/copro-finance/releases/download/v1.3.0/Copro-Finance-1.3.0.zip) | [Image Docker Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) |
| Prévoir | Hébergement PHP 8.5 64 bits, accès à un dossier privé et domaine HTTPS | Docker avec Compose v2 et conteneurs Linux |
| Pour démarrer | Décompresser, exposer uniquement `public/` et ouvrir l’assistant | Préparer les secrets et démarrer les services avec Compose |
| Guide | [Installer chez un hébergeur](docs/installation.md) | [Installer avec Docker](docs/docker.md) |

**SQLite** est proposé par défaut sur un serveur unique avec disque local. Pour des saisies simultanées fréquentes, choisissez **MariaDB**. Le [guide de stockage](docs/stockage.md) détaille les prérequis.

### Installation classique

1. Extrayez le ZIP dans un dossier privé. Faites pointer le domaine uniquement sur le sous-dossier `public/`. Vérifiez les [extensions PHP requises](docs/installation.md).
2. Générez le code privé avec `php bin/install.php prepare`. Sans terminal, suivez la [procédure par gestionnaire de fichiers](docs/installation.md#obtenir-le-code-dinstallation).
3. Ouvrez le domaine HTTPS. L’assistant vous guide jusqu’au premier compte. Vous pouvez choisir des comptes locaux ou relier un site WordPress via [Copro Finance Connect](docs/installation.md#copro-finance-connect).

### Docker

L’[image officielle Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) contient le portail et PHP. Prévoyez Docker, Compose v2 et `curl`. Pour une première installation, choisissez **une seule** des deux options, puis lancez le portail. Pour une installation existante, passez directement au [guide de mise à jour](docs/docker.md#mise-à-jour-de-limage).

| Stockage | Fichiers Docker Compose | Modèle à copier dans `.env` |
|---|---|---|
| SQLite · recommandé pour démarrer | [compose.yaml](https://github.com/MikaPST/copro-finance/blob/main/compose.yaml) | [.env.example](https://github.com/MikaPST/copro-finance/blob/main/.env.example) |
| MariaDB · saisies simultanées fréquentes | [compose.yaml](https://github.com/MikaPST/copro-finance/blob/main/compose.yaml) et [compose.mariadb.yaml](https://github.com/MikaPST/copro-finance/blob/main/compose.mariadb.yaml) | [.env.mariadb.example](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example) |

#### Option A · SQLite

```sh
mkdir -m 700 copro-finance && cd copro-finance &&
base=https://raw.githubusercontent.com/MikaPST/copro-finance/v1.3.0 &&
curl -fsSLo compose.yaml "$base/compose.yaml" &&
curl -fsSLo .env.example "$base/.env.example" &&
cp .env.example .env
```

<details>
<summary><strong>Option B · MariaDB avec base et compte dédiés</strong></summary>

```sh
mkdir -m 700 copro-finance && cd copro-finance &&
base=https://raw.githubusercontent.com/MikaPST/copro-finance/v1.3.0 &&
curl -fsSLo compose.yaml "$base/compose.yaml" &&
curl -fsSLo compose.mariadb.yaml "$base/compose.mariadb.yaml" &&
curl -fsSLo .env.mariadb.example "$base/.env.mariadb.example" &&
cp .env.mariadb.example .env
```

Le fichier `.env` sélectionne les deux fichiers Compose. Vous pouvez ajuster `COPRO_FINANCE_DB_NAME` et `COPRO_FINANCE_DB_USER` **avant le premier démarrage**. Le portail joint le service privé `db`. L’image génère les deux mots de passe dans des fichiers distincts. Seul MariaDB reçoit celui du compte administrateur.

</details>

#### Lancer le portail

Exécutez ce bloc après avoir terminé l’option A ou B, dans le dossier `copro-finance` qui contient votre `.env`. Ces commandes utilisent le dossier privé `var/` par défaut. Pour WordPress ou pour un accès distant, [configurez HTTPS](docs/docker.md#ouvrir-le-portail-en-https) avant de valider l’assistant.

```sh
(
  set -eu
  test -s .env
  docker pull ghcr.io/mikapst/copro-finance:1.3.0
  mkdir -m 700 var
  docker compose config --quiet
  moteur=sqlite
  if docker compose config --services | grep -qx db; then moteur=mariadb; fi
  docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" \
    -e COPRO_FINANCE_SECRETS_DIR=/secrets ghcr.io/mikapst/copro-finance:1.3.0 \
    php docker/prepare.php "$moteur"
  docker compose up -d --wait
  docker compose exec -T web php docker/smoke.php
)
```

Ouvrez [le portail sur la machine hôte](http://127.0.0.1:8080/). Le code de première installation se trouve dans `var/docker-sqlite/installation` ou `var/docker-mariadb/installation`. Gardez `.env` et `var/` privés. Pour redémarrer, utilisez simplement `docker compose up -d --wait`.

[Guide Docker](docs/docker.md) · [Image hors ligne](https://github.com/MikaPST/copro-finance/releases/download/v1.3.0/Copro-Finance-Image-Linux-amd64-1.3.0.tar.gz) · [Configurer les mises à jour](docs/wiki/maintenance.md#mettre-à-jour-une-installation)

## Une place pour chaque membre

| Profil | Ce qu’il peut faire |
|---|---|
| Administrateur | Configurer les accès et les modules, gérer les exercices et publier les comptes. |
| Conseil syndical | Examiner les pièces, corriger les propositions et préparer la revue des comptes. |
| Copropriétaire | Consulter la dernière publication et les documents autorisés en lecture seule. |
| Syndic | Répondre aux questions transmises dans son espace dédié. |

La résidence peut personnaliser le nom, le logo et les couleurs. Vous utilisez déjà WordPress ? L’[extension facultative Copro Finance Connect 1.4.0](https://github.com/MikaPST/copro-finance/releases/download/v1.3.0/copro-finance-connect.zip) permet de [relier les comptes au portail](docs/wiki/acces.md) via OpenID Connect.

## Et si le conseil utilise un assistant IA ?

Le [serveur MCP](docs/wiki/assistants.md) est facultatif. Pour un même membre, l’administrateur peut autoriser **la lecture des compteurs de contrats**, demander **une validation des actions proposées** et permettre **l’ajout direct de questions privées** dans un brouillon. Chacune des huit fonctionnalités peut aussi rester désactivée. Les indicateurs et les PDF ont leurs propres autorisations.

<details>
<summary><strong>Voir un exemple de délégation pendant sept jours</strong></summary>
<p align="center"><a href="docs/captures/portail/mcp.png"><img src="docs/captures/portail/mcp.png" width="520" alt="Droits distincts par fonctionnalité pour un compte fictif du conseil"></a></p>
</details>

Un assistant autorisé à lire un PDF peut en recevoir **l’intégralité**. Sélectionnez uniquement les pièces nécessaires. L’envoi des questions au syndic, la revue finale et la publication restent entre les mains des personnes habilitées.

## Pour aller plus loin

- **Conseil syndical** · [Premiers pas](docs/wiki/demarrer.md) · [Import et publication](docs/wiki/import-et-publication.md) · [Questions fréquentes](docs/wiki/questions.md)
- **Administration** · [Exploitation et sauvegardes](docs/exploitation.md) · [Sécurité](docs/securite.md) · [Modèles d’import](docs/import-annuel.md)
- **Développement** · [Contribuer](CONTRIBUTING.md) · [API](docs/api.md) · [Modèle de données](docs/modele.md) · [Signaler un problème de sécurité](SECURITY.md)
- **Vie du projet** · [Notes de la version 1.3.0](docs/releases/1.3.0.md) · [Tests et distributions](https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml) · [Signaler une anomalie avec un exemple fictif](https://github.com/MikaPST/copro-finance/issues)

Le portail est sous [GNU AGPL version 3](LICENSE). L’extension WordPress est sous [GNU GPL version 2 ou ultérieure](wordpress-integration/copro-finance-connect/LICENSE.txt). Consultez les [crédits et licences des composants](NOTICE.md).
