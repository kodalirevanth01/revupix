# Revupix · By Revuteck

## Current release: 20261203.1

Start with **[START_HERE_MEDIA_FIX_20261203.md](START_HERE_MEDIA_FIX_20261203.md)**. This release addresses media-process diagnostics and upload recovery, includes the MariaDB-compatible PHP queries, and supplies a read-only hosting diagnostic. It retains the previously prepared creator/organization/team flow, owner account provisioning and grants, three themes, SMTP/payment configuration, private S3/GCS mirrors and parallel worker controls. FFprobe and FFmpeg must still be installed and executable on the host.

**No new database migration is required for this media fix.** `database/u328475485_watermark_media_diagnostics.sql` is read-only. If the independent SaaS/cloud upgrade is still pending for the supplied MariaDB export, use `database/u328475485_watermark_phpmyadmin_update.sql` as described in `START_HERE_20261203.md`. Merge the source ZIP into the existing application root and preserve private configuration, encryption keys and live media. These instructions supersede the historical installation notes below. See **[the complete pending-feature audit](docs/SAAS_PENDING_FEATURES_20261203.html)** and `docs/VALIDATION_MEDIA_FIX_20261203.md`; PHP/database/browser/provider acceptance still needs to run on the host.

Open **Administration → Brand & website** to publish the product name, website and studio logos, browser icon, featured photograph, social share card, colors, fonts and public website copy. The editor previews changes, supports reverting individual images or restoring the supplied Revupix kit, and checks for conflicting edits by other administrators. It stores branding in MySQL alongside the other settings, so private application backups preserve the published branding. Revuteck attribution appears in the website, studio and outgoing messages.

**Administration → Product** controls the free allowance, the early warning threshold and outbound email. Customers receive an alert at 80% of their completed video allowance by default and another when it is exhausted. The alert subjects and messages are editable under **Brand & website → Allowance alerts**. The application also alerts free customers when their daily or saved-video limit is lowered. Set the early warning percentage to 0 to keep just the exhausted-allowance and limit-change alerts. Email follows the existing verified-address and **Account → Email notifications** preference. In-app notifications remain available to the customer.

SMTP identity, server, port, mode and password are editable on the same Product screen. For hosted installations enter the sender credentials there. Blank password fields preserve the current secret. The release archive contains no mailbox credentials.

Current archive: `Revupix_Media_Fix_FULL_CODE_20261203_1.zip`. Keep the existing installation folder and configured database; follow the current guide for the supported overwrite.

## Watermark Studio 8.5 account controls

## Account controls and recovery

In **Administration → Accounts & companies → Free limits**, select a creator. Set the daily free video allowance to any whole number from 0 through 2,147,483,647, or select **Unlimited free videos per day**. A blank field inherits the site default. You can also set how many finished videos this free account keeps. For saved videos, 0 removes the count cap. Storage capacity and the free video duration/resolution limits still apply. The shared IP limit, when enabled, has a separate per-account exemption. Usage counters continue to track completed videos through changes.

Paid and owner-granted company plans keep their count exemption. When access ends, customers receive a download window before free retention resumes. The default is seven days and can be adjusted in Administration. The worker protects assets used by active exports, including intros, outros and layers.

Account holders request deletion in their account settings. The administrator reviews dependencies and authorizes erasure. Organization and creative-team ownership can be transferred to an accepting member. A completed erasure prevents old backups from reintroducing that customer. Keep the private storage/privacy directory with the installation and make a new backup after processing deletions.

Failed automatic workflows can resume after the failed step. Billing includes provider-specific plan and seat changes, and replacement authorization for eligible recurring mandates. See the hosting guide for verification with your merchant account.

Open the workspace to clean a batch, add watermarks, create subtitles, review media and download results. These tools share a single studio navigation with mobile menu support.

In a completed batch, select a ready result to play the cleaned video or view the cleaned image. Use Previous and Next to review the other ready results. Download one file or choose Download batch ZIP to save the ready outputs together.

Drop a group of files to start automatic cleanup and video repair. In an existing batch, choose **Process all files** once. When credits run out, uploaded files wait for the next allowance while the worker is running.

Start with [Local recovery and startup](LOCAL_RECOVERY.md) for the corrected media engine, launcher and retry controls.

V8 adds **10 free videos per email per day**, **10 retained free videos in FIFO order**, unlimited retained-video count on paid/complimentary plans, and owner-only free company grants. It also adds automatic saved workflows, unified activity, restart upload recovery, audio care, personal data requests and fair queue metrics. Read **[PRODUCT_V8.md](PRODUCT_V8.md)**. The current distribution is `revupix-8.6-hosting.zip`.

The redesigned product website and studio share a searchable feature catalogue, clear **Remove → Repair → Brand → Deliver** navigation, and sign-in links that return to the requested tool. See **[PRODUCT_V71.md](PRODUCT_V71.md)** for this release, validation and visual asset provenance. The v7.1 notes describe the previous design release.

One SaaS product for automatic watermark removal, supported video repairs, branding, captions and delivery. Both former applications share an account, subscriptions, daily free video credits and storage. Start with **[UNIFIED_V7.md](UNIFIED_V7.md)** for the merged workflow, migration, backup, validation and hosting notes. The local URL remains `http://localhost/watermark-remover/public/` for compatibility.

The sections below document the cleanup engine retained within the unified product.

Glossy product website and automatic creator studio: upload files, detect supported watermarks, apply video care, watch actual processed frames, then download verified results. See [VIDEO_CARE.md](VIDEO_CARE.md), [VALIDATION_V6.md](VALIDATION_V6.md) and [DEPLOY_HOSTING.md](DEPLOY_HOSTING.md).

V6 adds automatic visual quality checks with a conservative retry, optional completion emails and in-app notifications, delayed queue retries and workload controls, abandoned-upload and backup retention, video-linked support, an operations dashboard, TOTP two-factor sign-in, subscription invoices/refund handling, and project search/labels. See [OPERATIONS_V6.md](OPERATIONS_V6.md) for controls, defaults and limits.

PHP 8.3 + MySQL 8, running on Laragon with FFmpeg and Python/OpenCV workers. A public product website and private studio for uploading, reviewing and cleaning batches of images and videos.

For hosting, start with **[DEPLOY_HOSTING.md](DEPLOY_HOSTING.md)**. It covers Docker Compose and native Linux, secrets, initial administrator setup, backups, migration and final merchant/email checks.

## Open the application

- Website: http://localhost/watermark-remover/public/
- Studio: http://localhost/watermark-remover/public/app.php
- Chrome companion: http://localhost/watermark-remover/public/extension.php
- Executing installation: `C:\laragon\www\watermark-remover`
- Source workspace: `C:\Users\revut\OneDrive\Documents\New project\watermark-remover`

Start Apache and MySQL in Laragon. Run `start-watermark-remover.cmd` to open the studio and ensure the supervised worker is running. Existing accounts and uploaded media are preserved during the upgrade. Sign in with your existing account; sessions may need a fresh sign-in after migration.

## Automatic creator workflow

1. **Upload:** Select Images or Videos on the website, then choose or drop files. The username/email/password popup retains the selection; existing users sign in. Nothing uploads before authentication. Uploads use resumable 4 MB chunks and start processing as each file finishes uploading. Keep the tab open until all uploads finish.
2. **Automatic finishing:** No repair switches or region selection is required. The worker verifies a supported corner sparkle across sampled frames, checks video health, normalizes playback/audio timing, applies appropriate cleanup and decodes the full output before completion. The studio shows actual processed frame samples, frame counts and Detect → Repair → Clean → Verify stages. Previews are sampled, not a real-time feed of every frame.
3. **Download:** Results appear individually. Compare original and cleaned media, read the automatic processing report, or download the batch ZIP. Optional Fine-tune retains presets, multiple areas, short previews, tracking and output settings.

No reliable detection means no guessed removal area: video care still runs and the result is marked “Watermark not detected.” Detection supports consistent sparkle-style corner marks, not every text logo or invisible provenance. On the supplied portrait sample, multi-frame verification found the expected bottom-right sparkle in 3 of 4 samples. Cleanup estimates surrounding pixels; texture changes may remain.

## Included features

| Area | Functionality |
|---|---|
| Detection | Automatic multi-frame verification of supported corner sparkles; confidence, no-match report and optional correction |
| Presets | Named positions and output settings, reusable across batches |
| Areas | Up to eight normalized rectangles per file/batch, with optional start/end times |
| Preview | 1–10 second preview API; 3/5/10 second studio controls; up to 720 px preview height |
| Comparison | Synchronized original/result video playback, original/cleaned audio selector, preview offset handling and zoom |
| Video care | Automatic opening 30-second health scan and timing repair, audio shift/resampling, brightness deflicker and static-patch stabilization |
| Cleanup | FFmpeg delogo for standard video; OpenCV Telea/NS reconstruction for images and enhanced video |
| Motion | Template tracking sampled around five times per second, interpolated per frame; fails when tracking is lost |
| Batch | Selected files, priority, cancellation, reprocessing and ZIP64 downloads |
| Output | Compact/high/maximum quality, source/720/1080/2160 height, preserved/AAC/muted audio, suffix and filename pattern |
| Accounts | Registration, verified email for remote video processing, password reset/change, session revocation, admin account creation |
| Plans | Configurable free quotas, personal/organization monthly plans, seat-based or flat plan pricing, manual grants |
| Billing | Stripe and Razorpay hosted checkout, provider price validation, signed webhooks, canonical subscription and paid-invoice verification, cancellation |
| Teams | Owner-managed email-bound invitations and seat limits; individual media remains private |
| Administration | Global and individual limits, account status, password resets, activity log, encrypted gateway/email secrets and launch checks |
| Operations | Worker recovery/supervision, approved folder import, database/media backups and restore |
| Browser | Manifest V3 Chrome companion for uploading, presets, detection and queueing with a restricted revocable key |

Filename patterns support `{original}`, `{suffix}`, `{index}` (stable file ID), and `{date}` (UTC completion date). Output extensions are MP4 or PNG. ZIP entries include a file-ID prefix to prevent duplicate names.

## Retention and usage

Free accounts receive **10 video credits per email per day** by default. The allowance resets at midnight in Asia/Kolkata. Administrators can change the daily allowance and optionally enable a shared daily IP allowance. IP enforcement is off by default. When enabled, its default is 10 videos per IP per day, and each video needs an available credit in both allowances.

The studio shows completed videos, reserved credits, remaining credits, the daily allowance and the next reset. Queueing a new video reserves one credit for that day. Its first successful render settles the reservation, even if it finishes after midnight. Cancellation or final failure releases the reservation. Retrying a completed source, previewing a result and processing an image use no additional video credits. Deleting a completed video leaves that day’s usage in place.

Paid video allowances follow the billing period. An organization shares its allowance, and per-seat plans multiply the allowance by the seat count. Administrators can set individual free-video and storage limits. Only the product owner can grant a company complimentary paid-plan access and choose its seats and optional expiry. Administrator accounts are exempt from video quotas.

Free accounts keep **10 completed videos** by default. When another video finishes, the worker removes the completed video that was **uploaded first**, deleting its uploaded source, cleaned result and linked branding exports together. Active work can delay removal. Administrators can change the free retention count and enable age-based expiry. Age-based expiry is off by default.

Active paid plans and owner-granted complimentary plans have **no retained-video count cap or automatic age expiry**. Storage limits still apply. The default account storage allowance is 20 GiB, with individual overrides available. Allow additional server disk space for processing, previews, ZIP downloads and backups. Operators configure backup retention separately.

## Configure billing

Open Admin → Billing & plans. Enter your own Stripe/Razorpay keys and webhook secrets, then configure monthly plan prices and matching gateway IDs. Secret fields are write-only and encrypted using `config/app.key`. Leaving a secret blank keeps its current value. Enable gateways separately. Both may be available simultaneously.

- Stripe: create a monthly recurring Price with matching currency/amount, enter its `price_...` ID. Set the webhook endpoint to `PUBLIC_URL/webhook.php?provider=stripe`. Subscribe to checkout completion, invoice paid/payment failure and customer subscription updates/deletion. The implementation pins Stripe API `2026-10-28.endive` and handles invoice subscription references in `parent.subscription_details`.
- Razorpay: create a monthly Plan with matching amount/currency, enter its `plan_...` ID. Set `PUBLIC_URL/webhook.php?provider=razorpay`. Subscribe to subscription activation, charged, pending, halted, cancelled and completed events. Hosted subscriptions are created for up to 120 monthly cycles.
- Activate the available payment methods in each merchant dashboard. UPI, cards and other recurring methods depend on gateway, country and merchant eligibility; the application does not promise every method for every merchant. Stripe UPI availability should not be assumed for an India-based merchant account.
- Price values use minor units: INR 499.00 = `49900`. A zero-priced plan is intentionally unavailable for online checkout until configured. Create a new plan rather than changing a plan that already has subscriptions.
- Test first using gateway test keys and matching test plans. Configure a publicly reachable HTTPS webhook URL. Localhost alone cannot receive provider callbacks.

No payment credentials are bundled. Tests used signatures and controlled provider fixtures, not live provider purchases. Real test-mode checkout, email delivery and renewal/cancellation must be validated with your merchant accounts before launch. Refund decisions are made in the gateway dashboard; automatic refund-based entitlement revocation is not included. An administrator can revoke a manual plan grant if appropriate.

## Accounts, teams and email

Registration is available locally without email delivery. Remote registration requires SMTP configuration. Choose SMTP in Admin → Product settings and enter host, port, username, password and sender. TLS is required. `log` mode writes private test messages to `storage/mail`; it must not be used as live delivery.

Create an organization from Organization, then invite an account's exact email. A link can be copied or optionally emailed. Joining checks the matching account, invitation expiry and available seats. Only the owner can manage members or purchase a team plan. Invitations do not expose other members' files. Admin → Users & teams provides individual limits, status, password reset and manual personal/organization grants.

## Chrome companion

Download `public/downloads/watermark-remover-extension.zip`, extract it, then choose **Load unpacked** in `chrome://extensions` with Developer mode enabled. Open Account → Create extension key in the website, then connect the extension to the displayed server URL and key.

The extension requests only its selected server origin, uploads only chosen local files, and keeps the token in Chrome session storage (cleared at browser restart). Tokens expire after 90 days and can be revoked. No history permission, content injection or remote JavaScript is used. Keep the uploader tab open until uploads finish. Automatic cleanup is the default and requires no preset. Advanced extension options can upload for manual review or apply a saved preset. The extension is packaged and integration-tested with simulated Chrome permission/storage APIs and the real PHP API. Store installation/publication has not been performed. Chrome Web Store publication requires your developer account and review; set the real listing URL in admin after publication.

## Worker and folder imports

`bin/worker-supervisor.ps1` starts the worker hidden through the launcher, prevents duplicate supervisors and restarts a failed worker after 15 seconds. `bin/enable-autostart.ps1` installs a current-user Startup entry named **Watermark Remover.vbs**. It runs at Windows sign-in after restart and waits/retries until MySQL is available. Laragon Apache/MySQL must also be started (or configured to start with Windows). It does not start an unrelated Laragon application.

To stop supervision, create `storage/supervisor.stop` and `storage/worker.stop`; the worker exits between jobs. Remove the supervisor stop file before restarting. A crashed worker recovers interrupted jobs with a bounded retry count. Render-time progress refreshes its heartbeat. Logs are in `storage/logs`.

For imports, add specific server directories to Admin → Folder imports → Approved roots, then connect a subfolder to an account. A preset ID is optional. New supported files stable for 15 seconds are copied once, checked about every 30 seconds, and optionally queued. Original watched files are never deleted. Owners can pause/disconnect their imports in Account.

## Backups and restore

Admin → Backup & restore queues records-only or records-plus-media ZIP backups in private `storage/backups`. Download and protect them: they contain password hashes, configuration secrets and the encryption key. Restore requires the current admin password and typing `RESTORE`, rejects unsafe ZIP paths and incompatible formats, makes a rollback backup, restores database/media and invalidates sessions/device tokens. A records-only restore expires media records; reupload files when needed. For an imported archive, place it in `storage/backups/import` on the server and enter its filename in the import dialog.

The upgrade backup under `C:\laragon\backups\watermark-remover` is a separate full pre-v2 deployment snapshot. Preserve it for rollback; it is not the same format as the v2 application's backup/restore ZIP.

## Fresh installation and secure deployment

1. Use PHP 8.3+ with PDO MySQL, cURL, OpenSSL, fileinfo, mbstring, sessions and enabled `proc_open`; MySQL 8; FFmpeg/FFprobe with libx264/delogo; Python 3.10+ with NumPy/OpenCV. PHP GD is used by the acceptance fixtures, not the processing pipeline.
2. Copy the source folder. Configure `config/example.php` for executable paths and database credentials. Run `php bin/install.php` to create the schema/private local config and all migrations through v6. Existing installations run `php bin/migrate-v6.php` after a backup. The migration is idempotent.
3. Serve **only `public/`** as the web document root. The Laragon parent `.htaccess` also blocks private paths when accessed through `/watermark-remover/public`. Do not put `storage`, `config`, test fixtures or backups in a public static directory.
4. Create the initial administrator in the studio. Local Laragon supports direct localhost setup. On hosting, open the studio over HTTPS and follow its instructions to create the verification file in the private `config/` folder. See [the hosting guide](DEPLOY_HOSTING.md) for File Manager and terminal setup. Provision HTTPS and a restricted runtime database account. Migration and restore need DDL permissions. Configure the public URL, SMTP, mandatory HTTPS and trusted proxy IPs for your deployment.
5. Use `deployment/nginx.conf.example` and `deployment/watermark-remover.service` as templates for a Linux server. Replace the example domain, certificate, PHP socket, account and paths. Give PHP/worker write access to storage and to the encryption key when restoring. Use OS filesystem quotas and a backup lifecycle for hard disk controls.
6. Run `php bin/release-check.php`. Confirm access from another computer, real SMTP messages, signed gateway test events, payment renewals/cancellation and backup recovery. Add the operator's business identity, support contact, refund policy and applicable terms before accepting live customers.

No public domain, hosting account or merchant credentials have been supplied. The local release does not expose your computer to the internet. Public hosting, live checkout, SMTP and Chrome Web Store publication require those owner-controlled settings.

## Processing limits

Up to 100 files per batch, 2 GB each, 50 megapixels and six-hour videos. Still PNG/JPEG/WebP and MP4/MOV/WebM/MKV/AVI inputs; PNG images and H.264 MP4 outputs. Audio is copied when compatible or encoded to AAC. SDR media is supported; there is no color-managed HDR pipeline. Enhanced/tracked video uses CPU OpenCV and exports at the decoded average frame rate, so variable-frame-rate timing may change. Enhanced mode is local reconstruction, not a neural GPU model.

Cleanup estimates nearby content; it cannot recover the true hidden scene. Detailed areas may look soft or smeared. Sparkle detection can select the wrong bright shape; tracking can lose marks during occlusion or fast motion. Review a preview. The app targets visible marks and does not remove invisible SynthID/provenance. Use media you own or have permission to edit. This is an independent product, not affiliated with Google.

## Verification and source references

See `VALIDATION_V3.md` for the current release checks and limits; `VALIDATION_V2.md` is historical. `tests/v2.php` and billing/extension fixture tests refuse to modify any database except `watermark_remover_v2_dev`. Never point them at production. `bin/package.py` builds source and extension ZIPs while excluding private config, encryption key, media, sessions and fixtures.

Primary references: [FFmpeg delogo](https://ffmpeg.org/ffmpeg-filters.html#delogo), [OpenCV inpainting](https://docs.opencv.org/4.x/df/d3d/tutorial_py_inpainting.html), [Stripe Checkout](https://docs.stripe.com/api/checkout/sessions/create), [Stripe webhooks](https://docs.stripe.com/webhooks), [Stripe invoice structure](https://docs.stripe.com/api/invoices/object), [Stripe UPI](https://docs.stripe.com/payments/upi), [Razorpay subscriptions](https://razorpay.com/docs/api/payments/subscriptions/create-subscription), [Razorpay webhook validation](https://razorpay.com/docs/webhooks/validate-test), [Razorpay payment methods](https://razorpay.com/docs/payments/subscriptions/supported-payment-methods), [Chrome permissions](https://developer.chrome.com/docs/extensions/reference/api/permissions), [Chrome session storage](https://developer.chrome.com/docs/extensions/reference/api/storage), [Chrome publication](https://developer.chrome.com/docs/webstore/publish).
