# Revupix SaaS update — 20261202.2

**3 December deployment handoff:** begin with **START_HERE_20261203.md**. The full-code ZIP includes the demo-account script and owner screens. The SQL matched to your latest database export is **database/u328475485_watermark_phpmyadmin_update.sql**. The earlier Complete Update ZIP does not include the expanded SaaS features. This package retains application version 20261202.2.

This is the complete source update for the supplied WaterMark/Revupix PHP application. It includes the first creator/organization update and the expanded SaaS owner, theme, account-provisioning and cloud-storage work. Use this release in place of the earlier `20261202.1` source ZIP.

For your supplied database export, use **database/u328475485_watermark_phpmyadmin_update.sql**. It explicitly targets **u328475485_watermark** and adds only the missing SaaS/cloud stage. The earlier creator/organization migration is already present in that export. The broader **database/u328475485_watermark_update.sql** remains in the source tree for historical comparison; do not import it for this deployment.

## What changed

| Area | Included implementation |
|---|---|
| Public website | Richer landing page with working upload entry, interactive sample, workflow, creator/team use cases, tools, cloud-delivery information, actual configured plans, FAQ and closing actions. |
| Appearance | Paper and Ivory light themes plus Midnight dark; owner default and a separate personal browser preference; public site, studio and embedded editor. |
| Owner workspace | Overview, Accounts, Access grants, Email delivery, Payments, Cloud storage, Appearance, Processing setup and Site settings. |
| Accounts | Personal creators, new organizations, organization administrators and member creators; generated or custom temporary passwords; reset; required first-password change. |
| Starter workspaces | Owner-triggered creation of two sample organizations, their administrators and creators, and one individual creator. Five separate accounts, random passwords shown once. |
| Complimentary access | Owner-only unlimited counts or finite monthly grants, organization seats, expiry/revoke, per-member storage/concurrency and media limits. Existing paid subscriptions are preserved. |
| Email | Custom SMTP and Gmail presets, TLS settings, encrypted app password, explicit secret removal and a real transport test initiated by the owner. |
| Payments | Stripe and Razorpay settings, encrypted credentials, webhook addresses, gateway price checks and the existing plan/subscription/invoice lifecycle. |
| Cloud storage | Private AWS S3 and Google Cloud Storage profiles, connection/privacy tests, streamed uploads/downloads, automatic source/output mirroring, retry queue, authorized cache restoration and remote lifecycle deletion. |
| Processing | Owner-configured PHP/FFmpeg/FFprobe/Python paths; cleanup and branding worker capacity; per-member cross-engine concurrency; separate cloud and account-maintenance processes. |
| Recovery | Updated schema gates, private cloud/grant backups, guarded restore, account erasure that waits for managed cloud deletion, and read-only deployment checks. |

## Before copying files

Export the existing database and back up the application directory. Keep the matching encryption keys with the database backup. Test the update on a restored staging copy before reopening customer traffic. The supplied SQL deliberately accepts only `u328475485_watermark`: test it on an isolated database server with that name, or use the authenticated browser upgrade for a staging database with a different name.

The source ZIP intentionally excludes these installation-specific files and directories:

- `config/local.php`
- `config/app.key`
- `config/hosting-owner.php` and `config/hosting.php`
- `modules/brand/config/auth.key`
- Live contents of `storage/` and `modules/brand/storage/`
- Environment secrets, logs, session files, customer uploads, generated outputs, native media binaries and downloaded speech models.

**Merge the extracted files into the existing application root and replace the supplied code files. Do not delete the whole existing folder first.** The ZIP has no additional parent directory. Preserve the files listed above, particularly the original keys needed to decrypt SMTP, payment and cloud credentials.

## Apply the update

1. Pause public writes and stop the existing supervisor/workers during deployment. Keep customers out of registration, uploads and organization edits until the upgrade is complete.
2. Extract the release ZIP into the existing application root, replacing the supplied source files.
3. Apply the database update through **one** of the following paths. Both paths are additive and repeatable.
4. Start the unified worker, clear the browser cache or hard-refresh the application, then sign in with the existing SaaS owner account.
5. Open **Owner workspace** from the sidebar. Finish configuration and the acceptance checks below.

### Option A: the supplied SQL file

In phpMyAdmin select `u328475485_watermark`, choose **Import**, and import the whole `database/u328475485_watermark_phpmyadmin_update.sql` file. If this exact update has already completed successfully, there is no need to repeat it. Do not import `database/schema.sql` over the existing installation. Do not continue past SQL errors or run fragments of the incremental script.

The final checks must report the existing workspace prerequisite as **OK**, and both new stages as **APPLIED**. If a statement fails or a stage is not applied, keep maintenance enabled and read the first error. Additive table/column changes can remain after a failed import. Resolve the cause and rerun the complete file.

This MariaDB patch uses no `PREPARE`, `EXECUTE` or session variables. It adds five columns, three tables, their indexes and the two guarded schema markers. It does not create demo accounts or change existing passwords, provider credentials, theme settings or subscriptions. See `START_HERE_20261203.md` for this deployment; `docs/SQL_UPDATE_20261202.md` documents the older broad migration.

### Option B: authenticated browser upgrade

Open `public/upgrade.php` under your installation URL. Sign in with the existing SaaS owner, confirm the owner password and any required authenticator/recovery code, then choose **Apply SaaS update**. The upgrade takes installation/media/cloud/account-maintenance locks and refuses to proceed while video jobs are active.

This path also runs required earlier migrations when the supplied installation is behind the SQL file's v8.5 baseline. It preserves current settings and keys. If the update screen is inaccessible, check PHP errors, database credentials and schema permissions first.

## Server checks

Run from the application root with the PHP CLI used by your worker:

```bash
php bin/lint-release.php
php bin/check-workspaces.php
php bin/check-saas.php
```

The first command parses every packaged PHP file without executing it. The other commands are read-only checks against your existing installation. They do not seed accounts, send email, charge payments or contact cloud providers. A missing optional caption model is different from a failed required database/worker check.

Start the processing supervisor with:

```bash
php worker/suite.php --loop
```

Run it under the installation's service manager/supported hosting process configuration. A shared host must permit PHP CLI, process execution and the needed media binaries. A SQL import alone cannot supply FFmpeg, Python libraries, background-process permission or provider credentials. The owner can configure existing executable paths in **Processing setup**; restart the supervisor after changing paths. Capacity changes affect future dispatch, not already-running jobs.

The existing application uses window functions and needs MySQL 8.0+ or a compatible MariaDB release. The SQL's MariaDB syntax baseline is 10.3; use a host-supported maintained release and validate the actual version. The bundled container example uses MySQL 8.4 and PHP 8.3. The update also replaces legacy JSON arrow expressions with portable JSON function calls.

## Owner configuration order

1. **Site settings:** public HTTPS application URL, HTTPS enforcement, support address, business name/address, refund policy, additional terms and registration/verification choices.
2. **Appearance:** choose Paper, Ivory or Midnight as the site default. Publish logo, accent colors, fonts and editable website copy through **Advanced administration → Brand & website**. Personal theme choices do not change the site default for other users.
3. **Processing setup:** configure valid executable paths, then test one image and one short video before increasing worker counts. Defaults are two cleanup workers, two branding workers and four encoder threads. The processing pool and each account's entitlement both constrain concurrent jobs.
4. **Email delivery:** select Gmail or custom SMTP, save credentials and send a test to the owner or configured sender. Confirm the message actually reaches the inbox; SMTP acceptance alone does not prove delivery.
5. **Payments:** configure Stripe and/or Razorpay in test mode first, set matching monthly prices in the existing plan editor, and register the displayed webhook URLs. A price-read check does not validate a payment, renewal, cancellation or refund.
6. **Cloud storage:** add an existing private S3/GCS bucket profile, save its credentials, run the privacy/read/write test, then activate it. The worker mirrors uploads and completed results; local working files stay available. Cloud configuration details and IAM requirements are in `docs/CLOUD_STORAGE.md`.
7. **Accounts / Access grants:** create the required workspaces and assign their intended access. Only the actual SaaS owner can create complimentary grants.

## Your starter credentials

Open **Owner workspace → Accounts → Validation accounts → Create demo accounts**. The action creates:

- One individual creator.
- Sample Studio One: an organization administrator/owner and one creator.
- Sample Studio Two: an organization administrator/owner and one creator.

The response displays five distinct generated temporary passwords. Reveal/copy them before closing the dialog; they are not stored in browser storage or replayed by a later page load. Each user must replace the temporary password before entering the workspace. Repeating setup does not create duplicates or reset credentials. **Reset password** issues a new temporary password when needed.

The equivalent CLI action is:

```bash
php bin/create-demo-workspaces.php --owner-id=OWNER_USER_ID --create
```

Replace `OWNER_USER_ID` with the actual existing owner ID. Treat the command's credential output as private. It uses the configured database and verifies that the supplied account is the active SaaS owner; shell access to the application is already privileged.

Sample addresses use the reserved `example.test` domain and cannot receive real email. They are for local acceptance testing. For real customers, create accounts with their actual addresses through the owner console or use the existing signup/invitation flow. No outgoing invitations or credential emails were sent while preparing this release.

The sample personal creator and both sample organizations receive unlimited video counts, five seats per sample organization, two concurrent tasks per member, 20 GiB storage per member, a one-hour video limit and a 3840-pixel longest-edge limit. Unlimited credits do not mean unlimited CPU, simultaneous jobs or storage. These values are visible and configurable by the owner.

## Minimum acceptance run

| Test | Expected result |
|---|---|
| Owner login | Owner console is available; secrets appear as saved/not-set indicators, never their stored plaintext. |
| Personal creator | Separate login, required temporary-password replacement, private uploads/results and personal usage. |
| Organization administrator | Can manage authorized organization membership and teams; cannot configure global providers or grant free access. |
| Organization creator | Can create/process their own work and use explicitly shared team resources; cannot access another creator's private files by changing an ID. |
| Complimentary grant | Unlimited count has no billing charge; finite grant counts against its real monthly allowance; expiry/revoke falls back to the preserved underlying plan. |
| Multiple videos | Queue at least two short videos under a grant with concurrency ≥2; confirm two workers can run them and the configured cap is respected. |
| Theme | All three choices work on the landing page, studio and embedded editor; owner default and personal preference remain distinct. |
| SMTP | Test message reaches inbox; verification/reset/invitation/completion links point to the correct public URL. |
| Payments | Test checkout plus signed webhook, invoice, renewal/cancellation and refund access rules work with your merchant sandbox. |
| S3/GCS | Private-bucket test passes; original/output copies reach the intended bucket; another account cannot download them; retry and lifecycle deletion behave correctly. |
| Cloud restore | On an isolated copy, restore a media-inclusive current-catalog backup; cloud work stays paused until the owner enables, tests and activates the intended connection. |
| Deletion | Approved account deletion waits for managed remote objects to be removed; a failed remote deletion stays visible rather than reporting completion. |

## Validation performed during preparation

The existing eleven Node regression suites pass. New suites exercise the owner console and theme/password flows, cloud source contracts and generated SQL guards. The SQL matches the canonical PHP migration definitions; the ZIP is checked against a SHA-256 manifest and excludes private configuration/runtime data.

**PHP, MySQL/MariaDB and a working browser engine were unavailable for execution in the preparation environment.** PHP integration tests, real video exports, visual browser validation, SMTP delivery, payment settlement/webhooks and actual S3/GCS transfers still need to run on your host. No production database was changed during this work. See `docs/VALIDATION_SAAS_20261202.md` for the exact evidence and limits.

The complete 31-feature inventory remains in `docs/FEATURE_AUDIT.md`. The release adds the requested SaaS controls; it does not certify every possible global-enterprise requirement. SAML/SCIM, automatic tax/VAT handling, country-specific legal documents, multi-region failover and a formal security/accessibility audit are separate capabilities or launch work if your market requires them.
