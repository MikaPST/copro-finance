# Stockage et première installation

## Coordonnées et sauvegardes

La migration `021.sql` crée `portal_contacts` pour la résidence. L’identifiant du compte est unique pour les fiches personnelles. Le portail vérifie les partages WordPress avec la révision de l’autorisation. Un nouveau mandat demande un nouveau choix de partage.

Une sauvegarde applicative complète conserve les fiches des cabinets et des prestataires. Elle exclut les comptes, les fiches personnelles et les consentements associés. Une restauration de cette sauvegarde nécessitera donc de ressaisir sa fiche personnelle. Le transfert d’un exercice exclut tout le carnet. Une copie brute de la base par l’hébergeur contient les données personnelles et doit rester protégée.

L’assistant prépare une nouvelle installation en SQLite ou MariaDB. Une installation existante conserve ses données et son mode de connexion. Il n’y a aucune conversion automatique de la base.

## Choix retenus

| Contexte | Stockage | Condition |
|---|---|---|
| Consultation et saisies occasionnelles | SQLite par défaut | Disque local privé et verrouillage fiable sur un serveur unique |
| Modifications simultanées fréquentes | MariaDB fortement conseillé | Base dédiée et utilisateur restreint à cette base |
| Hébergement mutualisé | Selon les services proposés | Vérifier le disque local pour SQLite ou la base dédiée pour MariaDB |
| Docker Compose | SQLite par défaut | Volume local persistant, sans partage de fichiers entre serveurs |
| Docker avec service de base de données | MariaDB sur demande | Réseau interne, volumes persistants, base sans port public |

Dans **Mode d’installation**, l’assistant propose SQLite au départ. Le menu **Usage prévu** adapte le conseil et le comparatif sans transmettre votre réponse au serveur. Vous confirmez vous-même le choix du moteur. Le pilote PHP permet de proposer MariaDB, puis la vérification des réglages contrôle la connexion, les droits et la disponibilité de la base vide. Avec Docker Compose, l’assistant reprend le moteur fixé au démarrage. Une mise à jour conserve le stockage existant. Toute migration exige une opération distincte.

Le nombre d’écritures simultanées et le type de stockage comptent davantage que le nombre de copropriétaires. [SQLite documente ces critères](https://sqlite.org/whentouse.html). Les PDF restent dans un espace privé, avec leurs références, pages et empreintes en base. La reconnaissance des PDF et le calcul des KPI sont indépendants du choix du moteur.

## Parcours de première installation

Pour un hébergement classique, suivre le [guide de première installation](installation.md#assistant-de-première-installation). Avec [Docker Compose](docker.md), préparer les secrets puis lancer la configuration du moteur choisi. Le nom de la base, le compte et le mot de passe de MariaDB sont alors fournis au service web. Un redémarrage utilise les volumes existants.

Le choix entre comptes locaux et WordPress est indépendant du stockage. Pour **WordPress**, installez [Copro Finance Connect](installation.md#copro-finance-connect) sur le site WordPress. Le portail communique avec lui en HTTPS.

## Base MariaDB dédiée

- Utiliser MariaDB 10.11 ou plus récent, une base vide en utf8mb4 et un compte dédié à cette seule base. Accorder directement SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX et TRIGGER. L’assistant ne crée pas de compte SQL.
- Sur le mutualisé, l’hébergeur fournit la base et ses identifiants. Si le serveur est distant, utiliser un réseau privé de confiance ou fournir le chemin absolu de l’autorité de certification pour vérifier TLS. PHP contrôle le certificat et la présence du chiffrement quand cette option est utilisée.
- Pour chaque moteur, une table de migrations conserve les versions installées. Les opérations d’écriture MariaDB prennent un verrou transactionnel avant de comparer les révisions. La création des tables et des déclencheurs est réalisée séparément sous un verrou d’installation. Les [instructions DDL de MariaDB](https://mariadb.com/docs/server/reference/sql-statements/transactions/sql-statements-that-cause-an-implicit-commit) peuvent valider implicitement une transaction.
- Garder une seule instance web avec un espace privé persistant. Les PDF, la charte et la configuration restent sur le système de fichiers. Le compte administrateur local et les sessions sont stockés dans accounts.sqlite pour SQLite et dans des tables privées pour MariaDB.

## Brouillons de relecture PDF

La migration 017 ajoute `review_drafts` sur SQLite et MariaDB. La table associe le compte, l’exercice et l’empreinte du document ou de sa version à une révision, une échéance et un contenu chiffré. La relecture ne conserve ni les pages du PDF, ni le texte lu, ni les miniatures. Le navigateur dérive la clé des masques à partir des octets du PDF et du contexte de relecture avec HKDF-SHA-256. Il chiffre les choix avec AES-GCM et un nouvel identifiant aléatoire de 12 octets par enregistrement. La confidentialité dépend aussi de la protection du PDF d’origine. L’accès au portail reste soumis aux droits du compte.

La fiche **Importations en cours** conserve sous un chiffrement distinct le nom du fichier, la page, le nombre de pages, les décomptes de vérification et d’exclusion, et éventuellement la référence à la version interne. Elle partage la révision et l’échéance du brouillon. Le serveur dérive la clé de la fiche pour le compte et l’exercice à partir de `.review-index.key` dans le stockage privé. Le navigateur lie chaque fiche au fichier lors du chiffrement. Cette clé permet d’afficher le nom sans rouvrir le PDF. Elle ne permet pas de déchiffrer les masques. Les anciennes lignes restent lisibles sans migration supplémentaire.

Chaque enregistrement repousse l’échéance de 30 jours. Une relecture expirée cesse immédiatement d’être accessible. La liste est en lecture seule. La prochaine opération de chargement, de sauvegarde ou de suppression purge les lignes expirées. La suppression de l’exercice supprime ses brouillons. Les sauvegardes et transferts produits par l’application excluent ces données temporaires et la clé de la liste. Une sauvegarde brute du moteur peut contenir les brouillons.

## Sauvegarder et changer de moteur

Les sauvegardes chiffrées d’exercices utilisent le même format pour les deux moteurs. Sur MariaDB, le serveur copie les tables financières dans un instantané SQLite soumis aux contraintes communes, dans une transaction de lecture. La liste exclut les comptes, les sessions, les paramètres SMTP et les accès MCP. Un déclencheur ne doit pas faire perdre le statut d’approbation lors de cette copie. L’extension pdo_sqlite reste donc nécessaire sur les deux installations.

Pour transférer des exercices, créer une sauvegarde dans **Administration → Exercices**, installer séparément le portail cible puis importer le fichier après vérification. Les exercices sont ajoutés en brouillon. Une année déjà présente est refusée. Contrôler dates, totaux, KPI et accès aux pièces avant de publier. Conserver l’environnement source jusqu’à la fin des vérifications.

Pour une reprise complète, conserver séparément la configuration privée, les secrets, le contenu du stockage et une sauvegarde cohérente du moteur incluant les comptes. Les archives d’exercices n’incluent ni les comptes actifs ni l’identité visuelle. La commande de restauration de maintenance extrait une copie SQLite dans un répertoire isolé et ne remplace aucune base active. Voir le [guide d’exploitation](exploitation.md).
