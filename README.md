<div align="center">
  <h1><img src="docs/captures/copro-finance.png" alt="Copro Finance" width="100%"></h1>
  <p><strong>English</strong> &nbsp;·&nbsp; <a href="docs/README.fr.md" lang="fr">Français</a></p>
  <p><strong>Track your building’s finances, from individual invoices to the annual general meeting.</strong><br>
  An open-source portal for condominium associations. Host it on your own server, with or without WordPress.</p>
  <p>
    <a href="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml"><img alt="Distribution tests" src="https://github.com/MikaPST/copro-finance/actions/workflows/distributions.yml/badge.svg?branch=main"></a>
    <a href="https://github.com/MikaPST/copro-finance/releases/latest"><img alt="Portal version" src="docs/badges/version.svg"></a>
    <a href="LICENSE"><img alt="Portal license, AGPL 3.0 only" src="docs/badges/licence.svg"></a>
  </p>
  <p>
    <a href="docs/installation.md"><img alt="64-bit PHP 8.5" src="docs/badges/php.svg"></a>
    <a href="docs/stockage.md"><img alt="SQLite or MariaDB" src="docs/badges/stockage.svg"></a>
    <a href="#docker"><img alt="Docker image for Linux amd64" src="docs/badges/docker.svg"></a>
    <a href="docs/wiki/access.md#connect-wordpress"><img alt="Optional plugin for WordPress 6.4 and later" src="docs/badges/wordpress.svg"></a>
  </p>
  <p>
    <a href="#install-copro-finance"><strong>Install</strong></a> &nbsp;·&nbsp;
    <a href="#update-a-standard-installation"><strong>Update</strong></a> &nbsp;·&nbsp;
    <a href="#screenshots">Screenshots</a> &nbsp;·&nbsp;
    <a href="docs/wiki/README.md">Wiki</a> &nbsp;·&nbsp;
    <a href="https://github.com/MikaPST/copro-finance/releases/latest">Downloads</a>
  </p>
</div>

<p align="center">
  <a href="docs/captures/portail/vue-ensemble-en.png"><img width="67%" src="docs/captures/portail/vue-ensemble-en.png" alt="Desktop dashboard showing the budget, expenses and spending by category"></a>
  &nbsp;
  <a href="docs/captures/portail/mobile-en.png"><img width="29%" src="docs/captures/portail/mobile-en.png" alt="Financial overview on a phone"></a>
</p>

## Install Copro Finance

Choose one method for a **new installation**. Each uses the latest stable release. [SQLite works well on a single server](docs/wiki/installation.md#choose-storage). MariaDB is optional.

**[Languages](docs/wiki/languages.md)** · English, French, Italian, Spanish, German and Portuguese. Choose the default during setup. In **My profile**, members can select their own language for the portal. Copro Finance Connect follows each user’s WordPress language. Existing installations start in French.

PDF reports and spreadsheets use your profile language. Original documents and text entered by members stay in their original language.

| Environment | Quick start |
|:---|:---|
| PHP 8.5 hosting | [Linux over SSH](#standard-installation) · [Without a terminal](docs/wiki/installation.md#standard-installation) |
| Docker | [Docker CLI](#docker) · [Compose and MariaDB](#docker-compose) · [Settings](#docker-settings) |

### Standard installation

Connect over SSH as the site owner and open the **web root of your HTTPS domain**. You need Bash, [64-bit PHP 8.5 with the required extensions](docs/installation.md), `curl`, `unzip` and `sha256sum`. Check that the names `index.php` and `assets` are available and your host allows symbolic links.

```bash
(
  f=$(mktemp) && trap 'rm -f -- "$f"' EXIT &&
  curl -qfsSLo "$f" \
    https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh &&
  sha256_script=907dbf113ebb03226a739dd33faab5f2fecf9443bc11006d5cbafd956bc2fa80 &&
  printf '%s  %s\n' "$sha256_script" "$f" | sha256sum -c - && bash "$f"
)
```

Save the private path shown in your terminal. Open your domain over HTTPS and enter the installation code. Choose SQLite or MariaDB, then [local accounts](docs/wiki/access.md#create-a-local-account) or [WordPress](#wordpress-accounts).

The checksum above verifies the [Linux installer](https://github.com/MikaPST/copro-finance/blob/main/bin/install-linux.sh). The installer checks the latest stable ZIP separately and removes temporary files.

<details>
<summary><strong>Shared hosting, existing files and symbolic links</strong></summary>

- The application and its data stay in a private directory under `$HOME`, outside the web root. PHP needs access to it and your host must support symbolic links.
- The installer preserves existing `.htaccess`, `.user.ini`, `.well-known/` and `robots.txt` files or directories.
- If your host provides `.htaccess`, compare it with the [portal rules](public/.htaccess) and disable page caching. If the default page still appears, open `/index.php`.

</details>

<details>
<summary><strong>Alternative installation without symbolic links or SSH</strong></summary>

#### Using a configurable document root

Run this block in a **private directory** outside the web root. It creates `copro-finance/`, verifies the ZIP, prepares the installation code and removes the downloads. It stops if the directory already exists.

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

**Without a terminal**, download `Copro-Finance-<version>.zip` from the [latest stable release](https://github.com/MikaPST/copro-finance/releases/latest). Verify its checksum, extract it to a private directory and [create the code in your file manager](docs/installation.md#obtenir-le-code-dinstallation).

In both cases, point your HTTPS domain only to `copro-finance/public/`. Find the code in `config/installation.key`.

</details>

### Docker

**Linux amd64 · Built-in SQLite · HTTP on port 8080.** Start in an empty directory dedicated to the portal. The container creates the subdirectories. You can skip the `.env` file.

**Using a NAS or another drive?** Set the storage path first, for example `export COPRO_FINANCE_DATA_DIR="/mnt/user/appdata/copro-finance"`. Otherwise, Docker uses the current directory. Avoid mounting your home directory.

```bash
docker run -d --name copro-finance --restart unless-stopped -u 0 \
  -p 8080:8080 \
  -v "${COPRO_FINANCE_DATA_DIR:-$PWD}:/var/lib/copro-finance" \
  ghcr.io/mikapst/copro-finance:latest
```

Open **`http://SERVER-IP:8080`** or [http://localhost:8080](http://localhost:8080/) on the Docker host. The wizard saves the address you confirm. Run `docker exec copro-finance copro-code` to display the private installation code.

**Port already in use?** Replace `-p 8080:8080` with `-p 8589:8080 -e COPRO_FINANCE_PORT=8589` to use port 8589. The container still listens on `8080`.

Docker creates the host directory if it is missing. The image prepares **`config/`**, **`documents/`** and **`storage/`** inside it. SQLite uses `storage/finance.sqlite`. Keep the container path `/var/lib/copro-finance` unchanged.

With `-u 0` the launcher can prepare the directories before switching to `www-data` for Apache and PHP. For permission errors, run `docker logs --tail 20 copro-finance`. [Updating an existing installation](docs/wiki/maintenance.en.md#docker).

**HTTP sends data in plain text.** The command publishes the port on all interfaces. Restrict access to a trusted private network. For internet access or WordPress, use an [HTTPS reverse proxy](docs/docker.md#ouvrir-le-portail-en-https). You can also [switch to HTTPS after installation](docs/docker.md#changer-ladresse-dun-portail-existant).

#### Docker Compose

Save [compose.yaml](https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml) in the project directory and run this command there.

```bash
docker compose up -d
```

To change the port or storage location before the first start, add only the settings you need to `.env` next to `compose.yaml`.

```dotenv
COPRO_FINANCE_PORT=8589
COPRO_FINANCE_DATA_DIR=/mnt/user/appdata/copro-finance
```

For existing installations, keep the current port and mounts.

Run `docker compose exec web copro-code` to display the code and `docker compose logs web` to check for errors. For **MariaDB**, save the [standalone MariaDB template](https://github.com/MikaPST/copro-finance/releases/latest/download/compose.mariadb.yaml) as `compose.yaml`. It creates the database passwords and volumes.

#### Docker settings

**All settings below are optional.** With Compose, put them in `.env` next to your YAML file. With `docker run`, use `export` for the host directory and `-e NAME=value` for container settings. [SQLite example](https://github.com/MikaPST/copro-finance/blob/main/.env.example) · [MariaDB example](https://github.com/MikaPST/copro-finance/blob/main/.env.mariadb.example).

| Variable | Default | Purpose |
|---|---|---|
| `COPRO_FINANCE_PORT` | `8080` | Set only when using a different host port. With `docker run`, use the same number on the left of `-p`. |
| `COPRO_FINANCE_BIND_IP` | `0.0.0.0` | Compose bind address. Set `127.0.0.1` for host-only access. With `docker run`, use `-p 127.0.0.1:8080:8080`. |
| `COPRO_FINANCE_DATA_DIR` | Current directory or Compose project directory | Absolute storage path on the host. For `docker run`, set it in your shell first. Compose also reads `.env`. |
| `COPRO_FINANCE_PORTAL` | `auto` | Address confirmed during setup. For an HTTPS proxy, set the public URL, for example `https://finance.example.org`. |
| `COPRO_FINANCE_ALLOW_HTTP_LAN` | `1` in automatic mode | `0` restricts HTTP to loopback. For `docker run` with an explicit private HTTP address, set `1`. |
| `COPRO_FINANCE_PROXY_CIDR` | `127.0.0.1/32` | Trusted proxy address as seen by the container. |
| `COPRO_FINANCE_IMAGE` | Template version | Compose image. To follow the latest stable release, set `ghcr.io/mikapst/copro-finance:latest` in `.env`. Run the [web service update](docs/docker.md#mise-à-jour-de-limage) on the host. |
| `COPRO_FINANCE_DB_NAME` | `copro_finance` | MariaDB database name at first setup. |
| `COPRO_FINANCE_DB_USER` | `copro_finance` | MariaDB account for the portal. |
| `COMPOSE_FILE` | `compose.yaml` | Alternative Compose file, for example `compose.mariadb.yaml`. |

<details>
<summary><strong>Internal variables, secrets and compatibility with earlier versions</strong></summary>

The image and templates supply these settings. To override them, edit the service’s `environment` section or use `docker run -e`. Keep passwords outside `.env`.

| Variable | Typical value | Purpose |
|---|---|---|
| `COPRO_FINANCE_DOCKER` | `1` | Enables container mode. |
| `COPRO_FINANCE_CONFIG` | `/var/lib/copro-finance/config/local.php` | Private installation settings. |
| `COPRO_FINANCE_STORAGE` | `/var/lib/copro-finance/storage` | Local database, accounts and backups. The adjacent `documents` directory holds supporting documents. |
| `COPRO_FINANCE_INSTALL_TOKEN_FILE` | `/var/lib/copro-finance/config/installation.key` | Installation code. An existing secret mounted at `/run/secrets/installation` takes precedence by default. |
| `COPRO_FINANCE_DB_DRIVER` | `sqlite` or `mariadb` | SQLite is built in. The MariaDB template selects MariaDB. With `docker run`, `COPRO_FINANCE_DB_HOST` selects MariaDB and requires a database name, user and password file. Existing data stays in its original database. |
| `COPRO_FINANCE_DB_HOST` | `db` in Compose | MariaDB service name on the private network. |
| `COPRO_FINANCE_DB_PORT` | `3306` | Internal MariaDB port. |
| `COPRO_FINANCE_DB_PASSWORD_FILE` | `/run/secrets/application` | Password file read by the portal. |
| `MARIADB_DATABASE` and `MARIADB_USER` | `copro_finance` | Use `COPRO_FINANCE_DB_NAME` and `COPRO_FINANCE_DB_USER` to initialize MariaDB. |
| `MARIADB_PASSWORD_FILE` | `/run/secrets/application` | Application password file read by MariaDB. |
| `MARIADB_ROOT_HOST` | `localhost` | Limits the maintenance account to the MariaDB container. |
| `MARIADB_ROOT_PASSWORD_FILE` | `/run/db-admin/root` | Maintenance password file inaccessible to the portal. |
| `COPRO_FINANCE_SECRETS_DIR` | `./var` on older templates | Keep this external secrets directory for installations from before 1.5.6. |
| `COMPOSE_PATH_SEPARATOR` | `:` on older Linux templates | Separates the two files in a legacy MariaDB project. |

</details>

[Docker image](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) · [Full guide (FR)](docs/docker.md) · [Backups and volumes](docs/wiki/maintenance.en.md#back-up-the-whole-portal)

## Update a standard installation

In the portal, go to **Administration → Maintenance → Check now → Update**. Keep the tab open until the update completes, then select **Refresh the portal**. The portal backs up your financial years and documents and verifies the backup before replacing files.

Each manual check queries GitHub. Automatic checks run on the first signed-in visit every 24 hours. [Email alerts](docs/wiki/maintenance.en.md#email-notifications) · [Automatic updates](docs/wiki/maintenance.en.md#automatic-patches)

### Over SSH

From the Linux installation’s **web root**, apply the latest compatible release.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

To check without installing, replace `--apply` with `--check`. From the **private directory** containing `bin/` and `app/`, run `php bin/update.php --check` or `php bin/update.php --apply` directly.

<details>
<summary><strong>Older releases and SQLite or MariaDB migrations</strong></summary>

For 1.4.x, back up your installation and use the [recovery command](docs/wiki/maintenance.en.md#ssh-update). For 1.3.x, the contact directory requires migration 021.

If the release notes require a migration, follow the [migration and rollback guide](docs/wiki/maintenance.en.md#database-migrations). Back up the installation, pause access and scheduled jobs, then reconnect the configuration and storage to the new private directory. Verify the target database before running this command.

```bash
php bin/finance.php init && php bin/finance.php check
```

Check that `integrity` is `ok` and `foreignKeys` is `0` before restoring access. WordPress tables remain separate.

</details>

**Using Docker?** Follow the [image update procedure](docs/docker.md#mise-à-jour-de-limage) to keep your volumes and secrets.

## Screenshots

The board can compare invoices against the budget, find the relevant page of a supporting document and ask the property manager a question. Owners see the financial summary after publication. **All screenshots use fictional data.**

| [Track expenses](docs/wiki/finances.md) | [Review supporting documents](docs/wiki/documents.md) |
|:---|:---|
| [![Expenses by category with access to invoices](docs/captures/portail/depenses-en.png)](docs/captures/portail/depenses-en.png) | [![Documents and suggested entries from PDFs](docs/captures/portail/documents-en.png)](docs/captures/portail/documents-en.png) |

The browser processes PDFs and scans. Before sharing a copy, check the amounts and [redact personal information](docs/wiki/redaction.md) on every page you keep.

<details>
<summary><strong>Budgets, comparisons, account reviews and building works</strong></summary>

| Budget by category | Three-year comparison |
|:---|:---|
| [![Planned and actual spending](docs/captures/portail/budgets-en.png)](docs/captures/portail/budgets-en.png) | [![Expenses over three financial years](docs/captures/portail/comparatifs-en.png)](docs/captures/portail/comparatifs-en.png) |
| **Questions for review** | **Work in progress** |
| [![Questions and outstanding documents](docs/captures/portail/revue.png)](docs/captures/portail/revue.png) | [![Quotes and invoices by project](docs/captures/portail/travaux.png)](docs/captures/portail/travaux.png) |

</details>

<details>
<summary><strong>Board tasks and contact directory</strong></summary>

| [Track decisions](docs/wiki/council.md) | [Share contact details](docs/wiki/access.md#share-your-contact-details) |
|:---|:---|
| [![Tasks assigned to the board](docs/captures/portail/actions-en.png)](docs/captures/portail/actions-en.png) | [![Sample contact cards](docs/captures/portail/contacts.png)](docs/captures/portail/contacts.png) |

</details>

<details>
<summary><strong>Installation and WordPress integration</strong></summary>

<p align="center">
  <a href="docs/captures/portail/installation-en.png"><img width="64%" src="docs/captures/portail/installation-en.png" alt="Setup wizard"></a>
  &nbsp;
  <a href="docs/captures/portail/connect-en.png"><img width="31%" src="docs/captures/portail/connect-en.png" alt="WordPress settings for Copro Finance Connect"></a>
</p>

</details>

## Roles and access

| Role | Portal access |
|:---|:---|
| Administrator | Manages accounts, contacts and financial years. Approves publication of the accounts. |
| Board member | Reviews documents, prepares the financial review and tracks contracts, building works and savings. |
| Owner | Reads published summaries and authorized documents. Can edit their own contact card. |
| Property manager | Answers questions and sees the contact details shared with them. |

Documents stay private until explicitly shared. Editing a draft leaves the published summary unchanged.

The portal follows the browser’s theme. Select the moon or sun to save your preference in that browser, even after signing out.

### Local accounts

All members, including the first administrator, can change their first name, last name, sign-in email and password in [My profile](docs/wiki/access.md#my-profile). Contact details and sharing preferences are separate.

Go to **Administration → Residence → Manage users** to filter accounts by role or status and [create an account](docs/wiki/access.md#create-a-local-account). Only administrators can assign roles.

### WordPress accounts

Use local accounts or connect WordPress with [Copro Finance Connect](https://github.com/MikaPST/copro-finance/releases/latest/download/copro-finance-connect.zip). The WordPress account that creates and confirms a new connection becomes the primary administrator. Other WordPress administrators have no portal access by default.

[Connect WordPress](docs/wiki/access.md#connect-wordpress) · [Assign individual roles](docs/wiki/access.md#assign-an-individual-role) · [Remove access](docs/wiki/access.md#when-a-wordpress-member-leaves)

### Optional AI assistant

The [MCP server](docs/wiki/ai-assistants.md) lets you choose permissions per member and feature. Choose read-only access, proposals for approval or direct additions to a draft. An assistant with PDF access may receive **the entire document**. People retain responsibility for final review, messages to the property manager and publication.

<details>
<summary><strong>Sample AI assistant permissions</strong></summary>

<p align="center"><a href="docs/captures/portail/mcp.png"><img src="docs/captures/portail/mcp.png" width="520" alt="Feature permissions for a sample board member"></a></p>

</details>

## Resources

- **Getting started** · [First steps](docs/wiki/getting-started.md) · [User guide (FR)](docs/utilisation.md) · [FAQ](docs/wiki/faq.md) · [Wiki](docs/wiki/README.md)
- **Administration** · [Installation](docs/wiki/installation.md) · [Backups](docs/wiki/maintenance.en.md) · [Email](docs/wiki/maintenance.en.md#email-notifications) · [Security (FR)](docs/securite.md)
- **Project** · [Changelog](CHANGELOG.md) · [Contributing](CONTRIBUTING.md) · [API (FR)](docs/api.md) · [Report an issue](https://github.com/MikaPST/copro-finance/issues) · [Report a security issue privately](SECURITY.md)

Portal licensed under [AGPL 3.0 only](LICENSE) · WordPress plugin under [GPL 2.0 or later](wordpress-integration/copro-finance-connect/LICENSE.txt) · [Credits and licenses](NOTICE.md)
