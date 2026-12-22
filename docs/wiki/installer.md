[Wiki de Copro Finance](README.md) › Installation

# Installer le portail

**Pour la personne qui prépare l’hébergement.** Si le portail est déjà installé, passez aux [accès](acces.md) ou à la [mise à jour](maintenance.md#mettre-à-jour-une-installation). Le choix du serveur, celui de la base et celui des comptes sont indépendants.

| Votre hébergement | Fichier de la livraison | Parcours |
|---|---|---|
| Serveur web ou hébergement mutualisé avec PHP 8.5 en 64 bits | `Copro-Finance-VERSION.zip` | [Installation classique](#installation-classique) |
| Hôte avec conteneurs Linux et Docker Compose v2 | `ghcr.io/mikapst/copro-finance:1.3.0` et `compose.yaml` | [Installation avec Docker](#installation-avec-docker) |

Remplacez `VERSION` par le numéro de la livraison. Comparez l’empreinte SHA-256 du ZIP au fichier `.sha256` fourni avant d’extraire l’archive. En cas de différence, interrompez l’installation et vérifiez la provenance du fichier. Le ZIP **Copro Finance Connect** sert uniquement à relier WordPress.

## Choisir le stockage

[![Assistant de première installation avec les deux moteurs de stockage et le choix de l’usage prévu](../captures/portail/installation.png)](../captures/portail/installation.png)

- **SQLite** convient aux saisies occasionnelles sur une seule instance web avec un disque local et un verrouillage fiable.
- **MariaDB** convient aux modifications simultanées fréquentes. Prévoyez MariaDB 10.11 ou plus récent, une base vide dédiée et un compte limité à cette base. [Vérifier les droits nécessaires](../stockage.md#base-mariadb-dédiée).

Le critère utile est le nombre de personnes susceptibles d’enregistrer en même temps. Dans l’assistant, **Comment choisir ?** explique les deux options. Avec Docker, la configuration de démarrage fixe le moteur. Pour un portail existant, un changement de moteur demande un [transfert d’exercices](maintenance.md#transférer-des-exercices).

## Installation classique

1. Vérifiez les [extensions PHP et les prérequis](../installation.md#assistant-de-première-installation). Extrayez le ZIP dans un dossier privé. Faites pointer le domaine HTTPS uniquement vers son sous-dossier `public/`. Désactivez le cache des pages du portail.
2. Depuis la racine du paquet, avec le compte système du site, lancez `php bin/install.php prepare`. Gardez le code obtenu confidentiel. Sans terminal, utilisez la [procédure par gestionnaire de fichiers](../installation.md#obtenir-le-code-dinstallation).
3. Ouvrez le domaine HTTPS. Choisissez le stockage, saisissez le code et passez à **Base de données**. Avec MariaDB, indiquez les paramètres de la base dédiée.
4. [Terminez avec l’assistant](#terminer-avec-lassistant).

## Installation avec Docker

[Choisir le modèle SQLite ou MariaDB et démarrer avec Docker Compose](../../README.md#docker). Les instructions ci-dessous donnent le parcours SQLite sans modèle.

Pour une première installation SQLite sur Linux amd64, partez d’un dossier vide avec Docker Compose. Les secrets sont créés par l’image et restent sur l’hôte.

```sh
docker pull ghcr.io/mikapst/copro-finance:1.3.0
curl -fLO https://github.com/MikaPST/copro-finance/releases/download/v1.3.0/compose.yaml
mkdir -m 700 var
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/var:/secrets" -e COPRO_FINANCE_SECRETS_DIR=/secrets \
  ghcr.io/mikapst/copro-finance:1.3.0 php docker/prepare.php sqlite
docker compose up -d --wait
docker compose exec -T web php docker/smoke.php
```

Ouvrez `http://127.0.0.1:8080/` depuis cet hôte. Consultez en privé le fichier `var/docker-sqlite/installation` pour obtenir le code. Pour un domaine de résidence ou WordPress, [préparez HTTPS](../docker.md#ouvrir-le-portail-en-https) avant de valider l’installation.

**Autres configurations** · [MariaDB avec Compose](../docker.md#mariadb-avec-compose) · [Hôte sans PHP](../docker.md#préparer-les-secrets-sans-php-local) · [Image Linux déjà construite](../docker.md#utiliser-une-image-déjà-construite). Conservez les mêmes options Compose pour chaque commande du parcours retenu.

## Terminer avec l’assistant

1. Avec **Comptes locaux**, créez le premier administrateur. Avec **WordPress**, suivez la [liaison avec Copro Finance Connect](../installation.md#relier-les-deux-sites) puis utilisez **Tester la connexion**.
2. Cliquez sur **Vérifier les réglages**. Relisez le domaine, la base et le mode de connexion. Confirmez sous dix minutes. Après toute modification, relancez la vérification.
3. Connectez-vous et ouvrez **Administration → Résidence**. Vérifiez les accès avant d’importer des pièces. Avec Docker, rejouez le contrôle `docker/smoke.php` de votre parcours après installation.

> **Installation interrompue ?** Conservez le stockage, les fichiers de configuration et les marqueurs d’installation. Consultez la [procédure de reprise](../installation.md#obtenir-le-code-dinstallation) avant de réessayer.

[Sommaire](README.md) · [Configurer les accès →](acces.md)
