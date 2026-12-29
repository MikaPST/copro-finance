# HTTP et données · version 1

## Administration de la liaison WordPress

Avec un portail relié à WordPress, `GET /?action=wordpressMailBrand` renvoie les seules données visuelles publiques de la page de connexion utiles à Connect 1.6.1. La réponse JSON contient `name`, `theme` et `logo` (PNG en base64). Aucun identifiant de compte, jeton ou paramètre SMTP ne figure dans cet échange.

Avec Connect 1.6.0, `wordpressAccess` renvoie dans `roles.authority` l’état du compte (`legacy`, `principal` ou `delegate`), son numéro, la règle par défaut, le choix de notification et la révision. Chaque ligne de `members` précise les indicateurs `wpAdmin`, `principal`, `canAssign`, `formerAdmin` et le choix `adminChoice`. La valeur `inherit` suit la règle actuelle. Une chaîne vide impose le refus.

Les opérations `claim` et `adminPolicy` exigent la révision. Les opérations `adminProfile` et `transfer` exigent le numéro et l’empreinte de la ligne. Chaque aperçu fournit un ticket `review` lié à la session et l’indicateur `requiresProof`. Envoyer ensuite `apply` avec ce ticket et `confirm=true`. Joindre la preuve locale `proof` sauf si `requiresProof` vaut explicitement `false`.

Seul un choix individuel du titulaire établi vers un profil copropriétaire, conseil syndical, syndic ou aucun accès dispense de preuve. Le portail détermine cette exigence à partir de l’aperçu enregistré et vérifie toute preuve fournie. Seuls le résultat et le numéro reviennent au navigateur après confirmation. Une preuve invalide renvoie 403. Un aperçu expiré ou obsolète renvoie 409. Le point de reprise du connecteur est réservé à la maintenance côté serveur.

## Mises à jour du portail

Les POST utilisent le nonce de session et les contrôles d’origine du portail. Tous les profils authentifiés peuvent appeler `updatesDiscover`. Les autres opérations et le détail des versions sont réservés aux administrateurs.

| Action | Utilisation |
|---|---|
| `GET updates` | Consulter la version, la disponibilité de la tâche et la dernière demande. Le champ `workerCommand` peut contenir le chemin privé de l’installation Linux. |
| `POST updatesDiscover` | Envoyer `{}` après le premier chargement authentifié. La première visite d’une installation classique après 24 h déclenche la recherche. Après un échec, attendre au moins 15 minutes. Un membre sans rôle administrateur reçoit uniquement `{"ok":true}`. |
| `POST updatesCheck` | Envoyer `{}` en tant qu’administrateur pour interroger GitHub immédiatement à chaque demande, indépendamment du délai de `updatesDiscover`. Le serveur mémorise la version et l’empreinte du ZIP. `compatible` indique un correctif de la même série, `manualCompatible` autorise aussi une série ultérieure de la même version majeure sous réserve des vérifications à l’installation. |
| `POST updatesInstall` | Envoyer `version` et `offer` issus de `latest` et `offer`. Pour un changement de série uniquement, ajouter la version installée `from` et le booléen `confirmSeries: true` après confirmation explicite. L’offre reste valable 24 heures pour la même archive. En cas de conflit (409), actualiser la proposition. |
| `POST updatesStep` | Pour `job.mode=web` uniquement, envoyer `id` et `step` avec les valeurs de `job.id` et `job.status`. Attendre la réponse entre deux étapes. Un état déjà traité est refusé avec HTTP 409. Avec `Accept: application/x-ndjson`, une réponse de ce type contient des lignes `{phase, percent}` (progression locale à la phase), puis une ligne `{result}` contenant la réponse habituelle. Accepter aussi la réponse JSON classique. En cas de coupure, d’erreur ou de résultat absent, relire `GET updates` avant toute autre action. |
| `POST updatesCancel` | Envoyer uniquement `id` pendant la préparation. L’annulation et la prise en charge sont exclusives. |
| `POST updatesMode` | Envoyer `automatic` booléen pour autoriser ou suspendre les correctifs quotidiens. |
| `POST updatesMail` | Envoyer deux booléens `available` et `installed`. Les administrateurs actifs reçoivent les messages individuellement. Les adresses sont déterminées par le serveur. |

Suivre `job.status` avec `GET updates`. Le parcours web enchaîne `queued`, `sourceReady` et `packagesReady`. La préparation expire après 15 minutes. Avec une tâche facultative récemment détectée (`job.mode=worker`), le navigateur attend sa prise en charge. Pendant `checking`, `backup` et `replacing`, le suivi peut recevoir HTTP 503 avec `details.maintenance` et `Retry-After`. En cas de coupure, renouveler uniquement le GET. Le succès porte l’état `installed` et `job.backup` identifie l’archive vérifiée. Une demande expirée, interrompue, annulée ou en échec ne relance aucune installation.

`mail.ready` indique si le SMTP est désactivé (`off`), si la dépendance d’envoi est indisponible (`missing`) ou si le serveur peut tenter l’envoi (`ready`). `mail.notices` indique la dernière version traitée et le résultat par événement. Un résultat `sent` indique que le relais a accepté le message. Une réponse manquante, un refus ou un envoi partiel ne relancent aucune installation.

## Carnet de la résidence

`GET /?action=contacts` renvoie `mine`, `cards`, `personalKind`, `manage` et `canShare`. Le serveur applique les choix de partage avant la réponse. L’administration voit toutes les fiches. Seules les fiches modifiables comportent un identifiant, une révision et les choix de partage. Les comptes du syndic disposent uniquement de cette lecture filtrée.

Pour l’administration des fiches personnelles tierces, `member=true` indique une fiche que l’administrateur peut corriger ou supprimer. Le type d’écriture `kind=member` exige un identifiant existant. Toute correction exige `share=[]` et retire les partages. Le serveur conserve le titulaire et le profil. Le journal d’audit trace l’opération sans recopier les coordonnées.

`POST /?action=contactSave` emploie la même protection de session et le même en-tête `X-Finance-Nonce` que les autres écritures du portail. L’exercice courant sert à vérifier le jeton du formulaire. Aucune révision comptable ne change. Envoyer `op` (`save` ou `delete`), `kind` (`personal`, `member`, `syndic` ou `professional`), `id` et `rev`. À la création, utiliser une chaîne vide et la révision zéro. Pour une écriture, ajouter `details` (`firstName`, `lastName`, `mobile`, `phone`, `email` et, pour les organisations, `company` et `position`) et `share`, une liste de groupes. La fiche personnelle accepte `council` et `syndic`, ainsi que `owners` pour les membres du conseil et les administrateurs. Les fiches des cabinets et prestataires exigent `share=[]`. Une révision dépassée produit HTTP 409.

Le type `syndic` est visible par tous les profils connectés. Le type `professional` est visible par le conseil, les administrateurs et le syndic. Seuls le conseil et les administrateurs peuvent créer, modifier et supprimer ces deux types de fiches. Le syndic reçoit uniquement `kind` et `details` pour chaque fiche.

Avec Connect 1.5.0, l’appel serveur authentifié `membership` accepte `purpose=contacts` et `accounts`, au plus 64 couples d’identifiant WordPress et de sujet déjà connus. Il renvoie uniquement le sujet, le profil et la révision d’autorisation des comptes encore valides. Une absence de réponse exploitable suspend le partage personnel. Les coordonnées restent dans le portail.

Avec Connect 1.5.1, `purpose=departures` reprend ces couples et ajoute un `challenge` aléatoire de 64 caractères hexadécimaux. Le portail vérifie le défi retourné et la liste `retired` avant tout retrait. Une réponse vide, périmée ou étrangère au lot ne constitue jamais une preuve de départ.

Le point d’entrée serveur `POST /?action=wordpressDeparture` accepte uniquement une notification JSON authentifiée de la liaison configurée. Le corps contient `time`, `wp_id` et `sub`. Le portail contrôle la signature de la requête, sa fraîcheur et le couple identifiant et sujet pour cette installation. Il répond 204 même si le départ avait déjà été traité. Les fiches et les coordonnées ne transitent pas par ce canal.

## Accès au portail

Point d’entrée `/?v=1&exercise=2040-2041&action=state`. Exercice fictif. La page racine charge une coque sans données métier. Pour les anciennes routes read, save et pdf, v reste facultatif. En pratique utiliser l’exercice explicite des années renvoyées. Une action inconnue est refusée. Le serveur choisit une seule source d’identité selon sa configuration privée.

Avec `wordpress_oidc`, le portail lance le parcours sur `GET /?action=oidcLogin`. WordPress renvoie le navigateur sur `GET /?action=oidcCallback` avec le code et l’état. Le portail vérifie la réponse côté serveur. Les réponses `state` et `syndicInbox` incluent `authMode` et `logoutNonce`. Envoyer le champ de formulaire `nonce` à `POST /?action=logout` pour fermer la session du portail. Les opérations `installOidcPlugin`, `installOidcStart` et `installOidcStatus` sont réservées à la première installation. Elles exigent une requête JSON POST depuis le portail HTTPS avec le code d’installation et la protection du formulaire. Le ZIP personnalisé se télécharge avant de renseigner les identifiants du client.

Avec une session administrateur WordPress, `state` contient `wordpressConnect`. Le bloc fournit `installed` (version de Connect ou `null`), `available` (version du ZIP du portail), `status` (`unknown`, `update`, `current` ou `newer`) et `adminUrl` déduite du site configuré. Depuis Connect 1.2.1, seul un administrateur reçoit `copro_connect_version` dans la réponse privée `userinfo`. Ce champ est distinct de la révision des autorisations.

Après installation, les administrateurs WordPress connectés au portail utilisent trois actions POST protégées par le nonce du portail. `wordpressPluginStatus` renvoie directement le bloc de version vérifié pour la requête. `wordpressPlugin` fournit le ZIP numéroté pour les adresses configurées. `wordpressAccess` interroge le connecteur par HTTPS. Les opérations `roles` et `members` lisent le catalogue et les comptes. `rules` et `exception` préparent une validation. `apply` exige `confirm=true` et le ticket `review` à usage unique. Un aperçu expiré ou obsolète renvoie HTTP 409. Ces extensions privées ne font pas partie du protocole OpenID Connect.

Les formulaires locaux utilisent `POST /?action=login`, `POST /?action=password` et `POST /?action=logout`, avec le champ `nonce` émis par le serveur. Le changement de mot de passe personnel s’ouvre sur `GET /?action=password`. En mode local, `state` et `syndicInbox` exposent `authMode` et `logoutNonce`. Les écritures ci-dessous demandent le nonce d’exercice dans `X-Finance-Nonce`. Les mots de passe et les secrets ne doivent jamais être journalisés.

| Méthode | Action | Contrat principal |
|---|---|---|
| GET | localUsers | Administrateur local. canInvite et liste des comptes avec id, name, firstName, lastName, email, role, enabled, rev, mustChange et invitation (pending, expired, failed ou vide) |
| POST | localUserCreate | Administrateur local. firstName, lastName, email, role, invite et adminPassword. Renvoie invitationSent si envoi demandé, sinon temporaryPassword une seule fois |
| POST | localUserInvite | Administrateur local. id, rev et adminPassword pour un compte actif en attente. Le nouvel envoi remplace le précédent. Vérifier invitationSent avant de conclure à une remise au SMTP |
| POST | localUserUpdate | Administrateur local. id, rev, firstName, lastName, email, role, enabled et adminPassword. Un ancien name inchangé est accepté. Les sessions et les liens du compte cible sont révoqués |
| POST | localUserReset | Administrateur local. id, rev et adminPassword. Renvoie la liste et un nouveau temporaryPassword, pour un autre compte actif |
| GET | state | years, view, user, schema, chartKeys, nonce, logout et stamp. user inclut le nom du profil et le statut du compte connecté. chartKeys réunit les clés de graphiques des seules versions accessibles. Exercice facultatif. Avec stamp inchangé, réponse minimale et renouvellement du nonce |
| GET | read | Valeurs effectives par champ avec value et rev. Auteur et date côté Conseil si disponibles. Inclut les modifications du dossier initial |
| GET | pdf | file, id de document ou nom du fichier initial, version opaque facultative, download=1 pour télécharger. La page PDF figure dans le fragment navigateur |
| GET | compare | Indicateurs et ventilations de tous les exercices accessibles |
| GET | dashboard | Un exercice explicite, après application des mêmes droits que state. Métadonnées, totaux, statuts, graphiques et données nécessaires aux cartes et liens PDF. Aucune note ou réponse. Actions et échéances internes réservées aux éditeurs |
| GET | projection | Aperçu administrateur de la prochaine projection publique aux lecteurs identifiés |
| GET | history | Administrateur. mode events, legacy ou audit, group facultatif selon le type d’objet, de champ ou d’opération, page à partir de 1. Renvoie rows (30 maximum), more, total filtré, groups et journalTotals. Les trois compteurs de journalTotals (events, legacy, audit) couvrent uniquement l’exercice demandé, indépendamment du filtre et de la page. Chaque ligne porte author (identifiant du compte), author_name et author_role au moment de l’opération. Les anciennes lignes et les opérations sans session nominative peuvent avoir ces deux derniers champs à null. Les valeurs avant et après sont des chaînes JSON décodées par le journal |
| GET | technical | Versions, schéma, imports actifs et horodatage de sauvegarde, administrateur |
| GET | notifications | Préférences et 50 derniers rappels visibles |
| POST | create | id, start, end, title, scope et éventuel copy. Utiliser le nonce de state, y compris sur une instance vide |
| POST | metadata, transition | Révision de l’exercice et métadonnées ou état cible. Publication et archivage exigent `confirm: true` |
| POST | deleteExercise | Administrateur, exercice explicite, brouillon jamais publié. Corps avec `rev`, `confirm: true` et, s’il contient des données, `identifier` égal à l’identifiant exact. Retour `deleted` avec l’identifiant supprimé |
| POST | save | field, value, rev. Réponse value, rev, author, changed. HTTP 409 avec details.current en cas de conflit |
| POST | record, upload | kind, id éventuel, rev, data. Création avec rév. 0. Le dépôt upload accepte uniquement le type document |
| POST | documentProbe | Éditeur, exercice non archivé. Reçoit hash SHA-256 hexadécimal. Renvoie duplicate, others, rev et le booléen personnel `hasReview` sans enregistrer le PDF |
| POST | documentReview | Éditeur, exercice non archivé. Liste, lit, sauvegarde ou supprime les relectures du seul compte connecté. Jeton de session exigé pour chaque opération. |
| POST | documentModel | Conseil ou administrateur. `key`, `rev` et `op` parmi `enable`, `disable`, `delete`. Ajouter `scope: "redaction"` pour les faux positifs de masquage. Renvoie la bibliothèque actualisée. |
| GET | documentCatalog | Éditeur. Titres, catégories et identifiants des versions courantes de cet exercice, hors corbeille |
| POST | documentVote | Éditeur. Confirme le lien entre le vote et la ventilation existante après vérification des preuves |
| POST | documentApproval | Administrateur. Enregistre l’approbation du réalisé dans le brouillon après comparaison des dates, des deux montants et des références à la version du PV |
| POST | documentReconcile | Éditeur, administrateur pour l’approbation. Vérifie et applique au brouillon un lot de corrections sélectionnées après relecture. |
| POST | documentFinding | Éditeur. Justifie ou retire un constat sans valeur monétaire, limité aux trois cas prévus et aux pièces courantes de cet exercice |
| POST | documentTrash, documentRestore | Éditeur. Déplace un document interne inutilisé dans la corbeille de son exercice ou le restaure |
| POST | documentRestrict | Éditeur, hors archive. Reçoit id, file, rev, destination, exerciseRev et confirm vrai. Réserve définitivement cette version au Conseil et aux administrateurs, y compris sur les anciennes publications et pièces jointes au syndic. L’état interne library.restricted est indexé par identifiant de fichier. |
| POST | actionTrash, actionRestore | Éditeur. Place une action et ses commentaires dans la corbeille ou les restaure |
| POST | actionPurge | Administrateur. Supprime définitivement une action de la corbeille ou vide la corbeille d’un seul exercice avec contrôle de révision |
| POST | sessionPolicySave | Administrateur. Enregistre `minutes` (15, 30, 60, 120, 240 ou 360) avec la `rev` courante. Une révision dépassée produit une réponse 409. Seul l’administrateur reçoit `sessionPolicy` dans `state` avec `minutes`, `rev` et `renewable`. Aucun exercice requis. |
| POST | sessionActivity | Tout profil connecté, avec le jeton du portail. Corps `{}` à la suite d’un geste de l’utilisateur, au maximum une fois par tranche de 30 secondes dans l’interface. Les requêtes automatiques `state`, `syndicList` et `syndicInbox` ne prolongent pas le délai. |
| POST | modulesSave | Administrateur. Enregistre les fonctionnalités facultatives pour tous les exercices avec contrôle de révision |
| POST | documentApply | Éditeur. Un PDF et son payload JSON en multipart ou, pour une version déjà classée, JSON avec id et file. Fournir type, pages, items, hash, rev et confirm vrai. Ajouter title pour un dépôt, reuse pour la réutilisation interexercices et total pour un relevé ou budget. Les lignes portent une page à partir de 1. Montants signés en euros. Renvoie document, count, kind, ids, linked et la nouvelle révision rev. Transaction par PDF, conflits en 409 |
| | Copie collective | Envoyer uniquement le PDF reconstruit avec son empreinte et copy contenant count (taille du document de départ en pages), kept (1 à 200 numéros de pages d’origine, strictement croissants à partir de 1) et reviewed vrai. Les lignes citent les pages physiques de la copie. Le serveur contrôle la cohérence de la déclaration, sans certifier le contenu visuel. |
| | Remplacement interne | Dans un brouillon, pour une version déjà bloquée, fournir en plus replace avec id, file, hash et rev de la source, confirmed vrai, type document et items vide au niveau principal. La transaction refuse la perte d’une page citée ou une modification des totaux et preuves. L’ancienne version reste restreinte. La nouvelle est interne et conserve la correspondance originalPages et originalCount. |
| | Options de documentApply | Le classement seul utilise type=document et items vide. Pour type=contract, createContract doit être vrai en plus de confirm, après choix explicite. Une version signalée est exclue de la reprise. controlPage désigne la page du total. Pour un budget rapproché, vote contient confirmed, version, amount en centimes, hash du PV et page. Un éventuel proposal précise la preuve de la proposition. Pour une réunion, work contient confirmed, title, date, cost, fee, amount en euros et les pages page et feePage. Une ventilation interne de relevé exige deux écritures de montants opposés sur des comptes distincts avec le même transferGroup. |
| POST | preview, import | format csv, xlsx ou json, kind budget, expense ou field, mapping éventuel. Même fichier et paramètres au second appel avec token et confirm vrai |
| POST | undo, restore | Identifiant batch de l'import ou mode, seq, side, rev courante et confirm vrai |
| POST | preferences, seen | Booléens notifications et mail, ou objet vide pour marquer les rappels lus |
| POST | export | format json, csv, xlsx, zip, summary, report, minutes, annual ou annualPublic. Réponse binaire journalisée |
| GET | syndicInbox | Rôle Syndic seul, sans exercice. Profil, déconnexion, nonce et échanges visibles. Chaque ligne inclut les pièces jointes par le Conseil et les PDF renvoyés dans l’échange courant, sous identifiant opaque |
| POST | syndicReply | Sans exercice, avec le nonce de la boîte. id, rev et answer. JSON pour le texte seul, ou multipart avec payload JSON et files[] pour joindre jusqu’à cinq PDF, 20 Mio au total. Une réponse est recevable uniquement sur une demande ouverte |
| GET | syndicPdf | Rôle Syndic seul, sans exercice. Champ reference opaque issu de la boîte. Ouvre la version autorisée tant que l’échange reste visible. Ajouter download=1 pour télécharger |
| GET | syndicCouncilPdf | Conseil et administration. Exercice et reference opaque d’un PDF reçu. Le Conseil conserve la lecture après retrait et dans l’archive |
| GET | transferCatalog | Administration. Exercices, groupes de versions PDF et taille maximale de la sauvegarde à importer |
| POST | transferExport | Administration. exercises, pdfs et mot de passe. Téléchargement de la sauvegarde chiffrée |
| POST | transferPreview | Administration. Sauvegarde multipart et secret. Inventaire, conflits et jeton lié à l’empreinte du fichier |
| POST | transferImport | Administration. Sauvegarde multipart, secret, empreinte, jeton, choix des exercices et des PDF, confirmation explicite. Ajout en brouillon sans remplacement |
| GET | smtpSettings | Administration. Paramètres publics de la configuration SMTP, présence du secret et révision |
| POST | smtpSave | Administration. Paramètres SMTP et révision. Mot de passe facultatif lors d’une modification |
| POST | smtpTest | Administration. Même configuration et révision, plus une adresse unique dans `recipient`. Envoie un message fixe sans enregistrer le formulaire. Trois essais par minute et par administrateur. `sent: true` indique l’acceptation par le relais. |
| GET | syndicList | Conseil et administration, exercice obligatoire. Inclut topic et history réservés au suivi interne, y compris après retrait |
| POST | syndicManage | Conseil et administration, exercice obligatoire. topic, rev et op parmi open, reopen, close, withdraw et attachments. Le titre title et le texte question sont exigés à l’ouverture. Fournir attachments comme liste de {document, file, page} pour modifier les références et [] pour toutes les retirer |

Le profil Syndic dispose exclusivement de `syndicInbox`, `syndicReply` et `syndicPdf`. Les autres rôles utilisent leurs propres routes. Le nonce de la boîte est lié à `finance-` et au compte connecté. Le compteur `syndicPending` dans `state` est réservé au Conseil et à l’administration. Les pièces reçues restent rattachées à la version de la réponse dans son historique privé. Le téléchargement de la version PDF est autorisé à l’échelle de l’échange. Le fragment de page sert à la navigation dans le document.

`documentReconcile` reçoit `destination`, `rev`, `confirmed: true` et une liste `changes` de 1 à 24 objets. Chacun précise `sourceYear`, `id`, `file`, `hash` et `date`. Le type `kind=date` corrige uniquement la date du document et vérifie `before`. Les types `initial` et `approval` demandent la période exacte, les montants en centimes et les pages de la résolution et du vote. Le type `work` vérifie le chantier provisoire, les montants en centimes et les pages des travaux et des honoraires. Un conflit annule le lot entier. Le champ `date` de `documentApply` pour un budget ou un relevé désigne la date d’édition du PDF, distincte des dates de `items`.

Les POST exigent X-Finance-Nonce. Corps application/json de 128 Kio au maximum, porté à 1 Mio pour le JSON de `documentApply` (y compris le champ `payload` en multipart). upload, preview et import utilisent multipart/form-data avec un champ payload JSON et un fichier file. Limites initiales PDF 20 Mio, tableau ou correction 4 Mio, 2 000 lignes et 64 colonnes. XLSX sans macro, formule ni lien externe, sheet1.xml, maximum 128 entrées, 12 Mio décompressés et 6 Mio par entrée. Le ZIP d’export borne les pièces à 64 Mio. Les limites du serveur peuvent être inférieures.

`documentApply` accepte 1 000 lignes pour `statement` et 300 pour `budget`. Les écritures de travaux avec un compte à huit chiffres commençant par 671 demandent `confirmWorks=true` et un lien `work` ou un titre `workTitle`. Le lecteur transmet aussi `workControl.count` et `workControl.amount` en centimes signés pour le contrôle séparé. Le total général inclut ces travaux. Un PDF rejeté ne laisse aucune ligne ni fiche provisoire. Le vote confirmé peut compléter un chantier provisoire intact, sans le dupliquer.

Dans un brouillon, `reclassifyInitial=true` sur `documentVote` ou `budgetLink` permet de reclasser une grille interne de la version initiale vers la version révisée avec confirmation explicite du vote. Les dates, les justifications, les montants par poste et la version courante du document sont contrôlés dans la transaction. Toute divergence annule aussi le reclassement.

Les erreurs comportent status, error et details. 400 pour une demande incorrecte, 401 pour la session, 403 pour l’autorisation ou le nonce, 404 pour l’indisponibilité, 405 pour le verbe, 409 pour la concurrence, 413 pour la taille et 422 pour la validation métier. L’état d’un exercice est complet pour permettre la synchronisation, les historiques sont paginés.

L’administrateur reçoit aussi `lifecycle` dans une réponse complète de `state`. Les clés `canDelete`, `hasData`, `everPublished`, `counts` et `deletions` indiquent les choix proposés et les vingt derniers retraits. Le serveur vérifie de nouveau le rôle, l’état, la révision et le contenu avant la suppression. Une publication antérieure protège le brouillon. Une révision obsolète ou un état incompatible renvoie HTTP 409. Après suppression, recharger `state` sans identifiant.

## Actions et partage

Les éditeurs du Conseil et les administrateurs disposent de `view.actionLabels` dans `state` quand Actions est actif. Chaque entrée indique `name`, `color` (vide pour le mode automatique), `count` (ensemble des tâches concernées) et `trashed` (dont corbeille). Un enregistrement de type `action` accepte `pinned` booléen. L’omission conserve une épingle existante, la valeur `false` la retire.

Pour gérer une étiquette, `POST actionLabel` exige le nonce de l’exercice, `destination`, `exerciseRev`, `confirm: true`, `mode` (`create`, `color` ou `delete`), `name`, `color` (vide ou `#rrggbb`) et `count`. Le serveur refuse une révision ou un décompte périmé. Le retrait touche uniquement les cartes de cet exercice. La migration 014 ajoute le catalogue aux sauvegardes SQLite et MariaDB. Une sauvegarde antérieure reste importable.

Pour le partage, `POST actionShare` est réservé aux administrateurs et utilise le nonce de l’exercice. `status` fournit l’identifiant du lien, sa `version` et les paramètres de l’intégration si elle existe. `preview` reçoit `previous`, `exerciseRev`, `scope: "board"`, `hours` (1, 24, 168 ou 720) et, en option, `embedOrigin`, `live` et `permanent`. Le serveur inclut systématiquement les échéances mensuelles. Il accepte encore `calendar: true`, mais refuse `calendar: false`, `cards` ou l’absence de `scope: "board"` avec une réponse 409. Un ancien formulaire doit recharger et présenter le contenu complet avant confirmation.

Une origine vide désactive l’intégration. Le booléen `live` vaut faux par défaut côté serveur et exige une origine HTTPS autorisée pour passer à vrai. `create` reprend les paramètres de l’aperçu avec `proof` et `confirm: true`. La réponse contient `linkId`, `token`, `embedOrigin`, `live` et `expires`. `revoke` requiert `previous` et confirmation.

Pour ajuster une intégration existante, envoyez `previewUpdate` avec `previous`, `version`, `exerciseRev`, `scope: "board"`, `live` et `permanent`. Puis envoyez `update` avec les mêmes paramètres, `proof` et `confirm: true`. Le serveur refuse les champs `hours` et `embedOrigin` et les versions périmées. Le jeton, l’identifiant et le site restent inchangés. Les anciens partages gardent leur portée initiale jusqu’à validation de l’aperçu complet.

Pour une iframe, `embedView` accepte `board` (Kanban) ou `dashboard` (Bilan et KPI). Le booléen `embedSwitch` autorise la navigation entre les deux vues. Avec `false`, seule la vue choisie est disponible. Envoyez les mêmes valeurs à l’aperçu et à la confirmation. En leur absence, la création utilise `board` et `true` et la modification conserve les réglages de l’intégration. Le serveur refuse ces champs sur un lien sans intégration. `status` restitue les réglages dans `selection`. Les anciens codes sans réglage ouvrent le Kanban et autorisent la navigation.

La réponse de lecture d’une iframe fournit `embedView` et `embedSwitch` hors de `snapshot`. Le navigateur conserve le choix du visiteur jusqu’à une nouvelle restriction. Quand `previewUpdate` renvoie `viewOnly: true`, la mise à jour conserve l’instantané déjà diffusé. La création fournit un jeton `embedToken` propre au code intégré. Réservez `token` au lien simple, qui garde les deux vues. Les anciens codes à accès commun sont signalés par `sharedAccess: true` dans le statut et l’aperçu de modification. Leur restriction s’applique aussi au lien simple.

Avec `embedSwitch: false`, le serveur réduit `snapshot` à `year` et `counts` complétés selon la vue. La portée `kanban` contient les `cards`. La portée `dashboard` contient `months`, `stats` et `tagTotals` (nom, couleur, nombre total et terminé par étiquette), sans fiche individuelle. L’aperçu et la lecture anonyme utilisent le même filtrage.

À la création comme à la modification, `permanent: true` réserve l’absence d’expiration à l’intégration HTTPS. Le choix est indépendant de `live` et lié à l’aperçu. Par défaut, toute nouvelle intégration est temporaire. Sur une iframe permanente, le booléen devient obligatoire à chaque modification. Pour revenir au temporaire, envoyez `permanent: false` et `embedHours` (1, 24, 168 ou 720) aux deux étapes. Cette durée prend effet à la confirmation. Le lien simple reste borné par son échéance d’origine et celle du partage.

Une intégration permanente renvoie `permanent: true` et `expires: null`. L’administrateur reçoit aussi `linkExpires` pour le lien simple et `view.actionSharePermanent` dans l’état du portail. La lecture anonyme sans paramètre `embed` vérifie toujours une échéance finie. Un partage expiré, révoqué ou fermé par archivage ou désactivation du module ne peut pas être prolongé.

Avec le suivi, seul le POST public comportant `embed` reçoit `live: true` et le contenu actualisé. Le POST classique conserve le dernier aperçu validé pour le lien. La page visible relit les données toutes les 30 secondes et au retour sur l’onglet. `view.actionBoardLive` avertit les éditeurs quand le Kanban est diffusé automatiquement et `view.actionDashboardLive` quand le suivi est limité aux KPI.

Pour `scope: "board"`, `snapshot` contient l’exercice `year`, les compteurs par statut `counts`, les échéances mensuelles `months`, les cartes `cards` et les indicateurs `stats`. Toutes les actions de l’exercice hors corbeille sont incluses. Une carte contient son titre, sa description complète, son statut et les noms et couleurs de ses étiquettes. Les identifiants internes, responsables, échéances individuelles, étapes, commentaires et PDF restent privés. Les textes des cartes sont publics et doivent être relus.

Pour une iframe avec accès distinct et Kanban visible, `actionShare` accepte `mode: "photoChoices"` (liste `items` de couples `key`, `title`) et `mode: "photo"` (`key`, `thumbnail` facultatif) pour l’aperçu administrateur. Transmettre les clés cochées dans `photos` à la prévisualisation puis à la confirmation. La preuve lie ces clés aux versions exactes des pièces. La sélection est vide par défaut. Chaque nouvelle photo nécessite une autorisation explicite.

Seules les cartes concernées de l’iframe reçoivent `photos`, une liste de clés opaques. La lecture d’une image utilise le même POST `publicActions&embed=<linkId>` avec le jeton de l’iframe, un saut de ligne LF puis la clé de 64 caractères hexadécimaux. Le champ `image` renvoie un JPEG réencodé en URL de données, limité à 1 280 pixels sur le plus grand côté. Le serveur vérifie à nouveau le partage, la sélection, la référence et la version courante de la pièce, y compris sur un tableau figé. Un retrait, un remplacement ou un signalement bloque la lecture de cette version. Le lien simple et le bilan seul ne donnent aucun accès aux images.

`stats` donne la date de calcul à Paris, les retards, les échéances du jour et jusqu’à J+7 inclus, les actions ouvertes de priorité haute et le nombre de tâches sans date. Pour un exercice daté, `stats.calendar` précise le premier et le dernier mois ainsi que les nombres de tâches avant et après la période. Les mois absents de `months` dans cet intervalle ont zéro échéance. Le calcul utilise les bornes exactes de l’exercice, y compris les mois partiels.

Le GET `?action=publicActions&embed=<linkId>` vérifie le lien actif avant d’autoriser une seule origine HTTPS avec `frame-ancestors`. Il ne contient aucun chiffre. Le secret figure dans le fragment après `#`, puis dans le corps texte du POST de lecture sur la même route. Le serveur contrôle la correspondance avec l’identifiant, l’expiration, le module et l’exercice. Le lien classique et les autres pages refusent l’intégration. Le stockage du partage ne contient que l’empreinte du jeton. Exclure les corps de ces requêtes de tout journal HTTP. La révocation ne peut effacer les captures ou copies déjà réalisées.

## Indicateurs des copropriétaires

La transition de `En validation` à `Publié` fige les chiffres collectifs dans `financialSummary`. Les vues `state`, `dashboard` et `compare`, les exports et le bilan PDF partent de cette même publication. Les totaux incluent déjà les écritures partagées séparément. Les sommer de nouveau fausserait le réalisé. Les modifications du brouillon restent internes jusqu’à la publication suivante.

`totals.collective` contient les effectifs, le budget des travaux et les séries par mois d’écriture. Les montants sont en centimes signés. Un mois sans écriture sur un périmètre se distingue d’un solde nul. Les libellés libres de postes privés sont remplacés par des désignations génériques quand ils ne correspondent pas au catalogue. Les constats de `totals.evidence` peuvent avoir une liste `references` vide lorsque leur justificatif reste privé. Seules les pièces explicitement autorisées et non signalées sont consultables.

Sur une ancienne publication sans synthèse, `lifecycle.needsIndicators` active **Actualiser les indicateurs** pour l’administrateur. La requête `transition` avec `state: "Publié"`, `refresh: true`, `confirm: true` et la révision courante `rev` crée une nouvelle publication en conservant les fiches et droits précédents. Une révision obsolète, une synthèse déjà présente ou un brouillon entraînent un refus HTTP 409.

## Modèles et bilan PDF

`state.documentModels` contient les modèles des éditeurs uniquement, hors des données de l’exercice. La table `document_models` est installée par la migration 009. Une installation antérieure affiche une bibliothèque vide jusqu’à sa mise à niveau ou au premier enregistrement. Les modèles ne font pas partie d’une archive sélective.

Chaque requête `documentReview` contient `op`. Sauf pour `list`, ajouter `slot` (64 caractères hexadécimaux minuscules). Pour un nouvel import, `slot` est l’empreinte du PDF. Pour un remplacement, il tient aussi compte de l’identifiant de la version interne. Le serveur détermine l’auteur à partir de la session et l’exercice à partir de la route. Les opérations utilisent une révision propre au brouillon.

- `list` n’accepte aucun autre champ. Le serveur renvoie `entries` de la plus récente à la plus ancienne avec `slot`, `revision`, `updated` (secondes Unix de la dernière sauvegarde) et `summary` (fiche chiffrée ou `null`). Pour une ancienne relecture sans fiche d’une version encore courante et réservée au Conseil, `source` indique le fichier de la bibliothèque. La réponse exclut les masques et les relectures expirées. Le champ `summaryKey` contient la clé dérivée pour le compte et l’exercice, ou `null` si la liste est vide ou la clé indisponible.
- `load` renvoie `revision` vide en l’absence de brouillon, sinon `revision` et `sealed`. Avec `withSummary: true`, la réponse ajoute `summaryKey` et le booléen `hasSummary`. Ne pas journaliser les réponses.
- `save` reçoit `revision` et `sealed` (contenu chiffré encodé en base64, 524 288 caractères au maximum). Le champ facultatif `summary` contient la fiche chiffrée en base64 de 4 096 caractères au maximum. Son absence ou `null` efface la fiche précédente. La réponse contient la nouvelle révision. La limite est de 50 relectures actives par compte, tous exercices confondus.
- `forget` reçoit `revision` et retire le brouillon. Une révision dépassée lors d’un enregistrement ou d’un effacement entraîne une réponse HTTP 409 avec `details.reviewConflict`.

Les corrections de masquage ont la portée `redaction` et leur propre table `document_redactions` (migration 016). Appliquer la migration avant usage sur MariaDB. Une base SQLite à jour jusqu’à la 015 peut aussi migrer au premier accord. Les sauvegardes complètes les conservent. Elles sont absentes des transferts d’exercices et des publications.

Pour une copie collective vérifiée, y compris un remplacement, `documentApply.redactionRules` contient des objets `{page,key,code,rev}`. Les pages commencent à 1 dans la copie finale, avec une seule décision par page et 200 pages au plus. `code` vaut `representative` ou `identity`. `key` est l’empreinte SHA-256 combinée de la version des critères, du motif, du texte lu, des zones et du rendu visuel de la page avant tout masque. Le navigateur compare les empreintes et recueille la validation humaine. Le serveur ne reçoit pas les originaux pour reproduire ce contrôle. Il vérifie le rôle, la copie, les positions, les révisions et le quota de 500 corrections dans la transaction du dépôt.

La révision zéro demande une mémorisation explicite. La réutilisation indique la révision active. Un conflit `409` avec `staleRedaction` impose une nouvelle vérification. Les opérations `documentModel` de suspension, réactivation et suppression de ces corrections exigent `scope: "redaction"`, la clé et la révision. Les choix de classement gardent leur fonctionnement indépendant.

Une demande volontaire `documentApply.learn` est une liste de 50 éléments maximum par PDF contenant chacun `key`, `scope`, `index` et `rev`. Le navigateur calcule la clé SHA-256 de la structure. Le serveur lit le classement et le poste dans le dépôt validé, sans faire confiance à une valeur de poste fournie dans la demande. Les portées sont `type`, `supplier` et `account`. L’index commence à zéro. La révision zéro crée une règle. La résidence peut conserver 500 règles, suspensions comprises. Le champ facultatif `suggestions` contient les clés et révisions utilisées. Un changement concurrent provoque un conflit 409. La mémorisation, les lignes, le document et son audit partagent la transaction du dépôt.

`export` avec `format=annual` renvoie le bilan de la vue autorisée. `annualPublic` impose la dernière publication accessible, y compris pour un éditeur, et échoue en 404 en l’absence de publication. Les deux options sont interdites au syndic. Le PDF est généré en mémoire à la demande et ne contient aucun lien d’accès direct au coffre.

## Exemples fictifs

```json
{"field":"1:answer","value":"Réponse de démonstration","rev":2}
```

```json
{
  "kind": "budget",
  "rev": 0,
  "data": {
    "category": "Poste fictif",
    "version": "Voté",
    "amount": "123,45",
    "date": "2040-09-10",
    "source": "Résolution fictive",
    "share": false,
    "references": []
  }
}
```

Les entrées de formulaire utilisent des euros, au plus deux décimales. Le stockage de records et les agrégats de view.totals utilisent des centimes entiers. Les montants du JSON d’origine sont en euros, inchangés. Dans les tableaux du portail, les cinq positions sont initial, réalisé, révisé, proposé, voté. Pour le format d’origine, conserver les quatre positions historiques. Un montant absent vaut null. Une ventilation visible partielle ne vaut pas le total d’un exercice complet.

Les totaux indiquent `referenceIndex`, `referenceVersion` et `referenceAmount`. Le serveur choisit une seule référence pour tout l’exercice parmi les versions visibles, révisé (2), voté (4), initial (0), dans cet ordre. Zéro est renseigné. Sans aucune de ces versions, les trois champs valent null. L’écart est le réalisé moins la référence. Si un poste est absent de la version retenue, son écart reste null. Le pourcentage est arrondi à deux décimales pour l’affichage uniquement.

Une référence est un couple document et page entière supérieure ou égale à 1. Le serveur fixe file à l’identifiant opaque de la version actuelle en l’absence de version fournie. Jusqu’à 25 références par objet. Le référentiel externe doit résoudre chaque identifiant local sur le bon exercice et l’empreinte SHA-256 de la pièce autorisée. Un identifiant de travail ou un numéro de page seul ne donne aucun droit de lecture.

## Modèle minimal de démonstration

```json
{
 "version":1,"title":"Exercice fictif","budgets":[null,null,null,null],
 "items":[{"id":"1","category":"Test","priority":"Normale","title":"Exemple",
 "finding":"Constat fictif","question":"Quelle pièce ?","source":"Exemple",
 "status":"À traiter","answer":"","notes":"","references":[]}],
 "documents":["Pièce fictive"],"documentChecks":[false],"generalNotes":"",
 "sources":{},"budgetRows":[],"charts":{},"summary":"Données fictives"
}
```

L’import de correction attend la même liste ordonnée de sujets et de justificatifs que le JSON initial rattaché à l’exercice. La création complète d’un dossier historique passe par la migration CLI. Les réponses et statuts ne sont jamais déduits des autres chantiers d’analyse.

## Retour en brouillon

Avec une session du portail, `GET reopenAccess` renvoie la révision, les membres du conseil connus et les comptes autorisés pour l’exercice publié. Le paramètre `exercise` désigne l’exercice. L’administrateur envoie `POST reopenAccessSave` avec `rev`, la liste précédente `before`, la nouvelle liste `members` et `confirm: true`. Une révision ou une liste obsolète donne 409. L’administrateur ou un membre autorisé peut ensuite appeler `POST transition` avec `state: "Brouillon"`, `rev` et `confirm: true`. Les écritures nécessitent le nonce du portail. Les droits de réouverture ne sont jamais délégués au client MCP.

## Serveur MCP pour les assistants IA

L’administrateur choisit le périmètre et le mode de chaque accès. Seul un membre délégué peut récupérer le jeton de sa délégation. Les modifications nécessitent le nonce du portail. Un jeton MCP ne donne aucun droit de gestion sur ces routes.

| Action | Paramètres et réponse |
|---|---|
| `GET mcpReadSettings` | Adresse, exercices, documents, sélection, expiration, état et identifiant opaque `grant`. Un conseiller voit uniquement son périmètre. La liste des bénéficiaires et les propositions sont réservées aux administrateurs. Aucune valeur secrète. |
| `POST mcpReadIssue` | Administrateur. `exercises`, `days` parmi 1, 7 et 30, `confirm: true`, `grant` courant ou `null`, `kpi` booléen, `featureModes` par fonctionnalité, `confirmDirect: true` en cas d’écriture directe, `documents` contenant jusqu’à 25 triplets `exercise/id/file`. `member` délègue à un conseiller sans livrer de jeton. Pour récupérer sa clé, le conseiller envoie uniquement `grant` et `confirm: true`. |
| `POST mcpReadRevoke` | `grant` courant et `confirm: true`. L’administrateur peut indiquer `member` pour révoquer une délégation. Un identifiant périmé renvoie 409. |
| `POST mcpDecision` | Administrateur. `id`, `confirm: true` et `accept` booléen. En cas d’acceptation, les droits et le brouillon sont revérifiés avant création. |

Le point d’entrée `POST /?action=mcp` reçoit du JSON-RPC 2.0 avec `Authorization: Bearer …`. Cette version utilise un jeton personnel préconfiguré et ne propose pas de connexion OAuth interactive. Elle accepte les requêtes Streamable HTTP par appel en version [2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http) et les clients avec initialisation [2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25/basic/transports), 2025-06-18 et 2025-03-26. Les réponses sont en JSON, sans flux SSE ni session persistante.

Chaque requête vérifie le jeton lié à l’origine du portail, sa validité, les rôles actuels du bénéficiaire et de l’émetteur, et les exercices autorisés. Le cookie du navigateur seul ne suffit pas. Les lectures des KPI s’effectuent en lecture seule. La consultation du contenu d’un PDF est journalisée. Le diagnostic complète les lectures existantes en utilisant le même périmètre de KPI.

| Outil | Résultat |
|---|---|
| `lister_exercices` | Identifiants autorisés hors archives, périodes, état, révision et statut du réalisé. Aucun argument. |
| `lire_synthese` | `exercice` et `fonctionnalite` autorisée dans `featureModes`. Compteurs par état sans texte libre, nom ou montant. `modeAutorise` est le plafond du compte. `mode` est le niveau disponible sur cet exercice, par exemple `read` sur une publication. |
| `diagnostiquer_exercice` | Indicateurs, cohérence des montants et des effectifs par mois et poste, dépassements et qualité des renvois aux PDF. Aucune validation comptable. |
| `lire_indicateurs` | Budgets, charges, écarts, consommation, travaux et électricité. |
| `lire_postes` | Ventilation par poste avec libellés contrôlés, montants et effectifs. |
| `expliquer_poste` | Accepte `exercice`, le libellé `poste` exact et `revision` issu de `exercice.rev` dans le diagnostic ou la liste des postes. Retourne les montants et effectifs par mois. Le paramètre facultatif `page` commence à 1 et porte sur le détail des écritures. |
| `lire_mois` | Charges par mois d’écriture, parking avant et après réaffectation, électricité de la résidence. |
| `verifier_justificatifs` | Nombre de lignes associées à des pages de versions courantes non signalées. Aucune lecture du contenu des PDF. |
| `lister_pdf`, `lire_pdf` | Avec le droit documentaire, `exercice` liste les pièces choisies et disponibles. Ajouter `document`, identifiant opaque de la liste, pour obtenir la ressource PDF intégrale. |
| `verifier_ajout` | Simulation sans écriture. `outil` est le nom d’une création autorisée. `arguments` reprend ses paramètres, y compris `exercice` et `requete`. La simulation fournit `revisionAttendue`. |
| `creer_action`, `creer_question`, `creer_point_ag` | En mode proposition ou direct. Requièrent `exercice` en brouillon, `titre`, `requete` unique et les champs indiqués par `tools/list`. Les actions exigent un tableau sans partage actif. |
| `importer_actions` | Sur un tableau en brouillon sans partage actif, avec `featureModes.action` en `direct`. Simuler avec `exercice`, `requete` et `actions` (1 à 25 cartes). Contrôler `parStatut` puis reprendre `revisionAttendue` et `preuveSimulation` pour le même lot. Chaque carte exige `titre` et `statut` (À faire, En cours, Terminé). Champs facultatifs · `priorite` (Normale par défaut, Haute ou Basse), `description` (2 000 caractères), `echeance` (date ISO) et `etiquettes` (12 libellés de 40 caractères maximum). |
| `creer_contrat` | Suivi d’un contrat existant avec prestataire, dates, renouvellement, préavis et échéance. |
| `creer_travaux` | Chantier à étudier, ou transcription d’un budget voté si `budgetVoteCentimes`, `document` et `page` sont fournis. |
| `lister_chantiers` | État, vote, dépenses et nombre d’écritures par chantier. Requiert les KPI et les deux droits par fonctionnalité `work` et `expense`. |
| `ajouter_depenses_travaux` | De 1 à 25 factures ou avoirs d’un PDF autorisé, pour un chantier existant du brouillon. Les deux droits doivent être en mode `direct`. |
| `creer_economie` | Gain estimé en centimes, période, référence de comparaison et méthode. |
| `ajouter_depenses`, `ajouter_budgets` | Une version de PDF autorisée du brouillon, une requête et 1 à 25 lignes. L’ensemble est enregistré ou rejeté dans la même transaction. |

Pour `mcpReadIssue`, les clés de `featureModes` sont `expense`, `budget`, `action`, `question`, `contract`, `work`, `saving` et `assembly`. Chaque valeur vaut `read`, `propose` ou `direct`. Une clé absente désactive la fonctionnalité. Le fragment `"featureModes":{"contract":"read","action":"propose","question":"direct"},"confirmDirect":true` illustre trois droits distincts. Les indicateurs et documents ont des autorisations séparées. `tools/list` limite les outils au périmètre accordé. Le serveur vérifie de nouveau le droit correspondant lors de la simulation, de la création et de la décision.

Ne combinez pas `featureModes` avec l’ancien couple `mode` et `creations`. Ce dernier reste accepté pour les clients antérieurs. Sans liste explicite en écriture, seuls les trois domaines historiques (actions, questions et AG) sont accordés. Les anciens jetons conservent leurs droits sans accès supplémentaire aux synthèses. Pour un nouvel accès, lisez `featureModes` pour connaître les droits détaillés, même si le résumé global indique `mixed`.

Les cinq lectures financières ciblées acceptent uniquement `{"exercice":"AAAA-AAAA"}`. Les chiffres proviennent de la vue courante du Conseil, qui peut différer de la dernière publication. Les valeurs sont exprimées en centimes signés, sauf pourcentages et compteurs. `null` indique une valeur indisponible. Les noms, tickets individuels, justificatifs et textes libres sont exclus de ces cinq lectures. Sans le droit KPI, seule la liste des exercices reste commune aux autres outils autorisés.

L’option booléenne `detail` de `mcpReadIssue` est désactivée par défaut. Elle exige les KPI et au moins un PDF. Avec ce droit, `expliquer_poste` renvoie au plus 25 écritures par page, par montant absolu décroissant. Les `sources` identifient chaque version autorisée par le code opaque de `lister_pdf`, sa version et la page du PDF. `lignesDetaillees` et `lignesNonDetaillees` donnent les effectifs du poste entier. Les mois restent calculés sur toutes les charges du poste, hors travaux et provisions. Si la révision diffère, relire les postes avant de réessayer.

### Rattacher des dépenses à un chantier

1. Appeler `lister_chantiers` avec `exercice`. Chaque objet de `chantiers` contient `chantier` (code propre à l’accès et à l’exercice), `etat`, `budgetVoteCentimes`, `depensesCentimes`, `ecritures` et `sources`. Une valeur absente reste `null`. Les sources de la fiche sont limitées aux pages des versions autorisées quand le détail est activé. Si la pièce ne permet pas d’identifier le chantier, demander confirmation.
2. Simuler avec `verifier_ajout`, `outil` égal à `ajouter_depenses_travaux`. Fournir dans `arguments` les champs `exercice`, `requete`, `chantier`, `document` et `lignes`. Pour chaque ligne, indiquer `page`, `date`, `fournisseur`, `reference`, `compte`, `poste`, `type` et `montantCentimes`. Le poste commence par le compte à huit chiffres du groupe 671. Une `Facture` est strictement positive, un `Avoir` strictement négatif. Les provisions, régularisations, appels et sous-totaux sont exclus.
3. Vérifier `recevable`, les doublons, les ressemblances et `impactTravauxCentimes`. L’effet `impactChargesCentimes` doit être nul. Reprendre exactement les arguments simulés et y ajouter `revisionAttendue` et `preuveSimulation` de la réponse pour appeler `ajouter_depenses_travaux`. Un changement de révision exige une nouvelle simulation. Pour un nouvel essai du même enregistrement, conserver la requête et ses arguments.
4. Relire `lister_chantiers` et `diagnostiquer_exercice` pour contrôler les dépenses de travaux, les références aux pages, le budget voté et les charges courantes. La liste ne contient aucun intitulé libre ni texte de décision.

### Ajouter des dépenses ou des budgets

Les deux outils exigent un brouillon dont le réalisé reste à approuver, le droit de proposer ou d’ajouter dans la rubrique concernée, les KPI et une version de PDF autorisée. Envoyer `exercice`, un identifiant unique `requete`, le code `document` de `lister_pdf` et de 1 à 25 objets dans `lignes`. Chaque objet contient `date` (AAAA-MM-JJ dans l’exercice), `page` (à partir de 1), `poste` et `montantCentimes` entier. Écarter les sous-totaux et les dépenses de chantier. Pour `ajouter_budgets`, indiquer aussi `version` parmi `Initial`, `Révisé`, `Proposé` et `Voté`.

Pour `ajouter_depenses`, chaque ligne exige `type`, `fournisseur` et `reference`. Un même couple fournisseur et référence constitue un doublon dans l’exercice. Le champ `compte` est une chaîne de huit chiffres, facultative pour `Facture` et `Avoir`, obligatoire pour `Provision` et `Régularisation`. Les comptes et postes de travaux du groupe `671` sont exclus. Seul le type `Régularisation` exige et accepte `nature`.

| `type` | `nature` | `montantCentimes` | Effet sur le réalisé |
|---|---|---|---|
| `Facture` | Omettre | Positif ou nul | Ajout aux charges |
| `Avoir` | Omettre | Strictement négatif | Déduction des charges |
| `Provision` | Omettre | Strictement positif | Appel de fonds compté à part |
| `Régularisation` | `Charge estimée` ou `Charge` | Strictement positif | Ajout aux charges |
| `Régularisation` | `Estimation créditrice` ou `Régularisation créditrice` | Strictement négatif | Déduction des charges |
| `Régularisation` | `Ventilation interne` | Deux montants non nuls exactement opposés | Répartition entre comptes, total inchangé |

Une mention « Prov. » dans les charges peut désigner une estimation. Vérifier la rubrique du relevé et le signe avant de choisir la nature de la régularisation. Réserver `Provision` aux appels de fonds collectifs.

Une ventilation exige le même `groupeTransfert` sur exactement deux lignes du lot, à la même date et sur deux comptes distincts. Choisir un libellé de 1 à 80 caractères, par exemple `vent-test-01`, réservé à cette seule paire dans l’exercice. Le champ est interdit hors ventilation. Pour un transfert du compte `60201500` négatif vers le `60203000` positif, le serveur marque automatiquement la ligne négative avec `garageShare`. Ne pas envoyer ce champ.

Exemple fictif de `lignes` pour une estimation de 120 €, un appel de 300 € et une réaffectation de 24 € du parking aux garages.

```json
[
  {
    "date": "2041-03-31", "page": 1, "poste": "Électricité parking", "compte": "60201500",
    "fournisseur": "Énergie fictive", "reference": "EST-01", "montantCentimes": 12000,
    "type": "Régularisation", "nature": "Charge estimée"
  },
  {
    "date": "2041-03-31", "page": 1, "poste": "Appels de fonds", "compte": "70100000",
    "fournisseur": "Syndic fictif", "reference": "APPEL-01", "montantCentimes": 30000,
    "type": "Provision"
  },
  {
    "date": "2041-03-31", "page": 2, "poste": "Électricité parking", "compte": "60201500",
    "fournisseur": "Syndic fictif", "reference": "VENT-01-A", "montantCentimes": -2400,
    "type": "Régularisation", "nature": "Ventilation interne", "groupeTransfert": "vent-test-01"
  },
  {
    "date": "2041-03-31", "page": 3, "poste": "Électricité garages", "compte": "60203000",
    "fournisseur": "Syndic fictif", "reference": "VENT-01-B", "montantCentimes": 2400,
    "type": "Régularisation", "nature": "Ventilation interne", "groupeTransfert": "vent-test-01"
  }
]
```

Les autres fiches peuvent également citer `document` et `page` ensemble. Le serveur vérifie la version disponible et les bornes connues. Il ne certifie pas le contenu de la page.

### Simuler et vérifier un ajout

`verifier_ajout` ne réserve aucun identifiant. Examiner `recevable`, `demandeExistante`, `doublonsBloquants` et `ressemblancesAVerifier`. Les listes donnent les numéros de ligne à partir de 1. En mode proposition, `lignesDejaProposees` précise quels doublons figurent dans les demandes en attente du même compte, même dans un lot différent. Les ressemblances portent sur le lot, les fiches du compte et, avec le droit de détail, les charges du même PDF autorisé. Une ressemblance seule ne bloque pas la création.

Comparer `nombre` et `totalCentimes` aux pièces. Ce total additionne les montants signés du lot, provisions comprises. Il vaut `null` en l’absence de montant. Pour un lot avec une provision ou une régularisation, la simulation précise aussi `impactChargesCentimes` (charges hors appels), `provisionsCentimes` (appels de fonds) et `pairesTransfert` (nombre de ventilations). Dans l’exemple ci-dessus, les quatre lignes totalisent 42 000 centimes, dont 12 000 de charges et 30 000 de provisions, avec une seule paire.

Simuler sans `revisionAttendue`, puis appeler l’outil visé avec les mêmes arguments et la valeur entière `revisionAttendue` renvoyée par la simulation. Elle est **obligatoire en proposition comme en écriture directe** dès qu’une ligne est de type `Provision` ou `Régularisation`. Elle reste facultative pour les lots limités aux factures et avoirs et pour les autres outils. En cas de conflit de révision, relire le brouillon et refaire la simulation.

Pour les créations, réutiliser le même identifiant `requete` avec le même contenu après une interruption. Une proposition en attente ne crée aucune fiche. Révoquer ou remplacer la clé supprime les demandes en attente associées. Aucune route MCP ne permet de modifier une fiche existante, transmettre une question, approuver le réalisé, rouvrir ou publier un exercice, ou supprimer une fiche.

La [procédure de vérification](recette.md) décrit les contrôles des accès sur des exercices fictifs.

## Connecteur MCP

| Route | Entrée et résultat |
|---|---|
| `GET mcpSettings` | État, destination sélectionnée, destinations autorisées, révision des paramètres et exercices |
| `POST mcpDestinationSave` | `label`, `url` et `token` facultatif. Pour modifier une destination, fournir aussi `id`, `rev` et éventuellement `removeToken: true`. |
| `POST mcpDestinationTest` | `destination`. Vérifie la liste d’outils par `tools/list` et retourne `ready: true` si l’outil de correction attendu est présent. |
| `POST mcpSave` | `enabled`, `destination`, `rev` |
| `POST mcpPreview` | `exercises`, de un à cinq brouillons, et `rev` des paramètres. Retourne les propositions et un jeton valable 15 minutes. |
| `POST mcpApply` | `token`, `ids` des propositions sélectionnées, `confirm: true`. Retourne le nombre appliqué. |

Les routes MCP sont réservées à l’administrateur. Le test de connexion peut être lancé quand le connecteur est désactivé. À cette étape, la requête porte uniquement sur la liste des outils. Pendant une analyse, le service reçoit les identifiants et périodes des exercices sélectionnés, la version de référence, les codes de poste avec leur montant budgété agrégé en centimes et les comptes de dépenses éligibles avec identifiants techniques temporaires. Les textes saisis, références, fournisseurs et pièces PDF restent dans Finance. Les écritures de travaux, provisions, transferts, rapprochements et celles justifiées par un PDF signalé sont exclues.

L’outil `propose_finance_corrections` reçoit `arguments.exercises` sous la forme `[{id,start,end,version,posts:[{code,budgetCents}],expenses:[{id,accountCode,postCode}]}]`. Le résultat de l’outil porte `structuredContent.corrections`, une liste de `{exercise,expense,category,reason}`. `expense` reprend l’identifiant temporaire et `category` est le code du poste proposé. Il doit exister dans l’exercice et correspondre au préfixe du compte de dépense. Une correction modifie seulement le poste. [Format des résultats MCP](https://modelcontextprotocol.io/specification/2026-07-28/server/tools#structured-content)

Le jeton est lié à l’administrateur, aux corrections affichées et aux révisions des brouillons. Une configuration ou un exercice modifié impose un nouvel aperçu. La confirmation applique la sélection en une transaction et consomme le jeton. L’historique de Finance conserve les modifications validées.
