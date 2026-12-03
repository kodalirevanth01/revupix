# Watermark Remover v6 validation

Validated on Windows/Laragon using PHP 8.3.30, MySQL, FFmpeg and Python/OpenCV in the isolated `watermark_remover_v2_dev` database. No real payments or external customer emails were sent.

## Automated checks

300 checks passed across these suites:

| Suite | Checks |
| --- | ---: |
| Existing product, processing, quota, organization, storage and backup integration | 63 |
| Original billing fixtures | 9 |
| Additional security integration | 8 |
| Creator signup/sign-in APIs | 8 |
| Shipped onboarding scripts with simulated DOM and real APIs | 24 |
| Weekly quota accounting | 18 |
| Fresh installation and migration | 6 |
| Video care | 18 |
| Temporal cleanup | 4 |
| Automatic detection, repair, processing and live JPEG frames | 29 |
| Chrome companion with simulated Chrome APIs and real server APIs | 9 |
| Release diagnostics and local certificate-verified STARTTLS SMTP | 13 |
| V6 security, notifications, support, project ownership, retry and cleanup integration | 36 |
| Stripe/Razorpay lifecycle fixtures | 23 |
| Synthetic visual quality cases | 5 |
| Real sample quality report and cleaned thumbnail | 6 |
| Temporary-file and backup retention | 6 |
| MFA popup preserving selected files through real auth/upload APIs | 7 |
| V6 backup/restore of MFA, support, notifications, invoices and cleaned thumbnails | 8 |

The supplied freelancer sample is detected consistently, rendered automatically, decoded completely before success, and charged once. Its cleaned output passed the sampled visual checks and produced a valid cleaned JPEG thumbnail. The original source hash, dimensions, duration and audio were checked by the processing suites.

Refund tests cover unpaid activation, pending refunds, partial refunds, confirmed full refunds, a newer paid period, independent administrator grants, failed renewals, deduplication and invoice link restrictions. They use provider-shaped fixtures; they do not prove merchant credentials or real gateway delivery.

Security checks cover password-only denial when MFA is enabled, encrypted seed/hash storage, authenticator replay rejection, one-time recovery codes, extension-key confirmation/revocation, account isolation and CSRF. Retention checks cover active/locked uploads, queued jobs, recent uploads, stale temporary files, pinned backups and resolved directory boundaries.

## Browser review

Reviewed the shipped pages in the in-app browser at desktop and mobile widths. Verified project search and saved labels, MFA challenge and recovery-code sign-in, account security controls, notification display, support diagnostics, the operations dashboard, and the real sample's quality report and cleaned thumbnail. The mobile result page had no document-level horizontal overflow. No console errors were observed during these flows.

The file chooser could not be fully automated in the earlier environment. File-selection handoff, including MFA failure/success, is covered by the shipped-script simulated-DOM harness with real PHP uploads, not claimed as a complete real-browser upload walkthrough. Chrome installation still needs a normal test on the deployment device.

## Release boundaries

The Linux/Docker configuration is supplied, but this Windows environment does not have Docker or Linux installed, so the image has not been built or run here. Follow the hosting smoke checks on the chosen server.

Domain, hosting, merchant keys/prices, live SMTP delivery and Chrome Web Store publication remain operator configuration. Check real merchant test purchases, renewal, failed payment, cancellation and refund webhook delivery before enabling live billing. Visual quality checks are sampled heuristics and cannot guarantee perfect reconstruction or repair missing footage.
