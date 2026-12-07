# R01 Laragon acceptance checklist

Use a development database and files you own or are authorized to process. Do not perform destructive tests on production. Record pass/fail, exact error, and expected vs actual.

## P0 — immediate upload and regression
- [ ] Open the website and sign in as owner, individual creator and organization member.
- [ ] Add Watermark Studio: upload a small MP4; verify thumbnail, correct duration and dimensions.
- [ ] Upload PNG logo; place it, resize, set opacity, save project and export a new watermarked MP4.
- [ ] Download output and play the entire video; inspect audio sync and quality.
- [ ] Upload two videos via Batch Studio; confirm both appear and produce independent outputs.
- [ ] Test transparent image, MOV, WebM and MKV with supported codecs; invalid or empty media should show a clear error.
- [ ] Interrupt transfer, reopen, select the same video: resume from saved offset. Test a video larger than 4 MiB for chunk behavior.
- [ ] Simulate lost response during finish (browser dev tools or test proxy): select same video after reopening; saved asset is returned rather than duplicating it.
- [ ] Upload identical file intentionally again after confirmed success; application dedup policy still applies.
- [ ] Temporarily point FFprobe to a nonexistent path on development instance only, test clear error, restore configuration and retry same file. Repeat for FFmpeg.
- [ ] Existing Remove Watermark Studio: upload, process, download and verify previously working result. Try lost finish response and resume on a secure origin.
- [ ] Account B cannot inspect, append to, finalize or abort account A's upload ID; repeat across organizations. Check response contains no private path.
- [ ] Cancel active work and verify retry/worker restart without duplicate usage. Use a separate test account/DB.

## Other all-files changes
- [ ] Organization member edits personal name, studio name and timezone; role/membership remains unchanged.
- [ ] UTC date appears according to selected timezone in main studio.
- [ ] Organization with 2 members and 3 live invitations cannot request 2 seats; expired/revoked invitations no longer count. Test gateway sandbox only and check concurrent invites/checkout.
- [ ] Branding performance view reports owner-configured brand_workers. Non-owner cannot change global capacity.
- [ ] Organization team creation/member management goes to main organization manager; independent team create/manage still works.
- [ ] Small personal backup creates and restores new items; oversized backup fails before publishing; test PHP upload cap below 512 MiB.
- [ ] New support reply notification opens exact ticket; after reply the list status and counts update.
- [ ] Screen reader or accessibility tree shows generic modal title; keyboard close/focus behavior still works.
- [ ] Retention and complimentary grant descriptions do not claim obsolete fixed counts.

## Optional isolated test commands
From the extracted patch directory:

```powershell
node .\tests\test-upload.cjs
php .\tests\test-media.php "D:\laragon\www\watermark-remover\modules\brand\app\media.php" "C:\actual\path\ffmpeg.exe" "C:\actual\path\ffprobe.exe"
```

Substitute actual local paths. The PHP test uses a temporary directory and generated 1-second fixture; it does not load app config or touch the database. The Node test uses mocked API replies and does not test actual browser rendering.
