# Installer Copro Finance avec Docker

Téléchargez **Copro-Finance-Docker-VERSION.zip** et son fichier `.sha256`. Vérifiez l’empreinte avant extraction. Cette archive inclut le portail, le Dockerfile, Compose, les scripts de préparation et les contrôles de démarrage. Compose construit l’image sur l’hôte. Le premier démarrage nécessite un accès aux images et aux paquets système. Le ZIP classique est réservé aux hébergements PHP.

Utilisez Docker Engine avec Compose v2 ou plus récent, ou Docker Desktop en mode conteneurs Linux. Décompressez l’application dans un répertoire privé dédié à une seule résidence. Exécutez les commandes depuis la racine du paquet. **SQLite est proposé par défaut** pour un usage courant avec un seul service web et un disque local. **MariaDB est fortement conseillé** quand plusieurs membres modifient souvent les comptes en même temps.

Le parcours ci-dessous ouvre le portail sur [la boucle locale](http://127.0.0.1:8080/). Pour un domaine de résidence ou WordPress, configurez [HTTPS](#ouvrir-le-portail-en-https) **avant** de valider l’assistant. Le [port publié](https://docs.docker.com/engine/network/port-publishing/) est limité à la machine hôte. Le service MariaDB utilise un réseau interne sans port publié.

## Utiliser une image déjà construite

Sur un hôte **Linux amd64**, utilisez le ZIP Docker et l’image de la **même version**. Les exemples ci-dessous utilisent la version 1.1.0. Pour une autre livraison, remplacez ce numéro partout. Après extraction du ZIP Docker, choisissez une seule des deux sources de l’image, puis démarrez Compose dans le même terminal.

### Télécharger l’image depuis GitHub

Si l’[image du projet](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) est publique, le téléchargement se fait sans compte. En cas d’indisponibilité ou de refus d’accès, utilisez l’archive de la livraison.

```sh
export COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:1.1.0
docker pull "$COPRO_FINANCE_IMAGE"
```

### Charger l’archive locale

Téléchargez l’archive `.tar.gz` et son fichier `.sha256` depuis les [livraisons GitHub](https://github.com/MikaPST/copro-finance/releases). Placez-les ensemble dans un dossier privé. Dans ce dossier, vérifiez l’empreinte et chargez l’image.

```sh
export COPRO_FINANCE_IMAGE=copro-finance:1.1.0
archive="Copro-Finance-Image-Linux-amd64-1.1.0.tar.gz"
sha256sum --check "$archive.sha256" && docker image load -i "$archive"
```

En cas d’échec, interrompez l’installation et vérifiez les deux téléchargements. Après le chargement, revenez dans le dossier du ZIP Docker décompressé.

### Démarrer avec l’image choisie

Pour une première installation, préparez les secrets et démarrez SQLite. Sur une instance existante, conservez vos secrets et vos volumes et passez directement aux commandes Compose.

```sh
php docker/prepare.php
docker compose -f compose.yaml -f compose.image.yaml config --quiet
docker compose -f compose.yaml -f compose.image.yaml up --no-build -d --wait
docker compose -f compose.yaml -f compose.image.yaml exec -T web php docker/smoke.php
```

Pour MariaDB, utilisez `php docker/prepare.php mariadb` et intercalez `-f compose.mariadb.yaml` **avant** `-f compose.image.yaml` dans chaque commande Compose. L’image MariaDB est fournie séparément par son éditeur et doit être disponible sur l’hôte ou téléchargeable.

Le service web utilise uniquement l’image déjà présente sur l’hôte. Conservez les mêmes options `-f` et le nom complet de l’image à chaque opération. Vous pouvez inscrire `COPRO_FINANCE_IMAGE=copro-finance:1.1.0` dans le fichier privé `.env` du projet Compose pour l’archive locale. Pour le registre GitHub, remplacez cette valeur par `ghcr.io/mikapst/copro-finance:1.1.0`. Compose demande la variable si elle manque.

Pour [terminer l’installation](#terminer-linstallation), ouvrez le portail et utilisez le code privé de `var/docker-sqlite/installation` ou de `var/docker-mariadb/installation`.

## Choisir le mode de stockage

Pour une première installation, vous pouvez ouvrir le menu dans une console privée sur l’hôte.

```sh
php docker/prepare.php --choisir
```

Appuyez sur **Entrée** pour SQLite ou tapez **2** pour MariaDB. Ce menu crée les fichiers privés du mode choisi et affiche la commande de démarrage. Passez ensuite directement aux commandes `docker compose` de la section correspondante. Le script refuse de remplacer un dossier de secrets existant.

Vous pouvez aussi utiliser les commandes ci-dessous directement, sans passer par le menu. Si votre poste ne possède pas PHP, utilisez la [variante sans PHP local](#préparer-les-secrets-sans-php-local).

## SQLite avec Compose

```sh
php docker/prepare.php
docker compose config --quiet
docker compose up --build -d --wait
docker compose exec -T web php docker/smoke.php
```

Utilisez le code de `var/docker-sqlite/installation`. SQLite est déjà sélectionné. Conservez une seule instance web et un volume de stockage local adapté au verrouillage de fichiers. La commande explicite `php docker/prepare.php sqlite` est également acceptée.

## MariaDB avec Compose

```sh
php docker/prepare.php mariadb
docker compose -f compose.yaml -f compose.mariadb.yaml config --quiet
docker compose -f compose.yaml -f compose.mariadb.yaml up --build -d --wait
docker compose -f compose.yaml -f compose.mariadb.yaml exec -T web php docker/smoke.php
```

Ouvrez le portail, puis consultez en privé **uniquement** le fichier `var/docker-mariadb/installation` pour saisir le code dans l’assistant. MariaDB est déjà sélectionné. La [sonde MariaDB](https://mariadb.com/docs/server/server-management/automated-mariadb-deployment-and-administration/docker-and-mariadb/using-healthcheck-sh) retarde le démarrage du portail jusqu’à la disponibilité du moteur.

Dans l’assistant web, **Comment choisir ?** explique les deux possibilités. Compose a déjà sélectionné le moteur et son volume. Si vous changez d’avis avant l’installation, utilisez les commandes de l’autre mode et rouvrez l’assistant avec le code correspondant. Pour une résidence déjà installée, conservez vos fichiers Compose et vos volumes. Un [changement de moteur](stockage.md#sauvegarder-et-changer-de-moteur) exige un transfert distinct.

## Terminer l’installation

1. Choisissez les comptes locaux pour créer le premier administrateur dans Copro Finance, ou WordPress avec les [prérequis ci-dessous](#utiliser-les-comptes-wordpress).
2. Vérifiez le récapitulatif et confirmez l’installation. Le code est réservé au premier démarrage. La configuration et les marqueurs de verrouillage restent dans le volume privé.
3. Connectez-vous. Rejouez la commande `exec -T web php docker/smoke.php` de votre parcours. Elle contrôle désormais le schéma installé en lecture seule. La commande `exec -T web php bin/finance.php check` permet de compléter le contrôle.
4. Créez un exercice ou importez une sauvegarde dans **Administration → Exercices**.

En cas d’erreur, conservez les volumes et les secrets. Vérifiez `docker compose ps` et les journaux du service concerné en gardant les mêmes options `-f`. Une installation interrompue peut laisser un marqueur `local.php.pending`. Contrôlez la configuration et le schéma avant toute reprise.

## Préparer les secrets sans PHP local

Sur un hôte Linux ou macOS avec un terminal POSIX, cette variante exécute seulement le script de génération dans une image PHP temporaire. Elle remplace la première commande `php docker/prepare.php`. Pour MariaDB, remplacez `sqlite` par `mariadb` dans la commande de votre plateforme.

```sh
mkdir -m 700 .env-origine-secrets
export ORIGINE_SECRETS_DIR="$PWD/.env-origine-secrets"
docker run --rm --network none --user "$(id -u):$(id -g)" \
  -v "$PWD/docker:/src:ro" -v "$ORIGINE_SECRETS_DIR:/keys" \
  -e ORIGINE_SECRETS_DIR=/keys php:8.5-cli-trixie php /src/prepare.php sqlite
```

Sous PowerShell avec Docker Desktop, choisissez un répertoire privé de votre profil.

```powershell
$env:ORIGINE_SECRETS_DIR = (New-Item -ItemType Directory -Path .env-origine-secrets).FullName
$source = (Resolve-Path -LiteralPath docker).Path
docker run --rm --network none -v "${source}:/src:ro" -v "$($env:ORIGINE_SECRETS_DIR):/keys" -e ORIGINE_SECRETS_DIR=/keys php:8.5-cli-trixie php /src/prepare.php sqlite
```

Dans ces variantes, remplacez `var/` par `.env-origine-secrets/` pour lire le code et conservez `ORIGINE_SECRETS_DIR` dans l’environnement de Compose à chaque déploiement. Le fichier `.env` privé de Compose peut contenir le chemin absolu du dossier, sans mot de passe.

## Ouvrir le portail en HTTPS

Le serveur web écoute en HTTP derrière un mandataire inverse local. Pour changer le port réservé à l’hôte, indiquez `ORIGINE_PORT` dans le fichier `.env` à la racine. Pour le domaine, précisez aussi l’adresse HTTPS du portail sans barre finale et l’adresse réseau exacte du mandataire **telle que la voit Apache**. Avec le pont Docker, il peut s’agir de l’adresse de passerelle. Vérifiez-la dans le journal d’accès du service web. Exemple à adapter avant de recréer le service avec `up -d --wait`.

```dotenv
ORIGINE_PORT=8080
ORIGINE_PORTAL=https://finance.example.org
ORIGINE_PROXY_CIDR=192.0.2.10/32
```

Le mandataire doit présenter un certificat valide, vérifier le domaine, conserver `Host` et `Authorization`, et **remplacer** `X-Forwarded-Proto` par `https`. Désactivez la mise en cache des réponses dynamiques. Autorisez un corps de requête de 132 Mio pour les sauvegardes. Le [contrôle Apache de la provenance](https://httpd.apache.org/docs/2.4/mod/mod_setenvif.html) reste limité au mandataire indiqué. Ne déclarez jamais un réseau arbitrairement large comme approuvé. La configuration de l’assistant conserve l’origine choisie. Un changement de domaine après installation exige aussi l’adaptation de la configuration privée et des cookies.

## Utiliser les comptes WordPress

Avec **WordPress**, ouvrez le portail à son adresse HTTPS et [téléchargez le connecteur personnalisé](installation.md#copro-finance-connect). Le portail doit pouvoir joindre WordPress en HTTPS sur le port 443. La distribution embarque les sources de l’extension. Les deux installations peuvent utiliser des hébergeurs différents.

Installez le ZIP dans WordPress, puis effectuez le test administrateur dans le portail. Le conteneur utilise uniquement la liaison HTTPS pour contacter WordPress. Conservez les fichiers et la base WordPress dans leur propre environnement.

## Réparer la liaison WordPress

Dans le portail, ouvrez **Besoin d’aide ? → Administrateur · Rétablir la liaison → Docker**. Utilisez le même dossier, les mêmes fichiers et le même nom de projet Compose qu’au démarrage du service. Le conteneur `web` doit être en cours d’exécution.

Pour SQLite, lancez la commande suivante.

```sh
docker compose exec -T web php bin/wordpress.php prepare
```

Pour MariaDB avec le fichier complémentaire, lancez la commande suivante.

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml exec -T web php bin/wordpress.php prepare
```

La commande crée `/var/lib/origine/wordpress-repair.key` dans le volume privé du service et affiche le code pendant l’exécution. Cliquez sur **J’ai le code**, puis utilisez-le dans les 15 minutes avec les nouveaux identifiants de Copro Finance Connect. Ne modifiez pas le secret de première installation.

## Conservation et maintenance

| Parcours | Volumes du projet | Fichiers de secrets |
|---|---|---|
| MariaDB | `mariadb_private` pour le portail et les pièces, `mariadb_data` pour MariaDB | `docker-mariadb/installation`, `application`, `root` |
| SQLite | `sqlite_private` pour les bases, la configuration et les pièces | `docker-sqlite/installation` |

Compose [combine les volumes et secrets par destination](https://docs.docker.com/reference/compose-file/merge/). Conservez le même projet Compose, les mêmes fichiers et les mêmes [volumes persistants](https://docs.docker.com/engine/storage/volumes/) à chaque redémarrage. Basculer de parcours utilise des volumes distincts, sans migrer les exercices. La commande `down -v` supprime les volumes.

Conservez les [secrets](https://docs.docker.com/compose/how-tos/use-secrets/) hors du web et du dépôt. Le script réserve le répertoire à son propriétaire sous Unix et permet la lecture de chaque fichier monté aux services concernés. Sur Windows, contrôlez les droits du dossier privé. Si SELinux est actif, vérifiez l’autorisation de lecture des seuls fichiers montés. Le portail utilise le compte SQL applicatif. Seul MariaDB reçoit le mot de passe de maintenance. Changer les fichiers après initialisation ne modifie pas les mots de passe déjà établis en base.

Avant une mise à jour, planifiez un arrêt des écritures et préservez une copie cohérente des volumes et des secrets sur un stockage distinct. Pour MariaDB, utilisez une sauvegarde adaptée au moteur ou arrêtez-le proprement avant de copier son volume. Testez la reprise sur un projet isolé. Les sauvegardes d’exercices ne contiennent ni les comptes ni la configuration d’exploitation. Consultez le [guide d’exploitation](exploitation.md) pour les rappels, sauvegardes et vérifications.
