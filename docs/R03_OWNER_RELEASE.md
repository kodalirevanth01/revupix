# Revupix R03.1 — Owner workspace (candidate)
Prepared 8 December 2026. Base: R02 commit f8ca16696d9975018962983cedce981c0977c860.
This is an incremental candidate, not a fresh installer or a complete R03 acceptance sign-off.

## Added
- Owner overview: account and organization totals, cleanup and branding export counts, disk space, recorded invoice receipts grouped by currency, readiness checks, recent audit events, worker heartbeats and support/mail counts.
- Server-side paginated accounts and organizations, literal text/ID search, exact organization member filter, account status filters, and active complimentary grants.
- Owner-confirmed provisioning of a personal creator, organization owner, or creator in an existing organization. Organization owners remain ordinary platform users; organization membership is not platform-admin access. Passwords are generated, returned once, not audited, and recipients must be instructed to change them. This older baseline does not yet enforce a first-login password change.
- Password-confirmed suspension/reactivation and reset, protected owner account, device-token/session revocation, existing account limits. Organization owners cannot be suspended until ownership is transferred.
- Finite or unlimited complimentary grants, with expiry, seat count, duration, dimensions and concurrency. Organization grants share one monthly allowance. Private internal plans are inactive in the public catalogue, zero-priced, and protected from normal plan editing; only an active complimentary internal plan may have the unlimited sentinel. Storage limits remain independent. Grants do not cancel paid subscriptions.
- Owner processing controls for queue pause, cleanup encoder threads, branding export slots, minimum free disk and retry settings. Cleanup is still a single worker on this older baseline; one additional studio task may run alongside branding exports.
- Paper, Ivory and Midnight themes restored; platform owner default and browser-level preference.
- Owner access restrictions on legacy global account and administration routes; existing operations/support remain available to platform staff. Branding capacity changes use the owner controls.
- MySQL/MariaDB-compatible JSON expressions and new cache versions for branding upload and capacity scripts.

## Retained functionality
R02 tenant/platform SMTP, automatic video care, and R01 uploads/contrast/guides must already be installed. Existing product, branding, payment configuration, backup/restore, operations, and support screens are linked rather than duplicated. This release does not install Linux executables or change the database schema. R02 notifications.mail_org_id is a prerequisite.

## Not complete
The newer dormant SaaS and cloud modules use a different schema/runtime than the active R02 code. Do not include them wholesale in this update. Active S3/GCS configuration and end-to-end retrieval, additional organization admin roles and first-login password change, true service-wide feature flags, parallel cleanup workers, automated off-site backups/maintenance, alert delivery, and cost/profit reporting require further integration and acceptance. The overview displays invoice records, not audited revenue/profit. Existing external SMTP/payment providers and media workflows must be tested separately.

## Deploy on the established Lightsail LAMP instance
Use a private maintenance window, a verified instance snapshot and database dump. Keep existing database, encryption keys, storage trees, local config and service definitions. Use a secure SSH tunnel for credential or password testing until the site has HTTPS. Never enter real SMTP or payment credentials over ordinary public HTTP.

Fetch the branch into /home/ubuntu/revupix-source; it is not the live application. Extract deployment/r03-update.py from the exact reviewed commit. Run it with --check and --ref pointing at that commit. The helper verifies the release's exact changed paths, compares existing source to the pinned R02 base (normalizing line endings), checks R02 prerequisites, lints PHP, checks JavaScript if Node exists, and runs pure PHP unit checks. It aborts if the live version is not compatible; do not bypass the check or rsync the entire repository.

After successful preflight and verified backups, finish active jobs, stop Apache and the existing worker, run the same helper with --apply, then execute:
    cd /srv/revupix
    sudo -u www-data php8.3 bin/check-r03.php

This is a read-only schema/overview/directory check. If the R02 email schema is absent, apply only the existing R02 migration after backup and rerun the checker. If R03 database checks fail, use the helper's --rollback /var/backups/revupix-r03-... option while services are stopped, or investigate the mismatch. Source rollback does not undo account/grant changes made after acceptance testing.

Restart PHP-FPM, Apache and the existing worker only after checks pass. Test #admin/overview, #admin/users, #admin/grants, #admin/runtime and #admin/appearance. Use generated test accounts and non-customer media; verify creator and organization isolation, grant reserve/settle/revoke with both engines, account suspension, password resets, payment setup and SMTP behavior. Do not enable unlimited access for real customers until these tests pass.
