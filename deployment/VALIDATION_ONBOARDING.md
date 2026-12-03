# Landing-page onboarding validation

Validated and deployed on 19 November 2026.

The Images/Videos controls are now accessible tabs with format-specific pickers and drag-and-drop. After file selection, guests receive a registration/sign-in dialog. File objects remain in the current document during authentication and the transition into the studio. Uploading starts after authentication. Registration always assigns the ordinary `user` role, displayed as Creator, with the free allowance.

## Checks completed

- PHP syntax checks passed for `index.php`, `app.php`, `studio-shell.php` and `product-api.php`; JavaScript syntax checks passed for `site.js` and `studio.js`.
- `tests/onboarding.php`: **8 assertions passed**, using the isolated development database and real PHP HTTP endpoints. Checks cover registration, forced regular-user role, no paid entitlement, hashed passwords, no upload during signup, denial of admin access and subsequent sign-in.
- `tests/onboarding-flow.cjs`: **19 assertions passed**. This executes the shipped landing and studio scripts against a small simulated DOM and the real development PHP authentication/upload API. It covers tab changes and keyboard navigation; chooser/drop selection; popup registration; closing/reopening the popup; failed sign-in preserving files; successful login/signup transferring the supplied MP4 or PNG; Creator workspace access; the Review & clean step; wrong-format validation; and a signed-in two-file batch.
- A real browser check confirmed that the Video tab switches selection, button text and accepted formats. The browser automation tool became unavailable during file-chooser testing. The complete popup/upload flow was validated by the integration harness above, not by a completed visual browser test.
- After deployment, **18 production smoke checks passed**, including worker health, public routes and blocked access to private application files. Additional HTTP checks confirmed the new tabs, picker and dialog markup and all four new/updated onboarding assets.
- Production preservation verification matched **1 account, 1 batch, 14 media records and 42 file hashes** before and after deployment. No database migration was needed.

The existing Laragon MySQL and Apache services were restarted after they became unavailable during testing. The unrelated Apache listener on port 8080 was left running. The product website responds on its usual port 80 and the production worker heartbeat is healthy.

## Deployment and rollback reference

`bin/deploy-onboarding.ps1` copies only the seven onboarding files and verifies their hashes. The previous files are backed up at:

`C:\laragon\backups\watermark-remover\onboarding-20261119-102123`

The backup manifest records which files existed before the update. Configuration, secrets, accounts and media are outside this deployment's file list.

## Repeating the integration checks

Use an isolated MySQL database named `watermark_remover_v2_dev`, run the source PHP server at `http://127.0.0.1:8097/`, and run `tests/onboarding.php` before `tests/onboarding-flow.cjs`. The latter uses the private generated development account fixture, `tests/fixtures/marks.png`, and the user's sample at `D:/Kestra/Freelancer_working_on_laptop_628754d9_1080p.mp4`. Runtime fixtures, accounts and uploaded media are excluded from the source archive. These tests create development accounts/batches and must not target production.
