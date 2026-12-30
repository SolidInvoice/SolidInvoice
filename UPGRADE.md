3.2.0 / Unreleased
==================

### Before you upgrade

1. **Back up your database and your configuration folder** (`SOLIDINVOICE_CONFIG_DIR`:
   `/etc/solidinvoice` for Docker, Helm and the Linux packages, `config/env` for the
   distribution archive). To go back to 3.1, restore the backup. Undoing the
   migrations is not enough.
2. **Keep your current `SOLIDINVOICE_APP_SECRET`.** Payment gateway settings are now
   encrypted with it. If you change it later, you need to enter them again.
3. **Check that `SOLIDINVOICE_MAILER_DSN` is set.** Password reset links, email
   confirmation links and two-factor codes are now only sent through this mail server.
   If you only set up email under Settings, those emails stop arriving until you set it.
4. On a large installation, expect the migrations to take longer than usual.

### Upgrading

* **Docker, Helm, Linux packages, Homebrew and the standalone binary:** upgrade as usual.
  The encryption key is created and the migrations run for you.
* **Distribution archive on your own web server:** this release needs PHP 8.4.29 or
  higher. Keep the `config/env` folder when you replace the files, then run these
  commands in this order, before anybody uses the application:

  ```bash
  bin/console cache:clear --env=prod
  bin/console platform:kms:generate-key --if-missing --env=prod
  bin/console doctrine:migrations:migrate --env=prod --no-interaction
  ```

### After you upgrade

* **Back up the new encryption key.** SolidInvoice now encrypts mail server passwords
  and notification service credentials with a key in the `kms` folder inside
  your configuration folder. Without that key they cannot be read, and a database backup
  alone does not contain it. Several servers that share one database need the same key.
* **"Powered by SolidInvoice" can come back.** The "Hide Powered by" setting is gone. The
  line now shows on invoices, quotes, receipts, emails and the client portal unless you
  buy the "Remove branding" add-on under System > Add-ons.
* **Send open invitations again.** Links in invitation emails sent before the upgrade stop
  working. The invitations are kept: use "Resend Invitation" on the Users page.
* **Check your weekly recurring invoices.** They now run on the days ticked in the form,
  where they used to run one day early. Schedules created through the API or MCP used
  0 for Sunday; 0 is now Monday and 6 is Sunday, so check those by hand.
* **Klarna and PayPal Express:** the Klarna secret and the PayPal Express signature are no
  longer shown in the settings. Enter them again whenever you save that payment method.
* **More notification emails.** Users who never saved their notification preferences now
  receive notifications by email. Each user can change this under Profile > Notifications.
* **Notification integrations are personal.** Users who relied on an integration that a
  colleague set up need to add it to their own profile.
* **Receipts are emailed to clients automatically** for every payment you receive. Turn this
  off under Settings > Payments if you do not want it.
* **SolidInvoice now contacts SolidWorx every 4 hours** to fetch security notices, release
  announcements and product news. The request contains the SolidInvoice version, PHP
  version, install date, type of installation and the country of each company. It
  contains no names, email addresses or invoice data.

### If you use the API

* `POST /api/invoices/{id}/payments`: send the amount as a decimal string in the invoice's
  currency (`"150.00"`). A whole number is still read as cents, but this is deprecated. The
  invoice has to be issued first; otherwise the request is refused with a `409`.
* Payment responses contain fewer fields: only the payment's own, with its method as
  `{gatewayName, name}`.
* Send `Api-Version: 2026-10` to get amounts as decimal strings. Requests without the header
  switch to that format on 1 May 2027, so update your integration before then.
* A request that repeats a value which must be unique gets a `422` instead of a `500`.

### If you connected an AI assistant (MCP)

* Disconnect and reconnect it. The tools have new names, IDs have a new format and amounts
  are decimal strings.
* These tools are gone: `list_resource`, `get_resource`, `create_resource`,
  `update_resource`, `delete_resource`, `add_contact`, `list_invoices_by_status`,
  `list_quotes_by_status` and `list_overdue_invoices`. Use the tools of each record type,
  such as `list_clients`, `create_contact` and `list_invoices`.

### Other changes

* `/select-company`, `/create-company` and `/onboarding` have moved to `/tenant/select` and
  `/tenant/onboarding`. Update your bookmarks.
* Running SolidInvoice on several servers? Set `SOLIDINVOICE_LOCK_DSN` to a store they
  share, for example `redis://redis:6379`. The default only works on one server.
* Docker can run as a non-root user with `--user 1000:1000`. Change the owner of an existing
  volume first; see the
  [Docker installation guide](https://solidinvoice.co/docs/installation-guide/docker).

3.1.2 / 2026-10-21
==================

* **Migrations no longer run from a web request.** The built-in server now runs
  them once at startup, before it serves any request. The Helm chart runs them as
  a pre-upgrade job. If you deploy another way, run
  `bin/console doctrine:migrations:migrate` yourself right after you deploy, before
  the application serves any request.
* The in-app upgrade failure on MySQL, MariaDB and PostgreSQL named in the 3.1.0
  notes below is fixed. Migrations now run their real changes instead of only
  being marked done. This does **not** repair data on an install that already
  upgraded to 3.1.0 or 3.1.1 and hit that failure; a fix for already-affected
  installs is still in progress. If you are not sure whether your install was
  affected, ask before assuming your data is intact.
* Invoices and quotes issued before 3.1.0 now have their currency frozen too.
  This closes the gap named in the 3.1.0 notes below. No action is needed; it
  runs automatically on upgrade.
* Upgrading on PostgreSQL no longer fails on the `app_config` seed row.

3.1.1 / 2026-10-15
==================

* `SOLIDINVOICE_APP_SECRET` is read correctly again. 3.1.0 ignored it, so the app
  secret changed every time the cache was rebuilt; API tokens, "remember me" logins
  and signed links created while running 3.1.0 stopped working. API tokens created
  under 3.1.0 need to be regenerated after upgrading to 3.1.1.

3.1.0 / 2026-10-15
==================

* SolidInvoice was upgraded to **Symfony 8.1** and now requires **PHP 8.4.1 or
  higher**.
* The **Sms77** and **Gitter** notification transports were removed, as the
  underlying Symfony bridges are discontinued. If you had a notification
  transport configured for one of these services, configure a different
  transport after upgrading.
* All existing remember-me cookies are invalidated by the upgrade; users simply
  need to log in again.
* Client website URLs are now validated to require a proper domain (URLs such as
  `http://localhost` are rejected).
* Invoice, recurring invoice and quote lines now have a **name** as well as a
  description. Existing lines are named automatically during the upgrade, from
  the first line of their description that has text on it. Where the whole
  description became the name, the description is cleared. A line created or
  edited over the API without a `name` still works: the name is derived from
  the description automatically, whichever order the fields arrive in.
* A line **description is now optional**. It was previously required.
* A line name is limited to **255 characters**. Where the first line of a
  description was longer than that, the name is cut at 255 characters and ends
  with an ellipsis; the description keeps the full text in that case.
* Lines now keep an explicit **order**. Existing lines are numbered in the
  order they were created, so an existing invoice or quote renders exactly as
  it did before.
* The upgrade **rewrites every row** in the invoice-line and quote-line
  tables more than once. Take a database backup before you upgrade, and
  expect the migration to take longer than usual on a large installation.
* Invoices, recurring invoices and clients gain a **payment terms** field. A
  new company setting, "Default payment terms for new invoices", is added
  with a default of **Net 30** — change it under company settings if that
  default is not wanted. Existing invoices and recurring invoices are set to
  **Custom**, which keeps the due date they already had; no existing due date
  changes.
* Issued invoices and quotes now **freeze their currency** the moment they
  leave Draft/New, for documents issued after this upgrade. Previously,
  changing a client's or your company's default currency retroactively
  changed the currency shown on every historical document issued to that
  client, while the stored amounts stayed the same. **Documents already
  issued before you upgrade are not backfilled and remain exposed to this
  behaviour** until a planned follow-up migration ships; after upgrading, a
  newly issued document's currency is locked once issued, but older
  documents keep restating until the backfill lands.
* **If you run MySQL, MariaDB or PostgreSQL: upgrade from the command line,
  not the in-app upgrade.** Run `bin/console doctrine:migrations:migrate`
  right after you deploy the new code or image, before the application
  serves any request. A known defect in the in-app upgrade (tracked as
  SOL-172) makes it fail partway through on these three database engines —
  every page then shows a server error (HTTP 500) instead of finishing the
  upgrade. Running the command above first avoids the defect, because it
  runs the full migration instead of the broken in-app path.
* **If you already let the in-app upgrade run, and every page now shows a
  server error:** stop. Do not re-run the in-app upgrade or the command-line
  migration yourself. Your database schema may now be partly changed with
  nothing recorded as applied, and a safe way to finish from that state has
  not been verified yet. A checked recovery procedure is being written
  (tracked as SOL-173); this note will be replaced with exact steps once it
  exists. Until then, make no further changes to the database and contact
  SolidWorx support or open an issue on GitHub.
* **Known issue — PostgreSQL only:** upgrading an existing installation (one that
  already has at least one company) to 3.1.0 or 3.1.1 can fail during the
  `Version30100_4` migration. The migration writes an identifier in a format that
  PostgreSQL's `uuid` column rejects, so the upgrade stops partway through.
  MySQL and MariaDB installations are not affected, and neither are fresh installs
  on any database. Earlier migrations in the same upgrade already committed, so no
  data is lost, but the installation is stuck on the old schema until the fix
  lands. Do not upgrade a PostgreSQL installation that already has data to 3.1.0
  or 3.1.1 until 3.1.2 ships with the fix (tracked in SOL-521 and SOL-523; fix:
  https://github.com/SolidInvoice/SolidInvoice/pull/3048).

2.3.17
======

* API tokens are now stored as HMAC-SHA256 hashes (keyed by `SOLIDINVOICE_APP_SECRET`)
  instead of plaintext. The `Version20317` migration re-hashes all existing tokens
  in place, so previously issued tokens continue to work without user action.
* Existing tokens are no longer recoverable from the database or visible in the UI.
  After upgrading, the management page only lists token names; the value itself is
  shown exactly once at creation time and must be copied immediately.
* Rotating `SOLIDINVOICE_APP_SECRET` now invalidates all API tokens (previously it
  only invalidated sessions). After rotating the secret, users must generate new
  API tokens.

2.0.0
=====

* `SolidInvoice\NotificationBundle\Notification\ChainedNotificationInterface::addNotifications` and `SolidInvoice\NotificationBundle\Notification\ChainedNotification::addNotifications` has been renamed to `addNotification`
