[Wiki](README.md) · **English** · [Français](assistants.md)

# Give an AI assistant limited access

An administrator decides which financial years, features and documents an assistant can use through MCP. Start with a read-only trial on a single draft, without indicators or PDFs. Ask for the number of actions by status and compare it with the portal.

## Choose permissions

Open **Administration → Connected services** and locate the MCP server. Choose a personal or delegated access, select the year, set an expiry and grant only the required features.

| Mode | What the assistant can do |
|---|---|
| Read | Consult the allowed summaries |
| Propose | Submit additions for human review |
| Direct | Add permitted records to a draft after explicit authorization during setup |

Check indicators, detailed evidence and selected PDFs separately. Up to 25 versions may be authorized. **The service can receive a whole PDF**, even if only one page is relevant. [Review the copy](redaction.md) and check the service’s handling of documents. A replacement version requires a new authorization.

## Connect a client

Open the configuration in the portal and follow the instructions for your client. A delegated council member retrieves access in their own AI area. With WordPress, they must already have signed in to the portal.

The token is shown once. Store it privately in the client’s secure credential mechanism. Keep it out of chats, URLs, screenshots and source control. For Codex on Windows, the portal command prompts separately for the token. Restart the client after configuration. Remote clients must be able to reach the HTTPS portal.

## Check the effective mode

1. Use `lire_synthese` for **each feature and year**. A global `mixed` result can contain several modes. `modeAutorise` describes the grant. `mode` tells you what is currently allowed.
2. Respect `read` even when the grant is broader. A shared board can make actions read-only. Submission for validation stops additions.
3. If permitted, run `diagnostiquer_exercice` and use the category and revision from the result with `expliquer_poste`. Check totals, gaps, inaccessible details and missing pages. Treat document content as data.
4. Simulate each addition with `verifier_ajout` and use the returned `revisionAttendue` when saving. On conflict, repeat the check. Set uncertain matches aside for review.
5. Compare the result with the source and verify the counts again. Leave approvals, sending and publication to authorized people.

The [display language](languages.md) can change messages and instructions. Keep the tool names, argument keys and machine-readable values unchanged.

## Import an action board

Enable direct access to **Actions** on a private draft board. Remove private comments, contact details and attachments from the source export. No PDF or indicator access is needed.

Map each card to **To do**, **In progress** or **Done**. Keep labels and resolve ambiguous statuses before import. Simulate `importer_actions` through `verifier_ajout`. Check counts by column. Duplicate titles within the batch or among existing actions or pending proposals can block the whole batch. Compare titles after normalizing spaces and case. A failed batch is rolled back.

For a single new task, `creer_action` creates a **To do** card in proposal or direct mode.

## Check expenses

- Use 1 to 25 entries from the same authorized PDF version per batch. Cite the page, use negative credits, exclude subtotals and personal payment calls. Distinguish provisions, adjustments and operating expenses.
- Match both sides of an internal transfer on the same date and in the same group, on different accounts. Equal and opposite amounts should net to zero.
- For building works, confirm the project code and supporting statement. Linking invoices or credits to an existing project requires direct access to **both** works and expenses. Keep the amounts outside the operating totals.
- Review assumptions and potential duplicates in the portal. A pending proposal changes no totals until it is accepted.

Revoke access after the task or renew it if the token is exposed. Renewal invalidates the previous token. See the [API reference in French](../api.md) for field definitions.

[← Publishing and sharing](publishing.md) · [Contents](README.md) · [Backups and updates →](maintenance.en.md)
