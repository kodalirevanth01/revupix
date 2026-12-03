<?php
declare(strict_types=1);
function billing_manager(int $uid,int $id):array {
 $s=sql('SELECT * FROM subscriptions WHERE id=? AND user_id=?',[$id,$uid])->fetch();if(!$s)fail('Subscription not found.',404);
 if($s['org_id']&&!sql('SELECT id FROM organizations WHERE id=? AND owner_id=?',[$s['org_id'],$uid])->fetch())fail('Only the organization owner manages this subscription.',403);return $s;
}
function pending_billing_change(int $id):?array{return sql("SELECT * FROM billing_changes WHERE subscription_id=? AND status IN ('requesting','scheduled','needs_action','awaiting_end','replacement_checkout') ORDER BY id DESC LIMIT 1",[$id])->fetch()?:null;}
function remote_subscription_plan(array $s,array $remote):array {
 $c=pending_billing_change((int)$s['id']);$possibilities=[['plan_id'=>$s['plan_id'],'seats'=>$s['seats']]];if($c&&in_array($c['status'],['requesting','scheduled'],true))array_unshift($possibilities,$c);
 foreach($possibilities as $candidate){$p=sql('SELECT * FROM plans WHERE id=?',[$candidate['plan_id']])->fetch();if(!$p)continue;$quantity=$p['per_seat']?(int)$candidate['seats']:1;$match=false;
  if($s['provider']==='stripe'){$items=$remote['items']['data']??[];$match=count($items)===1&&($items[0]['price']['id']??'')===$p['stripe_price']&&(int)$items[0]['quantity']===$quantity;}
  else $match=($remote['plan_id']??'')===$p['razorpay_plan']&&(int)($remote['quantity']??0)===$quantity;
  if($match)return ['plan'=>$p,'seats'=>(int)$candidate['seats'],'change'=>$candidate['id']??null,'effective_at'=>$candidate['effective_at']??null];
 }
 fail('Gateway plan or seats do not match an authorized purchase or change.',409);
}
function organization_capacity(array $org):int {$grant=saas_active_grant('organization',(int)$org['id']);if($grant)return max(1,(int)$grant['seats']);$limit=(int)$org['seat_limit'];foreach(sql("SELECT c.seats FROM billing_changes c JOIN subscriptions s ON s.id=c.subscription_id WHERE s.org_id=? AND c.status IN ('requesting','scheduled','needs_action','awaiting_end','replacement_checkout')",[$org['id']])->fetchAll() as $c)$limit=min($limit,(int)$c['seats']);return $limit;}
function subscription_change(int $uid,array $d,?callable $request=null):array {
 $request??='provider_request';$s=billing_manager($uid,(int)($d['id']??0));if(!$s['provider_id']||!$s['period_end']||strtotime($s['period_end'].' UTC')<=time()||$s['cancel_at_end'])fail('A renewing paid subscription is required. Resolve unpaid renewal or cancellation first.',409);
 $lock='wr-sub-'.substr(hash('sha256',$s['provider'].$s['provider_id']),0,40);if((int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn()!==1)fail('Billing is busy. Retry shortly.',409);
 try{$s=billing_manager($uid,(int)$s['id']);
  if(!setting('billing_'.$s['provider'],false)||$s['cancel_at_end']||empty($s['period_end'])||strtotime($s['period_end'].' UTC')<=time()||!in_array($s['status'],['active','trialing','authenticated'],true)||$s['payment_problem'])fail('A current, renewing subscription in good standing is required.',409);
  $plan=sql('SELECT * FROM plans WHERE id=? AND active=1',[(int)($d['plan_id']??0)])->fetch();$old=sql('SELECT * FROM plans WHERE id=?',[$s['plan_id']])->fetch();$seats=$old['kind']==='personal'?1:(int)($d['seats']??0);
  if(!$plan||$plan['price_minor']<1||$plan['kind']!==$old['kind']||$plan['currency']!==$old['currency']||$seats<1||$seats>$plan['max_seats'])fail('Choose a priced plan of the same type/currency and a valid seat count.');
  if(isset($d['expected_price'])&&((int)$d['expected_price']!==(int)$plan['price_minor']||($d['expected_currency']??'')!==$plan['currency']))fail('The plan price changed. Refresh billing and confirm its new price.',409);
  if(empty($plan[$s['provider']==='stripe'?'stripe_price':'razorpay_plan']))fail('This plan is unavailable at your payment provider.',409);
  if((int)$plan['id']!==(int)$old['id']&&$plan[$s['provider']==='stripe'?'stripe_price':'razorpay_plan']===$old[$s['provider']==='stripe'?'stripe_price':'razorpay_plan'])fail('The target plan needs a distinct provider price or plan ID.',409);
  if($s['org_id']&&$seats<(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$s['org_id']])->fetchColumn())fail('Remove excess members before reducing seats.',409);
  if((int)$s['plan_id']===(int)$plan['id']&&(int)$s['seats']===$seats)fail('This is already your plan and seat count.');
  $change=pending_billing_change((int)$s['id']);if($change&&((int)$change['plan_id']!==(int)$plan['id']||(int)$change['seats']!==$seats))fail('Cancel the existing change before choosing another.',409);
  if(!$change){db()->beginTransaction();try{
   if($s['org_id']){
       $org=sql('SELECT owner_id FROM organizations WHERE id=? FOR UPDATE',[$s['org_id']])->fetch();
       if(!$org||(int)$org['owner_id']!==$uid)fail('Only the current organization owner may change billing.',403);
       if($seats<(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$s['org_id']])->fetchColumn())fail('Remove excess members before reducing seats.',409);
   }
   $details=['old_plan_id'=>(int)$s['plan_id'],'old_seats'=>(int)$s['seats'],'price_minor'=>(int)$plan['price_minor'],'currency'=>$plan['currency'],'name'=>$plan['name'],'target_reference'=>$plan[$s['provider']==='stripe'?'stripe_price':'razorpay_plan']];sql("INSERT INTO billing_changes(subscription_id,user_id,plan_id,seats,effective_at,status,detail) VALUES(?,?,?,?,?,'requesting',?)",[$s['id'],$uid,$plan['id'],$seats,$s['period_end'],json_encode($details)]);$change=pending_billing_change((int)$s['id']);db()->commit();
   }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
  }
  if($change['status']!=='requesting')return ['change'=>$change];
  $authorized=json_decode($change['detail'],true);if((int)$authorized['price_minor']!==(int)$plan['price_minor']||$authorized['currency']!==$plan['currency']||$authorized['target_reference']!==$plan[$s['provider']==='stripe'?'stripe_price':'razorpay_plan'])fail('The plan changed after your request. Cancel this request and confirm the new price.',409);
  if($s['provider']==='razorpay'){
   $remote=$request('razorpay','GET','subscriptions/'.rawurlencode($s['provider_id']));
   $remotePlan=$request('razorpay','GET','plans/'.rawurlencode($plan['razorpay_plan']));
   if(($remotePlan['period']??'')!=='monthly'||(int)($remotePlan['interval']??0)!==1||(int)($remotePlan['item']['amount']??-1)!==(int)$plan['price_minor']||strtoupper($remotePlan['item']['currency']??'')!==$plan['currency'])fail('The gateway price must match this monthly plan.',409);
   if(($remote['plan_id']??'')!==$old['razorpay_plan']||(int)($remote['quantity']??0)!==($old['per_seat']?(int)$s['seats']:1))fail('Refresh the subscription before changing it.',409);
   if(empty($d['replace_mandate'])){
       if(($remote['payment_method']??'')!=='card')fail('Confirm the replacement mandate option for UPI or eMandate.',409);
       $quantity=$plan['per_seat']?$seats:1;
       if(!empty($remote['has_scheduled_changes'])){
           $scheduled=$request('razorpay','GET','subscriptions/'.rawurlencode($s['provider_id']).'/retrieve_scheduled_changes');
           if(($scheduled['plan_id']??'')!==$plan['razorpay_plan']||(int)($scheduled['quantity']??0)!==$quantity)fail('A different change is scheduled at the provider.',409);
       }else{
           try{$request('razorpay','PATCH','subscriptions/'.rawurlencode($s['provider_id']),['plan_id'=>$plan['razorpay_plan'],'quantity'=>$quantity,'schedule_change_at'=>'cycle_end','customer_notify'=>false]);}
           catch(AppError $e){if($e->getCode()===422)fail('The card mandate cannot be updated in place. Choose the replacement mandate option to change plans.',409);throw $e;}
       }
       sql("UPDATE billing_changes SET status='scheduled',error=NULL WHERE id=?",[$change['id']]);
   }else{
       if(!empty($remote['has_scheduled_changes']))fail('Withdraw the scheduled provider change before replacing this mandate.',409);
       $request('razorpay','POST','subscriptions/'.rawurlencode($s['provider_id']).'/cancel',['cancel_at_cycle_end'=>true]);
       db()->beginTransaction();
       try{sql('UPDATE subscriptions SET cancel_at_end=1 WHERE id=?',[$s['id']]);sql("UPDATE billing_changes SET status='awaiting_end',error=NULL WHERE id=?",[$change['id']]);db()->commit();}
       catch(Throwable $failure){if(db()->inTransaction())db()->rollBack();throw $failure;}
   }
  }else{
   $price=$request('stripe','GET','prices/'.$plan['stripe_price']);if(empty($price['active'])||($price['recurring']['interval']??'')!=='month'||(int)($price['recurring']['interval_count']??1)!==1||(int)$price['unit_amount']!==(int)$plan['price_minor']||strtoupper($price['currency'])!==$plan['currency'])fail('The gateway price does not match this plan.',409);
   $remote=$request('stripe','GET','subscriptions/'.$s['provider_id']);$items=$remote['items']['data']??[];
   if(count($items)!==1||!empty($remote['discounts'])||!empty($remote['pending_update'])||!empty($remote['pause_collection']))fail('This subscription has custom billing settings. Contact support to change it safely.',409);
   $schedule=$change['provider_ref'];$remoteSchedule=is_array($remote['schedule']??null)?$remote['schedule']['id']:($remote['schedule']??null);
   if($remoteSchedule&&$schedule&&$remoteSchedule!==$schedule)fail('This subscription has an externally managed schedule. Contact support.',409);
   if(!$schedule){if(strtotime($change['created_at'].' UTC')<time()-23*3600)fail('This request needs support verification before another provider attempt. No duplicate schedule was created.',409);$created=$request('stripe','POST','subscription_schedules',['from_subscription'=>$s['provider_id']],'studio-change-create-'.$change['id']);$schedule=$created['id'];if($remoteSchedule&&$remoteSchedule!==$schedule)fail('The provider schedule differs from this request. Contact support.',409);sql('UPDATE billing_changes SET provider_ref=? WHERE id=?',[$schedule,$change['id']]);}
   $current=$request('stripe','GET','subscription_schedules/'.$schedule);$phase=$current['current_phase']??[];$start=(int)($phase['start_date']??0);$end=(int)($phase['end_date']??0);if(!$start||$end<=time())fail('The billing period changed. Refresh your subscription before scheduling.',409);
   $oldPrice=$items[0]['price']['id']??'';if($oldPrice!==$old['stripe_price']||(int)$items[0]['quantity']!==($old['per_seat']?(int)$s['seats']:1))fail('Current gateway billing differs from this account. Contact support.',409);
   $request('stripe','POST','subscription_schedules/'.$schedule,['end_behavior'=>'release','proration_behavior'=>'none','metadata'=>['studio_change'=>(string)$change['id']],'phases'=>[['start_date'=>$start,'end_date'=>$end,'items'=>[['price'=>$oldPrice,'quantity'=>$items[0]['quantity']]],'proration_behavior'=>'none'],['start_date'=>$end,'duration'=>['interval'=>'month','interval_count'=>1],'items'=>[['price'=>$plan['stripe_price'],'quantity'=>$plan['per_seat']?$seats:1]],'proration_behavior'=>'none']]],'studio-change-apply-'.$change['id']);
   sql("UPDATE billing_changes SET status='scheduled',provider_ref=?,effective_at=?,error=NULL WHERE id=?",[$schedule,gmdate('Y-m-d H:i:s',$end),$change['id']]);
  }
  audit('billing.change_requested',['change'=>$change['id'],'plan'=>$plan['id'],'seats'=>$seats],$uid);return ['change'=>pending_billing_change((int)$s['id'])];
 }catch(Throwable $e){if(isset($change)&&$change)sql('UPDATE billing_changes SET error=? WHERE id=?',[mb_substr($e->getMessage(),0,1000),$change['id']]);throw $e;}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function cancel_billing_change(int $uid,int $subscription,?callable $request=null):void {
 $request??='provider_request';$s=billing_manager($uid,$subscription);$lock='wr-sub-'.substr(hash('sha256',$s['provider'].$s['provider_id']),0,40);if((int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn()!==1)fail('Billing is busy. Retry shortly.',409);
 try{$c=pending_billing_change($subscription);if(!$c)return;
 if($c['status']==='scheduled'&&strtotime($c['effective_at'].' UTC')<=time())fail('The scheduled renewal is being reconciled. Refresh billing.',409);
 if($c['status']==='replacement_checkout'&&$c['replacement_subscription'])fail('Cancel the replacement subscription through its own billing controls.',409);
 if($s['provider']==='razorpay'&&in_array($c['status'],['requesting','scheduled'],true)){
     $path='subscriptions/'.rawurlencode($s['provider_id']);$remote=$request('razorpay','GET',$path);
     if(!empty($remote['has_scheduled_changes'])){
         $target=sql('SELECT * FROM plans WHERE id=?',[$c['plan_id']])->fetch();
         $scheduled=$request('razorpay','GET',$path.'/retrieve_scheduled_changes');
         if(($scheduled['plan_id']??'')!==$target['razorpay_plan']||(int)($scheduled['quantity']??0)!==($target['per_seat']?(int)$c['seats']:1))fail('The provider has a different pending change.',409);
         $request('razorpay','POST',$path.'/cancel_scheduled_changes');
     }elseif($c['status']==='scheduled'&&strtotime($c['effective_at'].' UTC')<=time()){fail('The renewal is being reconciled. Refresh billing before withdrawing.',409);}
 }
 if($s['provider']==='stripe'&&!$c['provider_ref']&&$c['status']==='requesting'){$remote=$request('stripe','GET','subscriptions/'.$s['provider_id']);if(!empty($remote['schedule'])){if(strtotime($c['created_at'].' UTC')<time()-23*3600)fail('Support must verify the uncertain provider schedule before cancelling this request.',409);$created=$request('stripe','POST','subscription_schedules',['from_subscription'=>$s['provider_id']],'studio-change-create-'.$c['id']);$remoteId=is_array($remote['schedule'])?$remote['schedule']['id']:$remote['schedule'];if($created['id']!==$remoteId)fail('Provider schedule does not match this request.',409);$c['provider_ref']=$created['id'];sql('UPDATE billing_changes SET provider_ref=? WHERE id=?',[$c['provider_ref'],$c['id']]);}}
 if($c['provider_ref']&&$s['provider']==='stripe'){$schedule=$request('stripe','GET','subscription_schedules/'.$c['provider_ref']);if(!in_array($schedule['status']??'', ['released','completed','canceled'],true))$request('stripe','POST','subscription_schedules/'.$c['provider_ref'].'/release',[],'studio-change-release-'.$c['id']);}
 sql("UPDATE billing_changes SET status='cancelled',error=NULL WHERE id=?",[$c['id']]);audit('billing.change_cancelled',['change'=>$c['id']],$uid);
 }finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function invoice_entitlement(array $s,array $invoice,array $lines):array {
 $existing=sql('SELECT plan_id,seats,period_start,period_end FROM billing_invoices WHERE subscription_id=? AND provider=? AND provider_invoice=? AND status=\'paid\'',[$s['id'],$s['provider'],$invoice['id']])->fetch();
 if($existing&&!empty($existing['plan_id']))return ['plan_id'=>(int)$existing['plan_id'],'seats'=>(int)$existing['seats'],'start'=>$existing['period_start']?strtotime($existing['period_start'].' UTC'):0,'end'=>$existing['period_end']?strtotime($existing['period_end'].' UTC'):0];
 $known=[['plan_id'=>(int)$s['plan_id'],'seats'=>(int)$s['seats'],'effective_at'=>null]];
 foreach(sql("SELECT plan_id,seats,effective_at,detail FROM billing_changes WHERE subscription_id=? AND status IN ('requesting','scheduled','needs_action','awaiting_end','replacement_checkout','applied') ORDER BY id",[$s['id']])->fetchAll() as $c){$detail=json_decode($c['detail']??'{}',true);if(!empty($detail['old_plan_id']))$known[]=['plan_id'=>$detail['old_plan_id'],'seats'=>$detail['old_seats'],'effective_at'=>null];$known[]=$c;}
 if($s['provider']==='stripe'){foreach($lines as $line){$ref=$line['pricing']['price_details']['price']??$line['price']['id']??null;foreach(array_reverse($known) as $k){if($k['effective_at']&&(int)($line['period']['start']??0)<strtotime($k['effective_at'].' UTC'))continue;$p=sql('SELECT * FROM plans WHERE id=?',[$k['plan_id']])->fetch();if($p&&$ref===$p['stripe_price']&&((int)($line['quantity']??1)===($p['per_seat']?(int)$k['seats']:1)))return ['plan_id'=>(int)$p['id'],'seats'=>(int)$k['seats'],'start'=>(int)($line['period']['start']??0),'end'=>(int)($line['period']['end']??0)];}}}
 else{
     $start=(int)($invoice['billing_start']??0);$end=(int)($invoice['billing_end']??0);
     $match=$invoice['_verified_plan']??null;
     $planId=(int)$s['plan_id'];$seats=(int)$s['seats'];
     if($match&&$match['change']&&$match['effective_at']&&$start>=strtotime($match['effective_at'].' UTC')){
         $planId=(int)$match['plan']['id'];$seats=(int)$match['seats'];
     }
     return ['plan_id'=>$planId,'seats'=>$seats,'start'=>$start,'end'=>$end];
 }
 return ['plan_id'=>null,'seats'=>null,'start'=>0,'end'=>0];
}

function replacement_checkout(int $uid,int $subscriptionId,?callable $request=null):array {
    $request??='provider_request';
    $s=billing_manager($uid,$subscriptionId);
    if($s['provider']!=='razorpay'||!setting('billing_razorpay',false))fail('Razorpay checkout unavailable.',409);
    $lock='wr-sub-'.substr(hash('sha256','razorpay'.$s['provider_id']),0,40);
    if(!(int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn())fail('Billing is busy. Retry shortly.',409);
    try {
        $change=pending_billing_change($subscriptionId);
        if(!$change||!in_array($change['status'],['awaiting_end','replacement_checkout'],true))fail('No replacement is pending.',409);
        $remote=$request('razorpay','GET','subscriptions/'.rawurlencode($s['provider_id']));
        if(!in_array($remote['status']??'', ['cancelled','completed','expired'],true)||strtotime($change['effective_at'].' UTC')>time()){
            fail('Your current mandate still covers this period. Return after it ends to authorize the replacement.',409);
        }
        $details=json_decode($change['detail'],true);
        $plan=sql('SELECT * FROM plans WHERE id=? AND active=1',[$change['plan_id']])->fetch();
        if(!$plan||$plan['currency']!==$details['currency']||(int)$plan['price_minor']!==(int)$details['price_minor']||$plan['razorpay_plan']!==$details['target_reference']){
            fail('The selected price or plan has changed. Dismiss this request and choose the new terms.',409);
        }
        sql("UPDATE billing_changes SET status='replacement_checkout' WHERE id=?",[$change['id']]);
        return checkout($uid,['provider'=>'razorpay','plan_id'=>$plan['id'],'seats'=>$change['seats']],$request,(int)$change['id']);
    } finally {sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}

