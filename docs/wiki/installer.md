[Wiki](README.fr.md) · [English](installation.md) · **Français**

# Installer le portail

**Pour la personne qui prépare l’hébergement.** Si le portail est déjà installé, passez aux [accès](acces.md) ou à la [mise à jour](maintenance.md#mettre-à-jour-une-installation). Le choix du serveur, celui de la base et celui des comptes sont indépendants.

| Votre hébergement | Fichier de la livraison | Parcours |
|---|---|---|
| Serveur web ou hébergement mutualisé avec PHP 8.5 en 64 bits | `Copro-Finance-VERSION.zip` | [Installation classique](#installation-classique) |
| Hôte avec conteneurs Linux et Docker Compose v2 | Un fichier Compose au choix et l’image officielle | [Installation avec Docker](#installation-avec-docker) |

Remplacez `VERSION` par le numéro de la livraison. Comparez l’empreinte SHA-256 du ZIP au fichier `.sha256` fourni avant d’extraire l’archive. En cas de différence, interrompez l’installation et vérifiez la provenance du fichier. Le ZIP **Copro Finance Connect** sert uniquement à relier WordPress.

Dès le premier écran, vérifiez la **langue du portail** suggérée par le navigateur. Les six langues sont disponibles avec le ZIP et avec Docker. Vous pourrez ensuite [changer la langue commune et celle de votre profil](langues.md).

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

Pour un seul conteneur, suivez la [commande Docker du README](../README.fr.md#docker), puis lancez `docker exec copro-finance copro-code`. Par défaut, le portail écoute sur le port 8080. Réservez le HTTP au réseau de confiance. Pour WordPress ou un accès public, préparez un proxy HTTPS.

**Avec Docker Compose**

1. Choisissez [SQLite](../docker.md#sqlite-avec-compose) ou [MariaDB](../docker.md#mariadb-avec-compose). Téléchargez le fichier de ce moteur sous le nom `compose.yaml` dans un nouveau dossier.
2. Pour un domaine de résidence, préparez [HTTPS](../docker.md#ouvrir-le-portail-en-https) et les [réglages facultatifs](../README.fr.md#variables-docker).
3. Dans ce dossier, exécutez `docker compose up -d --wait` puis `docker compose exec web copro-code`. Gardez ce code privé. Le port 8080 fonctionne sans fichier `.env`.
4. Ouvrez votre domaine ou [le portail sur la machine Docker](http://localhost:8080/). Pour plusieurs postes, ouvrez directement l’IPv4 privée du serveur sur le port 8080. Le moteur est déjà sélectionné. Saisissez le code et suivez l’assistant.

[Installation hors ligne](../docker.md#utiliser-une-image-déjà-construite) · [Volumes à sauvegarder](../docker.md#conservation-et-maintenance)

## Terminer avec l’assistant

1. Avec **Comptes locaux**, créez le premier administrateur. Avec **WordPress**, suivez la [liaison avec Copro Finance Connect](../installation.md#relier-les-deux-sites) puis utilisez **Tester la connexion**.
2. Cliquez sur **Vérifier les réglages**. Relisez la langue, le domaine, la base et le mode de connexion. Confirmez sous dix minutes. Après toute modification, relancez la vérification.
3. Connectez-vous et ouvrez **Administration → Résidence**. Vérifiez les accès avant d’importer des pièces. Avec Docker, rejouez le contrôle `docker/smoke.php` de votre parcours après installation.

> **Installation interrompue ?** Conservez le stockage, les fichiers de configuration et les marqueurs d’installation. Consultez la [procédure de reprise](../installation.md#obtenir-le-code-dinstallation) avant de réessayer.

[Sommaire](README.fr.md) · [Langues et exports →](langues.md)
