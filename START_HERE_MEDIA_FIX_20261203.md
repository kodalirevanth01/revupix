# Revupix — upload completion and MariaDB compatibility fix

**Release:** 20261203.1  
**Package:** Revupix_Media_Fix_FULL_CODE_20261203_1.zip  
**Prepared:** 3 December 2026

## What your server log proves

The upload failed in `public/api.php` → `probe_media()` → `run_process()`. PHP reported `proc_open(): Exec failed: No such file or directory`. The configured FFprobe program could not be executed. A missing or wrong executable path is the first check; if the file exists, its executable loader, libraries and the web PHP execution environment also need checking. The log does not prove that the watermark detection algorithm ran and failed. The next upload step also needs FFmpeg for its thumbnail.

The repeated scheduler and maintenance failures are a separate SQL compatibility issue: the running code still sends expressions such as `m.processing_json->>'$.stage'` to a MariaDB server that rejects them. The supplied database export identifies MariaDB 11.8.9. This release uses `JSON_UNQUOTE(JSON_EXTRACT(...))` in all seven affected expressions across `app/account-allowance.php`, `app/auto-wait.php` and `app/experience.php`. These replacements were already in release 20261202.2; continued arrow errors mean an older deployed copy, a worker that loaded old code, or cached PHP still needs attention.

**There is no new database migration for these two errors.** Importing a SQL file cannot install FFprobe or replace PHP query text. The included `database/u328475485_watermark_media_diagnostics.sql` only reads the database and checks the compatible JSON functions. Do not import `database/schema.sql` over your existing database.

## 1. Replace the code at the actual application root

Back up the current code and database. Pause new uploads and allow active jobs to finish, then stop the existing supervisor and its children using the hosting service controls. Do not launch a second supervisor alongside it.

Your log identifies this application root:

```text
/home/u328475485/domains/revupix.finoptiz.com/public_html
```

Merge the ZIP contents into that directory, replacing supplied code files. The archive has no parent folder. After extraction, the existing root should contain `app/`, `bin/`, `config/`, `modules/`, `public/` and `worker/`. Do not extract a second full copy into `public/`, `bin/`, `config/` or a new folder named after this ZIP.

Keep the existing private configuration, database, `config/app.key`, `modules/brand/config/auth.key`, hosting files, installed media binaries/models and all live `storage/` contents. They are excluded from the release. Do not replace your configuration with `config/example.php`; example executable paths are not installed programs.

The full package keeps the previously prepared creator, organization, owner console, theme and private cloud-storage code. This release changes media process diagnostics, upload finalization/recovery, upload error presentation, asset cache identifiers, and deployment diagnostics. It does not implement the additional backlog described in the audit report.

If the separate SaaS/cloud schema upgrade is still pending, follow `START_HERE_20261203.md` for that already-prepared upgrade. It is independent of this media fix. Do not repeat migrations solely because the media log contains SQLSTATE 1064.

## 2. Configure an FFprobe and FFmpeg that actually run on this host

In the studio sign in as the product owner and open **Owner workspace → Processing setup**. Supply the full paths of the installed FFprobe and FFmpeg executables. Saved owner overrides take precedence over file-based settings, so correct a stale override as well as the configuration file if applicable. A blank override uses the existing configured default; it does not guarantee discovery of a valid program.

With a hosting terminal, these commands locate commands on that terminal's PATH:

```bash
command -v ffprobe
command -v ffmpeg
```

If found, run the reported paths with `-version`. Use those verified absolute executable paths in Processing setup only after checking that the web PHP user can execute them too. Typical Linux paths such as `/usr/bin/ffprobe` are examples, not a claim that they exist on your hosting.

If the commands return nothing, ask the host whether FFprobe and FFmpeg are installed and executable by PHP for this site. If a binary exists but launching it still reports “No such file or directory”, the host needs to inspect its loader/library compatibility and PHP's execution environment. Merely uploading an arbitrary binary or changing the database is insufficient.

If the hosting plan cannot run these programs or persistent workers, the processing service needs a compatible hosting environment. AWS S3 or Google Cloud Storage stores files; it does not execute this application's FFmpeg pipeline.

## 3. Run the bundled diagnostic

From the application root, using the host's intended PHP 8.3+ CLI executable:

```bash
php bin/diagnose-media.php
php bin/diagnose-media.php --json
```

Use either readable text or JSON. The script is CLI-only. It reports effective FFprobe/FFmpeg paths, executable launch results, PHP/process capabilities, required folder checks, database version and the relevant PHP query compatibility checks. It does not modify application rows, provider settings, credentials or uploaded media. It captures bounded version output through process pipes and creates no diagnostic temporary files. Do not publish its output as a public webpage because executable paths describe your server.

The CLI's user, PHP configuration and permissions may differ from the web PHP environment. A passing CLI launch is useful evidence, but the owner launch checks and an actual browser upload must confirm web execution. Existing “Configured”/“Available” checks alone only inspect configuration and file availability; they do not prove a completed media export.

If you only have File Manager, configure the paths in the owner screen and ask hosting support to run the diagnostic from the directory above. You do not need to expose a new unauthenticated diagnostic URL.

## 4. Load the new code and retry the existing upload

Restart the existing supervisor and its child workers through the hosting service controls. The supervisor entrypoint is `worker/suite.php`; use the installation's existing service configuration. Ask the host to refresh the site's PHP worker/OPcache if it keeps serving old code after replacement.

Open the studio, hard-refresh, then use View page source to confirm:

```text
assets/studio.js?v=20261203.1
```

In File Manager, `BUILD_MANIFEST.json` should say release `20261203.1`. The three PHP files named above should contain `JSON_UNQUOTE(JSON_EXTRACT(` instead of the SQL JSON arrow expressions. Browser cache refresh does not restart a PHP background worker.

For this specific log, FFprobe failed before the original finalization code renamed the completed `.part` file. Once the runtime works, selecting the same file in the same batch can resume and retry validation if that upload and its temporary file still exist. Do not delete the batch or reset database rows first. Retention cleanup or another action may have removed old temporary bytes; the diagnostic database query alone cannot prove they remain.

The revised upload code preserves completed temporary media through probe/thumbnail failures, and the interface distinguishes validation/processing trouble from interrupted byte transfer. A failed page refresh after a successful finish is no longer counted as a failed upload. Existing older rows already marked `failed` are not silently rewritten by this release.

## 5. Validate the complete flow on the host

1. Run `php bin/lint-release.php` to parse the packaged PHP files.
2. Run the focused isolated upload-finalization test described in `docs/VALIDATION_MEDIA_FIX_20261203.md`.
3. Run `php bin/diagnose-media.php` and fix unavailable executable or directory checks.
4. Resume the existing file if its upload remains open. Otherwise upload one short video through the normal studio.
5. Confirm `upload.finish` succeeds, a thumbnail appears, the job queues, the worker produces an output, and the downloaded output plays. Inspect the actual removal quality.
6. Check new log entries after the restart: no `proc_open` execution failure and no scheduler/maintenance SQL JSON-arrow syntax errors.
7. Then try two short videos concurrently using the intended creator/organization accounts and verify usage accounting.

If `upload.finish` succeeds but processing later fails, collect the new job error and matching worker log. That is a later pipeline stage; do not assume the upload fix proves every detector, Python dependency or codec is ready.

## Verification boundary

See `docs/VALIDATION_MEDIA_FIX_20261203.md` for the exact preparation checks. The preparation environment has no PHP or MariaDB executable and did not access your live hosting. No live database changes, binary installation, provider calls or actual PHP media export were performed here. PHP regression scripts are supplied for host execution, not represented as already passed.

The complete source audit is `docs/SAAS_PENDING_FEATURES_20261203.html`. It identifies remaining defects, unimplemented SaaS scope, hosting/provider setup and acceptance tests. Source presence is not proof of production readiness.

## Official references

- MariaDB JSON_EXTRACT: https://mariadb.com/docs/server/reference/sql-functions/special-functions/json-functions/json_extract
- MariaDB JSON_UNQUOTE: https://mariadb.com/docs/server/reference/sql-functions/special-functions/json-functions/json_unquote
- PHP proc_open: https://www.php.net/manual/en/function.proc-open.php
