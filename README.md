<div align="center">
  <img src="public/assets/brand/copro.png" width="68" alt="">
  <h1>Copro Finance</h1>
  <p><strong>Suivez les comptes de votre copropriété, de la facture au bilan d’assemblée générale.</strong><br>
  Portail libre en français, à héberger sur votre serveur, avec ou sans WordPress.</p>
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
  <p>
    <a href="#installer-copro-finance"><strong>Installer</strong></a> &nbsp;·&nbsp;
    <a href="#mettre-à-jour-une-installation-classique"><strong>Mettre à jour</strong></a> &nbsp;·&nbsp;
    <a href="#le-portail-en-images">Captures d’écran</a> &nbsp;·&nbsp;
    <a href="docs/wiki/README.md">Wiki</a> &nbsp;·&nbsp;
    <a href="https://github.com/MikaPST/copro-finance/releases/latest">Téléchargements</a>
  </p>
</div>

## Installer Copro Finance

Pour une **première installation**, choisissez une seule commande. Chacune récupère la dernière version stable. [SQLite suffit sur un serveur unique](docs/stockage.md). MariaDB est facultative.

| Votre environnement | Accès direct aux commandes |
|:---|:---|
| Hébergement PHP 8.5 | [Linux en SSH](#installation-classique) · [Sans terminal](docs/installation.md#assistant-de-première-installation) |
| Docker | [Commande Docker](#docker) · [Compose et MariaDB](#docker-compose) · [Variables](#variables-docker) |

### Installation classique

Ouvrez en SSH **le dossier public du domaine HTTPS** avec le compte du site. Il faut Bash, [PHP 8.5 en 64 bits et ses extensions](docs/installation.md), `curl`, `unzip` et `sha256sum`. Vérifiez que `index.php` et `assets` sont libres et que l’hébergeur autorise les liens symboliques.

```bash
(
  f=$(mktemp) && trap 'rm -f -- "$f"' EXIT &&
  curl -qfsSLo "$f" \
    https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh &&
  sha256_script=907dbf113ebb03226a739dd33faab5f2fecf9443bc11006d5cbafd956bc2fa80 &&
  printf '%s  %s\n' "$sha256_script" "$f" | sha256sum -c - && bash "$f"
)
```

**Ensuite**, conservez le chemin privé affiché, ouvrez votre domaine en HTTPS et saisissez le code d’installation. L’assistant vous propose SQLite ou MariaDB, puis des [comptes locaux](docs/wiki/acces.md#créer-un-accès-local) ou [WordPress](#comptes-wordpress).

L’empreinte ci-dessus vérifie le [script Linux](https://github.com/MikaPST/copro-finance/blob/main/bin/install-linux.sh). Le script vérifie séparément le dernier ZIP stable et supprime les fichiers temporaires.

<details>
<summary><strong>Hébergement mutualisé, fichiers déjà présents et liens symboliques</strong></summary>

- L’application et ses données restent dans un dossier privé sous `$HOME`, hors des sites web. PHP doit pouvoir y accéder. L’hébergeur doit autoriser les liens symboliques.
- L’installateur conserve `.htaccess`, `.user.ini`, `.well-known/` et `robots.txt` s’ils existent.
- Si l’hébergeur fournit `.htaccess`, comparez-le aux [règles du portail](public/.htaccess) et désactivez le cache des pages. Si la page par défaut persiste, ouvrez `/index.php`.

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

**Sans terminal**, téléchargez `Copro-Finance-<version>.zip` depuis les [versions stables](https://github.com/MikaPST/copro-finance/releases/latest). Vérifiez son empreinte, extrayez-le en privé et [créez le code dans le gestionnaire de fichiers](docs/installation.md#obtenir-le-code-dinstallation).

Dans les deux cas, faites pointer le domaine HTTPS uniquement vers `copro-finance/public/`. Le code se trouve dans `config/installation.key`.

</details>

### Docker

**Linux amd64 · HTTP par défaut · SQLite incluse.** Pour une première installation sur un serveur ou un NAS, remplacez l’IP et le chemin ci-dessous. Le dossier parent doit exister. La commande refuse un dossier déjà présent. Exécutez ces commandes en tant que root sur l’hôte Docker.

```bash
IP=192.168.1.20
DIR=/mnt/user/appdata/copro-finance
mkdir -m 700 "$DIR" && chown 33:33 "$DIR" &&
docker run -d --name copro-finance --pull=always --restart unless-stopped --cap-drop ALL \
  -p "$IP:8589:8080" -v "$DIR:/var/lib/copro-finance" \
  -e COPRO_FINANCE_PORTAL="http://$IP:8589" -e COPRO_FINANCE_ALLOW_HTTP_LAN=1 \
  ghcr.io/mikapst/copro-finance:latest
```

Ouvrez **`http://192.168.1.20:8589`** avec votre IP. Pour lire le code privé de l’assistant, lancez `docker exec copro-finance copro-code`.

Le dossier hôte regroupe **`config/`** (configuration et clés), **`documents/`** (pièces privées) et **`storage/`** (base SQLite, comptes et sauvegardes). Conservez les trois ensemble. [Mettre à jour un conteneur existant](docs/docker.md#mise-à-jour-de-limage).

**HTTP transmet les données en clair.** Limitez le port au réseau privé de confiance. Pour accéder au portail depuis Internet ou utiliser WordPress, terminez HTTPS sur votre [proxy inverse](docs/docker.md#ouvrir-le-portail-en-https). Le conteneur reste en HTTP sur le port 8080.

#### Docker Compose

Depuis un dossier neuf, Compose démarre sur `http://127.0.0.1:8080`. Pour personnaliser l’installation, placez les variables du tableau dans `.env` avant le démarrage.

```bash
curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml &&
docker compose up -d --wait &&
docker compose exec web copro-code
```

Pour une base **MariaDB**, remplacez uniquement le nom à la fin de l’URL par `compose.mariadb.yaml`. Le modèle crée les mots de passe et les volumes SQL séparément. [Exemple SQLite](https://github.com/MikaPST/copro-finance/blob/main/.env.example) · [Exemple MariaDB](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example).

#### Variables Docker

Aucune variable obligatoire pour Compose sur le même PC. Avec `docker run`, passez les réglages du portail par `-e NOM=valeur` et les montages par `-v`.

| Variable | Quand la renseigner | Valeur par défaut et usage |
|---|---|---|
| `COPRO_FINANCE_DATA_DIR` | Facultative · Compose | Volume Docker nommé. Pour un dossier hôte, indiquez un chemin absolu accessible à l’UID 33, par exemple `/mnt/user/appdata/copro-finance`. |
| `COPRO_FINANCE_BIND_IP` | Accès réseau · Compose | `127.0.0.1`. Indiquez l’IPv4 privée du serveur. Équivalent à l’adresse de `-p`. |
| `COPRO_FINANCE_PORT` | Facultative · Compose | `8080`. Port publié sur l’hôte, par exemple `8589`. |
| `COPRO_FINANCE_PORTAL` | Requise avec un proxy ou une adresse différente | URL du navigateur sans barre finale. Compose déduit l’URL HTTP de l’IP et du port. Avec `docker run`, la valeur par défaut est `http://127.0.0.1:8080`. |
| `COPRO_FINANCE_ALLOW_HTTP_LAN` | Requise en HTTP sur le LAN | `0`. Passez à `1` pour une IPv4 privée et des comptes locaux. |
| `COPRO_FINANCE_PROXY_CIDR` | Proxy HTTPS | `127.0.0.1/32`. Indiquez uniquement l’adresse du proxy vue par le conteneur, par exemple `192.0.2.10/32`. |
| `COPRO_FINANCE_IMAGE` | Facultative · Compose | Version du modèle. Choisissez une version précise ou `ghcr.io/mikapst/copro-finance:latest`. |
| `COPRO_FINANCE_DB_NAME` | Facultative · MariaDB | `copro_finance`. Nom de la base à la première installation. |
| `COPRO_FINANCE_DB_USER` | Facultative · MariaDB | `copro_finance`. Nom du compte SQL du portail. |
| `COMPOSE_FILE` | Facultative · Compose | `compose.yaml`. Autre fichier à utiliser, par exemple `compose.mariadb.yaml`. |

<details>
<summary><strong>Variables internes, secrets et compatibilité des anciens projets</strong></summary>

Ces paramètres sont fournis par l’image et les modèles. Pour les remplacer, adaptez la section `environment` du service ou utilisez `docker run -e`. Gardez les mots de passe hors du fichier `.env`.

| Variable | Valeur habituelle | Rôle |
|---|---|---|
| `COPRO_FINANCE_DOCKER` | `1` | Active le mode conteneur. |
| `COPRO_FINANCE_CONFIG` | `/var/lib/copro-finance/config/local.php` | Configuration privée de l’installation. |
| `COPRO_FINANCE_STORAGE` | `/var/lib/copro-finance/storage` | Base locale, comptes et sauvegardes. Le dossier voisin `documents` conserve les pièces. |
| `COPRO_FINANCE_INSTALL_TOKEN_FILE` | `/var/lib/copro-finance/config/installation.key` | Code d’installation. Un secret existant monté dans `/run/secrets/installation` reste prioritaire par défaut. |
| `COPRO_FINANCE_DB_DRIVER` | `sqlite` ou `mariadb` | Moteur défini par le modèle choisi. Le changer ne transfère aucune donnée. |
| `COPRO_FINANCE_DB_HOST` | `db` | Nom du service MariaDB sur le réseau privé. |
| `COPRO_FINANCE_DB_PORT` | `3306` | Port interne de MariaDB. |
| `COPRO_FINANCE_DB_PASSWORD_FILE` | `/run/secrets/application` | Fichier du mot de passe lu par le portail. |
| `MARIADB_DATABASE` et `MARIADB_USER` | `copro_finance` | Reprennent `COPRO_FINANCE_DB_NAME` et `COPRO_FINANCE_DB_USER` pour initialiser MariaDB. |
| `MARIADB_PASSWORD_FILE` | `/run/secrets/application` | Fichier du mot de passe applicatif lu par MariaDB. |
| `MARIADB_ROOT_HOST` | `localhost` | Restreint le compte de maintenance au conteneur MariaDB. |
| `MARIADB_ROOT_PASSWORD_FILE` | `/run/db-admin/root` | Mot de passe de maintenance inaccessible au portail. |
| `COPRO_FINANCE_SECRETS_DIR` | `./var` sur les anciens modèles | Dossier des secrets externes des installations antérieures à la 1.5.6. Conservez-le. |
| `COMPOSE_PATH_SEPARATOR` | `:` sur les anciens modèles Linux | Sépare les deux fichiers d’un ancien projet MariaDB. |

</details>

[Image Docker](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) · [Guide complet](docs/docker.md) · [Sauvegardes et volumes](docs/docker.md#conservation-et-maintenance)

## Mettre à jour une installation classique

**Administration → Maintenance → Vérifier maintenant → Mettre à jour**. Gardez l’onglet ouvert jusqu’à la fin, puis cliquez sur **Actualiser le portail**. Une sauvegarde des exercices et des pièces est vérifiée avant le remplacement des fichiers.

Chaque vérification manuelle interroge GitHub. La recherche automatique se fait à la première visite d’un membre connecté toutes les 24 h. [Alertes par e-mail](docs/wiki/maintenance.md#e-mails-aux-administrateurs) · [Mises à jour automatiques](docs/wiki/maintenance.md#correctifs-automatiques-quotidiens)

### Depuis un terminal SSH

Depuis le **dossier public** de l’installation Linux, appliquez la dernière version compatible.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Pour vérifier sans installer, remplacez `--apply` par `--check`. Depuis le **dossier privé** qui contient `bin/` et `app/`, utilisez directement `php bin/update.php --check` ou `php bin/update.php --apply`.

<details>
<summary><strong>Anciennes versions et migration des tables SQLite ou MariaDB</strong></summary>

Depuis la série 1.4.x, utilisez la [commande de secours](docs/wiki/maintenance.md#commande-de-secours) après sauvegarde. Depuis la 1.3.x, le carnet de contacts nécessite la migration 021.

Si les notes de version demandent une migration, suivez le [guide de migration et de retour arrière](docs/wiki/maintenance.md#migrer-les-tables-du-portail). Sauvegardez l’installation, suspendez les accès et les tâches planifiées, puis rattachez la configuration et le stockage au nouveau dossier privé. Vérifiez la base ciblée avant d’y exécuter la commande.

```bash
php bin/finance.php init && php bin/finance.php check
```

Vérifiez que `integrity` vaut `ok` et `foreignKeys` vaut `0` avant la remise en service. Les tables WordPress restent séparées.

</details>

**Vous utilisez Docker ?** Suivez la [procédure de mise à jour de l’image](docs/docker.md#mise-à-jour-de-limage) pour conserver les volumes et les secrets.

## Le portail en images

Le conseil syndical peut rapprocher une facture de son budget, retrouver la page du justificatif et poser une question au syndic. Les copropriétaires consultent le bilan après publication. **Toutes les captures utilisent des données fictives.**

[![Tableau de bord de la résidence avec budget voté, dépenses et répartition par poste](docs/captures/portail/vue-ensemble.png)](docs/captures/portail/vue-ensemble.png)

| [Suivre les dépenses](docs/wiki/comptes.md) | [Contrôler les justificatifs](docs/wiki/import-et-publication.md) |
|:---|:---|
| [![Dépenses par poste avec accès aux factures](docs/captures/portail/depenses.png)](docs/captures/portail/depenses.png) | [![Pièces et propositions de lecture des PDF](docs/captures/portail/documents.png)](docs/captures/portail/documents.png) |

La lecture des PDF et des scans se fait dans le navigateur. Avant de partager une copie, vérifiez les montants et [masquez les informations personnelles](docs/wiki/masques.md) sur chaque page conservée.

<details>
<summary><strong>Budgets, comparatifs, revue des comptes et travaux</strong></summary>

| Budget par poste | Comparatif sur trois exercices |
|:---|:---|
| [![Budget prévu et consommé](docs/captures/portail/budgets.png)](docs/captures/portail/budgets.png) | [![Évolution des charges sur trois exercices](docs/captures/portail/comparatifs.png)](docs/captures/portail/comparatifs.png) |
| **Questions à examiner** | **Chantiers en cours** |
| [![Questions et justificatifs attendus](docs/captures/portail/revue.png)](docs/captures/portail/revue.png) | [![Devis et factures par chantier](docs/captures/portail/travaux.png)](docs/captures/portail/travaux.png) |

</details>

<details>
<summary><strong>Actions du conseil syndical et carnet de contacts</strong></summary>

| [Suivre les décisions](docs/wiki/coordination.md) | [Partager ses coordonnées](docs/wiki/acces.md#partager-ses-coordonnées) |
|:---|:---|
| [![Tableau des actions du conseil syndical](docs/captures/portail/actions.png)](docs/captures/portail/actions.png) | [![Fiches de contact fictives](docs/captures/portail/contacts.png)](docs/captures/portail/contacts.png) |

</details>

<details>
<summary><strong>Vue sur téléphone et assistant d’installation</strong></summary>

<p align="center">
  <a href="docs/captures/portail/mobile.png"><img src="docs/captures/portail/mobile.png" width="23%" alt="Indicateurs sur téléphone"></a>
  &nbsp;
  <a href="docs/captures/portail/installation.png"><img src="docs/captures/portail/installation.png" width="73%" alt="Choix entre SQLite et MariaDB"></a>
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

### Comptes WordPress

Le portail fonctionne avec des comptes locaux ou avec [Copro Finance Connect](https://github.com/MikaPST/copro-finance/releases/latest/download/copro-finance-connect.zip). Lors d’une nouvelle liaison, le compte WordPress qui la crée et la confirme devient administrateur principal. Les autres administrateurs WordPress sont sans accès par défaut.

[Relier WordPress](docs/installation.md#copro-finance-connect) · [Attribuer un profil individuel](docs/wiki/acces.md#attribuer-un-profil-individuel) · [Gérer les départs](docs/wiki/acces.md#départ-dun-membre-wordpress)

### Assistant IA facultatif

Le [serveur MCP](docs/wiki/assistants.md) permet de choisir, par membre et par fonction, entre lecture, proposition à valider et ajout dans un brouillon. Un assistant autorisé à lire un PDF peut en recevoir **l’intégralité**. La revue finale, les envois au syndic et la publication restent humains.

<details>
<summary><strong>Exemple de droits pour un assistant IA</strong></summary>

<p align="center"><a href="docs/captures/portail/mcp.png"><img src="docs/captures/portail/mcp.png" width="520" alt="Droits distincts par fonctionnalité pour un compte fictif du conseil"></a></p>

</details>

## Ressources

- **Utilisation** · [Premiers pas](docs/wiki/demarrer.md) · [Guide complet](docs/utilisation.md) · [FAQ](docs/wiki/questions.md) · [Wiki](docs/wiki/README.md)
- **Administration** · [Installation](docs/installation.md) · [Sauvegardes](docs/wiki/maintenance.md) · [E-mails](docs/exploitation.md#messagerie-smtp) · [Sécurité](docs/securite.md)
- **Projet** · [Nouveautés](CHANGELOG.md) · [Contribuer](CONTRIBUTING.md) · [API](docs/api.md) · [Signaler un problème](https://github.com/MikaPST/copro-finance/issues) · [Signalement confidentiel](SECURITY.md)

Portail sous [AGPL 3.0](LICENSE) · Extension WordPress sous [GPL 2.0 ou ultérieure](wordpress-integration/copro-finance-connect/LICENSE.txt) · [Crédits et licences](NOTICE.md)
