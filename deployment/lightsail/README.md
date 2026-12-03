# Deploy the existing Revupix application from GitHub to Lightsail

Prepared 3 December 2026. Clone the deployment branch, prepare the Ubuntu server, restore the existing Hostinger database and private files, then move the domain. Existing accounts and media come from the Hostinger snapshot.

**Remote status:** these instructions and helpers have received local source/guard review. They have not installed or migrated your Lightsail instance. Package installation, PHP execution, SQL import, DNS, certificates and real browser processing must be validated on the destination.

## The three locations

| Location | Purpose |
| --- | --- |
| `/home/ubuntu/revupix-source` | Git checkout, owned by the `ubuntu` SSH account |
| `/home/ubuntu/revupix-migration` | Private SQL export, Hostinger archive and source-check records; mode 0700 |
| `/srv/revupix` | Installed application, created through the reviewed staging helper |

Clone into the first location. Transfer production backups into the second. The staging helper creates the live application files in the third; a Git clone is not the deployed application.

## Deployment reference

| Item | Value |
| --- | --- |
| GitHub repository | [kodalirevanth01/revupix](https://github.com/kodalirevanth01/revupix) |
| Deployment branch | `lightsail-ubuntu-setup-20261203` |
| Helper directory in the repository | `deployment/lightsail` |
| Reviewed `main` base commit | `22eee9c4841835450cbee5627a3b938ea42121a9` |
| Pinned application release | `20261203.1`, the approved 452-file runtime release |
| Existing Hostinger application | `/home/u328475485/domains/revupix.finoptiz.com/public_html` |
| Destination | Plain Ubuntu 24.04, x86_64, SSH account `ubuntu` |
| Supplied public IP | `3.106.212.171`; static-IP assignment still needs confirmation |
| Domain | `revupix.finoptiz.com` |
| Database | `u328475485_watermark` |
| Public document root | `/srv/revupix/public` |
| Stack | Nginx, PHP 8.3, MariaDB 11.8, FFmpeg/FFprobe and a Linux Python environment |
| Observed capacity | About 909 MiB RAM, no swap and 36 GiB free disk |

Use the deployment branch after it is published. The base commit above identifies the source review; checking out that original `main` commit alone does not add these deployment helpers. A draft pull request is not evidence that the server has been installed or that the application has been tested on Lightsail.

The settings are conservative for this instance: optional 2 GiB swap, two on-demand PHP workers, a 128 MiB database buffer pool, one cleanup worker, one branding worker and one encoder thread. One worker in each engine can still mean two simultaneous renders. Begin with one short video at a time. Swap does not replace RAM, and the helpers do not download speech models. Measure capacity before increasing concurrency.

## Phase A — Prepare Lightsail while Hostinger remains available

### A1. Protect the repository and confirm the destination

The repository was public during review, and owner-bootstrap password hashes were found in three tracked locations. This deployment update removes those observed hashes from the current branch files; it does not rewrite existing Git history or remove copies already obtained by others.

Before launching the migrated application:

1. Make the repository private in GitHub's repository settings. [Repository visibility instructions](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/managing-repository-settings/setting-repository-visibility).
2. If the observed bootstrap credential belongs to a real owner account, change that account's password to a new unique password. Prefer doing this on Hostinger **before the final freeze/export**, so the migrated database contains the rotated password. If it must be changed on the target, do so behind the preview gate before cutover, and rotate the source before ever reopening it for rollback.
3. Keep SQL exports, original encryption keys, local configuration, uploaded media and private SSH keys outside the Git checkout. The private backup directory above is separate for this reason.

Removing current files or making a repository private does not undo an earlier exposure. This guide does not reproduce the observed hashes or provide a default owner password. [GitHub guidance on exposed credentials and history](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository).

In Lightsail, confirm or attach a static IPv4 address before the domain switch. It may differ from `3.106.212.171`; use the actual assigned static address in SFTP, hosts-file preview, curl and DNS commands. [AWS static IP instructions](https://docs.aws.amazon.com/lightsail/latest/userguide/lightsail-create-static-ip.html).

On the instance's Networking tab, allow TCP 80 and 443. Keep SSH on TCP 22 working and restrict its allowed sources deliberately after verifying access. Keep database port 3306 closed to the Internet. IPv6 has separate firewall rules. [AWS firewall instructions](https://docs.aws.amazon.com/lightsail/latest/userguide/understanding-firewall-and-port-mappings-in-amazon-lightsail.html).

Record the existing A/AAAA/CNAME records for the Revupix subdomain. Leave the production domain pointing to Hostinger throughout preparation and preview.

### A2. Clone the deployment branch and prepare Ubuntu

Run the following in the **Lightsail SSH terminal as `ubuntu`**. Use `sudo` only on the commands that explicitly need it.

First install the small tools needed to clone and verify the source, then create the private backup directory:

```bash
sudo apt-get update
sudo apt-get install -y git python3 ca-certificates
mkdir -p /home/ubuntu/revupix-migration
chmod 700 /home/ubuntu/revupix-migration
```

Choose **one** clone method. While the repository is public, HTTPS works without a GitHub token:

```bash
git clone --branch lightsail-ubuntu-setup-20261203 --single-branch https://github.com/kodalirevanth01/revupix.git /home/ubuntu/revupix-source
```

If you have already made it private, use the configured **read-only SSH deploy key** and this clone command instead:

```bash
GIT_SSH_COMMAND='ssh -i /home/ubuntu/.ssh/revupix_github -o IdentitiesOnly=yes' git clone --branch lightsail-ubuntu-setup-20261203 --single-branch git@github.com:kodalirevanth01/revupix.git /home/ubuntu/revupix-source
```

The private clone command explicitly selects the deploy key previously created at `/home/ubuntu/.ssh/revupix_github`; that filename is not a default SSH identity. The GitHub deploy key grants access to this repository; the Lightsail SSH key used from your computer serves a different connection. Keep the deploy key's private half on the server, add only its public half to GitHub, and leave write access disabled. If it has not been configured, complete [GitHub's deploy-key setup](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys) before using the private-repository command. Do not place a token or password in a clone URL.

If Git says the branch is unavailable, confirm that the draft deployment branch has been published. If the destination directory already exists, inspect it rather than deleting it or cloning over it.

Verify the checked-out runtime release before running either setup script:

```bash
cd /home/ubuntu/revupix-source
git branch --show-current
git rev-parse HEAD
cd /home/ubuntu/revupix-source/deployment/lightsail
sha256sum -c SHA256SUMS
python3 03-stage-files.py --verify-code-directory /home/ubuntu/revupix-source
sudo bash 01-prepare-ubuntu.sh --add-swap
sudo bash 02-database-and-python.sh
```

Both checks are read-only. Stop if either fails. The directory verifier should report `status: verified_code_directory` and `release_files_verified: 452`. The reviewed GitHub checkout also reports `files_recovered_from_lf_to_original_crlf: 131`: those text files have Git-normalized line endings, and the verifier accepts them only when reconstructing the original line endings produces the exact pinned release hash. Staging writes the verified release bytes.

The GitHub staging mode checks the pinned build manifest and every selected runtime file; it does not deploy the repository wholesale. The reviewed base repository contains 1,523 extra files outside the approved release. Files outside that release manifest, including Git history and deployment-helper files, are excluded from `/srv/revupix`. A successful runtime check does not mean that all extra repository files or historical commits were scrubbed of sensitive data.

Run the scripts in order and stop at the first error. Keep the verified checkout unchanged until staging finishes. Do not run step 01 again after step 02 has started MariaDB or after the app is installed: its fresh-host guard correctly refuses that state. After an interrupted step 01 that has already created swap, rerun without `--add-swap` once its reported failure is understood.

Step 01 installs the web/PHP/media prerequisites and `htpasswd`, creates only the agreed empty target directories, and leaves Nginx, PHP-FPM and the certificate-renewal timer stopped. Step 02 pins the MariaDB repository to 11.8 and verifies its server version and source collation. It verifies the official repository helper's checksum before executing it; if that check fails, obtain a reviewed update instead of removing verification. [MariaDB repository setup and checksums](https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/mariadb-package-repository-setup-and-usage).

Step 02 also prepares `/opt/revupix-python` and generates the database password once at `/etc/revupix/db-password` with private permissions. This is not an application login password. Existing owner, organization and creator accounts will come from the imported production database.

### A3. Obtain HTTPS before changing the production A record

Use a DNS challenge so the live website can continue pointing to Hostinger during certificate preparation:

```bash
sudo certbot certonly --manual --preferred-challenges dns --cert-name revupix.finoptiz.com -d revupix.finoptiz.com
```

Follow Certbot's email/terms prompts. It will display a TXT record name and a one-time value. Add that TXT record in the **authoritative DNS manager for finoptiz.com**. If the zone is `finoptiz.com`, the record name is usually `_acme-challenge.revupix`; use the name Certbot displays and avoid doubling the domain suffix. Wait until the TXT value is visible before pressing Enter. Do not change the production A record at this step.

After success, verify that the certificate paths are under `/etc/letsencrypt/live/revupix.finoptiz.com/`:

```bash
sudo certbot certificates
```

Manual DNS certificates do not renew unattended by themselves. Phase E changes this certificate to automatic webroot validation after the domain moves. [Certbot manual challenges and renewal configuration](https://eff-certbot.readthedocs.io/en/stable/using.html).

## Phase B — Freeze and back up the current Hostinger application

Finish server/certificate preparation before this phase: the source will enter maintenance until cutover or rollback. Coordinate the window with anyone using the app.

### B1. Read-only source checks

Create this private folder in the **Hostinger terminal**:

```bash
umask 077
mkdir -p /home/u328475485/revupix-migration
chmod 700 /home/u328475485/revupix-migration
```

Copy `/home/ubuntu/revupix-source/deployment/lightsail/04-configure-import.php` from the Lightsail checkout to your computer over SFTP, then upload it into this private Hostinger folder. Keep the helper outside the public website. Use a PHP 8.3+ CLI for this helper:

```bash
php -v
php /home/u328475485/revupix-migration/04-configure-import.php --root /home/u328475485/domains/revupix.finoptiz.com/public_html
```

The default mode does not modify the database. Record the existing account/organization/media counts and both key fingerprints. Resolve any reported pending account erasure or retention manifest before taking the final snapshot. These manifests can contain absolute Hostinger paths; the migration helper deliberately does not rewrite deletion instructions blindly. Complete any required owner-password rotation described in A1 before taking the final snapshot.

### B2. Stop new work and let existing work finish

In hPanel, disable only the Revupix cron jobs or other restart mechanisms, recording their original configuration. Other sites' cron jobs must stay intact. In the **Hostinger terminal**:

```bash
cd /home/u328475485/domains/revupix.finoptiz.com/public_html
touch storage/maintenance
touch storage/supervisor.stop
touch storage/suite.stop
touch storage/worker.stop
```

The persistent `supervisor.stop` is significant: merely pausing the render queue still allows other background activities. Wait for active renders, cloud transfers and all cleanup/branding/cloud/maintenance children to exit. Confirm the Revupix processes have stopped; this filter helps inspect them:

```bash
ps -u "$(id -u)" -o pid,etime,args | grep -E '[/]worker/|[f]fmpeg|[f]fprobe|[a]uto_detect.py|[v]ideo_health.py|[s]tudio-media.py|[p]remium-media.py'
```

Do not take the final snapshot while any relevant process or upload request is still writing. If a process does not finish, inspect it and its logs rather than killing arbitrary account processes. Confirm the application's API is in maintenance:

```bash
curl -I -L --max-redirs 3 'https://revupix.finoptiz.com/api.php?action=state'
```

The expected final status is 503. The root compatibility endpoint may first redirect to `/public/api.php`; the command follows that redirect. Check the confirmed `/public/api.php` URL directly if needed. Leave these source maintenance/stop markers in place throughout the move.

### B3. Export a fresh database and archive the files

In Hostinger phpMyAdmin, select **u328475485_watermark**. Export this database's complete structure and data, including views, in **SQL** format. Save it as `u328475485_watermark_fresh.sql`. This must be a new production export from the frozen installation, not the older SQL file previously attached in chat and not an Excel file. Do not export the server's system databases.

In the **Hostinger terminal**, check size/free space and create the full application snapshot outside the web root:

```bash
du -sh /home/u328475485/domains/revupix.finoptiz.com/public_html
df -h /home/u328475485
tar -czf /home/u328475485/revupix-migration/revupix-hostinger-files.tar.gz -C /home/u328475485/domains/revupix.finoptiz.com/public_html .
sha256sum /home/u328475485/revupix-migration/revupix-hostinger-files.tar.gz
php /home/u328475485/revupix-migration/04-configure-import.php --root /home/u328475485/domains/revupix.finoptiz.com/public_html > /home/u328475485/revupix-migration/source-checks.txt
```

If tar reports that files changed while being read, verify the source is fully stopped and create a new snapshot. The target stage requires the original `config/local.php`, `config/app.key`, and `modules/brand/config/auth.key`. It copies both complete storage trees, including partial uploads, temporary files, custom fonts and the privacy-erasure ledger. Never replace the original keys with random new ones.

Download the archive and source-checks file using SFTP. Keep a private copy of both that archive and the SQL export on your computer. The archive contains credentials and customer media; it stays outside public website directories.

## Phase C — Restore on Lightsail

### C1. Upload the production snapshot

Upload these files by SFTP to `/home/ubuntu/revupix-migration/` on Lightsail:

- `revupix-hostinger-files.tar.gz`
- `u328475485_watermark_fresh.sql`
- `source-checks.txt`

Compare the archive checksum with the Hostinger checksum. If the file set does not fit the destination disk with room for source files, the installed copy and render temporary files, stop and increase storage before proceeding. Compressed video archives often save little space.

```bash
cd /home/ubuntu/revupix-migration
sha256sum revupix-hostinger-files.tar.gz
df -h /
cd /home/ubuntu/revupix-source/deployment/lightsail
sudo python3 03-stage-files.py --source-archive /home/ubuntu/revupix-migration/revupix-hostinger-files.tar.gz --code-directory /home/ubuntu/revupix-source
sudo bash import-database.sh /home/ubuntu/revupix-migration/u328475485_watermark_fresh.sql
```

Stage 03 re-verifies the pinned manifest and runtime files in the Git checkout, rejects unsafe archive paths/links, and requires the exact empty target created by stage 01. It stages only the approved code release plus the selected original private configuration, keys and storage. Extra repository files and the old Hostinger PHP code are excluded. It refuses reruns over an installed target. A source-code clone alone cannot restore the existing accounts, encrypted settings or media; both the fresh SQL export and original private-state archive are required.

The SQL importer refuses a non-empty destination database and uses a fixed local root socket with no inherited client options. Import errors stop the client. If an import fails, do not force it or re-run it over the partial result. Preserve the original export and review the error before any reset of the staging database.

### C2. Verify and configure the imported application

Copy the helper from the checkout to the private application bin directory so the PHP runtime user can read it. The SFTP backup folder is intentionally private to `ubuntu`.

```bash
cd /home/ubuntu/revupix-source/deployment/lightsail
sudo install -o root -g www-data -m 0640 04-configure-import.php /srv/revupix/bin/migrate-host-lightsail.php
sudo -u www-data /usr/bin/php8.3 -l /srv/revupix/bin/migrate-host-lightsail.php
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/migrate-host-lightsail.php
```

Compare the printed counts and both key fingerprints with `source-checks.txt`. Existing users, organizations, grants and media must be present. If a key differs, restore the correct original before proceeding. If the helper fails because the copied configuration loads external secret files/environment variables, resolve those private dependencies first; do not create replacement encryption keys.

Apply the reviewed destination settings, then run the existing guarded schema updater:

```bash
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/migrate-host-lightsail.php --apply
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/hosting-init.php
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/migrate-host-lightsail.php
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/diagnose-media.php --json
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/check-saas.php
```

The helper updates executable overrides, preserves a valid existing production base URL (including `/public`), enforces HTTPS, pauses processing, sets conservative worker capacity, disables folder watches for review, and recreates only the known `suite_identity` view under the new database account. Existing logins, passwords, subscriptions and owner complimentary grants are retained. It does not create test users or reset allowances.

`bin/hosting-init.php` is used here only after importing the real database, original keys and storage. It performs the application's guarded schema upgrade. Do not substitute the fresh/local `bin/install.php`, the Windows deployment scripts, or `bin/suite-migration.php`.

The updater prints a generic first-administrator message even when existing users were imported. In this migration, continue with your existing owner account; do not create a replacement owner just because that message appears.

Worker-offline checks are expected during staging. A successful version probe is not proof of a real render; finish the browser and video checks below. Source shell tests and target web PHP also have different environments, so the real upload path must be exercised.

### C3. Verify media tools as the runtime user

```bash
sudo -u www-data /usr/bin/ffprobe -version
sudo -u www-data /usr/bin/ffmpeg -version
sudo -u www-data /opt/revupix-python/bin/python -c 'import cv2,numpy,PIL,qrcode,fontTools,resvg_py; print("Media imports OK")'
```

The destination paths are:

| Tool | Configured path |
| --- | --- |
| PHP | `/usr/bin/php8.3` |
| FFprobe | `/usr/bin/ffprobe` |
| FFmpeg | `/usr/bin/ffmpeg` |
| Python | `/opt/revupix-python/bin/python` |

The new `config/local.php` loads your preserved `config/hostinger-original.php` and overrides the host-specific settings. It sets `auto_start_worker=false` so ordinary page visits cannot bypass systemd and start a second supervisor. The database's `runtime_binaries` values are also updated, because those take precedence over file settings.

## Phase D — Preview the migrated site over HTTPS

### D1. Configure protected web access

On **Lightsail**, use the templates in the cloned helper directory:

```bash
cd /home/ubuntu/revupix-source/deployment/lightsail
sudo install -d -o root -g www-data -m 0755 /var/www/letsencrypt
sudo htpasswd -c /etc/nginx/revupix-preview.htpasswd preview
sudo chown root:www-data /etc/nginx/revupix-preview.htpasswd
sudo chmod 0640 /etc/nginx/revupix-preview.htpasswd
sudo install -o root -g root -m 0644 templates/revupix-https.conf /etc/nginx/sites-available/revupix
sudo ln -s /etc/nginx/sites-available/revupix /etc/nginx/sites-enabled/revupix
sudo nginx -t
sudo /usr/sbin/php-fpm8.3 -t
sudo systemctl enable --now php8.3-fpm nginx
sudo install -o root -g root -m 0644 templates/revupix-worker.service /etc/systemd/system/revupix-worker.service
sudo systemctl daemon-reload
```

Choose a temporary preview password at the `htpasswd` prompt. This gate is separate from the existing Revupix login. Do not run `htpasswd -c` again if intentionally adding more preview users: that option creates/replaces the file.

The Nginx configuration serves only `/srv/revupix/public`. It internally maps existing `/public/...` URLs without redirecting POST webhook bodies. The temporary Basic-auth gate is stripped before PHP so it is not mistaken for an app Bearer token. Bearer clients, merchant callbacks and the browser extension should be validated after the preview gate is removed in phase E.

Remove **only the target web maintenance flag** for preview. Keep all worker stop flags:

```bash
sudo rm -- /srv/revupix/storage/maintenance
```

### D2. Point only your computer at the new server

On Windows, open Notepad **as Administrator**, then open `C:\Windows\System32\drivers\etc\hosts`. Add one line using the actual static IP:

```text
3.106.212.171 revupix.finoptiz.com
```

Run `ipconfig /flushdns` in Windows, then open `https://revupix.finoptiz.com`. The preview gate should appear; use username `preview` and the password you just chose. The HTTPS certificate should be valid. If the old site appears, verify local DNS/secure-DNS behavior and the static IP before testing.

For an independent endpoint check from a terminal with curl, use the real static IP:

```bash
curl --resolve revupix.finoptiz.com:443:3.106.212.171 -I https://revupix.finoptiz.com/
```

Before supplying the preview password, expect 401 from the new Nginx gate. Do not add `-k`; the certificate must validate normally.

### D3. Check data and upload completion

Sign in with your **existing Revupix owner email and password**. No new default application login was created. Check organizations/members, grants, branding/themes, saved settings and a few existing media files. Verify original and result downloads and tenant permissions.

Upload one small, short MP4 to exercise the actual `upload.finish` request. It should finish inspection and thumbnail generation without the earlier process-launch 500. The render remains queued because processing is paused and workers are stopped. Use a small validation file rather than a large batch.

Do not exercise live paid purchases or modify customer entitlements during preview. Existing source records remain frozen. If a count/key check or required download fails, keep DNS unchanged and investigate while the snapshot is available.

## Phase E — Move the domain and enable only the new workers

### E1. Switch the Revupix subdomain

After validation, change only the Revupix subdomain record at its authoritative DNS provider:

| DNS field | Value |
| --- | --- |
| Type | A |
| Name in the finoptiz.com zone | `revupix` |
| Address | Actual Lightsail static IPv4; `3.106.212.171` only if that is still the assigned address |
| TTL | A short supported TTL such as 300 seconds during the move |

Replace a conflicting CNAME for this same name instead of leaving both. Check for an old Revupix AAAA record: update it to a configured Lightsail IPv6 address or remove that Revupix record for an IPv4-only deployment. Keep unrelated domains, mail records and nameservers unchanged.

Keep Hostinger in maintenance with its cron/worker restart disabled while DNS caches expire. Never let both cloned applications run workers against the same customer queues and cloud catalog.

Remove the one Windows hosts-file line used for preview and flush DNS. Confirm the hostname now resolves publicly to Lightsail. The correct public destination matters for payment callbacks and certificate renewal.

### E2. Remove the preview gate and enable processing

On **Lightsail**:

```bash
sudo cp /etc/nginx/sites-available/revupix /var/lib/revupix-migration/nginx-preview.conf
sudo sed -i '/# PREVIEW_AUTH_START/,/# PREVIEW_AUTH_END/d' /etc/nginx/sites-available/revupix
sudo nginx -t
sudo systemctl reload nginx
```

In **Revupix → Operations**, uncheck **Pause processing queue**, confirm **Encoder threads** is 1, and save. In **Owner workspace → Processing setup**, confirm **Cleanup workers** and **Branding workers** are each 1. Keep folder imports disabled until their new source paths are reviewed.

After confirming the old Hostinger workers remain stopped, start the target service:

```bash
sudo rm -f -- /srv/revupix/storage/supervisor.stop /srv/revupix/storage/suite.stop /srv/revupix/storage/worker.stop
sudo systemctl enable --now revupix-worker.service
sudo systemctl status revupix-worker.service --no-pager
sudo -u www-data /usr/bin/php8.3 /srv/revupix/bin/health.php --worker
```

Allow the first supervisor/worker loop to record its heartbeat before interpreting the health result. If the immediate check reports a missing heartbeat, inspect the service journal and repeat the health check after the first loop; do not start another supervisor.

The unified service includes cleanup, branding, cloud and account-maintenance workers. The copied SMTP/payment/cloud settings become operational with their existing pending work; the source must remain frozen. Do not additionally start workers with `nohup`, hPanel cron or a second systemd unit.

### E3. Complete the actual application checks

- Confirm the short validation MP4 progresses from upload through queue, processing and completion; download and play the result.
- Test an image and a branded export separately. Check audio, duration and picture quality rather than relying solely on a green status.
- Check Owner workspace → Processing setup and the server logs for fresh errors. The prior MariaDB `->>` queries are corrected in the included release.
- Test one organization admin and one creator account using their existing credentials; check that they see only their own permitted files.
- Verify owner complimentary/unlimited grants and allowance counters are preserved; a test completion should count once.
- Send the built-in SMTP test to your own administrator inbox and confirm receipt. Review actual gateway webhook deliveries/redelivery after the switch, using merchant test mode for test purchases.
- Verify existing S3/GCS access and a small upload/download before relying on cloud offload. Check provider IP allowlists if any were tied to the old host.
- Review Google Drive/OAuth callbacks and browser-extension origin. The same domain and legacy `/public` path handling help preserve endpoints, but external account settings still need validation.

### E4. Configure unattended HTTPS renewal

Once public DNS resolves to Lightsail and port 80 is reachable, switch the existing certificate from manual DNS to webroot validation:

```bash
cd /home/ubuntu/revupix-source/deployment/lightsail
sudo certbot reconfigure --cert-name revupix.finoptiz.com --authenticator webroot --webroot-path /var/www/letsencrypt --preferred-challenges http
sudo install -o root -g root -m 0750 templates/reload-nginx-after-renewal.sh /etc/letsencrypt/renewal-hooks/deploy/revupix-reload-nginx
sudo certbot renew --cert-name revupix.finoptiz.com --dry-run
sudo systemctl enable --now certbot.timer
sudo systemctl list-timers certbot.timer --no-pager
```

Do not treat an enabled timer alone as proof of renewal: the webroot test must succeed. Keep the ACME location reachable on port 80. [Certbot renewal instructions](https://eff-certbot.readthedocs.io/en/stable/using.html).

## If a step fails

Stop at the failing phase and share the command plus its error, without credentials or SQL dump contents. The fresh-host and empty-database guards are deliberate: do not delete markers or databases just to get past them.

Useful **Lightsail** diagnostics:

```bash
sudo systemctl status nginx php8.3-fpm mariadb revupix-worker --no-pager
sudo journalctl -u revupix-worker -n 60 --no-pager
sudo tail -n 60 /var/log/nginx/error.log
sudo tail -n 60 /srv/revupix/storage/logs/php.log
free -h
df -h /
```

A successful shell FFprobe check plus a failing web upload can indicate FPM configuration, permissions, temporary storage or a separate file error. Use the new API error details and matching server log entry rather than assuming every 500 is an installation issue.

If Nginx returns 502, verify PHP-FPM is running and its socket is `/run/php/revupix.sock`. If the worker starts and immediately exits, check persistent stop flags. If the PHP wrapper reports an unavailable old secret file, preserve/resolve that original private dependency rather than resetting the app key.

## Rollback and later operation

Before the public switch, rollback is straightforward: stop the target service if it was started, remove the local preview hosts entry, and resume the unchanged Hostinger installation after removing its maintenance/stop flags and restoring its recorded cron configuration. The original FFprobe/hosting limitation will still exist there.

After Lightsail accepts new uploads, account changes or payment events, changing DNS back alone would lose those new records. Freeze the new installation, take a fresh coordinated backup, and reconcile/migrate its changes before reopening the older copy. Keep exactly one writable live installation. Retain the original source snapshot until the new deployment and a recoverable backup are confirmed.

For planned worker shutdown on Lightsail:

```bash
sudo -u www-data touch /srv/revupix/storage/supervisor.stop
sudo systemctl status revupix-worker.service --no-pager
```

Wait for active work and children to finish before using `systemctl stop` or restarting. Systemd sends SIGTERM to the whole service control group; its stop timeout is not a graceful-drain timer. Remove persistent `supervisor.stop` before a later restart.

This 1 GiB-class machine is a starting environment for controlled validation. Caption models, long videos, high resolution and multiple creators rendering together have materially different resource demands. Measure peak RAM, disk growth and completion time before raising concurrency or announcing production capacity. The app's unlimited grant removes application allowances, not server resource limits.

## What was checked locally

The original preparation scripts received shell syntax checks, focused guard checks and independent review. The archive-based staging flow was tested with synthetic private state against the approved 452-file release. The GitHub mode adds pinned-manifest directory verification and stages only those approved files; use the verification command in A2 against the exact checkout you will deploy. Local guard and staging checks are not evidence of a running server.

The PHP settings helper received source review; run the PHP syntax and execution checks shown above on Lightsail. This preparation environment has no live Hostinger/Lightsail session, Nginx or MariaDB runtime, so package installation, imports, certificate issuance, DNS and browser processing have not been represented as remotely tested. No source backup, database import, password rotation or domain switch has been performed by writing these instructions.

The application release remains `20261203.1`. This deployment branch adds migration helpers and templates. It preserves the existing accounts when the real database and original keys are imported; it does not generate a new application owner or make the service live through GitHub alone.
