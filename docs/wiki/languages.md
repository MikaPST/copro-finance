[Wiki](README.md) · **English** · [Français](langues.md)

# Choose a language and export a report

Copro Finance supports **English, French, German, Italian, Portuguese and Spanish**. The language switch at the top of this guide changes the documentation only.

## Who chooses the language?

| Where | Setting | Who can change it? |
|---|---|---|
| First installation, ZIP or Docker | Choose the language suggested by the browser or select another one in the wizard | The installer |
| Sign-in page, public boards and members following the default | **Administration → Residence → Portal language** | The primary administrator |
| Your portal, reports and portal emails | **My profile → Display language** | Each member, including WordPress users |
| Connect settings and administrator alerts | **Users → Profile → Language** in WordPress | The WordPress account holder |

When upgrading from 1.5, the portal keeps French until the primary administrator changes the default. If the wizard cannot match a supported browser language, it suggests French. Connect also falls back to French for an unsupported WordPress language.

## Change the default for the residence

Open **Administration → Residence → Portal language** as primary administrator. Choose the default language, save and reload. Check the sign-in page and a member account that follows the default. Members with a personal choice keep it.

On an older local installation, the portal may ask you to confirm who holds this role. Verify your account number and follow the command displayed under **Portal language** on the server. On a WordPress installation, [confirm the primary administrator](access.md#confirm-with-the-host) in WordPress access.

## Change only your own language

1. Open **My profile** and find **Display language**.
2. Select your preferred language and save. The choice follows your account across devices.
3. To follow future changes to the common language, choose **Use the portal language**.

For example, you can work in Italian while the public board stays in French and your WordPress administration stays in English.

## Export in another language

Choose the language in your profile **before** creating a new file. Open the financial year, check the date range and select **Export**. Choose the correct audience, especially when exporting a PDF for co-owners.

| Output | What to check |
|---|---|
| PDF | Report title, dates, currency formatting and publication status |
| CSV and XLSX | Translated headings, credit signs and numeric amounts. Preserve account codes when importing a spreadsheet. |
| ZIP and JSON | The ZIP includes a translated table. JSON keys and stored values stay stable for data exchange. |

You can return to your usual language after downloading. The saved file keeps its original wording. Names, categories, comments and uploaded PDFs stay as entered. Amounts remain in euros. Statement recognition is designed for French documents.

## Hosting and integrations

Command-line tools use the portal language when available. To run one check in English from the private application directory on Linux, use the following command.

```sh
COPRO_FINANCE_LANG=en php bin/finance.php check
```

The supported codes are `fr`, `en`, `it`, `es`, `de` and `pt`. Keep command options, confirmation words and [MCP tool names](ai-assistants.md) unchanged. Preserve the private `.languages/` folder when moving storage.

[← Installation](installation.md) · [Contents](README.md) · [Accounts and access →](access.md)
