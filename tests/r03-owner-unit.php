<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/r03-owner.php';
function fail(string $message,int $status=400):never{throw new RuntimeException($message,$status);}
$count=0;
function r03_assert(bool $ok,string $label):void{global $count;if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";$count++;}
$p=['slug'=>'r03-complimentary-test','active'=>0,'price_minor'=>0,'monthly_videos'=>-1,'per_seat'=>0];
r03_assert(r03_plan_video_limit($p,true,false,1)===null,'Personal unlimited grant');
r03_assert(r03_plan_video_limit($p,true,true,10)===null,'Organization unlimited grant');
r03_assert(r03_plan_video_limit($p,false,false,1)===0,'No unlimited entitlement outside complimentary grant');
r03_assert(r03_plan_video_limit(array_replace($p,['active'=>1]),true,false,1)===0,'Public plan cannot use private unlimited sentinel');
r03_assert(r03_plan_video_limit(array_replace($p,['price_minor'=>100]),true,false,1)===0,'Priced plan cannot use private unlimited sentinel');
r03_assert(r03_plan_video_limit(array_replace($p,['slug'=>'ordinary']),true,false,1)===0,'Ordinary plan cannot use unlimited sentinel');
r03_assert(r03_plan_video_limit(array_replace($p,['monthly_videos'=>500]),true,true,10)===500,'Finite organization grant shares one allowance');
r03_assert(r03_plan_video_limit(['monthly_videos'=>50,'per_seat'=>1],false,true,3)===150,'Existing paid per-seat plan unchanged');
r03_assert(r03_plan_video_limit(['monthly_videos'=>50,'per_seat'=>1],false,false,3)===50,'Existing personal plan unchanged');
r03_assert(r03_like('50%_!')==='%50!%!_!!%','Literal wildcard search');
r03_assert(r03_integer('25',10,100,'Page')===25,'Valid page value');
try{r03_integer('100 OR 1=1',10,100,'Page');r03_assert(false,'Reject invalid page');}catch(RuntimeException $e){r03_assert($e->getCode()===400,'Reject invalid page');}
try{r03_integer(true,1,100,'Page');r03_assert(false,'Reject Boolean page');}catch(RuntimeException $e){r03_assert(true,'Reject Boolean page');}
$a=r03_new_password();$b=r03_new_password();
r03_assert(strlen($a)>=12&&strlen($a)<=72&&$a!==$b,'Unique generated passwords');
echo "$count R03 unit checks passed.\n";
