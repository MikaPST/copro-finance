# Copro Finance · crédits et licences

Le code original du portail Copro Finance est distribué sous **GNU Affero General Public License, version 3 uniquement** (`AGPL-3.0-only`). Le [texte complet](LICENSE) figure à la racine.

L’extension WordPress **Copro Finance Connect** est distribuée séparément sous **GNU General Public License, version 2 ou ultérieure** (`GPL-2.0-or-later`). Son [texte de licence](wordpress-integration/copro-finance-connect/LICENSE.txt) accompagne aussi le ZIP du connecteur.

## Composants fournis avec le portail

| Composant | Usage | Licence et attribution |
|---|---|---|
| [PHPMailer 7.5.0](https://github.com/PHPMailer/PHPMailer/tree/v7.5.0) | Envoi SMTP, classes PHPMailer, SMTP et Exception | [GNU LGPL 2.1](app/ThirdParty/PHPMailer/LICENSE.txt) · Marcus Bointon et les contributeurs de PHPMailer |
| Mozilla PDF.js | Affichage et extraction de texte | [Apache 2.0](public/assets/recognition/LICENSE-pdfjs.txt) |
| [@noble/hashes 2.5.1](https://www.npmjs.com/package/@noble/hashes/v/2.5.1) | Empreintes et dérivation de clé des relectures en l’absence de Web Crypto | [MIT](public/assets/noble/hashes-2.5.1/LICENSE.txt) |
| [@noble/ciphers 2.5.0](https://www.npmjs.com/package/@noble/ciphers/v/2.5.0) | Chiffrement AES-GCM des relectures en l’absence de Web Crypto | [MIT](public/assets/noble/ciphers-2.5.0/LICENSE.txt) |
| OpenJPEG et son intégration à PDF.js | Décodage des images JPEG 2000 | [OpenJPEG](public/assets/recognition/LICENSE-openjpeg.txt) · [Intégration](public/assets/recognition/LICENSE-pdfjs-openjpeg.txt) |
| Tesseract.js et son moteur | Reconnaissance des scans | [Apache 2.0](public/assets/recognition/LICENSE-tesseract.txt) · [Moteur](public/assets/recognition/LICENSE-core.txt) |
| Modèle français tessdata_fast | Lecture du texte en français | [Origine, versions, notices et empreinte](public/assets/recognition/NOTICE.txt) |
| Inter et Manrope | Typographie | SIL Open Font License · [Inter](public/assets/fonts/LICENSE-inter.txt) · [Manrope](public/assets/fonts/LICENSE-manrope.txt) |

Les [avis de Tesseract.js](public/assets/recognition/tesseract.min.js.LICENSE.txt) et de [son processus de lecture](public/assets/recognition/worker.min.js.LICENSE.txt) accompagnent les fichiers distribués. Les composants tiers conservent leurs licences respectives.

Les captures du guide montrent une résidence fictive. Pour votre propre déploiement, conservez les avis de licence et les sources correspondant exactement à la version distribuée. Si vous modifiez le portail, prévoyez un moyen visible pour les utilisateurs à distance d’obtenir le code source correspondant, conformément à l’article 13 de la licence.
