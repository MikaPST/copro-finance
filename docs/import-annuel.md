# Importer un nouvel exercice

Le parcours local importe les écritures collectives et les lignes du **budget voté**. Le modèle V1 utilise deux tables CSV préparées à partir de l’export du syndic et des PDF justificatifs. La transcription des PDF en lignes de dépenses reste une étape de préparation.

## Préparer le dossier du lot

Copier les exemples de `templates/import-annuel/` dans un dossier de travail privé. Remplacer les exemples fictifs par les données du nouvel exercice. Copier à sa racine les PDF collectifs contrôlés qui correspondent aux noms indiqués dans `exercice.json`. Écarter les appels individuels et les décomptes de lots. Le champ `audience` atteste le classement fait par la personne qui prépare le lot.

- `exercice.json` indique les dates exactes, le périmètre, le statut complet ou partiel du lot, les PDF attendus et les deux totaux de contrôle, en centimes. Reprendre les totaux des états d’origine qui couvrent les lignes transcrites.
- `depenses.csv` et `budget-vote.csv` utilisent UTF-8 et le séparateur point-virgule. Les dates suivent le format AAAA-MM-JJ. Les montants des CSV sont en euros, avec au plus deux décimales. Le JSON généré les stocke en centimes signés.
- Chaque ligne renvoie à une ou plusieurs pages physiques. `D01:2|D02:1` désigne la page 2 de D01 et la page 1 de D02. L’identifiant du PDF et celui de sa version sont enregistrés lors de l’import.
- Pour une ventilation interne, donner le même `transferGroup` à toutes les écritures de la paire. La régularisation créditrice du parking porte `garageShare=oui`. Un transfert incomplet ou déséquilibré est rejeté. Une dépense de travaux doit pointer vers l’identifiant `work` d’un chantier déjà créé dans le brouillon.
- Le lot partiel se rapproche lui aussi de ses propres totaux de contrôle. Les données absentes restent indisponibles. L’état du réalisé devient **Partiel** ou **À vérifier**. Un budget voté n’écrase jamais un budget révisé. Cette version ne crée aucune ligne initiale, révisée ou proposée.

Le [schéma JSON du lot](../templates/import-annuel/lot.schema.json) décrit le contrat produit par le script. `lot.json` contient les lignes normalisées, les empreintes des fichiers et le nombre de pages vérifié. Il reste dans le dossier privé.

## Prévisualiser puis appliquer

Le script utilise Python 3.11 ou supérieur, `pypdf` et PHP CLI avec PDO SQLite, fileinfo et mbstring. Installer `pypdf` dans l’interpréteur Python choisi avec `python -m pip install pypdf` si nécessaire. Utiliser `--php` si PHP ne figure pas dans le PATH. `--storage` est le dossier privé d’une base locale initialisée. `--actor` est l’identifiant WordPress de l’auteur enregistré dans le journal. Ce parcours CLI s’exécute sous le compte local autorisé à administrer cette base.

```sh
python bin/import_annuel.py preview '/chemin/lot-exemple' --storage '/chemin/base-exemple' --actor 7
```

Adaptez les deux chemins à votre hébergement. Le dossier du lot et celui de la base doivent rester hors du répertoire web.

Le script affiche les erreurs bloquantes dans la console. Quand les contrôles passent, ouvrir `apercu.html` depuis le dossier du lot. Vérifier les lignes, les totaux, les effets prévus sur les KPI et les PDF. Le navigateur doit prendre en charge les liens de page PDF. Reprendre le code de confirmation affiché dans l’aperçu.

```sh
python bin/import_annuel.py apply '/chemin/lot-exemple' --storage '/chemin/base-exemple' --actor 7 --token CODE_DE_L_APERCU
```

Si un CSV, un PDF ou le brouillon change, refaire l’aperçu. Le même lot appliqué deux fois renvoie son identifiant sans créer de doublon. Une facture ventilée avec des couples fournisseur et référence identiques est bloquée par le contrôle des doublons. Affecter à chaque écriture un identifiant comptable distinct fourni par le syndic ou corriger les références avant de relancer.

L’application crée le brouillon s’il est absent, ou complète un brouillon dont les dates et le périmètre correspondent. Les pièces nouvelles et les lignes sont importées avec le partage désactivé. L’administrateur suit ensuite le parcours habituel de relecture et de publication depuis **Exercices**.

L’annulation du lot dans **Administration** retire les lignes de dépenses et de budget qui n’ont pas été modifiées depuis l’import. Les PDF déposés et le brouillon restent disponibles pour la suite du travail.
