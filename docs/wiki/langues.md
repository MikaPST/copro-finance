[Wiki](README.fr.md) · [English](languages.md) · **Français**

# Choisir sa langue et exporter un bilan

Copro Finance propose le **français, l’anglais, l’allemand, l’italien, le portugais et l’espagnol**. Le lien de langue en haut de ce guide change uniquement la documentation.

## Qui choisit la langue ?

| Où ? | Réglage | Qui peut le modifier ? |
|---|---|---|
| Première installation, ZIP ou Docker | Accepter la suggestion du navigateur ou choisir une autre langue dans l’assistant | La personne qui installe le portail |
| Connexion, tableaux publics et membres suivant le réglage commun | **Administration → Résidence → Langue du portail** | L’administrateur principal |
| Espace personnel, rapports et e-mails du portail | **Mon profil → Langue d’affichage** | Chaque membre, y compris avec WordPress |
| Réglages et alertes administratives de Connect | **Comptes → Profil → Langue** dans WordPress | Le titulaire du compte WordPress |

Après une mise à jour depuis la série 1.5, le portail garde le français jusqu’au changement du réglage commun. Si la langue du navigateur est inconnue, l’assistant propose le français. Connect utilise aussi le français si la langue WordPress ne figure pas dans la liste.

## Changer la langue commune

En tant qu’administrateur principal, ouvrez **Administration → Résidence → Langue du portail**. Choisissez la langue par défaut, puis cliquez sur **Enregistrer et recharger**. Vérifiez la page de connexion et un compte qui suit le réglage commun. Les membres qui ont déjà fait un choix personnel le conservent.

Sur une ancienne installation locale, le portail peut vous demander de confirmer le titulaire. Vérifiez votre numéro de compte puis exécutez sur le serveur la commande affichée sous **Langue du portail**. Avec WordPress, [confirmez le titulaire](acces.md#confirmer-avec-lhébergement) dans les accès WordPress.

## Changer uniquement sa langue

1. Ouvrez **Mon profil**, puis **Langue d’affichage**.
2. Choisissez la langue et enregistrez. Ce choix suit votre compte sur vos autres appareils.
3. Pour reprendre les prochains changements de la résidence, choisissez **Suivre la langue du portail**.

Vous pouvez ainsi consulter vos comptes en italien tout en gardant le tableau public en français et WordPress en anglais.

## Exporter dans une autre langue

Choisissez la langue dans votre profil **avant** de générer un nouveau fichier. Ouvrez l’exercice, contrôlez les dates et choisissez **Exporter**. Vérifiez le public concerné, en particulier pour un bilan destiné aux copropriétaires.

| Format | Points à vérifier |
|---|---|
| PDF | Titre du bilan, dates, présentation des euros et état de publication |
| CSV et XLSX | En-têtes traduits, signe des avoirs et valeurs numériques. Préservez les numéros de compte lors de la reprise du tableur. |
| ZIP et JSON | Le ZIP contient un tableau traduit. Les clés et les valeurs enregistrées dans le JSON restent stables pour les échanges de données. |

Revenez ensuite à votre langue habituelle si nécessaire. Le fichier téléchargé conserve sa présentation. Les noms, catégories, commentaires et PDF déposés restent tels quels. Les montants restent en euros. La reconnaissance des relevés est prévue pour les documents français.

## Hébergement et intégrations

Les commandes utilisent la langue du portail lorsqu’elle est disponible. Pour lancer un contrôle ponctuel en anglais sous Linux, exécutez cette commande depuis le dossier privé de l’application.

```sh
COPRO_FINANCE_LANG=en php bin/finance.php check
```

Les codes reconnus sont `fr`, `en`, `it`, `es`, `de` et `pt`. Conservez les options, les mots de confirmation et les [noms des outils MCP](assistants.md). Lors d’un transfert, gardez le dossier privé `.languages/` avec le stockage.

[← Installation](installer.md) · [Sommaire](README.fr.md) · [Accès et rôles →](acces.md)
