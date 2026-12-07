# Revupix R01 — local stabilization update (2026-12-07)

This is a source-only update for the canonical Revupix 20261203.1 files observed on the GitHub `main` branch of `kodalirevanth01/revupix`. It does not reinstall Revupix. It contains a guarded source updater for 23 files (22 existing, one new), a ready-to-copy nine-file branding overlay for the immediate Add Watermark Studio problem, and isolated tests.

**Scope:** R01 stabilization candidate, not full R01 acceptance. See RELEASE_STATUS.md for exact coverage and remaining audit items. Do not deploy to AWS yet.

## Recommended installation (Windows/Laragon)

1. Make a normal backup of your local database and uncommitted code. Pause uploads and stop the existing background worker; stop Apache before replacing application code. Leave MySQL data unchanged. Close active editor tabs.
2. Extract this ZIP to a separate directory, for example `D:\Revupix_R01`. Do NOT extract over `D:\laragon\www\watermark-remover`.
3. Open PowerShell in the extracted folder containing `apply-r01.py` (Python 3.9+ required).

```powershell
cd D:\Revupix_R01
py -3 .\apply-r01.py --root "D:\laragon\www\watermark-remover" --check
```

If `py` is not available but Python is on PATH, replace `py -3` with `python`. If the check reports a version mismatch, stop. The tool requires the exact inspected source (CRLF/LF differences are accepted). Do not force the update over locally modified code. If PHP and Node are on PATH, the check also lints the proposed files; otherwise it reports zero for that runtime.

4. After **all** checks pass, apply the update:

```powershell
py -3 .\apply-r01.py --root "D:\laragon\www\watermark-remover" --apply
```

The updater makes an automatic source backup in a sibling directory, e.g. `D:\laragon\www\revupix-r01-backup-YYYYMMDD-HHMMSS-...`. Save that exact path. No database, secrets, uploaded media, storage folder, environment settings or repository metadata are copied or reset. No new SQL migration is required for this subset of R01. Existing SaaS/branding schema upgrades must already be installed.

5. Start Apache and MySQL. Restart the existing local Revupix worker using your existing startup method; do not launch duplicate supervisors. Sign in at `http://localhost/watermark-remover/public/` (or your usual Laragon site URL), hard refresh Ctrl+F5, and test Add Watermark Studio. Test on localhost or HTTPS first. HTTP compatibility does not protect passwords/media in transit; HTTPS remains mandatory for production.

### Immediate branding-only alternative

If you only want the Add Watermark Studio fix, the exact-source nine-file overlay is under `branding-overlay/`. It includes both copies of the branding JavaScript, the PHP API/media/backup changes, branding page cache-bust and new upload helper. **Use the guarded branding-only scope** rather than blindly overwriting files:

```powershell
py -3 .\apply-r01.py --root "D:\laragon\www\watermark-remover" --scope branding --check
py -3 .\apply-r01.py --root "D:\laragon\www\watermark-remover" --scope branding --apply
```

You can also copy the contents of `branding-overlay` into the existing project root after its check passes and a manual backup is created. That does NOT apply the other R01 fixes. The guarded installer is preferred. Roll back the branding-only patch before running the all-files updater, since the updater intentionally refuses modified files.

### Rollback

Stop Apache and the workers. Use the exact backup path printed by the updater, not the example below:

```powershell
py -3 .\apply-r01.py --root "D:\laragon\www\watermark-remover" --rollback "D:\laragon\www\revupix-r01-backup-REPLACE-WITH-ACTUAL-PATH"
```

Rollback checks hashes and refuses to erase edits made after installation. It restores source files only; customer/application data is unaffected. Restart Apache and workers after rollback.

## Testing

Follow R01_TEST_PLAN.md. In particular, verify a new small MP4 uploads, thumbnail appears, transparent logo can be placed, preview plays, and finished export downloads with the expected watermark. Also test removal after the update. New branding fingerprints cover the whole file via ordered chunk hashes. Old incomplete branding uploads used a different fingerprint format; the new uploader starts a new session, so manage abandoned old sessions through the existing storage UI. Do not delete active uploads.

If an upload still fails, capture the exact browser error, failed `brand/api.php?action=...` request and response status, and the latest private branding PHP log `modules/brand/storage/logs/php.log`. Do not send passwords or secrets. Check that the owner Processing setup points to actual executable files (`ffmpeg.exe`, `ffprobe.exe`, Python and PHP) accessible to the Laragon runtime.

## Repository handoff

After local acceptance, review `git diff` and add only the changed application source files. Keep the patch archive, backup directory, private config, logs and uploaded media outside Git. This update intentionally does not rewrite BUILD_MANIFEST.json or the old immutable Lightsail migration kit. Rebuild and revalidate the release manifest before using the existing AWS staging verifier. No GitHub or AWS changes were made by this package.
