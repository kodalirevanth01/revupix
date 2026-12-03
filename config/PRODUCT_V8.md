# Watermark Studio v8

This release replaces the previous weekly allowance and 20-video retention rules.

## Usage and storage

- Free accounts receive **10 successful source videos per email per day**, resetting at **00:00 Asia/Kolkata**. Admin can change the default or an individual override. Optional shared-IP limits are disabled by default.
- Queued videos reserve a credit. Success consumes it; failure/cancellation releases it. Reprocessing a retained source, branding its cleaned result, and exporting several formats do not charge the same source again. Images and previews use no video credit.
- Free accounts retain **10 completed source videos across cleanup and branding**. FIFO uses original upload time. Removal includes the app's uploaded source, cleaned result, related branded copies/exports, temporary archives and review access. Files on the customer's computer are untouched.
- Active jobs and automatic workflows protect their source temporarily. The oldest protected family delays the sweep; newer families are not substituted for it. Downloads show the next video due for deletion and in-app reminders warn when the workspace approaches capacity.
- Paid and complimentary accounts have **no automatic video-count or video-age expiry**. This means unlimited retained video count, not unlimited physical disk space. Account storage capacity, temporary ZIP expiry, user deletion and inactive-upload cleanup still apply. The free policy resumes when entitlement ends.
- The first existing administrator becomes the product owner. New installations create their initial administrator as owner. Owners and administrators have unlimited processing credits; ordinary creators are used for quota validation.

## Complimentary company access

In Administration → Users & teams, the **product owner** can grant an organization plan, seats, an audit reason and access duration. Zero days means no expiry. All company members receive the selected paid plan's features, monthly allowance and retention policy without a checkout or charge. It does not cancel an existing external subscription. Revoking the grant restores any valid paid subscription, otherwise the free policy. Password confirmation and the existing MFA confirmation rules apply.

## Completed additions

| Addition | Behavior |
|---|---|
| Automatic workflows | Snapshot saved branding layers and visual settings, audio preferences, optional local captions and original/landscape/portrait/square exports. Runs advance durably after cleanup and survive coordinator restarts without duplicate exports. |
| Unified timeline | Search upload, cleanup, workflow and branded-export activity in one customer-scoped view. |
| Upload recovery | Discover unfinished uploads after restarting the browser; reselect the same local files to resume. Cleanup uploads use file identity plus owner/batch checks and verify every saved chunk against the reselected local file, and branding upload offsets reconcile with actual temporary files. Browser permissions prevent silent reopening of ordinary file selections. |
| Retention reminders | Show saved count and the oldest family due for removal; send a deduplicated in-app notice near capacity. |
| Plan processing limits | Configure duration, longest video edge and combined concurrent task limits. Branding exports also validate requested output dimensions. |
| Audio care | Automatic timestamp repair, loudness normalization and output peak limiting; optional gentle noise reduction in saved workflows. Advisory audio levels inspect the first 30 seconds. Existing clipped detail or missing sound cannot be reconstructed. |
| Account data requests | Password-confirmed JSON export of account/project/media/usage/invoice records and a tracked deletion-request/review panel. Requests do not automatically cancel billing or permanently erase accounts; operators review team ownership, billing, active work and backups. Media downloads remain separate. |
| Fair queue and metrics | One dispatch candidate per customer, combined engine concurrency caps and per-customer attempt/failure/wall-clock processing metrics for the last seven days. Metrics are not CPU billing. |

The landing page and tool directory share 31 feature entries. Existing removal, repair, visual quality checks, live processed-frame previews, branding, captions, reviews, teams, subscriptions, backup, support and integrations remain available.

## Validation

Local integration checks cover daily reservations and resets, quota denial, failure release, reprocessing, owner grant authorization, company inheritance, FIFO deletion, active-family protection, paid/complimentary retention, upload identity, account isolation, data exports and deletion requests. Actual FFmpeg/Python runs validate automatic sample cleanup, video/audio repair, local caption tasks, saved branding and three output formats. Security and payment lifecycle tests use isolated development fixtures; merchant tests do not make real charges. Full backup/restore is exercised against the development database.

## Deploy

Use `watermark-studio-v8-hosting.zip` and its SHA-256 file. Read `DEPLOY_HOSTING.md`. Existing v7 installations run `php bin/migrate-v8.php` after a full backup and stopping workers; restart the unified supervisor afterward. The migration changes free defaults once and preserves later admin edits. New installs and hosting initialization include the migration automatically. Restore v8 backups into v8; earlier archives require their matching old installation before upgrading.

Hosting/domain, public business details, SMTP, merchant keys/prices, gateway webhooks and Chrome Web Store publication remain operator configuration. Bundled platform binaries, local caption models and optional media libraries are excluded from the source ZIP and must be installed on the host. Linux/Docker deployment must be smoke-tested on the chosen server; this release was executed on Windows/Laragon.
