<div align="center">
  <h1><img src="captures/copro-finance.png" alt="Copro Finance" width="100%"></h1>
  <p><a href="../README.md" lang="en">English</a> &nbsp;·&nbsp; <strong>Français</strong></p>
  <p><strong>Suivez les comptes de votre copropriété, de la facture au bilan d’assemblée générale.</strong><br>
  Portail libre en six langues, à héberger sur votre serveur, avec ou sans WordPress.</p>
  <p>
    <a href="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml"><img alt="Tests des deux distributions" src="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml/badge.svg?branch=main"></a>
    <a href="https://github.com/MikaPST/copro-finance/releases/latest"><img alt="Version du portail" src="badges/version.svg"></a>
    <a href="../LICENSE"><img alt="Portail sous licence AGPL 3.0 uniquement" src="badges/licence.svg"></a>
  </p>
  <p>
    <a href="installation.md"><img alt="Portail PHP 8.5 en 64 bits" src="badges/php.svg"></a>
    <a href="stockage.md"><img alt="Stockage SQLite ou MariaDB" src="badges/stockage.svg"></a>
    <a href="#docker"><img alt="Image Docker pour Linux amd64" src="badges/docker.svg"></a>
    <a href="installation.md#copro-finance-connect"><img alt="Extension facultative pour WordPress 6.4 et plus" src="badges/wordpress.svg"></a>
  </p>
  <p>
    <a href="#installer-copro-finance"><strong>Installer</strong></a> &nbsp;·&nbsp;
    <a href="#mettre-à-jour-une-installation-classique"><strong>Mettre à jour</strong></a> &nbsp;·&nbsp;
    <a href="#le-portail-en-images">Captures d’écran</a> &nbsp;·&nbsp;
    <a href="wiki/README.fr.md">Wiki</a> &nbsp;·&nbsp;
    <a href="https://github.com/MikaPST/copro-finance/releases/latest">Téléchargements</a>
  </p>
</div>

<p align="center">
  <a href="captures/portail/vue-ensemble.png"><img width="67%" src="captures/portail/vue-ensemble.png" alt="Tableau de bord avec budget, dépenses et répartition par poste"></a>
  &nbsp;
  <a href="captures/portail/mobile.png"><img width="29%" src="captures/portail/mobile.png" alt="Indicateurs financiers sur téléphone"></a>
</p>

## Installer Copro Finance

Pour une **première installation**, choisissez une seule commande. Chacune récupère la dernière version stable. [SQLite suffit sur un serveur unique](stockage.md). MariaDB est facultative.

**[Langues](wiki/langues.md)** · Français, anglais, italien, espagnol, allemand et portugais. Choisissez la langue commune à l’installation. Dans **Mon profil**, chaque membre peut choisir sa langue pour le portail. Copro Finance Connect suit la langue du compte WordPress. Les installations existantes conservent le français.

Les bilans PDF et les tableaux exportés suivent votre profil. Les documents et les textes saisis par les membres conservent leur langue d’origine.

| Votre environnement | Accès direct aux commandes |
|:---|:---|
| Hébergement PHP 8.5 | [Linux en SSH](#installation-classique) · [Sans terminal](installation.md#assistant-de-première-installation) |
| Docker | [Commande Docker](#docker) · [Compose et MariaDB](#docker-compose) · [Variables](#variables-docker) |

### Installation classique

Ouvrez en SSH **le dossier public du domaine HTTPS** avec le compte du site. Il faut Bash, [PHP 8.5 en 64 bits et ses extensions](installation.md), `curl`, `unzip` et `sha256sum`. Vérifiez que `index.php` et `assets` sont libres et que l’hébergeur autorise les liens symboliques.

```bash
(
  f=$(mktemp) && trap 'rm -f -- "$f"' EXIT &&
  curl -qfsSLo "$f" \
    https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh &&
  sha256_script=907dbf113ebb03226a739dd33faab5f2fecf9443bc11006d5cbafd956bc2fa80 &&
  printf '%s  %s\n' "$sha256_script" "$f" | sha256sum -c - && bash "$f"
)
```

**Ensuite**, conservez le chemin privé affiché, ouvrez votre domaine en HTTPS et saisissez le code d’installation. L’assistant vous propose SQLite ou MariaDB, puis des [comptes locaux](wiki/acces.md#créer-un-accès-local) ou [WordPress](#comptes-wordpress).

L’empreinte ci-dessus vérifie le [script Linux](https://github.com/MikaPST/copro-finance/blob/main/bin/install-linux.sh). Le script vérifie séparément le dernier ZIP stable et supprime les fichiers temporaires.

<details>
<summary><strong>Hébergement mutualisé, fichiers déjà présents et liens symboliques</strong></summary>

- L’application et ses données restent dans un dossier privé sous `$HOME`, hors des sites web. PHP doit pouvoir y accéder. L’hébergeur doit autoriser les liens symboliques.
- L’installateur conserve `.htaccess`, `.user.ini`, `.well-known/` et `robots.txt` s’ils existent.
- Si l’hébergeur fournit `.htaccess`, comparez-le aux [règles du portail](../public/.htaccess) et désactivez le cache des pages. Si la page par défaut persiste, ouvrez `/index.php`.

</details>

<details>
<summary><strong>Autre méthode · installer sans liens symboliques ou sans SSH</strong></summary>

#### Avec une racine web configurable

Depuis un dossier **privé**, hors de la racine web, exécutez ce bloc. Il crée `copro-finance/`, vérifie le ZIP, prépare le code et nettoie les fichiers téléchargés. Il s’arrête si le dossier existe déjà.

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

**Sans terminal**, téléchargez `Copro-Finance-<version>.zip` depuis les [versions stables](https://github.com/MikaPST/copro-finance/releases/latest). Vérifiez son empreinte, extrayez-le en privé et [créez le code dans le gestionnaire de fichiers](installation.md#obtenir-le-code-dinstallation).

Dans les deux cas, faites pointer le domaine HTTPS uniquement vers `copro-finance/public/`. Le code se trouve dans `config/installation.key`.

</details>

### Docker

**Linux amd64 · SQLite incluse · HTTP sur le port 8080.** Pour une première installation, partez d’un dossier dédié et vide. Aucun fichier `.env` ni sous-dossier à préparer.

**Stockage sur un NAS ou un autre disque ?** Avant la commande, exécutez par exemple `export COPRO_FINANCE_DATA_DIR="/mnt/user/appdata/copro-finance"`. Sans cette variable, Docker utilise le dossier courant. Évitez les répertoires personnels.

```bash
docker run -d --name copro-finance --restart unless-stopped -u 0 \
  -p 8080:8080 \
  -v "${COPRO_FINANCE_DATA_DIR:-$PWD}:/var/lib/copro-finance" \
  ghcr.io/mikapst/copro-finance:latest
```

Ouvrez **`http://IP-DU-SERVEUR:8080`** ou [http://localhost:8080](http://localhost:8080/) sur le même PC. L’assistant retient l’adresse validée. Pour afficher le code privé, lancez `docker exec copro-finance copro-code`.

**Port déjà utilisé ?** Remplacez `-p 8080:8080` par `-p 8589:8080 -e COPRO_FINANCE_PORT=8589` pour ouvrir le portail sur 8589. Le port interne reste `8080`.

Docker crée le dossier hôte s’il manque. L’image y prépare **`config/`**, **`documents/`** et **`storage/`**. La base SQLite est dans `storage/finance.sqlite`. Gardez `/var/lib/copro-finance` tel quel dans la commande.

`-u 0` permet au lanceur de préparer les dossiers avant de passer au compte `www-data` pour Apache et PHP. En cas d’erreur de droits, lancez `docker logs --tail 20 copro-finance`. [Conserver une installation existante](docker.md#mise-à-jour-de-limage).

**HTTP est en clair.** Le port est publié sur toutes les interfaces. Limitez-le au réseau privé de confiance. Pour Internet ou WordPress, utilisez un [proxy HTTPS](docker.md#ouvrir-le-portail-en-https). Vous pouvez aussi [passer de HTTP à HTTPS après l’installation](docker.md#changer-ladresse-dun-portail-existant).

#### Docker Compose

Depuis le dossier du projet, enregistrez [compose.yaml](https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml) puis lancez la commande suivante.

```bash
docker compose up -d
```

Pour changer le port ou le dossier, placez uniquement les lignes utiles dans `.env` à côté de `compose.yaml` avant le premier démarrage.

```dotenv
COPRO_FINANCE_PORT=8589
COPRO_FINANCE_DATA_DIR=/mnt/user/appdata/copro-finance
```

Pour une installation existante, conservez le port et les montages actuels.

Affichez le code avec `docker compose exec web copro-code` et les erreurs avec `docker compose logs web`. Pour **MariaDB**, enregistrez [ce modèle autonome](https://github.com/MikaPST/copro-finance/releases/latest/download/compose.mariadb.yaml) sous `compose.yaml`. Il crée les mots de passe et les volumes SQL.

#### Variables Docker

**Toutes les variables ci-dessous sont facultatives.** Avec Compose, placez-les dans `.env` à côté du fichier YAML. Avec `docker run`, utilisez `export` pour le dossier hôte et `-e NOM=valeur` pour les paramètres du conteneur. [Exemple SQLite](https://github.com/MikaPST/copro-finance/blob/main/.env.example) · [Exemple MariaDB](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example).

| Variable | Valeur par défaut | Utilisation |
|---|---|---|
| `COPRO_FINANCE_PORT` | `8080` | À préciser uniquement pour un autre port hôte. Avec `docker run`, utilisez le même numéro à gauche de `-p`. |
| `COPRO_FINANCE_BIND_IP` | `0.0.0.0` | Compose. Utilisez `127.0.0.1` pour réserver le port à l’hôte. Avec `docker run`, utilisez `-p 127.0.0.1:8080:8080`. |
| `COPRO_FINANCE_DATA_DIR` | Dossier courant ou du projet Compose | Chemin absolu du stockage sur l’hôte. Avec `docker run`, définissez la variable dans le terminal avant le démarrage. Compose lit aussi le fichier `.env`. |
| `COPRO_FINANCE_PORTAL` | `auto` | Adresse choisie lors de l’installation. Pour un proxy HTTPS, fixez l’adresse publique, par exemple `https://finance.example.org`. |
| `COPRO_FINANCE_ALLOW_HTTP_LAN` | `1` en mode automatique | `0` limite HTTP à la boucle locale. Avec `docker run` et une adresse HTTP privée fixée explicitement, renseignez `1`. |
| `COPRO_FINANCE_PROXY_CIDR` | `127.0.0.1/32` | Adresse du proxy de confiance telle que vue par le conteneur. |
| `COPRO_FINANCE_IMAGE` | Version du modèle | Compose. Pour suivre la dernière version stable, indiquez `ghcr.io/mikapst/copro-finance:latest` dans `.env`. La [mise à jour du service web](docker.md#mise-à-jour-de-limage) reste à lancer sur l’hôte. |
| `COPRO_FINANCE_DB_NAME` | `copro_finance` | MariaDB. Nom de la base à la première installation. |
| `COPRO_FINANCE_DB_USER` | `copro_finance` | MariaDB. Nom du compte SQL du portail. |
| `COMPOSE_FILE` | `compose.yaml` | Compose. Autre fichier à utiliser, par exemple `compose.mariadb.yaml`. |

<details>
<summary><strong>Variables internes, secrets et compatibilité des anciens projets</strong></summary>

Ces paramètres sont fournis par l’image et les modèles. Pour les remplacer, adaptez la section `environment` du service ou utilisez `docker run -e`. Gardez les mots de passe hors du fichier `.env`.

| Variable | Valeur habituelle | Rôle |
|---|---|---|
| `COPRO_FINANCE_DOCKER` | `1` | Active le mode conteneur. |
| `COPRO_FINANCE_CONFIG` | `/var/lib/copro-finance/config/local.php` | Configuration privée de l’installation. |
| `COPRO_FINANCE_STORAGE` | `/var/lib/copro-finance/storage` | Base locale, comptes et sauvegardes. Le dossier voisin `documents` conserve les pièces. |
| `COPRO_FINANCE_INSTALL_TOKEN_FILE` | `/var/lib/copro-finance/config/installation.key` | Code d’installation. Un secret existant monté dans `/run/secrets/installation` reste prioritaire par défaut. |
| `COPRO_FINANCE_DB_DRIVER` | `sqlite` ou `mariadb` | Sans paramètres SQL, SQLite est intégrée. Le modèle MariaDB choisit son moteur. Avec `docker run`, `COPRO_FINANCE_DB_HOST` déclenche MariaDB et nécessite un nom, un utilisateur et un fichier de mot de passe. Aucun transfert automatique de données. |
| `COPRO_FINANCE_DB_HOST` | `db` avec Compose | Nom du service MariaDB sur le réseau privé. |
| `COPRO_FINANCE_DB_PORT` | `3306` | Port interne de MariaDB. |
| `COPRO_FINANCE_DB_PASSWORD_FILE` | `/run/secrets/application` | Fichier du mot de passe lu par le portail. |
| `MARIADB_DATABASE` et `MARIADB_USER` | `copro_finance` | Reprennent `COPRO_FINANCE_DB_NAME` et `COPRO_FINANCE_DB_USER` pour initialiser MariaDB. |
| `MARIADB_PASSWORD_FILE` | `/run/secrets/application` | Fichier du mot de passe applicatif lu par MariaDB. |
| `MARIADB_ROOT_HOST` | `localhost` | Restreint le compte de maintenance au conteneur MariaDB. |
| `MARIADB_ROOT_PASSWORD_FILE` | `/run/db-admin/root` | Mot de passe de maintenance inaccessible au portail. |
| `COPRO_FINANCE_SECRETS_DIR` | `./var` sur les anciens modèles | Dossier des secrets externes des installations antérieures à la 1.5.6. Conservez-le. |
| `COMPOSE_PATH_SEPARATOR` | `:` sur les anciens modèles Linux | Sépare les deux fichiers d’un ancien projet MariaDB. |

</details>

[Image Docker](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) · [Guide complet](docker.md) · [Sauvegardes et volumes](docker.md#conservation-et-maintenance)

## Mettre à jour une installation classique

**Administration → Maintenance → Vérifier maintenant → Mettre à jour**. Gardez l’onglet ouvert jusqu’à la fin, puis cliquez sur **Actualiser le portail**. Une sauvegarde des exercices et des pièces est vérifiée avant le remplacement des fichiers.

Chaque vérification manuelle interroge GitHub. La recherche automatique se fait à la première visite d’un membre connecté toutes les 24 h. [Alertes par e-mail](wiki/maintenance.md#e-mails-aux-administrateurs) · [Mises à jour automatiques](wiki/maintenance.md#correctifs-automatiques-quotidiens)

### Depuis un terminal SSH

Depuis le **dossier public** de l’installation Linux, appliquez la dernière version compatible.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Pour vérifier sans installer, remplacez `--apply` par `--check`. Depuis le **dossier privé** qui contient `bin/` et `app/`, utilisez directement `php bin/update.php --check` ou `php bin/update.php --apply`.

<details>
<summary><strong>Anciennes versions et migration des tables SQLite ou MariaDB</strong></summary>

Depuis la série 1.4.x, utilisez la [commande de secours](wiki/maintenance.md#commande-de-secours) après sauvegarde. Depuis la 1.3.x, le carnet de contacts nécessite la migration 021.

Si les notes de version demandent une migration, suivez le [guide de migration et de retour arrière](wiki/maintenance.md#migrer-les-tables-du-portail). Sauvegardez l’installation, suspendez les accès et les tâches planifiées, puis rattachez la configuration et le stockage au nouveau dossier privé. Vérifiez la base ciblée avant d’y exécuter la commande.

```bash
php bin/finance.php init && php bin/finance.php check
```

Vérifiez que `integrity` vaut `ok` et `foreignKeys` vaut `0` avant la remise en service. Les tables WordPress restent séparées.

</details>

**Vous utilisez Docker ?** Suivez la [procédure de mise à jour de l’image](docker.md#mise-à-jour-de-limage) pour conserver les volumes et les secrets.

## Le portail en images

Le conseil syndical peut rapprocher une facture de son budget, retrouver la page du justificatif et poser une question au syndic. Les copropriétaires consultent le bilan après publication. **Toutes les captures utilisent des données fictives.**

| [Suivre les dépenses](wiki/comptes.md) | [Contrôler les justificatifs](wiki/import-et-publication.md) |
|:---|:---|
| [![Dépenses par poste avec accès aux factures](captures/portail/depenses.png)](captures/portail/depenses.png) | [![Pièces et propositions de lecture des PDF](captures/portail/documents.png)](captures/portail/documents.png) |

La lecture des PDF et des scans se fait dans le navigateur. Avant de partager une copie, vérifiez les montants et [masquez les informations personnelles](wiki/masques.md) sur chaque page conservée.

<details>
<summary><strong>Budgets, comparatifs, revue des comptes et travaux</strong></summary>

| Budget par poste | Comparatif sur trois exercices |
|:---|:---|
| [![Budget prévu et consommé](captures/portail/budgets.png)](captures/portail/budgets.png) | [![Évolution des charges sur trois exercices](captures/portail/comparatifs.png)](captures/portail/comparatifs.png) |
| **Questions à examiner** | **Chantiers en cours** |
| [![Questions et justificatifs attendus](captures/portail/revue.png)](captures/portail/revue.png) | [![Devis et factures par chantier](captures/portail/travaux.png)](captures/portail/travaux.png) |

</details>

<details>
<summary><strong>Actions du conseil syndical et carnet de contacts</strong></summary>

| [Suivre les décisions](wiki/coordination.md) | [Partager ses coordonnées](wiki/acces.md#partager-ses-coordonnées) |
|:---|:---|
| [![Tableau des actions du conseil syndical](captures/portail/actions.png)](captures/portail/actions.png) | [![Fiches de contact fictives](captures/portail/contacts.png)](captures/portail/contacts.png) |

</details>

<details>
<summary><strong>Installation et connexion à WordPress</strong></summary>

<p align="center">
  <a href="captures/portail/installation.png"><img width="64%" src="captures/portail/installation.png" alt="Assistant d’installation"></a>
  &nbsp;
  <a href="captures/portail/connect-fr.png"><img width="31%" src="captures/portail/connect-fr.png" alt="Réglages de Copro Finance Connect dans WordPress"></a>
</p>

</details>

## Une place pour chaque membre

| Profil | Accès au portail |
|:---|:---|
| Administrateur | Gère les accès, les contacts et les exercices. Valide la publication des comptes. |
| Conseil syndical | Contrôle les pièces, prépare la revue et suit les contrats, les travaux et les économies. |
| Copropriétaire | Consulte le bilan publié et les pièces autorisées. Peut modifier sa fiche de contact. |
| Syndic | Répond aux questions et consulte les coordonnées partagées avec lui. |

Les justificatifs restent privés jusqu’à leur partage explicite. Modifier un brouillon laisse le bilan publié intact.

Le portail suit le thème du navigateur. Un clic sur la lune ou le soleil mémorise votre choix dans ce navigateur, même après déconnexion.

### Comptes locaux

Chaque membre, y compris le premier administrateur, peut modifier son nom, son prénom, son adresse de connexion et son mot de passe dans [Mon profil](wiki/acces.md#mon-profil). La fiche de contact et ses règles de partage restent indépendantes.

Dans **Administration → Résidence → Gérer les utilisateurs**, filtrez les comptes par profil ou par état et [créez un accès](wiki/acces.md#créer-un-accès-local). Seuls les administrateurs attribuent les rôles.

### Comptes WordPress

Le portail fonctionne avec des comptes locaux ou avec [Copro Finance Connect](https://github.com/MikaPST/copro-finance/releases/latest/download/copro-finance-connect.zip). Lors d’une nouvelle liaison, le compte WordPress qui la crée et la confirme devient administrateur principal. Les autres administrateurs WordPress sont sans accès par défaut.

[Relier WordPress](installation.md#copro-finance-connect) · [Attribuer un profil individuel](wiki/acces.md#attribuer-un-profil-individuel) · [Gérer les départs](wiki/acces.md#départ-dun-membre-wordpress)

### Assistant IA facultatif

Le [serveur MCP](wiki/assistants.md) permet de choisir, par membre et par fonction, entre lecture, proposition à valider et ajout dans un brouillon. Un assistant autorisé à lire un PDF peut en recevoir **l’intégralité**. La revue finale, les envois au syndic et la publication restent humains.

<details>
<summary><strong>Exemple de droits pour un assistant IA</strong></summary>

<p align="center"><a href="captures/portail/mcp.png"><img src="captures/portail/mcp.png" width="520" alt="Droits distincts par fonctionnalité pour un compte fictif du conseil"></a></p>

</details>

## Ressources

- **Utilisation** · [Premiers pas](wiki/demarrer.md) · [Guide complet](utilisation.md) · [FAQ](wiki/questions.md) · [Wiki](wiki/README.fr.md)
- **Administration** · [Installation](installation.md) · [Sauvegardes](wiki/maintenance.md) · [E-mails](exploitation.md#messagerie-smtp) · [Sécurité](securite.md)
- **Projet** · [Nouveautés](../CHANGELOG.md) · [Contribuer](../CONTRIBUTING.md) · [API](api.md) · [Signaler un problème](https://github.com/MikaPST/copro-finance/issues) · [Signalement confidentiel](../SECURITY.md)

Portail sous [AGPL 3.0](../LICENSE) · Extension WordPress sous [GPL 2.0 ou ultérieure](../wordpress-integration/copro-finance-connect/LICENSE.txt) · [Crédits et licences](../NOTICE.md)
