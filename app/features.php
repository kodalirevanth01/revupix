<?php
declare(strict_types=1);
/** One public feature catalogue, reused by the product website and the signed-in tool directory. */
function studio_features():array {
    $rows=[
        ['automatic','Remove & repair','Automatic watermark removal','Detect supported corner marks and clean image or video batches automatically.','#home','Automatic',true],
        ['video-care','Remove & repair','Automatic video repair','Normalize frame timing, repair audio timestamps and reduce detected brightness flicker during cleanup.','#home','Automatic',true],
        ['comparison','Remove & repair','Previews & comparison','Review a short render, compare original and result, and inspect the processing report.','#downloads','Included',false],
        ['areas','Remove & repair','Precise removal controls','Fine-tune multiple removal areas, use tracking and choose stronger reconstruction when needed.','#home','Optional controls',false],
        ['removal-presets','Remove & repair','Saved removal presets','Reuse removal areas and output settings for recurring formats.','#presets','Included',false],
        ['queue','Remove & repair','Batch queue & output settings','Process selections, retry jobs, set priorities and choose quality, resolution, filenames and audio.','#home','Included',false],
        ['branding','Add & design','Add your own watermark','Place your logo, text or QR code on an image or video using the layer editor.','#brand/projects','Included',true],
        ['batch-brand','Add & design','Watermark a video batch','Reuse layouts across multiple videos, with portrait, landscape and square variants.','#brand/batch','Included',true],
        ['brand-kits','Add & design','Brand kits & saved styles','Keep logos, reusable layouts and branded presets ready for the next project.','#brand/brands','Included',false],
        ['brand-assets','Add & design','Fonts & animated logos','Use custom fonts, SVG artwork, animated marks and reusable lower thirds.','#brand/premium/assets','Included',false],
        ['captions','Add & design','Captions & subtitles','Generate local speech captions, edit their wording and timing, and apply them to a video.','#brand/premium/captions','Local models required',true],
        ['placement','Add & design','Smart placement & checks','Suggest logo positions and inspect branded export quality before delivery.','#brand/premium/smart','Included',false],
        ['downloads','Deliver & collaborate','Downloads & ZIP exports','Find cleaned results, branded exports and downloadable batch archives.','#downloads','Included',true],
        ['clients','Deliver & collaborate','Client review links','Share an expiring review link and collect comments against a point in the video.','#brand/premium/clients','Sharing is optional',false],
        ['reviews','Deliver & collaborate','Private reviews','Ask another registered account to review a finished export.','#brand/reviews','Included',false],
        ['teams','Deliver & collaborate','Shared creative work','Publish versioned templates and work with manager, editor and reviewer roles.','#brand/premium/teams','Included',false],
        ['organization','Deliver & collaborate','Organizations & seats','Set up your organization, invite members, assign roles and create creative teams while personal files remain private.','#team','Plan configurable',false],
        ['cloud','Manage & connect','Cloud delivery & integrations','Optionally connect Google Drive, S3, WebDAV or webhooks for your delivery workflow.','#brand/premium/integrations','External setup required',false],
        ['security','Manage & connect','Account security','Protect sign-in with two-factor authentication, recovery codes and session controls.','#account','Included',false],
        ['support','Manage & connect','Notifications & support','Receive completion updates and report an issue against a specific result.','#support','Email is optional',false],
        ['storage','Manage & connect','Storage & retention','Free accounts keep 10 videos in upload order; paid and complimentary plans have no retained-video count limit. Storage capacity applies.','#brand/premium/storage','Policy configurable',false],
        ['plans','Manage & connect','Plans & daily usage','Track successful videos and reserved credits, with configurable Stripe or Razorpay subscriptions.','#billing','Payments require setup',false],
        ['extension','Manage & connect','Chrome companion','Upload local batches from the companion extension to this same private workspace.','extension.php','Manual install available',false],
        ['workflows','Manage & connect','Saved automatic workflows','Run cleanup, repair, your saved branding, local captions and multiple export sizes from new uploads.','#workflows','Caption model required for speech',true],
        ['timeline','Manage & connect','Unified project timeline','Find uploads, cleanup results and branded export activity in one searchable view.','#timeline','Included',false],
        ['resume','Manage & connect','Recover interrupted uploads','Reopen your saved upload and select the same files to resume stored chunks after a browser restart.','#recovery','Included',false],
        ['privacy','Manage & connect','Account data requests','Export personal account records and track an administrator-reviewed deletion request.','#privacy','Included',false],
        ['audio','Remove & repair','Audio care','Automatically normalize loudness and limit output peaks; save gentle noise reduction in a workflow.','#workflows','Cannot recover lost audio detail',true],
        ['grants','Administration','Complimentary company access','The product owner can grant a paid team plan with seats, expiry and an audit reason, without charging.','#admin','Product owner only',false],
        ['automation','Administration','Folder automation & workers','Import server-side folders and manage processing capacity and recovery.','#admin','Administrator',false],
        ['operations','Administration','Operations & backups','Monitor failures, queue health and disk usage; configure cleanup and create combined backups.','#operations','Administrator',false],
    ];
    return array_map(static fn($r)=>array_combine(['id','group','title','description','route','availability','featured'],$r),$rows);
}
