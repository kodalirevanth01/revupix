'use strict';
const studioKnowledge=[
  {
    "id": "r01-start-here",
    "category": "Start here",
    "title": "Revupix quick start: your first finished video",
    "summary": "Use the right studio for removing unwanted marks, repairing supported defects or adding your own branding.",
    "steps": [
      "Sign in with your own account. Use Workspace for cleanup and Add watermarks for placing your own logos, text or QR codes.",
      "Choose a short MP4 that you have permission to edit. Keep a separate copy of the original.",
      "Upload, check the video preview and adjust the removal area or branding layout. Select the output options you need.",
      "Make a short rendered preview before processing a long video. If the preview looks right, queue the full export.",
      "Open Results & downloads, choose the cleaned or branded result, play it and download the file. Check audio, image quality, dimensions and logo placement.",
      "Save useful settings as a preset or brand kit. Reopen Help & guides from the main navigation when you need another workflow."
    ],
    "notes": [
      "This guide covers the integrated Revupix application. Names and available settings can differ between installed versions and plans; use the controls actually shown in your workspace.",
      "Only remove watermarks or modify media you own or are authorized to edit. Processing cannot reconstruct every missing pixel or repair every damaged file."
    ]
  },
  {
    "id": "r01-cleanup",
    "category": "Remove & repair",
    "title": "Remove a watermark from an image or video",
    "summary": "Start a cleanup batch, inspect detected areas, refine the selection and download the cleaned result.",
    "steps": [
      "Open Workspace in the main navigation. Use Choose files to clean or drop your image or video into the upload area.",
      "Wait for upload and media validation. Automatic processing may start when enabled; check the file's status rather than submitting the same file twice.",
      "Open the file in its review editor. Use Suggest watermark area for supported marks, or draw a tight rectangle around the area to clean. Add another area only if needed.",
      "For a mark that changes position or appears only during part of the video, adjust the available timing and tracking controls. Inspect several frames.",
      "Use Preview these changes. Compare original and preview; reduce the affected area if the cleanup changes nearby detail.",
      "Save the settings and use Process all files or the available selected-file action. Follow the queue until processing finishes.",
      "Open Results & downloads, play the cleaned video and download the desired output."
    ],
    "notes": [
      "Detection is not universal and may miss or misidentify a mark. The original remains the reference for your comparison. Complex moving or transparent marks may require manual adjustments.",
      "A preview is a sample, not a guarantee for the entire clip. If a file failed, read its error before retrying."
    ]
  },
  {
    "id": "r01-video-care",
    "category": "Remove & repair",
    "title": "Video care, glitch repair and audio checks",
    "summary": "Use the available video-care options for supported timing, flicker and audio issues.",
    "steps": [
      "Upload the source from Workspace and review the media information and detected issues.",
      "In the available cleanup or workflow options, review frame timing, brightness/flicker and audio-care settings. Enable only the adjustments your file needs.",
      "Choose a small preview and compare movement, brightness and audio with the original.",
      "Process the final clip and read the resulting quality or health report where available.",
      "Play the output at the beginning, middle and end. Check speech synchronization and important scene transitions."
    ],
    "notes": [
      "Video care is not a universal corruption recovery tool. Missing frames, missing sound or badly corrupted footage cannot always be restored.",
      "Noise reduction can change desired audio, and re-encoding can change file size and quality. Keep your source file."
    ]
  },
  {
    "id": "r01-single-brand",
    "category": "Add & design",
    "title": "Add a logo, text or QR watermark to one file",
    "summary": "Open the single-file editor, arrange layers, save your project and export.",
    "steps": [
      "Open Add watermarks and choose Single-file editor, or open a saved brand project.",
      "Create a new project and choose an original from the library, or upload an image or video.",
      "Use Add logo to upload a transparent PNG or WebP. Use the text or QR generator when available. Only upload artwork and fonts you have permission to use.",
      "Select a layer, drag it into position and adjust width, opacity, rotation and background. For videos, set start/end times if needed.",
      "Add additional layers and use their order to control which mark appears in front. Save the project.",
      "Open Export, choose compatible output settings and make a preview if available. Queue the final export.",
      "Open Branded exports or Results & downloads. Play and download your finished file."
    ],
    "notes": [
      "Transparent logos reveal the media underneath. A solid background panel can make a mark easier to see.",
      "The exact output follows rendering settings. An editor mockup does not replace a rendered preview."
    ]
  },
  {
    "id": "r01-layout-values",
    "category": "Add & design",
    "title": "Square, portrait and landscape layout values explained",
    "summary": "Understand the Horizontal, Vertical, Logo width, Rotation, Opacity and Background fields in Batch Studio.",
    "steps": [
      "Open Add watermarks, choose your videos and add one or more logos. Move to Place watermarks and select Edit this layout for the desired format.",
      "Choose the logo tab to edit that mark. Horizontal (%) moves it from the available left position (0) to right position (100); Vertical (%) moves it from the available top (0) to bottom (100). The actual placement also depends on the logo size and safe margins.",
      "Logo width (%) sets its width relative to the output frame. Try 15–20% for a small corner logo, then inspect the mockup.",
      "Rotation (°) turns the mark; start at 0 for a straight logo. Opacity (%) controls visibility: 100 is fully visible, 50 is partly transparent and 0 is invisible.",
      "Background chooses Transparent, White panel or Black panel. This is the background of the mark, not the theme of the application or the background of your whole video.",
      "Use quick placement buttons for corners or Center. For an illustrative starting layout, choose Bottom right, width 18%, rotation 0°, opacity 85% and Transparent background.",
      "Copy this layout to all formats only when you want to replace the other format layouts with this one. Check all formats separately because their aspect ratios differ.",
      "Save and render a preview before creating the full exports."
    ],
    "notes": [
      "The example is a suggested layout, not a mandatory setting. Select the values that fit your brand and avoid covering important content.",
      "In a dark theme, the input values must be readable without selecting them. If they are not, refresh with Ctrl+F5 and check whether the latest UI stylesheet is loaded."
    ]
  },
  {
    "id": "r01-batch-delivery",
    "category": "Add & design",
    "title": "Watermark several videos and download the batch",
    "summary": "Reuse a layout across multiple media files and track each export independently.",
    "steps": [
      "Open Add watermarks. Select Upload videos or Choose from library and add the files to your batch.",
      "Add a logo or QR code once. Set the portrait, landscape and square arrangements, selecting each mark and format in turn.",
      "Save the batch. In the export step, choose source format or additional output variants as needed; check crop versus contain and audio options.",
      "Render short format previews and verify the important layouts. Adjust before starting the full batch.",
      "Create watermarked videos. Follow the status of each job. Do not submit repeatedly while a request is still being confirmed.",
      "Open Branded exports for individual files, or Branded ZIPs / batch downloads for a collection. Inspect the files before sharing them."
    ],
    "notes": [
      "The installed plan, disk space and worker settings determine batch capacity. Additional format variants mean additional rendered outputs.",
      "A failed item can need an individual retry; a completed item does not need to be uploaded again."
    ]
  },
  {
    "id": "r01-uploads",
    "category": "Troubleshooting",
    "title": "Recover an interrupted upload without losing progress",
    "summary": "Understand upload start, transfer, validation and recovery in both studios.",
    "steps": [
      "Choose a supported file and check the size allowance displayed by the active studio. Try a small MP4 first when testing a new installation.",
      "Keep the browser open until upload and server validation finish. Reaching 100% transfer does not mean media validation or rendering is complete.",
      "If disconnected, reopen the same batch or media library and check whether the file is already saved. Select the same original to resume when supported by the installed upload engine.",
      "If a file is not visible, inspect Storage & cleanup or Resume uploads for incomplete sessions. Remove only the partial upload you no longer need.",
      "If failure repeats, open browser Developer Tools > Network and note the failed upload action, HTTP status and error. Report it with the time and file size.",
      "An administrator should check the correct PHP log, storage free space, directory permissions, configured FFprobe/FFmpeg paths and the database before changing limits."
    ],
    "notes": [
      "Use HTTPS for remote use. Some browser hashing features are not available on plain HTTP. Recovery behavior varies with the installed R01 uploader and browser; do not assume every interrupted upload can resume.",
      "Never send passwords, tokens, database credentials or private video contents in a support report."
    ]
  },
  {
    "id": "r01-appearance",
    "category": "Start here",
    "title": "Theme, readable fields and keyboard navigation",
    "summary": "Make the editor comfortable to use in dark and light appearance modes.",
    "steps": [
      "If an Appearance selector is available, choose Paper (light), Ivory (light) or Midnight (dark). Site default uses the owner's published theme.",
      "On versions without an Appearance selector, the application uses its configured brand palette. The R01 contrast stylesheet chooses readable field colors for that palette.",
      "Click or Tab into a numeric field, dropdown or text box. Its current value and placeholder should remain readable before, during and after focus.",
      "Use Tab and Shift+Tab to move between controls. Use native arrow keys on number fields and dropdowns. Check the visible focus outline.",
      "If the display still looks wrong after an update, use Ctrl+F5 and temporarily disable cache in Developer Tools, then reopen the affected page."
    ],
    "notes": [
      "Theme changes affect the interface, not the color of your actual output media or watermark layers.",
      "If a specific field, status label or panel is still unreadable, report the page, selected theme and a screenshot."
    ]
  },
  {
    "id": "r01-creator-account",
    "category": "Accounts & teams",
    "title": "Individual creator: account, usage and private projects",
    "summary": "Set up your personal workspace and monitor the limits of your current plan.",
    "steps": [
      "Register if public registration is enabled, or sign in using the account provided by the product owner.",
      "Complete any required email verification or temporary-password change. Choose a strong password and keep recovery codes private if two-factor authentication is enabled.",
      "Open Account for profile and security settings. On versions with workspace onboarding, complete your creator profile and time zone from Your team or Organization & team.",
      "Open Plans & usage to check your current plan, processing allowance and storage limits before uploading.",
      "Use Workspace and Add watermarks for personal projects. Review your own uploads and outputs in the media library and Results & downloads.",
      "Use Support to report a failed job or account issue. Manage files and retention in the available storage controls."
    ],
    "notes": [
      "Your personal project files are not automatically shared with other users just because they belong to the same organization.",
      "Available profile settings and billing options depend on the installed version."
    ]
  },
  {
    "id": "r01-organization",
    "category": "Accounts & teams",
    "title": "Organization owner, admin and creator workflows",
    "summary": "Set up a company workspace, reserve seats, invite creators and share work intentionally.",
    "steps": [
      "Open Your team / Organization & team. If your installation supports organization onboarding, create an organization or accept your private invitation using the invited email address.",
      "As organization owner or an authorized administrator, complete company details and review available seats. Create an invitation for each creator and choose the permitted role.",
      "The invited creator signs in with their own account and accepts the invitation. Revoke expired or unused invites if seats are reserved.",
      "Create creative teams and assign roles through the organization team controls, when available. The separate independent team tool is intended for personal shared work.",
      "Publish a project, batch or brand kit to an authorized team. Teammates can use their own working copies according to their roles.",
      "Review shared plan usage and account access. Organization billing belongs to the authorized organization owner."
    ],
    "notes": [
      "Do not share one admin password among creators. Team membership does not imply access to every personal file or every team.",
      "Advanced workspace onboarding, team actions and member profile editing vary by release. Use only the controls shown; contact the SaaS owner if the needed option is absent."
    ]
  },
  {
    "id": "r01-owner-operations",
    "category": "SaaS administration",
    "title": "Product owner: accounts, plans and processing settings",
    "summary": "Use the platform-level owner controls without confusing them with organization administration.",
    "steps": [
      "Sign in with the authorized SaaS owner account. Open Administration or Owner workspace if present in your release.",
      "Review accounts and organizations. Provision users with their own login, and distribute initial credentials privately using the supported account workflow.",
      "Review plan limits, seats and complimentary grants. Only the authorized product owner should grant or revoke free/unlimited commercial access.",
      "Configure public URL and HTTPS, verified sending email, payment provider test credentials and private storage in their available settings sections. Do not expose secrets.",
      "Use Operations / Processing setup to check the actual cleanup and branding worker settings, FFmpeg/FFprobe, free disk and queue health.",
      "Start with a small worker count and short test videos. Confirm a real cleanup and branded export, then validate separate creator and organization logins.",
      "Review backups and release checks before deploying any new code or enabling real payments."
    ],
    "notes": [
      "Some controls require a newer SaaS release; this guide does not install missing owner features. A legacy premium worker setting may not change the active worker pool.",
      "An organization admin is not automatically the SaaS owner. Use test accounts and non-production provider credentials for acceptance testing."
    ]
  },
  {
    "id": "r01-billing",
    "category": "SaaS administration",
    "title": "Plans, usage, checkout and payment testing",
    "summary": "Understand the billing lifecycle and how to test without charging real customers.",
    "steps": [
      "Open Plans & usage and review the current allowance, plan features and seats. Choose the plan that matches your personal or organization workspace.",
      "Organization owners should verify existing members and pending invitations before reducing seats.",
      "When configured, choose an enabled payment provider. In development or staging, use provider test mode only.",
      "Complete checkout using the provider's supported test method. Return to Revupix and verify the subscription status; a redirect alone does not prove successful payment or entitlement activation.",
      "Check renewal, invoice history, cancellation and plan/seat changes where available. If the status is wrong, contact support rather than making another payment."
    ],
    "notes": [
      "Stripe, Razorpay and payment webhooks must be configured and tested by the owner. Available lifecycle actions depend on the installed release and payment provider.",
      "Free or complimentary grants may have expiry, seat, storage and concurrency limits. Unlimited video usage does not mean unlimited disk or worker capacity."
    ]
  },
  {
    "id": "r01-support",
    "category": "Troubleshooting",
    "title": "Report a processing issue and track the reply",
    "summary": "Collect useful error details and use the built-in Support and Notifications pages.",
    "steps": [
      "Check Results & downloads and the relevant batch or branded export. Note the file status and error message.",
      "Open Support and create a request. If the result offers Report a problem, use it to attach the related processing information.",
      "Describe the steps, whether cleanup or branding failed, file type and approximate size, and the time of the error. A sanitized screenshot is useful.",
      "If comfortable, inspect the browser Network panel for the request action and HTTP status. Do not include session cookies, credentials or private upload content.",
      "Return to Support to read replies. Check Notifications; email updates require configured delivery and the applicable account settings."
    ],
    "notes": [
      "For a UI contrast bug, include the page, theme and affected field. For a queue problem, note whether the worker reports online.",
      "Keep private server logs out of public messages. Share only relevant, redacted error lines with an authorized administrator."
    ]
  },
  {
    "id": "r01-storage-recovery",
    "category": "Storage and downloads",
    "title": "Storage, backups, private downloads and recovery",
    "summary": "Keep important media safe and avoid confusing a workspace archive with a server backup.",
    "steps": [
      "Use Results & downloads to save your finished files and keep a separate source copy of important media.",
      "Use Storage & cleanup to inspect media, exports and incomplete uploads. Review project references before recycling or permanently deleting anything.",
      "Create a personal workspace backup from the available backup controls. Include media for a portable archive, or choose layouts only if matching media remains available.",
      "Before restoring, check the ZIP size limit shown by the application and the PHP upload limit. Restore to a test workspace first; existing items should remain separate according to the supported workflow.",
      "If the owner has configured cloud mirroring or a delivery integration, verify that the file was actually copied and can be retrieved. Keep local originals until recovery is tested."
    ],
    "notes": [
      "Personal workspace ZIP files are not full disaster recovery backups. Custom fonts, credentials, account data, completed exports and other records may not be included.",
      "Owner-managed S3/GCS and external delivery connectors are separate features. Cloud configuration alone does not guarantee every workflow can restore a missing file."
    ]
  },
  {
    "id": "navigation",
    "category": "Getting started",
    "title": "Find your way around the studio",
    "summary": "Four everyday pages, a simple watermark workflow and a search for everything else.",
    "steps": [
      "Workspace in the main app starts cleanup jobs; Add watermarks starts branding jobs. Continue saved projects or open Results & downloads to review finished media.",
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
      "Use the owner’s Processing setup or active worker controls where available. Start with one worker on a small server; increase only after benchmarking. A legacy premium setting may not change the active worker pool.",
      "Keep the existing unified processing worker running. On Windows use the startup command supplied with your installation; on Linux use the configured service. Avoid starting duplicate supervisors."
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
      "Use the organization team controls in the main workspace for company teams, where available. Use Teams & shared work in branding for publishing and for independent teams.",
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
      "Workspace backup limits depend on your installed update and PHP configuration. Check the displayed restore limit before creating or importing a backup. Large export delivery uses the separate ZIP64 archive feature.",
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
      "Upload interrupted: check the saved file state, then choose the same original to resume when supported by the installed uploader. Discard only abandoned chunks you no longer need.",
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
      "A fresh empty database restricts first-admin creation to localhost. For this migration, import your existing database to retain your administrator login. Avoid exposing initial setup publicly."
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
let knowledgeQuery='',knowledgeCategory='All',knowledgeSelected='r01-start-here';
/* R01 UI knowledge base: retain existing article IDs, handlers and offline export. */
function knowledgePage() {
  const prior = document.activeElement;
  const priorArticle = prior?.closest?.('[data-action="p-article"]')?.dataset.id;
  const priorCategory = prior?.id === 'kb-category';
  const cats = ['All', ...new Set(studioKnowledge.map(a => a.category))];
  if (!cats.includes(knowledgeCategory)) knowledgeCategory = 'All';
  const words = knowledgeQuery.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
  const articles = studioKnowledge.filter(a => {
    const haystack = [a.id, a.category, a.title, a.summary, ...a.steps, ...a.notes].join(' ').toLocaleLowerCase();
    return (knowledgeCategory === 'All' || a.category === knowledgeCategory) && words.every(w => haystack.includes(w));
  });
  const active = articles.find(a => a.id === knowledgeSelected) || articles[0];
  shell(`${heading('Help & guides','Learn the application from your first upload to finished delivery, or search by task.')}
    <div class="kb-tools">
      <label for="kb-search">Search guides<input id="kb-search" type="search" placeholder="Try remove watermark, square layout, export, billing…" value="${esc(knowledgeQuery)}" autocomplete="off"></label>
      <label for="kb-category">Category<select id="kb-category">${cats.map(c => `<option value="${esc(c)}"${c === knowledgeCategory ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select></label>
      ${button('p-guide-download','Download offline guide','download','small')}
    </div>
    <p class="r01-kb-count" role="status">${articles.length} of ${studioKnowledge.length} guides</p>
    <div class="kb-layout">
      <nav aria-label="Knowledge base articles">${articles.map(a => button('p-article',`<strong>${esc(a.title)}</strong><small>${esc(a.category)}</small>`,null,a.id === active?.id ? 'active' : '',`data-id="${esc(a.id)}"${a.id === active?.id ? ' aria-current="true"' : ''}`)).join('') || '<p>No matching articles.</p>'}</nav>
      <article class="panel kb-article" aria-labelledby="r01-kb-title">${active ? `<span class="eyebrow">${esc(active.category)}</span><h1 id="r01-kb-title">${esc(active.title)}</h1><p class="lead">${esc(active.summary)}</p><h2>How to use it</h2><ol>${active.steps.map(s => `<li>${esc(s)}</li>`).join('')}</ol><h2>Details and limits</h2>${active.notes.map(n => `<p>${esc(n)}</p>`).join('')}` : '<h2 id="r01-kb-title">No guide found</h2><p>Try fewer words or choose All categories.</p>'}</article>
    </div>${footer()}`);
  if (priorCategory) document.getElementById('kb-category')?.focus();
  if (priorArticle) [...document.querySelectorAll('[data-action="p-article"]')].find(el => el.dataset.id === priorArticle)?.focus();
}
function knowledgeDownload(){const name=esc(document.body.dataset.productName || 'Revupix');const html=`<!doctype html><html lang="en"><meta charset="utf-8"><title>${name} knowledge base</title><style>body{font:16px/1.65 system-ui;max-width:900px;margin:48px auto;padding:20px;color:#24342d}article{break-before:page;margin:40px 0;border-top:1px solid #ddd}li{margin:12px 0}small{color:#567}</style><h1>${name} knowledge base</h1><p>By Revuteck</p><nav>${studioKnowledge.map(a=>`<p><a href="#${a.id}">${esc(a.title)}</a></p>`).join('')}</nav>${studioKnowledge.map(a=>`<article id="${a.id}"><small>${esc(a.category)}</small><h2>${esc(a.title)}</h2><p>${esc(a.summary)}</p><ol>${a.steps.map(s=>`<li>${esc(s)}</li>`).join('')}</ol>${a.notes.map(n=>`<p>${esc(n)}</p>`).join('')}</article>`).join('')}</html>`;premiumDownload('Studio knowledge base.html',html,'text/html');}
document.addEventListener('input',e=>{if(e.target.id!=='kb-search')return;knowledgeQuery=e.target.value;const pos=e.target.selectionStart;knowledgePage();const input=$('#kb-search');input.focus();input.setSelectionRange(pos,pos);});
document.addEventListener('change',e=>{if(e.target.id==='kb-category'){knowledgeCategory=e.target.value;knowledgePage();}});

// R02 guides appended without replacing existing articles.
studioKnowledge.push(
 {id:'r02-automatic-video-care',category:'Video care',title:'Automatic glitch repair during watermark processing',summary:'Both watermark removal and watermark addition automatically repair supported playback and audio timing issues.',steps:['Upload a video into the removal workspace or Add Watermark Studio.','For removal, choose automatic cleanup or fine-tune the selected regions. For adding watermarks, place your logo, text or QR mark and check each output layout.','Queue a preview or full export. Video timing is normalized and damaged packets may be skipped; audio timestamps are resampled and output peaks are limited unless audio is muted.','The health detector scans up to the first 30 seconds. If repeated brightness flicker is detected, deflicker is applied to the video. If the scan is unavailable, baseline timing repair still runs.','Download the result and compare the complete video, including motion, brightness, sound and lip sync. Reprocess if you need a different watermark position.'],notes:['The original upload is not modified. Video and audio are re-encoded; the Preserve audio option keeps sound content rather than a bit-identical stream.','Normal variable-frame-rate footage is converted to the selected average frame rate. Intentional lighting effects can sometimes resemble flicker.','Severe corruption, missing frames, compression artifacts and missing audio cannot reliably be reconstructed. Enhanced cleanup can repair some isolated blank frames; branding does not claim that capability. Large files require additional processing time.']},
 {id:'r02-platform-email',category:'Administration',title:'Configure the SaaS owner email sender',summary:'Set up the platform sender, including Gmail or custom SMTP, and verify delivery.',steps:['Sign in as the SaaS owner. Open Email settings from the main workspace navigation.','Choose SaaS owner email and SMTP delivery. Select Gmail or Custom SMTP.','For Gmail, enter your full email address as username and sender. Use smtp.gmail.com with 587 / STARTTLS, or 465 / implicit TLS. Generate a fresh Google app password in the account security settings.','Save settings and confirm with your current Revupix password (and MFA if required). Click Send test to my account.','Verify the actual inbox. Make sure the public URL uses the intended HTTPS domain and the notification worker is running. Creators enable notifications in Account.'],notes:['Never send an app password in chat, commit it to GitHub, or place it in a public configuration file. Rotate any exposed credential.','Account verification, password recovery, billing, support and security messages use the platform sender. A successful SMTP response does not guarantee inbox delivery.','SMTP connectivity and Google account policy must be validated in both local and AWS environments.']},
 {id:'r02-organization-email',category:'Teams & collaboration',title:'Use your organization’s own email sender',summary:'Organization owners and authorized administrators can configure a separate SMTP identity.',steps:['Sign in as the organization owner or an authorized organization administrator. Open Email settings and choose Organization email.','Choose Use platform email to inherit the default sender, Use organization SMTP to configure your company account, or Disable organization operational emails.','For a custom sender, enter a public SMTP hostname, username, sender, app password, and the matching TLS/port setting. Save using your current Revupix password.','Send a test to your own account. Check the inbox and spam folder.','Invite a teammate using the organization invitation flow. Verified members who enable notification emails receive operational processing and usage updates through the organization sender.'],notes:['Organization senders never handle platform password resets, security, billing or support notifications. Members who leave an organization do not have queued messages redirected to a different organization.','An organization SMTP server can see operational messages and recipient addresses; choose a trusted provider.','Changing to inherited or disabled mode removes the stored organization SMTP credential. Failed custom delivery does not fall back to another identity.']}
);
