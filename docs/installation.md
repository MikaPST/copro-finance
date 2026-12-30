# Installation isolée et migration

## Assistant de première installation

Choisissez le fichier **Copro-Finance-VERSION.zip** pour l’installation classique. Il contient le portail PHP et le programme d’installation. L’archive du connecteur s’installe uniquement dans WordPress. L’archive Docker s’adresse aux serveurs utilisant des conteneurs. Vérifiez le fichier `.sha256` correspondant avant l’extraction.

Pour Docker, suivez le [guide des deux configurations Compose](docker.md). Les étapes suivantes concernent une installation neuve hors Docker. Une installation existante garde son fichier de configuration et ne repasse pas par l’assistant.

1. Extraire l’archive dans un dossier privé. Faire pointer le domaine HTTPS sur son seul sous-dossier `public`. Désactiver les caches de pages sur ce domaine. Prévoir PHP 8.5 64 bits, Argon2id, PDO SQLite, fileinfo, mbstring, zip, sodium, iconv, SimpleXML et GD pour les logos. Ajouter PDO MySQL pour MariaDB. Utiliser un dossier `config` privé accessible par PHP. Il ne doit jamais être servi par le site.
2. Pour **SQLite**, prévoir un disque local avec un verrouillage fiable et une seule instance web. Si plusieurs personnes modifient souvent les comptes en même temps, préparer de préférence une [base MariaDB dédiée](stockage.md#base-mariadb-dédiée). En hébergement mutualisé, vérifier les possibilités de stockage auprès de l’hébergeur. Les options du compte WordPress restent indépendantes du choix de base.
3. Depuis la racine du paquet, exécuter `php bin/install.php prepare` avec le même compte système que le site. Conserver en privé le code généré. Sans terminal, déposer dans `config/installation.key` une chaîne aléatoire de 64 caractères hexadécimaux produite par un gestionnaire de mots de passe. Ne jamais la placer dans une URL ou un dossier public.
4. Ouvrir le domaine du portail. Dans **Mode d’installation**, l’installation simplifiée avec SQLite est présélectionnée. Ouvrir **Comment choisir ?** pour consulter le comparatif et préciser l’**Usage prévu**. Le badge **Recommandé** s’adapte à la réponse. Pour changer de moteur, appliquer le conseil ou sélectionner directement la carte souhaitée. Saisir le code et passer à **Base de données**. SQLite se configure automatiquement. Pour MariaDB, indiquer l’hôte, le port, la base, le compte dédié et son mot de passe. Pour un serveur distant, renseigner également le certificat de confiance ou utiliser un réseau privé de confiance.
5. Choisir **Comptes locaux** pour créer le premier administrateur avec un mot de passe de 15 à 128 caractères, ou **WordPress** pour [installer Copro Finance Connect](#copro-finance-connect) depuis le ZIP fourni dans l’assistant.
6. Cliquer sur **Vérifier les réglages** puis contrôler le récapitulatif. Le contrôle teste l’accès au stockage et, pour MariaDB, les droits et la vacuité de la base sans créer de tables. L’aperçu expire après dix minutes. Une modification nécessite une nouvelle vérification.
7. Confirmer et installer. Le portail active sa configuration privée après l’initialisation. Se connecter puis ouvrir **Administration → Résidence → Identité visuelle** pour personnaliser le site. Dans **Exercices**, créer le premier exercice ou importer une sauvegarde.

Au premier affichage, l’assistant utilise le thème clair. La lune ou le soleil en haut à droite permet de changer de thème pour cet onglet. Le portail conserve sa propre préférence.

### Choisir la langue

Avec le ZIP ou Docker, l’assistant propose une langue selon les préférences du navigateur. Sélectionnez **Français**, **English**, **Italiano**, **Español**, **Deutsch** ou **Português**. Le français est utilisé si aucune langue du navigateur ne correspond. Ce choix devient la langue du portail à la fin de l’installation.

- **Administration → Résidence → Langue du portail** permet à l’administrateur principal de changer la langue commune. Elle s’applique à la connexion, aux tableaux publics et aux comptes sans choix personnel.
- **Mon profil → Langue d’affichage** permet à chaque membre de choisir sa langue sur tous ses appareils, avec un compte local ou WordPress. L’option **Suivre la langue du portail** rétablit le choix commun. Les e-mails du portail suivent la préférence du destinataire.

Après une mise à jour depuis la série 1.5, le portail reste en français. Si une ancienne installation locale ne permet pas d’identifier l’administrateur principal, suivez la commande affichée dans la rubrique **Langue du portail** sur le serveur. Conservez le sous-dossier privé `.languages/` avec le reste du stockage lors d’un transfert d’hébergement.

Le choix de langue conserve les textes saisis, les pièces, les montants en euros et les dates comptables. Les exports utilisent la langue du membre qui les génère. La reconnaissance des relevés est prévue pour les documents français.

**Copro Finance Connect 1.6.2** utilise la langue du compte WordPress pour ses réglages et ses alertes. Pour la modifier, ouvrez **Comptes → Profil → Langue** dans WordPress. Si cette langue ne figure pas parmi les six langues proposées, Connect utilise le français. Ce choix reste indépendant de la langue dans **Mon profil** sur le portail.

### Obtenir le code d’installation

Le bouton **Aide** à côté du champ **Code d’installation** indique où trouver le fichier privé. Sur un hébergement mutualisé, ouvrez **Avec un terminal ou un accès SSH** pour copier la commande de votre choix. Si `config/installation.key` existe, ouvrez-le et copiez sa ligne dans l’assistant. Ce code sert uniquement à l’installation.

Pour une installation neuve, lancez une seule commande depuis la racine du paquet avec le compte système du site. La commande recommandée `php bin/install.php prepare` vérifie aussi le dossier de stockage. Sous Linux, avec OpenSSL disponible et le dossier privé par défaut, vous pouvez également utiliser cette commande.

```sh
(umask 077 && set -C && code=$(openssl rand -hex 32) && printf '%s\n' "$code" > config/installation.key && cat config/installation.key)
```

Cette commande affiche 64 caractères hexadécimaux et refuse de remplacer un fichier existant. Collez le code dans l’assistant. Sans accès au terminal, suivez l’étape 3 ci-dessus.

La configuration par défaut est `config/local.php`. Les données sont dans `config/storage`. Les variables de serveur `COPRO_FINANCE_CONFIG` et `COPRO_FINANCE_STORAGE` permettent de choisir d’autres chemins privés, identiques en console et sur le site. Une installation manuelle avec un code géré par fichier externe peut renseigner `COPRO_FINANCE_INSTALL_TOKEN_FILE`. Sans cette variable, la clé locale est retirée à la fin.

**En cas d’interruption**, conserver le contenu du stockage, la base et les fichiers privés. Les marqueurs `.pending` et `.installed` empêchent une seconde création si la configuration disparaît. Ne pas les effacer pour relancer le portail. Si une configuration existe déjà, la restaurer avec son stockage. Si la toute première installation a échoué avant l’activation, vérifier les journaux, les tables et les droits en privé, puis réessayer avec une cible vide distincte. Ne pas renommer un fichier incomplet pour forcer son activation.

Les étapes suivantes décrivent l’alternative manuelle et la maintenance des anciennes installations.

## Préparer le serveur de recette

1. Créer une racine hors des autres sites et y extraire le package vérifié. Exemple de chemins fictifs sous /home/COMPTE/finance-rec et /home/COMPTE/donnees-rec. Séparer les sessions, la base, les fichiers, les sauvegardes et le domaine de recette. Pour la connexion WordPress, prévoir aussi un site de recette distinct. Aucune exposition de la racine du paquet.
2. Configurer la racine du vhost sur /home/COMPTE/finance-rec/public, HTTPS obligatoire et exclusion des caches LiteSpeed, proxy et CDN pour toutes les pages dynamiques. Vérifier la prise en charge des directives de public/.htaccess sur REC. Conserver les règles existantes lors d'une adaptation. La seule entrée PHP publique est index.php.
3. Choisir la même version PHP en CLI et web. Vérifier via `php -v` et `php -m`. Recommandations provisoires de recette pour les dépôts de 20 Mio, upload_max_filesize=20M, post_max_size=24M et memory_limit=256M ou plus. Tester la mémoire réelle, en particulier lors des ZIP. Maintenir display_errors désactivé.
4. Créer le stockage avec droits 700 et protéger les fichiers par 600 si le compte PHP le permet. Copier config/example.php vers config/local.php. Adapter auth_mode, portal et storage. Utiliser des origines HTTPS sans barre finale, des chemins absolus et une racine privée déjà créée. Aucune modification du wp-config dans ce projet. COPRO_FINANCE_CONFIG permet de choisir un autre fichier privé. Si public a été déplacé, renseigner COPRO_FINANCE_APP avec le chemin absolu de app et la clé public du fichier de configuration avec celui du vhost pour la CLI.
5. Pour WordPress, privilégier la génération du ZIP et le test de connexion dans l’assistant. Avant tout essai, vérifier que les deux adresses correspondent à des environnements de recette et que le site WordPress ne possède aucune liaison active à conserver.

## Copro Finance Connect

Le choix **WordPress** utilise exclusivement **Copro Finance Connect**. Il assure le rôle de fournisseur d’identité. Le portail agit comme client OpenID Connect. Une seule liaison est active par site WordPress.

### Avant de commencer

- Ouvrez le portail à son adresse définitive, par exemple `https://finance.example.org`. WordPress peut utiliser un autre hébergeur et un sous-dossier. Vérifiez l’adresse publique du site, par exemple `https://www.example.org/residence`. Les deux sites doivent disposer d’un certificat HTTPS valide sur le port 443. L’adresse de retour est exactement `https://finance.example.org/?action=oidcCallback`.
- Sur le portail, activez les extensions PHP cURL, OpenSSL, Sodium, ZIP et les sessions PHP sur fichiers. Autorisez les connexions HTTPS sortantes vers WordPress, dont le domaine doit résoudre vers une IPv4 publique. En HTTP local, l’assistant permet seulement les comptes locaux.
- Côté WordPress, prévoyez WordPress 6.4 ou plus récent, PHP 8.2 ou plus récent en 64 bits, OpenSSL avec RSA et AES-256-GCM, et les droits d’installation d’une extension. Activez le connecteur par site. Vérifiez que l’hébergeur transmet l’en-tête HTTP `Authorization` à PHP. Excluez du cache les URL contenant `copro_finance` et le retour `oidcCallback`. Masquez les paramètres de ces requêtes dans les journaux du serveur et du proxy.
- Téléchargez l’extension depuis un portail que vous administrez et dont vous avez vérifié la provenance. Installer une extension donne à son code les privilèges du serveur WordPress. Vérifiez le paquet et les adresses avant d’autoriser une liaison.

### Relier les deux sites

1. Dans l’assistant, saisissez l’adresse publique du site WordPress. Cliquez sur **Télécharger Copro Finance Connect (.zip)**. Le fichier contient le code de l’extension et `preset.json` avec le numéro de format et les deux adresses. Aucun secret ni certificat privé ne voyage dans ce fichier.
2. Sur WordPress, ouvrez **Extensions → Ajouter une extension → Téléverser une extension**. Installez le ZIP puis activez-le. Le ZIP standard fourni séparément demande de saisir l’adresse du portail à la main.
3. Dans **Réglages → Copro Finance Connect**, vérifiez les deux adresses, autorisez votre compte administrateur et cliquez sur **Créer la liaison**. WordPress génère la clé de signature et le secret. Copiez l’identifiant et le secret client directement dans l’assistant. Ce secret est affiché une seule fois.
4. Cliquez sur **Tester la connexion**, autorisez l’ouverture de la fenêtre WordPress et identifiez-vous si nécessaire. Après le test, le nom de l’administrateur doit apparaître. Vérifiez le récapitulatif et confirmez sous dix minutes. Si la liaison change, recommencez le test. Le portail conserve le secret exclusivement dans sa configuration privée.
5. Dans **Administration → Résidence → Utilisateurs et connexion**, ouvrez **Associer les rôles**. Vérifiez les effectifs et les comptes à exclure avant d’activer les règles. Avec une nouvelle liaison Connect 1.6.0 ou ultérieure, le compte administrateur qui crée puis confirme la liaison devient automatiquement le seul [administrateur principal](wiki/acces.md#administrateur-principal). Les autres administrateurs WordPress sont sans accès au portail par défaut. Consultez le [guide des accès](utilisation.md#utilisateurs-et-connexion).
6. Testez chaque profil, un compte non autorisé et le retrait d’une autorisation pendant une session. Un membre se connecte en cliquant sur **Continuer avec WordPress**. Un compte WordPress seul ne donne aucun accès. Le portail affiche les comptes à la demande sans importer l’annuaire dans sa base.

### Mettre à jour Copro Finance Connect

Depuis une installation 1.4.x, mettez le portail à niveau avant de remplacer le ZIP de Connect en place. Conservez la liaison et confirmez le [titulaire](wiki/acces.md#administrateur-principal) depuis le portail. Une simple connexion ne choisit personne pour une liaison antérieure.

Le partage des fiches personnelles du carnet avec des comptes WordPress nécessite **Connect 1.5.0** ou ultérieur. Le portail vérifie les profils auprès du connecteur sans lui transmettre les coordonnées. Si la vérification est indisponible, la diffusion des fiches personnelles aux groupes est suspendue.

À partir du portail 1.4.1, installez **Connect 1.5.1** pour synchroniser les [départs de membres](wiki/acces.md#départ-dun-membre-wordpress). Vérifiez d’abord les exclusions, qui entraînent la suppression des fiches personnelles concernées. Après remplacement de l’extension active, connectez-vous et ouvrez le carnet.

**À partir de Connect 1.3.0**, ouvrez **Extensions → Extensions installées → Copro Finance Connect**. Cliquez sur **Activer les mises à jour auto** si cette option est disponible sur le site. WordPress utilise ses contrôles périodiques et le ZIP standard de la dernière livraison stable du projet. Le connecteur doit rester actif pour enregistrer son service de mise à jour. Pour vérifier manuellement, ouvrez **Tableau de bord → Mises à jour → Vérifier à nouveau**.

**Avec une version plus ancienne**, remplacez l’extension une première fois par le [ZIP officiel](https://github.com/MikaPST/copro-finance/releases/latest/download/copro-finance-connect.zip) ou par le ZIP du portail à jour. Conservez une sauvegarde de WordPress. Le remplacement en place préserve les options de liaison déjà enregistrées. Les adresses préremplies d’un ZIP personnalisé ne sont pas redistribuées.

1. Dans **Administration → Résidence → Utilisateurs et connexion**, comparez **Version active sur WordPress** et **ZIP du portail**. Si la version est **Non communiquée**, ouvrez **Voir les extensions dans WordPress** et lisez le numéro sur la ligne de Copro Finance Connect.
2. Si la version de Connect sur WordPress est plus ancienne que le ZIP proposé, cliquez sur **Télécharger le ZIP**. La délégation d’un accès MCP à un membre du conseil nécessite Connect 1.2.2 ou ultérieur.
3. Dépliez **Comment mettre à jour l’extension ?** et suivez le lien **Téléverser le ZIP dans WordPress**, ou ouvrez **Extensions → Ajouter une extension → Téléverser une extension**. Sélectionnez le ZIP entier, cliquez sur **Installer maintenant**, puis confirmez **Remplacer la version actuelle**. **Gardez l’extension active**. La désactivation supprime la liaison.
4. Revenez dans le portail et cliquez sur **Vérifier**. Si les deux numéros sont identiques, le badge indique **À jour**.

Après une mise à jour depuis une version antérieure à 1.2.0, déconnectez-vous du portail et reconnectez-vous pour bénéficier de la [durée de session configurée](utilisation.md#utilisateurs-et-connexion). La session en cours garde son échéance initiale. Un portail plus ancien continue à demander des accès courts. L’administration des profils fonctionne même sans exercice. Le remplacement de l’extension conserve la liaison et les règles. Vérifiez séparément le rôle `subscriber`, qui nécessite un [déblocage explicite](utilisation.md#utilisateurs-et-connexion).

### Rétablir l’accès après une interruption WordPress

Si WordPress est en maintenance ou momentanément inaccessible, laissez la liaison en place. Lorsque le site répond de nouveau, repartez de la page d’accueil du portail. Évitez les anciens onglets d’autorisation. Un refus pour une seule personne justifie d’abord un contrôle de son compte et de ses droits.

La désactivation de Copro Finance Connect supprime la liaison côté WordPress. Le portail conserve ses anciens réglages. Après réinstallation, un refus `invalid_request` peut signaler un ancien identifiant client ou une adresse de retour différente. Pour une mise à jour ordinaire, téléversez le ZIP et choisissez **Remplacer la version actuelle** en laissant l’extension active.

1. Dans **WordPress → Réglages → Copro Finance Connect**, vérifiez le site et l’adresse HTTPS exacte du portail, sans chemin. Si la liaison a disparu, recréez-la avec un administrateur qui s’est déjà connecté à ce portail. Si elle a déjà été recréée, conservez-la. Un secret perdu après recréation nécessite **Renouveler le secret et la clé de signature**. Cette opération invalide les anciens jetons. Gardez cette page ouverte, le secret n’est affiché qu’une fois.
2. Sur la page de connexion du portail, ouvrez **Besoin d’aide ? → Administrateur · Rétablir la liaison** ou `/?action=wordpressRepair`. Si un code est déjà actif, le deuxième écran apparaît directement. Le bouton **Revenir au choix de la méthode** donne accès aux trois onglets.

   - **Hébergement mutualisé** — Cliquez sur **Générer et télécharger le fichier .key**. Dans le gestionnaire de fichiers de l’hébergeur ou avec SFTP, déposez `wordpress-repair.key` à côté du `local.php` utilisé par le portail. Le dossier par défaut est `config/`, en dehors du répertoire public. Gardez le nom exact, y compris si le navigateur ajoute un numéro au téléchargement. Dans le même onglet, cliquez sur **Vérifier le dépôt**. Le code est repris automatiquement. Si vous avez fermé l’onglet, ouvrez le fichier téléchargé dans un éditeur de texte et copiez sa seule ligne dans le formulaire.
   - **SSH** — À la racine du portail, utilisez le compte du service et la configuration active. Exécutez `php bin/wordpress.php prepare`. Copiez le code affiché puis cliquez sur **J’ai le code**.
   - **Docker** — Choisissez SQLite ou MariaDB, copiez la commande et lancez-la dans le dossier du projet Compose. Copiez le code dans le formulaire. Voir [la procédure Docker](docker.md#réparer-la-liaison-wordpress).

   La validité de 15 minutes commence à la date de modification vue par le serveur. Le contrôle de présence indique uniquement si le serveur dispose d’un fichier lisible, récent et de format valide. Le rapprochement avec le code saisi a lieu à la validation.

3. Reportez l’identifiant client et le secret dans le formulaire HTTPS du portail. Choisissez **Vérifier et rétablir avec WordPress** et confirmez votre identité WordPress. Ne transmettez aucun de ces secrets dans une URL, un ticket ou une messagerie. Supprimez la copie téléchargée après usage. Le portail supprime le fichier du serveur à la validation. En cas d’abandon, retirez-le vous-même.
4. Après confirmation, reconnectez-vous. Vérifiez les règles, les exclusions et les autorisations individuelles avant d’ouvrir les accès aux autres comptes. Lorsqu’un nouvel identifiant client est créé, les règles et exclusions de la liaison précédente ne s’appliquent plus. Recréez, si nécessaire, les accès de lecture MCP.

La réparation exige la configuration générée par l’assistant et le même site, le même portail et un administrateur déjà reconnu. Seuls les deux identifiants du client changent. Les anciennes sessions du portail et les clés MCP sont révoquées. Aucun exercice n’est modifié. Si l’administrateur d’origine a disparu ou que les fichiers privés sont personnalisés, faites intervenir le responsable de l’hébergement. Ne supprimez ni la configuration ni le marqueur d’installation.

**Mise à jour de sécurité depuis 1.0.0 vers 1.0.1** — Pour une première installation, utilisez le ZIP personnalisé téléchargé à l’étape **Connexion** du portail à jour. Si vous avez déjà téléchargé la version 1.0.0, téléchargez de nouveau le ZIP. L’assistant contrôle la version de l’habilitation avant de valider la liaison.

Sur une installation existante, prévoyez une fenêtre de maintenance. Mettez à jour le portail et remplacez l’extension sur place sans la désactiver. Vérifiez les adresses et les profils. Tant que les versions sont décalées, la lecture MCP par la connexion distante reste bloquée. Les anciennes clés de cette connexion sont inutilisables après la mise à jour. Si vous utilisez MCP, ouvrez **Administration → Serveur MCP · Assistants IA** pour choisir les exercices et créer une nouvelle clé. Aucun changement de schéma n’est nécessaire.

**Retrait non confirmé** — Le connecteur indique dans la fiche WordPress si le compte a pu être bloqué. S’il ne peut pas confirmer le blocage, suspendez l’accès au portail chez l’hébergeur jusqu’à la résolution du problème. Rétablissez les écritures WordPress, enregistrez **Accès désactivé**, puis contrôlez le refus d’accès. Une éventuelle réautorisation se fait dans un second temps.

Le renouvellement du secret de liaison et le retrait des clés MCP sont deux opérations distinctes. En cas d’incident ou avant un retour simultané des deux composants à une version antérieure, révoquez les accès existants en maintenance avec `php bin/finance.php revoke-access --confirmer`. Cette commande ferme toutes les sessions locales et OpenID Connect du portail et retire toutes les clés MCP. Les sessions du site WordPress se gèrent dans WordPress.

En cas de perte du secret, de suspicion de divulgation ou de changement des sels WordPress, ouvrez **Réglages → Copro Finance Connect → Renouveler le secret et la clé de signature**. Remplacez immédiatement `oidc.client_secret` dans le tableau PHP privé du portail, protégez le fichier et vérifiez les accès en recette. La désactivation de l’extension coupe la liaison. Sa recréation demande de mettre à jour le client, de réexaminer les exclusions et de valider de nouveau les profils et les règles. Voir les [contrôles de connexion](securite.md#connexion-à-distance).

## Choisir le mode de connexion

Renseignez `portal` et `storage` dans la configuration privée de chaque installation. L’assistant enregistre le mode de connexion dans `auth_mode`. Le portail vérifie l’origine configurée et attend une adresse HTTPS sans barre finale. Pour le mode local derrière un proxy de confiance, assurez-vous que le serveur transmet correctement HTTPS à PHP.

| Valeur de `auth_mode` | Gestion des personnes | Condition d’accès |
|---|---|---|
| `local` | Administrateurs de Copro Finance | Compte actif, adresse e-mail et mot de passe locaux |
| `wordpress_oidc` | Administrateurs WordPress | Compte autorisé dans Copro Finance Connect et profil vérifié en direct |

Un mode absent ou différent des deux valeurs indiquées bloque l’ouverture du portail. Pour reprendre une installation qui utilisait les cookies de WordPress, préparer une nouvelle instance avec le connecteur et y restaurer les exercices à partir d’une sauvegarde vérifiée. Valider les profils et les brouillons avant publication. Aucun paramètre d’URL ni cookie ne peut changer ce choix. **Administration → Résidence → Utilisateurs et connexion → Préparer une installation** présente la marche à suivre pour chaque méthode. Cette aide fonctionne sans modifier l’installation active.

### Démarrer sans WordPress

1. Utiliser une installation isolée avec PHP 64 bits, PDO SQLite, mbstring, Argon2id et les extensions du [guide principal](README.fr.md). Vérifier que `password_algos()` contient `argon2id` en ligne de commande et sur le serveur web.
2. Créer le répertoire privé de stockage. Enregistrer par exemple cette configuration dans `config/local.php` en adaptant les chemins et le domaine.

```php
<?php
return [
    'auth_mode' => 'local',
    'portal' => 'https://finance.example.org',
    'storage' => '/home/COMPTE/donnees-finance',
    'mail' => false,
    'mcp_destinations' => [],
];
```

3. Depuis la racine du paquet, en console privée, initialiser la nouvelle base et créer le premier administrateur avec ses propres coordonnées.

```sh
php bin/finance.php init
php bin/finance.php local-admin "admin@example.org" "Nom de l’administrateur"
```

4. Conserver en privé le mot de passe provisoire retourné une seule fois. Il est valable 24 h. Utiliser la page d’accueil du portail et remplacer ce mot de passe avant d’accéder aux exercices. La création initiale est refusée dès qu’un compte existe.
5. Ouvrir **Administration → Résidence → Utilisateurs et connexion → Gérer les utilisateurs** pour créer les autres comptes. Voir le [guide des comptes](utilisation.md#utilisateurs-et-connexion).

En cas de perte du premier accès, l’exploitant disposant de la console privée peut lancer `php bin/finance.php local-recover "admin@example.org"` pour un administrateur local actif. Cette opération invalide ses sessions et son accès MCP, puis émet un nouveau mot de passe provisoire. Ne pas envoyer la sortie des commandes d’accès vers un journal partagé.

### Changer de fournisseur

1. Tester le nouveau mode sur une installation distincte. Préparer l’administrateur cible avant de rendre le site accessible. Les comptes, mots de passe et droits ne sont jamais rapprochés par e-mail.
2. Pendant la maintenance, préserver séparément `finance.sqlite` et `accounts.sqlite` si elle existe. Exécuter `php bin/finance.php revoke-access --confirmer` pour fermer toutes les sessions du portail, locales ou OpenID Connect, et révoquer les accès MCP personnels et délégués. La commande conserve les comptes et les exercices. Fermer les sessions WordPress concernées depuis WordPress.
3. Mettre à jour la configuration privée et vérifier les quatre profils avant réouverture. Créer de nouveaux accès MCP uniquement si nécessaire. Pour un retour arrière, répéter les contrôles et la révocation avant de restaurer la configuration précédente.

## Associer les rôles WordPress aux profils du portail

1. Dans **Administration → Résidence → Utilisateurs et connexion**, ouvrez **Associer les rôles**. Vérifiez le nom technique du rôle et son effectif, surtout si deux libellés se ressemblent. Utilisez des rôles dont l’attribution est contrôlée par la résidence.
2. Choisissez les profils correspondant aux rôles déjà attribués. Si nécessaire, utilisez les rôles dédiés fournis par l’extension. Avant de valider, vérifiez les personnes dans **Gérer les comptes** et excluez celles qui ne doivent pas accéder au portail.
3. Vérifiez en recette que le Conseil peut préparer un brouillon, que le copropriétaire lit une publication et que le syndic accède uniquement à ses échanges. Contrôlez aussi un compte exclu et un rôle sans correspondance ni autorisation individuelle. Les accès administrateurs sont gérés individuellement dans WordPress.

## Analyse des PDF dans le navigateur

Conserver le dossier `public/assets/recognition` à côté des modules JavaScript. Le portail charge PDF.js, les fichiers de Tesseract et le modèle français depuis le même site. Les versions et licences figurent dans `NOTICE.txt`. Aucun compte de service externe, moteur OCR système ni processus Python permanent n’est nécessaire à ce parcours.

Vérifier sur le serveur mutualisé que les fichiers JS restent accessibles avec leur type MIME de script, que `fra.traineddata` est servi comme fichier binaire et que les workers du même site et WebAssembly fonctionnent dans le navigateur. Tester un PDF texte et une page scannée depuis **Documents** sous HTTPS. Contrôler le résumé, annuler puis vérifier que le brouillon est intact. Refaire le test sur un exercice isolé avec validation. Le moteur local n’est chargé que si une page en a besoin.

<a id="connecter-codex-en-lecture-seule"></a>

<a id="connecter-codex"></a>

## Connecter un assistant IA

Le **Serveur MCP · Assistants IA** reçoit les demandes de Codex, Claude ou de tout client compatible avec le transport et le jeton du portail. L’autre carte, **Connecteur MCP · Reclassement**, sert à demander des suggestions de reclassement à un service externe. Les deux fonctions ont des autorisations indépendantes.

1. Connectez-vous avec un compte administrateur de l’installation. Dans **Administration → Services connectés → Serveur MCP · Assistants IA**, choisissez **Connecter un assistant**.
2. Sélectionnez les exercices et la durée de l’accès (24 heures, 7 jours ou 30 jours). La lecture des KPI est proposée par défaut. Pour une analyse documentaire seule, décochez **Lire les indicateurs et les alertes** et ouvrez **PDF autorisés**. Sélectionnez les pièces et vérifiez la version de chacune. Le client reçoit sur demande le fichier entier. Un PDF remplacé doit être autorisé à nouveau. Pour un premier essai, gardez **Lecture seule** et utilisez un document fictif. Confirmez la sélection pour créer votre accès.
3. Dans **Voir la configuration**, sélectionnez votre assistant. Pour Codex sous Windows, copiez la commande proposée dans PowerShell sur votre poste personnel. Lorsque PowerShell le demande, collez le jeton à usage personnel. Il s’affiche une seule fois dans Finance. Évitez les conversations, les captures et l’historique du presse-papiers pour ce secret. Le script enregistre la variable utilisateur `COPRO_FINANCE_MCP_TOKEN`, lisible par les applications lancées sous votre compte Windows. Sur un poste partagé, privilégiez une variable limitée à votre session.
4. Pour Codex, quittez et relancez complètement l’application. Dans une nouvelle conversation, demandez « Avec Copro Finance, liste les exercices autorisés et compare les postes du dernier exercice à son budget. » Le site doit être démarré et accessible depuis le poste qui exécute Codex.
5. Pour retirer l’accès, cliquez **Révoquer** dans Finance. Le jeton est invalidé au prochain appel. **Remplacer l’accès** invalide aussi le jeton précédent. Si vous n’utilisez plus le serveur, retirez-le de Codex avec `codex mcp remove copro_finance` et supprimez la variable utilisateur Windows correspondante.

**Déléguer au conseil.** Dans la même carte, choisissez **Autoriser un membre**, puis son compte et ses droits. Avec WordPress, installez Connect 1.2.2 ou ultérieur et demandez à la personne d’ouvrir une première fois le portail avec le profil Conseil syndical. Le membre récupère son propre jeton via **Mon accès IA** et suit les étapes 3 et 4. Il peut révoquer ou remplacer sa clé sans élargir ses droits ni prolonger leur durée. Chaque compte dispose d’un seul accès. Remplacer ou révoquer cet accès supprime ses propositions en attente.

| Mode | Effet |
|---|---|
| Désactivé | Aucun compteur ni ajout pour cette fonctionnalité. Les autorisations séparées sur les KPI et les PDF restent valables. |
| Lecture seule | Une synthèse par état, sans le texte ni le montant des fiches. |
| Propositions à valider | Un administrateur examine la demande dans **Propositions à valider → Examiner**. La fiche est créée uniquement après acceptation. |
| Écriture directe | La fiche est créée en brouillon dès la demande de l’assistant. L’administrateur doit confirmer cette autorisation lors du paramétrage. |

Réglez chaque fonctionnalité séparément. Pour les propositions ou l’écriture directe, sélectionnez au moins un brouillon compatible. Consultez les [règles de saisie et de revue](utilisation.md#préparer-un-exercice-avec-un-assistant). Dans **Voir la configuration → Préparer un exercice avec mon assistant**, sélectionnez l’exercice et copiez la consigne. Elle ne contient aucun jeton. Transmettez-la à votre assistant connecté pour lancer le travail.

### Claude et autres clients

- Dans [Claude avec un connecteur distant](https://support.claude.com/fr/articles/11175166-commencer-avec-les-connecteurs-personnalises-utilisant-mcp-distant), créez un connecteur personnalisé, copiez l’adresse HTTPS du serveur, choisissez **Clé API**, puis **Authorization: Bearer**. Collez le jeton seul dans le champ sécurisé. Le service distant doit pouvoir atteindre le portail. Une adresse locale en `.test` utilisable dans une fenêtre Chrome dédiée ne suffit pas.
- Pour [Claude Code](https://code.claude.com/docs/fr/mcp) ou un autre client local compatible, configurez le transport HTTP et l’en-tête `Authorization` avec `Bearer` suivi du jeton. Utilisez un gestionnaire de secrets ou une variable d’environnement. Le client doit résoudre le nom du serveur et reconnaître son certificat.
- Vérifiez les règles de traitement des documents du service choisi avant d’autoriser un PDF. Chaque client peut traiter différemment les ressources PDF jointes. Si la pièce est illisible, demandez à l’assistant de le signaler et de laisser les montants en attente.

Pour une configuration manuelle, ouvrez **Voir la configuration** et reprenez l’adresse exacte du serveur. Dans Codex, configurez le transport Streamable HTTP et la variable de jeton Bearer. La commande équivalente, après avoir défini la variable, est `codex mcp add copro_finance --url "ADRESSE_AFFICHEE" --bearer-token-env-var COPRO_FINANCE_MCP_TOKEN`. Ne mettez jamais la valeur du jeton dans l’URL, dans le fichier de configuration ou dans la commande. [Configurer un serveur MCP dans Codex](https://learn.chatgpt.com/docs/extend/mcp?surface=cli).

**Sur le serveur mutualisé**, gardez HTTPS et faites suivre l’en-tête `Authorization` à PHP pour `/?action=mcp`. Excluez cette route des caches et de la journalisation des en-têtes ou corps de requête. Seul le simulateur local sur `127.0.0.1` utilise HTTP. Aucun processus permanent ni service IA supplémentaire n’est requis. La migration 012 installe les accès personnels. La migration 019 ajoute les droits détaillés et les propositions. La migration 020 permet de déléguer le retour en brouillon. Les anciennes clés conservent leurs droits de création antérieurs. Les sauvegardes de l’application excluent les accès et propositions en attente.

En cas de réponse **401**, vérifiez la date d’expiration, la transmission de l’en-tête et la présence de la variable dans l’environnement de Codex. Pour **403**, vérifiez votre profil et votre éventuelle délégation, la liste éventuelle des comptes autorisés, le domaine configuré et les exercices encore ouverts à la consultation. Une visite de l’URL dans un navigateur peut renvoyer **405** car le serveur attend des requêtes POST.

## Connecteur MCP facultatif

Le connecteur est désactivé sur une installation neuve. Dans **Administration → Services connectés → Connecteur MCP → Ajouter une destination**, saisir le nom du service, son adresse HTTPS et, si nécessaire, son jeton Bearer. Choisir **Tester la connexion** pour vérifier que l’outil `propose_finance_corrections` est disponible. L’activation du connecteur et l’envoi d’une analyse sont des actions distinctes.

Une destination ajoutée depuis l’interface demande un nom de domaine qui résout vers une adresse IPv4 publique. Le transport vérifie le certificat et utilise l’extension PHP cURL. Le service doit prendre en charge Streamable HTTP MCP 2026-07-28. Le jeton d’une destination enregistrée est chiffré avec Sodium et la clé est conservée dans le stockage privé de Finance. Les destinations déclarées auparavant dans `mcp_destinations` restent disponibles. [Spécification du transport](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http)

Pour une recette locale, le bac à sable fournit une adresse fictive à tester dans le formulaire. Après restauration d’une sauvegarde, reconfigurer et activer le connecteur si nécessaire.

## Profil Syndic

Après sauvegarde, exécuter `php bin/finance.php init` pour créer la boîte Syndic (migration 005) et les pièces de ses échanges (migration 006), puis `php bin/finance.php check`. Les questions et réponses historiques du conseil restent privées. Les nouveaux droits PDF sont créés au moment où le Conseil choisit les références à joindre.

La migration 007 crée les paramètres SMTP de l’Administration. La migration 008 prépare la configuration des fonctionnalités facultatives, toutes actives par défaut. Pour le transfert chiffré depuis le navigateur, contrôler la taille des dépôts PHP et du proxy. Voir le [guide d’exploitation](exploitation.md).

Copro Finance Connect déclare le rôle `copro_finance_syndic` sans capacité native supplémentaire. Il ne crée ni compte ni affectation. Vérifier si ce rôle existe déjà et qui le possède avant déploiement. Un rôle existant reste inchangé. Pour la recette, utiliser un compte de test dédié avec ce seul rôle. Vérifier la transmission, le complément et le retrait sur une question fictive. Les comptes Syndic d’une instance partagent la même boîte. Lors d’un changement de mandat, retirer les droits de l’ancien gestionnaire et revoir les échanges ouverts avant d’autoriser le nouveau.

## Installation vierge

Dans le dossier du paquet, avec un stockage vide réservé à la recette, exécuter les commandes suivantes.

```sh
umask 077
php bin/finance.php init
php bin/finance.php check
```

Attendre une intégrité ok et zéro défaut de clé étrangère. Ouvrir le portail comme administrateur puis créer le premier exercice. Le serveur web n’initialise jamais une base absente.

Pour mettre à jour une base existante, effectuer une sauvegarde privée, puis exécuter `php bin/finance.php init` et `php bin/finance.php check` avant de reprendre les modifications. La migration 004 ajoute le nom et le statut aux événements, à l’audit et à l’historique des champs. Les lignes déjà enregistrées conservent leurs données d’origine et leur identifiant d’auteur.

La migration 016 crée la mémoire des faux positifs de masquage de la résidence. Sur MariaDB, terminer la mise à niveau avant le premier accord. Sur SQLite, une installation en 015 peut également créer la table lors du premier accord. La mise à jour des fichiers seule ne donne aucune autorisation de diffusion et ne préremplit aucune correction.

La migration 021 ajoute le carnet de contacts à partir de la version 1.4.0. Depuis la série 1.3, suivez la [mise à niveau manuelle](wiki/maintenance.md#mettre-à-jour-une-installation) ou la [procédure Docker](docker.md#mise-à-jour-de-limage) et contrôlez l’accès aux fiches avant la reprise des saisies.

## Répétition depuis une copie du prototype

- Faire prendre une sauvegarde indépendante par l’exploitant. Inclure code déployé, configuration, connecteur, tous les JSON et PDF, base SQLite cohérente et journaux utiles. Vérifier empreintes, version, espace, permissions et la restauration de cette sauvegarde en environnement isolé. Comparer les sources effectivement déployées à l’audit. Les commandes ci-dessous ne collectent ni le code WordPress ni ses secrets.
- Utiliser pour source une **copie privée et isolée du prototype** avec finance.sqlite et exercises/AAAA-AAAA/analyse.json, documents/ en sous-dossier. Geler toute écriture durant la comparaison et la copie. Ne pas exécuter init sur la source. Renseigner storage avec un nouveau dossier de transit vide, distinct de la source.

```sh
php bin/copy-v3.php --inspect /chemin/vers/copie-v3
php bin/copy-v3.php --copy /chemin/vers/copie-v3
```

L’outil ouvre la base d’origine en lecture seule, vérifie les colonnes, l’intégrité, les index de checklist et les pièces référencées. Il crée un répertoire candidate-… unique, effectue VACUUM INTO, vérifie chaque ligne de fields et history et les empreintes des fichiers copiés, puis simule la migration. Toute divergence bloque la suite. Les fichiers non référencés ne sont pas repris. Les conserver dans la sauvegarde indépendante. Isoler un répertoire candidat incomplet.

- Pointer storage vers le répertoire candidat retourné. Vérifier que la sauvegarde d’origine est toujours indépendante. Réaliser les opérations suivantes **sur le candidat**.

```sh
php bin/finance.php migrate --dry-run
php bin/finance.php migrate --apply
php bin/finance.php check
php bin/finance.php migrate --dry-run
php bin/finance.php backup
```

Comparer le rapport initial et final par exercice, le dernier passage doit indiquer inchangé. La simulation utilise une transaction annulée et n’installe aucune pièce dans le coffre. Les scripts SQL 001 à 003 laissent fields et history en place. Les données JSON d’origine sont conservées et les champs appliqués à la lecture. Ne pas substituer un JSON de correction à analyse.json. Les dossiers sans fichier valide, statuts inattendus, références absentes ou montants ambigus doivent être examinés sur copie.

## Vérification et retour

Comparer chaque saisie effective, le nombre de questions réellement présentes, les valeurs nulles et vides, les PDF, les pages et les index de checklist aux constats de l’inventaire. Contrôler les auteurs et dates dans Historique. Les anciens exercices commencent privés sans dates supposées. Aucun lecteur ne voit un exercice avant sa publication. Établir la liste des autorisations, faire relire les réponses et préparer le calendrier de bascule pour ne pas couper involontairement les accès.

Ne pas publier ou basculer sans accord spécifique. En cas d’échec avant ouverture, garder le prototype sur sa base intacte et isoler le candidat. Après ouverture, geler les écritures, sauvegarder et restaurer la nouvelle installation en espace séparé, rapprocher les modifications intervenues depuis la bascule avec les révisions initiales. Conserver les nouveaux objets sans équivalent. Validation humaine obligatoire avant de rétablir ensemble code, configuration et base compatibles. Aucune commande ne remplace automatiquement une base existante.
