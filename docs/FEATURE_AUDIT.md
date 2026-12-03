# Revupix feature audit and remaining setup

> Historical inventory for release 20261202.2. For the more detailed source audit, confirmed media failures and current backlog, use `SAAS_PENDING_FEATURES_20261203.html`. Code presence is not a claim of complete production validation.

**Review date:** 2 December 2026. **Release:** 20261202.2. **Source:** the supplied `_public_html (1).zip` and the workspace/SaaS update built from it. Follow `START_HERE_SAAS_20261202.md` for this release.

## What the review found

The application is substantially implemented. Its 31-item catalogue is backed by processing, account, billing, collaboration, and administration code. However, the original organization screen exposed only a name, members, invitations, and a few actions. Creator onboarding, organization settings, invitation management, organization roles, and linked creative-team management were incomplete as a product experience. The workspace update addresses that connected workflow. The expanded SaaS release adds owner configuration, secure account provisioning, complimentary access, themes, a richer landing page, parallel workers and managed private cloud storage.

The screenshots showing zero completed files, no support requests, no invoices, and no subscriptions are consistent with real empty account activity. These screens should guide the first action; adding fictitious records would make them misleading. A payment history will remain empty until an actual subscription/payment exists, and support remains empty until someone opens a request.

The original top-bar worker indicator could remain stale while Operations displayed a fresh result. Cleanup and branding also have separate worker heartbeats. The update presents these states consistently. Five accidental root endpoint copies referenced files outside the application directory; they now redirect to the canonical `/public/` endpoint while preserving API request methods and query strings.

**Verification boundary:** source inspection and local JavaScript checks are evidence of code presence and navigation integrity. They do not prove live MySQL transactions, server rendering, email delivery, merchant checkout, or external integrations. PHP and MySQL executables were unavailable in the review environment. Run the supplied hosting validation steps after deploying.

## Complete planned feature inventory

The catalogue below uses the application’s actual feature names. “Implemented” means a corresponding UI and server/worker path were found; it does not mean every feature was exercised on your hosting account.

| # | Planned feature | Current implementation and practical limits | Source evidence |
|---|---|---|---|
| 1 | Automatic watermark removal | Implemented automatic detection and batch cleanup. Detection is specialized for supported corner marks; uncertain/no-match results need review. It does not guarantee removal of every watermark. | `app/automatic.php`, `bin/auto_detect.py`, `app/processing.php` |
| 2 | Automatic video repair | Implemented timing repair, audio timestamp correction, brightness-flicker reduction, and cleanup stabilization. It cannot recreate missing footage or destroyed detail. | `app/video-care.php`, `bin/video_health.py`, `app/processing.php` |
| 3 | Previews & comparison | Implemented short previews, original/result comparison, result playback, and processing reports. A real completed file is needed for comparison. | `public/assets/studio.js`, `public/assets/pages.js`, `app/quality.php` |
| 4 | Precise removal controls | Implemented up to eight normalized areas with timing, tracking, and enhanced reconstruction. Tracking can report loss rather than silently claim success. | `app/product.php`, `app/processing.php`, `public/assets/studio.js` |
| 5 | Saved removal presets | Implemented named preset save, list, reuse, and delete. Empty until a user saves a preset. | `public/product-api.php`, `public/assets/pages.js` |
| 6 | Batch queue & output settings | Implemented multi-file uploads, queue priorities, cancellation, retry/reprocess, resolution/quality/audio settings, and naming patterns. Requires running processing workers. | `public/api.php`, `public/product-api.php`, `worker/queue.php` |
| 7 | Add your own watermark | Implemented image/video projects with layered logos, text, QR assets, position, resize, rotation, opacity, timing, and export. The single-project route supports images; the video-batch route is specifically for videos. | `modules/brand/app/engine.php`, `modules/brand/app/studio-export.php`, `public/brand/assets/app.js` |
| 8 | Watermark a video batch | Implemented saved batch workspaces, shared layouts, portrait/landscape/square variants, preview, export, and progress. | `modules/brand/app/batch.php`, `modules/brand/app/premium-batch.php`, `public/brand/assets/batch-studio.js` |
| 9 | Brand kits & saved styles | Implemented logo libraries, reusable brand-kit definitions, presets, and saved layouts. Starts empty until a brand is created. | `modules/brand/app/studio-api.php`, `public/brand/assets/studio-v3.js` |
| 10 | Fonts & animated logos | Implemented custom font/asset import, SVG and animated artwork handling, and lower thirds. Required Python/native rendering libraries must be installed. Font licensing remains the operator’s responsibility. | `modules/brand/app/premium-assets.php`, `modules/brand/bin/premium-media.py`, `public/brand/assets/premium.js` |
| 11 | Captions & subtitles | Implemented local transcription, supported language selection, English translation, editable SRT timing/text, and caption application. Local Whisper models are intentionally excluded from the source archive. | `modules/brand/app/premium-api.php`, `modules/brand/app/studio-api.php`, `modules/brand/bin/setup-transcription.py` |
| 12 | Smart placement & checks | Implemented local image/face/edge analysis, placement suggestions, and branded output quality tasks. Requires the local analysis libraries and worker. | `modules/brand/app/premium-tasks.php`, `modules/brand/bin/premium-media.py`, `public/brand/assets/premium.js` |
| 13 | Downloads & ZIP exports | Implemented protected individual output download, cleanup ZIPs, branded archives, and resumable media responses. Empty until processing succeeds. | `public/file.php`, `public/download.php`, `modules/brand/app/zip.php`, `modules/brand/app/premium-files.php` |
| 14 | Client review links | Implemented expiring guest links, optional passwords, one/two-version comparison, timestamp/drawn comments, optional download, and revoke. Client comparison requires completed MP4 exports. | `modules/brand/app/client-review.php`, `modules/brand/app/premium-api.php`, `public/brand/client-review.php` |
| 15 | Private reviews | Implemented invitations to an existing enabled account, review state, comments, and decisions. Media stays protected by review access checks. | `modules/brand/app/studio-api.php`, `modules/brand/app/studio.php`, `public/brand/assets/studio-v3.js` |
| 16 | Shared creative work | Implemented manager/editor/reviewer roles, folders, versioned publications, manager locks, private working copies, and unpublish. Original creative-team membership was independent of organizations; the workspace update adds organization-linked team administration while preserving legacy independent teams. | `modules/brand/app/premium-teams.php`, `modules/brand/app/premium-api.php`, `app/organizations.php` |
| 17 | Organizations & seats | Original create/join/remove/leave and shared-plan allowances existed. The workspace update adds creator/organization onboarding, organization profiles and roles, invitation lifecycle, and linked team management. New organizations receive five starter collaboration seats without paid rendering entitlement. Existing organization seat limits are preserved; grants/paid billing obey actual plan limits. | `app/organizations.php`, `app/ownership-v9.php`, `app/billing-v9.php`, `public/assets/workspaces.js` |
| 18 | Cloud delivery & integrations | Existing optional Google Drive OAuth/upload, S3/WebDAV delivery, signed webhooks and translation remain. New owner-managed private AWS S3/GCS profiles mirror original uploads and finished outputs from both engines, with queue/retry, authorized restoration and lifecycle deletion. Local working files remain; direct multipart upload and automatic complete derivative reconstruction are not included. Real provider setup/testing is required. | `app/cloud-storage.php`, `worker/cloud.php`, `modules/brand/app/google-drive.php`, `modules/brand/app/premium-integrations.php` |
| 19 | Account security | Implemented login/password flows, TOTP MFA, recovery codes, session/device revocation, CSRF protection, and permission checks. Remote signup and verified-email processing require working mail configuration when the administrator enables required email verification; deliberately disabling that policy permits signup without SMTP. | `app/security.php`, `public/api.php`, `public/product-api.php`, `public/assets/experience.js` |
| 20 | Notifications & support | Implemented in-app notifications, optional completion emails, customer/staff ticket lists, replies/statuses, and linked result diagnostics. A clear empty inbox is expected before real events. | `app/experience.php`, `app/experience-api.php`, `public/assets/experience.js` |
| 21 | Storage & retention | Implemented account storage accounting, unfinished-upload/temp/backup cleanup, recycle/purge controls for branded content, and source lifecycle retention. Free video retention is configurable; paid/complimentary policy differs. | `app/retention-v8.php`, `app/policy-v8.php`, `app/suite-storage.php`, `modules/brand/app/premium.php` |
| 22 | Plans & daily usage | Implemented daily/free and billing-period counters, reservations, organization shared allowance, plan cards, Stripe/Razorpay checkout, webhooks, invoices, renewals, cancellation, and subscription changes. Prices/merchant keys/webhooks require configuration. | `app/billing.php`, `app/billing-v9.php`, `app/billing-lifecycle.php`, `public/assets/pages.js` |
| 23 | Chrome companion | Implemented extension upload, restricted revocable pairing token, resume, and queue actions. Unpacked install is supplied; store publication needs your developer account and approval. | `extension/manifest.json`, `extension/uploader.js`, `public/extension.php` |
| 24 | Saved automatic workflows | Implemented saved cleanup/repair/branding/caption/export-format workflows with durable run state and recovery. Caption steps require a local model; branding steps require a saved project. | `app/workflows-v8.php`, `app/workflows-v9.php`, `app/batch-autofinish.php`, `public/assets/v8.js` |
| 25 | Unified project timeline | Implemented searchable activity from owned uploads, cleanup work, and branded exports. Empty until the account has activity. | `app/v8-api.php`, `public/assets/v8.js` |
| 26 | Recover interrupted uploads | Implemented stored upload identities, offset/chunk checks, pending-upload discovery, and resume after the user reselects the same file. | `public/api.php`, `app/v8-api.php`, `public/assets/v8.js`, `public/assets/studio.js` |
| 27 | Account data requests | Implemented personal-data export, deletion request, admin review/preflight, ownership checks, durable erasure jobs, and transfer ownership. Deletion is a separate explicit operation. | `app/privacy-api.php`, `app/privacy-v9.php`, `app/ownership-v9.php`, `public/assets/v8.js` |
| 28 | Audio care | Implemented loudness normalization, peak limiting, timestamp/offset repair, and optional denoise in saved workflows. Lost/clipped source detail is not reconstructable. | `app/video-care.php`, `app/workflows-v9.php`, `bin/video_health.py` |
| 29 | Complimentary company access | Owner-only personal/organization grants now support finite shared monthly counts or unlimited counts, seats, storage, per-member cross-engine concurrency, media limits, expiry, reason and revocation. Underlying paid access is preserved. Separate owner-triggered validation accounts get explicit free grants; no universal default password is shipped. | `app/saas-owner.php`, `app/owner-grants.php`, `app/product.php`, `public/assets/saas-console.js` |
| 30 | Folder automation & workers | Implemented approved server-side folder roots, stable-file discovery/import, saved workflows, supervisor, workers, recovery, and capacity controls. A browser cannot substitute for a host background process. | `worker/suite.php`, `worker/queue.php`, `app/hosting-tools.php`, `app/operations.php` |
| 31 | Operations & backups | Implemented queue/disk/customer metrics, retries, operational policy, cleanup, combined record/media backups, restore safeguards, and launch checks. Backup/restore must be validated on the chosen host. | `app/experience.php`, `app/operations.php`, `app/release.php`, `public/assets/experience.js` |

## Additional requested SaaS work in release 20261202.2

| Capability | Implemented behavior | Source evidence |
|---|---|---|
| Landing-page remodel | More substantial workflow, product, creator/team, batch and delivery sections; real configured plans and working entry actions. No fabricated usage statistics or customer logos. | `public/index.php`, `public/assets/revupix-site.css`, `public/assets/site.js` |
| Multiple themes | Paper and Ivory light themes, Midnight dark, owner default, personal browser selection and embedded-editor synchronization. Existing logo/color/font configuration remains available. | `public/assets/saas-themes.js`, `public/assets/saas-themes.css`, `app/brand-settings.php` |
| SaaS owner workspace | Nine connected sections for overview, accounts, grants, email, payments, cloud, appearance, processing and general site settings. Sensitive actions require the actual owner and current-password/MFA checks. | `app/saas-api.php`, `app/saas-config.php`, `public/assets/saas-console.js` |
| Customer provisioning | Personal creators, new organizations and members/admins of existing organizations, with seat checks and linked teams. Ordinary organization admins never become platform owners. | `app/saas-owner.php`, `app/organizations.php` |
| First-login security | One-time displayed generated/custom temporary passwords, mandatory replacement before protected APIs, token/session revocation and editor-hash synchronization. | `app/saas-auth.php`, `app/bootstrap.php`, `public/assets/studio.js` |
| Validation workspaces | Explicit owner action creates one personal creator and two organizations with separate admin/creator logins: five accounts in total. Repeated setup creates no duplicates. | `app/saas-owner.php`, `bin/create-demo-workspaces.php` |
| Configurable email/payments | Gmail/custom SMTP, encrypted secrets and a transport test; Stripe and Razorpay keys, webhook addresses and price-read checks; merchant/inbox acceptance remains necessary. | `app/saas-config.php`, `app/operations.php`, `app/billing.php` |
| Real parallel execution | Separate cleanup job processes plus the branding pool, cross-engine account concurrency, owner-adjustable worker counts and separate long-running cloud/account maintenance. | `worker/queue.php`, `worker/cleanup-job.php`, `worker/cloud.php`, `worker/maintenance.php`, `app/scheduler-v8.php` |
| Connected recovery | Backup format 9 includes SaaS/cloud records. Restore preserves current cloud identities/credentials, refuses unsafe catalog rollback, holds cloud work until revalidation, and requires media for active cloud recovery. | `app/operations.php`, `app/cloud-backup.php` |
| Exact database handoff | Incremental SQL specifically for `u328475485_watermark`, guarded additive schema, transactional organization backfill, final diagnostics and reproducible source hashes. | `database/u328475485_watermark_update.sql`, `bin/build-update-sql.py` |

## Original gaps addressed by this update

1. No connected choice between a personal creator workspace and organization setup.
2. Organization profile/settings and membership roles were absent from the main product.
3. Pending invitations lacked practical management such as revoke and resend; invitation sign-in return routing was incomplete.
4. Creative-team membership and organization membership were presented as disconnected features. Existing organizations now receive a real General team; existing independent creative teams remain independent. Removing a member revokes linked publications and team access without deleting the account or its personal source files.
5. Worker information could differ between the top bar and Operations because their refresh behavior differed.
6. Administration, support, tools, and billing surfaces gave little guidance when an account had no activity.
7. Five stray application-root endpoints used incorrect relative includes instead of canonical public endpoints.
8. The uploaded tree contained nested copies of the whole project; an overwrite package must contain the actual runtime tree and preserve private configuration/media.
9. Personal-data export now includes the new workspace profile, the account’s own memberships and its addressed organization invitations, with tokens and other invitees excluded.

## What still needs deployment or real-service validation

| Remaining item | What must be done | Completion evidence |
|---|---|---|
| Database migration | Apply the combined workspace/SaaS/cloud update to the existing Revupix database and rerun it once to confirm idempotency. Keep existing users/media/settings. | SQL reports `UPDATE COMPLETE 20261202.2`, `committed=1`; owner/creator/organization screens load and rerun makes no duplicate members/teams. |
| PHP/MySQL integration | Run actual creator signup, org setup, invitation acceptance, role changes, archive/restore, and member removal against the hosting database. | Two or more separate accounts demonstrate the intended permissions and rejected unauthorized actions. |
| Background processing | Configure PHP CLI, FFmpeg/FFprobe, Python libraries, and the unified worker; confirm host permits persistent processes or the documented supervisor setup. | Supervisor, cleanup, and branding health are fresh; a real image and video finish successfully. |
| Email | Configure SMTP sender/authentication/TLS and confirm inbox delivery; test verification, password reset, invitation, and completion notices. | Real test message and auth/invitation links work from a second session. |
| Billing | Configure actual priced plans and Stripe/Razorpay credentials/webhooks, or deliberately use owner-granted company access. | Sandbox checkout, signed webhook, plan/seat update, invoice, cancellation, and refund scenarios reconcile. |
| Local captions and advanced assets | Install the appropriate local Whisper models and image/font/SVG libraries. | Short local speech transcription and an SVG/custom-font export complete on the server. |
| Cloud services | Configure each intended private S3/GCS bucket and optional delivery connector; test permissions, upload/download, credential rotation, retry and lifecycle deletion. | Source/output copies are private; missing staging copies restore with matching checksums; wrong-account access fails; deletion errors remain visible. |
| Production URL and policy | Save the final HTTPS public URL, business identity, contact/support and refund policy, and approved folder paths. | Login/email/review/payment callback links resolve to the correct site and public pages show your real details. |
| Backup recovery | Make a media-inclusive backup and perform a restore rehearsal on an isolated staging copy. Keep cloud catalogs current; arbitrary older or metadata-only cloud recovery is deliberately refused. | Accounts, encrypted configuration, sources and outputs survive; sessions are invalidated; cloud operations stay held until owner revalidation. |
| Chrome store listing | Optional publication of the supplied companion extension. | Approved listing URL saved in Administration; unpacked installation can be used beforehand. |

No merchant keys, email credentials, caption models, successful payments, or customer activity are invented by the code update.

## Checks performed on the final source

- All 27 canonical browser JavaScript files passed `node --check` after the SaaS update.
- All 31 catalogue destinations resolved to a main route, an accepted embedded-editor route, or the supplied extension page.
- All 39 static JavaScript/CSS references across the main studio, landing page and embedded editor pointed at existing files; five root redirects preserve the canonical request contract.
- Fifteen Node suites passed, including the existing eleven regressions and the new SaaS frontend, cloud source, incremental SQL and schema-index suites.
- Detailed new checks include 62 SaaS frontend contracts, 40 cloud source contracts, 38 SQL source/safety contracts and 31 index-readiness contracts. Existing checks include 33 workspace contracts and 10 authentication-return cases.
- The generated SQL matches the canonical migration definitions: 32 added columns, five added indexes, three new tables, 83 relevant final columns and 15 final indexes.
- The original 16 embedded-editor asset files in `public/brand/assets` matched their `modules/brand/public/assets` counterparts. Updated files in either tree must remain synchronized.

These are source and JavaScript checks. They do not replace the hosted validation above. The current report is `docs/VALIDATION_SAAS_20261202.md`; the earlier `VALIDATION_20261202.md` records the first workspace-only release.

## Capabilities not included in this scope

SAML/SCIM enterprise identity, automatic worldwide tax/VAT handling, translations for every market, multi-region failover, direct multipart cloud upload and automatic reconstruction of every derived media cache are not implemented by this release. A formal security, accessibility or legal compliance assessment is also not implied by source review. These require a separately defined scope if your launch needs them.

## Test isolation

Many historical PHP tests explicitly require the database name `watermark_remover_v2_dev` and a server at `http://127.0.0.1:8097/`. Some create/delete fixtures, restore backups, or change settings and depend on JSON fixtures from earlier suites. Run them only against an isolated development database. Do not run reset/restore tests against your existing production data.
