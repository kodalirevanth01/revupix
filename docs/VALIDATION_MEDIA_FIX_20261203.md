# Media-fix validation — 20261203.1

Prepared 3 December 2026. This records preparation checks and their limits, not a live-host acceptance result.

## Changes under review

- `app/media.php`: exact configured executable/process/temp-storage checks, actionable errors without public paths or stderr, inspected FFprobe output, and optional thumbnail source/target arguments for private staging.
- `app/upload-finalize.php`: preserves the complete partial upload through probe/thumbnail failure, handles source promotion and uncertain metadata-commit recovery without deleting committed media.
- `public/api.php`: integrates the helper under the existing upload lock and ownership checks; locks metadata in a transaction and guards storage handles. No new schema or account permissions.
- `public/assets/studio.js`: stage-aware errors and one read-only state reconciliation after failed finish; successful upload stays successful when display refresh fails.
- `bin/diagnose-media.php`: CLI-only, read-only effective runtime/source/database checks with explicit web-versus-CLI limits.
- Current copies of `app/account-allowance.php`, `app/auto-wait.php` and `app/experience.php` use portable JSON function syntax. The seven replacements already existed in 20261202.2; this package includes them as part of a coherent deployment.
- Cache identifiers are updated in `public/app.php`, `public/assets/site.js` and its compatibility copy `public/site.js`.

## Executed preparation checks

| Check | Evidence | What it does not establish |
|---|---|---|
| Upload-error/recovery VM suite | `node tests/upload-errors-ui.cjs` — 44 checks | Real browser, PHP endpoint, database or hosting behavior |
| Finalization source contracts | `node tests/upload-finalize-source.cjs` — 22 contracts | Execution of filesystem operations or database commits |
| Diagnostic source contracts | `node tests/diagnose-media-source.cjs` — 17 contracts | Launch of FFprobe/FFmpeg or actual database access |
| Saved-upload prefix checks | `node tests/upload-recovery-v8.cjs` — both checks | A live interrupted transfer |
| Existing focused UI contracts | Clean retry, results preview, sample upload, studio entry, route integrity, SaaS console, workspaces, workspace views, operations, embedded branding, suite routing and cloud source checks | Provider settlement, email delivery, visual layout or PHP integration |
| Changed JavaScript syntax | `node --check` for studio.js, both site loaders | Runtime/browser success |
| Canonical JSON compatibility review | Seven original arrow expressions across three files; no remaining SQL `->>` in the canonical PHP application paths | Stale workers or PHP opcode caches on the live host |
| Release packaging | Required files, root layout, ZIP CRC, complete manifest hashes, mirrored editor assets and private-file exclusions checked by `bin/build-release.py` | A deployment already performed on hosting |

The current focused run includes 16 Node suites plus three changed-JavaScript syntax checks. The machine-readable preparation record is retained with the handoff work; individual test files are included in the ZIP.

## PHP tests supplied, not executed here

PHP and MySQL/MariaDB executables were unavailable. These focused tests use private temporary fixtures and do not load the production configuration or mutate application data:

```bash
php tests/upload-finalize.php
php tests/diagnose-media.php
```

The finalization fixture covers complete upload success, missing probe, thumbnail failure, incomplete bytes, failed/ambiguous metadata callbacks, retry without byte transfer, thumbnail-publication failure and preservation of an already committed source. Database callbacks and media programs are stubbed; it is not a database/media integration test.

The diagnostic fixture covers detecting legacy SQL in PHP strings, ignoring comments/nested copies, reading the manifest, detecting changed/missing compatibility files and sanitizing exception reports. It does not run external media programs.

Before normal use on the host:

```bash
php bin/lint-release.php
php bin/diagnose-media.php
```

Run the diagnostic with the intended PHP 8.3+ executable. Its successful version command does not prove that web PHP runs with the same permissions or that an actual file can be decoded and rendered. The first command only parses PHP files; the second reads configuration/database information and executes fixed media version commands. Do not expose diagnostics publicly.

## Required live acceptance

1. Verify the effective FFprobe and FFmpeg paths in Owner workspace → Processing setup. Correct stale saved overrides; installing this PHP release does not install binaries.
2. Deploy in the actual application root and restart the existing supervisor/child workers plus web PHP opcode cache through supported hosting controls.
3. Revalidate the preserved upload where it still exists, then run one short video from upload through thumbnail, queue, cleanup and protected download.
4. Confirm new logs contain no executable-launch failure and no scheduler/maintenance JSON-arrow syntax error.
5. Exercise the failure/retry and concurrency cases on a staging copy; confirm usage accounting and access isolation.

Do not claim that “watermark removal is fixed on production” until those actual-host checks pass. If validation succeeds but a later worker step fails, inspect that new processing error separately.

## Remaining limitation in recovery

The new UI reconciles a failed finish response while the page remains open. A browser that closes immediately after a successful commit can still reselect the same file through `upload.start`, whose resume lookup only matches `uploading` rows. Retrying `upload.finish` by the existing media ID is idempotent, but complete cross-session duplicate prevention is still a backlog item. Old failed rows are not automatically reset or rewritten.
