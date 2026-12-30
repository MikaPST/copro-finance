# Historique des livraisons

## Copro Finance 1.6.1 et Connect 1.6.2

- Les exports, les messages d’import, les diagnostics MCP et les outils en ligne de commande suivent les réglages de langue. Les textes saisis et les identifiants techniques restent inchangés.
- L’import CSV reconnaît le premier champ entre guillemets même si le fichier commence par une marque d’encodage UTF-8.
- Les écrans et alertes de Connect utilisent la langue du compte WordPress. Les boutons reprennent le style du portail.
- Le README anglais et le README français s’ouvrent sur le même bandeau illustré et présentent des captures sur ordinateur et mobile.

## Copro Finance 1.6.0

- L’assistant propose le français, l’anglais, l’italien, l’espagnol, l’allemand et le portugais en installation classique et Docker.
- L’administrateur principal choisit la langue commune. Chaque membre peut choisir sa langue dans son profil ou revenir à celle du portail.
- Les e-mails du portail suivent la préférence du destinataire. Les tableaux partagés utilisent la langue commune.
- Le README anglais et le README français proposent les mêmes commandes avec un lien de changement de langue en tête de page.

## Copro Finance 1.5.19

- L’import des dépenses vérifie les références déjà enregistrées en une seule lecture par exercice et par lot de créations. Les lignes du même lot restent contrôlées entre elles.
- Les relevés PDF repèrent plus rapidement les factures identiques et les ressemblances à confirmer. Confirmer une ressemblance ne permet pas de saisir deux fois la même référence chez le même fournisseur.
- Les tests couvrent les conflits en fin de lot, la reprise après annulation et les parcours actuels du profil et du thème.

## Copro Finance 1.5.18

- Dans Administration → Maintenance, les installations Docker affichent le numéro de la version disponible et une seule commande à copier, `docker pull ghcr.io/mikapst/copro-finance:latest`.
- Le guide explique comment appliquer l’image avec Docker Compose, `docker run` ou l’interface d’un NAS en conservant les volumes et les réglages.
- Les tests vérifient la commande sur ordinateur et mobile, la copie directe et la sélection du texte lorsque le navigateur refuse l’accès au presse-papiers.

## Copro Finance 1.5.17

- Mon profil permet à chaque utilisateur local de modifier son identité, son adresse de connexion et son mot de passe. L’annuaire distingue les comptes actifs, en attente et désactivés.
- Le thème suit le navigateur jusqu’au choix manuel. Le bouton lune ou soleil est commun à l’installation, la connexion et au portail. La densité reste confortable.
- Docker et Compose utilisent le port 8080 par défaut. La variable `COPRO_FINANCE_PORT` sert uniquement à choisir un autre port sur l’hôte.
- Les portails déjà installés sur 8589 conservent leur adresse avec leur montage et leur port habituels.
- Si le montage est incomplet, le journal indique le sens du montage et les trois dossiers attendus.

## Copro Finance 1.5.16

- Démarrage Docker sur le port 8589 sans IP à renseigner. Le portail retient l’adresse validée dans l’assistant.
- Création automatique des dossiers privés avec Docker et Compose. Diagnostic des droits dans le journal du conteneur.
- SQLite intégrée par défaut. Les paramètres MariaDB, le port, l’adresse du proxy et les autres options sont documentés dans le README.
- Plein écran pour le tableau et le bilan intégrés en iframe, avec retour à la vue choisie. Les partages existants conservent leur adresse.

## Copro Finance 1.5.15

- Une installation Docker HTTP avec un dossier hôte pour la configuration, les documents et les données. Le même conteneur accepte un proxy HTTPS. Les anciens volumes restent utilisables.
- Maintenance annonce aussi les versions disponibles pour Docker, avec contrôle quotidien, alerte SMTP facultative et commande de téléchargement. Le remplacement de l’image reste géré sur l’hôte.
- L’écran d’ouverture reprend le logo personnalisé, le nom de la résidence et la palette. Un lien de reprise apparaît en cas d’attente prolongée.
- Dans le détail des cartes partagées, le bandeau reprend la couleur de la colonne. Les adresses HTTP et HTTPS s’ouvrent dans un nouvel onglet. Pour les intégrations existantes, ajoutez `allow-popups` à `sandbox`.
- Copro Finance Connect reste en 1.6.1. Aucune migration de base de données.

## Copro Finance 1.5.14

- Dans **Actions**, le bandeau coloré et son pictogramme suivent la colonne de la tâche. Le portail, l’aperçu, le lien et l’iframe partagent les mêmes repères et des étiquettes plus lisibles.
- Les cartes partagées ont une hauteur uniforme. Un clic ou la touche Entrée sur **Voir le détail** ouvre le texte complet et les étiquettes en lecture seule. La relecture intégrale reste disponible avant le partage.
- L’administrateur peut choisir les photos à montrer dans le tableau intégré. Par défaut, aucune photo n’est partagée. Les liens simples restent sans photo. Les liens et codes d’intégration existants restent valides.
- Copro Finance Connect reste en version 1.6.1. Aucune migration de la base de données.

## Copro Finance 1.5.13

- Dans **Administration → Réglages**, les boutons **Associer les rôles** et **Gérer les comptes** utilisent toute la largeur disponible sur mobile. Sur les écrans les plus étroits, ils s’affichent l’un sous l’autre.
- Copro Finance Connect reste en version 1.6.1. Aucune migration de la base de données.

## Copro Finance 1.5.12

- Une même image Docker permet d’utiliser le portail sur le PC hôte, sur une adresse IPv4 privée en HTTP avec activation explicite ou en HTTPS derrière un proxy inverse. L’assistant précise les limites de chaque configuration.
- Sur le réseau local en HTTP, les comptes locaux, les empreintes des PDF et la reprise chiffrée des masques fonctionnent aussi quand le navigateur ne propose pas Web Crypto. Le trafic réseau reste en clair.
- Dans **Maintenance**, les anciennes notifications ne sont plus présentées comme des erreurs de la version actuelle. Les envois déjà traités restent mémorisés.
- Les fichiers Compose, les exemples d’environnement et l’aide au choix du moteur ont été actualisés. Aucune migration de base de données. Copro Finance Connect reste en version 1.6.1.

## Copro Finance 1.5.11

- Dans **Actions**, l’aperçu, le lien partagé et l’iframe reprennent le liseré de 2 px du portail. Au survol, seule la carte visée prend une teinte plus soutenue.
- Les liens et codes d’intégration existants restent valables. Après la mise à jour, rechargez la page pour voir les nouveaux contours.
- Copro Finance Connect reste en version 1.6.1. Aucune migration de la base de données.

## Copro Finance 1.5.10

- Dans **Actions**, un liseré de 2 px reprend la couleur de la colonne sur les quatre côtés de chaque carte. La teinte se renforce au survol ou quand on parcourt la carte au clavier.
- Le liseré suit la carte lors d’un changement de colonne et s’adapte aux modes clair et sombre. Le tableau partagé conserve sa présentation.
- Copro Finance Connect reste en version 1.6.1. Aucune migration de la base de données.

## Copro Finance 1.5.9

- Sur demande, un assistant MCP peut importer jusqu’à 25 actions par lot dans les colonnes **À faire**, **En cours** et **Terminé**. Les cartes conservent leurs étiquettes, leur description, leur priorité et leur échéance.
- L’import exige un droit direct sur Actions, un brouillon non partagé et une simulation. Un échec annule le lot entier. La création simple reste en **À faire**.
- Copro Finance Connect reste en version 1.6.1. Aucune migration de la base de données.

## Copro Finance 1.5.8

- Le lecteur reconnaît les deux intitulés de colonne « TVA » et « Dont TVA » dans les états de dépenses.
- Les comparatifs budgétaires de travaux reconnus restent des justificatifs. Le portail ne propose plus de les saisir comme factures ni de reprendre leurs totaux dans le budget courant.
- Les dépenses proposent les comptes **67100100 · Travaux** et **67100000 · Honoraires sur travaux** dès la création de l’exercice. La saisie contrôle le chantier et la cohérence du compte.
- Les assistants MCP autorisés peuvent rapprocher vote et dépenses par chantier. L’ajout de factures et d’avoirs sur un chantier existant exige les deux droits directs, les indicateurs, un PDF autorisé du brouillon et une simulation liée au lot et à la révision.
- Le diagnostic MCP préserve les montants absents quand aucun budget de référence n’est défini. Copro Finance Connect reste en version 1.6.1.

## Copro Finance 1.5.7

- Les six e-mails du portail et l’alerte de Copro Finance Connect 1.6.1 partagent le même modèle. Le nom, le logo et les couleurs suivent l’identité enregistrée. Les illustrations reprennent la palette choisie.
- Le portail charge la présentation de l’e-mail de confirmation après le remplacement des fichiers. Ce changement s’applique aux mises à jour lancées depuis la 1.5.7.
- L’alerte de Connect conserve le transport de WordPress. Si le portail est indisponible, Connect utilise la dernière identité vérifiée de la liaison, puis la présentation par défaut.

## Copro Finance 1.5.6

- **E-mails** · Logo personnalisé et illustration contextuelle intégrés aux messages de maintenance, de connexion, de rappel et de test SMTP. Bouton centré avec des espacements adaptés aux clients de messagerie.

- **Docker Compose** · Un seul fichier au choix pour SQLite ou MariaDB. Le premier démarrage prépare le code d’installation et les mots de passe SQL. La commande `copro-code` affiche le code uniquement avant installation.
- **Docker sans Compose** · Une seule commande de démarrage pour SQLite avec un volume persistant.
- **Documentation** · Commandes génériques, tableau des variables et parcours de mise à jour des anciens modèles avec secrets externes.
- **Compatibilité** · Aucun changement du schéma des exercices ni de Copro Finance Connect 1.6.0.

## Copro Finance 1.5.5

- **Comptes locaux** · Prénom et nom séparés, profil individuel et invitation par e-mail avec le logo de la résidence. Le suivi des invitations permet de relancer une personne ou de revenir à la remise manuelle.
- **Connexion** · Le membre choisit son mot de passe lors de l’activation et peut demander un lien de récupération lorsque le SMTP est activé.
- **Administration** · La mise à jour disponible apparaît à côté de la vérification. Les comptes sans correspondance WordPress indiquent où régler leurs rôles.
- **Installation** · Le README présente les commandes avant les captures. La préparation actualise le SHA-256 du script Linux et la CI le vérifie sans réécriture.
- **Compatibilité** · Connect 1.6.0 conservé. Pas de migration du schéma des exercices. Les noms des anciens comptes sont conservés sans découpage automatique.

## Copro Finance 1.5.4

- **Maintenance** · Le contrôle automatique reste quotidien. Chaque clic sur « Vérifier maintenant » interroge GitHub. Le retour dans Maintenance relit le dernier résultat du serveur.
- **Installation** · Le suivi affiche un pourcentage estimé, le temps écoulé et cinq étapes dépliables. Après 30 secondes sans nouveau signal, un message invite à laisser la mise à jour se terminer.
- **Identité visuelle** · L’onglet reprend le logo enregistré et retrouve celui de Copro Finance après son retrait. Les tests SMTP, les rappels et les notifications de maintenance utilisent le nom et la palette du portail.
- **Accès WordPress** · L’administrateur principal peut attribuer individuellement les profils Conseil syndical, Copropriétaire, Syndic ou Aucun accès sans fichier ni SSH. La délégation et le transfert de l’administration restent protégés. La confirmation par fichier indique l’emplacement habituel `config/administrator.key` et garde le code masqué.
- **Compatibilité** · Copro Finance Connect reste en version 1.6.0. Aucune migration de la base depuis la 1.5.3.

## Copro Finance 1.5.3

- **Maintenance** · La version installée apparaît dès l’ouverture. Une pastille verte « À jour » confirme qu’elle correspond à la dernière version stable vérifiée. Le portail distingue une version disponible, une vérification expirée et une erreur réseau.
- **Cache du navigateur** · Après une mise à jour, un simple rechargement récupère les scripts et les styles de la nouvelle version, y compris les modules de l’administration.
- **Compatibilité** · Aucun changement de schéma depuis la 1.5.2. Copro Finance Connect reste en version 1.6.0.

## Copro Finance 1.5.2

- **SMTP** · Un administrateur peut envoyer un e-mail de test à une adresse unique avant d’enregistrer ses réglages. PHPMailer est inclus dans le ZIP et dans Docker. Un avertissement aide à choisir le chiffrement selon le port.
- **Maintenance** · Le guide présente la mise à jour par SSH et la procédure distincte pour les migrations SQLite ou MariaDB. Sous Windows, une archive incompatible est libérée avant le nettoyage des fichiers temporaires.
- **Compatibilité** · Aucun changement de schéma depuis la 1.5.1. Copro Finance Connect reste en version 1.6.0.

## Copro Finance 1.5.1

- **Maintenance** · Un administrateur peut confirmer le passage à une série plus récente de la même version majeure depuis le portail. Les correctifs gardent leur bouton en un clic. La tâche automatique quotidienne reste limitée aux correctifs.
- **Vérifications** · Le serveur vérifie la version choisie, les archives, le moteur de base de données, les migrations appliquées et les prérequis PHP avant la sauvegarde automatique. Une incompatibilité ou une sauvegarde en échec interrompt l’opération avant le remplacement des fichiers.
- **Notifications** · Une nouvelle série à confirmer peut être signalée par e-mail même lorsque les correctifs automatiques sont activés.
- **Docker** · L’image inclut la commande d’administration du titulaire WordPress. Connect reste en version 1.6.0.

## Copro Finance 1.5.0

- **WordPress** · Avec Connect 1.6.0, le compte qui crée et confirme une nouvelle liaison devient le seul administrateur principal. Les autres administrateurs WordPress sont sans accès par défaut.
- **Portails existants** · Le titulaire confirme sa désignation avec l’hébergement. Il peut ensuite choisir le profil de chaque administrateur, activer les alertes et transmettre la responsabilité. Les rôles WordPress ne sont pas modifiés.
- **Continuité** · Ajout de la [procédure de reprise et de transfert](docs/wiki/acces.md#administrateur-principal). Le schéma de base de données reste en version 021.

## Copro Finance 1.4.2

- **Assistants IA** · `ajouter_depenses` accepte les régularisations, les ventilations internes par paire et les appels de fonds collectifs en plus des factures et avoirs. Pour ces nouveaux types, la simulation distingue les charges des provisions et compte les paires. [La proposition ou l’ajout direct exige la révision du brouillon](docs/api.md#simuler-et-vérifier-un-ajout).
- **Administration → Maintenance** · Sur une installation ZIP compatible, un clic suffit pour installer un correctif. La barre de progression suit les étapes, dont la sauvegarde vérifiée des exercices et pièces. Les tâches planifiées restent facultatives pour le traitement en arrière-plan et l’installation sans intervention.
- **Notifications** · La première visite authentifiée après 24 h déclenche la vérification pour tous les membres. Les administrateurs peuvent recevoir deux e-mails distincts, à la détection d’une version en mode manuel et après une installation réussie, même automatique.

## Copro Finance 1.4.1

- **WordPress** · La vérification des jetons utilise une clé publique au format SPKI, y compris avec OpenSSL 1.1.1. Connect 1.5.1 signale les suppressions de compte. Une vérification authentifiée rattrape les départs manqués pendant une interruption.
- **Carnet** · Les membres du conseil et les administrateurs peuvent préciser leur fonction sur leur fiche. La recherche porte aussi sur cette fonction. Une exclusion du portail retire désormais la fiche personnelle et les accès associés.
- **Apparence** · Les logos PNG transparents s’affichent directement sur la couleur du thème. Le bouton de copie du code iframe est espacé du champ.
- **Installation classique** · Le passage depuis une distribution 1.4.0 intacte conserve le schéma 021. Consultez les [instructions de mise à jour](docs/releases/1.4.1.md).

## Copro Finance 1.4.0

- Le carnet de la résidence propose des fiches personnelles avec des destinataires au choix. Les administrateurs peuvent consulter, corriger ou supprimer toutes les fiches. Les fiches du syndic sont visibles par tous les profils connectés. Le syndic peut consulter les fiches des artisans et professionnels que gèrent le conseil et les administrateurs.
- Copro Finance Connect 1.5.0 permet de vérifier les partages lors des changements de rôle WordPress. La personne conserve sa fiche et choisit à nouveau ses destinataires lors d’un changement de profil.
- La migration 021 ajoute le carnet sur SQLite et MariaDB. Prévoir une mise à niveau du portail avec migration et le remplacement du ZIP WordPress.

## Copro Finance 1.3.1

- Le lecteur optimise les images les plus lourdes pour que la copie collective tienne dans 20 Mio. Si la limite reste dépassée, il invite à répartir les pages en plusieurs copies et conserve la relecture.
- Les masques appliqués restent visibles pendant la vérification des nouvelles alertes. Dans la même fenêtre, le lecteur réutilise les images inchangées et leur lecture quand le contexte le permet.
- Le schéma des bases et Copro Finance Connect 1.4.0 restent inchangés. [Reprendre un PDF et mettre à jour le portail](docs/releases/1.3.1.md).

## Copro Finance 1.3.0 et Copro Finance Connect 1.4.0

- L’application, les réglages, les nouveaux profils et les clients MCP utilisent les noms de Copro Finance. Les anciens formats de sauvegarde et les profils existants restent lisibles.
- Les exemples Docker Compose pour SQLite et MariaDB séparent les paramètres du portail et les mots de passe. Le README contient les deux parcours et les badges de compatibilité.
- Les versions antérieures et les nouvelles peuvent être mises à jour séparément. Le schéma des données reste inchangé. [Consignes de mise à jour](docs/releases/1.3.0.md).

## Copro Finance 1.2.0 et Copro Finance Connect 1.3.0

- L’administrateur peut vérifier la dernière version stable et autoriser les correctifs de la série 1.2.x. Le programme de mise à jour s’exécute sous le compte de l’hébergeur et vérifie les fichiers avant de remplacer le code.
- WordPress propose les mises à jour du connecteur dans sa liste d’extensions. Remplacez une première fois le ZIP d’une version antérieure en gardant l’extension active.
- Docker utilise directement l’image Linux amd64 du registre GitHub. Les fichiers Compose et l’image hors ligne accompagnent les deux ZIP du portail et de l’extension.
- Aucun changement de schéma depuis la version 1.1.0.

## Copro Finance 1.1.0 et Copro Finance Connect 1.2.2

Première version publique · [Téléchargements et installation](docs/releases/1.1.0.md)

- **Droits MCP par fonctionnalité** permet de combiner lecture seule, propositions à valider et écriture directe sur un même accès. Chaque fonctionnalité peut aussi rester désactivée. `lire_synthese` renvoie des compteurs par état et le mode utilisable sur l’exercice. Les anciens accès conservent leurs limites.
- **Distributions** · Le ZIP classique et le ZIP Docker contiennent un wiki illustré. La livraison propose aussi l’image Linux amd64 et l’extension WordPress. L’Administration affiche la version du portail et un lien vers le dépôt.

- **Serveur MCP** détaille les écarts par mois avec `expliquer_poste`. Le rapprochement facture par facture et les renvois aux pages exigent un accord supplémentaire. `verifier_ajout` simule les créations, détecte les doublons et permet de vérifier que le brouillon est resté inchangé avant la saisie.
- **Exercices** permet de repasser en brouillon tout en conservant la dernière publication visible. La migration 020 ajoute des autorisations nominatives limitées à la publication courante. L’administrateur conserve la décision de publication.
- **Serveur MCP · Assistants IA** ajoute le diagnostic des écarts et des justificatifs, les guides Codex et Claude et une consigne par exercice. Les lots comptables citent les PDF choisis.

- **Documents → Vérifier les votes et les dates** distingue la date d’édition des dates comptables, retrouve le budget initial et l’approbation dans les PV des exercices voisins et complète les chantiers provisoires après vérification des votes et des honoraires. Les corrections sont confirmées en brouillon.
- **Administration → Services connectés → Serveur MCP · Assistants IA** propose des droits par personne, exercice et version de PDF. La lecture seule reste le choix initial. Les créations de questions, d’actions et de points d’AG en brouillon peuvent être soumises à validation ou autorisées directement. Les délégations WordPress nécessitent **Copro Finance Connect 1.2.2**. La migration 019 conserve les accès existants sans extension de droits.

- **Préparation AG** demande le sujet et la proposition avec une date de préparation modifiable, préremplie à la création. L’origine de la demande et les pièces sont facultatives. La saisie d’une page PDF reprend le document choisi, sans sélectionner automatiquement la première pièce de l’exercice.

- **Documents → Importations en cours → Reprendre** affiche le nom du PDF à sélectionner, la page de reprise et le nombre de pages vérifiées avant d’ouvrir le sélecteur. La fenêtre explique comment retrouver les masques et les validations. Une erreur de sélection permet de réessayer dans la même fenêtre.
- Une adresse sur une facture collective ou un nom associé à un lot dans un procès-verbal déclenche une alerte rouge **À masquer**. Vous pouvez ajuster les cadres proposés, tracer les vôtres ou retirer la page. Le lecteur analyse à nouveau la copie masquée pour retrouver les chiffres visibles. Les relectures enregistrées conservent les validations des pages dont les alertes sont inchangées.
- **Documents → Importations en cours** retrouve les copies collectives en préparation pour le compte et l’exercice ouverts. Chaque ligne affiche le nom du PDF, la dernière page consultée, la progression, la date de modification et **Reprendre**. Les anciennes relectures restent utilisables. Le bouton **Faux positif** porte un drapeau et reprend la teinte ambre de l’alerte.
- Lorsqu’un faux positif est confirmé, la relecture continue à la page suivante du PDF, y compris si plusieurs alertes se suivent. La dernière page reste affichée après confirmation.
- L’administration compare la version de Copro Finance Connect active sur WordPress avec le ZIP du portail. À partir de Connect 1.2.1, **Vérifier** lit le numéro automatiquement. Pour les anciennes versions, un lien ouvre la liste des extensions WordPress.
- Après le masquage d’un PDF, validez la page sur place ou passez directement à la suivante. La confirmation de la copie entière est regroupée en bas du lecteur avec le décompte des pages.
- Dans **Administration → Résidence → Utilisateurs et connexion**, choisissez le délai d’inactivité de 15 minutes à 6 heures. La valeur initiale est de 6 heures, avec une limite de connexion de 8 heures. Copro Finance Connect 1.2.0 permet le renouvellement des accès WordPress après mise à jour et reconnexion. L’extension vérifie la session et les droits WordPress à chaque renouvellement.

- La préparation d’une copie collective reprend après fermeture ou actualisation. Ouvrez le même exercice avec le même compte et sélectionnez à nouveau le PDF d’origine pour retrouver pendant 30 jours vos masques, la page affichée et les vérifications déjà faites. La confirmation finale reste manuelle.
- Dans les procès-verbaux d’AG, le lecteur distingue les listes de présence du courrier personnel. Il propose des masques ajustables et permet de les tracer soi-même. Un raccourci ramène à la prochaine page à vérifier avant la confirmation finale.
- Les 17 rubriques reprennent le style de Comparatifs. Le bandeau de Vue d’ensemble résume l’écart au budget et celui de Budgets donne accès au poste le plus important. Le trombone de Documents a été redessiné. Les illustrations laissent la place au contenu sur petit écran et disparaissent à l’impression.
- Les bandeaux des rubriques partagent une hauteur minimale de 216 px. Dans Revue des comptes, Mode réunion et Actions, les commandes se trouvent sous le texte. Les outils du tableau Actions se répartissent sur deux colonnes sur mobile.
- Échanges syndic permet de créer une question sur place et met en avant les réponses à relire. Préparation AG rassemble les montants de l’exercice et les points à discuter avec leurs pièces. Historique affiche les compteurs des trois journaux, y compris quand celui des modifications est vide.
- Les titres des rubriques retrouvent une présentation simple. Les illustrations prennent place à droite des bandeaux et s’effacent quand les commandes ont besoin de place. Dépenses guide le premier ajout de facture puis affiche le montant des charges courantes.
- Comparatifs distingue les périodes, les écarts et les données manquantes. La Revue des comptes regroupe sujets, justificatifs et notes privées dans trois onglets.
- La lecture locale repère des signatures manuscrites possibles et limite les confusions entre civilités, colonnes et tampons. Les propositions restent à contrôler sur chaque copie.
- Deux distributions sont préparées à partir des mêmes sources, une archive PHP classique et une archive Docker avec SQLite ou MariaDB. Le guide français, les captures fictives, le wiki et les licences sont fournis avec les deux versions.

- Les PDF et les copies collectives sont lus jusqu’à la dernière page par lots automatiques de 25. La progression indique le lot et la page en cours. Les pages incertaines sont accessibles depuis le résultat. L’arrêt de la lecture d’une copie ramène à sa préparation avec les pages et les masques conservés.
- Lors d’un nouvel import, les pages avec logo ou image sont rendues de façon stable pour retrouver les faux positifs déjà validés. Sur les scans à deux colonnes, le cadre d’un nom laisse de côté le code de distribution CEDEX nettement séparé.
- Le Conseil et les administrateurs peuvent retenir un faux positif de masquage au moment d’enregistrer une copie collective. Au prochain import, une page reconnue à l’identique reste à relire sans les cadres orange. Les corrections sont gérées dans **Documents → Modèles de lecture**. La migration 016 ajoute cette mémoire à la base de la résidence.
- Le lecteur distingue les durées et quantités des listes de votants. Un représentant cité dans un contrat collectif peut être vérifié comme tel. Le bouton **Faux positif** est accessible dès l’affichage des cadres et demande une confirmation pour cette page.
- Le lecteur propose des cadres orange sur les noms et coordonnées qu’il peut localiser dans les PDF et les scans. Le Conseil peut ajuster, retirer ou ajouter des cadres avant d’appliquer les masques et de confirmer la page.
- La copie collective permet de masquer des zones nominatives à la souris, au clavier ou au toucher. La nouvelle copie intègre seulement les images des pages conservées après masquage. Chaque modification entraîne une nouvelle vérification de la page.
- La page de connexion en mode clair reprend les couleurs de la résidence et le relief de l’illustration, pour les comptes locaux et WordPress.
- Les deux fenêtres de vérification des PDF proposent le zoom, le déplacement de la page, une vue agrandie et un nouvel essai en cas d’erreur. Le lecteur local prend en charge les images JPEG 2000.
- Les pages écartées affichent la raison du retrait. Le Conseil peut confirmer un faux positif après relecture de la page. Les pièces individuelles identifiées restent protégées. Les nouvelles alertes après reconnaissance du texte renvoient à la page d’origine.
- Les copies collectives de plus de 20 Mio font l’objet d’un second essai avec des images plus compactes et la même sélection de pages.
