[Wiki](README.fr.md) · [English](access.md) · **Français**

# Se connecter et attribuer les rôles

Si vous voyez **Continuer avec WordPress**, connectez-vous sur le site relié. Pour un compte local, ouvrez le courriel de bienvenue et cliquez sur **Activer mon compte**. Si votre administrateur vous a remis un mot de passe provisoire, utilisez-le avec votre adresse e-mail. Dans les deux cas, choisissez un mot de passe personnel de 15 à 128 caractères.

**Mot de passe oublié ?** Si ce lien est proposé, indiquez votre adresse sur la page de connexion. Pour un compte actif déjà activé, vous recevrez un lien personnel valable 30 minutes. À défaut, contactez votre administrateur. Vous pouvez ignorer un message que vous n’avez pas demandé.

## Mon profil

Avec un compte local ou WordPress, ouvrez **Mon profil → Langue d’affichage** pour [changer la langue de vos écrans et de vos exports](langues.md). Ce choix suit votre compte. La langue de WordPress se règle séparément.

Avec un compte local, ouvrez **Mon profil** en bas du menu, ou en haut de l’espace syndic. Sur téléphone, ouvrez d’abord le menu. Le premier administrateur dispose des mêmes options. Avec WordPress, modifiez vos informations sur le site WordPress.

- **Prénom et nom** permet de corriger votre identité sans modifier les anciennes entrées de l’historique. Si le compte avait un nom unique, saisissez les deux champs lors de la première modification.
- **Adresse de connexion** demande la nouvelle adresse deux fois et votre mot de passe actuel. Si le SMTP est activé, ouvrez les deux boîtes de réception et saisissez les deux codes dans la même session sous dix minutes. L’ancienne adresse reste valable jusqu’à la confirmation. Si vous avez perdu l’accès à une boîte, contactez un autre administrateur.
- **Mot de passe** permet de choisir un nouveau mot de passe de 15 à 128 caractères en indiquant l’actuel. Le premier accès par mot de passe provisoire exige toujours son remplacement.

Un changement d’adresse ou de mot de passe déconnecte les autres appareils et révoque les accès MCP et délégations associés. Le profil de droits reste réservé à l’administration. La fiche du carnet et ses choix de partage restent indépendants.

Dans **Administration → Résidence → Gérer les utilisateurs**, filtrez les comptes par état, puis recherchez un nom ou une adresse. **En attente** regroupe les comptes qui doivent encore choisir un mot de passe. Utilisez **Mon profil** sur votre ligne ou **Modifier** sur celle d’un autre compte.

## Que voit chaque personne ?

| Profil | Espace accessible | Décisions réservées |
|---|---|---|
| Copropriétaire | Dernière publication accessible, bilan, pièces autorisées et fiches partagées | Comptes en lecture seule, modification de sa propre fiche |
| Conseil syndical | Dossiers internes, justificatifs, archives en consultation et carnet | Préparation, revue, suivi, envoi de questions au syndic et gestion des contacts professionnels |
| Syndic | Boîte commune des échanges transmis, pièces associées, fiches des cabinets et prestataires, fiches personnelles partagées avec le syndic | Réponse aux échanges ouverts |
| Administrateur | Dossiers du conseil, réglages, historique et comptes | Gestion des accès, création des exercices, publication et archivage |

Le profil Syndic est exclusif. L’accès aux comptes de la résidence et la boîte du syndic sont séparés. Une autorisation de [réouverture](publier.md#corriger-un-exercice-publié) ou d’[assistant IA](assistants.md) s’accorde à part. [Consulter la matrice détaillée](../securite.md#matrice-effective).

## Administrateur principal

Dans **Administration → Résidence → Langue du portail**, l’administrateur principal fixe la langue des visiteurs et des membres sans choix personnel. **Copro Finance Connect** suit la langue du compte WordPress. [Comparer les deux réglages](langues.md).

[![Réglages de Connect en français et adresses à contrôler avant la liaison](../captures/portail/connect-fr.png)](../captures/portail/connect-fr.png)

Avec Copro Finance 1.5.0 et Connect 1.6.0 ou ultérieurs, chaque liaison WordPress peut avoir un seul titulaire. L’administration de WordPress et celle du portail sont indépendantes dans les écrans de gestion des accès.

**Nouvelle installation.** Créez la liaison dans WordPress avec votre compte administrateur. Dans l’assistant du portail, cliquez sur **Tester la connexion** et confirmez avec ce même compte. Vérifiez le nom affiché avant de terminer. Vous devenez automatiquement administrateur principal. Les autres administrateurs WordPress sont sans accès au portail, y compris les futurs administrateurs.

**Portail déjà installé.** Sauvegardez l’installation et mettez à jour le portail, puis Connect en place. Conservez la liaison. Les anciens accès restent en vigueur jusqu’à la désignation. L’ordre de connexion ne décide jamais du titulaire.

1. Connectez-vous avec le compte administrateur déjà autorisé que vous voulez conserver.
2. Ouvrez **Administration → Utilisateurs et connexion → Gérer les comptes → Administrateurs**. Cliquez sur **Devenir administrateur principal** et vérifiez le numéro de votre compte.
3. Confirmez avec le code de l’hébergement. Cette étape retire l’accès au portail aux autres administrateurs WordPress. Elle laisse leurs rôles WordPress inchangés.
4. Laissez **Aucun accès** dans **Accès par défaut au portail** si vous souhaitez rester seul. Vous pouvez activer la notification envoyée par la messagerie de WordPress lorsqu’un administrateur y est ajouté.

### Attribuer un profil individuel

En tant qu’administrateur principal, ouvrez **Accès WordPress → Comptes** et filtrez sur **Administrateur**. Choisissez **Conseil syndical**, **Copropriétaire**, **Syndic** ou **Aucun accès** en face du compte concerné. Cliquez sur **Modifier le profil**, relisez le changement puis cliquez sur **Confirmer le profil**. Tout se fait dans le portail, sans fichier ni accès SSH.

Ce choix individuel prime sur la règle générale. Le compte conserve son rôle WordPress. Ses sessions du portail sont fermées et ses accès MCP révoqués. Il devra se reconnecter pour utiliser son nouveau profil.

### Confirmer avec l’hébergement

Cette vérification reste nécessaire pour désigner le titulaire d’une ancienne liaison, déléguer ou transférer l’administration, modifier les réglages généraux des administrateurs ou revenir au profil par défaut ou aux rôles WordPress. L’aperçu reste valable cinq minutes. Le code est à usage unique et valable dix minutes.

- **Avec SSH** · Depuis le dossier privé de l’application, lancez `php bin/owner.php`. Avec Docker, lancez `docker compose exec web php bin/owner.php`. Saisissez le code dans la fenêtre du portail, puis confirmez.
- **Avec le gestionnaire de fichiers** · Cliquez sur **Générer et télécharger administrator.key**. Dans une installation classique, ouvrez le dossier privé du portail puis **`config/`**. Après une installation par la commande Linux, affichez les dossiers cachés pour trouver `.copro-finance-…/config/`. Déposez `administrator.key` directement à côté de `local.php`, sans le renommer. Si l’emplacement de la configuration a été personnalisé, utilisez le dossier privé qui contient le fichier de configuration actif. Cochez la case dans le portail et confirmez. Vous n’avez aucun code à saisir. Effacez ensuite la copie téléchargée. Le serveur retire sa copie après utilisation.

Conservez ce code sur votre appareil. Ne l’envoyez jamais par messagerie et ne le déposez jamais dans un dépôt de code.

### Autoriser une personne ou passer le relais

Un administrateur secondaire peut gérer les exercices et les comptes ordinaires. Seul le titulaire peut changer les droits des administrateurs et transmettre sa responsabilité.

Pour passer le relais, attribuez d’abord explicitement le profil administrateur à la personne. Sélectionnez ensuite **Transférer la responsabilité**, vérifiez son identité et confirmez. Votre accès au portail prend fin. Le nouveau titulaire peut ensuite vous attribuer un autre profil.

En cas de perte du titulaire, un gestionnaire de l’hébergement peut lancer `php bin/owner.php recover NUMERO_WORDPRESS` dans le dossier privé. Contrôlez le nom et le numéro affichés. La reprise est refusée tant que le titulaire reste actif. Si WordPress a enregistré un transfert mais que la réponse s’est perdue, cette commande permet de terminer le transfert prévu vers ce même compte. Une reprise après perte du titulaire désactive les autres délégations d’administration.

## Partager ses coordonnées

1. Dans **Ressources → Contacts**, cliquez sur **Créer ma fiche**. Le carnet reste disponible même sans exercice publié.
2. Saisissez votre prénom, votre nom et au moins un moyen de contact. L’adresse de connexion de votre compte reste indépendante de cette fiche.
3. Choisissez vos destinataires puis enregistrez. Sans sélection, seuls vous et les administrateurs pouvez consulter la fiche.
4. Pour retirer votre accord, ouvrez **Ma fiche**, décochez le groupe concerné puis enregistrez. Vous pouvez aussi supprimer la fiche.

| Votre profil | Groupes que vous pouvez sélectionner séparément |
|---|---|
| Copropriétaire | Conseil syndical, syndic |
| Conseil syndical ou administrateur | Conseil syndical, copropriétaires, syndic |

**Gestion par les administrateurs.** Un administrateur peut consulter, corriger ou supprimer toutes les fiches du carnet, y compris les fiches personnelles sans partage. Lorsqu’il corrige vos coordonnées, les partages précédents sont retirés. Vérifiez la correction dans **Ma fiche** puis choisissez de nouveau vos destinataires. Seul le titulaire peut autoriser le partage de sa fiche personnelle. La suppression de la fiche laisse le compte et ses droits intacts.

Chaque groupe sélectionné reçoit l’ensemble des coordonnées saisies. Les membres qui rejoignent un groupe peuvent consulter les fiches qui lui sont destinées. Tous les comptes du syndic ont le même accès à **Contacts partagés**, en lecture seule. Le retrait d’un partage empêche les consultations suivantes. Les destinataires ont pu conserver une copie des informations déjà lues.

![Carnet de contacts avec cinq fiches fictives](../captures/portail/contacts.png)

### Préciser sa fonction au conseil

Dans **Contacts → Ma fiche**, les membres du conseil syndical et les administrateurs peuvent renseigner **Fonction au conseil syndical**. Le texte est libre et facultatif, par exemple « Présidente », « Vice-président » ou « Suivi des travaux ». Il s’affiche et se recherche avec la fiche, dans les limites du partage choisi. Il ne donne aucun droit. Lors d’un changement de profil, l’ancienne fonction et les autorisations de partage sont retirées.

## Ajouter une agence ou un artisan

Dans **Contacts → Ajouter un contact**, le conseil et les administrateurs choisissent **Syndic** ou **Artisan / Professionnel**. Renseignez le cabinet ou l’entreprise, la fonction ou le métier et les coordonnées professionnelles. Créer une fiche ne crée aucun compte de connexion.

| Type de fiche | Qui peut la consulter ? | Qui peut la modifier ou la supprimer ? |
|---|---|---|
| Syndic | Tous les profils connectés de la résidence, y compris le syndic, dès l’enregistrement | Conseil et administrateurs |
| Artisan ou professionnel | Conseil, syndic et administrateurs | Conseil et administrateurs |

Dans l’espace du syndic, ouvrez **Contacts partagés → Artisan / Professionnel** pour retrouver un prestataire par nom, entreprise ou métier. Les fiches existantes et nouvelles sont accessibles en lecture seule. Les copropriétaires n’y ont pas accès.

Une fiche **Syndic** indique comment joindre le cabinet. Les coordonnées qu’un habitant partage avec le syndic restent sur sa fiche personnelle et suivent ses propres choix de partage.

## Changement de mandat

Le carnet suit le compte de la personne d’un exercice à l’autre. Avec WordPress, vérifiez une fois les correspondances entre les deux rôles et les profils du portail dans **Administration → Résidence → Gérer les accès WordPress**. Les exclusions et les restrictions du rôle par défaut restent prioritaires.

Quand un membre entre au conseil ou en sort, changez son rôle dans WordPress en conservant le même compte. Connect invalide son ancienne autorisation. À la prochaine consultation, la fiche disparaît des groupes de partage. Elle reste accessible aux administrateurs avec la mention **Profil à confirmer**. La prochaine connexion applique la règle du nouveau rôle, conserve les coordonnées et remet le partage à zéro. La personne peut ouvrir **Ma fiche** pour choisir ses nouveaux destinataires. Un rôle sans règle ou des profils incompatibles demandent une intervention de l’administrateur.

Le partage des fiches personnelles avec WordPress demande **Copro Finance Connect 1.5.0** ou ultérieur. Dans WordPress, utilisez **Extensions → Ajouter une extension → Téléverser une extension**, choisissez le nouveau ZIP puis confirmez **Remplacer l’extension actuelle**. Conservez la liaison existante.

## Départ d’un membre WordPress

Utilisez le portail 1.4.1 ou ultérieur avec Connect 1.5.1 ou ultérieur. **Si la personne quitte la résidence**, supprimez son compte dans WordPress. Pour lui retirer uniquement l’accès au portail, utilisez **Gérer les accès WordPress → Comptes → Exclure**. Ces deux opérations entraînent la suppression de sa fiche personnelle et de ses accès dans le portail. Une réadmission repart avec une fiche vierge.

Le portail supprime les sessions, les préférences, les rappels, les relectures PDF en cours, les accès MCP et les délégations correspondantes. Les écritures et les décisions du conseil sont conservées. Les mentions d’auteur du compte dans les journaux deviennent « Ancien membre ». Les anciennes sauvegardes, fichiers PDF et textes saisis librement restent à examiner séparément.

**Si la liaison était interrompue**, ouvrez le carnet après reconnexion pour lancer le rattrapage. Une vérification a aussi lieu lors de l’utilisation du portail. Pour une résidence peu active, vous pouvez programmer `php bin/wordpress.php sync` dans le dossier privé. En cas d’indisponibilité de WordPress, réessayez après rétablissement de la liaison. Une erreur réseau ne vaut jamais confirmation de départ.

## Créer un accès local

Dans **Administration → Résidence → Utilisateurs et connexion**, ouvrez **Gérer les utilisateurs → Ajouter un utilisateur**.

1. Renseignez le prénom, le nom, l’adresse e-mail et le profil. Le nom affiché reprend les deux champs, y compris les noms composés.
2. Si le SMTP est activé, **Envoyer une invitation par e-mail** est coché par défaut. Confirmez avec votre mot de passe d’administration. Le lien d’activation est personnel, à usage unique et valable 24 h. Le destinataire choisit son mot de passe, puis se connecte.
3. La liste indique les invitations en attente, expirées ou en échec. Vérifiez l’adresse et les indésirables, puis utilisez **Renvoyer l’invitation** si nécessaire. Un nouvel envoi remplace l’ancien lien ou le mot de passe provisoire. Si vous modifiez le compte en attente, renvoyez une invitation après enregistrement.

**Remise manuelle** — Si vous décochez l’envoi ou si le SMTP est indisponible, transmettez le mot de passe provisoire en privé. Il reste valable 24 h et disparaît à la fermeture de la fenêtre. Vous pouvez en générer un autre dans **Modifier → Réinitialiser le mot de passe**. Si l’unique administrateur ne peut plus se connecter, consultez la [procédure de récupération locale](../installation.md#démarrer-sans-wordpress).

Pour changer les droits d’une autre personne, cliquez sur **Modifier**, choisissez son **Profil** et confirmez avec votre mot de passe. Décochez **Compte actif** pour suspendre son accès en conservant son profil.

## Autoriser des membres WordPress

Après avoir [relié les deux sites](../installation.md#relier-les-deux-sites), ouvrez **Administration → Résidence → Utilisateurs et connexion → Associer les rôles**.

1. Dans **Comptes**, **Aucune règle** indique qu’aucun rôle de ce compte ne lui accorde de profil. Cliquez sur **Voir les rôles** pour consulter les correspondances. Utilisez **Exclure** pour les personnes qui doivent rester hors du portail. Cette exclusion reste prioritaire.
2. Dans **Rôles WordPress**, un message indique si aucun rôle n’est encore associé. Choisissez un profil pour chaque rôle à autoriser, par exemple **Conseiller syndical → Conseil syndical**. Le nom du rôle seul ne donne aucun droit. Laissez **Aucune règle** pour les autres rôles. Chaque règle concerne aussi les futurs membres.
3. Cliquez sur **Vérifier les changements**, puis **Appliquer les règles**. Pour un administrateur WordPress, suivez la [procédure réservée au titulaire](#administrateur-principal).
4. Contrôlez avec des profils de test ce qu’un lecteur voit et ce qu’un compte sans autorisation peut ouvrir. Deux profils incompatibles bloquent l’accès automatique.

**Le rôle Abonné est verrouillé au départ.** Pour l’associer aux copropriétaires, vérifiez tous les parcours d’inscription, y compris les extensions tierces. Les inscriptions WordPress doivent rester fermées. En multisite, fermez aussi les inscriptions réseau et activez le même connecteur sur le site principal si le portail est relié à un sous-site. Après une réouverture des inscriptions, contrôlez de nouveau les membres puis revalidez la règle. [Suivre les étapes de déblocage](../utilisation.md#utilisateurs-et-connexion).

## Une rubrique manque

Vérifiez le profil et l’exercice ouvert. L’administrateur peut ensuite consulter **Administration → Résidence → Fonctionnalités**. Pour une première utilisation, **Essentiel** conserve notamment les budgets, les dépenses et les documents. Le profil de réglage **Conseil syndical** ajoute les outils de suivi. Activez aussi **Échanges syndic** pour transmettre des questions. Les réglages s’appliquent à toute la résidence. [Comparer les configurations](../utilisation.md#choisir-les-fonctionnalités).

## Lors du départ d’un membre

- En mode local, désactivez son compte et créez un accès distinct pour son successeur afin de conserver l’attribution des opérations.
- Avec WordPress, vérifiez les autorisations individuelles et les règles qui pourraient encore donner accès. Utilisez **Exclure** pour bloquer la personne sur le portail.
- Contrôlez les délégations, les accès IA et les liens de partage encore actifs. Un lien public peut continuer à fonctionner indépendamment du compte.
- Sur un poste partagé, déconnectez-vous du portail et, le cas échéant, de WordPress.

[← Langues et exports](langues.md) · [Sommaire](README.fr.md) · [Exercices →](demarrer.md)
