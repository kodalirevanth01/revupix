<?php
declare(strict_types=1);
require_once __DIR__.'/retention-access.php';
function free_day(?DateTimeImmutable $at=null):array{
 $zone=new DateTimeZone('Asia/Kolkata');$local=($at??new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone($zone);$start=$local->setTime(0,0);$utc=new DateTimeZone('UTC');
 return ['key'=>'day:'.$start->format('Y-m-d'),'start'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'),'end'=>$start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),'timezone'=>$zone->getName()];
}
function owner_only():array{$u=admin();if(!(int)sql('SELECT is_owner FROM users WHERE id=?',[$u['id']])->fetchColumn())fail('Only the product owner can manage SaaS configuration and complimentary access.',403);return $u;}
function video_policy(int $uid):array{
 return retention_access_state($uid,account_plan($uid))+['order'=>'first_uploaded','delete_sources'=>true];
}
function enforce_video_limits(int $uid,array $m):void{
 if(($m['kind']??'')!=='video')return;$a=account_plan($uid);if($a['admin_exempt']??(sql('SELECT role FROM users WHERE id=?',[$uid])->fetchColumn()==='admin'))return;$limits=$a['processing'];
 if((float)($m['duration']??0)>$limits['max_video_seconds'])fail('This plan accepts videos up to '.round($limits['max_video_seconds']/60,1).' minutes. Choose a shorter video or upgrade.',402);
 if(max((int)($m['width']??0),(int)($m['height']??0))>$limits['max_video_dimension'])fail('This plan supports video dimensions up to '.$limits['max_video_dimension'].' pixels on the longest side.',402);
}
function register_video_source(int $uid,array $m,?int $asset=null):void{
 if(($m['kind']??'')!=='video')return;
 sql('INSERT INTO suite_video_lifecycle(token,user_id,clean_id,brand_id,name,inserted_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)',[$m['token'],$uid,$asset?null:($m['id']??null),$asset,$m['name']??'Video',$m['created_at']??gmdate('Y-m-d H:i:s')]);
}
function completed_video_source(string $token):void{sql('UPDATE suite_video_lifecycle SET completed_at=COALESCE(completed_at,UTC_TIMESTAMP()) WHERE token=?',[$token]);}
function processing_active_count(int $uid):int{return (int)sql("SELECT (SELECT COUNT(*) FROM jobs WHERE user_id=? AND status='running')+(SELECT COUNT(*) FROM brand_jobs j JOIN suite_accounts s ON s.brand_user_id=j.user_id WHERE s.user_id=? AND j.status='processing')+(SELECT COUNT(*) FROM brand_studio_tasks t JOIN suite_accounts s ON s.brand_user_id=t.user_id WHERE s.user_id=? AND t.status='processing')",[$uid,$uid,$uid])->fetchColumn();}
function dispatch_allowed(int $uid):bool{if(saas_password_change_required($uid))return false;$a=account_plan($uid);return processing_active_count($uid)<$a['processing']['max_concurrent'];}
