# Revupix — complete workspace update

**Historical first release:** the expanded `20261202.2` release supersedes this guide. For the current full-code ZIP, SQL matched to your database export, owner setup and validation, follow **START_HERE_20261203.md** first. This older guide describes the workspace-only release, which does not contain the SaaS owner console or demo-account command.

**Release:** 20261202.1 · **Date:** 2 December 2026  
**Purpose:** overwrite the existing application's source, apply an additive database update, and validate creator, organization and creative-team workflows.

## What you are receiving

This is the complete active application source, including the existing media engines, accounts, billing, support, reviews, workflows and administration. It keeps the Core PHP/MySQL/FFmpeg architecture in the supplied archive. The ZIP opens directly to `app/`, `bin/`, `public/`, `modules/` and the other application directories; it has no extra enclosing project folder.

The new work completes the connected creator and organization setup flow, adds organization-linked creative-team administration, improves the main management screens, and makes worker status consistent. The full 31-feature inventory is in `docs/FEATURE_AUDIT.md`; actual checks and remaining runtime tests are in `docs/VALIDATION_20261202.md`. The self-contained `docs/UPDATE_GUIDE_20261202.html` combines the installation guide, feature audit and validation report.

**Validation boundary:** eleven pure Node suites and 25 browser JavaScript syntax checks passed. PHP and MySQL were unavailable in the build environment, and a working real browser could not access the fixture. PHP execution, MySQL migration, rendered browser layout, actual media exports and external services still require validation on your host. No production website or production database was modified while preparing this release.

## Install over your current application

### 1. Back up the current installation

Export the existing MySQL database and copy the current application directory, including its private configuration, encryption keys, uploads and outputs. Keep the matching code and database backup together. Schedule a short maintenance window so requests and background jobs do not run through partially replaced files. Stop the existing worker through the service or process manager you normally use.

Do not delete the existing application directory or initialize a new database. This package is prepared for an in-place source update.

### 2. Extract the ZIP into the application root

Upload and extract **the contents** of `Revupix_Complete_Update_20261202.zip` into the folder that already contains your `app/`, `public/`, `config/` and `modules/` directories—typically your existing `public_html` application root. Allow replacement of files included in the package. Do not extract it into `public/` or add a second nested `public_html` directory.

The package excludes these live files so extraction leaves them in place:

- `config/local.php` and existing database credentials.
- `config/app.key`, `config/hosting-owner.php` and `config/hosting.php`.
- `modules/brand/config/auth.key`.
- Live files under `storage/` and `modules/brand/storage/`, including originals, results, sessions, logs and backups. Only storage protection/placeholder files are included.
- Local FFmpeg/Python binaries, downloaded caption models and other runtime tools.

Keep those files. Existing encrypted settings and account sessions depend on the original keys. If you customized web-server rules after making the supplied source archive, merge your host-specific rules with the included `.htaccess` configuration.

The original upload included multiple nested copies of the project. The release contains the active runtime tree. Extraction does not delete unrelated files already on the server.

### 3. Apply the database update once as an administrator

Open the existing studio, sign in with your current installation administrator, and follow the database-update prompt. You can open the page directly:

```text
/public/upgrade.php
```

If the domain's document root already points to the application's `public/` directory, use `/upgrade.php` instead. For an application installed below a URL prefix, retain that prefix.

Enter the current administrator password and a fresh authenticator or recovery code when your MFA policy requires it. Choose **Apply workspace update**. A successful update returns to **Organization & team**.

The authenticated browser path checks the existing application schema and applies any required compatible migration stages. The workspace stage adds fields/indexes and creates a General creative team for existing organizations with an active member-owner. It does not reset the database, account passwords, purchased seats, saved media or billing records.

For a terminal on an already-current installation like the supplied source, the workspace migration is also available from the application root:

```sh
php bin/migrate-workspaces.php
```

This command requires the previous application migrations to be installed. Use the browser upgrade path if the earlier schema version is uncertain. The migration is designed to be repeatable; confirm repeat-run behavior on your host as part of validation.

### 4. Restart processing and refresh the studio

Restart the existing unified worker through the host's service/process manager. Its command is:

```sh
php worker/suite.php
```

This is a long-running process; keep it under the host's supported process manager. Closing a terminal without a supervisor may stop processing. A host that forbids the required background processes cannot provide the complete media workflow just by uploading PHP files.

Hard-refresh the studio. Open **Operations** and inspect the separate cleanup, branding and supervisor indicators. A fresh heartbeat is a readiness signal; complete a real image and short video export to verify processing.

### 5. Run the read-only deployment check

From the application root:

```sh
php bin/check-workspaces.php
```

For a machine-readable result:

```sh
php bin/check-workspaces.php --json
```

This command reads schema, ownership, role, invitation and linked-team consistency, plus worker/runtime readiness. It does not seed, delete, repair or change data. Exit code 0 means required checks passed; 1 means a consistency/configuration check needs attention; 2 means it could not finish. Optional caption configuration is reported separately. This command itself has been source-reviewed but has not been executed in the build environment.

### 6. Validate the user journeys below

Use distinct test accounts for owner, administrator and ordinary member. Check the browser from a separate session for each role. Keep historical destructive test suites away from your current production database.

## Creator, organization and team behavior

### Personal creator

- Choose **Personal creator** during registration, or complete the setup screen after signing in.
- Save full name, workspace display name and time zone.
- Follow the account's real setup checklist, including saved brand styles and first creative work.
- Create an organization later from **Organization & team**.

### Organization owner

- Create an organization with name, legal name, website, industry, country, time zone, description and billing contact.
- Creation makes a **General** creative team automatically.
- New organizations start with **five collaboration seats including the owner**. They do not receive a paid rendering allowance merely by creating an organization.
- Existing organizations keep their configured seat limit. Paid subscriptions, owner grants and scheduled seat reductions continue to determine applicable capacity.
- Manage members, organization administrators, invitations, creative teams and organization settings from one area.
- Organization owners must transfer ownership before leaving. Organization administration is separate from installation-wide product administration.

### Invitations and seats

- Invite an email address with an organization role and a selected creative-team role.
- Invitations expire after seven days. Pending invitations reserve available capacity.
- Copy a private invitation link, renew/resend an invitation, or revoke it.
- When SMTP is unavailable, the owner can still copy the link; the UI reports that email was not sent.
- Acceptance requires the signed-in account's email to match the invitation. Wrong-email, expired and revoked invitations must be rejected.
- Sign-in and registration preserve the invitation destination.
- Joining or creating an organization asks for acknowledgement if the account has active personal billing. It does not silently cancel that subscription.

### Creative teams

- Create additional teams within the organization, rename them, and edit descriptions.
- Add existing organization members as **manager**, **editor** or **reviewer**.
- Use the existing publication/template and private-working-copy workflows from the linked creative tools.
- Archive and restore additional teams. The General team remains the organization-wide default.
- Removing or leaving an organization removes linked team access and revokes relevant publications. Personal originals, independent legacy teams and existing imported working copies are preserved.
- One account belongs to one organization at a time in this release. Organization deletion and multi-organization switching are not added by this update.

The detailed implementation and role boundaries are documented in `docs/WORKSPACE_SETUP.md`.

## Design and product changes

| Area | Updated behavior |
|---|---|
| Organization & team | Creator profile, organization identity, seat summary, member search, invitations, teams, settings and recent activity. Role-sensitive controls use actual server permissions. |
| Administration | A new Overview leads with configuration readiness and relevant actions; detailed product/brand/billing/account settings remain available in their tabs. |
| Operations | Separate engine/supervisor state, combined queue metrics, runtime requirements, storage breakdown, customer processing and items needing attention. Missing disk data is shown explicitly. |
| Support | Help shortcuts, request summaries, search/status filters and useful first-request guidance. |
| Plans & usage | Current allowance/storage/workspace context and clearer plan actions. Organization creation is available without pretending checkout is configured. |
| Tool library | Organized starting actions, searchable categories and clearer tool cards. Administrative capabilities remain role-filtered. |
| Shared shell and editor | Improved spacing, surfaces, table/form hierarchy, dialogs and responsive rules; the branding editor loads the shared style refinements. |
| Worker status | The header and Operations use the same current state, including partial availability and a paused queue. |
| Legacy endpoints | Five root endpoint aliases now forward to their canonical public endpoints while preserving request method and query. |

Real empty data stays empty: invoices require actual billing events, support needs a real request, and results need completed processing. The update supplies meaningful guidance without fabricated customer activity.

## Acceptance checklist

1. **Existing data:** existing owner signs in; prior users, projects, settings, encrypted credentials and outputs remain available after the update.
2. **Creator:** register a personal account, save profile/time zone, save a brand kit, and confirm checklist/profile state survives a new session.
3. **Organization:** create it, edit company details, confirm General and five starter seats; confirm a pre-existing organization's seat limit is unchanged.
4. **Invitations:** invite a second account, use the correct email, test wrong-email rejection, revoke, renew, expiry and capacity. A resend invalidates the earlier token.
5. **Roles:** verify member cannot manage organization settings; organization admin can manage permitted membership actions; only owner can change organization administrator roles and transfer organization ownership.
6. **Teams:** create a team, add members with each creative role, publish/share a template, archive/restore, remove a member and confirm linked access is lost while personal content remains.
7. **Billing:** check personal-subscription acknowledgement, real shared allowance, reservations and the configured provider/grant flow. Test live billing integrations in provider sandbox mode first.
8. **Media:** upload an image and video, run cleanup and branding, inspect comparison/output, download, cancel/retry a job, and verify activity/storage counters.
9. **Account/support:** test verification/reset/MFA, invitation mail, a support ticket/reply and in-app notifications.
10. **Browser:** inspect desktop/mobile widths, long names, modal forms, navigation, keyboard focus and landing-page upload handoff.
11. **Recovery:** repeat the migration and rehearse backup restoration in an isolated copy. Confirm no duplicate General team or memberships.

## Remaining host setup and validation

The code paths for these features are present, but success depends on your installation:

- PHP/MySQL execution and migration acceptance; actual permission and concurrency tests across separate sessions.
- FFmpeg, FFprobe, Python/native libraries, writable storage and a supervised background worker.
- SMTP for real invitation, verification, reset and notification delivery. Required email verification remains enabled by default; an administrator can deliberately disable that policy where appropriate.
- Real plan pricing, Stripe/Razorpay merchant configuration and signed webhooks, if using paid checkout. Owner-granted complimentary access is a separate existing option.
- Local speech models for captions and the libraries needed for custom fonts, SVG and analysis.
- Google Drive/S3/WebDAV/webhook credentials for connectors you choose to enable.
- Final HTTPS application URL, business/support/public-policy information, folder automation paths and backup restore rehearsal.
- Optional Chrome Web Store publication; the supplied companion can be installed unpacked.

Do not interpret a feature-directory card or a successful source check as proof that these services are configured.

## Tests and release integrity

The build passed eleven pure Node suites, syntax checks for all 25 canonical browser JavaScript files, 31 tool destinations, 38 referenced browser assets, five root redirect contracts and 16 matching editor-asset mirrors. The workspace suite contains 33 frontend contract checks. These use API/DOM fixtures where described; they do not execute PHP.

`tests/workspaces.php` supplies database-domain acceptance cases for an explicitly permitted isolated database named `revupix_workspace_test_<8 hexadecimal characters>`. Its fixture transaction is rolled back, but migrations run before the transaction. Run it only on an isolated development database. `tests/workspaces-ui.cjs` supplies a Chromium fixture harness. Neither PHP integration nor the real-browser harness successfully ran here.

`BUILD_MANIFEST.json` contains a SHA-256 digest for every packaged source file and a list of additions/changes against the supplied ZIP. The adjacent `.sha256` file identifies the complete archive. The release builder uses an allowlist and rejects live credentials, private keys, runtime storage and nested project copies. The old recursive `bin/package.py` entry point now delegates to that builder.

To verify a downloaded release from a copy of the source:

```sh
python3 bin/verify-package.py /path/to/Revupix_Complete_Update_20261202.zip
```

For rollback, restore the matching backup of the application and database together through your normal recovery process. The workspace migration contains no database reset operation. Historical reset/restore test scripts remain development-only.
