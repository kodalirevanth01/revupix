# v2 validation — 19 November 2026

Tests ran against the isolated `watermark_remover_v2_dev` MySQL database and a PHP server on `127.0.0.1:8097`. The production database was not used for fixture tests.

## Executed checks

- **63 application/media assertions** in `tests/v2.php`: HTTP authentication/CSRF/ownership; public pages; resumed mixed uploads; multi-area presets; actual freelancer sample detection; one-second scaled previews without charging; cancellation and quota reservations; standard and enhanced image/video rendering; audio preservation; output resolution; range/ZIP downloads; reprocessing; moving-sparkle tracking; extension token restrictions/revocation; organization invitation ownership, seats and allowances; individual/shared-IP quotas; interrupted-job recovery; 21-to-20 video retention deleting source/output; other-user preservation; persistent consumed usage; approved folder imports/deduplication; Stripe/Razorpay signature checks; disabled checkout; full database/media backup restoration and session invalidation; atomic settings validation. Repeated after retention locking and filename changes.
- **9 billing fixture assertions** in `tests/billing-v2.php`: active-but-unpaid Stripe subscriptions and authenticated-but-unpaid Razorpay subscriptions do not grant access; paid invoices grant the configured plan; paid-through time uses invoice coverage; duplicate reconciliation is idempotent; cancellation preserves paid time; mismatched quantities are rejected. Provider responses are controlled fixtures; no external payment requests were made.
- **6 extension integration assertions** in `tests/extension-v2.cjs`: actual PHP token connection and chunk upload, session-only key storage, selected-origin permission, batch link, disconnect. Chrome storage/permission APIs were simulated; this is not a claim of Chrome Web Store installation testing.
- **8 additional security assertions** in `tests/security-v2.php`: safe output filename templates; encrypted credential round trip; ZIP traversal rejection; private reset email and hashed reset token; signed HTTP webhook deduplication; rejection of an invalid webhook signature.
- PHP syntax checks across the application, Node syntax checks for browser/extension scripts, Python compilation checks.
- Browser checks: public landing page, account login, three-step studio, sample original/cleaned players (both loaded with duration 3 seconds and no media errors), plans/usage, account connections, admin settings and gateway forms. Mobile account layout checked at 390 × 844 without horizontal page overflow. Browser console reported no JavaScript errors during inspected workflows.

**Total: 86 v2 automated assertions passed.** The existing v1 suite previously passed 36 checks; it is retained as historical coverage and is not added to the v2 total.

## Actual sample

Input: `D:\Kestra\Freelancer_working_on_laptop_628754d9_1080p.mp4` (1080 × 1920, approximately 3 seconds). Automatic sparkle suggestion confidence: **0.925**, rectangle approximately (853, 1693, 92, 92). Standard processing preserved dimensions, duration and audio. Enhanced processing was verified at height 720 with muted audio and a timed removal area. Original source checksum was preserved in the earlier v1 acceptance test.

## Limits of this validation

Live merchant checkout, real SMTP delivery, public HTTPS hosting, real browser extension installation and Chrome Web Store publication require owner credentials/accounts and remain activation steps. Billing fixture tests do not replace a merchant test-mode purchase and webhook/renewal test. No live charges or external emails were sent.

Automatic reconstruction quality varies. Motion tests used a controlled moving sparkle; they do not establish reliable tracking for every real-world video. Enhanced mode is CPU reconstruction. Operational backups consume storage and require their own retention policy.

Production upgrade preservation and post-deployment smoke checks are recorded separately in `DEPLOYMENT_V2.md` after the upgrade.
