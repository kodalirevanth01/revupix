# Deploy Revupix 8.6

For an existing **8.5** installation, take a private backup, drain active jobs, put the app in maintenance mode and deploy the 8.6 application files while preserving configuration, database, keys and all storage. No new database tables are required for 8.6. Restart the workers and open **Administration → Brand & website**. The default Revupix identity is available immediately. Uploaded logos and marketing artwork, including the published text and theme, are stored in the existing MySQL settings table. Include that table in backups. Enable PHP GD with PNG, JPEG and WebP support for artwork uploads.

Configure the host's own SMTP credentials under **Administration → Product → Website & email delivery**. Send the built-in test to your administrator inbox. Alerts use the same transport for the entire installation. **Account → Email notifications** enables delivery to verified addresses. Keep the app's encryption key when moving its database to another server.

Verify your hosting ZIP using its companion SHA-256 file. Follow the instructions below for a fresh installation or an older schema.

## Create the first administrator on your hosted site

After database initialization, open the studio over HTTPS. If you are updating the setup screen on an existing upload, copy the update into the same installation and refresh the studio page. Keep your existing database, `config/local.php`, `config/app.key` and storage.

1. On **Create your administrator**, choose **Copy filename**. Keep this browser tab open.
2. In your hosting File Manager or SFTP client, open the application's private `config/` folder beside `app/` and `public/`. It contains your existing `local.php`. Create a new **empty file** in that folder and paste the exact filename from the studio, including the final `.php`.
3. Return to the same studio tab. Enter your name, email address and a 12–72 character password, then select **Create administrator**. The first administrator receives owner access.

The filename belongs to your browser session and is valid for 30 minutes. **Refresh setup details** shows the current filename and replaces an expired one. If it changes, create the newly named file. If a file remains in `config/` after setup, you can remove it. A studio that already has an administrator shows the regular sign-in screen. Local Laragon setup can also run directly on localhost. The server-terminal alternative is in the Docker and native Linux sections below.

For Docker, the active `config/` directory is in the app container's `app_config` volume. If using the browser flow, run `docker compose exec --user www-data app touch config/FILENAME` from the Compose directory, replacing `FILENAME` with the exact filename in the studio.

## Deploying version 8.5

For a new installation, run the existing hosting initialization described below. For an existing 8.4 installation, back up the database, media, configuration and keys in private storage, drain the workers, and place the application in maintenance mode. Overlay the 8.5 application files while preserving your private config and storage. Run `php bin/migrate-finish.php`, restart the worker service and run `php bin/health.php --worker` and `php bin/release-report.php`. The migrations are safe to rerun. Migration only sets up the new controls. Customer deletion requires a separate authorized request.

Back up **storage/privacy** with the application database and media. It records the installation’s erasure generation. After an account is erased, create a new backup. Restoring a snapshot from before the erasure is blocked by the application. Keep the current generation when recovering to another server.

Keep your actual domain, business name and address, support email, refund terms, merchant plans, and SMTP settings configurable under Administration. Use HTTPS on the chosen domain and confirm account verification/reset emails arrive there. Exercise merchant test checkout, a plan/seat change, failed payment, cancellation, refund and webhook redelivery with each enabled gateway before taking live payments. UPI recurring payment availability depends on your gateway account and the customer's mandate. Chrome Web Store publication and external cloud accounts have their own setup.

The 8.6 release continues to use the version 8 data schema.

Free accounts receive **10 video credits per email per day**, resetting at **00:00 Asia/Kolkata**. A reservation belongs to the day it was created. Success charges it once, and cancellation or final failure releases it. Administrators can customize the allowance and turn on a shared daily IP limit. IP enforcement is off by default. When enabled, its default is 10 videos per IP per day and both limits apply. The studio shows used, reserved and remaining credits alongside the next reset.

Free accounts retain **10 completed videos** by default. When the count is exceeded, the worker removes the completed video that was uploaded first, including its uploaded source, cleaned result and related branding outputs. Active work can delay deletion. Active paid plans and owner-granted complimentary plans have no retained-video count cap or automatic age expiry. The account storage limit still applies (20 GiB by default). The product owner can grant a company plan, seat count and optional expiry.

For an existing v7 installation: create a full private backup, stop the supervisor, enable maintenance, deploy source, run `php bin/migrate-v8.php` and `php bin/migrate-finish.php`, remove maintenance and restart `worker/suite.php`. The first migration applies the new defaults; later runs preserve admin customization. New install/hosting initialization runs all migrations automatically. Only restore v8 archives into v8. For older installations or backups, first use the matching previous version, then migrate through v7 and v8.

## What hosting needs

Use a Linux VPS or container host that supports PHP 8.3+, MySQL 8, FFmpeg, Python with NumPy/OpenCV, and a persistent background process. Ordinary PHP-only shared hosting cannot run this complete application unless it explicitly supplies these capabilities. Server sizing depends on video resolution, duration and concurrency; begin with one worker and measure actual resource use before adding capacity.

This Windows workspace does not have Docker or a Linux distribution installed. The Compose YAML was parsed and inspected, but the Linux image was **not built or run here**. Run the deployment smoke checks below on your chosen host before accepting customers. Application integration tests were run on Laragon with MySQL, PHP, FFmpeg and Python.

## Option A: Docker Compose

1. Extract the archive into a private directory on the server. Install Docker Engine and the Compose plugin using [Docker's installation instructions](https://docs.docker.com/engine/install/).
2. Point your chosen domain's DNS at this server and allow inbound ports 80 and 443. Copy `.env.example` to `.env` and set `WR_DOMAIN` to the domain only, for example `remover.example.com`. Do not leave the example domain in place.
3. Generate database secrets on the server. These files must not be included in a source upload or committed:

   ```sh
   mkdir -p secrets
   chmod 700 secrets
   umask 077
   openssl rand -hex 32 > secrets/db_password.txt
   openssl rand -hex 32 > secrets/db_root_password.txt
   ```

4. Validate, build and start:

   ```sh
   docker compose config --quiet
   docker compose build
   docker compose up -d
   docker compose ps -a
   docker compose logs --tail=60 init app worker proxy
   ```

   The `init` service creates a fresh schema or applies all migrations through the 8.5 schema. It must exit successfully. MySQL, configuration/encryption keys, media and TLS certificates use persistent volumes. Only the HTTPS proxy publishes ports; the application and database have no public host ports. Caddy provisions HTTPS for your domain when DNS and connectivity are ready. The reserved Docker subnet is `172.29.19.0/24`; if it conflicts with your server networks, update both `compose.yaml` and the trusted proxy address in `deployment/apache.conf` together.

5. Create the first administrator using the HTTPS studio instructions above, or use the terminal from the extracted project directory. This command prompts privately for the password.

   ```sh
   python3 -c 'import json,getpass,subprocess; d={"name":input("Admin name: "),"email":input("Admin email: "),"password":getpass.getpass("Admin password (12–72 characters): ")}; subprocess.run(["docker","compose","exec","-T","--user","www-data","app","php","bin/create-admin.php"],input=json.dumps(d).encode(),check=True)'
   ```

   This command refuses to create another initial administrator after one exists. Further accounts are managed in the application.

6. Open `https://YOUR_DOMAIN/`, sign in, and complete the Admin configuration below. Do not append `/public` with this deployment: `public/` is already the web root.

## Option B: Native Linux / Nginx

1. Install PHP 8.3 CLI/FPM with PDO MySQL, cURL, OpenSSL, fileinfo, mbstring and sessions; MySQL 8; FFmpeg/FFprobe with delogo/libx264; Python 3 with NumPy/OpenCV; Nginx and a TLS certificate. Enable `proc_open` for the processing pipeline.
2. Extract to `/srv/watermark-remover`. Create an application database and a dedicated database user restricted to that database. Installation/migration and restore need DDL privileges; review runtime privileges for your environment.
3. Create private `config/local.php` from `config/example.php`. Set your database credentials and Linux paths (`/usr/bin/php`, `/usr/bin/python3`, `/usr/bin/ffmpeg`, `/usr/bin/ffprobe`). Do not use the example Windows paths. Set `trusted_proxies` only if using a separately configured reverse proxy. The supplied Nginx template passes HTTPS directly to PHP.
4. Use the same runtime user for PHP-FPM, installation and the worker (the service template uses `www-data`). Give that account write access to `storage/` and `config/` during installation, then restrict configuration access to the private `local.php` and writable `app.key` needed for restore. Keep application code owned by the deployment user. Run `sudo -u www-data php bin/install.php`. Use `bin/create-admin.php` with a JSON object on stdin containing name, email and password; the Python prompt pattern above can be adapted to execute the PHP CLI directly under that account.
5. Adapt `deployment/nginx.conf.example` to the domain, certificate paths and FPM socket. Serve **only** `/srv/watermark-remover/public`. Adapt `deployment/watermark-remover.service` to your worker user and paths, then enable/start it with systemd. The worker and PHP-FPM must share access to the same storage and encryption key. Direct file access outside `public/` must never be exposed.
6. Configure the public HTTPS URL and HTTPS enforcement in Admin. Verify the site from a separate device.

## Configure your business, email and subscriptions

- **Admin → Product settings:** business name/address, support email, refund policy and any additional terms. These are editable text fields displayed safely on the public terms page. The package does not invent your business policies.
- **Email:** enter SMTP host, port, username, password and sender. TLS and certificate verification are required. Use **Launch readiness → Send test to my email**, then confirm it actually arrived. Test verification and password-reset links on the public domain. Remote signup waits for SMTP configuration.
- **Limits:** daily free email allowance defaults to 10; IP enforcement is optional and off. Configure individual overrides under Users & teams. Daily resets happen automatically through period-based accounting; no reset cron is needed. Changing a limit never zeroes current usage.
- **Billing:** set monthly prices and the matching Stripe Price/Razorpay Plan IDs; enter provider test keys and webhook secrets. Use **Launch readiness → Check plan prices** to validate prices without creating a charge. Set provider webhook endpoints to `https://YOUR_DOMAIN/webhook.php?provider=stripe` and `...?provider=razorpay`. See README for event subscriptions. Activate desired methods such as UPI in your merchant account and test the methods actually offered by that account.
- Complete real merchant **test-mode** purchase, signed webhook delivery, duplicate delivery, failed payment, renewal and cancellation. Verify the resulting allowance in the studio. Fixture tests in this package are not a substitute for these account-specific checks. Switch to live keys and matching live prices only after testing.
- **Chrome extension:** download the extension ZIP from `/extension.php`; unpack it and use Chrome's Load unpacked workflow. Create an extension key in your account, connect to the HTTPS URL, and test upload/queue/download. Publication requires your Chrome developer account and review. Set the resulting store URL in Admin. Publication has not been performed by this package.

## Smoke checks on the host

```sh
docker compose exec app php bin/health.php
docker compose exec worker php bin/health.php --worker
docker compose exec app php bin/release-report.php
```

Use the same PHP scripts directly for a native installation. `release-report.php` returns exit code 2 while required configuration is missing; gateway/store checks are optional for a free local installation. It reports configuration, not proof of payment or delivery.

Verify in a real browser: select videos → signup/sign-in popup → studio → confirm usage counter → automatic detection/repair/cleanup → real processed frames → counter increases once → download and compare. Check a two-file batch, image-only batch, failed login retaining selection, mobile layout, email verification and password reset. The automated onboarding suite runs shipped scripts with a simulated DOM and real auth/upload APIs. Desktop/mobile website layouts and authenticated studio processing/results were also inspected in a real browser. Browser file-chooser automation did not complete in this environment; complete a normal upload walkthrough, mobile-device check and real Chrome extension installation on your chosen host.

Test private-path protection (config, storage, tests and source must not be downloadable), tenant isolation, actual SMTP messages and a backup restore on a **staging installation**, not over live customer data. Do not run `tests/*.php` against production: they require the isolated development database.

## Backups, migration and upgrades

Before upgrading, stop new uploads and wait for active jobs to finish. Download a full records+media backup from Admin → Backup & restore and retain your previous code package. Keep an off-server copy. Backups contain password hashes and encryption keys and must be private. Configure your hosting provider's backup schedule and retention; completed-video cleanup does not prune backups or abandoned uploads.

For v2–v4 installations, back up the installation and stop the workers. Run `php bin/migrate-v6.php`, `php bin/migrate-v7.php`, `php bin/migrate-v8.php` and `php bin/migrate-finish.php` in that order. The v8 migration starts daily free counters and applies the version 8 free allowance and retention defaults. Existing reservations settle in their original periods. Individual account overrides remain in place, and later runs preserve administrator customizations. Review the effective settings before restarting the workers.

To move Laragon data to hosting, create a full application backup locally, securely place its ZIP in the new server's `storage/backups/import`, then import and restore it in Admin on the new installation. Restoration signs users out. It preserves the server's private executable/database configuration while restoring the application encryption key. Reconfigure the public URL, SMTP, gateway settings and watched folder paths for the new server; Docker init reapplies `WR_PUBLIC_URL` when rerun. Check counts and compare source/output files before moving customer traffic.

Do not use `docker compose down -v` for routine updates: it removes persistent volumes. For a code update, back up, rebuild, stop app/worker, run the init/migration service successfully, then start the updated services. Keep the same domain, secret files and volumes.

## Primary deployment references

[PHP Docker image](https://hub.docker.com/_/php), [Compose secrets](https://docs.docker.com/compose/how-tos/use-secrets/), [Caddy automatic HTTPS](https://caddyserver.com/docs/automatic-https).

## V6 operational setup

Read [OPERATIONS_V6.md](OPERATIONS_V6.md). Review the default 72-hour incomplete-upload, 14-day unfinished-media, 48-hour temporary-file and 5-backup/30-day policies. Enable an authenticator and store recovery codes for privileged accounts. Email completion notices require customer opt-in and a verified address. Configure queue disk headroom and encoder threads for the server. Test full and partial refunds and failed renewals against your own merchant test account. Protect `config/app.key`; losing it prevents decrypting gateway, SMTP and authenticator secrets.

## Video-free distribution

This ZIP includes a PNG for the studio sample. Creators can upload their own videos for cleanup, repair, branding and export. To run the optional onboarding and retention integration tests, set REVUPIX_TEST_VIDEO to the absolute path of a short local MP4 test clip.
