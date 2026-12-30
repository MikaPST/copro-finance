[Wiki](README.fr.md) · [English](maintenance.en.md) · **Français**

# Sauvegarder, restaurer et mettre à jour

**Que faudra-t-il retrouver ?** Un exercice transféré, une installation complète et un bilan à consulter correspondent à trois besoins différents.

| Objectif | Moyen à choisir | Résultat |
|---|---|---|
| Reprendre des périodes sur un autre portail | Sauvegarde chiffrée d’exercices | Dossiers ajoutés en brouillon avec les PDF sélectionnés |
| Redémarrer après perte d’un serveur | Plan de sauvegarde de l’exploitant | Base cohérente, pièces, comptes, configuration et services nécessaires |
| Remettre une synthèse aux copropriétaires | [Bilan PDF publié](comptes.md#lire-le-bilan-publié) | Document de consultation |

Le ZIP d’installation distribue le logiciel. Les données de la résidence se sauvegardent séparément dans un espace privé.

## Versions du portail et de Connect

Le portail et son extension WordPress ont des numéros indépendants. Pour la [livraison 1.6.1](https://github.com/MikaPST/copro-finance/releases/tag/v1.6.1), vérifiez chaque composant à son emplacement.

| Composant | Version de cette livraison | Où le mettre à jour ? |
|---|---|---|
| Copro Finance | 1.6.1 | [Administration → Maintenance](#mise-à-jour-en-un-clic) ou [hôte Docker](#docker) |
| Copro Finance Connect | 1.6.2 | [Extensions dans WordPress](#extension-wordpress) sur le site relié |

Avec des comptes locaux, seule la première ligne vous concerne. Le passage du portail 1.6.0 à 1.6.1 ne demande ni migration de schéma ni réimportation des exercices. [Vérifiez la langue du portail et celle de Connect](langues.md).

## Transférer des exercices

**Administrateur**, ouvrez **Administration → Exercices → Sauvegardes des exercices**.

1. Cliquez sur **Créer une sauvegarde** et cochez les exercices. Dans **Choisir les PDF**, chaque pièce retenue inclut toutes ses versions. Pour une pièce écartée, les écritures restent présentes et les liens vers cette pièce sont retirés de la copie.
2. Vérifiez le récapitulatif. Générez un mot de passe ou choisissez-en un d’au moins 12 caractères. Conservez-le séparément du fichier téléchargé `.zip.sealed`. Celui-ci peut contenir des échanges privés du conseil.
3. Sur la destination, ouvrez **Importer une sauvegarde**, sélectionnez le fichier puis **Vérifier la sauvegarde** avec le mot de passe correspondant. Contrôlez l’aperçu. Les exercices déjà présents sont exclus.
4. Choisissez les périodes et les PDF à reprendre, cochez **Je confirme l’ajout en brouillon** et confirmez l’import. Comparez les dates, les totaux et plusieurs pages justificatives à la source.
5. Reconfigurez les utilisateurs et les droits nécessaires. Vérifiez les accès avant toute nouvelle publication. Gardez le portail source jusqu’à la fin des contrôles.

Ce parcours permet aussi de [changer de moteur de stockage](../stockage.md#sauvegarder-et-changer-de-moteur). Les comptes, sessions, paramètres de messagerie, accès IA et liens de partage actifs restent en dehors du transfert. Si le fichier excède la limite du serveur, consultez le [transfert en ligne de commande](../exploitation.md#transfert-en-ligne-de-commande).

## Préparer une sauvegarde complète

**Responsable de l’hébergement**, convenez avec la résidence de la fréquence des copies, de leur emplacement indépendant, des personnes habilitées et du délai de remise en service. Préparez une alerte en cas d’échec et vérifiez la date de la dernière sauvegarde dans **Administration → Maintenance**.

- Conservez une copie cohérente de la base, du stockage privé avec son dossier `.languages/` et du coffre de PDF, ainsi que les originaux utiles conservés à part. Évitez la copie à chaud du seul fichier SQLite.
- Protégez séparément les comptes locaux, la configuration, les secrets et la version du logiciel. Si WordPress fournit les identités, prévoyez la reprise de la liaison et des identifiants correspondants.
- La sauvegarde applicative ne couvre pas les relectures personnelles en cours. Conservez le stockage privé et sa clé de suivi pour une reprise de l’instance.
- Avec Docker, sauvegardez les volumes persistants et les fichiers privés du projet. Pour MariaDB, utilisez une sauvegarde cohérente du moteur ou un arrêt maîtrisé avant copie. [Vérifier les volumes selon le moteur](../docker.md#conservation-et-maintenance).

## Tester la reprise du portail

Effectuez un premier exercice de restauration avec des données fictives, dans un environnement isolé sans envoi de courriel ni service externe actif.

1. Vérifiez la provenance et l’empreinte de l’archive, l’espace libre et la version du logiciel.
2. Pour une archive applicative locale, suivez le [guide de restauration privée](../exploitation.md#sauvegarde-privée-et-restauration). La commande de restauration crée un répertoire distinct. Configurez la cible de test pour ouvrir cette copie.
3. Contrôlez l’intégrité avec `php bin/finance.php check`. Comparez les périodes, les nombres d’écritures, les montants, les versions de PDF et leurs renvois. Testez les rôles et ouvrez un bilan publié.
4. Notez le temps de reprise et les écarts constatés. Avant la réouverture d’une instance restaurée, appliquez la procédure de révocation des sessions et des accès MCP sur **la cible restaurée**.

## Mettre à jour une installation

Planifiez l’arrêt des écritures. Lisez les [notes de version](../../CHANGELOG.md), testez une restauration et conservez de quoi revenir à l’ensemble cohérent précédent.

### Portail classique

#### Mise à jour en un clic

Sur une installation classique issue du ZIP, **seuls les administrateurs voient la version proposée et peuvent l’installer depuis le portail**. PHP doit pouvoir écrire dans le dossier du logiciel et le stockage privé. La recherche et l’installation en un clic fonctionnent sans tâche planifiée (cron). Pour Docker, [mettez à jour l’image depuis l’hôte](../docker.md#mise-à-jour-de-limage).

**Première mise à niveau.** Si votre portail ne propose pas encore cette fonction, utilisez la [commande de secours](#commande-de-secours) pour installer une version qui l’intègre. Si des fichiers ont été personnalisés ou qu’une migration est nécessaire, suivez les notes de version pour effectuer la mise à niveau manuellement.

La première visite d’un membre connecté déclenche la recherche de la dernière version stable sur GitHub. Cette visite peut être celle d’un copropriétaire, du syndic, d’un membre du conseil ou d’un administrateur. Le résultat est commun à toute l’installation pendant **24 h**. Passé ce délai, la prochaine visite authentifiée relance la recherche. En cas d’échec, le serveur attend **15 minutes** avant de permettre un nouvel essai automatique. Sans visite, cette recherche reste en attente.

La recherche seule ne lance aucune installation. GitHub voit l’adresse IP du serveur appelant. Aucun identifiant de résidence, cookie du portail ou document n’est transmis. Une notification signale la nouvelle version aux administrateurs.

Chaque retour dans **Maintenance** affiche le dernier résultat connu du serveur et l’heure du contrôle. La pastille **À jour** confirme que la version installée correspondait à la dernière version stable au moment de ce contrôle. Un contrôle de plus de 24 h ne permet plus d’afficher cette pastille.

**Vérifier maintenant** lance une nouvelle recherche sur GitHub à chaque clic. Les délais de 24 h et de 15 minutes concernent uniquement les recherches automatiques. Attendez la fin de la requête en cours pour recommencer. Pendant l’installation, suivez la progression sans lancer un autre contrôle.

1. Ouvrez **Administration → Maintenance → Mises à jour**. Pour relancer la recherche manuellement, choisissez **Vérifier maintenant**.
2. Lisez les notes de version et choisissez une période calme. Cliquez sur **Mettre à jour vers…**. Pour un changement de série, contrôlez les deux versions et confirmez dans la fenêtre qui s’ouvre. Votre accord porte sur cette version et ce ZIP uniquement.
3. **Gardez l’onglet ouvert jusqu’à la fin.** Ouvrez **Détail des étapes** pour suivre le téléchargement, le contrôle des fichiers, la sauvegarde et l’installation. Le portail suspend brièvement les accès pendant la sauvegarde et le remplacement.
4. Consultez le résultat et le nom de la sauvegarde. Actualisez le portail et contrôlez la version installée dans **Maintenance**.

Le pourcentage indique une estimation selon les étapes confirmées par le serveur. Le temps écoulé s’affiche séparément. Si aucun signal n’arrive pendant 30 secondes, un message apparaît et la barre conserve sa dernière valeur. Certains hébergeurs regroupent les réponses. Laissez l’onglet ouvert, sans relancer l’installation. Seule la confirmation de la version installée porte la barre à **100 %**.

**Le bouton manque sur une version antérieure à la 1.5.3.** Avant de lancer l’installation, rechargez la page avec **Ctrl + F5** (ou **Cmd + Maj + R** sur Mac). À partir de la 1.5.3, le portail change les adresses des scripts et des styles à chaque version. Un rechargement normal suffit après la mise à jour.

**Si vous fermez l’onglet pendant la préparation**, revenez dans **Mises à jour** et choisissez **Reprendre la mise à jour** dans les 15 minutes suivant la demande. Si la demande a expiré ou si l’empreinte du ZIP a changé, cliquez sur **Vérifier maintenant**, relisez les notes et choisissez à nouveau la version.

**Compatibilité depuis la 1.5.1.** Les correctifs de la série installée restent accessibles en un clic. Une série plus récente de la même version majeure (par exemple de 1.5.x à 1.6.x) nécessite une confirmation. Le portail vérifie les archives, les fichiers locaux, la version de départ, PHP, ses extensions, le moteur et les migrations appliquées à la base. Si les prérequis de la cible manquent, si une migration est nécessaire ou en cas de changement de version majeure, suivez les notes de version pour une intervention manuelle.

**Si la sauvegarde échoue, aucun fichier du portail n’est remplacé.** Contrôlez l’espace libre, les droits d’écriture et l’intégrité des pièces. Avant chaque remplacement, le portail crée et vérifie une archive des exercices et des justificatifs dans `backups/` du stockage privé. Conservez aussi une [sauvegarde complète](#préparer-une-sauvegarde-complète) des comptes, fiches personnelles, secrets et réglages d’accès.

#### E-mails aux administrateurs

Lors du passage depuis une version antérieure à la 1.5.7, l’e-mail de confirmation utilise encore la présentation de la version de départ. Pour vérifier la charte enregistrée après installation, envoyez un [test SMTP](../exploitation.md#messagerie-smtp). À partir d’une mise à jour lancée en 1.5.7, le portail charge le modèle au moment de composer la confirmation.

Avec la [messagerie SMTP activée et testée](../exploitation.md#messagerie-smtp), le portail avertit par défaut les administrateurs actifs. Dans **Administration → Maintenance → Mises à jour**, vous pouvez activer ou désactiver séparément les deux envois.

| Événement | Quand le portail envoie l’e-mail |
|---|---|
| Nouvelle version disponible | Dès que le portail la détecte, si l’installation automatique est désactivée ou si la version sort de la série installée. |
| Installation réussie | Après la réussite de la mise à jour, y compris si elle a été installée automatiquement. |

Chaque administrateur reçoit au plus un e-mail par version et par événement. Les visites suivantes et les vérifications manuelles ne répètent pas l’annonce. Sans messagerie opérationnelle, consultez **Maintenance** pour vérifier la version et le résultat de l’installation.

#### Traitement facultatif en arrière-plan

Pour que l’hébergeur puisse traiter les demandes même après la fermeture de l’onglet, programmez la commande suivante **toutes les minutes** avec le compte du portail. Adaptez le chemin au dossier privé de cette installation. Utilisez PHP 8.5 en ligne de commande avec cURL, ZIP, PDO SQLite et les autres extensions du portail, ainsi que les mêmes variables de configuration privée.

```sh
php '/chemin/vers/copro-finance/bin/update.php' --worker
```

Si le panneau d’hébergement demande cinq champs pour la fréquence, indiquez `* * * * *` et collez la commande séparément. La tâche `--worker` traite uniquement les demandes lancées par un administrateur. Sans demande, elle ne contacte pas GitHub. Retrouvez le résultat dans **Maintenance**. Si la tâche ne passe pas, vérifiez le chemin, la fréquence, le journal PHP et les droits du compte utilisé.

#### Commande de secours

Les messages de maintenance suivent la langue du portail. Pour choisir une autre langue le temps d’une commande, utilisez [la variable `COPRO_FINANCE_LANG`](langues.md#hébergement-et-intégrations).

**Mise à jour par SSH** · Le ZIP classique contient le script `bin/update.php`. Utilisez le compte du site et le même environnement PHP que le portail. Sauvegardez l’installation et vérifiez les notes GitHub. Si vous avez installé le portail avec la commande Linux du README, exécutez ceci depuis la racine publique du domaine. Le lien `index.php` permet de retrouver le répertoire privé sans recopier son chemin.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Pour vérifier la version sans l’installer, remplacez `--apply` par `--check`. Cette recherche peut déclencher une notification si elle est activée. Si les liens de l’installation Linux ne sont pas utilisés, placez-vous dans le dossier privé contenant `bin/` et `app/`.

| Commande dans le dossier privé | Effet |
|---|---|
| `php bin/update.php --check` | Consulte la dernière version stable de GitHub. |
| `php bin/update.php --apply` | Vérifie à nouveau la version stable, les archives et la compatibilité puis sauvegarde les exercices et les pièces avant installation. |
| `php bin/finance.php check` | Affiche le moteur et les résultats des contrôles d’intégrité. |

L’installation ponctuelle accepte aussi un changement de série si le schéma reste identique. Le serveur GitHub peut proposer une version ultérieure entre les deux commandes. Après l’installation, actualisez la page et vérifiez la version dans **Administration → Maintenance**. Si un fichier est personnalisé, gardez sa copie et utilisez la procédure manuelle.

**Depuis 1.5.0 vers 1.5.1** · Utilisez le bouton de la page Maintenance. Connect reste en version 1.6.0.

**Depuis 1.4.x vers 1.5.1** · Le schéma reste en version 021. L’ancien bouton reste limité aux correctifs de la même série. Utilisez une dernière fois la [commande de secours](#commande-de-secours) après sauvegarde. Remplacez ensuite le ZIP de Connect par la version 1.6.0 sans désinstaller l’extension. [Confirmez votre compte comme administrateur principal](acces.md#administrateur-principal), puis vérifiez les profils autorisés.

#### Migrer les tables du portail

Le bouton et `--apply` refusent un changement de schéma. Les migrations peuvent modifier des données durablement. En particulier, MariaDB peut valider une modification de table même si une opération ultérieure échoue.

1. Identifiez la version de départ et les éventuelles étapes intermédiaires dans les notes de livraison. Essayez la migration sur une copie isolée.
2. Suspendez les accès au site et les tâches planifiées. Préparez une [sauvegarde complète](#préparer-une-sauvegarde-complète) de la base et des fichiers. Conservez l’ancien code, la configuration, les comptes et les secrets. La sauvegarde des exercices seule ne suffit pas.
3. Vérifiez l’empreinte du ZIP cible et extrayez-le dans un **nouveau répertoire privé**. Rattachez la configuration privée et le stockage existants. Vérifiez les chemins absolus, en particulier le répertoire de stockage SQLite ou le nom de la base MariaDB dédiée au portail. Sur une configuration vierge, `init` pourrait créer une base vide.
4. Depuis le nouveau dossier, avec le compte du site, lancez les commandes suivantes.

```sh
php bin/finance.php init && php bin/finance.php check
```

Le script utilise `schema_migrations` pour appliquer dans l’ordre les fichiers manquants de `migrations/` pour SQLite ou de `migrations/mariadb/` pour MariaDB. Le pilote PDO MySQL sert à connecter MariaDB 10.11 ou ultérieur. MySQL seul n’est pas pris en charge. La commande `finance.php migrate` concerne les anciens formats de données, pas les tables SQL.

**Avant de rouvrir**, contrôlez le résultat (`integrity` vaut `ok`, `foreignKeys` vaut `0`), la version, les comptes et un exercice connu avec ses pièces. Faites pointer le domaine vers le nouveau `public/`. Si vous utilisez les liens créés par l’installateur Linux, mettez à jour les liens du portail, notamment `index.php` et `assets`, en préservant les fichiers propres à l’hébergeur. Réactivez ensuite les tâches planifiées avec les bons chemins.

**En cas d’erreur**, gardez le site en maintenance. Restaurez ensemble la base, les fichiers et la configuration de la même sauvegarde avant de rétablir l’ancien code. Ne forcez pas la reprise en modifiant `schema_migrations`. Sans terminal, demandez à l’hébergeur d’exécuter les commandes ou utilisez une tâche PHP ponctuelle.

**Exemple historique** · La migration 021 du [ZIP 1.4.0](https://github.com/MikaPST/copro-finance/releases/download/v1.4.0/Copro-Finance-1.4.0.zip) ajoute le carnet de contacts aux installations 1.3.x. Vérifiez son ouverture avant la reprise des saisies.

Pour passer de 1.1.0 à 1.2.0, faites une première installation manuelle du [ZIP du portail](https://github.com/MikaPST/copro-finance/releases/tag/v1.2.0) pendant une interruption planifiée. Conservez le stockage privé et `config/local.php` ou sa variante externe. Faites pointer le domaine sur le nouveau `public/`. Contrôlez `php bin/finance.php check` puis la connexion. Le schéma reste inchangé.

#### Correctifs automatiques quotidiens

Cette option facultative permet d’installer les correctifs de la même série sans clic à chaque nouvelle version. Elle est désactivée par défaut et fonctionne indépendamment de `--worker`.

1. Dans **Administration → Maintenance → Mises à jour**, cochez **Installer automatiquement les correctifs** pour autoriser ces installations.
2. Dans les tâches planifiées de votre hébergement, configurez une exécution quotidienne pendant une période calme, avec PHP 8.5 en ligne de commande et le compte du site. Adaptez ce chemin et conservez les mêmes variables de configuration privée que pour le portail.

```sh
php /chemin/vers/copro-finance/bin/update.php --scheduled
```

Décochez la case pour suspendre les recherches et installations de la tâche `--scheduled`. La vérification à l’ouverture du portail et la mise à jour en un clic restent disponibles.

#### Contrôles et dépannage

Le programme vérifie la provenance et les empreintes des ZIP courant et cible indiquées par GitHub. Il refuse les fichiers modifiés, les liens symboliques, les dépôts de développement et les changements de migration. La même source GitHub fournit les téléchargements et leur empreinte. Cette vérification repose sur le dépôt et les certificats HTTPS. Elle n’apporte pas de signature indépendante.

Le portail doit pouvoir lire les fichiers après le remplacement. Le compte de maintenance doit pouvoir écrire dans le dossier du logiciel et le stockage privé. Gardez la vérification des horodatages du cache PHP active ou redémarrez PHP après une mise à niveau. Si le portail est occupé, une demande ponctuelle échouée exige un nouveau clic. La tâche quotidienne pourra reprendre lors de son prochain passage si elle reste activée.

La sauvegarde applicative précédant le remplacement complète la copie privée décrite plus haut. Une erreur de remplacement déclenche la remise en place des fichiers antérieurs. Si le serveur s’arrête brutalement et que `.copro-updating` demeure, conservez la maintenance, restaurez le code antérieur depuis `.copro-previous.zip` dans un dossier neuf, rattachez la configuration et le stockage privés, puis vérifiez l’intégrité avant de rouvrir le service. Ne supprimez jamais le marqueur pour exposer une copie incomplète.

### Docker

Dès la 1.5.15, la première visite d’un membre connecté déclenche une recherche au maximum une fois par 24 h. Les administrateurs peuvent vérifier à tout moment. Les notifications SMTP de disponibilité sont facultatives. Seul l’hôte applique le changement d’image.

En cas de nouvelle version, **Maintenance** affiche le numéro annoncé et une seule commande à copier, `docker pull ghcr.io/mikapst/copro-finance:latest`. Elle télécharge la dernière image stable. Pour l’appliquer, recréez le conteneur avec les mêmes volumes et réglages.

Pour passer de 1.2 à 1.3, reprenez vos paramètres et identifiants de base dans les nouveaux fichiers Compose avant le démarrage. Sur un site existant, conservez vos secrets.

Utilisez [la procédure sur l’hôte](../docker.md#mise-à-jour-de-limage) et gardez le même projet Compose, les volumes et les secrets.

### Extension WordPress

Pour les partages personnels du carnet, utilisez **Connect 1.5.0 ou ultérieur**. Remplacez le ZIP en gardant la liaison active. Un changement de profil conserve la fiche de la personne et retire ses partages jusqu’à ce qu’elle les renouvelle.

Dès Connect 1.3.0, activez les mises à jour automatiques depuis la liste des extensions WordPress. Pour une version antérieure, remplacez le ZIP une première fois en gardant l’extension active. Sa désactivation supprime la liaison. [Suivre le remplacement pas à pas](../installation.md#mettre-à-jour-copro-finance-connect).

Après la mise à jour, testez la connexion, la consultation d’une publication, l’ouverture d’un PDF autorisé et l’enregistrement d’une fiche sur un environnement d’essai.

[← Assistants IA](assistants.md) · [Sommaire](README.fr.md) · [Questions fréquentes →](questions.md)
