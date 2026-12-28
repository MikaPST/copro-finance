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
| Docker Compose | [Sur ce PC](#sur-ce-pc) · [Réseau local HTTP](#réseau-local-en-http) · [Reverse proxy HTTPS](#https-derrière-un-reverse-proxy) |
| Autres options Docker | [MariaDB](#compose-avec-mariadb) · [Docker sans Compose](#docker-sans-compose) · [Variables](#variables-docker) |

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

**Première installation** · Linux amd64, Bash, `curl` et Docker Compose v2 récent. Copiez **un seul bloc** dans le terminal de la machine Docker. Pour un portail existant, suivez le [guide de mise à jour](docs/docker.md#mise-à-jour-de-limage).

#### Compose avec SQLite

Chaque bloc crée le dossier privé `copro-finance/`, télécharge la dernière version stable et affiche le code d’installation. Gardez ce code privé et saisissez-le dans l’assistant.

##### Sur ce PC

Pour utiliser le portail uniquement sur la machine Docker, ouvrez [http://127.0.0.1:8080](http://127.0.0.1:8080/) après le démarrage. Choisissez **Comptes locaux**.

```bash
mkdir -m 700 copro-finance && cd ./copro-finance &&
curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml &&
docker compose up -d --wait &&
docker compose exec web copro-code
```

##### Réseau local en HTTP

Pour accéder au portail depuis un autre poste, saisissez l’IPv4 privée du serveur Docker, par exemple `192.168.1.20`. Ouvrez l’adresse affichée et choisissez **Comptes locaux**.

**HTTP transmet en clair le code, les mots de passe et les documents.** Limitez le port `8589` aux postes autorisés du [réseau privé](docs/docker.md#ouvrir-le-portail-en-http-sur-le-réseau-local). Ne l’exposez jamais à Internet.

```bash
(
  set -e
  read -rp 'IPv4 privée du serveur Docker > ' ip
  [[ $ip =~ ^(10\.[0-9]{1,3}|172\.(1[6-9]|2[0-9]|3[01])|192\.168)(\.[0-9]{1,3}){2}$ ]] ||
    { echo 'Adresse IPv4 privée attendue.' >&2; exit 1; }
  mkdir -m 700 copro-finance
  cd ./copro-finance
  curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml
  printf '%s\n' "COPRO_FINANCE_BIND_IP=$ip" "COPRO_FINANCE_PORT=8589" \
    "COPRO_FINANCE_PORTAL=http://$ip:8589" "COPRO_FINANCE_ALLOW_HTTP_LAN=1" > .env
  docker compose up -d --wait
  echo "Ouvrez http://$ip:8589"
  docker compose exec web copro-code
)
```

##### HTTPS derrière un reverse proxy

Pour **WordPress**, le **serveur MCP** ou un accès depuis Internet, [configurez le proxy inverse](docs/docker.md#ouvrir-le-portail-en-https) sur la machine Docker. Il reçoit le trafic HTTPS sur le port `443` avec le certificat du domaine et le transmet à `http://127.0.0.1:8080`. Conservez `Host` et `Authorization`, puis remplacez `X-Forwarded-Proto` par `https`.

Saisissez le domaine seul, par exemple `finance.example.org`, puis l’IPv4 du proxy **vue par Apache**, sans `/32`. Avec Docker, il peut s’agir de la passerelle du réseau.

```bash
(
  set -e
  read -rp 'Domaine du portail > ' domaine
  read -rp 'IPv4 du proxy vue par Apache > ' proxy
  [[ $domaine =~ ^[a-zA-Z0-9-]+(\.[a-zA-Z0-9-]+)+$ && $proxy =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] ||
    { echo 'Vérifiez le domaine et l’adresse IPv4 du proxy.' >&2; exit 1; }
  mkdir -m 700 copro-finance
  cd ./copro-finance
  curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml
  printf '%s\n' "COPRO_FINANCE_PORTAL=https://$domaine" "COPRO_FINANCE_PROXY_CIDR=$proxy/32" > .env
  docker compose up -d --wait
  echo "Ouvrez https://$domaine"
  docker compose exec web copro-code
)
```

#### Compose avec MariaDB

**Pour les saisies simultanées fréquentes.** Le service `prepare` génère les mots de passe de la base privée, puis s’arrête. Pour le réseau local ou HTTPS, reprenez le bloc correspondant ci-dessus et remplacez uniquement `/download/compose.yaml` par `/download/compose.mariadb.yaml` dans l’URL. Pour ce PC, utilisez directement ce bloc.

```bash
mkdir -m 700 copro-finance && cd ./copro-finance &&
curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.mariadb.yaml &&
docker compose up -d --wait &&
docker compose exec web copro-code
```

Ouvrez [http://127.0.0.1:8080](http://127.0.0.1:8080/) sur la machine Docker et saisissez le code affiché.

#### Docker sans Compose

Un seul `docker run` démarre le portail avec SQLite et crée le volume persistant.

```bash
docker run -d --name copro-finance --pull=always --restart unless-stopped --init \
  --read-only --cap-drop ALL --security-opt no-new-privileges:true \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=256m,mode=1777 \
  -p 127.0.0.1:8080:8080 -v copro-finance-data:/var/lib/copro-finance \
  ghcr.io/mikapst/copro-finance:latest
```

Une fois [l’assistant](http://127.0.0.1:8080/) ouvert, affichez le code en privé.

```bash
docker exec copro-finance copro-code
```

#### Variables Docker

Les blocs réseau local et HTTPS créent le fichier `.env` à côté de `compose.yaml`. Consultez les exemples [SQLite](https://github.com/MikaPST/copro-finance/blob/main/.env.example) et [MariaDB](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example). Pour [changer l’adresse d’un portail existant](docs/docker.md#changer-ladresse-dun-portail-existant), mettez aussi à jour sa configuration privée.

| Variable du fichier `.env` | Par défaut | Effet et exemple |
|---|---|---|
| `COPRO_FINANCE_BIND_IP` | `127.0.0.1` | Adresse de la machine Docker sur laquelle Compose publie le port. |
| `COPRO_FINANCE_PORT` | `8080` | Port publié sur cette adresse. Choisissez `8090` si le port est occupé. |
| `COPRO_FINANCE_PORTAL` | `http://127.0.0.1:<port>` | Adresse utilisée par les membres. Pour HTTPS, indiquez par exemple `https://finance.example.org` sans barre finale. |
| `COPRO_FINANCE_ALLOW_HTTP_LAN` | `0` | Avec `1`, autorise HTTP sur l’IPv4 privée indiquée dans `COPRO_FINANCE_PORTAL`, pour les comptes locaux uniquement. |
| `COPRO_FINANCE_PROXY_CIDR` | `127.0.0.1/32` | Adresse du proxy autorisé à signaler HTTPS à Apache. Utilisez son adresse réelle, par exemple `192.0.2.10/32`. |
| `COPRO_FINANCE_IMAGE` | Version de la livraison | Image du portail. `ghcr.io/mikapst/copro-finance:latest` suit les versions stables lors du prochain téléchargement. |
| `COPRO_FINANCE_DB_NAME` | `copro_finance` | Nom de la base MariaDB. À choisir avant la première installation. |
| `COPRO_FINANCE_DB_USER` | `copro_finance` | Compte applicatif MariaDB. À choisir avant la première installation. |
| `COMPOSE_FILE` | `compose.yaml` | Fichier à lancer. Avec les deux fichiers du dépôt, indiquez `compose.mariadb.yaml` pour une nouvelle instance MariaDB. |

<details>
<summary><strong>Variables internes, secrets et compatibilité des anciens projets</strong></summary>

Ces paramètres sont fournis par l’image et les modèles. Pour les remplacer, adaptez la section `environment` du service ou utilisez `docker run -e`. Gardez les mots de passe hors du fichier `.env`.

| Variable | Valeur habituelle | Rôle |
|---|---|---|
| `COPRO_FINANCE_DOCKER` | `1` | Active le mode conteneur. |
| `COPRO_FINANCE_CONFIG` | `/var/lib/copro-finance/local.php` | Configuration privée de l’installation. |
| `COPRO_FINANCE_STORAGE` | `/var/lib/copro-finance/storage` | Bases locales, pièces et sauvegardes. |
| `COPRO_FINANCE_INSTALL_TOKEN_FILE` | `/var/lib/copro-finance/installation.key` | Code d’installation. Un secret existant monté dans `/run/secrets/installation` reste prioritaire par défaut. |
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
