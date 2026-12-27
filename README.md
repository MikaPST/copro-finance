<div align="center">
  <img src="public/assets/brand/copro.png" width="72" alt="">
  <h1>Copro Finance</h1>
  <p><strong>De la première facture au bilan présenté en assemblée générale.</strong></p>
  <p>Un portail libre en français pour le conseil syndical, les copropriétaires et le syndic.<br>
  À héberger sur votre serveur, avec ou sans WordPress.</p>
  <p><a href="https://github.com/MikaPST/copro-finance/releases/latest"><strong>Télécharger</strong></a> &nbsp;·&nbsp;
  <a href="#installer-copro-finance"><strong>Installer</strong></a> &nbsp;·&nbsp;
  <a href="#mettre-à-jour-une-installation-classique">Mettre à jour</a> &nbsp;·&nbsp;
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

Pour une **première installation**, les commandes ci-dessous choisissent la dernière version stable. Le portail PHP est prêt à l’emploi. L’extension WordPress est facultative.

| | Installation classique | Docker |
|---|---|---|
| Distribution | [Choisir le ZIP du portail](https://github.com/MikaPST/copro-finance/releases/latest) | [Image Docker Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) |
| Prévoir | PHP 8.5 64 bits, un dossier privé et un domaine HTTPS | Docker Linux amd64, Compose v2 recommandé |
| Pour démarrer | [Commande Linux ou installation manuelle](#installation-classique) | [Docker Compose ou docker run](#docker) |
| Guide | [Installer chez un hébergeur](docs/installation.md) | [Installer avec Docker](docs/docker.md) |

**SQLite suffit pour les deux installations** sur un serveur unique avec disque local. **MariaDB est facultative** et convient aux saisies simultanées fréquentes. [Comparer les deux modes de stockage](docs/stockage.md)

> **Accès WordPress** · Le compte qui crée puis confirme une nouvelle liaison avec Connect 1.6.0 devient administrateur principal. Les autres administrateurs WordPress sont sans accès par défaut. Une fois [le titulaire désigné](docs/wiki/acces.md#administrateur-principal), il peut [attribuer un profil individuel](docs/wiki/acces.md#attribuer-un-profil-individuel) comme Conseil syndical directement dans le portail. La délégation d’administration reste protégée par une preuve d’hébergement.

> **Déjà en 1.3.x ?** Le carnet nécessite la migration 021. Sauvegardez vos données et suivez la [mise à niveau du portail](docs/wiki/maintenance.md#mettre-à-jour-une-installation) ou la [procédure Docker](docs/docker.md#mise-à-jour-de-limage). Avec WordPress, remplacez l’extension en place par Connect 1.6.0 en la gardant active.

### Installation classique

#### Une commande depuis le dossier public du domaine

**Première installation sous Linux** · Connectez-vous en SSH avec le compte du site et placez-vous dans la racine web du domaine HTTPS dédié au portail. Utilisez Bash, [PHP 8.5 en 64 bits et ses extensions](docs/installation.md), `curl`, `sha256sum` et `unzip`.

**Le dossier peut déjà contenir des fichiers.** L’installateur laisse en place les réglages de l’hébergeur, y compris `.htaccess`, `.user.ini`, `.well-known/` et `robots.txt`. Seuls les chemins `index.php` et `assets` doivent être libres. S’ils existent, même sous forme de liens, l’installation s’arrête sans les remplacer.

L’hébergeur doit autoriser les liens symboliques et l’accès de PHP au répertoire personnel `$HOME` hors des sites web. Si ce n’est pas le cas, utilisez [l’installation avec une racine web configurable](#avec-une-racine-web-configurable).

```bash
(f=$(mktemp) && trap 'rm -f -- "$f"' EXIT && curl -qfsSLo "$f" https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh && echo "907dbf113ebb03226a739dd33faab5f2fecf9443bc11006d5cbafd956bc2fa80  $f" | sha256sum -c - && bash "$f")
```

La commande vérifie l’empreinte du [script d’installation](https://github.com/MikaPST/copro-finance/blob/main/bin/install-linux.sh), télécharge le dernier ZIP stable et contrôle son empreinte avant extraction. Elle supprime ensuite le script temporaire, le ZIP et le fichier d’empreinte.

1. **Conservez le chemin privé** affiché dans le terminal. Ce dossier sous `$HOME` contient l’application, sa configuration et son stockage. La commande crée des liens vers `public/index.php` et `public/assets/`. Elle ajoute aussi les liens vers `.htaccess` et `robots.txt` si ces fichiers sont absents.
2. **Ouvrez directement votre domaine en HTTPS** et saisissez le code privé affiché dans le terminal. Choisissez SQLite ou MariaDB, puis des comptes locaux ou [WordPress](docs/installation.md#copro-finance-connect).

Si l’hébergeur fournit un `.htaccess`, les [règles du portail](public/.htaccess) ne sont pas ajoutées automatiquement. Vérifiez en particulier que le cache de pages est désactivé sur ce domaine. Si la page d’accueil de l’hébergeur s’affiche encore, ouvrez `/index.php`.

> **Portail déjà installé ?** Conservez le dossier privé et suivez le [guide de mise à jour](docs/wiki/maintenance.md#mettre-à-jour-une-installation).

#### Avec une racine web configurable

<details>
<summary><strong>Installer dans un dossier privé et faire pointer le domaine sur public/</strong></summary>

Depuis un dossier privé hors de la racine web, utilisez le compte système du site et les mêmes prérequis PHP. Cette variante fonctionne sans liens symboliques.

Le bloc crée un dossier `copro-finance` et s’arrête si ce dossier existe déjà. Il vérifie l’empreinte SHA-256 du ZIP avant extraction, affiche le **code d’installation** et supprime le ZIP et son fichier d’empreinte à la sortie.

```bash
(
  set -e
  base=https://github.com/MikaPST/copro-finance/releases
  url=$(curl -fsSL -o /dev/null -w '%{url_effective}' "$base/latest")
  tag=${url##*/}
  [[ $tag =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Version introuvable" >&2; exit 1; }
  zip="Copro-Finance-${tag#v}.zip"
  umask 077
  mkdir copro-finance
  cd ./copro-finance
  trap 'rm -f -- "$zip" "$zip.sha256"' EXIT
  curl -fsSLO "$base/download/$tag/$zip"
  curl -fsSLO "$base/download/$tag/$zip.sha256"
  sha256sum --check --strict "$zip.sha256"
  unzip -q "$zip"
  php bin/install.php prepare
)
```

**Sans terminal**, téléchargez [le ZIP du portail](https://github.com/MikaPST/copro-finance/releases/latest) nommé `Copro-Finance-<version>.zip`, vérifiez son empreinte et extrayez-le dans un dossier privé. Suivez la [procédure par gestionnaire de fichiers](docs/installation.md#obtenir-le-code-dinstallation) pour créer le code.

**Pour terminer**, faites pointer le domaine HTTPS uniquement vers `copro-finance/public/`. Ouvrez le portail et saisissez le code privé dans l’assistant. Il se trouve aussi dans `config/installation.key`. Choisissez ensuite des comptes locaux ou [reliez votre site WordPress](docs/installation.md#copro-finance-connect).

</details>

#### Mettre à jour une installation classique

| Depuis | Quand l’utiliser |
|---|---|
| [Administration](#depuis-le-portail) | Vous êtes administrateur du portail et la version proposée est compatible. |
| [Terminal SSH](#depuis-un-terminal-ssh) | Vous préférez la ligne de commande ou votre bouton ne propose pas encore le changement de série. |
| [Migration des tables](#si-la-version-demande-une-migration-des-tables) | Les notes de version demandent une évolution de la base SQLite ou MariaDB. |

Avec Docker, suivez le [guide de mise à jour de l’image](docs/docker.md#mise-à-jour-de-limage).

##### Depuis le portail

**Aucune tâche planifiée à configurer.** Sur une installation classique issue du ZIP, seuls les administrateurs voient la version proposée et peuvent l’installer. Un correctif s’installe en un clic. Le passage à une série plus récente de la même version majeure demande une confirmation. PHP doit pouvoir écrire dans le dossier du logiciel et le stockage privé.

**Recherche automatique.** La première visite d’un membre connecté, y compris un copropriétaire ou le syndic, déclenche la recherche de la dernière version stable sur GitHub. Le serveur partage le résultat pendant 24 h. En cas d’échec, la prochaine visite peut relancer la recherche après 15 minutes.

**Recherche manuelle.** Dans **Administration → Maintenance**, chaque clic sur **Vérifier maintenant** interroge GitHub. Vous pouvez recommencer dès la fin de la requête, même si le contrôle automatique vient de passer. La vérification seule ne lance aucune installation.

1. Une notification signale la nouvelle version aux administrateurs. Ouvrez **Administration → Maintenance → Mises à jour**. Pour relancer la recherche manuellement, choisissez **Vérifier maintenant**.
2. Lisez les notes et cliquez sur **Mettre à jour vers…**. Pour un changement de série, vérifiez les deux versions et confirmez. **Gardez l’onglet ouvert jusqu’à la fin.** La barre de progression indique les étapes. Le portail crée et vérifie une sauvegarde des exercices et des pièces avant de remplacer les fichiers. Si la sauvegarde échoue, les fichiers restent en place.
3. Actualisez le portail et contrôlez la version installée.

Si vous fermez l’onglet pendant la préparation, revenez dans **Mises à jour** et choisissez **Reprendre la mise à jour**. Si la version ou le ZIP a changé, relancez **Vérifier maintenant** avant de choisir à nouveau la version.

**E-mails aux administrateurs actifs.** Avec le SMTP activé, deux envois sont [activés par défaut et réglables séparément dans Maintenance](docs/wiki/maintenance.md#e-mails-aux-administrateurs). Le premier signale une nouvelle version dès sa détection si l’installation automatique est désactivée ou si la version sort de la série installée. Le second confirme une installation réussie, même automatique. Chaque administrateur reçoit au plus un message par version et par événement.

**Tester le SMTP.** Ouvrez **Administration → Services connectés → Configurer le SMTP**, saisissez une **Adresse de test** puis cliquez sur **Envoyer un e-mail de test**. PHPMailer est inclus. L’essai utilise les champs affichés, même si les notifications sont désactivées. Vérifiez la réception, puis cliquez sur **Enregistrer** pour conserver vos réglages. [Guide SMTP](docs/exploitation.md#messagerie-smtp)

**Passage à la 1.5.4.** Depuis une version 1.5.x antérieure, ouvrez **Administration → Maintenance**, puis choisissez **Vérifier maintenant** et **Mettre à jour vers 1.5.4**. Si l’ancien écran masque encore le bouton, rechargez la page avec **Ctrl + F5** avant de lancer la mise à jour. Une fois l’installation terminée, cliquez sur **Actualiser le portail**. La pastille verte **À jour** confirme que vous utilisez la dernière version stable vérifiée. Le nouveau suivi détaillé sera visible lors de la mise à jour suivante.

Depuis la 1.4.x, utilisez une dernière fois la [commande de secours](docs/wiki/maintenance.md#commande-de-secours) après sauvegarde. Les migrations de base de données et les changements de version majeure restent manuels.

Deux tâches planifiées (cron) facultatives permettent de [traiter les demandes en arrière-plan](docs/wiki/maintenance.md#traitement-facultatif-en-arrière-plan) ou d’[installer automatiquement les correctifs de la série installée chaque jour](docs/wiki/maintenance.md#correctifs-automatiques-quotidiens) avec votre autorisation.

##### Depuis un terminal SSH

Le script **`bin/update.php` est fourni dans le ZIP**. Connectez-vous avec le compte du site, avec PHP 8.5 en ligne de commande et les mêmes réglages privés que le portail. Lisez les [notes de version](https://github.com/MikaPST/copro-finance/releases/latest) et conservez une [sauvegarde complète de l’hébergement](docs/wiki/maintenance.md#préparer-une-sauvegarde-complète).

**Depuis le dossier public du domaine**, après l’installation Linux ci-dessus, cette commande retrouve le dossier privé à partir de `index.php`. Elle installe la dernière version stable compatible, sans avoir à indiquer son numéro.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Pour seulement **vérifier la version** depuis ce même dossier, remplacez `--apply` par `--check`.

**Déjà dans le dossier privé** qui contient `bin/` et `app/` ? Utilisez directement l’une des commandes suivantes.

```bash
php bin/update.php --check
```

```bash
php bin/update.php --apply
```

Le script vérifie les ZIP officiels et les fichiers locaux. Avant tout remplacement, il crée et contrôle une sauvegarde des exercices et de leurs pièces. Si le schéma diffère ou si des fichiers ont été personnalisés, il s’arrête. Après une mise à jour réussie, actualisez le portail et contrôlez la version dans **Administration → Maintenance**.

##### Si la version demande une migration des tables

**Uniquement si les notes de version l’indiquent.** Après une sauvegarde complète, suspendez les accès et les tâches planifiées. Extrayez le nouveau ZIP dans un dossier privé distinct. Rattachez la configuration et le stockage existants. Vérifiez que la configuration désigne bien la base du portail. Depuis ce **nouveau dossier privé**, lancez le script fourni.

```bash
php bin/finance.php init && php bin/finance.php check
```

Sur une base existante, `init` applique les migrations manquantes du moteur configuré. Le portail prend en charge **SQLite et MariaDB 10.11 ou plus récent** avec le pilote PHP PDO MySQL pour MariaDB. Les tables WordPress restent séparées.

Vérifiez que `integrity` vaut `ok` et `foreignKeys` vaut `0` avant la remise en service. [Procédure de migration et de retour arrière](docs/wiki/maintenance.md#migrer-les-tables-du-portail).

### Docker

Pour une **première installation**, choisissez une seule des options ci-dessous. L’[image officielle Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) est disponible sur GitHub Container Registry. Si vous avez déjà un portail, suivez le [guide de mise à jour](docs/docker.md#mise-à-jour-de-limage) pour conserver vos données et vos secrets.

#### Option 1 · Docker Compose (recommandé)

**SQLite par défaut** · Prévoyez Docker, Compose v2 et `curl`. Ce bloc récupère le [fichier Compose de la dernière version stable](https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml). Il utilise la même image pour générer le code privé et démarrer le portail. La version reste fixée dans `compose.yaml` pour les prochains démarrages.

```bash
mkdir -m 700 copro-finance && cd ./copro-finance &&
curl -fsSLO https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml &&
image="$(docker compose config --images web)" &&
docker compose pull web &&
mkdir -m 700 var &&
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" \
  -e COPRO_FINANCE_SECRETS_DIR=/secrets "$image" \
  php docker/prepare.php sqlite &&
docker compose up -d --wait
```

Ouvrez **[http://127.0.0.1:8080](http://127.0.0.1:8080/)** sur l’hôte Docker. Recopiez le code privé du fichier `var/docker-sqlite/installation` dans l’assistant. Le [modèle .env](https://github.com/MikaPST/copro-finance/blob/main/.env.example) permet de personnaliser le port et l’image.

<details>
<summary><strong>Voir le fichier Compose pour SQLite</strong></summary>

Pour créer le fichier vous-même, enregistrez ce modèle dans `compose.yaml` puis reprenez le bloc SQLite à la ligne `image="$(docker compose config --images web)"`. Ce modèle suit `:latest` à chaque téléchargement de l’image.

```yaml
# SQLite par défaut. Ajouter compose.mariadb.yaml pour les saisies simultanées fréquentes.
services:
  web:
    image: "${COPRO_FINANCE_IMAGE:-ghcr.io/mikapst/copro-finance:latest}"
    restart: unless-stopped
    init: true
    read_only: true
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]
    tmpfs:
      - /tmp:rw,noexec,nosuid,nodev,size=256m,mode=1777
    ports:
      - "127.0.0.1:${COPRO_FINANCE_PORT:-${ORIGINE_PORT:-8080}}:8080"
    environment:
      COPRO_FINANCE_DOCKER: "1"
      COPRO_FINANCE_PORTAL: "${COPRO_FINANCE_PORTAL:-${ORIGINE_PORTAL:-http://127.0.0.1:${COPRO_FINANCE_PORT:-${ORIGINE_PORT:-8080}}}}"
      COPRO_FINANCE_PROXY_CIDR: "${COPRO_FINANCE_PROXY_CIDR:-${ORIGINE_PROXY_CIDR:-127.0.0.1/32}}"
      COPRO_FINANCE_DB_DRIVER: sqlite
      COPRO_FINANCE_CONFIG: /var/lib/copro-finance/local.php
      COPRO_FINANCE_STORAGE: /var/lib/copro-finance/storage
      COPRO_FINANCE_INSTALL_TOKEN_FILE: /run/secrets/installation
    networks: [frontend]
    volumes:
      - sqlite_private:/var/lib/copro-finance
    secrets:
      - source: sqlite_installation
        target: installation

networks:
  frontend: {}
volumes:
  sqlite_private: {}
secrets:
  sqlite_installation:
    file: "${COPRO_FINANCE_SECRETS_DIR:-${ORIGINE_SECRETS_DIR:-./var}}/docker-sqlite/installation"
```

</details>

<details>
<summary><strong>Variante MariaDB · pour des saisies simultanées fréquentes</strong></summary>

Pour **MariaDB**, utilisez ce bloc à la place du bloc SQLite. Le fichier complémentaire et le [modèle de configuration](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example) sont téléchargés pour la version indiquée dans `compose.yaml`. Le modèle active le service privé `db`. Le générateur conserve les mots de passe dans des fichiers séparés.

```bash
mkdir -m 700 copro-finance && cd ./copro-finance &&
curl -fsSLO https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml &&
image="$(docker compose config --images web)" &&
base="https://raw.githubusercontent.com/MikaPST/copro-finance/v${image##*:}" &&
curl -fsSLo compose.mariadb.yaml "$base/compose.mariadb.yaml" &&
curl -fsSLo .env "$base/.env.mariadb.example" &&
docker compose pull &&
mkdir -m 700 var &&
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" \
  -e COPRO_FINANCE_SECRETS_DIR=/secrets "$image" \
  php docker/prepare.php mariadb &&
docker compose up -d --wait
```

Ouvrez [le portail sur l’hôte](http://127.0.0.1:8080/) et utilisez le code de `var/docker-mariadb/installation`. Gardez `.env` et `var/` privés. [Personnaliser MariaDB avant le premier démarrage](docs/docker.md).

</details>

##### Commandes Compose utiles

Exécutez la commande voulue depuis le dossier du projet. Les volumes conservent les données entre les démarrages.

```bash
# Suivre les journaux
docker compose logs -f web

# Vérifier le portail
docker compose exec -T web php docker/smoke.php

# Après sauvegarde, récupérer l’image choisie et recréer le service web
docker compose pull web
docker compose up -d --wait --no-deps web
docker compose exec -T web php bin/finance.php init
docker compose exec -T web php bin/finance.php check

# Arrêter les services sans supprimer les volumes
docker compose down

# Redémarrer
docker compose up -d --wait
```

Pour suivre la dernière version stable, définissez `COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:latest` dans `.env` avant le prochain `pull`. Vérifiez les [notes de version](https://github.com/MikaPST/copro-finance/releases/latest) et sauvegardez le portail avant chaque mise à jour.

#### Option 2 · Docker directement, sans Compose

Pour **SQLite**, Docker conserve la configuration, les pièces et la base dans un volume nommé. À la première installation uniquement, préparez le code privé dans ce volume. La commande suivante utilise le même générateur que Compose.

```bash
docker pull ghcr.io/mikapst/copro-finance:latest &&
docker volume create copro-finance-data &&
docker run --rm \
  -v copro-finance-data:/var/lib/copro-finance \
  -e COPRO_FINANCE_SECRETS_DIR=/var/lib/copro-finance \
  ghcr.io/mikapst/copro-finance:latest php docker/prepare.php sqlite
```

Démarrez ensuite le portail avec le même volume.

```bash
docker run -d \
  --name copro-finance \
  --restart unless-stopped --init \
  --read-only --cap-drop ALL --security-opt no-new-privileges:true \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=256m,mode=1777 \
  -p 127.0.0.1:8080:8080 \
  -v copro-finance-data:/var/lib/copro-finance \
  -e COPRO_FINANCE_DB_DRIVER=sqlite \
  -e COPRO_FINANCE_INSTALL_TOKEN_FILE=/var/lib/copro-finance/docker-sqlite/installation \
  ghcr.io/mikapst/copro-finance:latest
```

Ouvrez **[http://127.0.0.1:8080](http://127.0.0.1:8080/)** et recopiez le code affiché par cette commande dans l’assistant. Gardez ce code privé.

```bash
docker exec copro-finance cat /var/lib/copro-finance/docker-sqlite/installation
```

Utilisez `docker logs -f copro-finance` pour suivre les journaux et `docker restart copro-finance` pour redémarrer. Préservez le volume `copro-finance-data` lors du remplacement du conteneur.

#### Accès réseau et HTTPS

Les deux options écoutent uniquement sur l’hôte Docker. Pour un serveur distant ou une connexion WordPress, [configurez le mandataire HTTPS et l’adresse du portail](docs/docker.md#ouvrir-le-portail-en-https) avant de valider l’installation. Si vous changez le port, adaptez aussi l’adresse du portail.

[Guide Docker](docs/docker.md) · [Image hors ligne · Linux amd64 (.tar.gz)](https://github.com/MikaPST/copro-finance/releases/latest) · [Configurer les mises à jour](docs/wiki/maintenance.md#mettre-à-jour-une-installation)

## Une place pour chaque membre

| Profil | Ce qu’il peut faire |
|---|---|
| Administrateur | Configurer les accès, administrer toutes les fiches de contact, gérer les exercices et publier les comptes. |
| Conseil syndical | Examiner les pièces, préparer la revue des comptes et tenir le carnet des prestataires. |
| Copropriétaire | Consulter la publication et les documents autorisés en lecture seule, gérer sa propre fiche de contact. |
| Syndic | Répondre aux questions, consulter les fiches du cabinet, des prestataires et des personnes qui partagent leurs coordonnées avec le syndic. |

Dans **Administration → Résidence → Identité visuelle**, choisissez le nom, le logo et la palette du portail. Le logo devient aussi l’icône de l’onglet du navigateur. Les [e-mails du portail](docs/exploitation.md#messagerie-smtp) reprennent le nom et les couleurs enregistrés.

Vous utilisez déjà WordPress ? L’[extension facultative Copro Finance Connect](https://github.com/MikaPST/copro-finance/releases/latest/download/copro-finance-connect.zip) permet de [relier les comptes au portail](docs/wiki/acces.md) via OpenID Connect.

<details>
<summary>Découvrir le carnet de contacts</summary>

Le [carnet de la résidence](docs/wiki/acces.md#partager-ses-coordonnées) conserve une fiche par personne quand elle change de mandat. Les administrateurs ont accès à toutes les fiches. Chacun choisit les autres destinataires et peut retirer son accord. Tous les profils connectés voient les fiches du syndic. Le conseil et les administrateurs gèrent les fiches des artisans et professionnels. Le syndic peut les consulter en lecture seule. Les administrateurs et le conseil peuvent indiquer leur fonction. Utilisez Connect 1.6.0 pour le [nettoyage des comptes WordPress](docs/wiki/acces.md#départ-dun-membre-wordpress).

[![Carnet de la résidence avec des fiches fictives](docs/captures/portail/contacts.png)](docs/captures/portail/contacts.png)

</details>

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
- **Vie du projet** · [Notes de la version 1.5.4](docs/releases/1.5.4.md) · [Tests et distributions](https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml) · [Signaler une anomalie avec un exemple fictif](https://github.com/MikaPST/copro-finance/issues)

Le portail est sous [GNU AGPL version 3](LICENSE). L’extension WordPress est sous [GNU GPL version 2 ou ultérieure](wordpress-integration/copro-finance-connect/LICENSE.txt). Consultez les [crédits et licences des composants](NOTICE.md).
