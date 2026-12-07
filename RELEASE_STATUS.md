# R01 coverage and limitations

Prepared against the GitHub main source reviewed on 2026-12-07. This is an incremental stabilization candidate; the 17 audit defects are not all closed. Implemented changes are not a claim of live Laragon/MySQL acceptance.

| Audit item | Delivered in the all-files update |
|---|---|
| Branding upload failure (new urgent issue) | Deterministic SHA-256 fallback for insecure local HTTP, full-file fingerprint in bounded chunks, upload status reconciliation, bounded chunk retry, idempotent finish by upload session, checked write/flush, ownership-bound recovery, disk and executable diagnostics, transactional asset/session registration. Both frontend copies updated. |
| R04 removal upload recovery | IndexedDB recovery hint linked to user, batch, name, size and existing content identity; server reconciles already-finalized media before creating another. Works where browser storage and hashing are available. |
| R16 personal backup size | New queued backups respect the FPM restore upload limit (up to 512 MiB); final archive size checked before publishing. Existing large or previously queued backups may still require separate handling. |
| R17 custom fonts in personal backups | Pending. |
| R18 pending invitations/seat reductions | Members plus distinct unexpired invitations counted on initial checkout and plan change; subscription-change transaction rechecks. Initial checkout/invite/webhook interleavings need live tests and further hardening as needed. |
| R19 obsolete branding worker slider | Displays real platform worker count; writes directed to owner Processing setup rather than ineffective legacy setting. |
| R20 complete cloud recovery | Pending, including derivative restoration and every downstream consumer. |
| R21 owner pagination beyond 1,000 records | Pending. |
| R22 organization member personal profile | Adds personal profile form under organization settings, using existing authorized workspace.profile route without leaving organization. |
| R23 date display timezone | Main studio niceDate uses saved workspace profile timezone with fallback. Other branding/email/provider timestamp displays remain to validate. |
| R24 organization-linked team management | Branding UI links organization-related teams to the canonical team manager; independent teams retain local create/manage. |
| R25 client review drawing/playback | Pending. |
| R26 private review notifications | Pending. |
| R27 publication history and restore | Pending. |
| R28 shared custom font copying | Pending. |
| R29 dialog accessibility | Main and branding generic dialogs get linked accessible titles. Specialized dialogs, screen reader and keyboard acceptance still needed. |
| R30 support links and counters | New support reply notification routes to specific ticket, deep-link opens it, reply refreshes ticket list and counts. Existing old generic links remain valid. |
| R31 catalogue copy | Removes fixed retention count and clarifies owner grants for individuals and organizations. |

## Test evidence

- 16 focused Node tests passed: SHA-256 test vectors and random inputs up to 4 MiB, secure/fallback equivalence, full-file middle-byte change, kind separation, lost chunk acknowledgement, lost finish acknowledgement, no blind retry, recovery marker cleanup, authorization errors, and pause behavior. Network calls were mocked.
- 8 isolated PHP/media checks passed: real FFmpeg video generation, FFprobe inspection, thumbnail generation, missing executable, session-ID validation and removal of private asset paths. Database calls are not exercised by this test.
- 17 transformed existing files linted successfully using PHP and Node (11 exact GitHub blob matches, 6 older matching-anchor fixtures); the new PHP helper was linted separately. For the remaining 5 exact-source files, required edit anchors were checked against the GitHub source but full transformed syntax checks have not been run in this environment. The updater repeats source and syntax checks on your checkout before writing.
- The exact-source nine-file branding overlay passed a dry-run/apply/byte equality/rollback test and a modified-file refusal test. All nine were syntax checked in this run.
- No live PHP/MySQL transaction, concurrent customer session, provider checkout, browser UI, Laragon or AWS acceptance run was possible here. CLI environment lacks PDO MySQL driver and mbstring. MySQL and MariaDB compatibility and all payment/provider flows require real integration tests.

## Remaining release gates

Fix pending audit items above; perform all local browser and database tests in R01_TEST_PLAN.md; test engine interruption, multiple organizations, multiple simultaneous uploads and billing races; validate secret protection, HTTPS, backups and production rollback. The source-only update does not include a new SQL migration or change production state. Finish and approve these gates before deploying to AWS or marking R01 complete.
