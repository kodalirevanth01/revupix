<?php
declare(strict_types=1);

require_once __DIR__.'/features.php';

/** Editable, plain-text public website copy. Keys remain stable when labels change. */
function brand_copy_fields(): array {
    static $fields;
    if ($fields !== null) return $fields;
    $groups = [
        'Studio welcome and sign-in' => [
            'studio_auth_title' => ['Sign-in headline', 'Remove distractions.'],
            'studio_auth_accent' => ['Sign-in accent', 'Add your signature.'],
            'studio_auth_description' => ['Sign-in introduction', 'Clean, brand and deliver your images and videos from one workspace.'],
            'studio_home_title' => ['Workspace headline', 'Batch'],
            'studio_home_accent' => ['Workspace accent', 'cleanup'],
            'studio_home_description' => ['Workspace introduction', 'Remove supported watermarks and repair playback in one upload.'],
        ],
        'Allowance alerts · inbox and email' => [
            'credits_low_title'=>['Low credits subject','Your video allowance is running low'],
            'credits_empty_title'=>['Exhausted credits subject','Your video allowance is used up'],
            'credits_usage_body'=>['Usage message · {used}, {limit}, {period}','You have used {used} of {limit} video credits for this {period}. Open Plans & usage to see completed videos, reservations and your next renewal.'],
            'credits_daily_title'=>['Daily limit reduction subject','Your daily video limit was reduced'],
            'credits_daily_body'=>['Daily limit reduction message · {old}, {new}','Your free allowance changed from {old} to {new} videos per day. Videos already completed today still count. Open Plans & usage for your current balance.'],
            'credits_saved_title'=>['Saved limit reduction subject','Your saved-video limit was reduced'],
            'credits_saved_body'=>['Saved limit reduction message · {old}, {new}','Your free workspace now keeps {new} finished videos (previously {old}). Download any older results you want to keep. The oldest eligible uploads are removed first when cleanup runs.'],
        ],
        'Header and footer' => [
            'nav_workflow' => ['Workflow link', 'Workflow'],
            'nav_tools' => ['Features link', 'Tools'],
            'nav_plans' => ['Pricing link', 'Plans'],
            'nav_extension' => ['Chrome companion link', 'Chrome extension'],
            'nav_open' => ['Studio button', 'Open studio'],
            'footer_workspace' => ['Workspace link', 'Workspace'],
            'footer_privacy' => ['Privacy link', 'Privacy'],
            'footer_terms' => ['Terms link', 'Terms'],
            'footer_note' => ['Footer description', 'Image and video finishing by Revuteck.'],
        ],
        'Landing page' => [
            'home_title' => ['Page title', 'Image and video finishing'],
            'home_description' => ['Search and sharing description', 'Remove supported visible watermarks, repair video and brand a batch of images or videos in {brand}.'],
            'hero_section' => ['Introduction label', 'Image & video finishing'],
            'hero_title' => ['Headline', 'Remove. Restore.'],
            'hero_accent' => ['Headline accent', 'Reinvent.'],
            'hero_body' => ['Introduction', 'Clean up visible watermarks and uneven playback. Add your own branding, compare the result and download the whole batch.'],
            'hero_video_cta' => ['Video picker button', 'Choose videos'],
            'hero_image_cta' => ['Image picker button', 'Choose images'],
            'hero_drop' => ['Drop area hint', 'or drop files here'],
            'hero_continue' => ['Continue button', 'Continue to studio'],
            'hero_clear' => ['Clear selection button', 'Clear selection'],
            'hero_allowance' => ['Free allowance caption', '{free} free videos a day'],
            'hero_brand_link' => ['Branding shortcut', 'Add your watermark'],
        ],
        'Interactive preview' => [
            'demo_alt' => ['Demo image description (accessibility)', 'Morning light crossing an alpine lake beneath a mountain ridge'],
            'demo_title' => ['Preview heading', 'Studio preview'],
            'demo_sample' => ['Sample name', 'Alpine study'],
            'demo_mark' => ['Illustrated source mark', 'Sample mark'],
            'demo_original' => ['Original side label', 'Original'],
            'demo_cleaned' => ['Result side label', 'Cleaned'],
            'demo_signature' => ['Example signature', 'Field notes'],
            'demo_branded_title' => ['Example title', 'Alpine study'],
            'demo_report' => ['Repair overlay title', 'Sample repair report'],
            'demo_cleanup_tab' => ['Cleanup tab', 'Cleanup'],
            'demo_repair_tab' => ['Repair tab', 'Repair'],
            'demo_brand_tab' => ['Branding tab', 'Branding'],
            'demo_note_remove' => ['Cleanup caption', 'Sample comparison · Drag to inspect'],
            'demo_note_repair' => ['Repair caption', 'Illustrated video repair report'],
            'demo_note_brand' => ['Branding caption', 'Example title and signature'],
        ],
        'Workflow' => [
            'work_title' => ['Section heading', 'From source to'],
            'work_accent' => ['Heading accent', 'delivery.'],
            'work_clean_title' => ['Cleanup title', 'Clean & repair'],
            'work_clean_body' => ['Cleanup description', 'Find supported Gemini and Veo corner marks automatically. Video care checks frame timing, audio and brightness flicker during the same render.'],
            'work_clean_link' => ['Cleanup action', 'Start a cleanup'],
            'work_brand_title' => ['Branding title', 'Brand & caption'],
            'work_brand_body' => ['Branding description', 'Place a logo, text or QR code, add subtitles and reuse layouts across portrait, landscape and square exports.'],
            'work_brand_link' => ['Branding action', 'Open the branding editor'],
            'work_deliver_title' => ['Delivery title', 'Review & deliver'],
            'work_deliver_body' => ['Delivery description', 'Play the cleaned result, compare it with the source and download one file or a batch ZIP. Share finished exports for client review.'],
            'work_deliver_link' => ['Delivery action', 'Open results'],
        ],
        'Feature directory' => [
            'tools_section' => ['Section label', 'The toolkit'],
            'tools_heading' => ['Section heading', 'Inside the studio'],
            'tools_search' => ['Search field label', 'Search tools'],
            'tools_category' => ['Filter label', 'Category'],
            'tools_popular' => ['Popular tools filter', 'Popular'],
            'tools_all' => ['All tools filter', 'All tools'],
            'tools_empty' => ['No results message', 'Try a different term or select All tools.'],
        ],
        'Plans' => [
            'plans_section' => ['Section label', 'Plans'],
            'plans_heading' => ['Section heading', 'A workspace that fits.'],
            'plans_detail' => ['Introduction', 'Images and short previews use no video credits. A video counts when its first full render succeeds.'],
            'free_name' => ['Free plan title', 'Free'],
            'free_units' => ['Allowance unit', 'videos per day'],
            'free_cleanup' => ['Free benefit 1', 'Automatic cleanup and video repair'],
            'free_preview' => ['Free benefit 2', 'Preview, brand and download results'],
            'free_retention' => ['Free benefit 3', 'Keep your latest {keep} completed videos by default'],
            'free_cta' => ['Start button', 'Choose files'],
            'plan_personal' => ['Personal plan benefit', 'Personal creator workspace'],
            'plan_retention' => ['Paid retention benefit', 'No saved-video count limit'],
            'plan_storage' => ['Storage benefit', '{storage} GB default storage per account'],
            'plan_buy' => ['Priced plan button', 'View plan'],
            'plan_ask' => ['Plan enquiry button', 'Ask about this plan'],
        ],
        'Frequently asked questions' => [
            'faq_section' => ['Section label', 'Help'],
            'faq_title' => ['Section heading', 'Before you upload'],
            'faq_1_q' => ['Watermarks question', 'Which watermarks can the studio detect?'],
            'faq_1_a' => ['Watermarks answer', 'The studio detects supported visible sparkle marks in Gemini and Veo files. It can follow a mark that starts in a corner and stays identifiable as it moves. You can review uncertain results or select other visible marks in the editor.'],
            'faq_2_q' => ['Video repair question', 'Which video problems can it repair?'],
            'faq_2_a' => ['Video repair answer', 'The automatic pass can normalize irregular frame timing, correct audio timestamp drift and reduce detected brightness flicker. Missing footage and severe corruption can limit recovery. Compare the result with your original in the studio.'],
            'faq_3_q' => ['Storage question', 'What happens to my files?'],
            'faq_3_a' => ['Storage answer', 'After sign-in your selected files upload to the processing server. The default free plan keeps {keep} completed videos. When your saved-video limit is exceeded, the oldest completed upload, its source, result and related branded exports are removed. Your studio shows your account’s allowance.'],
            'faq_4_q' => ['Allowance question', 'When does my allowance renew?'],
            'faq_4_a' => ['Allowance answer', 'Free allowances reset daily at midnight India time. Paid allowances follow the billing period. Open the video counter in your studio to check completed, reserved and remaining videos.'],
            'faq_5_q' => ['Team access question', 'Can I share work with my team?'],
            'faq_5_a' => ['Team access answer', 'Organization plans share subscription allowances. Shared templates, private reviews and client review links let you choose which work other people can see.'],
        ],
        'Chrome companion page' => [
            'extension_title' => ['Page title', 'Chrome companion'],
            'extension_meta' => ['Page description', 'Install the Chrome companion and connect it to your {brand} account.'],
            'extension_label' => ['Section label', 'Chrome extension'],
            'extension_heading' => ['Heading', 'Upload from Chrome.'],
            'extension_intro' => ['Introduction', 'Choose local images and videos in the companion and send them to your studio. Once the uploads finish, your batch processes on the server.'],
            'extension_store' => ['Store install button', 'Install from Chrome Web Store'],
            'extension_download' => ['Download button', 'Download Chrome extension'],
            'extension_manual' => ['Manual installation notice', 'This installation offers the companion as a ZIP. Extract it and load it in Chrome using the steps below.'],
            'extension_steps' => ['Instructions heading', 'Install and connect'],
            'extension_first' => ['Extract step', 'Download the ZIP and extract it into a folder you want to keep.'],
            'extension_second' => ['Manual install step', 'Open chrome://extensions, enable Developer mode, choose Load unpacked and select the folder containing manifest.json.'],
            'extension_key' => ['Connection key step', 'In the studio, open Account and create an extension key. Copy the key when it is displayed.'],
            'extension_connect' => ['Connect step', 'Open the companion from Chrome’s extensions menu. Enter your studio URL and the key, choose Connect and approve access to your server.'],
            'extension_send' => ['Upload step', 'Choose your media and keep the companion open until the uploads finish. Open the studio to preview and download the results.'],
            'extension_privacy_title' => ['Privacy heading', 'Your files and credentials'],
            'extension_privacy' => ['Privacy details', 'The companion uses a revocable account key and asks for access to the server you choose. Your key stays in Chrome’s session storage until the browser restarts. You can revoke the key from Account.'],
            'extension_remote_title' => ['Remote access heading', 'Using another computer'],
            'extension_remote' => ['Remote access details', 'Use a reachable HTTPS address for a remote server. A localhost address connects to the computer running Laragon. Your server runs the media processing.'],
            'extension_action' => ['Connection button', 'Manage extension keys'],
        ],
        'Privacy page' => [
            'privacy_title' => ['Page title and heading', 'Privacy & retention'],
            'privacy_meta' => ['Page description', 'How this installation handles your account, files, processing and retention.'],
            'privacy_intro' => ['Introduction', 'This page describes how the application handles your data. The operator of this installation manages its hosting, access and applicable privacy obligations.'],
            'privacy_process_h' => ['Uploads heading', 'Uploads and processing'],
            'privacy_process' => ['Uploads and processing', 'Media uploads to this server, where FFmpeg and OpenCV process it. Files belong to your account unless you explicitly share a review or publication. Operators can access this server and its backups. Optional delivery, webhooks and translation connections send selected content to the destinations you configure.'],
            'privacy_store_h' => ['Storage heading', 'What is stored'],
            'privacy_store' => ['Stored information', 'The app stores account details, hashed passwords, uploaded media, exports, editor settings, logos, captions, sharing records, usage, activity, notifications, invoices and support conversations. Two-factor secrets are encrypted and recovery codes are hashed. Daily allowance identifiers use keyed email hashes, with optional IP limits. Security and server logs may separately record IP addresses.'],
            'privacy_delete_h' => ['Retention heading', 'Automatic deletion'],
            'privacy_delete' => ['Retention details', 'The default free account keeps {keep} completed videos. Per-account limits may differ. The worker removes the oldest completed upload first, including its source, cleaned result, related branded exports and review access. Active work is protected. Active paid and complimentary access removes automatic age and count expiry for videos. After access ends, a download window precedes free retention. Storage capacity, separate temporary file and backup policies, and user-requested deletions still apply.'],
            'privacy_billing_h' => ['Billing heading', 'Billing and email'],
            'privacy_billing' => ['Billing details', 'Enabled payment providers receive the details needed for checkout and subscriptions. The app stores subscription references, invoices, refunds and status. You enter card or UPI details at the provider’s checkout. Configured email providers receive addresses and messages for account access, invitations and enabled updates.'],
            'privacy_extension_h' => ['Extension heading', 'Chrome companion'],
            'privacy_extension' => ['Extension details', 'The companion uploads the files you choose to the server you specify. It stores the server URL on your device and your restricted access key in Chrome session storage. It does not read browsing history. You can revoke a device key from Account.'],
            'privacy_sharing_h' => ['Sharing heading', 'Sharing and connected services'],
            'privacy_sharing' => ['Sharing details', 'Private reviews are limited to assigned accounts. Anyone holding an active client review link can access the selected export under its password and download settings. You can revoke those links. Credentials for optional delivery connections are encrypted on this server. Organization billing membership does not automatically share personal media.'],
            'privacy_request_h' => ['Erasure heading', 'Account requests'],
            'privacy_request' => ['Erasure details', 'From your studio, delete files, revoke extension keys, export account records or request deletion. An administrator checks ownership, billing and active work before approving account erasure. Approval closes access and queues removal of personal media and records. After erasure the app blocks restoration of older backups that would reintroduce the account. Backups and external deliveries have their own retention policies.'],
        ],
        'Terms page' => [
            'terms_title' => ['Page title and heading', 'Terms of use'],
            'terms_meta' => ['Page description', 'Media permissions, subscriptions, retention and terms for {brand}.'],
            'terms_rights_h' => ['Permissions heading', 'Your media and permissions'],
            'terms_rights' => ['Media permissions', 'Upload media you own or have permission to edit. You are responsible for rights to remove a visible watermark and for your use or sharing of the result. Do not use the application to misrepresent ownership.'],
            'terms_results_h' => ['Quality heading', 'Results and availability'],
            'terms_results' => ['Quality and limitations', 'Visible watermark cleanup reconstructs image areas and may leave artifacts. Automatic detection and tracking work on supported visible marks. Missing footage and severe corruption can limit video repair. Review your output and download the files you want to keep.'],
            'terms_allowance_h' => ['Billing heading', 'Allowances and subscriptions'],
            'terms_allowance' => ['Usage and billing', 'Free allowances renew daily at midnight India time, without rollover. Credits are reserved when a video is queued and consumed on successful completion. Failed or cancelled jobs release the reservation. Limits may apply per email and shared IP. Previews and reprocessing the same retained file do not use another video credit. Paid prices and allowances appear before checkout. Manage renewal through Plans & usage.'],
            'terms_storage_h' => ['Retention heading', 'Retention'],
            'terms_storage' => ['Retention details', 'The free plan keeps {keep} completed videos by default. Your account may have an individual limit. When it is exceeded, the worker removes the oldest completed upload’s source, cleaned result and related exports. Active work is protected. Active paid and complimentary accounts have no automatic saved-video count or age expiry. A download window applies when that access ends. Storage capacity and user-requested deletions still apply.'],
            'terms_operator_h' => ['Operator heading', 'Operator & support'],
            'terms_refund_h' => ['Refund heading', 'Refund policy'],
            'terms_extra_h' => ['Additional terms heading', 'Additional terms'],
            'terms_independent' => ['Product independence', '{brand} is an independent application and is not affiliated with Google, Gemini or Veo.'],
        ],
    ];
    foreach (studio_features() as $feature) {
        $id = 'feature_'.str_replace('-', '_', $feature['id']);
        $group = 'Tool descriptions · '.$feature['group'];
        $groups[$group][$id.'_title'] = [$feature['title'].' — title', $feature['title']];
        $description = $feature['id'] === 'storage'
            ? 'Free accounts keep {keep} completed videos by default. Paid and complimentary plans remove the count limit within their storage capacity.'
            : $feature['description'];
        $groups[$group][$id.'_body'] = [$feature['title'].' — description', $description];
    }
    $fields = [];
    foreach ($groups as $group => $rows) {
        foreach ($rows as $key => [$label, $value]) {
            $fields[$key] = ['group' => $group, 'label' => $label, 'default' => $value, 'multiline' => strlen($value) > 65];
        }
    }
    return $fields;
}

