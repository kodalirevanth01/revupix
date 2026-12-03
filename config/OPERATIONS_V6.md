# Watermark Remover v6 operations

## Automatic quality checks

Successful renders receive sampled source/output comparisons (up to four video frames). The checks look for a remaining supported sparkle watermark, severe changes outside the selected area and a conspicuous new rectangular boundary. When a supported mark remains, the worker may expand the already detected area slightly and render once more. It keeps the retry only if the signal improves without adding issues; otherwise it restores the first result. The complete final video is decoded before success and charging. Actual cleaned thumbnails replace source thumbnails in result cards.

These are conservative OpenCV heuristics, not a general perceptual model. Subtle defects, unsupported logos, missing motion and lip-sync errors can remain. Reports distinguish clear samples, review recommended and checks unavailable. Admin → Operations controls checks and the single quality retry. Customers do not need to select a mode.

## Queue and notifications

One locked worker processes jobs serially. Operations controls encoder threads (default 4), queue pause, minimum free disk space (1 GB), maximum attempts (2 total) and initial transient-retry delay (30 seconds). Delays grow exponentially. Cancellation and permanent media errors do not retry. Reserved credits stay reserved during a retry and release on terminal failure. Delayed jobs do not delay other eligible jobs. Existing crash recovery remains in place.

The studio shows each customer's eligible queue position without exposing other customers' filenames. The live frame display remains available while rendering. Operations shows server backlog, worker status, recent failures, render durations, disk breakdown, support backlog and exhausted email deliveries.

A finished batch generates one in-app notice per processing run, after uploads and active jobs finish. Batch-upload markers prevent notifications between files; abandoned markers expire after two hours. Email is off by default and only sends for opted-in, verified, active accounts. Configure SMTP in Administration; development log mode writes private mail files. Failed sends retry up to five times. Operations can retry exhausted deliveries after SMTP is fixed. A crash between SMTP acceptance and recording delivery can cause a duplicate email; in-app events are deduplicated.

## Storage policies

The existing latest-20-cleaned-videos policy still removes older outputs and uploaded sources. Removing a video never restores its used credit.

Additional defaults are editable in Operations:

| Item | Default policy |
| --- | --- |
| Incomplete uploads | Remove after 72 hours without upload activity |
| Ready, failed or canceled media | Remove after 14 days of inactivity; 0 disables this rule |
| Recognized temporary files | Remove after 48 hours |
| Application backup ZIPs | Keep at least the newest 5; remove older unpinned backups only after 30 days |

Cleanup skips active jobs and locked uploads and checks resolved filesystem boundaries. Unrecognized files are left alone. Pin important backups in Administration → Backup & restore. Backups created outside the application's private backup directory need a separate operator policy. Completed images are not included in the 20-video count.

Backups include account security, notifications, support conversations and invoice records. Restore clears unfinished authenticator enrollment, invalidates sessions/device tokens and turns restored pending email deliveries off to avoid replaying historical mail. Backups include the encryption key and must be protected like credentials.

## Support and projects

Report issue on a result creates a private ticket containing processing metadata. Customers and administrators can reply and update its status. Administrators use Support → All customers. Diagnostics contain metadata and quality reports; support tickets do not prevent media expiry. No ticket creation or reply automatically opts a customer into email.

Your projects supports name/label search, status filters, renaming and up to eight labels. These controls do not change retention or credit accounting.

## Two-factor authentication

Account → Set up authenticator uses a manual setup key (TOTP, SHA-1, six digits, 30 seconds). Confirm a current code to enable it and save the ten one-time recovery codes. Secrets are encrypted with the installation key; recovery codes are hashed. Successful enrollment, disablement and recovery-code replacement revoke other sessions and extension keys.

Password sign-in creates a five-minute challenge without granting a user session until a second factor succeeds. Used authenticator time steps and recovery codes cannot be replayed. Verification has per-account and per-IP attempt limits. Disabling protection or replacing recovery codes requires the password and a fresh second factor. Password resets, including administrator password resets, preserve enabled two-factor authentication. Sensitive password-confirmed actions require a recent second-factor verification. Creating an extension key now requires password confirmation.

Enable this for administrators and organization owners before launch. Keep an offline recovery code and a protected application backup. There is no email-only bypass for a lost second factor.

## Billing lifecycle

Signed Stripe/Razorpay events reconcile against canonical provider records. Invoice history is private to the purchasing account and links only to approved HTTPS provider domains. Cancellation stops renewal while preserving paid coverage. Failed renewals trigger in-app notices and optional emails, with at most daily follow-up reminders. Background reconciliation checks recent subscriptions approximately every six hours when the gateway is enabled.

Only confirmed successful refunds affect access. A full refund removes the related invoice's coverage when `refund_revoke_full` is enabled. Partial, pending and failed refunds do not automatically remove full access. A newer paid invoice and independent administrator-granted coverage are preserved. The application records refunds; it does not initiate refunds from the administrator dashboard. Issue refunds through the merchant provider.

Gateway fixtures verify application logic. Before collecting money, use your own merchant test credentials to check subscription creation, renewal, failed payment, hosted invoices, cancellation and refund webhook delivery, then configure live prices and keys. Supported recurring UPI methods depend on the merchant account and provider; they are not guaranteed by enabling a gateway.

## Upgrade and hosting

Back up first, stop the worker between jobs, apply `php bin/migrate-v6.php`, restart the worker and run `php bin/health.php --worker`. Existing weekly allowance and retention settings are preserved. For this Laragon checkout, `bin/deploy-v6.ps1` creates a full application backup and separate code backup and checks account/media hashes before restarting supervision.

Follow [DEPLOY_HOSTING.md](DEPLOY_HOSTING.md) for Linux/Docker hosting. Only `public/` is served. Public hosting, live SMTP/gateway checks and Chrome Web Store publication need the operator's domain, server and service accounts.
