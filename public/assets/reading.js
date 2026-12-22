// Aide identique pour tous les profils. Aucun montant ni identifiant de lot.
export function readingGuide(){
 return `<p>Les montants concernent toute la résidence. Pour retrouver votre part, consultez le décompte de vos lots remis par le syndic.</p>
 <h3>Comment lire les chiffres ?</h3>
 <p><b>Le budget</b> est le montant prévu pour le fonctionnement courant. Le site retient le budget révisé s’il existe, puis le budget voté, puis le budget initial. Une proposition reste en discussion.</p>
 <p><b>Le réalisé</b> additionne les charges comptabilisées. Il peut inclure des estimations. La mention « partiel » indique que les comptes peuvent encore évoluer. Un tiret indique qu’un chiffre manque ou ne peut pas être calculé.</p>
 <p>Les cartes restent à la même place d’un exercice à l’autre. Si « Données non disponibles » apparaît dans la répartition des dépenses, choisissez « Budget » pour examiner les prévisions. Un montant nul s’affiche à 0,00 €.</p>
 <p>Lorsque l’assemblée adopte le budget initial tel quel, les deux cartes affichent le même montant. Il compte une seule fois. La mention « Sans objet » indique qu’une opération ne s’applique pas à cet exercice. Les références PDF donnent accès aux pages qui le confirment.</p>
 <p><b>L’écart</b> est la différence entre les dépenses et le budget ou entre les deux valeurs choisies. Un signe + indique une hausse. Un signe − indique une baisse.</p>
 <details><summary>Pourquoi ma régularisation est-elle différente ?</summary>
 <p>Les appels de fonds vous demandent de verser des provisions au fil de l’année. Le syndic répartit ensuite les charges selon les règles de chaque poste, appelées clés de répartition. Il compare le montant de vos lots aux provisions déjà appelées. Les travaux votés séparément suivent leur propre décompte.</p></details>
 <details><summary>Que montre l’électricité par mois ?</summary>
 <p>Les barres reprennent les dates comptables. Une facture peut couvrir plusieurs mois de consommation. Un montant négatif correspond à un crédit ou à une régularisation. Le tiret indique une absence d’écriture. Ouvrez un mois pour voir chaque montant et sa pièce.</p>
 <p>« Avant répartition » inclut les crédits du parking. « Net parking » tient compte de la part réaffectée aux garages individuels. « Toute la résidence » inclut les autres compteurs. Ces montants se recouvrent, il ne faut pas les additionner.</p></details>
 <details><summary>Comment comparer deux périodes ?</summary>
 <p>Utilisez les deux flèches en haut de la carte. Choisissez un exercice et, si vous le souhaitez, une période de comparaison. Validez avec « Appliquer ». Les autres cartes conservent leurs choix. Le bouton de réinitialisation de la carte la rattache à l’exercice affiché en haut de page.</p>
 <p>Vérifiez les dates et la version du budget. Deux exercices de durées différentes ne se comparent pas directement. Une hausse du budget ne suffit pas à conclure que les dépenses ont augmenté.</p>
 <p>Un taux qui passe de 80 % à 85 % gagne 5 points. Quand le montant de départ vaut zéro, seule la différence en euros peut être calculée.</p></details>
 <details><summary>Où vérifier un montant ?</summary>
 <p>Ouvrez les références PDF sous le chiffre puis choisissez la page. Pour le chauffage, ECS signifie eau chaude sanitaire. Pour les décisions votées, AG désigne l’assemblée générale et PV son procès-verbal.</p></details>`
}
