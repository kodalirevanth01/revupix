# Watermark Remover v4 validation

Tested on 19 November 2026 with Laragon PHP 8.3.30, MySQL, the configured FFmpeg/FFprobe build, Python/OpenCV and Node. Automated application tests use the isolated `watermark_remover_v2_dev` database.

## Automated checks

| Suite | Passed | Coverage |
| --- | ---: | --- |
| v2 integration | 63 | Real sample video/image rendering, detection, tracking, previews, authorization, quota, retention, backup/restore, watched import |
| billing fixtures | 9 | Paid-event reconciliation, period matching, replay/idempotency, cancellation and quantity validation; no external purchase |
| security | 8 | Private secrets, archive traversal rejection, reset tokens and signed HTTP webhook deduplication |
| extension integration | 6 | Shipped extension logic with simulated Chrome APIs and real PHP upload endpoints |
| onboarding API | 8 | Creator signup, role protection, password hashing and sign-in |
| onboarding/editor flow | 24 | Shipped landing/studio scripts, real auth and file uploads, popup retention, tab navigation, comparison slider, repair-setting persistence and preview queueing; DOM simulated |
| weekly allowance | 18 | 200/week boundary, counting, reservation release, reprocessing, shared IP and concurrent final-credit admission |
| fresh install | 6 | Schema v4, weekly defaults, first administrator and preservation of customized limits |
| release integration | 13 | Administrator diagnostics, local certificate-verified SMTP delivery, escaped policies and provider price fixtures |
| video care integration | 16 | Irregular timestamps, 500 ms audio delay, duration/dimensions, negative audio adjustment with enhanced cleanup, preview range, mute, flicker reduction, original hash preservation, queued health reports, no-credit checks and temporary-file cleanup |
| temporal care | 4 | Static-patch variance reduction, preservation outside masks, scene-cut reset and moving-selection protection |
| **Total** | **175** | |

PHP lint, JavaScript syntax checks and Python compilation also passed. Controlled media fixtures establish the supported repair behavior; they do not prove that every user glitch can be repaired.

## Visual checks

The new product homepage and Video care section were inspected in Chrome. Studio design review uses the shipped renderer with synthetic media/account data and no real authentication. The temporary visual fixture is excluded from the release. Automated DOM tests cover the real authentication/upload transition. A full authenticated browser journey and real mobile-device/extension testing remain deployment acceptance checks.

## Release limits

- Hosting/domain, SMTP delivery to the owner's actual inbox, merchant credentials, live plan prices and Chrome Web Store publication remain configurable by the owner.
- No real payment was made. The local TLS SMTP fixture is not proof of public email delivery.
- Docker/Linux deployment is supplied but was not run in this Windows environment; Docker and a Linux distribution are unavailable here.
- Video checks scan at most the opening 30 seconds. Repair cannot recreate missing footage, guarantee lip sync or recover previously lost detail. See [VIDEO_CARE.md](VIDEO_CARE.md).
- The 20-video retention policy deletes older cleaned outputs and uploaded sources. It does not prune backups or unfinished uploads; those require operational storage management.

## Local deployment verification

Deployed to the existing Laragon installation after a full database/media backup and a separate code backup. All **22 production smoke checks** passed: public pages/assets, v4 worker/schema, weekly limits/retention, disabled unconfigured checkout and private-path protection. Preservation verification matched the existing **1 account, 1 batch, 14 media records and 42 SHA-256 file hashes**. No existing source or cleaned media changed during this deployment.
