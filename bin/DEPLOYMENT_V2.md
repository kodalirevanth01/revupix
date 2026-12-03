# Laragon v2 deployment — 19 November 2026

Deployed to `C:\laragon\www\watermark-remover`, using the existing `watermark_remover` database and PHP 8.3.30. The source workspace uses a separate `watermark_remover_v2_dev` database.

## Preservation

- Pre-upgrade backup: `C:\laragon\backups\watermark-remover\before-v2-20261119-015533.zip`.
- Preserved **1 account, 1 batch, 14 media records**.
- Verified **42 SHA-256 file hashes** for existing uploaded sources, outputs and thumbnails before/after deployment.
- No uploads or processing were active during the upgrade.
- Only the identified Watermark Remover v1 PHP worker was stopped; other Laragon applications were not stopped.

The database migration adds settings, plans, organizations, presets, job history, usage tracking, billing records, device/account tokens, audit history, watched imports and backup records without replacing existing accounts/media.

## Active defaults

- Free lifetime video allowance: **1,000 per email** and **1,000 per IP**.
- Retention: **latest 20 completed videos per user**, deleting older output and uploaded source. Age expiry disabled.
- Admin values are editable in Administration → Product settings.
- Stripe and Razorpay checkout disabled until credentials/prices/webhooks are configured.
- SMTP disabled until the operator supplies delivery credentials.
- The existing administrator has unlimited video processing allowance.

## Worker

The v2 worker is running under the hidden PowerShell supervisor. Heartbeat and worker PID/root/version were checked after deployment. Windows current-user Startup entry **Watermark Remover.vbs** launches supervision at sign-in. MySQL must be available; the supervisor retries after failures. Apache/MySQL startup remains controlled by Laragon.

## Smoke verification

**18 production smoke assertions passed** in `bin/post-deploy-check.php`: email/IP and retention defaults, disabled unconfigured live checkout, live v2 production worker, seven public page/asset/package routes and six denied private paths (config, encryption key, storage, app source, tests and deployment templates).

No live purchases, external mail delivery, internet exposure or Chrome Web Store publication occurred. The unpacked Chrome extension is downloadable from the local website. Owner merchant credentials/prices, SMTP, a public HTTPS deployment and the Chrome developer account are needed for public activation.

## Rollback

Keep the pre-upgrade ZIP private: it contains configuration, media and database records. Stop only this app's supervisor/worker, enable maintenance, restore the `application/` tree and reconstruct its database tables/rows from `database.json` into an isolated database first. Verify the restored app before switching its private DSN. Do not extract the snapshot into a public download folder. The full pre-v2 snapshot is an operator rollback archive, not an import for the v2 in-app backup tool.
