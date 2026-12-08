<?php
declare(strict_types=1);

/** Reserved internal plans are never available in checkout or the public catalogue. */
function r03_private_plan(array $plan): bool {
    return str_starts_with((string)($plan['slug']??''),'r03-complimentary-') && (int)($plan['active']??1)===0 && (int)($plan['price_minor']??-1)===0;
}

/** Only an active complimentary grant with an internal plan can remove the credit cap. */
function r03_plan_video_limit(array $plan,bool $complimentary,bool $organization,int $seats): ?int {
    $videos=(int)($plan['monthly_videos']??0);
    if($complimentary && $videos===-1 && r03_private_plan($plan)) return null;
    return max(0,$videos)*($organization&&!empty($plan['per_seat'])?max(1,$seats):1);
}
