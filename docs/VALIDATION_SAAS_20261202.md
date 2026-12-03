# SaaS release validation — 20261202.2

This report records evidence for the final source update. It separates executable checks completed during preparation from tests that require the deployment environment. No production database, customer account, merchant account, email recipient or cloud bucket was changed while preparing this release.

## Executed checks

| Check | Observed result | What it establishes |
|---|---|---|
| `tests/public-demo.cjs` | Passed | Preview timing, pause/replay, visibility/modal suspension, comparison control and reduced motion. |
| `tests/workspace-views.cjs` | Passed | Billing eligibility, account security, team roles, inbox, support and workflow states. |
| `tests/workspace-sample.cjs` | Passed | Opt-in/authenticated sample, valid packaged sample media, regular upload path and cancellation. |
| `tests/brand-studio-entry.cjs` | Passed | Shared landing/direct studio entry, cache versions, escaped identity and editable welcome text. |
| `tests/workspace-brand.cjs` | Passed | Embedded routes, project links, draft save, active-upload guard and navigation behavior. |
| `tests/clean-retry-ui.cjs` | Passed | Batch actions, duplicate-click guard, deferred resets, cancellation, comparison and upload handoff. |
| `tests/result-preview.cjs` | Passed | Video/image preview, polling continuity, navigation and downloads. |
| `tests/suite-routes.cjs` | 10 route cases passed | Safe authentication-return destinations and legacy forwarding. |
| `tests/route-integrity.cjs` | 31 destinations, 39 assets and 5 redirect contracts passed | Catalogue routes/asset references exist and canonical redirects preserve request contracts in source. |
| `tests/workspaces-ui-vm.cjs` | 33 contracts passed | Creator/org setup, escaping, role-sensitive management, invitations, seats and linked teams using API/DOM doubles. |
| `tests/operations-ui.cjs` | Passed | Engine status, actual counts, unavailable disk, paused queue, empty states, escaping and role-filtered tools. |
| `tests/saas-ui-vm.cjs` | 62 contracts passed | Owner console actions, field names, secret handling, theme preference/default behavior and forced-password flow before protected workspace initialization. |
| `tests/cloud-storage-source.cjs` | 40 contracts passed | Owner/schema gates, private endpoints, credential redaction, source identity/lifecycle, restore checks, backup hold and integration hooks. These are source assertions, not live network operations. |
| `tests/update-sql.cjs` | 38 contracts passed | Exact database guard, non-destructive additions, required structure, lock coordination, transaction safety, backfill identity mapping and temporary-table use. |
| `tests/schema-indexes-source.cjs` | 31 contracts passed | All new stage indexes are checked for exact definitions; missing-index repair and newer-marker gates are wired into upgrade/readiness. These are source checks. |
| Canonical JavaScript syntax | 27 files passed `node --check` | Browser source parses as JavaScript. |
| SQL generation parity | Passed `python3 bin/build-update-sql.py --check` | SQL is reproducible from the canonical migration definitions and source digests. |
| Python syntax | Both build scripts compiled | `bin/build-release.py` and `bin/build-update-sql.py` parse as Python. |

The fifteen Node suites use source checks, VM execution and DOM/API doubles where stated. They do not execute PHP, simulate a complete database engine or establish visual correctness in a real browser. The SQL parity report covers 32 added columns, five added indexes, three new tables, 83 relevant final columns and 15 final indexes.

## Source review and corrected integration issues

The review followed owner actions from the console through server routes and data/worker behavior. It covered organization role/seat boundaries, one-time credentials and forced password changes, finite/unlimited grants, configuration allowlists and encrypted secrets, separate worker pools, source/output cloud discovery, ownership checks and managed remote deletion.

Concrete defects corrected before packaging included:

- Cleanup and workflow/retention activity could overlap a backup after a render finished. Supervisor work now uses the shared media coordination lock and rechecks maintenance/backup state; finished child jobs no longer sweep retention independently.
- Re-evaluating the backup table list after deleting settings could omit newer SaaS/cloud tables. Restore now freezes the list before mutation and uses it throughout.
- A historical cloud snapshot could lose records needed to remove newer remote objects or falsely restore a ready status. Cloud reconciliation refuses incompatible current catalogs, preserves current compatible credentials and cleanup metadata, queues historical objects and holds all cloud work until owner revalidation.
- A restored trash item with unchanged content could remain permanently marked deleted. Discovery now gives a restored live source a fresh immutable key after prior deletion finishes.
- The old clean release allowlist omitted embedded-editor worker files. The release now explicitly requires both embedded worker entry points.
- The container recipe referenced private hosting configuration that must not be distributed. It now uses a separate safe example template populated from deployment environment values.
- Legacy MySQL JSON arrow expressions were replaced with function syntax for the application's intended MySQL/MariaDB compatibility.
- Upgrade readiness now checks the new stages' exact index definitions as well as tables, columns and markers. Missing indexes can be added on a repeat upgrade; incompatible existing definitions are reported instead of silently replaced or accepted.

Source review cannot prove the absence of other defects. The PHP/database/provider acceptance below remains necessary before customer launch.

## Package verification

`bin/build-release.py` selects the canonical runtime tree, excludes accidental nested project copies, and rejects private files, runtime data, symlinks and unsafe paths. It includes the actual main/embedded workers, migrations, frontend assets, SQL, deployment templates, tests and guides.

The builder verifies archive CRCs, required files, unique paths and each file's bytes/SHA-256 against `BUILD_MANIFEST.json`. Embedded-editor source assets must exactly match their served copies. The separately supplied SQL must match the SQL inside the ZIP. The release is then extracted into a fresh directory and the fifteen Node suites and SQL parity check are rerun there, so validation covers the distributed content as well as the working source.

The checksum file identifies the ZIP, standalone SQL and HTML guide. It is not a digital signature or a substitute for deployment testing.

## Checks not executed here

PHP and MySQL/MariaDB executables and a working browser engine were unavailable. No PHP lint, PHP/OpenSSL execution, database migration transaction, real-browser visual inspection, end-to-end PHP rendering, SMTP delivery, merchant transaction, webhook callback or live S3/GCS transfer has been claimed as passing.

The following test/diagnostic code is supplied:

| Command or suite | Run where | Purpose and boundary |
|---|---|---|
| `php bin/lint-release.php` | Host with PHP CLI | Parses every PHP file listed in the supplied manifest without executing the application. |
| `php bin/check-workspaces.php` | Configured staging/host | Read-only workspace/schema/ownership/team/health checks. |
| `php bin/check-saas.php` | Configured staging/host | Read-only SaaS/cloud schema, database version, owner/grant, runtime and configuration checks. Does not test provider connectivity. |
| `php tests/cloud-storage.php` | PHP/OpenSSL environment | Pure signature, assertion, validation and redaction contracts; no provider calls. |
| `php tests/cloud-backup.php` | PHP/OpenSSL environment | Pure credential/key and catalog reconciliation contracts; no provider calls. |
| `tests/workspaces.php` | Disposable `revupix_workspace_test_<8 hex>` database; `WORKSPACE_TEST_ALLOW=1` | Organization and team database acceptance. |
| `tests/saas-owner.php` | Disposable `revupix_saas_test_<8 hex>` database; `SAAS_TEST_ALLOW=1` | Owner provisioning, role boundaries, grants, sample-account idempotency and password behavior. |
| `tests/cloud-storage-integration.php` | Disposable `revupix_cloud_test_<8 hex>` database; `CLOUD_STORAGE_TEST_ALLOW=1` | Ownership, enqueue idempotency, retention/trash/deletion, editor identity, coordination and restore hold. |

Install the complete schema in each disposable test database before running its domain tests. Additive migrations may run before a fixture transaction; transaction rollback does not undo DDL. Do not point fixture/reset/restore suites at `u328475485_watermark` or another customer database.

## Required host acceptance

1. **Migration:** restore a staging copy, apply the exact SQL or authenticated upgrade, confirm the success marker, repeat once, and compare existing users/media/subscriptions/settings. Encrypted values must remain readable with the original key.
2. **Roles:** use separate owner, personal creator, organization admin and organization creator sessions. Confirm provider settings/free grants are owner-only, seats include invitations, and changed IDs do not expose private media.
3. **Credentials:** create/reset a validation user, confirm mandatory replacement precedes API/editor access, and verify old sessions/tokens stop working after a change.
4. **Processing:** run the supervisor and finish images plus short videos through cleanup and branding. Queue two eligible videos together, inspect actual simultaneous processes, then lower the per-account cap and verify dispatch respects it.
5. **Email:** send the owner-initiated transport test and confirm inbox delivery. Exercise signup verification, reset, invitations and completion notices using the final HTTPS URL.
6. **Billing:** with merchant sandbox credentials, test checkout, signed/replayed webhooks, plan/seat updates, invoices, cancellation and refund entitlement behavior. Price-read checks alone do not establish any of these.
7. **Cloud:** test each intended private bucket separately, verify copies from both engines, restore a deliberately removed staging cache file, attempt wrong-account access, rotate credentials, and exercise retry/trash/retention/deletion.
8. **Recovery:** use a media-inclusive current-catalog backup on an isolated installation. Confirm owner/session/config/media restoration and the cloud hold; enable, test and activate the intended profile deliberately. Keep provider bucket and staging scope separate from production during this rehearsal.
9. **Design:** inspect all three themes on desktop and mobile, long names, focus visibility, dialogs, tables, logo contrast, the embedded editor and upload handoff. VM tests do not replace this visual pass.

`START_HERE_SAAS_20261202.md`, `docs/SAAS_RELEASE_20261202.md`, `docs/CLOUD_STORAGE.md` and `docs/SQL_UPDATE_20261202.md` describe the exact deployment/configuration behavior and supported boundaries.
