[Wiki](README.fr.md) · [English](documents.md) · **Français**

# Du premier relevé à la publication

**Pour le conseil et l’administration.** Préparez un brouillon, gardez les originaux à part et utilisez les versions collectives des pièces. Pour une facture liée à une écriture existante, passez directement au [rattachement d’un justificatif](#rattacher-un-justificatif).

[![Écran Documents avec le dépôt des fichiers et la bibliothèque de l’exercice](../captures/portail/documents.png)](../captures/portail/documents.png)

## Choisir le bon parcours

| Vous avez… | Où commencer ? | Résultat à vérifier |
|---|---|---|
| Un relevé détaillé ou un budget | **Documents → Choisir les fichiers** | Lignes, postes, signes, version et total |
| Un comparatif budgétaire de travaux | **Documents → Choisir les fichiers** | Justificatif du chantier. Les totaux restent hors du budget courant et ne créent aucune facture. |
| Une facture isolée ou un avoir | **Dépenses → Déposer une facture** ou **Importer** | Ticket nouveau ou facture rattachée |
| Un fichier déjà classé | **Documents → Détails → Analyser cette version** | Classement et données proposés |
| Plusieurs pièces utiles déjà présentes | **Compléter les indicateurs** | Liens et chiffres manquants du brouillon |
| Un CSV ou un XLSX | **Budgets** ou **Dépenses → Importer** avec un profil administrateur | Correspondance des colonnes et aperçu |

## Déposer et contrôler des PDF

Les indications d’import suivent [votre langue](langues.md). La reconnaissance des relevés vise les documents français. Ouvrir le portail en anglais ne traduit pas le PDF.

Pour un chantier, vérifiez le montant voté dans le procès-verbal. Reprenez les dépenses du relevé détaillé ou des factures. Si vous saisissez une facture, choisissez le chantier et le poste indiqué sur la pièce, par exemple **67100100 · Travaux** ou **67100000 · Honoraires sur travaux**. Si la dépense figure déjà dans le relevé importé, [rattachez la facture au ticket](#rattacher-un-justificatif).

1. Vérifiez l’exercice en haut de page. Déposez les fichiers dans **Documents**. Pour une facture photographiée, cadrez la pièce entière. Les photos JPG et PNG sont converties en PDF dans le navigateur.
2. Gardez l’onglet ouvert pendant la lecture du texte et la reconnaissance des scans. Sur les longs PDF, les pages sont traitées par lots de 25. Contrôlez les pages, même quand aucune alerte ne paraît.
3. Écartez les appels de fonds personnels et relevés individuels. Pour un document mêlant données privées et décisions collectives, [préparez une copie masquée](masques.md) avant de poursuivre.
4. Vérifiez le type de pièce et l’année concernée. La date d’édition du PDF, la date du vote et la date d’écriture peuvent différer. **PDF précédent** retrouve vos corrections. **Écarter ce PDF** retire le fichier de la sélection.
5. Pour un relevé, comparez le nombre de lignes, les montants négatifs et le total aux pages sources. Retirez les sous-totaux. Distinguez les travaux et les provisions. Un filtre réduit l’affichage, tandis que le contrôle porte sur l’ensemble du lot.
6. Ouvrez **Voir le résumé**. Vérifiez l’exercice de destination, les pièces, les totaux et l’effet annoncé. Utilisez **Corriger** si nécessaire. Choisissez **Intégrer en…** uniquement après cette relecture.

> **En cas d’interruption après confirmation**, consultez la bibliothèque et les tickets déjà enregistrés. Le portail intègre successivement chaque PDF avec ses fiches. Reprenez uniquement ce qui manque.

## Rattacher un justificatif

Dans **Dépenses**, filtrez les tickets portant la mention **Relevé seul**. Ouvrez **Rattacher la facture**, puis choisissez un PDF déjà classé ou déposez la facture collective. Contrôlez la référence et le montant. Si le syndic a ventilé une même facture sur plusieurs tickets, vérifiez que la somme correspond avant de confirmer la ventilation. Le rattachement conserve les montants des tickets.

Un **Document seul** conserve le fichier sans créer d’écriture. Pour ajouter des pages aux écritures existantes, utilisez **Documents → Détails → Compléter les références** si cette commande est proposée.

## Reprendre un tableau ou plusieurs exercices

Dans un import par tableur, utilisez une première ligne d’en-têtes, des dates `AAAA-MM-JJ` et des montants en euros. Depuis la 1.6.1, le lecteur CSV accepte aussi un premier champ entre guillemets après une marque d’encodage UTF-8. Relisez les correspondances et recalculez l’aperçu avant de confirmer. [Consulter les formats attendus](../utilisation.md#préparer-et-publier-un-exercice).

Pour une reprise annuelle préparée par l’exploitant, le [modèle d’import annuel](../import-annuel.md) rapproche les dépenses et le budget voté des totaux de contrôle et des PDF. Les montants des CSV sont en euros, les totaux de contrôle du fichier JSON en centimes.

## Après l’intégration

- Dans **Vue d’ensemble**, comparez les chiffres à votre relevé. Ouvrez plusieurs tickets et leurs pages, y compris au moins un avoir si le relevé en contient.
- Dans **Documents**, utilisez **Vérifier les votes et les dates** pour retrouver les décisions dans les procès-verbaux de la période ou d’un exercice voisin.
- Faites [relire les comptes](comptes.md), puis [préparez la publication](publier.md). Le dépôt laisse les nouvelles données dans le dossier interne.

[← Exercices](demarrer.md) · [Sommaire](README.fr.md) · [Confidentialité des PDF →](masques.md)
