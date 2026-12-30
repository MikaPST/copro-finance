[Wiki](README.md) · **English** · [Français](publier.md)

# Publish accounts and control sharing

| Audience | What to use | What they can see |
|---|---|---|
| Signed-in co-owners | **Financial years → Publish** | Latest published figures, report and permitted items |
| Property manager | [Send a question](council.md#send-and-follow-up) | Sent question and associated PDFs |
| Anyone with a link | **Actions → Share** | Approved public board or summary |
| Authorized AI assistant | [Feature permissions](ai-assistants.md) | Only the capabilities granted by the administrator |

## Before publishing

- [ ] Check the period, scope and completeness of the accounts.
- [ ] Reconcile expenses, credits and the detailed statement. Separate building works and provisions.
- [ ] Verify the budget decision and complete the breakdown of the reference version.
- [ ] Review replies, meeting items, free text and everything marked for publication.
- [ ] Check every permitted PDF in full, including the version and page opened by each link.
- [ ] Review pending proposals and any direct additions by an assistant.

The administrator submits the year for validation. This suspends additions by an assistant. Return the year to draft if corrections are required. After approval, check the summary and confirm publication.

Sign in with an authorized read-only account. Check **Overview**, the published PDF and several supporting documents. When distributing the report, use the latest published co-owner PDF.

## Correct a published year

Reopen the year as a draft. Co-owners keep seeing the last publication while you work. Submit it again and publish the corrected version.

An administrator can authorize selected council members to reopen a year. The first reopening uses that authorization for the whole list. Renew the selection after a later publication. Only an administrator can publish.

## Block a PDF version

If a document exposes personal information, open **Documents → Details** on a year that has not been archived. A council member or administrator can block distribution of the affected version. Verify the title, version and impact.

**Blocking is permanent for that version.** Portal links stop granting access to co-owners and the property manager, even from an existing publication. Previously downloaded files remain with recipients. Council members retain the document and its entries.

Make a [new redacted copy](redaction.md), update the references and check permissions. Republish if required. Existing references do not automatically move to the replacement.

## Share the action board

As administrator, open **Actions → Share** and preview all text. Review titles, labels and full descriptions of every card outside the trash, including those hidden by internal filters. Visitors can open a card to read beyond its two-line preview. Assignees, steps, comments and PDFs stay private.

| Sharing method | Updates | Photos |
|---|---|---|
| Direct link | Snapshot valid for 1 hour, 24 hours, 7 days or 30 days. Anyone with the link can forward it. | None |
| Website iframe | Enter the exact HTTPS origin of the host site. With automatic tracking, visible changes can appear every 30 seconds. | Only photos explicitly selected for cards. None by default. |

Check **Board** and **Summary and KPIs**. For a summary-only embed, choose that view and disable switching. The summary contains no photos. Review every external link before sharing.

### Update an older iframe

Keep the complete `src` unchanged. To open HTTP and HTTPS links in new tabs, add `allow-popups` alongside `allow-scripts allow-same-origin` in the `sandbox` attribute on code generated before 1.5.15. If new tabs are blocked, use the copy link option.

For embeds from before 1.5.16, add `allow="fullscreen"` to the iframe. When supported by the browser and host page, visitors can expand the board and press Escape to return. To end access, stop the active share and check the old address in a private window.

## Archive a financial year

Archiving is **permanent**. It freezes the year, removes its publication from co-owners and closes board shares. The council and administrators can still consult the archived year. Check your [backups](maintenance.en.md) and carry forward any outstanding actions first.

[← General meeting](meetings.md) · [Contents](README.md) · [AI assistants →](ai-assistants.md)
