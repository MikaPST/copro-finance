[Wiki](README.fr.md) · [English](ai-assistants.md) · **Français**

# Donner à un assistant des droits précis

Le **serveur MCP** permet à un assistant compatible de consulter le portail ou de préparer des ajouts à votre demande. Cette connexion est facultative. L’administrateur choisit les exercices, la durée et les droits de chaque personne. Le **connecteur MCP de reclassement** est un service distinct.

Les diagnostics et les indications de configuration existent dans les [six langues du portail](langues.md). Gardez les noms des outils, les clés JSON et les modes techniques tels que le serveur les renvoie.

## Premier essai sans montant ni PDF

1. Dans **Administration → Services connectés → Serveur MCP · Assistants IA**, choisissez **Connecter un assistant**. Pour un conseiller, choisissez **Autoriser un membre**.
2. Sélectionnez **24 heures** et un seul exercice fictif. Les autres durées proposées sont 7 et 30 jours.
3. Décochez **Lire les indicateurs (KPI) et les alertes**. Laissez **PDF autorisés** vide. Dans **Droits par fonctionnalité**, placez **Actions** en **Lecture seule** et gardez les autres rubriques sur **Désactivé**.
4. Confirmez l’accès, puis [reliez votre application](#relier-votre-application). Dans l’assistant connecté, essayez cette consigne.

> Liste les exercices autorisés. Pour le plus récent, donne le nombre d’actions par état et précise le mode disponible. Ne crée aucune fiche.

La synthèse compte les fiches courantes de l’exercice par état. Elle exclut les éléments supprimés et les propositions en attente. Elle ne contient ni noms, ni titres de fiches, ni commentaires, ni montants. Avec les six cartes de la démonstration, vous devriez retrouver deux actions à faire, deux en cours et deux terminées.

## Combiner plusieurs droits sur une clé

| Réglage par fonctionnalité | Effet pour cette rubrique |
|---|---|
| Désactivé | Aucun accès à sa synthèse ni à ses créations |
| Lecture seule | Nombre de fiches, répartition par état et mode disponible |
| Propositions à valider | Synthèse et demandes en attente d’une décision de l’administrateur |
| Écriture directe | Synthèse et ajout immédiat dans le brouillon, après accord explicite au paramétrage |

Dans l’exemple ci-dessous, le conseil dispose de **sept jours** pour consulter la synthèse des contrats, proposer des actions et créer directement des questions dans le brouillon. Une question créée reste interne jusqu’à ce qu’une personne habilitée la transmette au syndic.

[![Délégation de sept jours avec contrats en lecture, actions en proposition et questions en écriture directe, sans indicateur financier ni PDF](../captures/portail/mcp.png)](../captures/portail/mcp.png)

Les huit rubriques sont **Dépenses et avoirs**, **Budgets**, **Actions**, **Questions au syndic**, **Contrats**, **Travaux**, **Économies** et **Points d’AG**. Un outil désactivé pour la résidence reste indisponible.

### Trois autorisations à vérifier séparément

- **Indicateurs et alertes.** Le diagnostic peut afficher des montants globaux et des écarts par poste, même si les créations de dépenses sont désactivées. Les chiffres proviennent du dossier courant du conseil.
- **PDF autorisés.** Vous pouvez choisir jusqu’à 25 versions. L’assistant peut recevoir **tout le PDF sélectionné**, même lorsqu’une seule page sert de preuve. Vérifiez le contenu et les règles de traitement du service choisi avant d’accepter la transmission. Une version de remplacement demande un nouvel accord.
- **Expliquer les écarts facture par facture.** Avec les indicateurs et les PDF choisis, ce droit ajoute les dates, types, montants et renvois aux pages des écritures justifiées par ces versions. Les autres écritures restent dans les totaux. Revérifiez cette option si la sélection de PDF change.

## Relier votre application

Un accès personnel possède un seul jeton. Lors d’une délégation, le conseiller le récupère dans **Mon accès IA**. Avec WordPress, cette délégation demande Copro Finance Connect 1.2.2 ou ultérieur et une première connexion du conseiller au portail.

Ouvrez **Voir la configuration** pour retrouver l’adresse du serveur et les instructions de votre client. Le jeton s’affiche une seule fois à sa création. Conservez-le en privé et ne le collez jamais dans une conversation, une URL, une capture ou un dépôt.

- **Codex sur Windows** dispose d’un guide dans le portail. La commande proposée demande le jeton séparément. Relancez ensuite l’application.
- **Claude distant** doit pouvoir joindre le portail HTTPS depuis son propre service. Utilisez le champ sécurisé prévu pour le jeton.
- **Claude Code ou autre client HTTP** utilise l’adresse affichée et le transport Streamable HTTP. [Consulter les réglages de connexion](../installation.md#connecter-un-assistant-ia).

Dans **Préparer un exercice avec mon assistant**, choisissez la période et relisez la consigne proposée avant de la transmettre. Le portail ne lance aucun traitement périodique.

## Importer un tableau d’actions

Autorisez **Actions → Écriture directe** sur un brouillon dont le tableau est privé. Les KPI et PDF sont inutiles pour cette opération. Demandez explicitement une reprise à votre assistant avec une copie de l’export expurgée des coordonnées, des commentaires privés et des pièces jointes.

1. Vérifiez le nombre de cartes existantes avec `lire_synthese`. Comparez les titres avec les fiches des autres membres dans le portail.
2. Associez chaque carte à **À faire**, **En cours** ou **Terminé**. Si un statut est ambigu, précisez la correspondance. Les étiquettes restent sur les cartes. L’import ne crée aucune colonne.
3. Demandez la simulation de `importer_actions` via `verifier_ajout`. Vérifiez les effectifs par colonne. Un même titre, à la casse et aux espaces près, bloque le lot s’il figure deux fois dans le lot ou déjà dans vos actions ou propositions en attente.
4. Après l’import, comparez les effectifs dans **Actions**. En cas de conflit, recommencez la simulation. Une erreur annule tout le lot.

Pour une seule tâche nouvelle, `creer_action` reste disponible en mode proposition ou direct et crée une carte **À faire**.

## Rattacher des dépenses à un chantier

Avec les **indicateurs** et au moins la lecture des rubriques **Travaux** et **Dépenses et avoirs**, l’assistant peut comparer les dépenses de chaque chantier à son budget voté. Il reçoit un code par chantier, son état et ses montants. Les titres, décisions et coordonnées restent privés. Les pages de la fiche sont visibles uniquement avec le droit de détail et les PDF correspondants.

Pour rattacher des factures ou avoirs de travaux, il faut autoriser **l’écriture directe dans les deux rubriques** et sélectionner le relevé du brouillon. Une proposition de dépense courante ne permet pas de saisir des travaux.

1. Identifiez le chantier existant à l’aide des justificatifs. Si plusieurs chantiers correspondent, précisez lequel utiliser avant tout ajout.
2. Reprenez les lignes datées du relevé. Conservez les honoraires et la facture de travaux sur deux lignes si le relevé les distingue. Écartez les totaux du comparatif.
3. Vérifiez la simulation. Les charges courantes doivent rester inchangées. Après ajout, rapprochez le total du chantier du relevé et vérifiez que le montant voté est conservé.

## Vérifier une proposition de dépense

1. Sélectionnez un brouillon avec son PDF collectif contrôlé, autorisez les indicateurs et placez **Dépenses et avoirs** sur **Propositions à valider**.
2. Comparez les factures, avoirs, régularisations et provisions aux pages citées. Un lot contient de 1 à 25 lignes d’une même version de PDF. Les avoirs sont négatifs. Écartez les sous-totaux, les travaux et les appels individuels. Pour une régularisation ou une provision, vérifiez aussi le compte à huit chiffres hors travaux.
3. Demandez à l’assistant de simuler le lot avec `verifier_ajout`. Contrôlez les montants, les doublons et les ressemblances. Un doublon bloquant empêche l’ajout de tout le lot. Pour proposer ou ajouter une régularisation ou une provision, l’assistant doit reprendre la révision de la simulation. Si le brouillon change, recommencez la vérification.
4. Après proposition, l’administrateur ouvre **Propositions à valider → Examiner**. Relisez les pages et les montants, choisissez **Accepter le lot** ou **Refuser la proposition**, puis **Confirmer ma décision**. Les droits, les pièces et le brouillon sont contrôlés de nouveau.
5. Pour une proposition acceptée, contrôlez les tickets et les nouveaux totaux. En mode direct, ce contrôle intervient dès l’enregistrement.

**Exemple de contrôle.** Un relevé porte « Prov. électricité » pour 120 € dans les charges estimées et un appel de fonds collectif de 300 €. La première ligne est une **Régularisation** de nature **Charge estimée**. La seconde est une **Provision**. La simulation totalise 420 €, dont **120 € de charges** et **300 € de provisions**. Lisez la rubrique du relevé avant de classer une mention « Prov. ».

Si le relevé réaffecte aussi 24 € du parking aux garages, conservez ensemble les deux régularisations de nature **Ventilation interne**. Vérifiez le même groupe, la même date et les deux comptes distincts. Les lignes de −24 € et +24 € forment une seule paire et laissent les totaux inchangés. [Voir les champs et les signes attendus](../api.md#ajouter-des-dépenses-ou-des-budgets).

Un exercice publié ou en validation reste en lecture seule. Des comptes approuvés bloquent aussi les ajouts de dépenses, budgets et travaux. Un partage actif du tableau bloque les créations d’actions. L’assistant ne peut ni modifier une fiche existante, ni envoyer une question, ni approuver les comptes, ni publier.

## Remplacer ou révoquer

**Révoquer** coupe l’accès. **Remplacer l’accès** invalide le jeton précédent. Ces deux opérations suppriment les propositions encore en attente. En cas de perte ou de divulgation, révoquez l’accès sans délai. Un conseiller peut remplacer sa clé sans augmenter ses droits ni prolonger leur durée.

## Repères pour les intégrateurs

Le champ `featureModes` contient les droits explicites. Voici un extrait des paramètres de `mcpReadIssue` correspondant à l’exemple mixte, sans identifiant ni secret.

```json
{
  "kpi": false,
  "documents": [],
  "featureModes": {
    "contract": "read",
    "action": "propose",
    "question": "direct"
  },
  "confirmDirect": true
}
```

Une rubrique absente est désactivée. Ne combinez pas `featureModes` avec les anciens champs `mode` ou `creations`. Toute valeur `direct` exige `confirmDirect` à vrai. Si `kpi` est omis avec ce nouveau schéma, les indicateurs sont désactivés.

Une réponse globale `mixed` signale plusieurs niveaux. Consultez `lire_synthese` pour chaque exercice et chaque fonctionnalité. Pour les actions de la capture, les arguments sont `{"exercice":"2040-2041","fonctionnalite":"action"}`. Le champ `modeAutorise` donne le droit accordé et `mode` le droit utilisable à cet instant. Si le conseil partage le tableau, `mode` passe à `read` tant que ce partage est actif.

Les anciennes clés conservent leurs droits sans bénéficier automatiquement des synthèses. [Paramètres et outils du serveur MCP](../api.md#serveur-mcp-pour-les-assistants-ia).

[← Publication et partage](publier.md) · [Sommaire](README.fr.md) · [Sauvegardes et mises à jour →](maintenance.md)
