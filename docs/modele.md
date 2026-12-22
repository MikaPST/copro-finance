# Modèle de données et états

```mermaid
erDiagram
  exercises ||--o{ records : contient
  exercises ||--o{ fields : surcharge
  fields ||--o{ history : revisions
  exercises ||--o{ publications : fige
  exercises ||--o{ events : trace
  exercises ||--o{ imports : integre
  exercises ||--o{ syndic_exchanges : contient
  syndic_exchanges ||--o{ syndic_answers : conserve
  syndic_exchanges ||--o{ syndic_documents : partage
  syndic_answers ||--o{ syndic_uploads : recoit
  records ||--o{ records : rattache
  records ||--o{ files : versions
  records ||--o{ notifications : rappelle
```

| Agrégat | Clé et sens |
|---|---|
| schema_migrations | version unique du schéma, horodatage UTC |
| syndic_exchanges | exercice et question d’origine, identifiant opaque renouvelé à la réouverture après retrait, texte transmis, réponse, révision, date et état |
| syndic_answers | historique privé des textes de question et de réponse par exercice, question et révision |
| syndic_documents | références PDF explicitement transmises au syndic. Chaque identifiant opaque associe une version, une page et un échange |
| syndic_uploads | PDF reçus en réponse. La pièce reste attachée à la révision de la réponse dans l’historique privé du Conseil |
| exercises | id stable, libellé et dates ISO, état, révision, référence initiale sans mutation, périmètre de comparaison |
| fields / history | tables d’origine conservées telles quelles. Valeur JSON typée et révision par exercice et champ. Auteur WP et date UTC dans history |
| records | exercice, type, id stable, révision, contenu JSON validé par type, auteur, date. Les postes et fournisseurs sont identifiés par libellé dans l'exercice. Liens vers objets du même exercice |
| publications | instantané filtré, révision, auteur et date. La dernière version publiée reste visible pendant les retouches |
| files | version PDF privée, id opaque, empreinte, exercice et document. Partage explicite pour la version publiée seulement |
| events | opération, cible, avant/après métier, révision, auteur et horodatage. Nom et statut capturés lors de l’écriture authentifiée. Restauration par nouvelle écriture |
| imports | empreinte, correspondance et jeu de changements associés. Annulation conditionnelle |
| notifications | compte destinataire, cible, échéance et clé de déduplication |
| preferences | identifiant du compte, rappels internes et consentement au courriel |
| portal_modules | Réglage global des fonctionnalités désactivées, révision, date de modification et auteur. Par défaut toutes les fonctionnalités sont actives. |
| audit | action, cible, révision, résultat, identifiant du compte, nom et statut à l’instant de l’action, date UTC. Rétention de trois ans |

Les échanges passent de `open` à `answered`, puis à `closed` ou de nouveau à `open` pour un complément. Le conseil peut retirer l’accès à tout moment. L’état `withdrawn` permet une nouvelle transmission. La suppression d’un brouillon efface ses échanges et son historique de réponses. La trace d’audit des actions est conservée.

Les rapprochements de versions sont explicites. Les clés `revisionVote` et `revisionProposal` attestent le dernier vote et la proposition correspondante à partir du budget révisé. Les clés `voteInitial` et `voteProposal` indiquent qu’une série votée correspond aussi au budget initial et au projet présenté. Chaque preuve porte sur la ventilation source, son empreinte et les pages justificatives. Dans `totals.aliases`, chaque colonne attestée pointe sur la colonne de saisie d’origine. Les valeurs d’une série réellement saisie restent prioritaires.

Un brouillon peut être soumis à validation ou archivé. La validation conduit à la publication ou au retour en brouillon. Une retouche d’un exercice publié crée un nouveau brouillon protégé par sa publication antérieure. Une archive est figée et interne.

La suppression d’un brouillon jamais publié conserve l’audit. Les enregistrements associés disparaissent dans une transaction. Le nettoyage des fichiers intervient après validation de cette transaction. Une nouvelle création avec le même identifiant démarre au-delà de la dernière révision supprimée inscrite dans l’audit.

Les éléments facultatifs de `initial.evidence` rattachent les constats à des versions et pages précises des documents. `initialVote` inclut une empreinte de la liste triée des postes et montants initiaux. Un poste changé ou non partagé invalide la correspondance. Les deux colonnes exposent alors uniquement les versions restantes. Les données explicites priment sur les mentions `noRevision`, `proposalOptions` et `noWorks`. Les montants correspondants restent absents tant qu’aucun montant n’est saisi.

Les montants des lignes sont en centimes signés. Budget identifié par version et poste, dépense par référence et fournisseur, avoir signé. Les dépenses de travaux sont liées au chantier et exclues des charges courantes. Une question porte une priorité, un constat, une hypothèse et une source. Ses trois champs collaboratifs restent dans fields. Les commentaires et les notes sont internes. Les décisions préparatoires d'AG ne valent pas vote. Le profil provient du compte local ou de Copro Finance Connect. Les mots de passe WordPress restent sur le site WordPress.

## Types dans records

Les preuves `proposalVote` et `proposalInitial` relient un projet déposé avant son adoption à la ventilation votée. La ventilation ne figure qu’une fois dans les écritures. `accountsApproval` associe les pages de la résolution et du résultat au statut approuvé. Les indicateurs ignorent cette preuve dès qu’une dépense remet ce statut en attente.

Les trois constats `noRevision`, `proposalOptions` et `noWorks` conservent uniquement des références de documents et de pages. Un montant réellement renseigné reste prioritaire.

| Type | Particularités |
|---|---|
| budget, expense | category et amount. version ou couple supplier et reference. Le rapprochement est manuel. Le lien work isole les travaux |
| document | title, category, version, file vers files.id et share pour la prochaine publication |
| question, check | constats et questions, ou exigence de pièce avec statut et éventuel document |
| meeting, action, comment | agenda et compte rendu, tâche affectée, commentaire sur une question ou une action |
| contract, price | dates de contrat, préavis et échéance, lignes de tarifs datées rattachées au contrat |
| work, quote | décision, budget éventuellement voté, devis retenus liés au chantier |
| saving, assembly | méthode et période d’économie, ou proposition et décision préparatoire |

Les références multiples conservent document, page PDF et file. Les relations polymorphes sont vérifiées dans Records::validate à l’intérieur de la transaction. La liste à jour des champs et types est portée par Records::schema. La migration 003 ajoute actual_status sur exercises et révoque le statut approuvé lors de chaque changement d’une dépense. Les listes d’origine sont conservées dans exercises.initial. Les déclinaisons en lignes ne changent pas les positions historiques.
