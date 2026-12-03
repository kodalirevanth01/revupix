# Watermark Remover v3 — validation and delivery

19 November 2026. Source and test database were isolated from the live Laragon installation. No live payments or external emails were sent.

## Changes

- Free allowance changed to 200 videos per week per email, with a configurable weekly shared-IP allowance (default 200). Monday 00:00 Asia/Kolkata reset; no rollover. Paid monthly plans retain their billing-period rules.
- Atomic reservations, one charge per successful media record, released failed/cancelled reservations, permanent consumed history and correct settlement across a week boundary.
- Studio counters display completed, queued/processing, remaining, allowance and reset time, refreshing during processing and while the studio is open.
- Admin-editable business identity, support details, refund policy and additional terms; safe public rendering; email and gateway-price diagnostics; clearer release status.
- Hosting configuration, Docker Compose and native Linux instructions, CLI administrator provisioning, migration, health checks and source packaging without runtime/private data.

## Executed automated checks

| Suite | Assertions | What it exercises |
|---|---:|---|
| `tests/v2.php` (updated weekly expectations) | 63 | Real media upload/render/preview/detection/tracking, audio, downloads, tenants, presets, quota, organization, recovery, retention, folder imports, backups and settings |
| `tests/billing-v2.php` | 9 | Controlled Stripe/Razorpay responses, paid entitlement, unpaid rejection, duplicate events, cancellation and quantity validation |
| `tests/security-v2.php` | 8 | Secret encryption, unsafe backup rejection, reset tokens and signed HTTP webhook handling |
| `tests/extension-v2.cjs` | 6 | Real PHP API connection/upload; simulated Chrome storage and origin-permission APIs |
| `tests/onboarding.php` | 8 | Ordinary-user signup, password hashing, free entitlement, authorization and sign-in |
| `tests/onboarding-flow.cjs` | 20 | Shipped website/studio JavaScript with a simulated DOM and real PHP APIs, sample video, registration/login, retained selection, weekly counter rendering, image and multi-file batches |
| `tests/weekly.php` | 18 | Monday boundary, all 200 credits, rejection of 201, next-week renewal, idempotence, cancellation, images, admin changes, late settlement and two concurrent processes contending for the last credit |
| `tests/fresh-install.php` | 6 | Fresh separate database, weekly defaults/schema, initial CLI administrator and idempotent migration |
| `tests/release.php` | 13 | Certificate-verified local STARTTLS SMTP delivery, administrator-only/rate-limited diagnostics, escaped policies, URL validation, usage endpoint and controlled gateway price checks |

**151 automated assertions passed.** PHP syntax checks passed for 36 application/configuration/CLI files; browser/extension JavaScript syntax checks passed. Compose YAML parsed successfully with isolated database/application ports. The deployment PowerShell script parsed successfully. These checks do not establish production load capacity.

The SMTP fixture listens only on localhost, uses a generated short-lived certificate, and stores test messages privately. No message is relayed to an external inbox. Gateway tests use fixtures; merchant credentials are still needed for actual test-mode purchases.

## Local deployment

- Deployed to `C:\laragon\www\watermark-remover` with schema/worker version 3.
- **18 production smoke checks passed**, covering current weekly defaults, retention, worker health, public routes and denied private routes. Additional live HTTP checks confirmed the 200/week catalog and landing-page text.
- Preserved **1 existing account, 1 batch, 14 media records and 42 file hashes**.
- Full pre-upgrade application backup: `C:\laragon\www\watermark-remover\storage\backups\d82b00b4e5cc93080670a9867c737ac4.zip`.
- Previous code: `C:\laragon\backups\watermark-remover\v3-code-20261119-112954`.
- No merchant credentials, prices, public domain or live SMTP credentials were invented or enabled.

## Verification still dependent on deployment/access

- Windows Computer Use stopped the browser attempt because it could not confidently determine the active browser URL. No further computer input was attempted. A complete visual browser walkthrough remains unverified; the shipped-script/API integration checks above passed.
- A real Chrome extension installation and store publication were not performed. The extension package and integration coverage are included.
- Docker and a Linux distribution were unavailable on this workstation. The Docker image, Compose startup and public TLS certificate provisioning were **not executed** here. Follow `DEPLOY_HOSTING.md` and run its checks on the target host.
- Public HTTPS access, actual SMTP inbox delivery, real merchant test-mode purchases/renewals/cancellation and business policies require the owner's hosting/accounts/details. Admin diagnostics facilitate these steps; they do not replace them.
- Advanced cleanup remains CPU OpenCV reconstruction; automatic detection targets sparkle-style corner marks. Quality varies with source content. A neural GPU model/general logo detector was not added in this release.
