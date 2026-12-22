[Wiki de Copro Finance](README.md) › Accès

# Se connecter et attribuer les rôles

La page de connexion indique le mode choisi pour la résidence. Si vous voyez **Continuer avec WordPress**, utilisez le site relié. En mode local, utilisez votre adresse électronique et le mot de passe provisoire transmis en privé. Remplacez-le à la première connexion par un mot de passe personnel de 15 à 128 caractères.

## Que voit chaque personne ?

| Profil | Espace accessible | Décisions réservées |
|---|---|---|
| Copropriétaire | Dernière publication accessible, bilan et pièces autorisées | Consultation en lecture seule |
| Conseil syndical | Dossiers internes, justificatifs et archives en consultation | Préparation, revue, suivi et envoi de questions au syndic |
| Syndic | Boîte commune des échanges transmis et pièces associées | Réponse aux échanges ouverts |
| Administrateur | Dossiers du conseil, réglages, historique et comptes | Gestion des accès, création des exercices, publication et archivage |

Le profil Syndic est exclusif. L’accès aux comptes de la résidence et la boîte du syndic sont séparés. Une autorisation de [réouverture](publier.md#corriger-un-exercice-publié) ou d’[assistant IA](assistants.md) s’accorde à part. [Consulter la matrice détaillée](../securite.md#matrice-effective).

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
