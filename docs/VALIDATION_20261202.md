# Revupix workspace release — validation report

**Historical report for 20261202.1:** the current release evidence is in `VALIDATION_SAAS_20261202.md`.

**Date:** 2 December 2026  
**Application reviewed:** the supplied Revupix `_public_html (1).zip`, with the December workspace update applied to a local working copy.

## Result and verification boundary

The JavaScript syntax and the eleven listed pure Node regression suites passed. Source review covered the creator/organization/team lifecycle, migration wiring, permissions, invite capacity and expiry, health reporting, upgrade authorization, and route/asset integration.

**This is not a claim of completed live acceptance testing.** PHP and MySQL executables were unavailable in this environment. A working local Chromium executable was also unavailable, and the cloud browser could not access the local fixture server. Consequently, no PHP lint result, database integration result, actual visual browser result, successful media render, email delivery, or live payment result is claimed.

**No production website or production database was changed.** Changes were made to the uploaded source copy for you to deploy and validate.

## Checks actually run

| Check | Result | Coverage |
|---|---|---|
| Browser JavaScript syntax | **25 files passed; 0 failed** | Every `.js` under canonical `public/assets`, served `public/brand/assets`, and `extension`. |
| `tests/public-demo.cjs` | Passed | Public demo scene timing, pause/resume/replay, background/modal suspension, manual comparison, and reduced-motion behavior using simulated DOM. |
| `tests/workspace-views.cjs` | Passed | Plan enquiry/checkout eligibility, account security, updated team/support views, inbox, and workflow empty states. |
| `tests/workspace-sample.cjs` | Passed | Optional sample behavior, authentication, packaged media validity, regular upload path, and cancellation. |
| `tests/brand-studio-entry.cjs` | Passed | Shared direct/landing studio entry, cache versions, escaped brand identity, and editable welcome text. |
| `tests/workspace-brand.cjs` | Passed | Embedded branding routes, project links, draft-save flow, active-upload guard, and navigation motion behavior. |
| `tests/clean-retry-ui.cjs` | Passed | Zero-allowance batch action, duplicate click protection, deferred jobs/reset time, cancellation, comparison, and upload handoff. |
| `tests/result-preview.cjs` | Passed | Result video/image markup, polling continuity, navigation, download links, and player close. |
| `tests/suite-routes.cjs` | **10 route cases passed** | Sign-in return destinations, legacy fragments, account forwarding, and rejection of unsafe destinations. |
| `tests/route-integrity.cjs` | **31 destinations, 38 assets, 5 redirect contracts passed** | Every catalogue route maps to an implemented main route, accepted editor route, or supplied extension page; static browser assets exist; legacy root endpoint redirects preserve method and guard header separators. PHP redirect execution is not covered. |
| `tests/workspaces-ui-vm.cjs` | **33 frontend contract checks passed** | Creator/organization presentation, escaping, role-sensitive actions, invitation management, seats, team settings/actions, billing acknowledgement, invitation return routing, and the creator checklist before/after a saved brand kit, with API/DOM doubles. |
| `tests/operations-ui.cjs` | Passed | Operations/support/admin/tool-directory contracts: shared engine state, actual counts, unavailable disk, paused queue, empty states, escaped requests, filters, launch setup, and role-sensitive catalogue visibility. |
| Embedded-editor asset mirrors | Passed | The 16 files under `modules/brand/public/assets` match their served `public/brand/assets` counterparts. |

These are executable JavaScript checks with mocks or simulated DOM where stated. They do not execute PHP APIs or establish visual layout correctness on a real browser.

## Independent source review

### Organization and team boundaries

Reviewed owner/administrator/member permissions; manager/editor/reviewer creative roles; organization-scoped reads and changes; exact invited-email matching; hashed invitation tokens; expiry/revoke/renew behavior; pending-seat reservations; owner removal restrictions; personal-subscription acknowledgement; linked-team membership removal; and legacy independent-team preservation.

Issues found during review and corrected before packaging:

- A restricted billing contact could appear through the common account response. The public organization projection now excludes it; organization managers receive it through their permitted settings response.
- Revoked publications could prevent departed members from deleting their personal media. In-use checks now disregard revoked publications after the workspace schema is installed.
- Entitlement reconciliation could reset a newly created organization’s starter seats to one. Starter seat policy is persisted separately; existing organization seat limits are not changed by the migration.
- Existing organizations needed a real shared team. The migration backfills a General team and active member roles while preserving independent teams.
- Personal-data export omitted new profile/membership fields. It now includes the account’s workspace profile, own memberships and addressed invitations without access tokens or other invitees.
- The personal creator checklist always marked its brand-style task incomplete. It now reads the current account’s saved brand-kit count and reflects actual progress.

### Migration and upgrade path

Reviewed `bin/migrate-workspaces.php`, `app/hosting-schema.php`, `app/organizations.php`, and `public/upgrade.php` together. The workspace version and required-column signatures include the starter-seat and publication-revocation additions. New organization APIs reject requests until the required schema is present. The migration adds missing columns/indexes and uses a versioned, transactional General-team backfill; it does not reset users, media, billing, configuration, or stored keys.

The browser update path checks the authenticated administrator role, CSRF token, current password and required MFA confirmation. The migration uses the existing installation lock. Source review found no missing include or mismatch between the schema checker and migration additions. The actual MySQL DDL and repeat-run behavior still require execution on the target server or an isolated staging copy.

### Health and operations

Reviewed `app/health.php` and the Operations queries in `app/experience.php`. Cleanup, branding and supervisor heartbeats are represented separately. Operations uses the source’s actual cleanup `done` and branding `completed` statuses and corresponding timestamp fields. Missing/unreadable storage is represented explicitly. Configuration checks indicate readiness signals; a binary path or fresh heartbeat does not prove a successful end-to-end export.

### Routes and loader integration

Reviewed direct studio loading, the landing-page upload handoff, and embedded branding entry points. `workspaces.js`, its stylesheet, and workspace polish are included in both studio loading paths with matching release cache versions. All 31 feature routes resolve. Five accidental root endpoint copies now point to the correct `public/` endpoint instead of including files outside the application tree.

### Read-only deployment checker

Source-reviewed `bin/check-workspaces.php`. It is CLI-only, checks the workspace schema before querying new fields, and uses read-only SQL for owner membership, organization roles, linked team membership/owner access, and active invitation roles. Health and runtime checks report configuration needs separately; optional local caption models do not force a failing result. The JSON output contains check summaries rather than credentials or account identities. Exit codes are 0 for passing required checks, 1 for checks needing attention, and 2 when checking cannot finish. This command has not been executed here because PHP/MySQL are unavailable.

### Package inclusion review

The update must include the canonical application files, both embedded-editor asset locations, the embedded editor’s shared polish stylesheet link, new workspace/upgrade assets, additive migration, read-only checker, and release documentation. Preserve the hosting installation’s private configuration, encryption keys, installer identity, media, backups and runtime state. Do not distribute the uploaded archive’s accidental nested project copies.

The historical recursive packager could include the private installer identity and nested project copies. This release replaces its entry point with `bin/build-release.py`, which uses an explicit source allowlist, rejects private/runtime paths and symlinks, writes a per-file SHA-256 manifest, and verifies archive CRCs, required files and both editor-asset copies. `bin/verify-package.py` validates the new root-level archive layout. Private installer identity, `local.php`, application/auth keys, logs, sessions and uploaded media are excluded.

## Runtime checks still required

Run these after backing up and installing the update on your intended hosting environment, preferably with an isolated staging copy first.

1. **PHP and schema:** run PHP lint on the deployed source, apply the additive migration, rerun it, and confirm no duplicate General teams or membership rows. Existing data and encrypted settings must remain usable.
2. **Creator flow:** sign up or sign in, choose a personal workspace, save name/time zone, create a brand kit, upload an image and a short video, and verify saved state after refresh/sign-in.
3. **Organization flow:** create an organization; edit details; invite a second account; renew and revoke links; check that wrong-email, expired, revoked, and duplicate acceptance attempts are rejected.
4. **Membership and seats:** test ordinary member, administrator and owner boundaries from separate sessions; fill the available seats; check pending invitations reserve capacity; verify owner protection and ownership transfer.
5. **Creative teams:** create/edit a team, assign manager/editor/reviewer roles, publish a template, make a working copy, archive/restore the team, and remove a member. Removed accounts must lose linked access while personal files and independent teams remain intact.
6. **Rendering:** start the unified worker and complete real image/video cleanup, branding, comparison and download. Confirm cleanup/branding/supervisor indicators reflect the host. Test an unavailable worker and recovery.
7. **Email and account security:** confirm verification, password reset, invitation and notification delivery using the configured sender. Exercise MFA and session revocation.
8. **Billing:** use the selected provider’s sandbox credentials for checkout, webhook reconciliation, seats, cancellation and invoices; or validate deliberate owner-granted complimentary access. No actual merchant transaction was performed in this review.
9. **Optional features:** validate installed caption models, custom fonts/SVG assets, and any cloud integration you intend to enable.
10. **Backup recovery:** restore a backup into an isolated copy and verify accounts, private keys, sources, outputs and permissions before relying on production recovery.
11. **Browser layout:** inspect desktop and mobile widths in the real browser, including the sidebar, forms, modals, tables, upload handoff, keyboard focus and long names.

## Supplied test harnesses

- `tests/workspaces.php` contains the new PHP/MySQL domain acceptance cases. It requires explicit `WORKSPACE_TEST_ALLOW=1` and an isolated database named `revupix_workspace_test_<8 hexadecimal characters>`. It has not been executed here.
- `tests/workspaces-ui.cjs` provides real-browser fixture testing and a local visual fixture server. It has not been successfully executed with Chromium here.
- Historical PHP suites often require `watermark_remover_v2_dev` and `http://127.0.0.1:8097/`. Some reset records, restore backups, or depend on previous test fixtures. Use a disposable development database, never your current production database.

The separate `FEATURE_AUDIT.md` inventories the 31 planned capabilities and distinguishes code implementation from external configuration.
