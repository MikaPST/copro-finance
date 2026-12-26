[Wiki de Copro Finance](README.md) › Accès

# Se connecter et attribuer les rôles

La page de connexion indique le mode choisi pour la résidence. Si vous voyez **Continuer avec WordPress**, utilisez le site relié. En mode local, utilisez votre adresse électronique et le mot de passe provisoire transmis en privé. Remplacez-le à la première connexion par un mot de passe personnel de 15 à 128 caractères.

## Que voit chaque personne ?

| Profil | Espace accessible | Décisions réservées |
|---|---|---|
| Copropriétaire | Dernière publication accessible, bilan, pièces autorisées et fiches partagées | Comptes en lecture seule, modification de sa propre fiche |
| Conseil syndical | Dossiers internes, justificatifs, archives en consultation et carnet | Préparation, revue, suivi, envoi de questions au syndic et gestion des contacts professionnels |
| Syndic | Boîte commune des échanges transmis, pièces associées, fiches des cabinets et prestataires, fiches personnelles partagées avec le syndic | Réponse aux échanges ouverts |
| Administrateur | Dossiers du conseil, réglages, historique et comptes | Gestion des accès, création des exercices, publication et archivage |

Le profil Syndic est exclusif. L’accès aux comptes de la résidence et la boîte du syndic sont séparés. Une autorisation de [réouverture](publier.md#corriger-un-exercice-publié) ou d’[assistant IA](assistants.md) s’accorde à part. [Consulter la matrice détaillée](../securite.md#matrice-effective).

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

1. Indiquez les coordonnées de la personne, choisissez un profil et confirmez avec votre propre mot de passe d’administration.
2. Remettez le mot de passe provisoire en privé. Il expire après 24 heures et disparaît de cet écran à la fermeture de la fenêtre.
3. En cas d’oubli ou d’expiration, utilisez **Modifier** pour réinitialiser l’accès. Si l’unique administrateur a perdu son accès, consultez la [procédure de récupération locale](../installation.md#démarrer-sans-wordpress).

## Autoriser des membres WordPress

Après avoir [relié les deux sites](../installation.md#relier-les-deux-sites), ouvrez **Administration → Résidence → Utilisateurs et connexion → Associer les rôles**.

1. Dans **Comptes**, examinez les profils actuels. Utilisez **Exclure** pour les personnes qui doivent rester hors du portail. Cette exclusion reste prioritaire.
2. Dans **Rôles WordPress**, choisissez la correspondance avec le profil du portail. Laissez **Aucune règle** pour les autres rôles. Chaque règle concerne aussi les futurs membres.
3. Cliquez sur **Vérifier les changements**, puis **Appliquer les règles**. L’administration du portail se donne individuellement dans la fiche WordPress du membre.
4. Contrôlez avec des profils de test ce qu’un lecteur voit et ce qu’un compte sans autorisation peut ouvrir. Deux profils incompatibles bloquent l’accès automatique.

**Le rôle Abonné est verrouillé au départ.** Pour l’associer aux copropriétaires, vérifiez tous les parcours d’inscription, y compris les extensions tierces. Les inscriptions WordPress doivent rester fermées. En multisite, fermez aussi les inscriptions réseau et activez le même connecteur sur le site principal si le portail est relié à un sous-site. Après une réouverture des inscriptions, contrôlez de nouveau les membres puis revalidez la règle. [Suivre les étapes de déblocage](../utilisation.md#utilisateurs-et-connexion).

## Une rubrique manque

Vérifiez le profil et l’exercice ouvert. L’administrateur peut ensuite consulter **Administration → Résidence → Fonctionnalités**. Pour une première utilisation, **Essentiel** conserve notamment les budgets, les dépenses et les documents. Le profil de réglage **Conseil syndical** ajoute les outils de suivi. Activez aussi **Échanges syndic** pour transmettre des questions. Les réglages s’appliquent à toute la résidence. [Comparer les configurations](../utilisation.md#choisir-les-fonctionnalités).

## Lors du départ d’un membre

- En mode local, désactivez son compte et créez un accès distinct pour son successeur afin de conserver l’attribution des opérations.
- Avec WordPress, vérifiez les autorisations individuelles et les règles qui pourraient encore donner accès. Utilisez **Exclure** pour bloquer la personne sur le portail.
- Contrôlez les délégations, les accès IA et les liens de partage encore actifs. Un lien public peut continuer à fonctionner indépendamment du compte.
- Sur un poste partagé, déconnectez-vous du portail et, le cas échéant, de WordPress.

[← Installer](installer.md) · [Sommaire](README.md) · [Démarrer un exercice →](demarrer.md)
