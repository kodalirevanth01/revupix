# Validation — 19 November 2026

Deployed at `C:\laragon\www\watermark-remover`, served by the existing Laragon Apache instance at `http://localhost/watermark-remover/public/`, using the separate `watermark_remover` MySQL database. The local PHP runtime is 8.3.30. Existing FFmpeg/FFprobe and Python/OpenCV installations are reused.

## Automated verification

`tests/acceptance.php --root=C:/laragon/www/watermark-remover --existing --keep` completed **36 passing assertions** against real HTTP endpoints and real media processing. First-administrator creation was also exercised on the initially empty installation before the user's own administrator was created. Existing user accounts and media were preserved. The retained QA accounts and files were subsequently removed using the guarded cleanup script.

Coverage:

- Initial setup closure, administrator login, user creation, non-administrator access restrictions, CSRF rejection and session invalidation when disabling an account.
- Cross-account access rejection for batches, mask changes, uploads and media downloads; unauthenticated file access rejection.
- Chunk upload offsets, duplicate-offset rejection, resume, byte-for-byte preservation of the supplied original video, invalid-file rejection and removal.
- Out-of-bounds mask rejection, per-file overrides, mixed image/video queueing, edits blocked during queued work, and cancellation before processing starts.
- Successful FFmpeg video processing and OpenCV image inpainting, including a pixel check that a synthetic white watermark was replaced by neighboring background colors.
- Sample output dimensions, duration and retained audio stream.
- HTTP byte ranges, unsatisfiable ranges, individual download hashes and ZIP member CRC validation.
- Apache denial of configuration, storage, application code, database schema, tests and launcher scripts.

PHP syntax checks passed for all PHP files; JavaScript syntax and Python AST checks passed. The rendered batch workspace was inspected in the in-app browser, and its desktop layout was adjusted for the available window width. Mobile CSS is included but was not independently exercised in a mobile browser.

## User's sample

Input: `D:\Kestra\Freelancer_working_on_laptop_628754d9_1080p.mp4`.

- H.264 portrait video, 1080 × 1920, 24 fps, 3 seconds, with AAC audio.
- Visible sparkle: fixed lower-right rectangle at approximately x=855, y=1695, width=90, height=90.
- A standalone processed sample was saved alongside this project in `watermark-remover-output/Freelancer_watermark_removed.mp4`. This first test export copies the original AAC audio. The app's normal video outputs use AAC 192 kbps.
- The selected area was visually reviewed in an original/processed frame and three processed frames across the clip. The sparkle is removed; a small soft patch remains in the reconstructed area.

The user's **Malayalam videos** batch completed **14 of 14 videos**. The final database check showed one user account, 14 completed files and an online worker. The visible app confirmed the completed batch and ZIP download control.

## Limits of verification

The tests used small real media. Maximum-size 2 GB uploads, full 100-file batches, six-hour videos, ZIP archives larger than 4 GB, public hosting, moving-watermark tracking, HDR/color fidelity, and exact reconstruction of obscured content were not validated. ZIP64 is supplied by Python's standard library. The app targets fixed visible marks; invisible SynthID removal is not claimed.

The worker remains running locally. After a computer restart, start Apache/MySQL and use the project's launcher to restart it.
