[Wiki de Copro Finance](README.md) › Maintenance

# Sauvegarder, restaurer et mettre à jour

**Que faudra-t-il retrouver ?** Un exercice transféré, une installation complète et un bilan à consulter correspondent à trois besoins différents.

| Objectif | Moyen à choisir | Résultat |
|---|---|---|
| Reprendre des périodes sur un autre portail | Sauvegarde chiffrée d’exercices | Dossiers ajoutés en brouillon avec les PDF sélectionnés |
| Redémarrer après perte d’un serveur | Plan de sauvegarde de l’exploitant | Base cohérente, pièces, comptes, configuration et services nécessaires |
| Remettre une synthèse aux copropriétaires | [Bilan PDF publié](comptes.md#lire-le-bilan-publié) | Document de consultation |

Le ZIP d’installation distribue le logiciel. Les données de la résidence se sauvegardent séparément dans un espace privé.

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

- Conservez une copie cohérente de la base, du stockage privé et du coffre de PDF, ainsi que les originaux utiles conservés à part. Évitez la copie à chaud du seul fichier SQLite.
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

**Une commande depuis le dossier public** · Sauvegardez l’installation et vérifiez les notes GitHub. Si vous avez installé le portail avec la commande Linux du README, exécutez ceci depuis la racine publique du domaine. Le lien `index.php` permet de retrouver le répertoire privé sans recopier son chemin.

```bash
(p=$(realpath ./index.php) && cd "$(dirname "$p")/.." && php bin/update.php --apply)
```

Vous pouvez aussi lancer `php bin/update.php --check` puis `php bin/update.php --apply` directement depuis le répertoire privé. Après l’installation, actualisez la page et vérifiez la version dans **Administration → Maintenance**. Si un fichier est personnalisé, gardez sa copie et utilisez la procédure manuelle.

**Depuis 1.4.0** · La 1.4.1 conserve le schéma 021. Mettez aussi à jour Connect en 1.5.1 pour le [nettoyage des comptes WordPress](acces.md#départ-dun-membre-wordpress). Remplacez le ZIP du connecteur en place, en gardant la liaison active.

**Passage de la série 1.3 à la 1.4.0** · La migration 021 ajoute le carnet de contacts. Le programme de mise à jour automatique refuse les changements de schéma. Pendant la maintenance, conservez une copie privée de la base complète, des comptes, du stockage, de la configuration et des secrets. Extrayez le [ZIP 1.4.0](https://github.com/MikaPST/copro-finance/releases/download/v1.4.0/Copro-Finance-1.4.0.zip) dans un nouveau dossier. Rattachez la configuration et le stockage existants. Depuis le nouveau dossier, avec le compte du portail, lancez ces deux commandes.

```sh
php bin/finance.php init
php bin/finance.php check
```

Sans terminal, utilisez une tâche ponctuelle PHP du panneau d’hébergement ou demandez à l’hébergeur d’exécuter ces commandes. Vérifiez que l’intégrité est `ok` et que `foreignKeys` vaut zéro. Faites pointer le domaine sur le nouveau `public/` et testez l’ouverture du carnet avant de rouvrir les accès. En cas d’échec, restaurez ensemble le code et la sauvegarde privée d’avant migration. Une sauvegarde des exercices seuls exclut les comptes et les fiches personnelles.

Pour passer de 1.1.0 à 1.2.0, faites une première installation manuelle du [ZIP du portail](https://github.com/MikaPST/copro-finance/releases/tag/v1.2.0) pendant une interruption planifiée. Conservez le stockage privé et `config/local.php` ou sa variante externe. Faites pointer le domaine sur le nouveau `public/`. Contrôlez `php bin/finance.php check` puis la connexion. Le schéma reste inchangé.

1. Ouvrez **Administration → Maintenance → Mises à jour**. **Vérifier maintenant** interroge la dernière livraison stable du dépôt public. Seule la version du projet est recherchée. Le serveur GitHub voit l’adresse IP du serveur appelant. Aucun identifiant de résidence, cookie du portail ou document n’est transmis.
2. Pour les correctifs de la même série, cochez **Installer automatiquement les correctifs**. Cette autorisation est désactivée initialement. Elle ne modifie aucun fichier du serveur web.
3. Dans les tâches planifiées de votre hébergement, configurez une exécution quotidienne pendant une période calme, avec PHP 8.5 en ligne de commande et le compte du site. Adaptez ce chemin et conservez les mêmes variables de configuration privée que pour le portail.

```sh
php /chemin/vers/copro-finance/bin/update.php --scheduled
```

Le mode `--check` recherche une version. Le mode `--apply` lance une installation ponctuelle depuis la dernière version stable, y compris pour une nouvelle série sans changement de schéma. Avec `--scheduled`, décocher la case suspend les recherches et les installations. Sans tâche planifiée disponible, utilisez le remplacement manuel.

Le programme vérifie la provenance et les empreintes des ZIP courant et cible indiquées par GitHub. Il refuse les fichiers modifiés, les liens symboliques, les dépôts de développement et les changements de migration. La même source GitHub fournit les téléchargements et leur empreinte. Cette vérification repose sur le dépôt et les certificats HTTPS. Elle n’apporte pas de signature indépendante.

Le portail doit pouvoir lire les fichiers après le remplacement. Le compte de maintenance doit pouvoir écrire dans le dossier du logiciel et le stockage privé. Gardez la vérification des horodatages du cache PHP active ou redémarrez PHP après une mise à niveau. En cas de consultation active, la tâche peut échouer et reprendre au passage suivant. Vérifiez la dernière exécution dans la carte de maintenance.

La sauvegarde applicative précédant le remplacement complète la copie privée décrite plus haut. Une erreur de remplacement déclenche la remise en place des fichiers antérieurs. Si le serveur s’arrête brutalement et que `.copro-updating` demeure, conservez la maintenance, restaurez le code antérieur depuis `.copro-previous.zip` dans un dossier neuf, rattachez la configuration et le stockage privés, puis vérifiez l’intégrité avant de rouvrir le service. Ne supprimez jamais le marqueur pour exposer une copie incomplète.

### Docker

Pour passer de 1.2 à 1.3, reprenez vos paramètres et identifiants de base dans les nouveaux fichiers Compose avant le démarrage. Sur un site existant, conservez vos secrets.

Utilisez [la procédure sur l’hôte](../docker.md#mise-à-jour-de-limage) et gardez le même projet Compose, les volumes et les secrets.

### Extension WordPress

Pour les partages personnels du carnet, utilisez **Connect 1.5.0 ou ultérieur**. Remplacez le ZIP en gardant la liaison active. Un changement de profil conserve la fiche de la personne et retire ses partages jusqu’à ce qu’elle les renouvelle.

Dès Connect 1.3.0, activez les mises à jour automatiques depuis la liste des extensions WordPress. Pour une version antérieure, remplacez le ZIP une première fois en gardant l’extension active. Sa désactivation supprime la liaison. [Suivre le remplacement pas à pas](../installation.md#mettre-à-jour-copro-finance-connect).

Après la mise à jour, testez la connexion, la consultation d’une publication, l’ouverture d’un PDF autorisé et l’enregistrement d’une fiche sur un environnement d’essai.

[← Assistants IA](assistants.md) · [Sommaire](README.md) · [Questions fréquentes →](questions.md)
