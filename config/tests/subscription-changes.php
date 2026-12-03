<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/billing.php';
if(!preg_match('/^watermark_(commerce_acceptance|finish_[a-z0-9_]+)_dev$/',(string)sql('SELECT DATABASE()')->fetchColumn()))exit("Use an isolated commerce acceptance database.\n");
$checks=0;
function verify_change(bool $ok,string $what):void{
    global $checks;
    if(!$ok)throw new RuntimeException('FAIL '.$what);
    echo 'PASS '.$what."\n";$checks++;
}
function refused_change(callable $action,string $message,string $what):void{
    try{$action();}catch(AppError $e){verify_change(str_contains($e->getMessage(),$message),$what);return;}
    throw new RuntimeException('Unexpectedly allowed '.$what);
}
$suffix=bin2hex(random_bytes(5));
function buyer(string $kind):int{
    global $suffix;
    sql("INSERT INTO users(name,email,password,email_verified_at) VALUES(?,?,?,UTC_TIMESTAMP())",[$kind,$kind.$suffix.'@example.test',password_hash(random_bytes_as_password(),PASSWORD_DEFAULT)]);
    return (int)db()->lastInsertId();
}
function random_bytes_as_password():string{return bin2hex(random_bytes(16));}
function paid_plan(string $kind,string $tag,int $amount):int {
    global $suffix;
    sql('INSERT INTO plans(slug,name,kind,monthly_videos,price_minor,currency,max_seats,per_seat,stripe_price,razorpay_plan) VALUES(?,?,?,?,?,?,?,?,?,?)',
        [$tag.$suffix,$tag,$kind,10,$amount,'INR',$kind==='organization'?10:1,$kind==='organization'?1:0,'price_'.$tag.$suffix,'plan_'.$tag.$suffix]);
    return (int)db()->lastInsertId();
}
put_setting('billing_stripe',true);put_setting('billing_razorpay',true);put_setting('public_url','http://localhost/commerce-test');
$buyer=buyer('stripe');$other=buyer('outsider');
sql('INSERT INTO organizations(name,owner_id,seat_limit) VALUES(?,?,?)',['Commerce QA',$buyer,3]);$org=(int)db()->lastInsertId();
sql('UPDATE users SET org_id=? WHERE id=?',[$org,$buyer]);
$old=paid_plan('organization','first',1000);$next=paid_plan('organization','next',2000);
$end=time()+86400;$start=time()-86400;
$subRef='sub_'.bin2hex(random_bytes(6));
sql("INSERT INTO subscriptions(user_id,org_id,plan_id,provider,provider_id,seats,status,period_end) VALUES(?,?,?,'stripe',?,3,'active',?)",[$buyer,$org,$old,$subRef,gmdate('Y-m-d H:i:s',$end)]);$sid=(int)db()->lastInsertId();
$refOld='price_first'.$suffix;$refNext='price_next'.$suffix;
$remotePrice=$refOld;$qty=3;$submitted=false;$scheduleId='sub_sched_'.bin2hex(random_bytes(7));$newPaid=false;$newInvoice=false;
$stripe=function($provider,$method,$path,$data=[],$key=null)use(&$remotePrice,&$qty,&$submitted,&$newPaid,&$newInvoice,$sid,$subRef,$refOld,$refNext,$start,$end,$scheduleId,$suffix){
    if($path==='subscriptions/'.$subRef)return ['metadata'=>['local_subscription'=>$sid],'status'=>'active','items'=>['data'=>[['price'=>['id'=>$remotePrice],'quantity'=>$qty]]],'cancel_at_period_end'=>false,'schedule'=>$submitted?$scheduleId:null];
    if($path==='prices/'.$refNext)return ['active'=>true,'unit_amount'=>2000,'currency'=>'inr','recurring'=>['interval'=>'month','interval_count'=>1]];
    if($path==='subscription_schedules'&&$method==='POST'){verify_change((bool)$key,'Schedule creation carries an idempotency key');return ['id'=>$scheduleId];}
    if($path==='subscription_schedules/'.$scheduleId&&$method==='GET')return ['current_phase'=>['start_date'=>$start,'end_date'=>$end],'status'=>'active'];
    if($path==='subscription_schedules/'.$scheduleId&&$method==='POST'){verify_change($data['phases'][1]['items'][0]['quantity']===2&&$data['proration_behavior']==='none','Stripe request schedules two seats without proration');$submitted=true;return ['id'=>$scheduleId];}
    if($path==='invoice_payments'||$path==='refunds')return ['data'=>[]];
    if($path==='invoices'){
        $line=fn($price,$n,$from,$until)=>['quantity'=>$n,'price'=>['id'=>$price],'period'=>['start'=>$from,'end'=>$until]];
        $rows=[['id'=>'in_old'.$suffix,'amount_paid'=>3000,'currency'=>'inr','status'=>'paid','lines'=>['data'=>[$line($refOld,3,$start,$end)]]]];
        if($newInvoice)$rows[]=['id'=>'in_new'.$suffix,'amount_paid'=>$newPaid?4000:0,'currency'=>'inr','status'=>$newPaid?'paid':'open','lines'=>['data'=>[$line($refNext,2,time()-30,$end+2592000)]]];
        return ['data'=>$rows];
    }
    throw new RuntimeException('Unexpected fixture path '.$path);
};
$d=['id'=>$sid,'plan_id'=>$next,'seats'=>2];
refused_change(fn()=>subscription_change($other,$d,$stripe),'not found','Another account cannot change the subscription');
$a=subscription_change($buyer,$d,$stripe);
verify_change($a['change']['status']==='scheduled','Customer can schedule a different monthly plan and seats');
verify_change(subscription_change($buyer,$d,$stripe)['change']['id']===$a['change']['id'],'Resubmission reuses the pending change');
verify_change(organization_capacity(['id'=>$org,'seat_limit'=>3])===2,'Pending reduction reserves the future seat capacity');
reconcile_subscription('stripe',$subRef,null,$stripe);
verify_change((int)sql('SELECT plan_id FROM subscriptions WHERE id=?',[$sid])->fetchColumn()===$old,'Current period retains its original purchased plan');
sql('UPDATE billing_changes SET effective_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR) WHERE id=?',[$a['change']['id']]);
$remotePrice=$refNext;$qty=2;$newInvoice=true;
reconcile_subscription('stripe',$subRef,null,$stripe);
verify_change((int)sql('SELECT seat_limit FROM organizations WHERE id=?',[$org])->fetchColumn()===3,'Unpaid renewal does not replace vested coverage');
$newPaid=true;reconcile_subscription('stripe',$subRef,null,$stripe);reconcile_subscription('stripe',$subRef,null,$stripe);
verify_change((int)sql('SELECT seat_limit FROM organizations WHERE id=?',[$org])->fetchColumn()===2&&sql('SELECT status FROM billing_changes WHERE id=?',[$a['change']['id']])->fetchColumn()==='applied','Paid renewal applies authorized plan and seats exactly once');
$rzBuyer=buyer('rz');$from=paid_plan('personal','rzold',1199);$to=paid_plan('personal','rznew',2599);
$rzOld='sub_'.bin2hex(random_bytes(6));$rzNew='sub_'.bin2hex(random_bytes(6));$rzEnded=false;$creates=0;$localNew=0;$cancel=false;
sql("INSERT INTO subscriptions(user_id,plan_id,provider,provider_id,seats,status,period_end) VALUES(?,?,'razorpay',?,1,'active',?)",[$rzBuyer,$from,$rzOld,gmdate('Y-m-d H:i:s',$end)]);$rzSid=(int)db()->lastInsertId();
$rz=function($provider,$method,$path,$data=[])use($rzOld,$rzNew,$suffix,$rzSid,&$cancel,&$rzEnded,&$creates,&$localNew){
    if($path==='subscriptions/'.$rzOld&&$method==='GET')return ['status'=>$rzEnded?'cancelled':'active','quantity'=>1,'plan_id'=>'plan_rzold'.$suffix,'payment_method'=>'upi','notes'=>['local_subscription'=>$rzSid]];
    if($path==='subscriptions/'.$rzNew&&$method==='GET')return ['status'=>'active','quantity'=>1,'plan_id'=>'plan_rznew'.$suffix,'payment_method'=>'upi','notes'=>['local_subscription'=>$localNew]];
    if($path==='plans/plan_rznew'.$suffix)return ['period'=>'monthly','interval'=>1,'item'=>['amount'=>2599,'currency'=>'INR']];
    if($path==='subscriptions/'.$rzOld.'/cancel'&&$method==='POST'){$cancel=true;verify_change(!empty($data['cancel_at_cycle_end']),'Prior mandate ends at cycle boundary');return ['id'=>$rzOld];}
    if($path==='subscriptions'&&$method==='POST'){$creates++;$localNew=(int)$data['notes']['local_subscription'];return ['id'=>$rzNew,'short_url'=>'https://rzp.io/example'];}
    if($path==='invoices')return ['items'=>[['id'=>'inv_'.$suffix,'status'=>'paid','amount_paid'=>2599,'currency'=>'INR','billing_start'=>time()-10,'billing_end'=>time()+2592000]]];
    throw new RuntimeException('Unexpected fixture path '.$path);
};
$d=['id'=>$rzSid,'plan_id'=>$to,'seats'=>1];refused_change(fn()=>subscription_change($rzBuyer,$d,$rz),'Confirm','UPI change needs explicit renewal consent');
$d['replace_mandate']=true;$request=subscription_change($rzBuyer,$d,$rz)['change'];
verify_change($cancel&&$request['status']==='awaiting_end','Razorpay mandate replacement request preserves paid term');
refused_change(fn()=>replacement_checkout($rzBuyer,$rzSid,$rz),'still covers','Replacement checkout is blocked while old mandate remains active');
$rzEnded=true;
sql("UPDATE subscriptions SET period_end=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE),status='cancelled' WHERE id=?",[$rzSid]);
sql("UPDATE billing_changes SET effective_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE) WHERE id=?",[$request['id']]);
$checkout=replacement_checkout($rzBuyer,$rzSid,$rz);$retry=replacement_checkout($rzBuyer,$rzSid,$rz);
verify_change($checkout['subscription']===$retry['subscription']&&$creates===1&&$checkout['url']==='https://rzp.io/example','Replacement opens one reusable customer-authorized checkout');
verify_change(!account_plan($rzBuyer)['paid'],'New mandate alone does not grant paid access');
reconcile_subscription('razorpay',$rzNew,null,$rz);
verify_change((int)account_plan($rzBuyer)['plan']['id']===$to&&sql('SELECT status FROM billing_changes WHERE id=?',[$request['id']])->fetchColumn()==='applied','Paid replacement invoice grants the new plan');
$cardBuyer=buyer('card');$cardRef='sub_'.bin2hex(random_bytes(6));$scheduled=false;$updated=false;$postCancel=false;
sql("INSERT INTO subscriptions(user_id,plan_id,provider,provider_id,seats,status,period_end) VALUES(?,?,'razorpay',?,1,'active',?)",[$cardBuyer,$from,$cardRef,gmdate('Y-m-d H:i:s',$end)]);
$cardSub=(int)db()->lastInsertId();$changeCard=['id'=>$cardSub,'plan_id'=>$to,'seats'=>1];
$card=function($provider,$method,$path,$data=[])use($suffix,$cardRef,$cardSub,&$scheduled,&$updated,&$postCancel){
    $subPath='subscriptions/'.$cardRef;
    if($path===$subPath&&$method==='GET')return ['status'=>'active','quantity'=>1,'plan_id'=>($updated?'plan_rznew':'plan_rzold').$suffix,'payment_method'=>'card','has_scheduled_changes'=>$scheduled,'notes'=>['local_subscription'=>$cardSub]];
    if($path===$subPath&&$method==='PATCH'){
        verify_change($data['schedule_change_at']==='cycle_end','Eligible Razorpay card changes the existing mandate at renewal');
        $scheduled=true;return ['has_scheduled_changes'=>true];
    }
    if($path==='plans/plan_rznew'.$suffix)return ['period'=>'monthly','interval'=>1,'item'=>['amount'=>2599,'currency'=>'INR']];
    if($path===$subPath.'/retrieve_scheduled_changes')return ['quantity'=>1,'plan_id'=>'plan_rznew'.$suffix];
    if($path===$subPath.'/cancel_scheduled_changes'&&$method==='POST'){$postCancel=true;$scheduled=false;return ['id'=>$cardRef];}
    if($path==='invoices')return ['items'=>[['id'=>'inv_card'.$suffix,'status'=>'paid','amount_paid'=>2599,'currency'=>'INR','billing_start'=>time()-5,'billing_end'=>time()+2592000]]];
    throw new RuntimeException('Unexpected card fixture path '.$path);
};
$pending=subscription_change($cardBuyer,$changeCard,$card)['change'];
cancel_billing_change($cardBuyer,$cardSub,$card);
verify_change($postCancel&&!$scheduled&&!pending_billing_change($cardSub),'Customer can withdraw the scheduled card change at the provider');
$pending=subscription_change($cardBuyer,$changeCard,$card)['change'];
sql('UPDATE billing_changes SET effective_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) WHERE id=?',[$pending['id']]);
$updated=true;$scheduled=false;reconcile_subscription('razorpay',$cardRef,null,$card);
verify_change((int)account_plan($cardBuyer)['plan']['id']===$to,'Verified Razorpay card renewal applies new plan to the same subscription');

echo $checks." change checks passed.\n";

