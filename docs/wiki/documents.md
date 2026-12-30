[Wiki](README.md) · **English** · [Français](import-et-publication.md)

# Import documents and match invoices

**For council members and administrators.** Start in the correct draft year. Keep signed originals separately and use copies suitable for the intended audience. If an expense is already recorded, go to [attach evidence](#attach-evidence).

[![Documents showing the upload area and library for the selected year](../captures/portail/documents-en.png)](../captures/portail/documents-en.png)

## Choose the right starting point

| Source | Where to start | Check before confirming |
|---|---|---|
| Detailed statement or budget | **Documents** | Account codes, signs, versions and totals |
| Budget comparison for building works | **Documents** | Keep as evidence for the project. Its totals must stay outside operating expenses. |
| Invoice or credit note | **Expenses** | Match an existing entry or create one if missing |
| PDF already in the library | **Documents → Details** | Analyze the right version |
| CSV or XLSX | **Budgets** or **Expenses**, as administrator | Map columns and check the preview |

## Review a batch

1. Confirm the year and upload the documents. Capture the whole page when photographing an invoice. The browser converts JPG and PNG images to PDF.
2. Keep the tab open during text extraction and scan recognition. Long PDFs are processed in batches of 25 pages. Recognition targets French statements, regardless of the [interface language](languages.md).
3. Remove individual statements and personal payment calls. For mixed documents, [create a redacted copy](redaction.md). Review every page even if no alert appears.
4. Check the document type and the accounting period. The file date, vote date and entry date can differ. Return to a previous PDF to correct it or remove a document from the batch.
5. Compare line counts, credits and totals with the statement. Exclude subtotals. Keep provisions and building works separate. Filters narrow the display while the checks cover the batch.
6. Review the summary, destination and projected totals. Confirm only after the figures match. If interrupted, check which items were saved before trying again.

## Attach evidence

Find the relevant ticket by supplier, amount, reference and date. Compare the [expense details](finances.md#find-an-expense) with the invoice. Link the right document version and physical PDF page to that entry. A statement line and its invoice normally document the same expense.

For works, verify the vote in the minutes. Select the corresponding project and use the exact account on the invoice or statement, such as **67100100** for works or **67100000** for related fees. Use the detailed statement or invoices to record the expenses. Keep the comparison table for checking the overall total.

## Import a spreadsheet

Provide a header row, dates in `YYYY-MM-DD` format and amounts in euros. Check the first heading of a CSV saved in UTF-8, especially if it is quoted. Match columns and recalculate the preview before confirming. For an operator-led [annual import in French](../import-annuel.md), CSV amounts are in euros and JSON control totals are in cents.

After import, check for missing links, duplicate tickets and totals by category. The new data stays internal until [publication](publishing.md).

[← Financial years](getting-started.md) · [Contents](README.md) · [PDF redaction →](redaction.md)
