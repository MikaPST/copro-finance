# Installer Copro Finance avec Docker

Pour une nouvelle installation Linux amd64, partez d’un dossier dédié. Utilisez [la commande Docker ou Compose du README](../README.md#docker). Le code de première installation reste privé. Aucun sous-dossier, mot de passe SQL ni fichier `.env` à créer à la main.

Pour un **portail existant**, conservez les fichiers, les variables et les volumes. Suivez la [mise à jour de l’image](#mise-à-jour-de-limage). Remplacer un modèle ne migre ni les données ni les mots de passe.

## Dossier hôte privé

L’image et les modèles Compose utilisent **8080** par défaut. Avec `docker run`, publiez ce port avec `-p 8080:8080`. Pour choisir 8589 sur l’hôte, utilisez `-p 8589:8080 -e COPRO_FINANCE_PORT=8589`. Avec Compose, la seule ligne `COPRO_FINANCE_PORT=8589` dans `.env` suffit. Un proxy peut terminer HTTPS.

**Déjà installé sur 8589 ?** Conservez le port publié, les montages et le fichier Compose existants. L’image reconnaît l’adresse enregistrée par la 1.5.16, même sans variable de port. Si vous remplacez le modèle Compose, précisez `COPRO_FINANCE_PORT=8589` dans `.env` avant de relancer.

Pour une première installation, choisissez un dossier vide dédié au portail. Les commandes du README acceptent `COPRO_FINANCE_DATA_DIR` pour choisir le stockage sur l’hôte.

- **Docker seul** · Exécutez `export COPRO_FINANCE_DATA_DIR="/mnt/user/appdata/copro-finance"` dans le même terminal avant `docker run`. Le terminal fournit le chemin à `-v`. Une option `-e` seule ne crée aucun montage. Sans variable, la commande utilise le dossier courant (`$PWD`).
- **Compose** · Ajoutez `COPRO_FINANCE_DATA_DIR=/mnt/user/appdata/copro-finance` dans `.env`. Sans variable, Compose place les trois sous-dossiers à côté du fichier YAML. Seuls ces trois dossiers sont montés.

Conservez toujours les trois dossiers ensemble. Pour passer d’un chemin à l’autre, vérifiez d’abord le contenu de la destination. Modifier la variable ne déplace aucune donnée.

**Message « Dossiers incomplets »** · Arrêtez la boucle avec `docker stop copro-finance` puis vérifiez le montage avec `docker inspect -f '{{range .Mounts}}{{println .Source "→" .Destination}}{{end}}' copro-finance`. Pour la commande `docker run`, le dossier du serveur doit être à gauche et `/var/lib/copro-finance` à droite. Si la destination est incorrecte, recréez le conteneur avec le bon montage. Si le dossier contient déjà des données, vérifiez l’emplacement des trois sous-dossiers de la même installation avant de redémarrer. Ne supprimez aucun fichier.

Le programme de démarrage intégré prépare les trois dossiers vides, puis abandonne ses privilèges avant de lancer PHP et Apache sous `www-data` (UID 33). Il ne change ni le propriétaire du dossier parent ni les droits de fichiers existants. Un dossier incomplet ou des données sans configuration demandent une vérification.

**Si le conteneur redémarre**, lisez `docker logs --tail 20 copro-finance` ou `docker compose logs --tail 20 web`. Vérifiez le chemin, le montage en lecture et écriture et les droits du compte du portail. Le montage d’un dossier parent avec `docker run` doit permettre à ce compte de le parcourir. Certains NAS limitent les changements de propriétaire. Dans ce cas, accordez à l’UID 33 les droits sur ces seuls répertoires.

| Sous-dossier d’une nouvelle instance | Contenu |
|---|---|
| `config/` | Fichier privé `local.php`, clés et configuration de la connexion |
| `documents/` | Pièces du portail, sous identifiants internes |
| `storage/` | `finance.sqlite` pour la base SQLite, `accounts.sqlite` pour les comptes locaux, préférences et sauvegardes |

Les anciens volumes conservent `local.php` à la racine et les fichiers dans `storage/vault/`. Conservez leur montage et leurs chemins. Une nouvelle adresse de stockage vide ouvre une nouvelle installation. Pour MariaDB, les données SQL et les deux volumes de mots de passe se sauvegardent également.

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

Choisissez l’adresse que les membres utiliseront avant de valider l’assistant. Pour modifier les valeurs par défaut, consultez les [réglages facultatifs](../README.md#variables-docker).

| Depuis quel poste ? | Adresse dans le navigateur |
|---|---|
| La machine Docker | [http://localhost:8080](http://localhost:8080/), comptes locaux |
| Un autre poste du réseau privé | [HTTP sur une IPv4 privée](#ouvrir-le-portail-en-http-sur-le-réseau-local) sur le port 8080, comptes locaux |
| Réseau privé ou Internet | [HTTPS avec un proxy inverse](#ouvrir-le-portail-en-https), requis pour WordPress et l’accès MCP distant |

Depuis le dossier du projet, exécutez les deux commandes suivantes.

```sh
docker compose up -d --wait &&
docker compose exec web copro-code
```

1. Copiez le code affiché en privé. La première commande ne l’imprime jamais. Vous pouvez relancer la seconde jusqu’à l’installation.
2. Ouvrez l’adresse choisie, saisissez le code et choisissez **Comptes locaux** ou, en HTTPS, [WordPress](#utiliser-les-comptes-wordpress). Confirmez l’installation.
3. Vérifiez le portail avec `docker compose exec -T web php docker/smoke.php`, puis la base avec `docker compose exec -T web php bin/finance.php check`.
4. Créez un exercice ou importez une sauvegarde dans **Administration → Exercices**.

Avec les fichiers du dépôt, SQLite est le choix par défaut. Pour MariaDB, choisissez `COMPOSE_FILE=compose.mariadb.yaml` dans `.env` avant de démarrer. Les fichiers téléchargés comme ci-dessus portent déjà le nom `compose.yaml`.

## Utiliser une image déjà construite

L’[image publique Linux amd64](https://github.com/MikaPST/copro-finance/pkgs/container/copro-finance) est téléchargée automatiquement. La livraison fixe `1.5.19`. Le tag `1.5` suit les correctifs de cette série et `latest` suit les versions stables lors du téléchargement. Pour un serveur en exploitation, préférez une version précise.

Sur une machine isolée, récupérez l’image `Copro-Finance-Image-Linux-amd64-1.5.19.tar.gz`, le modèle choisi et leurs fichiers `.sha256` depuis la [livraison](https://github.com/MikaPST/copro-finance/releases/tag/v1.5.19). Vérifiez leurs empreintes avant de renommer le modèle. MariaDB nécessite également la présence de l’image `mariadb:11.4`.

```sh
sha256sum --check Copro-Finance-Image-Linux-amd64-1.5.19.tar.gz.sha256 &&
docker image load -i Copro-Finance-Image-Linux-amd64-1.5.19.tar.gz
```

Enregistrez le modèle sous `compose.yaml` et indiquez `COPRO_FINANCE_IMAGE=copro-finance:1.5.19` dans `.env`. Reprenez [le démarrage](#terminer-linstallation) en ajoutant `--pull never` à la commande `up`.

## Mise à jour de l’image

**Administration → Maintenance** signale les nouvelles versions à la première visite toutes les 24 h. Le bouton **Vérifier maintenant** reste disponible et une alerte par e-mail peut être activée avec le SMTP. Après une sauvegarde complète, utilisez la procédure ci-dessous qui correspond à votre installation.

La commande `docker pull ghcr.io/mikapst/copro-finance:latest` proposée dans **Maintenance** télécharge la dernière image stable sur l’hôte Docker. Elle peut être plus récente que la version annoncée. Le conteneur actuel reste en service jusqu’à son remplacement.

### Docker Compose

Utilisez le dossier du projet existant, le même fichier Compose et les mêmes options de lancement. Les commandes ci-dessous supposent le service `web` des modèles officiels et un terminal Linux. La valeur de `COPRO_FINANCE_IMAGE` dans `.env` permet de conserver la nouvelle version aux prochains démarrages.

**Installation en 1.5.5 ou antérieure** · Conservez les fichiers Compose, les montages de secrets, le dossier `var/` et le même projet. Les secrets fournis par l’ancien modèle ont priorité. Si vous lanciez deux fichiers avec `-f compose.yaml -f compose.mariadb.yaml`, gardez ces options pour chaque commande. N’exécutez plus la préparation initiale.

1. Planifiez une période sans écriture et sauvegardez [les volumes, les secrets et la configuration](#conservation-et-maintenance).
2. Dans le fichier `.env` à côté de `compose.yaml`, ajoutez ou modifiez uniquement `COPRO_FINANCE_IMAGE=ghcr.io/mikapst/copro-finance:latest`. Créez le fichier s’il manque. Cette ligne reste valable pour les mises à jour suivantes. Conservez les comptes, le nom de la base, le port, le domaine et les adresses du proxy. Vérifiez le projet avec `docker compose config --quiet`.
3. Lancez le bloc entier. La première commande doit afficher l’image attendue. Si elle ne renvoie rien, vérifiez le dossier du projet, le fichier `.env` et les éventuelles variables déjà définies dans le terminal. Les étapes suivantes ne se lancent que si la précédente a réussi.

```sh
docker compose config --images web | grep -Fx ghcr.io/mikapst/copro-finance:latest &&
docker compose pull web &&
docker compose exec -T web php bin/finance.php backup &&
docker compose up -d --wait --no-deps web &&
docker compose exec -T web php bin/finance.php init &&
docker compose exec -T web php bin/finance.php check &&
docker compose exec -T web php docker/smoke.php
```

Attendez `integrity: ok` et zéro erreur de clé étrangère avant la réouverture. Si le contrôle échoue, restaurez l’ancienne image et la sauvegarde complète correspondante. Depuis une 1.3.x, la migration 021 ajoute le carnet. Pour une installation 1.2.x, appliquez d’abord les [instructions de migration de la 1.3.0](https://github.com/MikaPST/copro-finance/releases/tag/v1.3.0) en conservant les volumes et les véritables identifiants SQL.

### Docker run et interfaces de NAS

`docker pull` télécharge l’image. Un redémarrage du conteneur existant conserve l’ancienne image. Le portail ne connaît ni le dossier de l’hôte ni toutes les options de lancement. Une commande de remplacement générique pourrait ouvrir une installation vide.

1. Sauvegardez [les volumes, les secrets et la configuration](#conservation-et-maintenance). Retrouvez la commande initiale ou le modèle enregistré sur le NAS avant tout arrêt. Si vous utilisiez `$PWD`, revenez dans le dossier initial. Vérifiez le montage avec `docker inspect -f '{{range .Mounts}}{{println .Source "→" .Destination}}{{end}}' copro-finance` en adaptant le nom du conteneur.
2. Téléchargez l’image indiquée par Maintenance. Dans l’interface du NAS, utilisez la fonction de mise à jour du conteneur en conservant son modèle. Avec `docker run`, arrêtez et renommez l’ancien conteneur puis reprenez votre commande initiale en changeant uniquement l’image. Gardez les mêmes ports, montages, réseaux et variables. Évitez tout démarrage simultané sur les mêmes données.
3. Exécutez `docker exec copro-finance php bin/finance.php init` puis `docker exec copro-finance php bin/finance.php check`. Vérifiez la version et les exercices avant de retirer l’ancien conteneur. Si l’assistant réapparaît, arrêtez le nouveau conteneur et vérifiez les montages.

Si vous automatisez ces opérations, planifiez-les sur l’hôte sans donner au portail accès à Docker.

### Changer l’adresse d’un portail existant

**Passer d’une installation HTTP locale à un domaine HTTPS** ne nécessite aucune réinstallation. Gardez vos comptes locaux et les mêmes volumes.

1. Préparez le domaine, le certificat et le [proxy HTTPS](#ouvrir-le-portail-en-https). Réservez l’accès au port HTTP au proxy avant d’ouvrir le domaine à Internet.
2. Arrêtez le service web et sauvegardez le dossier privé complet, les variables et, le cas échéant, la base MariaDB. Conservez une copie privée de la configuration précédente.
3. Dans `config/local.php` du dossier de données (`local.php` à la racine des anciens volumes), modifiez uniquement la valeur de `'portal'`, par exemple `'portal' => 'https://finance.example.org'`. Utilisez un nom de domaine sans chemin ni barre finale. Préservez les droits du fichier.
4. Réglez `COPRO_FINANCE_PORTAL` sur la même adresse, `COPRO_FINANCE_ALLOW_HTTP_LAN=0` et `COPRO_FINANCE_PROXY_CIDR` sur l’adresse du proxy vue par Apache. Avec Compose, modifiez `.env`, puis lancez `docker compose up -d --wait`. Avec `docker run`, recréez le conteneur avec les mêmes montages et ajoutez ces trois variables via `-e`. Sur le même hôte, un proxy hors conteneur peut joindre `-p 127.0.0.1:8080:8080`. Adaptez le premier port à votre installation.
5. Reconnectez-vous sur le domaine HTTPS avec votre compte existant. Vérifiez les données, puis actualisez les favoris et les intégrations qui utilisent l’ancienne adresse. En cas d’échec, fermez d’abord l’accès public et rétablissez ensemble l’ancienne configuration et les anciennes variables.

Pour activer HTTP sur le réseau privé avec un modèle antérieur à la 1.5.12, reportez aussi la ligne de publication du port et l’option `COPRO_FINANCE_ALLOW_HTTP_LAN` du nouveau modèle dans le service `web`.

## Ouvrir le portail en HTTP sur le réseau local

**Les mots de passe, les cookies de session et les pièces circulent en clair.** Réservez ce mode à un réseau privé de confiance avec des comptes locaux. Filtrez l’accès aux seuls postes autorisés et ne redirigez jamais le port depuis Internet. Préférez [HTTPS](#ouvrir-le-portail-en-https) pour les données réelles.

Sur le serveur, ouvrez `http://localhost:8080`. Depuis un autre appareil du réseau, ouvrez par exemple `http://192.168.1.20:8080` avec l’IPv4 privée du serveur. L’adresse validée dans l’assistant avec le code devient celle du portail. Pour plusieurs postes, choisissez une IPv4 privée stable dès l’installation. Le port est publié sur toutes les interfaces par défaut. Limitez-le au pare-feu.

Le mode automatique accepte `localhost`, `127.0.0.1` et une IPv4 privée sur le port publié. La connexion doit venir d’une IPv4 privée ou de la boucle locale. Le portail ignore `X-Forwarded-For`. Pour restreindre le port au PC hôte, placez `COPRO_FINANCE_BIND_IP=127.0.0.1` et `COPRO_FINANCE_ALLOW_HTTP_LAN=0` dans `.env` avant l’installation.

## Ouvrir le portail en HTTPS

Sur un réseau privé ou sur Internet, utilisez un domaine et un proxy inverse. Dans cet exemple, le navigateur ouvre `https://finance.example.org` sur le port 443. Le proxy de la machine Docker présente le certificat du domaine, termine TLS et transmet les requêtes à `http://127.0.0.1:8080`.

```dotenv
COPRO_FINANCE_BIND_IP=127.0.0.1
COPRO_FINANCE_ALLOW_HTTP_LAN=0
COPRO_FINANCE_PORTAL=https://finance.example.org
COPRO_FINANCE_PROXY_CIDR=192.0.2.10/32
```

Remplacez le domaine et indiquez dans `COPRO_FINANCE_PROXY_CIDR` l’adresse précise du proxy **telle que la voit Apache**. Vérifiez le journal d’accès de `web`. Avec un pont Docker, il peut s’agir de la passerelle. Limitez la [confiance d’Apache](https://httpd.apache.org/docs/2.4/mod/mod_setenvif.html) à cette seule adresse (`/32` en IPv4) et réservez le port interne au proxy.

Le proxy doit vérifier le domaine, présenter un certificat reconnu par les clients, conserver `Host` et `Authorization` et **remplacer** `X-Forwarded-Proto` par `https`. Désactivez la mise en cache des réponses dynamiques. Autorisez un corps de requête de 132 Mio pour les sauvegardes. Appliquez les réglages avec `docker compose up -d --wait`.

## Utiliser les comptes WordPress

Avec **WordPress**, ouvrez le portail à son adresse HTTPS et [téléchargez le connecteur personnalisé](installation.md#copro-finance-connect). Le portail doit pouvoir joindre WordPress en HTTPS sur le port 443. La distribution embarque les sources de l’extension. Les deux installations peuvent utiliser des hébergeurs différents.

Installez le ZIP dans WordPress, puis effectuez le test administrateur dans le portail. Le conteneur utilise uniquement la liaison HTTPS pour contacter WordPress. Conservez les fichiers et la base WordPress dans leur propre environnement.

## Réparer la liaison WordPress

Dans le portail, ouvrez **Besoin d’aide ? → Administrateur · Rétablir la liaison → Docker**. Utilisez le même dossier, les mêmes fichiers et le même nom de projet Compose qu’au démarrage du service. Le conteneur `web` doit être en cours d’exécution.

Sur les nouveaux modèles, utilisez la même commande quel que soit le moteur.

```sh
docker compose exec -T web php bin/wordpress.php prepare
```

La commande crée `wordpress-repair.key` à côté de `local.php` dans le volume privé et affiche le code. Cliquez sur **J’ai le code**, puis utilisez-le dans les 15 minutes avec les nouveaux identifiants de Copro Finance Connect.

## Conservation et maintenance

| Installation | Éléments à préserver |
|---|---|
| SQLite avec Compose | Le dossier hôte ou `sqlite_private` contient la configuration, les comptes, les bases et les pièces. |
| MariaDB avec Compose | Le dossier hôte ou `mariadb_private` pour le portail et les pièces, `mariadb_data` pour la base, `db_application` et `db_admin` pour les mots de passe. |
| SQLite avec `docker run` | Le dossier hôte complet du README ou votre volume Docker existant. |
| Anciens modèles | Volumes existants et répertoire `var/docker-sqlite` ou `var/docker-mariadb` à son emplacement réel. |

Conservez aussi `compose.yaml` et le cas échéant `.env`. Un arrêt avec `docker compose down` conserve les données. **`docker compose down -v` supprime les volumes.** Pour redémarrer, utilisez `docker compose up -d --wait` dans le même dossier avec le même nom de projet. Le code initial et les mots de passe existants sont conservés. Une fois l’installation terminée, la commande `copro-code` ne révèle plus le code. Les comptes SQL déjà créés ne sont pas renommés par une modification du fichier `.env`.

Conservez une copie cohérente hors du serveur, à l’abri des accès publics. Pour MariaDB, utilisez une sauvegarde du moteur ou arrêtez-le proprement avant de copier son volume. Restaurez les deux volumes de secrets ensemble en cas de perte. Les sauvegardes d’exercices ne contiennent ni les comptes ni la configuration d’exploitation. Consultez le [guide d’exploitation](exploitation.md) et testez la reprise sur un projet isolé.
