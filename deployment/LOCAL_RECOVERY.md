# Run the repaired studio on Laragon

Double-click `start-watermark-remover.cmd` in the installed project. The launcher checks the media tools, starts the local database and web server if needed, waits for the cleanup and branding workers, and opens the studio. For a readiness check without opening a browser, use `start-watermark-remover.cmd -NoBrowser -CheckOnly`.

Sign in at `http://localhost/watermark-remover/public/app.php`. Choose or drop your files. Automatic processing checks for supported visible corner marks and common playback problems. Open the completed batch to compare the original and result, download the output, or continue to the branding editor.

For an existing batch, choose **Process all files** once. The studio uses each file's own watermark detection and repair results, keeps finished videos that have passed checks, and retries eligible videos. Retrying a completed source uses its existing credit. Compare and advanced controls are available from the results.

When your allowance runs out, the studio saves the remaining uploads for automatic processing when credits become available. You can close the browser. Keep the local worker running or restart it later with the launcher. Use **Download ready files · ZIP** to keep finished videos on your computer before the free library reaches its retention limit.

The repair pass can regularize uneven frame timing, reduce detected brightness flicker, and restore an isolated blank frame when its neighbors match. Missing motion across a long freeze and permanently lost detail can require an undamaged source.

If the launcher reports missing Python or OpenCV, run `bin/setup-media-runtime.ps1` from PowerShell. The installer creates a dedicated Python 3.12 environment and prints its path. Set the `python` entry in the installation's private `config/local.php` to that executable and restart the workers. Keep the existing database, keys and storage when updating an installation.

This recovery release uses the version 8 database schema. Account passwords are local to each installation. For a hosted deployment, follow [the hosting guide](DEPLOY_HOSTING.md) and test the chosen host's worker and email configuration.
