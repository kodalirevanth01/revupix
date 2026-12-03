# Incremental database update for u328475485_watermark

Use `database/u328475485_watermark_update.sql` for the existing database named **u328475485_watermark**. It is an incremental update for the supplied v8.5 application, including installations that already have the first creator/organization workspace update. It is not a fresh-install schema and does not contain account credentials or sample customer data.

## Included changes

| Area | Additive schema/data changes |
|---|---|
| Creator and organizations | 27 columns across users, organizations, invitations, creative teams and team publications; three indexes. |
| Existing organization setup | On installations with `workspace_schema_version < 1`, creates a General creative team for each eligible existing organization and adds its active members. Owners and organization administrators become managers; other active members become editors. |
| SaaS owner administration | Five columns, two unique demo-key indexes, and the `saas_grants` table. No grant or new main account is created automatically. |
| Cloud storage | `cloud_storage_profiles` and `cloud_storage_objects`, with their queue/account/version indexes. Existing provider credentials and selected profiles are preserved. |
| Version markers | Records workspace, SaaS and cloud schema version 1 only after structural and data checks pass. Existing v8.5 markers are preserved. |

The General-team backfill follows `bin/migrate-workspaces.php`: an organization qualifies only when its active owner belongs to it and it has no default creative team. Existing default teams and independent teams are left intact. An installation already marked workspace version 1 skips that backfill.

For active members without an embedded-editor identity, the SQL creates a fresh identity using the existing account name, email, password hash and role mapping. It allocates fresh numeric IDs and links those exact inserted IDs; it never adopts an existing embedded account merely because its email matches. An unmapped email collision blocks the data transaction so the relationship can be reviewed deliberately.

## Before importing

1. Export the current database and back up the matching application directory, including `config/app.key`, embedded authentication key, live configuration, uploads and outputs.
2. Put the application into maintenance and stop all media, cloud and account-maintenance workers. Keep new signups, invitations and account edits paused until validation finishes. SQL cannot itself create the application’s filesystem maintenance marker.
3. Confirm the selected database is exactly `u328475485_watermark`. The script contains both an explicit `USE` statement and a case-exact database guard.
4. Import the complete SQL file in **one connection**, using phpMyAdmin’s Import function or a normal MySQL/MariaDB client. Do not execute fragments, use a client’s “continue despite errors” mode, or import the application’s fresh-install schema over the existing database.

For staging, use an isolated MySQL/MariaDB server with a restored database of the same name. If staging uses a different database name, run the authenticated application upgrade there instead; the supplied SQL intentionally rejects a different name. Keep staging credentials and cloud resources separate from the live installation.

The database account needs the ordinary schema/update permissions, `CREATE TEMPORARY TABLES`, prepared statements and named locks. It does not need stored-routine, trigger or database-creation privileges. The supported application requires **MySQL 8.0+ or MariaDB 10.3+**, with **MariaDB 10.11+ recommended**, plus InnoDB and JSON functions. Existing application queries use window functions such as `ROW_NUMBER()`, so MySQL 5.7 is not a supported application runtime even though much of this migration uses older SQL syntax. Confirm the actual server version and privileges on the host.

## Guard and transaction behavior

The preflight checks the existing v8.5 tables, a minimum set of distinguishing columns, the unified identity view and known schema versions. The baseline markers must be `schema_version=6`, `suite_version=7`, `product_version=8`, and `release_85_schema=1`. Workspace/SaaS/cloud markers may be absent, 0, or 1; higher or malformed versions block the update. Missing older application migrations must be applied through the authenticated application upgrade path first.

The script acquires the same installation, media, cloud-transfer and account-maintenance locks used by PHP. It checks that this connection still owns them before writing data and committing. If another process holds a lock, preflight reports that it is busy and all permanent changes are skipped. Stop the relevant process and rerun the whole import.

Every permanent DDL operation is independently guarded. Missing fields/indexes are added and new tables use `CREATE TABLE IF NOT EXISTS`. Before backfill, final checks confirm all 83 relevant columns, their expected type/default properties, and 15 exact index definitions including uniqueness and untruncated indexed columns. An incompatible existing same-name field/index therefore blocks the data phase instead of being overwritten.

**DDL is not rolled back.** MySQL/MariaDB `ALTER TABLE`, permanent `CREATE TABLE`, and index creation can commit independently. If an import later fails, additive schema changes may remain. Keep the application in maintenance, review the first error and the final status, resolve the cause, then rerun the complete script. Do not remove populated tables to make an update “start fresh.”

Account/team backfill and version-marker writes occur in one separate InnoDB transaction. Temporary snapshots avoid referring to the same temporary table twice in a query. Expected insert counts and final owner/member/profile checks must pass before the script selects `COMMIT`; otherwise it selects `DO 0`. An unconditional `ROLLBACK` follows, so uncommitted data does not remain open if the import client continues to the end.

If the client stops at an error, close that database connection so uncommitted data and named locks are released. Never resume from a random later line. Account rows, subscriptions, purchased seat limits, current password hashes, provider secrets and media records are not reset by this update. Additive auto-increment allocation can leave harmless ID gaps after a failed transaction.

## Confirm the result

Successful imports end with **UPDATE COMPLETE 20261202.2** and `committed=1`, plus counts of General teams, memberships and embedded identities created. Those counts are zero when the existing workspace marker was already 1 or no eligible organizations needed backfill.

If the final result is **UPDATE NOT COMMITTED**, keep maintenance enabled and inspect the first error and diagnostic. A blocked baseline or failed lock causes no application-data mutation; a later failure can leave additive DDL installed while the data transaction is rolled back.

After a successful import, install the matching code update, run the read-only application checks, and validate creator setup, organization creation, invitations, role boundaries and ownership transfer from separate test sessions. Check the owner console, then run separate real-provider tests before activating S3 or GCS. Restart the supported supervisor/worker processes and only then reopen customer access.

## Reproducibility and validation boundary

`bin/build-update-sql.py` reads the canonical workspace, SaaS and cloud PHP migrations, embeds their SHA-256 digests, and generates this exact database update. Run `python3 bin/build-update-sql.py --check` to confirm source parity. `node tests/update-sql.cjs` verifies the generated counts, guards, lock names, transaction structure, non-destructive commands, fresh-identity mapping and temporary-table usage.

These are source-level checks. PHP, MySQL/MariaDB and the production database were unavailable for migration execution in the preparation environment. The SQL has not been claimed as executed successfully against the host. Validate it on an isolated restored copy before applying it to the live database.

Relevant official MySQL behavior: [prepared statements and permitted commands](https://dev.mysql.com/doc/refman/8.0/en/sql-prepared-statements.html), [implicit commits](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html), and [temporary-table restrictions](https://dev.mysql.com/doc/refman/8.0/en/temporary-table-problems.html).
