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

**Hébergement PHP.** Vérifiez le nouveau paquet. Préservez la configuration et le stockage privés. Depuis la racine privée de la version installée, avec le compte système du site, appliquez la [procédure de mise à niveau de la base](../installation.md#installation-vierge) puis vérifiez son intégrité avant de reprendre les modifications.

**Docker.** Gardez le même projet Compose, les mêmes fichiers de configuration, volumes et secrets. Ne relancez pas la génération initiale des secrets. Évitez les commandes qui suppriment les volumes. Rejouez le contrôle de démarrage du [parcours Docker](../docker.md#terminer-linstallation).

**WordPress.** Dans **Utilisateurs et connexion**, comparez la version active de Connect au ZIP du portail. Remplacez le ZIP en gardant l’extension active. Sa désactivation supprime la liaison. [Suivre le remplacement pas à pas](../installation.md#mettre-à-jour-copro-finance-connect).

Après la mise à jour, testez la connexion, la consultation d’une publication, l’ouverture d’un PDF autorisé et l’enregistrement d’une fiche sur un environnement d’essai.

[← Assistants IA](assistants.md) · [Sommaire](README.md) · [Questions fréquentes →](questions.md)
