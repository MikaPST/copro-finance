[Wiki](README.fr.md) · [English](faq.md) · **Français**

# Questions fréquentes

[Connexion](#connexion) · [Documents](#documents) · [Chiffres](#chiffres) · [Partage](#partage) · [Assistant IA](#assistant-ia) · [Maintenance](#maintenance)

## Langues et versions

### WordPress est en anglais et le portail en français. Où changer la langue ?

Ouvrez **Mon profil → Langue d’affichage** dans le portail, puis générez à nouveau les exports souhaités. Connect suit la langue choisie dans WordPress. L’administrateur principal peut aussi [changer la langue commune](langues.md).

### Les versions de Connect et de Copro Finance doivent-elles être identiques ?

Non. Le portail et l’extension ont des versions indépendantes. [Consultez les deux numéros et les emplacements de mise à jour](maintenance.md#versions-du-portail-et-de-connect).

## Connexion

### Je ne vois aucun exercice. Où sont les comptes ?

Vérifiez votre profil. Un copropriétaire voit les publications accessibles. Demandez à l’administrateur si une période a été publiée ou archivée. Le syndic dispose d’une boîte dédiée aux échanges transmis. Pour un portail neuf, [créez le premier exercice](demarrer.md) avec un profil administrateur.

### WordPress me reconnaît mais le portail refuse la connexion. Que vérifier ?

Demandez à l’administrateur de vérifier votre profil effectif, les exclusions et les rôles incompatibles. Après une réouverture des inscriptions, la règle **Abonné** doit être réexaminée. Si toute la résidence est bloquée, consultez la [procédure de réparation de la liaison](../installation.md#rétablir-laccès-après-une-interruption-wordpress).

### Ma session expire pendant la saisie. Comment éviter de perdre mon travail ?

Gardez l’onglet ouvert. Reconnectez-vous avec le même compte dans un autre onglet et revenez à la saisie. En cas de conflit, comparez les deux versions avant de choisir. Pour une copie collective, attendez **Relecture enregistrée** avant de quitter. [Retrouver les étapes de reprise](masques.md#reprendre-une-relecture).

## Documents

### Mon PDF est classé mais les indicateurs restent identiques. Pourquoi ?

Ouvrez **Documents → Détails**. Un **Document seul** n’ajoute aucune ligne comptable. Choisissez **Analyser cette version** ou **Compléter les indicateurs** et vérifiez le résumé avant confirmation. [Revoir les effets de chaque type de pièce](import-et-publication.md).

### Une facture apparaît déjà sur le relevé. Faut-il la saisir de nouveau ?

Recherchez le ticket dans **Dépenses** puis choisissez **Rattacher la facture**. Comparez montant, fournisseur, référence et ventilation. [Ajouter le PDF sans doubler la charge](import-et-publication.md#rattacher-un-justificatif).

### Une alerte de masquage semble injustifiée. Puis-je continuer ?

Agrandissez toute la page. Pour une alerte révisable, utilisez **Faux positif** après vérification. Pour un masquage requis, couvrez la zone ou excluez la page. En cas d’incertitude, demandez un extrait collectif. [Relire une page](masques.md#masquer-et-vérifier).

## Chiffres

### Un tiret signifie-t-il zéro ?

Un tiret indique une valeur absente ou sans objet. Un zéro est un montant renseigné. Vérifiez les [versions du budget](comptes.md#identifier-le-budget-de-référence) et la présence d’écritures. Une base nulle ne permet pas de calculer un pourcentage.

### Le budget est respecté mais certains postes sont en dépassement. Est-ce possible ?

Oui. Les postes sous le budget peuvent compenser les dépassements des autres. Comparez aussi les périodes, les filtres et les avoirs. [Expliquer l’écart](comptes.md#expliquer-un-écart).

## Partage

### Pourquoi une modification reste-t-elle invisible aux copropriétaires ?

Les corrections internes deviennent visibles après une nouvelle publication. Chaque pièce possède sa propre autorisation de diffusion. Pour une donnée privée exposée par erreur, [bloquez la diffusion de la version concernée](publier.md#bloquer-une-version-de-pdf).

### Le syndic ne retrouve pas la question. Que vérifier ?

**Enregistrer** conserve la question dans le dossier du conseil. Vérifiez l’exercice et l’envoi dans **Échanges syndic**. Un retrait d’accès ou un archivage ferme la consultation. [Suivre une transmission](coordination.md#transmettre-et-suivre-une-réponse).

### Le tableau partagé ne suit pas les changements. Pourquoi ?

Le lien simple affiche une version figée. Pour un cadre intégré, contrôlez l’adresse HTTPS autorisée et l’option d’actualisation automatique. Vérifiez aussi les permissions du cadre si les liens ou le plein écran sont indisponibles. [Comparer les modes de partage](publier.md#partager-le-tableau-des-actions).

## Assistant IA

### L’assistant sait compter les actions mais ne peut pas les créer. Que vérifier ?

Contrôlez le droit **Actions**, l’état du brouillon et les partages actifs du tableau. Pour une dépense ou un budget, vérifiez également les indicateurs, l’autorisation du PDF de cet exercice et le statut du réalisé. [Comprendre les droits par fonctionnalité](assistants.md#combiner-plusieurs-droits-sur-une-clé).

### Une proposition a été envoyée mais le montant n’a pas changé. Pourquoi ?

Vérifiez si l’assistant a seulement simulé l’ajout ou déposé une proposition. Dans le second cas, un administrateur doit [examiner le lot](assistants.md#vérifier-une-proposition-de-dépense). Le remplacement ou la révocation de la clé supprime les demandes encore en attente.

## Maintenance

### Un exercice est absent de l’aperçu de restauration. Que faire ?

Vérifiez la sélection d’origine et la liste des exercices déjà présents sur la destination. L’import en brouillon exclut les périodes existantes. Pour tester une restauration complète, choisissez une [installation isolée](maintenance.md#tester-la-reprise-du-portail).

### Comment signaler une anomalie ?

Indiquez les versions, le parcours, le résultat attendu et le résultat observé sur des données fictives. Écartez les noms, pièces, adresses privées, jetons et journaux bruts. Consultez le [guide de contribution](../../CONTRIBUTING.md) et, en cas de problème de sécurité, la [procédure de signalement](../../SECURITY.md).

[Consulter le guide complet](../utilisation.md)

[← Sauvegardes et mises à jour](maintenance.md) · [Sommaire](README.fr.md)
