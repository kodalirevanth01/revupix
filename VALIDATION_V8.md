# V8 release validation — 23 November 2026

Executed on Windows/Laragon with PHP 8.3.30, MySQL, FFmpeg and Python/OpenCV. Development tests used `watermark_remover_v2_dev`; fresh installation used a separate temporary database. Test fixtures were not added to the live database.

| Check | Passed |
|---|---:|
| V8 daily policy, reservations, FIFO, company grants, privacy and upload APIs | 35 |
| Automatic sample cleanup, detection, processed-frame previews and failure paths | 29 |
| Unified cleanup → branding → real FFmpeg export | 23 |
| Saved workflow → local caption task → three branded export formats | 11 |
| Shared retention, protected jobs, complimentary expiry and concurrency | 11 |
| Product catalogue, teams, invitation ownership and reviews | 13 |
| Shared authentication, MFA, CSRF and scoped API tokens | 11 |
| Stripe/Razorpay subscription lifecycle using provider fixtures | 23 |
| Video/audio care and measured repair fixtures | 18 |
| Fair dispatch with a 120-job customer backlog | 5 |
| Full backup and restore, including media hashes and security records | 12 |
| Fresh install, initial owner creation and repeat migration | 16 |
| Browser-side resume chunk integrity | 2 |
| **Development behavioral checks** | **209** |
| **Live installation checks** | **32** |

Syntax validation covered 109 application PHP files, 21 JavaScript files and the deployment PowerShell script. Changed API files were parsed and exercised again after final privacy and upload-recovery refinements.

Browser checks confirmed the daily counter, completed automatic workflow, saving a workflow through its dialog, the live landing page's new allowance and the Videos upload tab. Screenshots are in the workspace's `watermark-remover-output` folder.

The live upgrade preserved the original account, cleanup records, branding projects and 70 checked media/configuration files. Its private pre-upgrade database/code backup is under `C:\laragon\backups\watermark-studio-unified\v8-20261123-232606`. Timestamp comparisons use UTC to avoid a timezone-only mismatch after the precision migration. The application was reopened only after preservation verification passed.

The source ZIP verifier checks required runtime files, archive integrity and exclusion of private keys, credentials, uploaded media, runtime storage and platform binaries, then writes a SHA-256 checksum.

Not claimed as tested: live merchant transactions, actual SMTP inbox delivery, Chrome Web Store publication, deployment on a Linux host or Docker runtime, speech accuracy on arbitrary customer audio, or removal/repair quality for every watermark and damaged video. Account deletion is a tracked administrator-reviewed request workflow; automatic permanent account erasure and backup erasure are not performed by submitting a request.
