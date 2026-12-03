# Watermark Remover v5 validation

Tested on 19 November 2026 with Laragon PHP 8.3.30, MySQL, FFmpeg/FFprobe, Python/OpenCV and Node. Automated tests use the isolated `watermark_remover_v2_dev` database.

## Automated checks

| Suite | Passed | Coverage |
| --- | ---: | --- |
| Existing integration | 63 | Real sample rendering, images, tracking, previews, ownership, quota, retention, backup/restore and watched imports |
| Automatic pipeline | 29 | Upload starts processing, idempotent finish, real multi-frame detection, automatic repairs, actual live JPEG frames, stages, output verification, private access, no-match report, quota, cancel/failure and retry |
| Video care | 18 | Timing normalization, audio offsets, full duration, preview, mute, measured flicker reduction, automatic flicker selection, original preservation and cleanup |
| Temporal care | 4 | Static-patch stabilization, outside-mask preservation, scene cuts and moving-area protection |
| Onboarding API | 8 | Creator signup, role protection, password hashing and sign-in |
| Onboarding/editor flow | 24 | Shipped JavaScript with real auth/upload APIs and a simulated DOM; file selection retention, video tab, automatic start, optional editor and preview settings |
| Weekly allowance | 18 | 200/week, boundary, exactly-once counting, reservations, failure release, reprocessing, shared IP and concurrent final-credit admission |
| Fresh install | 6 | Schema v5, defaults, first administrator and preservation of custom policies |
| Billing fixtures | 9 | Paid-event reconciliation, periods, replay/idempotency, cancellation and quantities; no external purchases |
| Security | 8 | Secret encryption, archive traversal rejection, reset tokens and signed webhook deduplication |
| Extension integration | 9 | Shipped uploader with simulated Chrome APIs and real server endpoints; preset-free automatic mode, real queueing and allowance-block messages |
| Release integration | 13 | Admin diagnostics, certificate-verified local SMTP, escaped policies and gateway price fixtures |
| **Total** | **209** | |

PHP lint, JavaScript syntax checks and Python compilation are part of release verification. The supplied portrait sample is automatically detected at the expected lower-right position; consistency testing matches 3 of 4 sampled frames. The original file remains byte-for-byte unchanged.

## Browser review

The public website was visually reviewed at desktop (1366 × 900) and mobile (390 × 844) viewport sizes. The mobile page had no horizontal overflow. Creator sign-in, automatic queueing, usage-counter reservation and the completed sample download card were inspected in the real browser using a development account. The browser file-chooser automation did not complete; selection-to-sign-in handoff is covered by the 24 shipped-script/real-API checks above, not claimed as a full real-browser upload test.

A longer loop of the supplied sample was processed to inspect the live view: a real cleaned frame and `Frame 576 / ~576` were visible before completion. Original and cleaned comparison players both loaded at 1080 × 1920 with no media errors and matching approximately 24.3-second durations. The studio results screen also had no horizontal overflow at the mobile viewport. No test was run on a physical mobile device.

## Release boundaries

- Automatic detection covers consistent sparkle-style corner marks. Unknown marks produce a clear report and no guessed erase area. Optional fine-tuning remains available.
- The health scan covers at most the first 30 seconds; timing repair and final decode verification cover the output. Missing footage, blurred detail, arbitrary glitches and inferred lip sync cannot be guaranteed repaired.
- Live frames are sampled JPEGs from actual processing, not a real-time video of every frame. Short files may finish before the browser displays a live sample.
- Hosting/domain, public SMTP inbox delivery, merchant credentials/prices and Chrome Web Store publication still require the owner's configuration. Local SMTP and payment fixtures do not prove live delivery or purchases.
- Docker/Linux configurations are supplied, but Docker and a Linux distribution are unavailable in this Windows environment, so that deployment path has not been executed here.
- The rolling 20-video policy deletes old cleaned outputs and uploaded sources. Backups require separate operational storage management.

## Local release verification

Deployed to the existing Laragon installation after a full application backup and a separate code backup. All **22 production smoke checks** passed, including the v5 schema/worker, public assets, weekly/retention policies and private-path protection. Preservation verification matched **1 account, 1 batch, 14 media records and 42 SHA-256 file hashes**. No existing source or cleaned file changed.

Full backup: `C:\laragon\www\watermark-remover\storage\backups\bea0971edb5c7b162e959dcd87f29b12.zip`. Previous code: `C:\laragon\backups\watermark-remover\v5-code-20261119-134215`.
