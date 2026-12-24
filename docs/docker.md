# Installer Copro Finance avec Docker

Le registre public [GitHub Container Registry](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) fournit l’image Linux amd64. Docker Compose v2 suffit. Le service web écoute sur la machine hôte à [l’adresse locale](http://127.0.0.1:8080/). Pour un domaine de résidence ou WordPress, [préparez HTTPS](#ouvrir-le-portail-en-https) avant de valider l’assistant.

## Utiliser une image déjà construite

L’étiquette `1.4.0` fixe la version exacte, `1.4` suit les correctifs de cette série et `latest` suit les versions stables. Pour la production, préférez une version précise ou une empreinte vérifiée. Le téléchargement est public.

```sh
docker pull ghcr.io/mikapst/copro-finance:1.4.0
```

Sur une machine isolée, récupérez `Copro-Finance-Image-Linux-amd64-1.4.0.tar.gz`, son fichier `.sha256` et le ou les fichiers Compose depuis la [livraison](https://github.com/MikaPST/copro-finance/releases/tag/v1.4.0). Vérifiez aussi l’empreinte des fichiers Compose. Sur la machine cible, chargez l’image puis utilisez son nom local à chaque commande.

```sh
sha256sum --check Copro-Finance-Image-Linux-amd64-1.4.0.tar.gz.sha256 &&
docker image load -i Copro-Finance-Image-Linux-amd64-1.4.0.tar.gz
export COPRO_FINANCE_IMAGE=copro-finance:1.4.0
```

Pour cette variante, sautez les téléchargements et remplacez le nom complet du registre par `copro-finance:1.4.0` dans la commande de préparation. MariaDB nécessite également la présence de l’image `mariadb:11.4`.

## Choisir le mode de stockage

**SQLite** convient à un usage courant avec un seul service web et un volume sur disque local. **MariaDB** est conseillé pour les saisies simultanées fréquentes. Le fichier complémentaire ajoute un service de base de données sur un réseau interne. La configuration Compose sélectionne le moteur dans l’assistant. Changer de moteur requiert le transfert des données.

## Choisir un modèle pour le fichier .env

Le [démarrage rapide](../README.md#docker) télécharge les fichiers Compose et le modèle correspondant. Dans le dépôt, copiez simplement `.env.example` pour SQLite ou `.env.mariadb.example` pour MariaDB dans un nouveau fichier `.env` à la racine. Le champ `COMPOSE_FILE` sélectionne les services. Vérifiez votre choix avec `docker compose config --services`. Vous devez voir `web` pour SQLite, et `web` ainsi que `db` pour MariaDB.

| Réglage | Utilisation |
|---|---|
| `COPRO_FINANCE_IMAGE` | Image et version du portail |
| `COPRO_FINANCE_PORT` | Port local, par défaut 8080 |
| `COPRO_FINANCE_PORTAL` et `COPRO_FINANCE_PROXY_CIDR` | Adresse HTTPS et mandataire autorisé |
| `COPRO_FINANCE_DB_NAME` et `COPRO_FINANCE_DB_USER` | Base et compte applicatif de MariaDB, définis avant l’initialisation |
| `COPRO_FINANCE_SECRETS_DIR` | Dossier privé de l’hôte, par défaut `./var`. En cas de changement, adaptez également le chemin à gauche de `:/secrets` dans la commande de préparation. |

Le dossier `docker-mariadb` contient le fichier `application`, monté en lecture seule sur les deux services, et `root`, réservé à la base. Le serveur de base de données écoute sur le réseau interne à l’adresse `db:3306`. Ne collez jamais de mot de passe dans les modèles et n’envoyez ni `.env` ni le contenu de `var/` sur GitHub.

Les deux parcours ci-dessous emploient directement les fichiers de la livraison. Ils fonctionnent également sans modèle `.env`.

## Préparer les secrets sans PHP local

Les deux parcours ci-dessous partent d’un **dossier neuf** sur Linux. L’image crée les secrets dans `var/` sous votre compte. Seul leur propriétaire doit pouvoir traverser ce dossier. Conservez-le hors du web, y compris après installation. Un dossier de secrets existant n’est jamais remplacé. Pour une instance existante, passez à [la maintenance](#conservation-et-maintenance).

## SQLite avec Compose

```sh
docker pull ghcr.io/mikapst/copro-finance:1.4.0
curl -fLO https://github.com/MikaPST/copro-finance/releases/download/v1.4.0/compose.yaml
mkdir -m 700 var
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" -e COPRO_FINANCE_SECRETS_DIR=/secrets \
  ghcr.io/mikapst/copro-finance:1.4.0 php docker/prepare.php sqlite
docker compose up -d --wait
docker compose exec -T web php docker/smoke.php
```

## MariaDB avec Compose

```sh
docker pull ghcr.io/mikapst/copro-finance:1.4.0
curl -fLO https://github.com/MikaPST/copro-finance/releases/download/v1.4.0/compose.yaml
curl -fLO https://github.com/MikaPST/copro-finance/releases/download/v1.4.0/compose.mariadb.yaml
mkdir -m 700 var
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" -e COPRO_FINANCE_SECRETS_DIR=/secrets \
  ghcr.io/mikapst/copro-finance:1.4.0 php docker/prepare.php mariadb
docker compose -f compose.yaml -f compose.mariadb.yaml up -d --wait
docker compose -f compose.yaml -f compose.mariadb.yaml exec -T web php docker/smoke.php
```

## Terminer l’installation

1. Ouvrez le portail. Pour l’installation initiale, consultez en privé `var/docker-sqlite/installation` ou `var/docker-mariadb/installation` selon le moteur.
2. Choisissez les comptes locaux ou [la connexion WordPress](#utiliser-les-comptes-wordpress). Confirmez le récapitulatif.
3. Rejouez le contrôle `docker/smoke.php` du parcours choisi. Exécutez aussi `docker compose exec -T web php bin/finance.php check` en conservant les mêmes fichiers Compose.
4. Créez un exercice ou importez une sauvegarde dans **Administration → Exercices**.

## Mise à jour de l’image

**Depuis 1.3.x vers 1.4.0**, passez en maintenance et conservez une sauvegarde privée complète de la base, des volumes, des comptes, de la configuration et des secrets. Définissez `COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:1.4.0` dans le fichier privé `.env`. La séquence ci-dessous inclut la migration 021 du carnet. Vérifiez que `check` indique une intégrité `ok` et zéro erreur de clé étrangère avant la réouverture. Si le contrôle échoue, restaurez l’ancienne image et la sauvegarde complète correspondante. Conservez aussi une copie privée des données pour les futures restaurations des fiches personnelles, exclues des exports applicatifs.

Sauvegardez la configuration, les volumes et les secrets. Gardez le même dossier de projet, le même nom Compose et les mêmes volumes. Pour passer de 1.2 à 1.3, récupérez les fichiers Compose de la nouvelle livraison et comparez-les à vos fichiers avant de les remplacer. Conservez votre `.env` privé. Reprenez vos réglages sous le préfixe `COPRO_FINANCE_` et conservez l’URL, le port, le mandataire et le dossier de secrets. Pour MariaDB, reportez le **nom et le compte SQL réellement utilisés** dans `COPRO_FINANCE_DB_NAME` et `COPRO_FINANCE_DB_USER`. La recréation du conteneur ne renomme ni la base ni le compte existant. Ne relancez pas la génération des secrets.

Les noms des volumes restent stables. Le portail reconnaît le chemin standard enregistré avant 1.3 et utilise le répertoire de stockage du même volume sur le nouveau montage. Vérifiez `docker compose config --quiet` et l’existence des volumes avant de recréer les services. Pour revenir en arrière, restaurez aussi les anciens fichiers Compose et la sauvegarde correspondante.

Pour suivre les correctifs, indiquez `COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:1.4` dans le fichier privé `.env`. Sur l’hôte, pendant une période sans saisie, exécutez les commandes suivantes. Pour MariaDB, ajoutez `-f compose.yaml -f compose.mariadb.yaml` après chaque `docker compose`.

```sh
set -eu
docker compose pull web
docker compose exec -T web php bin/finance.php backup
docker compose up -d --wait --no-deps web
docker compose exec -T web php bin/finance.php init
docker compose exec -T web php bin/finance.php check
docker compose exec -T web php docker/smoke.php
```

Avec `docker run` sans Compose, recréez le conteneur web depuis la nouvelle image en conservant les réglages et le volume existants. Pour un conteneur nommé `copro-finance`, exécutez `docker exec copro-finance php bin/finance.php init`, puis `docker exec copro-finance php bin/finance.php check`. Ne relancez pas l’assistant de première installation.

Si vous souhaitez automatiser cette séquence, planifiez le script sur **l’hôte** depuis le dossier Compose. Surveillez les échecs et l’espace disponible pour les sauvegardes. Une sauvegarde est produite à chaque exécution. Le portail ne reçoit aucun accès à la commande Docker. Pour revenir à l’image antérieure, fixez sa version dans `.env` puis recréez le service web avec les mêmes volumes si le schéma est inchangé. Pour toute migration de schéma, suivez les notes de version et la procédure de restauration.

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

Pour SQLite, lancez la commande suivante.

```sh
docker compose exec -T web php bin/wordpress.php prepare
```

Pour MariaDB avec le fichier complémentaire, lancez la commande suivante.

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml exec -T web php bin/wordpress.php prepare
```

La commande crée `/var/lib/copro-finance/wordpress-repair.key` dans le volume privé du service et affiche le code pendant l’exécution. Cliquez sur **J’ai le code**, puis utilisez-le dans les 15 minutes avec les nouveaux identifiants de Copro Finance Connect. Ne modifiez pas le secret de première installation.

## Conservation et maintenance

| Parcours | Volumes du projet | Fichiers de secrets |
|---|---|---|
| MariaDB | `mariadb_private` pour le portail et les pièces, `mariadb_data` pour MariaDB | `docker-mariadb/installation`, `application`, `root` |
| SQLite | `sqlite_private` pour les bases, la configuration et les pièces | `docker-sqlite/installation` |

Compose [combine les volumes et secrets par destination](https://docs.docker.com/reference/compose-file/merge/). Conservez le même projet Compose, les mêmes fichiers et les mêmes [volumes persistants](https://docs.docker.com/engine/storage/volumes/) à chaque redémarrage. Basculer de parcours utilise des volumes distincts, sans migrer les exercices. La commande `down -v` supprime les volumes.

Conservez les [secrets](https://docs.docker.com/compose/how-tos/use-secrets/) hors du web et du dépôt. Le script réserve le répertoire à son propriétaire sous Unix et permet la lecture de chaque fichier monté aux services concernés. Sur Windows, contrôlez les droits du dossier privé. Si SELinux est actif, vérifiez l’autorisation de lecture des seuls fichiers montés. Le portail utilise le compte SQL applicatif. Seul MariaDB reçoit le mot de passe de maintenance. Changer les fichiers après initialisation ne modifie pas les mots de passe déjà établis en base.

Avant une mise à jour, planifiez un arrêt des écritures et préservez une copie cohérente des volumes et des secrets sur un stockage distinct. Pour MariaDB, utilisez une sauvegarde adaptée au moteur ou arrêtez-le proprement avant de copier son volume. Testez la reprise sur un projet isolé. Les sauvegardes d’exercices ne contiennent ni les comptes ni la configuration d’exploitation. Consultez le [guide d’exploitation](exploitation.md) pour les rappels, sauvegardes et vérifications.
