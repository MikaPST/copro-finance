[Wiki](README.md) · **English** · [Français](acces.md)

# Sign in and manage access

If you see **Continue with WordPress**, sign in on the connected site. With a local account, use the invitation link or the temporary password from your administrator. If **Forgot password?** is available, an active account with a personal password can request a private reset link valid for 30 minutes.

## My profile

Open **My profile** in the menu, or at the top of the property manager’s area. All members can choose their [display language](languages.md). WordPress members manage their identity and password in WordPress.

For a **local account**, you can change your name, sign-in email or password.

- Enter both names when updating an older account with one display name.
- To change your email, enter the new address twice and confirm your current password. If SMTP is enabled, enter the codes sent to both addresses in the same session within ten minutes. Keep using the old address until confirmed.
- Choose a personal password of 15 to 128 characters. Changing your password or sign-in address signs out other devices and revokes associated MCP access and delegations.

The directory card is separate. Changing your name there does not change your sign-in details.

## Who can do what?

| Role | Access |
|---|---|
| Co-owner | View published accounts and permitted documents, manage their own contact card. |
| Owners’ council | Prepare and review accounts, manage professional contacts, track actions and send questions. |
| Property manager | Read the shared inbox, reply to open exchanges, view associated files and permitted contacts. |
| Administrator | Manage settings, accounts and financial years, publish and archive. |

The manager’s inbox is separate from council records. Reopening a year and using an [AI assistant](ai-assistants.md) require specific permissions. If a section is missing, check the selected year and **Administration → Residence → Features**.

## Create a local account

1. Open **Administration → Residence → Manage users** and add a user. Enter first name, last name and email. Choose a role and review its permissions.
2. If email delivery is available, choose whether to send an activation link. Otherwise, plan to pass on a temporary password privately. Both options are valid for 24 hours.
3. Confirm with your administrator password. For manual delivery, copy the temporary password when it appears. It is shown only once. Check the user’s status after activation. To change another member’s role, select **Edit** on their row. Disable a departing member’s account and create a separate one for their successor.

## Connect WordPress

[![Connect settings in WordPress with the two addresses to check](../captures/portail/connect-en.png)](../captures/portail/connect-en.png)

Use HTTPS. Download the **Copro Finance Connect** ZIP from the setup wizard, upload it under **Plugins → Add Plugin** and activate it. Open **Settings → Copro Finance Connect**. Verify the WordPress and portal addresses, confirm your account and create the connection. Enter the client ID and secret in the portal wizard. Keep the secret private.

Test the connection with **the same WordPress administrator account** and check its name before completing setup. This account becomes the primary portal administrator. Other WordPress administrators have no portal access by default.

On an existing connection without a primary administrator, back up first and update both components. The intended holder must sign in with an already authorized administrator account and claim responsibility in **WordPress access → Administrators**. Review the consequences for other accounts before confirming with the host.

### Map WordPress roles

In **Administration → Residence**, open WordPress access. Associate each relevant WordPress role with a portal role. Review the affected accounts before confirming. **No rule** means the role grants no access on its own. Check individual choices, exclusions and conflicting roles.

Check all registered accounts before unlocking the default registration role. Keep public registrations closed, including network registrations on multisite. See the [detailed WordPress checks in French](../utilisation.md#utilisateurs-et-connexion).

### Assign an individual role

As primary administrator, open **WordPress access → Accounts** and filter for administrators. Choose **Owners’ council**, **Co-owner**, **Property manager** or **No access**. Review and confirm the change. The individual choice takes precedence. The WordPress role stays unchanged. Portal sessions close and MCP access is revoked.

### Confirm with the host

Claiming an older connection, delegating administration, transferring responsibility, changing general rules for administrators or reverting to default rules requires confirmation from the host. Review the request within five minutes. The single-use code lasts ten minutes.

- Run `php bin/owner.php` from the private directory or `docker compose exec web php bin/owner.php` with Compose. Enter the code in the portal.
- Alternatively, download `administrator.key` and place it beside the active `local.php` in the private configuration directory, usually `config/`. Confirm placement in the portal and delete the downloaded copy. Never put the key in the public directory.

To transfer responsibility, first grant administrator access to the intended successor. Verify their identity. Confirming the transfer ends your own portal access.

## Share your contact details

Open **Contacts** and edit your card. Add at least one phone number or email address. Council members and administrators can add an optional council position. Tick only the audiences you want. Administrators can always manage cards.

| Card | Who can see it? |
|---|---|
| Co-owner | The owner, administrators and any selected council or manager audience |
| Council or administrator | The same audiences, plus co-owners if selected |
| Property management firm | All portal users |
| Contractor or professional | Council, administrators and property manager |

Council members and administrators maintain the professional cards. After a change of mandate, check the role mapping, sign in again with the same account and renew your sharing choices.

## When a WordPress member leaves

Delete the account in WordPress when the member leaves the residence. To remove access only to this portal, use **Exclude** in the accounts list. Either operation removes the personal card and revokes access. A returning member starts with a blank card.

The portal removes sessions, preferences, reminders, ongoing PDF reviews, MCP access and delegations. Financial records and decisions remain. Review public links, old backups, PDFs and free text separately. If Connect was offline, check the synchronization after restoring the connection.

[← Languages and exports](languages.md) · [Contents](README.md) · [Financial years →](getting-started.md)
