[Wiki de Copro Finance](README.md) › Publication et partage

# Publier les comptes et contrôler les partages

**Qui doit recevoir quoi ?** Choisissez la commande selon les destinataires. Chaque canal de diffusion a ses propres autorisations.

| Destinataires | Commande | Ce qui devient accessible |
|---|---|---|
| Copropriétaires connectés | **Exercices → Publier** | Indicateurs, bilan et éléments autorisés de la dernière publication |
| Syndic | [Transmettre au syndic](coordination.md#transmettre-et-suivre-une-réponse) | Question envoyée et PDF associés à cet échange |
| Personnes disposant du lien | **Actions → Partager** | Aperçu public validé du tableau et du bilan, sans compte |
| Assistant IA autorisé | [Droits par fonctionnalité](assistants.md) | Synthèses, indicateurs, PDF et créations selon les choix de l’administrateur |

## Préparer la publication

Avant de soumettre le dossier, le conseil et l’administrateur peuvent parcourir cette liste.

- [ ] Les dates, le périmètre et le statut du réalisé correspondent aux pièces.
- [ ] Les charges concordent avec le relevé. Les avoirs sont déduits, les travaux et provisions séparés, les montants manquants identifiés.
- [ ] Le budget de référence correspond au vote vérifié. Les lignes détaillées de la version sont complètes.
- [ ] Les réponses, points d’AG et fiches marquées pour publication ont été relus, y compris leurs champs libres.
- [ ] Chaque PDF autorisé a été vérifié en entier. Les renvois ouvrent la bonne **version** et la bonne **page**.
- [ ] Les propositions de l’assistant ont été examinées et les ajouts directs contrôlés.

Dans **Exercices**, l’administrateur choisit **Soumettre à validation**. Cette étape suspend les créations de l’assistant sur l’exercice. Si une correction est nécessaire, choisissez **Renvoyer en brouillon**. Après accord, contrôlez le récapitulatif puis confirmez **Publier**.

Vérifiez le résultat avec un profil de lecture autorisé. Ouvrez la **Vue d’ensemble**, le **Bilan PDF** et quelques liens vers les justificatifs. Le conseil retrouve cette version avec **Exporter → Bilan copropriétaires · dernière publication PDF**.

## Corriger un exercice publié

Dans **Exercices**, sélectionnez la publication et utilisez **Repasser en brouillon**. Les copropriétaires conservent la dernière version publiée pendant les corrections. Soumettez de nouveau le brouillon à validation puis publiez pour actualiser leur vue.

L’administrateur peut désigner des conseillers dans **Droits du conseil**. La première réouverture utilise cette autorisation pour toute la liste. Une publication ultérieure demande un nouveau choix. Le droit de publier reste réservé à l’administrateur.

## Bloquer une version de PDF

Si une information personnelle apparaît dans une pièce déjà accessible, ouvrez **Documents → Détails** sur un exercice non archivé. Le conseil ou l’administrateur peut sélectionner la version concernée puis **Bloquer la diffusion**. Vérifiez le titre, la version et les conséquences affichées avant de confirmer.

> **Cette restriction est définitive pour la version choisie.** Les liens du portail cessent de donner accès à cette version au syndic et aux copropriétaires, y compris depuis une publication existante. Les copies déjà téléchargées restent chez leurs destinataires. Le conseil conserve la pièce et les écritures.

Préparez ensuite une [copie collective](masques.md), vérifiez les références et les autorisations, puis republiez si nécessaire. Les anciens renvois ne basculent pas automatiquement vers le nouveau fichier.

## Partager le tableau des actions

**Administrateur**, ouvrez **Actions → Partager → Prévisualiser**. Cochez **Afficher tous les textes pour la relecture** pour vérifier les titres, descriptions et étiquettes de toutes les cartes hors corbeille, y compris celles que vos filtres internes cachent. Les visiteurs voient un extrait de deux lignes et peuvent ouvrir la carte pour lire la description complète. Les responsables, étapes, commentaires et PDF restent privés.

Dans le détail, les adresses commençant par `https://` ou `http://` peuvent s’ouvrir dans un nouvel onglet. Vérifiez leurs destinations avant le partage. Pour un code antérieur à la 1.5.15, ajoutez `allow-popups` dans l’attribut `sandbox` de l’iframe existante, à côté de `allow-scripts allow-same-origin`. Conservez l’adresse complète et le reste du code. Si le site bloque les onglets, utilisez **Copier le lien** ou copiez le texte sélectionné.

**Plein écran** agrandit la vue dans le navigateur sans quitter le site. **Échap** ou **Quitter le plein écran** rétablit le cadre. Le bouton apparaît si le navigateur et le site l’autorisent. Pour une intégration antérieure à la 1.5.16, ajoutez `allow="fullscreen"` à la balise `<iframe>` sur le site et conservez le `src`. Le partage reste le même.

Dans **Photos dans l’iframe**, cochez les images que les visiteurs pourront voir en ouvrant une carte. Aucune photo n’est sélectionnée par défaut. Vérifiez le résultat dans l’aperçu. Le lien simple et le bilan seul n’affichent aucune photo.

- **Lien simple.** Choisissez une durée de 1 heure, 24 heures, 7 jours ou 30 jours. Contrôlez les vues **Tableau** et **Bilan et KPI**. Le lien présente une version figée. Toute personne en possession du lien peut le transmettre.
- **Intégration sur un site.** Indiquez l’origine HTTPS exacte du site. Pour limiter l’affichage au bilan, choisissez cette vue et désactivez le changement de vue. Avec le suivi automatique, les modifications des contenus visibles peuvent être diffusées toutes les 30 secondes. [Configurer le cadre intégré](../utilisation.md#intégrer-le-tableau-sur-un-site-internet).
- **Fin du partage.** Utilisez **Partage actif → Arrêter le partage** et vérifiez l’ancienne adresse dans une fenêtre privée.

## Archiver un exercice

L’archivage est **définitif**. Il fige le dossier, retire sa publication aux copropriétaires et ferme les partages du tableau. Le conseil et l’administrateur peuvent encore le consulter. Vérifiez les sauvegardes et les actions à reporter avant de confirmer. [Consulter les options selon l’état de l’exercice](../utilisation.md#supprimer-ou-archiver-un-exercice).

[← Préparer l’AG](assemblee.md) · [Sommaire](README.md) · [Configurer un assistant IA →](assistants.md)
