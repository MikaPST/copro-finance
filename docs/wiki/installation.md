[Wiki](README.md) · **English** · [Français](installer.md)

# Install the portal

Already running Copro Finance? Go to [accounts](access.md) or [updates](maintenance.en.md#update-an-installation). For a new installation, decide where to run the portal, then choose a database and a sign-in method.

| Hosting | Start with |
|---|---|
| Web hosting with 64-bit PHP 8.5 | [Standard installation](../../README.md#standard-installation) and the portal ZIP |
| Linux amd64 containers | [Docker commands and Compose files](../../README.md#docker) |

Download files from the [latest stable release](https://github.com/MikaPST/copro-finance/releases/latest). Compare each download with its matching SHA-256 checksum. Stop if they differ. The smaller **Copro Finance Connect** ZIP is the optional WordPress plugin.

## Choose storage

[![Setup wizard showing the storage options](../captures/portail/installation-en.png)](../captures/portail/installation-en.png)

- **SQLite** works well for occasional edits on one web instance with a local disk and reliable file locking.
- **MariaDB** suits frequent simultaneous edits. On a standard installation, provide MariaDB 10.11 or later with a dedicated empty database and a user limited to it.

Docker sets the engine at startup. For an existing installation, plan a [transfer of financial years](maintenance.en.md#transfer-financial-years) before switching databases.

## Standard installation

1. Check the [PHP requirements in French](../installation.md#assistant-de-première-installation). Extract the portal ZIP into a private directory. Point the HTTPS document root at its `public/` subdirectory. Disable page caching for the portal.
2. From the private application root, run `php bin/install.php prepare` as the site account. Keep the installation code private. [File manager instructions in French](../installation.md#obtenir-le-code-dinstallation) cover hosting without shell access.
3. Visit the HTTPS domain. Confirm the [language](languages.md), enter the code and select storage. Enter the dedicated database settings if using MariaDB.

## Docker installation

Start in a dedicated directory. Use [the Docker quick start](../../README.md#docker) for a single container or save the SQLite or MariaDB Compose file as `compose.yaml`. With Compose, run these two commands.

```sh
docker compose up -d --wait
docker compose exec web copro-code
```

With the documented single container, use `docker exec copro-finance copro-code`. Keep the code private. Open [localhost on port 8080](http://localhost:8080/) on the host, or use its private IPv4 address from a trusted local network. HTTP carries credentials and documents in clear text. Restrict access to trusted clients. For public access or WordPress, configure an HTTPS reverse proxy and the [public address and trusted proxy settings](../../README.md#docker-settings).

## Finish the wizard

1. Confirm the language. For local accounts, create the first administrator. For WordPress, [connect the plugin](access.md#connect-wordpress) and test the connection.
2. Check the address, storage and sign-in method. Confirm within ten minutes. Run the check again if you change anything.
3. Sign in, open **Administration → Residence** and verify access before adding real documents. With Compose, run `docker compose exec web php docker/smoke.php`.

If setup stops, keep the storage, configuration and installation markers together. Review the [recovery instructions in French](../installation.md#obtenir-le-code-dinstallation) before trying again.

[Contents](README.md) · [Languages and exports →](languages.md)
