'use strict';
const studioKnowledge=[
  {
    "id": "navigation",
    "category": "Getting started",
    "title": "Find your way around the studio",
    "summary": "Four everyday pages, a simple watermark workflow and a search for everything else.",
    "steps": [
      "Home gives you one starting point: Watermark videos. Continue saved projects or open your downloads from the same page.",
      "Add watermarks has three steps: Add videos → Place watermarks → Export & download. Use Next and Back to move between them.",
      "Use Single-file editor under Add watermarks for one image or video. Saved watermark styles is where reusable presets live.",
      "Files & logos contains your uploaded originals. The tabs on that page also open Brand kits and Fonts & animated logos.",
      "Downloads contains finished files and progress. Its tabs open ZIP downloads and Google Drive.",
      "Storage & cleanup is always in the menu. Use Recycle bin & storage rules to restore or permanently remove files. Backups and incomplete uploads are under the expandable section on the cleanup page.",
      "More tools groups the remaining features into Create & edit, Save & share, Automation, and Manage studio. Search across every tool using its name or task.",
      "Use Find a tool in the top bar, or Ctrl/Cmd+K, from any signed-in screen. On a phone, use Home, Watermark, Files, Downloads and More in the bottom bar.",
      "Settings contains account security, processing settings, background tasks and notifications. Administrators also see Users & logins."
    ],
    "notes": [
      "The existing features and media remain available; the menus have been reorganized. Older instructions may call Add watermarks “Batch studio”, Downloads “Exports”, and Help & guides “Knowledge base”.",
      "Advanced formats, timing, captions and animation are optional controls in step 3. Preview renders remain available in step 2.",
      "Use the browser Back/Forward buttons or the visible page tabs. The editor prompts to save unsaved changes; leaving a changed video batch saves it first."
    ]
  },
  {
    "id": "start",
    "category": "Getting started",
    "title": "Your first watermarked video",
    "summary": "Sign in, upload a source and logo, position the mark, and export.",
    "steps": [
      "Choose Add watermarks for one or more videos. In step 1, Upload videos or Choose from library.",
      "In step 2, Upload logos or Add saved logos. You can also add a QR code. Drag logos in the vertical, horizontal and square mockups.",
      "Choose Next: Export videos, check the quality and audio settings, then Create watermarked videos. Optional settings are collapsed until you need them.",
      "Open Downloads to preview and save results. Use ZIP downloads for a whole collection, or Google Drive after connecting your account.",
      "For an image or detailed single-video editing, use Add watermarks → Single-file editor."
    ],
    "notes": [
      "Supported sources: PNG, JPEG, WebP, GIF, MP4, MOV, WebM, MKV and AVI. Video sources are limited to six hours and 50 megapixels. The local upload limit is displayed in Settings.",
      "Watermarking changes pixels. MP4 is re-encoded; identical original compressed size or quality cannot be promised. Lossless FFV1/MKV is available for masters."
    ]
  },
  {
    "id": "accounts",
    "category": "Getting started",
    "title": "Multiple logins and private libraries",
    "summary": "Administrators create accounts; each person has an independent workspace.",
    "steps": [
      "An administrator opens Manage users and chooses Add user. Enter a name, unique email and password of 12–200 characters.",
      "Choose Member for everyday work or Administrator for user management and system settings.",
      "The new user signs in with their own email. Their library, projects, exports and API tokens are private.",
      "For collaboration, create a team and add the existing account by email. Team roles are separate from account roles."
    ],
    "notes": [
      "Existing passwords are stored as hashes and cannot be displayed. Change your password in Settings, use a saved recovery code, or ask an administrator for the supported recovery workflow.",
      "Disabling an account prevents login and API use. Removing a team member revokes access to shared publications; previously created private copies remain theirs."
    ]
  },
  {
    "id": "batch",
    "category": "Batch production",
    "title": "Watermark many videos at once",
    "summary": "One batch can contain up to 50 source videos and 20 marks per layout.",
    "steps": [
      "Open Add watermarks → Upload videos. Select multiple short and long videos together, or choose them from the library.",
      "Upload logos or Add QR code. New marks are added to portrait, landscape and square layouts.",
      "Drag each mark in the format mockups. Use Edit this layout to change size, opacity, rotation and background. A 3% margin fits static marks inside each frame.",
      "Save the batch. Choose Advanced batch for timing, animation, captions, intro/outro and extra output formats.",
      "Render format previews, inspect them, then Apply watermarks to all. One click queues the entire batch.",
      "When complete, choose Prepare ZIP64. Open Downloads → ZIP downloads to download the archive when ready."
    ],
    "notes": [
      "Without advanced variants, source resolution and full duration are preserved. Portrait and landscape describe aspect ratio; they do not impose a duration limit.",
      "Saving is protected against stale edits from another tab. Repeated Apply requests use an identifier to avoid accidentally duplicating the same submission."
    ]
  },
  {
    "id": "advanced-batch",
    "category": "Batch production",
    "title": "Timing, motion, captions and intro/outro",
    "summary": "Apply shared creative settings while adapting timing to each source.",
    "steps": [
      "Open Advanced batch. Relative timing uses a percentage of each source duration, so 10–90% works for short and long videos.",
      "Choose Slide or Zoom entrance and an optional fade. Existing editor keyframes can also be retained in saved layouts when shared motion is None.",
      "Select an intro and outro for each output format. Each clip must be 60 seconds or less. Clips are fitted to the output frame.",
      "Select a source in the captions section and paste its SRT. Save captions for that source before switching to another source.",
      "Save advanced settings, render previews, and inspect the full export before distribution."
    ],
    "notes": [
      "Watermark and caption times refer to the main source. Intro/outro are appended around it and are not covered by the main-source watermark layers.",
      "With intro/outro, audio is combined into stereo AAC; silent sections receive silence. Five-second previews show the main edit without appended clips.",
      "Motion can cross frame boundaries even when the static placement fits. Inspect the quality report and rendered preview."
    ]
  },
  {
    "id": "formats",
    "category": "Batch production",
    "title": "Portrait, landscape and square variants",
    "summary": "Create several outputs from each selected source.",
    "steps": [
      "In Advanced batch, select Original, Portrait (1080×1920), Landscape (1920×1080) and/or Square (1080×1080). A batch supports at most 150 output variants.",
      "Contain preserves the whole source with black padding. Crop fills the frame using a centered crop. Smart crop uses the average position of sampled detected faces.",
      "Run Analyze source in More tools → Create & edit → Smart placement & checks before using smart crop or smart placement. A source without face detections uses the center.",
      "Arrange each format layout. Turn on placement guides to see a suggested caption area and interface margin.",
      "Render format previews before applying the full batch."
    ],
    "notes": [
      "Smart crop is a static subject-centered crop, not continuous motion tracking. Faces can be missed; review framing, especially group scenes.",
      "Guides are visual suggestions, not official platform guarantees. Platform interfaces and overlays can change.",
      "Original plus another format can intentionally create two variants of a similarly shaped source."
    ]
  },
  {
    "id": "preview",
    "category": "Batch production",
    "title": "Rendered format previews",
    "summary": "Check actual FFmpeg output before a full batch.",
    "steps": [
      "Save the batch, then choose Render format previews.",
      "The worker renders up to five seconds from the first selected source for each requested output format.",
      "The preview starts at the earliest watermark start time. Review motion, transparency, QR size, crop and captions.",
      "Download or play the preview from the batch run or Exports. Adjust layouts and render again if necessary."
    ],
    "notes": [
      "A preview samples one source per format. Different scenes and source dimensions still need review in the final outputs.",
      "Preview files occupy storage and can be moved to the recycle bin like other exports."
    ]
  },
  {
    "id": "quality",
    "category": "Quality and performance",
    "title": "Quality reports and QR readability",
    "summary": "Exports are validated, then sampled for watermark and QR issues.",
    "steps": [
      "The engine checks the requested output dimensions, duration and audio-stream count before marking an export complete.",
      "A background quality task checks layer bounds and animation keyframes, then tries to decode known QR content in sampled frames.",
      "Open More tools → Create & edit → Smart placement & checks or a completed task to read the report.",
      "For QR warnings, enlarge the QR, retain its quiet border, increase contrast and avoid rotation or very short visibility. Render another sample."
    ],
    "notes": [
      "A warning does not automatically delete or reject an export. Human review remains necessary.",
      "Sampled QR decoding cannot guarantee every frame or every scanning device. Audio presence checks do not evaluate speech intelligibility or loudness."
    ]
  },
  {
    "id": "performance",
    "category": "Quality and performance",
    "title": "GPU encoding and parallel workers",
    "summary": "Use available acceleration with an actual compatibility check.",
    "steps": [
      "An administrator opens Settings → Processing settings and chooses Check encoders.",
      "Auto chooses a hardware encoder only after a test encode succeeds. CPU is always available; FFV1 masters use CPU.",
      "Set parallel exports between one and four. Start with two; lower this if memory use or responsiveness suffers.",
      "The worker also runs one background studio task. Start start-worker.cmd after restarting Windows, or use start-studio.ps1."
    ],
    "notes": [
      "GPU detection alone is insufficient. FFmpeg, driver and encoder API versions must agree. The readiness panel shows the last test error.",
      "Odd output dimensions use CPU for compatibility. A failed hardware render gets one CPU retry. GPU quality controls are encoder-specific and are not bit-identical to CPU CRF.",
      "Restarting the supervisor does not immediately fail live child jobs; stale processing heartbeats are recovered."
    ]
  },
  {
    "id": "audio",
    "category": "Quality and performance",
    "title": "Export profiles, audio and lossless masters",
    "summary": "Choose size and fidelity appropriate to delivery.",
    "steps": [
      "Compact uses the smallest of the standard quality profiles. High is the default; Maximum spends more space on detail.",
      "Preserve audio copies compatible original audio streams where possible. Encode uses AAC 320 kbps; Mute removes audio.",
      "Use the individual project export dialog for FFV1/MKV lossless masters. Use MP4/H.264 for ordinary playback and client review.",
      "Review the finished duration and audio after trimming or adding intro/outro."
    ],
    "notes": [
      "Lossless refers to the newly rendered pixels. It cannot restore detail missing from the uploaded source.",
      "Some players do not support FFV1/MKV or odd-dimension H.264. Browser client comparison accepts MP4."
    ]
  },
  {
    "id": "storage",
    "category": "Storage and downloads",
    "title": "Delete completed outputs and reclaim space",
    "summary": "Deletion first moves files to a recoverable recycle bin.",
    "steps": [
      "Open Downloads, select finished files and choose Recycle selected to move them to the recycle bin. Storage & cleanup also lets you recycle all completed exports.",
      "Open Storage & cleanup → Recycle bin & storage rules. Restore individual items if needed, or Empty recycle bin to permanently reclaim the disk space.",
      "To remove an original video or logo, first remove the saved projects, batches and exported jobs that reference it. Delete the unused file from Files & logos or the cleanup page, then empty the recycle bin.",
      "ZIP downloads and workspace backups are separate copies. Delete ZIPs from Downloads → ZIP downloads. Backups and incomplete uploads are in the expandable section on Storage & cleanup.",
      "Saving to Google Drive does not delete your local copy. Wait for a verified Drive transfer before deciding whether to clean up local files."
    ],
    "notes": [
      "Moving to the recycle bin does not immediately free disk space. ZIP archives are independent copies: remove expired or unwanted archives too.",
      "Deleting an export removes its direct download and client-review availability. A previously created archive remains available until deleted or expired.",
      "Files you originally uploaded from Documents or Downloads are never deleted by library cleanup."
    ]
  },
  {
    "id": "retention",
    "category": "Storage and downloads",
    "title": "Quotas, duplicate detection and retention",
    "summary": "Control storage growth without silently removing source files.",
    "steps": [
      "An administrator can set a per-account quota in GB; zero means no account quota. The application still checks free disk space.",
      "Run Find duplicates to group files by SHA-256. Select unused copies to recycle; referenced items remain protected.",
      "Enable duplicate reuse to reuse an identical upload of the same kind already in your private library. It never searches another user’s library.",
      "Set export retention days to automatically recycle finished outputs older than that age. Zero disables automatic export retention.",
      "Set recycle-bin retention days for scheduled permanent removal; zero disables automatic purging. The worker checks maintenance about once per minute."
    ],
    "notes": [
      "Storage accounting includes originals, prepared logos, exports, archives, fonts, backups and reserved incomplete uploads. Physical free space is shared with other applications.",
      "Default export retention is disabled. Default recycle-bin retention is 30 days. Review the policy before changing it."
    ]
  },
  {
    "id": "zip64",
    "category": "Storage and downloads",
    "title": "ZIP64 and resumable downloads",
    "summary": "Prepare persistent archives in the background, including sets above 4 GB.",
    "steps": [
      "Choose Prepare ZIP64 from a completed batch, or select exports and choose Download ZIP.",
      "Open Downloads → ZIP downloads. Archive creation runs as a background task and does not block the page.",
      "When ready, download the ZIP. Persistent archives support HTTP byte ranges, HEAD and a stable ETag for compatible download managers.",
      "Archives expire after seven days and are removed by worker maintenance. Delete them earlier to recover space."
    ],
    "notes": [
      "An archive needs additional disk space roughly equal to the selected exports. ZIP64 removes the ZIP32 size restriction; it does not remove disk or account quotas.",
      "Use a modern ZIP tool that supports ZIP64. A browser’s resume behavior depends on the browser; the server supports Range requests while the archive remains available.",
      "The legacy direct ZIP endpoint remains limited to 3.8 GB. The new interface uses background archives."
    ]
  },
  {
    "id": "smart",
    "category": "Smart tools and captions",
    "title": "Smart watermark placement",
    "summary": "Local analysis suggests quieter corners and contrasting plates.",
    "steps": [
      "Open More tools → Create & edit → Smart placement & checks, choose a source and Analyze source.",
      "The local helper samples five moments, detects frontal faces and measures edge density. The lower region receives a caption-area penalty.",
      "Read the ranked corners and suggested white or black background plate.",
      "Enable Smart placement in Advanced batch to use those suggestions, or position marks manually. Render a preview."
    ],
    "notes": [
      "This is a heuristic based on sampled frames, not semantic scene understanding or full OCR. It may miss profiles, small faces, captions or important objects.",
      "Sources without analysis keep manual placement. Multiple logos cycle through ranked corners and may still overlap; review the mockups and output.",
      "All analysis runs locally using OpenCV. No media is sent to an external vision service."
    ]
  },
  {
    "id": "captions",
    "category": "Smart tools and captions",
    "title": "Offline multilingual captions and correction",
    "summary": "Use tiny, small or the stronger medium Whisper model locally.",
    "steps": [
      "Open More tools → Create & edit → Subtitles & translation. Choose a video with audio and an installed model. Medium generally provides a stronger starting point but uses more time and memory.",
      "Select Transcribe to retain the spoken language. Enter a language code when known, such as en, ml or hi, or leave it blank for detection.",
      "Choose Translate speech to English for offline English translation using the multilingual model.",
      "When complete, open the task. Review low-confidence cues, correct the SRT, and save the corrected transcript.",
      "Download SRT, paste it into a batch source’s captions field, or use the individual project caption tools. Always review names, numbers and timing before export."
    ],
    "notes": [
      "Model output is a draft. Accuracy is not guaranteed, including Malayalam and mixed-language speech. A language hint can prevent incorrect language detection.",
      "Tiny, small and medium run offline after installation. bin/setup-premium.py downloads the stronger model once; model installation needs network access, transcription does not.",
      "Offline Whisper translates speech into English. Translation of corrected text to other languages uses an optional LibreTranslate connector."
    ]
  },
  {
    "id": "translation",
    "category": "Smart tools and captions",
    "title": "Optional translation to other languages",
    "summary": "Send caption text only to a configured, enabled translation service.",
    "steps": [
      "Configure a LibreTranslate connector in Integrations. Use its translate endpoint and API key if required.",
      "Enable that connector and opt in to external services in your account preferences.",
      "Open a completed transcription task and choose Translate text. Select the connector and target language code.",
      "Review and correct the returned SRT before applying it."
    ],
    "notes": [
      "Only the caption text is sent for this operation. Source video and audio remain local.",
      "Available target languages depend on your configured service. Billing, availability and quality are controlled by that service. Installation does not create an external account or enable a provider."
    ]
  },
  {
    "id": "teams",
    "category": "Collaboration",
    "title": "Teams, folders and versioned publishing",
    "summary": "Share projects, batches and brand kits through explicit publications.",
    "steps": [
      "Open More tools → Save & share → Teams & shared work. Create a team and add existing studio accounts by email.",
      "Managers manage membership and locked publications. Editors publish and create working copies. Reviewers inspect shared items and media.",
      "Publish a project, saved batch or brand kit into a named folder. Select Lock for a manager-controlled template.",
      "A teammate opens a publication and creates a private working copy. Its media is copied into their own workspace.",
      "After editing, choose Publish revision for the original publication. The version check prevents overwriting a newer publication accidentally."
    ],
    "notes": [
      "This workflow uses explicit versioned publishing, not real-time co-editing. Private edits do not change the shared publication until republished.",
      "Folders organize a team’s publications; membership applies to the entire team. For different access groups, create separate teams.",
      "Locked templates can be used to create private work but only managers can replace the shared template."
    ]
  },
  {
    "id": "client-review",
    "category": "Collaboration",
    "title": "Client review links and annotations",
    "summary": "Guests can compare one or two versions without a studio account.",
    "steps": [
      "Open More tools → Save & share → Client review links. Select one or two completed MP4 exports and create a link.",
      "Choose expiry (1–90 days), an optional password of at least eight characters and whether downloads are allowed.",
      "Copy the generated link immediately; the server stores only its token hash. Share the link yourself.",
      "Guests can play both versions, seek together, pause and draw feedback over the first version, then submit a named time-stamped comment.",
      "Review feedback in the studio. Guests can approve or request changes. Revoke a link whenever access should end."
    ],
    "notes": [
      "A localhost link works only on this computer. Other people need a reachable server address and appropriate hosting/network configuration. Installation does not expose the application publicly.",
      "Expiry and revocation are checked on every media request. Password attempts are rate-limited.",
      "Anyone holding an unprotected link can use it. Comments and approvals identify the supplied display name, not a verified client identity."
    ]
  },
  {
    "id": "brand-assets",
    "category": "Brand assets",
    "title": "SVG, animated logos and custom fonts",
    "summary": "Expand your brand library while keeping prepared assets local.",
    "steps": [
      "Open Files & logos → Fonts & animated logos. Upload an SVG to rasterize it into a PNG logo. Scripts, external images, remote references and active SVG elements are rejected.",
      "Upload GIF, animated WebP or a short video as a logo using the ordinary logo upload. Animated marks loop for the main video duration and respect timing, fades and opacity.",
      "Upload a TTF or OTF font. Its family becomes available for generated text and captions in your account.",
      "Create a lower third in the editor using multiple text/logo layers, timing and keyframes. Save it from Brand assets, then add it to another project."
    ],
    "notes": [
      "Animated logos are limited to 60 seconds. GIF/WebP preparation is also limited to 600 frames and 100 million decoded pixels. Video formats require an alpha-capable codec to retain transparency.",
      "SVG conversion produces a 1600-pixel-wide raster asset. The original uploaded SVG is discarded after preparation.",
      "Custom fonts are retained to keep saved captions reproducible. Team copies currently use installed standard fonts for portable caption styling; share and install a custom font separately when needed."
    ]
  },
  {
    "id": "watch",
    "category": "Automation and integrations",
    "title": "Watch-folder automation",
    "summary": "Queue stable new video files using a saved batch template.",
    "steps": [
      "Save a batch with layouts for every expected format. An administrator opens More tools → Automation → Watch folders.",
      "Choose a dedicated local folder outside the application and system folders, select the saved batch, and enable the watcher.",
      "Copy videos into that folder. The worker scans its top level about once per minute and waits until a file is at least 30 seconds old.",
      "Each new content hash is copied to the library and queued once using the saved layout settings. Originals in the watched folder remain untouched.",
      "Check watcher history for queued or failed items. Retry failed entries after correcting missing logos, storage or template issues. Pause by disabling the watcher."
    ],
    "notes": [
      "Subfolders and symbolic links are not followed. Existing files in the folder can be imported when you first enable it.",
      "Per-source captions from the saved batch are not reused for unrelated watched files.",
      "The worker must be running and able to read the folder. Avoid network-synced folders that may still be downloading files."
    ]
  },
  {
    "id": "api",
    "category": "Automation and integrations",
    "title": "Scoped REST API tokens",
    "summary": "Automate supported uploads, batch operations and exports.",
    "steps": [
      "Open Integrations → Create API token. Choose a name, expiry and only the scopes needed: read, upload, batch or export.",
      "Copy the secret once and store it securely. It cannot be retrieved later; revoke and recreate it if lost.",
      "Call public/v1.php?action=state with Authorization: Bearer YOUR_TOKEN. State uses GET; mutation actions use POST with JSON.",
      "For uploads: upload.begin returns an upload ID and chunk size; send binary chunks to upload.chunk&id=ID&offset=OFFSET; finish with upload.finish.",
      "Save layouts with batch.save, queue with batch.apply, poll batch.run, and prepare an archive with premium.archive."
    ],
    "notes": [
      "Tokens cannot manage accounts, team membership, passwords, external-service settings or other API tokens. Every operation is limited to the token owner’s workspace.",
      "Read scope: state, batch.state, batch.run, premium.analysis. Upload scope: upload.begin/chunk/finish/abort. Batch scope: batch.save. Export scope: batch.apply/cancel/retry, premium.preview, premium.archive.",
      "Example: curl -H \"Authorization: Bearer YOUR_TOKEN\" \"http://localhost/WatermarkStudio/public/v1.php?action=state\"",
      "For JSON POST use Content-Type: application/json. For upload.chunk use application/octet-stream. API tokens replace browser CSRF authentication only on this dedicated endpoint."
    ]
  },
  {
    "id": "cloud",
    "category": "Automation and integrations",
    "title": "Opt-in S3 and WebDAV import/export",
    "summary": "Configure your own cloud storage connection; nothing is enabled automatically.",
    "steps": [
      "Open Integrations → Add connector. Choose S3 compatible or WebDAV.",
      "Enter the base URL, including bucket or folder path. For S3 provide access-key ID, secret and region; for WebDAV provide username and password.",
      "Enable the connector and opt in to external services in preferences. Credentials are encrypted locally.",
      "Choose Import media with a relative remote object key, or Export completed video with a destination key. Follow progress under background tasks.",
      "Disable external services or the connector to stop future transfers."
    ],
    "notes": [
      "HTTPS certificate validation is enabled and redirects are not followed. Administrators can explicitly approve private-network/self-hosted endpoints.",
      "Import copies media into the private library. Export sends a completed output to the exact configured destination. It may overwrite an existing object with the same key.",
      "Provider accounts, permissions and billing are your responsibility. No cloud credentials are bundled."
    ]
  },
  {
    "id": "webhooks",
    "category": "Automation and integrations",
    "title": "Signed webhooks and completion notifications",
    "summary": "Receive local notifications or opt in to a configured callback endpoint.",
    "steps": [
      "In-app notifications appear for completed/failed exports, ready archives and client feedback. Mark them read from More tools.",
      "For callbacks, create a webhook with a URL and a signing secret of at least 24 characters. Enable it and opt in to external services.",
      "The worker posts export.completed, export.failed or export.cancelled events with job ID, name and time. It sends metadata, not the media file.",
      "Verify X-Studio-Signature as HMAC-SHA256 of X-Studio-Timestamp + a dot + the exact request body. Use X-Studio-Delivery for deduplication and reject old timestamps."
    ],
    "notes": [
      "Non-2xx responses retry up to five attempts with increasing delay. Receivers should be idempotent.",
      "The application does not send email, SMS or chat messages automatically. Browser desktop notifications are optional and require permission through the browser button."
    ]
  },
  {
    "id": "security",
    "category": "Administration and troubleshooting",
    "title": "Sessions, recovery and backups",
    "summary": "Protect accounts and keep recoverable copies of your work.",
    "steps": [
      "Open Settings → Security to enable an authenticator and save recovery codes offline.",
      "Review active sessions and revoke sessions you no longer use. Changing a password invalidates old sessions.",
      "Create a workspace backup from Background tasks. Include media for a portable backup, or choose layouts only when the original media will remain available.",
      "Restore imports new items and remaps media IDs; it does not replace existing projects. Keep a separate copy of private server configuration and the encryption key for full server disaster recovery."
    ],
    "notes": [
      "Workspace ZIP backups include creative assets, projects, presets, brand kits and batch layouts. Custom font files are not included; unavailable font selections fall back to Segoe UI. Install your licensed fonts separately on the destination. They do not include account passwords, API tokens, integration secrets, team memberships, client links or completed exports.",
      "The existing workspace-backup format retains its 3.8 GB creation and 512 MB browser restore limits. Large export delivery uses the separate ZIP64 archive feature.",
      "Never publish config/local.php, config/auth.key or storage. Application access controls protect downloads; server configuration must also block private folders."
    ]
  },
  {
    "id": "troubleshooting",
    "category": "Administration and troubleshooting",
    "title": "Troubleshooting and error recovery",
    "summary": "Resolve common processing, upload and permission problems.",
    "steps": [
      "Queue not moving: check Settings for worker status and launch start-worker.cmd. Keep MySQL and Apache running in Laragon.",
      "Upload interrupted: choose the same file again to resume. Discard abandoned chunks from Storage if no longer needed.",
      "Export failed: open the error, correct missing assets or unsupported media, then Retry. Lower parallel exports if memory is limited.",
      "GPU unavailable: read the encoder probe error. Keep Auto/CPU selected until your installed FFmpeg and graphics driver are compatible.",
      "Wrong transcript language: supply the language code, use medium, and review the SRT. Music, noise and mixed speech can still produce inaccurate text.",
      "No storage reclaimed: empty the recycle bin and delete independent archives/backups. Check the account quota and free disk space.",
      "Permission denied: confirm your account role, team role, API scope or review-link expiry. Never bypass access controls by sharing storage paths."
    ],
    "notes": [
      "Logs are in storage/logs and should remain private. Errors can contain filenames and technical details.",
      "Automatic quality reports are advisory. Verify important client deliverables with playback and a real QR scanner."
    ]
  },
  {
    "id": "google-drive",
    "category": "Storage and downloads",
    "title": "Save exports to Google Drive",
    "summary": "Copy completed exports manually or automatically, then clean up local storage.",
    "steps": [
      "Open Downloads → Google Drive. Keep external services disabled until you want to connect.",
      "In Google Cloud, enable the Google Drive API and create an OAuth client of type Web application. Configure the consent screen; if the app is in testing, add your Google account as a test user.",
      "Copy the Authorized redirect URI shown in the studio into the Google OAuth client exactly. Save the client ID and client secret in the studio. On your hosted site use HTTPS; localhost HTTP is allowed.",
      "Enable external services and choose Connect Google account. Complete Google’s consent screen in your browser. The app requests drive.file access, rather than access to your whole Drive.",
      "Select completed files in Exports → Save selected to Google Drive, or use Choose exports to upload in the Drive panel. A private Watermark Studio folder is created for this connection.",
      "Optionally enable Automatically save new completed exports. This applies to future exports while the background worker runs. It is off after a new connection.",
      "Wait for the transfer to show completed and Open verified Drive copy. The server checks the remote file size and MD5 checksum. Retry resumes an interrupted session when it remains valid.",
      "After checking the Drive copy, recycle local exports and empty the recycle bin. Remove saved project/batch references before deleting uploaded originals. Delete ZIP archives separately."
    ],
    "notes": [
      "Google OAuth credentials and your consent are required. Installing the source package does not connect a Google account. A test-mode Google OAuth app can have expiring refresh tokens; reconnect if Google revokes or expires access.",
      "Transfers use 8 MiB chunks with bounded retries, progress, cancellation and checksum verification. Local files are not automatically deleted after upload, and cleanup never deletes Drive copies.",
      "Disconnect removes tokens from this server and stops pending transfers. To revoke the Google-side grant as well, remove the app in your Google account security settings.",
      "Migrating servers requires the same database and config/auth.key for existing encrypted settings, new executable paths and an updated authorized callback URL. No real Google account was used in the bundled automated tests; they use a local protocol fixture."
    ]
  },
  {
    "id": "hosting",
    "category": "Administration and troubleshooting",
    "title": "Deploy on cPanel or Windows Plesk",
    "summary": "Use browser URLs, install server dependencies and verify the processing worker.",
    "steps": [
      "Copy the application with its root index.php and server configuration files. Opening /WatermarkStudio/ redirects to /WatermarkStudio/public/. Browser URLs must never contain C:/laragon/www or another disk path.",
      "Use .htaccess on Apache/cPanel. IIS/Plesk uses web.config instead. Keep private application folders protected, or configure the domain document root to the public directory.",
      "Migrate the existing database, storage and private config/auth.key. Set hosting database credentials, FFmpeg/FFprobe, Python and font paths in config/local.php. Do not put secrets in a public folder.",
      "Run php bin/hosting-check.php on the target server and resolve failed checks. Confirm PHP 8.3+, 64-bit file support, MySQL queue locking, process execution, media dependencies, storage permissions and offline models.",
      "Arrange a permitted persistent worker with php worker/queue.php --loop, or a host-approved scheduled php worker/queue.php that drains the queue. Confirm Settings shows the worker online and render a short preview.",
      "Configure HTTPS, add the hosted Google callback URI in Google Cloud and reconnect Drive when required. If behind a proxy, configure public_url as the exact HTTPS public address ending in /."
    ],
    "notes": [
      "GoDaddy lists cron for cPanel and no cron for Windows/Plesk in its component table. FFmpeg installation and permission for long-running background media processes must be confirmed for your exact hosting plan. Generic PHP/Python support does not establish that this full app can run there.",
      "The supplied IIS rules are an equivalent configuration template; IIS and your actual GoDaddy account have not been runtime-tested locally. If a host locks these settings, ask it to apply the protections before publishing.",
      "To keep your administrator login when migrating, import your existing database. For a fresh hosted installation, open the main studio over HTTPS and follow the private config folder verification instructions to create the first administrator."
    ]
  },
  {
    "id": "shortcuts",
    "category": "Getting started",
    "title": "Keyboard shortcuts and accessible controls",
    "summary": "Work efficiently without relying only on dragging.",
    "steps": [
      "Ctrl/Cmd+S saves a project or batch.",
      "In the editor, Ctrl/Cmd+Z undoes and Ctrl/Cmd+Shift+Z redoes changes. Arrow keys nudge a selected layer; Shift increases the step.",
      "Use numeric position, width, opacity and rotation fields for precise placement. Batch quick-position buttons provide corner and center placement.",
      "Use the mobile More menu for secondary modules. Every Premium section has a knowledge-base shortcut."
    ],
    "notes": [
      "Mockups help composition; rendered previews are the reliable check for encoding, animated logos, caption fonts and output crop."
    ]
  }
];
let knowledgeQuery='',knowledgeCategory='All',knowledgeSelected='navigation';
function knowledgePage(){const cats=['All',...new Set(studioKnowledge.map(a=>a.category))];const q=knowledgeQuery.toLowerCase();const articles=studioKnowledge.filter(a=>(knowledgeCategory==='All'||a.category===knowledgeCategory)&&[a.title,a.summary,...a.steps,...a.notes].join(' ').toLowerCase().includes(q));const active=articles.find(a=>a.id===knowledgeSelected)||articles[0];shell(`${heading('Knowledge base','Step-by-step guides for your workspace.')}<div class="kb-tools"><label for="kb-search">Search guides<input id="kb-search" type="search" placeholder="Try batch, storage, captions or API" value="${esc(knowledgeQuery)}"></label><label for="kb-category">Category<select id="kb-category">${cats.map(c=>`<option ${c===knowledgeCategory?'selected':''}>${esc(c)}</option>`).join('')}</select></label>${button('p-guide-download','Download offline guide','download','small')}</div><div class="kb-layout"><nav aria-label="Knowledge base articles">${articles.map(a=>button('p-article',`<strong>${esc(a.title)}</strong><small>${esc(a.category)}</small>`,null,a.id===active?.id?'active':'',`data-id="${a.id}"`)).join('')||'<p>No matching articles.</p>'}</nav><article class="panel kb-article">${active?`<span class="eyebrow">${esc(active.category)}</span><h1>${esc(active.title)}</h1><p class="lead">${esc(active.summary)}</p><ol>${active.steps.map(s=>`<li>${esc(s)}</li>`).join('')}</ol><h2>Details and limits</h2>${active.notes.map(n=>`<p>${esc(n)}</p>`).join('')}`:'<h2>No guide found</h2><p>Try a shorter search or another category.</p>'}</article></div>${footer()}`);}
function knowledgeDownload(){const name=esc(document.body.dataset.productName || 'Revupix');const html=`<!doctype html><html lang="en"><meta charset="utf-8"><title>${name} knowledge base</title><style>body{font:16px/1.65 system-ui;max-width:900px;margin:48px auto;padding:20px;color:#24342d}article{break-before:page;margin:40px 0;border-top:1px solid #ddd}li{margin:12px 0}small{color:#567}</style><h1>${name} knowledge base</h1><p>By Revuteck</p><nav>${studioKnowledge.map(a=>`<p><a href="#${a.id}">${esc(a.title)}</a></p>`).join('')}</nav>${studioKnowledge.map(a=>`<article id="${a.id}"><small>${esc(a.category)}</small><h2>${esc(a.title)}</h2><p>${esc(a.summary)}</p><ol>${a.steps.map(s=>`<li>${esc(s)}</li>`).join('')}</ol>${a.notes.map(n=>`<p>${esc(n)}</p>`).join('')}</article>`).join('')}</html>`;premiumDownload('Studio knowledge base.html',html,'text/html');}
document.addEventListener('input',e=>{if(e.target.id!=='kb-search')return;knowledgeQuery=e.target.value;const pos=e.target.selectionStart;knowledgePage();const input=$('#kb-search');input.focus();input.setSelectionRange(pos,pos);});
document.addEventListener('change',e=>{if(e.target.id==='kb-category'){knowledgeCategory=e.target.value;knowledgePage();}});
