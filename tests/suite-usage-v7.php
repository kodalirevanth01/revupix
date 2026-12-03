<?php
declare(strict_types=1);
require __DIR__.'/../app/suite-queue.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')exit('Development database required.');
$f=json_decode(file_get_contents(ROOT.'/storage/tmp/suite-session.json'),true);$uid=(int)$f['uid'];$brand=(int)$f['bid'];$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAILED '.$label);$n++;echo 'PASS '.$label."\n";}
$source=sql('SELECT * FROM brand_assets WHERE user_id=? AND kind=? LIMIT 1',[$brand,'video'])->fetch();$columns=['user_id','name','kind','path','mime','width','height','duration','bytes','metadata'];$values=[];foreach($columns as $c)$values[]=$c==='metadata'?'{}':$source[$c];sql('INSERT INTO brand_assets('.implode(',',$columns).') VALUES('.implode(',',array_fill(0,count($columns),'?')).')',$values);$aid=(int)db()->lastInsertId();
function job(int $brand,int $aid,bool $preview=false):int{sql("INSERT INTO brand_jobs(user_id,asset_id,name,layers,mode,options) VALUES(?,?,'Usage fixture','[]','quality',?)",[$brand,$aid,json_encode(['preview'=>$preview])]);return (int)db()->lastInsertId();}
try{
 sql('UPDATE users SET video_limit=1 WHERE id=?',[$uid]);$denied=job($brand,$aid);suite_queue_tick();check(sql('SELECT status FROM brand_jobs WHERE id=?',[$denied])->fetchColumn()==='failed','New branding source cannot bypass an exhausted weekly allowance');check((int)sql('SELECT suite_ready FROM brand_jobs WHERE id=?',[$denied])->fetchColumn()===0,'Denied video never reaches the renderer');check(account_plan($uid)['reserved']===0,'Denied reservation leaves no stranded credit');
 sql('UPDATE users SET video_limit=2 WHERE id=?',[$uid]);$a=job($brand,$aid);$b=job($brand,$aid);suite_queue_tick();check(account_plan($uid)['reserved']===1,'Two format variants share one reservation');
 sql("UPDATE brand_jobs SET status='cancelled' WHERE id=?",[$a]);suite_queue_tick();check(account_plan($uid)['reserved']===1,'Cancelling one variant preserves another active variant reservation');
 sql("UPDATE brand_jobs SET status='cancelled' WHERE id=?",[$b]);suite_queue_tick();check(account_plan($uid)['reserved']===0,'Cancelling all variants releases the source credit');
 sql("UPDATE brand_jobs SET status='queued' WHERE id=?",[$a]);suite_queue_tick();check(account_plan($uid)['reserved']===1,'Retry after cancellation reserves the credit again');
 sql("UPDATE brand_jobs SET status='completed' WHERE id=?",[$a]);suite_queue_tick();check(account_plan($uid)['used']===2&&account_plan($uid)['reserved']===0,'Successful branding source settles exactly one credit');suite_queue_tick();check(account_plan($uid)['used']===2,'Repeated settlement does not charge twice');
 $preview=job($brand,$aid,true);suite_queue_tick();check((int)sql('SELECT suite_ready FROM brand_jobs WHERE id=?',[$preview])->fetchColumn()===1&&account_plan($uid)['reserved']===0,'Preview remains available without another credit');
 sql('UPDATE users SET active=0 WHERE id=?',[$uid]);$inactive=job($brand,$aid);suite_queue_tick();check(sql('SELECT status FROM brand_jobs WHERE id=?',[$inactive])->fetchColumn()==='failed','Disabled account cannot dispatch work');
 echo "ALL $n SHARED USAGE CHECKS PASSED\n";
}finally{sql('DELETE FROM brand_jobs WHERE asset_id=?',[$aid]);sql('DELETE FROM brand_assets WHERE id=?',[$aid]);sql('UPDATE users SET video_limit=NULL,active=1 WHERE id=?',[$uid]);}
