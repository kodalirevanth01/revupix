# Watermark Studio — unified release

Watermark Remover v6 and WatermarkStudio v5.2 now run as one PHP/MySQL product. The canonical installation remains `watermark-remover` so existing bookmarks and deployment paths continue to work. The product name is **Watermark Studio**.

## Customer workflow

1. Start on the new product landing page. Choose images/videos or drop a batch, then create an account/sign in without selecting the files again. MFA remains part of sign-in when enabled.
2. Automatic cleanup detects supported visible watermarks, applies supported playback repairs and records quality checks. Customers see actual processed frame samples and can compare the result.
3. Choose **Brand this result** to open the exact cleaned output in the integrated editor. Add logos, text, QR, captions, custom fonts, animations, presets, format variants and review/delivery workflows. Branding can also start directly from **Brand & create**.
4. Both workspaces use one account, account security, subscription, video allowance and storage allowance. New video sources reserve a credit; successful completion consumes it. Reprocessing/variants reuse the source credit. Clean-to-brand handoff does not charge again. Previews and images do not consume video credits.

The default free allowance remains 200 videos per week, reset Monday at midnight in India, with shared-IP enforcement. Admin can customize policies. The latest 20 cleaned videos are retained per customer; retention deletes their uploaded source and output. A saved copy in a branding project is a separate project asset and follows the branding storage/recycle/age settings. It counts toward account storage.

## Preserved functionality

The cleanup features, organizations, configurable Stripe/Razorpay billing, invoices, MFA, support, notifications, labels and operational dashboard remain. The integrated branding editor retains its layers, batch workspaces, presets, brand kits, revisions, captions, output formats, client reviews, ZIP archives and optional integrations. External services remain opt-in; this release does not send media to an external service or configure merchant credentials.

Organization billing/seats and creative team/template permissions retain their distinct purposes within the same account. Joining an organization does not silently grant access to all private branding projects.

## Runtime and deployment

Use one MySQL database. Branding tables have a `brand_` prefix; `suite_accounts` maps the canonical account to the editor profile. `suite_transfers` tracks private source-credit references. Application sessions share the canonical private session directory. Existing scoped API tokens from the former application must be reissued; old sessions are not imported.

Run `php worker/suite.php` as the persistent worker. It supervises cleanup and branding engines, schedules shared credits, settles completed work and restarts exited child engines. The Windows supervisor, Compose and systemd examples now use this entry point. `php bin/health.php --worker` requires fresh heartbeats from the supervisor and both engines. To stop gracefully, create `storage/suite.stop`; active work finishes before exit. The outer service manager should also be stopped to prevent restart.

Fresh install: configure PHP 8.3+, MySQL 8+, FFmpeg/FFprobe and Python; run `php bin/install.php`, create the first administrator with `bin/create-admin.php`, then start the unified worker. Existing v6 installations run `bin/migrate-v7.php`. To merge the old Studio, run `php bin/import-studio.php --from=/absolute/path/to/WatermarkStudio` first for a dry run, then add `--apply`. Import before anyone opens a new branding profile. Existing-email accounts use the canonical Remover credential and security settings. Unique old accounts retain their password hash. The importer refuses old Studio accounts with MFA enabled rather than discarding their protection; those need an explicit credential migration. No such accounts existed in this local merge.

The web document root must be `public/`. Keep configuration, uploads, models and encryption keys private. Do not expose the repository root on hosting. The local Laragon `.htaccess` also denies the private module tree.

Branding requires the Python dependencies in `modules/brand/bin/requirements-media.txt`, plus the pinned SVG/font/media dependencies listed in `setup-premium.py`. Install platform-native dependencies; do not copy Windows binary libraries onto Linux. The setup scripts download Whisper tiny/small/medium models into `modules/brand/tools`. These models are deliberately absent from the source ZIP. Set up all required models before advertising captions. Linux/Docker configuration is supplied but was not executed on this Windows workstation; run a staging render, caption task and backup restore on the selected host before public launch. See `DEPLOY_HOSTING.md` for TLS, secret files and service setup, using the v7 worker and package from this document.

Live payment collection, email delivery, domain/HTTPS and optional external integrations still require the operator's configuration. Prices stay “Coming soon” while billing is not configured. Cleanup is conservative and cannot recover missing footage or guarantee removal of every watermark.

## Backups and rollback

Full v7 backups include both database namespaces, account mappings, both encryption keys, cleaned media and branding uploads/exports. The maintenance lock prevents the branding worker from starting jobs during backup/restore. Active branding jobs/tasks must finish first. Restore invalidates old sessions and API keys. Pre-v7 application backups are rejected by the v7 restore screen; use the complete pre-merge installation backup to roll back.

The local deployment script saves private database JSON snapshots, verified code/configuration copies and media under `C:\laragon\backups\watermark-studio-unified\<timestamp>`. It leaves the original Studio database and tools intact as a rollback source, but redirects its public routes and launchers to the unified product.

To roll back: put both entry points in maintenance; stop the unified supervisor and wait for both engines; restore the saved `clean` and `brand` code/configuration/media copies to their original roots. Restore each database snapshot into a new, empty database using `bin/restore-migration.php --snapshot=... --config=...` with a private config pointing at that empty database. Point the corresponding restored app config at its restored database. Restore the original public `.htaccess` and launcher files from the backup. Verify users/media before clearing maintenance and restarting the former workers. Do not restore a snapshot over a database that has received new customer work without reconciling that work first.

## Verification for this release

210 behavioral assertions passed across unified transfer/render (23), shared credits (11), SSO/MFA/API isolation (11), automatic processing (29), weekly counters/concurrency (18), billing fixtures (23), product operations (36), onboarding API (8), onboarding browser-script harness (23), MFA onboarding harness (7), full v7 backup/restore (12), and fresh installation (9). The JavaScript harness uses a simulated DOM with the shipped scripts and real local PHP APIs; it is not a full browser substitute. Actual browser checks covered desktop/mobile landing, video tabs, direct shared-session editor access and clean-to-brand navigation. A real FFmpeg branding export and automatic cleanup of the supplied video were exercised. The unified worker ran both engines and stopped gracefully.

PHP/JavaScript syntax checks passed. Migration preservation checks compare account credentials, project records and file SHA-256 hashes. Payment tests used fixtures, not live charges. Optional cloud integrations and every pre-existing advanced editor tool were not individually retested in this merge.

The live Laragon deployment passed 26 additional checks for redirects, assets, authentication guards, private-file protection, preserved account/project counts, weekly/retention settings, independent encoders, caption models and worker health. The pre-merge snapshot is at `C:\laragon\backups\watermark-studio-unified\20261123-195515`.
