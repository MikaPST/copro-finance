[Wiki](README.md) · **English** · [Français](maintenance.md)

# Back up, restore and update

Choose [transfer](#transfer-financial-years) to move selected years, [full backup](#back-up-the-whole-portal) to recover an installation, or [update](#update-an-installation) to change software versions. The installation ZIP contains the software. Store residence data separately.

## Which version do I need?

The portal and its optional WordPress plugin have independent versions. For the [1.6.1 release](https://github.com/MikaPST/copro-finance/releases/tag/v1.6.1), use the following pair.

| Component | Version in this release | Where to update |
|---|---|---|
| Copro Finance | 1.6.1 | **Administration → Maintenance**, or the Docker host |
| Copro Finance Connect | 1.6.2 | **WordPress → Plugins** on the connected site |

A portal using local accounts needs only the first row. The change from portal 1.6.0 to 1.6.1 requires no schema migration or reimport. [Language settings](languages.md) are independent in the two applications.

## Transfer financial years

1. As administrator, open **Administration → Financial years** and create a backup of the selected years. Each selected PDF includes all its versions. Omitting a PDF preserves the accounting entries and removes links to it from the copy.
2. Review the summary. Generate a password or use one of at least 12 characters. Store it separately from the encrypted `.zip.sealed` file, which may contain private council exchanges.
3. On the destination portal, import and verify the backup with its password. Check the preview. Years already present are excluded.
4. Choose the years and PDFs, confirm import as drafts and compare dates, totals and several source pages. Keep the original portal until checks finish.
5. Set up users and permissions before publishing. Accounts, sessions, email settings, AI access and active sharing links stay outside the transfer.

Use this process to [change database engines](installation.md#choose-storage). If the upload exceeds server limits, see the [command-line transfer guide in French](../exploitation.md#transfert-en-ligne-de-commande).

## Back up the whole portal

Agree on an independent private location, frequency, authorized operators and recovery time. Alert on failures. Check the last backup under **Maintenance**.

- Take a consistent backup of the database, private storage including `.languages/`, document vault and required originals. A live copy of the SQLite database file alone can be incomplete.
- Preserve the exact software version, protected configuration, accounts, secrets and WordPress connection details. Keep the private storage and tracking key for ongoing PDF reviews.
- For Docker, retain persistent mounts and private project files. Use a consistent MariaDB backup or a controlled shutdown before copying database files.

Restore to an isolated environment with outgoing mail, integrations and scheduled jobs disabled. Check integrity, sign-in, permissions, a known year and several PDF pages before switching traffic. Keep the previous backup until recovery is verified.

## Update an installation

Review the [release notes](https://github.com/MikaPST/copro-finance/releases) and back up first. On the first authenticated visit after 24 hours, the portal checks GitHub. An automatic check that failed can retry after 15 minutes. Administrators can use **Check now** at any time once the current check finishes. The status shows when the last check ran.

### Standard installation

Select **Administration → Maintenance → Check now**. Review the target and choose **Update**. Confirm changes of series explicitly. The portal checks compatibility, verifies the package and creates a private backup before replacing files. Schema changes require a [manual migration](#database-migrations).

Leave the tab open. Check progress, then refresh the portal and verify the installed version. If you close the tab during preparation, resume within 15 minutes. After expiry or a package change, check again and confirm the new request. For changed application files or a failed check, resolve the cause before retrying.

### Email notifications

Configure SMTP under **Connected services** and send a test. Under **Maintenance**, choose availability alerts and successful installation messages independently. Active administrators receive at most one email per event and version. Availability alerts apply when automatic installation is off or the release changes series.

### Automatic patches

For a standard installation, automatic patching is optional and disabled by default. To enable it, authorize same-series patches in **Maintenance** and schedule the following command daily at a quiet time. Replace the path with the private installation path. Use the site account, PHP 8.5 and the same environment as the portal.

```sh
php /path/to/copro-finance/bin/update.php --scheduled
```

An independent optional worker can continue a requested update after the browser closes. Schedule `php /path/to/copro-finance/bin/update.php --worker` every minute if needed. The regular visitor-triggered check works without either job.

### SSH update

From the private application directory, use the site account. Check the target first.

```sh
php bin/update.php --check
```

After reviewing the release and your backup, run the update and the integrity check.

```sh
php bin/update.php --apply && php bin/finance.php check
```

For the Linux installer’s public directory with a linked `index.php`, the equivalent update command is below.

```sh
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Older 1.4.x installations need the SSH route to change series. For earlier versions, check the intermediate migration requirements in the [historical release notes](https://github.com/MikaPST/copro-finance/releases).

### Database migrations

Only follow this procedure when required by the release. Pause access, writes and scheduled jobs. Take a consistent full backup. Extract the verified target ZIP to a new private directory and reconnect the existing configuration and storage. Confirm the exact SQLite path or MariaDB database before proceeding. A blank configuration can create an empty database.

```sh
php bin/finance.php init && php bin/finance.php check
```

The initialization command applies missing SQL migrations. Check `integrity` is `ok` and `foreignKeys` is `0`. Verify accounts, a known year and its documents. Switch the domain to the new `public/` or update the Linux installer’s links, including `index.php` and `assets`. Restore scheduled jobs with the correct paths.

If the migration fails, stay in maintenance mode. Restore the matching database, files, configuration and application version as one set. Leave the migration history intact.

### Docker

The portal reports available updates. On the Docker host, back up persistent data and pull the image.

```sh
docker pull ghcr.io/mikapst/copro-finance:latest
```

Pulling downloads the image. Recreate the container using your original deployment method, mounts, ports, variables and secrets. For Compose, keep the same project and update any pinned image tag first. Verify the running version and data. See [Docker settings](../../README.md#docker-settings) and the [host procedure in French](../docker.md#mise-à-jour-de-limage).

### WordPress plugin

Update **Copro Finance Connect** under **Plugins** or upload its new ZIP and replace the installed version in place. Keep the plugin active. Deactivating it deletes the connection. Check the active version in WordPress and test a sign-in. [Check the access rules](access.md#connect-wordpress).

[← AI assistants](ai-assistants.md) · [Contents](README.md) · [FAQ →](faq.md)
