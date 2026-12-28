# Installer Copro Finance avec Docker

Sur Linux amd64, utilisez Docker Compose v2 récent avec la commande `up --wait`. Pour une **nouvelle installation**, créez un dossier privé vide et choisissez un seul fichier. Les [commandes du README](../README.md#docker) font ces étapes en un seul copier-coller.

Pour un **portail existant**, gardez les fichiers en place et suivez la [mise à jour de l’image](#mise-à-jour-de-limage). Remplacer un modèle ne migre ni les données ni les mots de passe.

## SQLite avec Compose

Une instance web et une base intégrée pour les saisies courantes.

```sh
curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.yaml
```

## MariaDB avec Compose

Pour les saisies simultanées fréquentes, ce modèle autonome inclut MariaDB sur un réseau privé. Le conteneur `prepare` sans réseau initialise les mots de passe puis s’arrête avec le code 0. Le portail attend que la base réponde.

```sh
curl -fsSLo compose.yaml https://github.com/MikaPST/copro-finance/releases/latest/download/compose.mariadb.yaml
```

## Terminer l’installation

Sur un serveur distant ou pour une liaison WordPress, [préparez HTTPS](#ouvrir-le-portail-en-https) avant de valider l’assistant. Les [variables du fichier .env](../README.md#variables-docker) sont facultatives. Depuis le dossier contenant le modèle choisi, exécutez les deux commandes suivantes.

```sh
docker compose up -d --wait &&
docker compose exec web copro-code
```

1. Copiez le code affiché en privé. La première commande ne l’imprime jamais. Vous pouvez relancer la seconde jusqu’à l’installation.
2. Ouvrez votre domaine ou [le portail sur la machine Docker](http://127.0.0.1:8080/). Saisissez le code, choisissez les comptes locaux ou [WordPress](#utiliser-les-comptes-wordpress) et confirmez.
3. Vérifiez le portail avec `docker compose exec -T web php docker/smoke.php`, puis la base avec `docker compose exec -T web php bin/finance.php check`.
4. Créez un exercice ou importez une sauvegarde dans **Administration → Exercices**.

Avec les fichiers du dépôt, SQLite est le choix par défaut. Pour MariaDB, choisissez `COMPOSE_FILE=compose.mariadb.yaml` dans `.env` avant de démarrer. Les fichiers téléchargés comme ci-dessus portent déjà le nom `compose.yaml`.

## Utiliser une image déjà construite

L’[image publique Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) est téléchargée automatiquement. La livraison fixe `1.5.11`. Le tag `1.5` suit les correctifs de cette série et `latest` suit les versions stables lors du téléchargement. Pour un serveur en exploitation, préférez une version précise.

Sur une machine isolée, récupérez l’image `Copro-Finance-Image-Linux-amd64-1.5.11.tar.gz`, le modèle choisi et leurs fichiers `.sha256` depuis la [livraison](https://github.com/MikaPST/copro-finance/releases/tag/v1.5.11). Vérifiez leurs empreintes avant de renommer le modèle. MariaDB nécessite également la présence de l’image `mariadb:11.4`.

```sh
sha256sum --check Copro-Finance-Image-Linux-amd64-1.5.11.tar.gz.sha256 &&
docker image load -i Copro-Finance-Image-Linux-amd64-1.5.11.tar.gz
```

Enregistrez le modèle sous `compose.yaml` et indiquez `COPRO_FINANCE_IMAGE=copro-finance:1.5.11` dans `.env`. Reprenez [le démarrage](#terminer-linstallation) en ajoutant `--pull never` à la commande `up`.

## Mise à jour de l’image

**Installation en 1.5.5 ou antérieure** · Conservez les fichiers Compose, les montages de secrets, le dossier `var/` et le même projet. Les secrets fournis par l’ancien modèle ont priorité. Si vous lanciez deux fichiers avec `-f compose.yaml -f compose.mariadb.yaml`, gardez ces options pour chaque commande. N’exécutez plus la préparation initiale.

1. Planifiez une période sans écriture et sauvegardez [les volumes, les secrets et la configuration](#conservation-et-maintenance).
2. Dans le fichier `.env` existant, ajoutez ou modifiez uniquement `COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:1.5.11`. Conservez les comptes, le nom de la base, le port, le domaine et les adresses du proxy. Vérifiez le projet avec `docker compose config --quiet`.
3. Mettez à jour le service web et contrôlez l’intégrité.

```sh
docker compose pull web &&
docker compose exec -T web php bin/finance.php backup &&
docker compose up -d --wait --no-deps web &&
docker compose exec -T web php bin/finance.php init &&
docker compose exec -T web php bin/finance.php check &&
docker compose exec -T web php docker/smoke.php
```

Attendez `integrity: ok` et zéro erreur de clé étrangère avant la réouverture. Si le contrôle échoue, restaurez l’ancienne image et la sauvegarde complète correspondante. Depuis une 1.3.x, la migration 021 ajoute le carnet. Pour une installation 1.2.x, appliquez d’abord les [instructions de migration de la 1.3.0](https://github.com/MikaPST/copro-finance/releases/tag/v1.3.0) en conservant les volumes et les véritables identifiants SQL.

Avec `docker run`, recréez le conteneur web depuis la nouvelle image en conservant ses réglages et son volume. Exécutez `docker exec copro-finance php bin/finance.php init` puis `docker exec copro-finance php bin/finance.php check`. Ne relancez pas l’assistant. Si vous automatisez ces opérations, planifiez-les sur l’hôte sans donner au portail accès à Docker.

## Ouvrir le portail en HTTPS

Le serveur web écoute en HTTP derrière un mandataire inverse local. Pour changer le port réservé à l’hôte, indiquez `COPRO_FINANCE_PORT` dans le fichier `.env` à la racine. Pour le domaine, précisez aussi l’adresse HTTPS du portail sans barre finale et l’adresse réseau exacte du mandataire **telle que la voit Apache**. Avec le pont Docker, il peut s’agir de l’adresse de passerelle. Vérifiez-la dans le journal d’accès du service web. Exemple à adapter avant de recréer le service avec `up -d --wait`.

```dotenv
COPRO_FINANCE_PORT=8080
COPRO_FINANCE_PORTAL=https://finance.example.org
COPRO_FINANCE_PROXY_CIDR=192.0.2.10/32
```

Le mandataire doit présenter un certificat valide, vérifier le domaine, conserver `Host` et `Authorization`, et **remplacer** `X-Forwarded-Proto` par `https`. Désactivez la mise en cache des réponses dynamiques. Autorisez un corps de requête de 132 Mio pour les sauvegardes. Le [contrôle Apache de la provenance](https://httpd.apache.org/docs/2.4/mod/mod_setenvif.html) reste limité au mandataire indiqué. Ne déclarez jamais un réseau arbitrairement large comme approuvé. La configuration de l’assistant conserve l’origine choisie. Un changement de domaine après installation exige aussi l’adaptation de la configuration privée et des cookies.

## Utiliser les comptes WordPress

Avec **WordPress**, ouvrez le portail à son adresse HTTPS et [téléchargez le connecteur personnalisé](installation.md#copro-finance-connect). Le portail doit pouvoir joindre WordPress en HTTPS sur le port 443. La distribution embarque les sources de l’extension. Les deux installations peuvent utiliser des hébergeurs différents.

Installez le ZIP dans WordPress, puis effectuez le test administrateur dans le portail. Le conteneur utilise uniquement la liaison HTTPS pour contacter WordPress. Conservez les fichiers et la base WordPress dans leur propre environnement.

## Réparer la liaison WordPress

Dans le portail, ouvrez **Besoin d’aide ? → Administrateur · Rétablir la liaison → Docker**. Utilisez le même dossier, les mêmes fichiers et le même nom de projet Compose qu’au démarrage du service. Le conteneur `web` doit être en cours d’exécution.

Sur les nouveaux modèles, utilisez la même commande quel que soit le moteur.

```sh
docker compose exec -T web php bin/wordpress.php prepare
```

La commande crée `/var/lib/copro-finance/wordpress-repair.key` dans le volume privé et affiche le code. Cliquez sur **J’ai le code**, puis utilisez-le dans les 15 minutes avec les nouveaux identifiants de Copro Finance Connect.

## Conservation et maintenance

| Installation | Éléments à préserver |
|---|---|
| SQLite avec Compose | `sqlite_private` contient la configuration, les comptes, les bases et les pièces. |
| MariaDB avec Compose | `mariadb_private` pour le portail et les pièces, `mariadb_data` pour la base, `db_application` et `db_admin` pour les mots de passe. |
| SQLite avec `docker run` | Volume `copro-finance-data` si vous utilisez la commande du README. |
| Anciens modèles | Volumes existants et répertoire `var/docker-sqlite` ou `var/docker-mariadb` à son emplacement réel. |

Conservez aussi `compose.yaml` et le cas échéant `.env`. Un arrêt avec `docker compose down` conserve les données. **`docker compose down -v` supprime les volumes.** Pour redémarrer, utilisez `docker compose up -d --wait` dans le même dossier avec le même nom de projet. Le code initial et les mots de passe existants sont conservés. Une fois l’installation terminée, la commande `copro-code` ne révèle plus le code. Les comptes SQL déjà créés ne sont pas renommés par une modification du fichier `.env`.

Conservez une copie cohérente hors du serveur, à l’abri des accès publics. Pour MariaDB, utilisez une sauvegarde du moteur ou arrêtez-le proprement avant de copier son volume. Restaurez les deux volumes de secrets ensemble en cas de perte. Les sauvegardes d’exercices ne contiennent ni les comptes ni la configuration d’exploitation. Consultez le [guide d’exploitation](exploitation.md) et testez la reprise sur un projet isolé.
