# SaaS behavior, permissions and implementation map

Release **20261202.2** extends the supplied application rather than replacing it with a disconnected UI prototype. Existing processing, billing, review, workflow and organization flows remain in the source. New owner controls invoke server actions, protected storage and actual worker/provider integrations.

## Permission model

| Capability | SaaS owner | Other platform administrator | Organization owner/admin | Creator |
|---|---|---|---|---|
| Configure global SMTP, payments, storage, site theme and runtime | Yes | No | No | No |
| Provision customer accounts and temporary credentials | Yes | No | No global provisioning | Own signup/invitation only |
| Grant/revoke complimentary allowances | Yes | No | No | No |
| View platform operations/support appropriate to administrator role | Yes | Yes | Own support/workspace only | Own support/workspace only |
| Invite and manage organization members/creative teams | Authorized organization roles | Authorized organization roles | Yes, within that organization | No organization administration |
| Change organization billing/ownership | Authorized owning account | Authorized owning account | Organization owner; sensitive transfers require confirmation | No |
| Upload/process/download personal files | Yes | Yes | Yes | Yes |
| Access another member's private files automatically | No automatic cross-user media endpoint access | No automatic cross-user media endpoint access | No | No |
| Access explicitly shared reviews/templates | According to share permission | According to share permission | According to share permission | According to share permission |

The product owner is identified by both the platform administrator role and the `is_owner` flag on an active account. A new organization administrator has the ordinary application `user` role and an organization role. Organization membership does not confer provider configuration, grant authority or private-file access.

Legacy administrator routes that could alter account limits, create users, change passwords or save provider settings now also require the actual SaaS owner. Installation backups expose encrypted configuration and key material, so their creation/restore/download controls are owner-only. Existing operational/support administration remains distinct from organization membership.

## Accounts and credentials

`app/saas-owner.php` implements three provisioning types: individual creator, new organization, and member of an existing organization. A new organization gets its profile and General creative team. Existing-organization creation checks seat capacity, including reserved invitation seats, before adding the user and linked team membership.

Temporary passwords are hashed, never saved as readable account fields. Generated credentials are returned once over the authenticated owner action. The console conceals them initially and clears plaintext when the dialog closes or navigation changes. New and reset users cannot call protected main or editor APIs until they replace the temporary password. Main device tokens, editor tokens and sessions are revoked when credentials change; mirrored password hashes are updated.

The forced-password screen preserves locally selected upload files through sign-in and blocks an upload before full workspace initialization. A mismatched or unchanged password is rejected. Both save and sign-out are disabled while the password request is pending, and successful replacement requires a new sign-in.

The sample setup is an explicit owner action with an idempotency marker and unique demo identifiers. The database migration itself creates no main login, fixed default password or unsolicited free grant. This prevents a public reusable administrator password from shipping in the release.

## Complimentary access and charging

The `saas_grants` table records target, entitlement limits, creation/expiry/revocation and the owner reason. Grants may target a personal creator or an organization. An organization uses a shared monthly allowance; per-member storage and concurrent-task limits remain explicit. The owner can choose a finite video count or unlimited count.

Grant-aware `account_plan()` feeds the same reservation and completion counters used by real processing. Access is not implemented by hiding a billing button or faking a plan label. The cleanup dispatcher and embedded branding dispatcher both evaluate the effective concurrency across the two engines. Media duration/dimension and storage limits also use the effective grant.

Paid subscriptions and earlier manual-plan assignments are not deleted when a new grant is added. Revocation or expiry restores the underlying entitlement. Existing members are kept if the resulting seat limit is lower; invitations or new additions are constrained by the resulting capacity. A finite owner grant is one total per UTC calendar month for its target, not a separate allowance for every organization member unless the owner explicitly creates independent personal workspaces.

The owner can issue free application access. Actual hosting, storage and payment-provider accounts remain services the operator configures separately; the code does not claim that unlimited video counts eliminate those resource costs.

## Owner-managed configuration

`app/saas-config.php` uses a section-specific allowlist. Unknown settings in a scoped request are rejected. Saved secrets are represented as booleans in read responses, and a blank password field preserves the saved value. Explicit removal is a separate choice. AES-GCM encryption uses the existing installation key, which the source ZIP preserves.

Gmail uses the Gmail SMTP preset with the complete sender username and an app password. Custom SMTP supports the configured hostname, port and TLS mode. Tests send only to the owner or configured sender address. The UI distinguishes transport acceptance from inbox delivery. Provider settings require the current owner password and the existing MFA step-up policy.

Stripe and Razorpay continue to use the application's actual checkout, signed-webhook, invoice, renewal/cancellation and refund/reconciliation flows. The console exposes their configured webhook URLs and verifies configured prices against provider records. Stripe API version is configurable; blank uses the merchant account's default, rather than an invented hard-coded version. Payment-method availability is determined by the connected merchant provider and its configuration.

The runtime form validates absolute executable paths that exist and are executable on the host. It sets PHP, FFmpeg, FFprobe and Python overrides for both engines. Paths take effect in newly started processes; a supervisor restart is required after changing them. The user interface does not claim that typing a path installs a binary or grants hosting process permission.

## Themes and landing page

Paper and Ivory are light presets; Midnight retains a dark option. The owner selects the default through Appearance. An individual browser can choose another theme without modifying the default for other visitors. A synchronous head script applies the selected theme before initial paint, and storage events synchronize same-origin embedded views and browser tabs.

The branding editor continues to control product name, logos, fonts, accent colors, public images and editable copy. The light presets supply suitable light surfaces/text while keeping published logo/accent choices. The logo treatment avoids placing the original dark logo asset directly on an unreadable light surface.

The landing page now explains the actual workflow and account types with usable actions: upload, clean/repair, brand/caption, review/deliver, choose a plan or open the studio. It includes the existing illustrated comparison and labels its demonstration nature. It does not fill space with invented customers, fabricated testimonials or fake processing metrics.

## Processing and maintenance

`worker/suite.php` supervises cleanup, branding, cloud transfer and account-maintenance processes. Cleanup is now a configurable job pool instead of a single serial render loop. Each child holds a database job lease and executes the existing render/quality/retry logic. Only one active cleanup task can operate on a particular media item. Unexpected exits are recovered without taking over a still-leased child.

Worker capacity and account entitlement are separate limits. The processing setup allows 1–8 cleanup workers, 1–8 branding workers and 1–16 encoder threads. A grant can permit more parallel tasks than a small host should run; actual CPU, RAM and disk capacity determine useful settings. Increasing encoder threads multiplies resource use across concurrent renders.

Large cloud transfers and SMTP/payment maintenance run outside the supervisor's heartbeat loop. The media lock protects dispatch, periodic cleanup/imports, workflow/retention maintenance and backup operations. Cloud and account-maintenance locks prevent restore from changing catalog/credentials while those workers are using them. Post-render retention is deferred to the guarded supervisor.

## Cloud storage scope

The S3/GCS integration is a private **source/output mirror with authenticated restoration**. It streams original uploads and completed outputs to the configured bucket and retains local working files for FFmpeg. It supports multiple saved profiles, tested activation, retries, provider changes without losing the previous profile records, and deletion of tracked remote versions.

It is not a bucket filesystem mount, browser-to-bucket multipart uploader, or automatic local-disk eviction system. Restoring a missing original/output does not rebuild every derived SVG/GIF render, thumbnail, caption model or archive cache. Advanced processing still needs its local derivatives or a media-inclusive backup. Detailed limits, permissions and validation steps are in `docs/CLOUD_STORAGE.md`.

The source/output access check is repeated around restoration. Expired, trashed, deleted, inactive or differently owned resources do not become accessible merely because a cloud copy exists. Account-data export includes the account's own cloud metadata and personal complimentary grants without provider keys or object paths. Account erasure queues managed remote deletion and remains pending until it completes.

## Backup and restore boundaries

New backups use format 9 and contain the SaaS/cloud tables plus the matching application keys. Backup restore freezes its table list before deleting settings, so conditionally included tables cannot disappear from the insertion phase. Cloud-connected recovery requires a media-inclusive backup containing the current tracked cloud catalog.

Restoring an older cloud catalog is refused if it would lose a currently tracked nondeleted object or change its storage/account/source identity. Compatible current credentials are re-encrypted for the restored key. Historical cloud readiness is cleared and the restored profiles are disabled. Remote reads, uploads and deletions stay paused until the owner enables, tests and explicitly activates the intended private connection. This is deliberate reconciliation, not proof that an old remote object still exists.

Older pre-SaaS backups should be restored into their matching previous application version, then upgraded. A database dump alone does not replace the corresponding key files and media. Perform recovery drills on isolated copies with separate cloud resources; do not let a staging copy operate against production objects without deliberate owner activation.

## Code map

| Concern | Main files |
|---|---|
| Owner actions and grants | `app/saas-owner.php`, `app/saas-auth.php`, `app/saas-api.php`, `app/product.php` |
| Configuration and secret handling | `app/saas-config.php`, `app/product.php`, `app/operations.php`, `app/billing.php` |
| Organization and team lifecycle | `app/organizations.php`, `app/billing-v9.php`, `public/assets/workspaces.js` |
| Owner console and themes | `public/assets/saas-console.js`, `public/assets/saas-themes.js`, `public/assets/saas-themes.css` |
| Public site | `public/index.php`, `public/site-layout.php`, `public/assets/site.js`, `public/assets/revupix-site.css` |
| Cloud transport/lifecycle/recovery | `app/cloud-storage.php`, `app/cloud-backup.php`, `modules/brand/app/cloud-media.php`, `worker/cloud.php` |
| Parallel jobs and coordination | `worker/queue.php`, `worker/cleanup-job.php`, `app/cleanup-worker.php`, `app/scheduler-v8.php`, `worker/suite.php` |
| Schema and diagnostics | `bin/migrate-workspaces.php`, `bin/migrate-saas.php`, `bin/migrate-cloud-storage.php`, `app/hosting-schema.php`, `bin/check-saas.php` |
| Exact existing-database SQL | `database/u328475485_watermark_update.sql`, generated by `bin/build-update-sql.py` |

## Remaining launch work

The implementation is supplied for the requested flows. The operator still needs to complete host-specific configuration and acceptance: PHP/database execution, real-browser layout/accessibility checks, media exports, SMTP inbox delivery, merchant sandbox/live onboarding, private bucket IAM and transfer tests, background-process supervision and a restore rehearsal.

The release does not include SAML/SCIM enterprise identity, automatic worldwide tax/VAT determination/remittance, a translated interface for every market, multi-region failover, direct multipart cloud uploads or automatic complete derivative-cache reconstruction. These should be separately specified if required. Existing MFA, account recovery, scoped tokens, role permissions, audit history, subscription lifecycle, support and account-data requests provide the current SaaS baseline; they are not a certification of legal or security compliance.
