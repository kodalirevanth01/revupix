<?php
declare(strict_types=1);
require_once __DIR__.'/experience.php';
function provider_list(string $provider,string $path,array $query,callable $request):array{
 $all=[];for($page=0;$page<20;$page++){$q=$query;if($provider==='stripe'){$q['limit']=100;if($page)$q['starting_after']=end($all)['id'];}else{$q['count']=100;$q['skip']=$page*100;}$r=$request($provider,'GET',$path,$q);$items=$r[$provider==='stripe'?'data':'items']??[];if(!is_array($items))fail('Incomplete gateway response.',502);$all=array_merge($all,$items);if($provider==='stripe'?empty($r['has_more']):count($items)<100)return $all;}fail('Gateway history exceeds the reconciliation limit; contact support.',503);
}
function invoice_url(string $provider,?string $url):?string{
 if(!$url||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)||parse_url($url,PHP_URL_PASS))return null;$host=strtolower((string)parse_url($url,PHP_URL_HOST));$roots=$provider==='stripe'?['stripe.com']:['razorpay.com','rzp.io'];foreach($roots as $root)if($host===$root||str_ends_with($host,'.'.$root))return $url;return null;
}
function invoice_refunds(string $provider,array $invoice,callable $request):array{
 $refs=[];$amount=0;
 if($provider==='stripe'){
  foreach(provider_list('stripe','invoice_payments',['invoice'=>$invoice['id']],$request)as $p){if(($p['status']??'')!=='paid')continue;$payment=$p['payment']??[];$ref=$payment['payment_intent']??$payment['charge']??null;if(is_array($ref))$ref=$ref['id']??null;if(!$ref)continue;$refs[]=$ref;$filter=str_starts_with($ref,'pi_')?'payment_intent':'charge';foreach(provider_list('stripe','refunds',[$filter=>$ref],$request)as $refund)if(($refund['status']??'')==='succeeded')$amount+=(int)$refund['amount'];}
 }elseif(!empty($invoice['payment_id'])){$refs[]=$invoice['payment_id'];foreach(provider_list('razorpay','payments/'.rawurlencode($invoice['payment_id']).'/refunds',[],$request)as $refund)if(($refund['status']??'')==='processed')$amount+=(int)$refund['amount'];}
 return ['refs'=>array_values(array_unique($refs)),'amount'=>min((int)($invoice['amount_paid']??0),$amount)];
}
function refresh_entitlement(int $uid,?int $org):void{
 $target=$org?'organizations':'users';$id=$org?:$uid;$owner=sql('SELECT * FROM '.$target.' WHERE id=? FOR UPDATE',[$id])->fetch();if(!$owner)return;
 if(!empty($owner['manual_plan_id'])&&!empty($owner['manual_granted_at'])&&(!$owner['manual_plan_until']||strtotime($owner['manual_plan_until'].' UTC')>time())){sql('UPDATE '.$target.' SET plan_id=?,plan_until=?'.($org?',seat_limit=?':'').' WHERE id=?',$org?[$owner['manual_plan_id'],$owner['manual_plan_until']?:'9999-12-31 23:59:59',$owner['manual_seats'],$id]:[$owner['manual_plan_id'],$owner['manual_plan_until']?:'9999-12-31 23:59:59',$id]);remember_retention_coverage($uid,$org);return;}
 $best=['plan_id'=>$owner['manual_plan_id'],'period_end'=>$owner['manual_plan_until'],'seats'=>$owner['manual_seats']??1];
 foreach(sql('SELECT plan_id,period_end,seats FROM subscriptions WHERE '.($org?'org_id=?':'user_id=? AND org_id IS NULL').' AND period_end>UTC_TIMESTAMP() ORDER BY period_end DESC FOR UPDATE',[$id])->fetchAll()as $s)if(!$best['period_end']||$s['period_end']>$best['period_end'])$best=$s;
 if(!$best['period_end']||strtotime($best['period_end'].' UTC')<=time())$best=['plan_id'=>null,'period_end'=>null,'seats'=>$org?max(1,(int)($owner['starter_seats']??1)):1];
 sql('UPDATE '.$target.' SET plan_id=?,plan_until=?'.($org?',seat_limit=?':'').' WHERE id=?',$org?[$best['plan_id'],$best['period_end'],$best['seats'],$id]:[$best['plan_id'],$best['period_end'],$id]);
 remember_retention_coverage($uid,$org);
}
function reconcile_subscription_locked(string $provider,string $ref,?int $localId=null,?callable $request=null,?string $refundInvoice=null):void{
 $request??='provider_request';if(!in_array($provider,['stripe','razorpay'],true)||!preg_match('/^sub_[a-zA-Z0-9]+$/',$ref))fail('Invalid subscription reference.');
 $remote=$request($provider,'GET','subscriptions/'.rawurlencode($ref));$hint=(int)($remote[$provider==='stripe'?'metadata':'notes']['local_subscription']??$localId??0);$s=sql('SELECT * FROM subscriptions WHERE provider=? AND provider_id=?',[$provider,$ref])->fetch();if(!$s&&$hint)$s=sql('SELECT * FROM subscriptions WHERE id=? AND provider=? AND provider_id IS NULL',[$hint,$provider])->fetch();if(!$s)return;$plan=sql('SELECT * FROM plans WHERE id=?',[$s['plan_id']])->fetch();if(!$plan)return;$remoteMatch=remote_subscription_plan($s,$remote);
 if($provider==='stripe'){$invoices=provider_list('stripe','invoices',['subscription'=>$ref],$request);$cancel=(bool)($remote['cancel_at_period_end']??false);$customer=$remote['customer']??null;}
 else{$invoices=provider_list('razorpay','invoices',['subscription_id'=>$ref],$request);$cancel=(bool)$s['cancel_at_end']||($remote['status']??'')==='cancelled';$customer=$remote['customer_id']??null;}
 $rows=[];$failed=[];
 foreach($invoices as $invoice){if(empty($invoice['id']))fail('Gateway invoice reference is missing.',502);$start=0;$end=0;
  $lines=[];if($provider==='stripe'){$lines=$invoice['lines']['data']??[];if(!empty($invoice['lines']['has_more']))$lines=provider_list('stripe','invoices/'.rawurlencode($invoice['id']).'/lines',[],$request);}
  $invoice['_verified_plan']=$remoteMatch;$coverage=invoice_entitlement($s,$invoice,$lines);$start=$coverage['start'];$end=$coverage['end'];
  $old=sql('SELECT * FROM billing_invoices WHERE provider=? AND provider_invoice=?',[$provider,$invoice['id']])->fetch();$paid=(int)($invoice['amount_paid']??0);$status=(string)($invoice['status']??'unknown');$refund=['refs'=>$old?json_decode($old['payment_refs_json']??'[]',true):[],'amount'=>(int)($old['refunded_amount']??0)];
  if($status==='paid'&&$paid>0&&($end>time()||($refundInvoice==='*'||$refundInvoice===$invoice['id'])))$refund=invoice_refunds($provider,$invoice,$request);
  $rows[]=[$s['id'],$provider,$invoice['id'],$refund['refs'][0]??null,json_encode($refund['refs']),$paid,(int)($invoice['amount_due']??0),strtoupper((string)($invoice['currency']??$plan['currency'])),$status,$start?gmdate('Y-m-d H:i:s',$start):null,$end?gmdate('Y-m-d H:i:s',$end):null,invoice_url($provider,$invoice['hosted_invoice_url']??$invoice['short_url']??null),$refund['amount'],$coverage['plan_id'],$coverage['seats']];
  if(($status==='open'&&($invoice['attempt_count']??0)>0)||in_array($status,['partially_paid','expired'],true))$failed[]=$invoice['id'];
 }
 $status=(string)($remote['status']??'unknown');$problem=(bool)$failed||in_array($status,['past_due','unpaid','pending','halted'],true);
 db()->beginTransaction();try{
  foreach($rows as $row)sql('INSERT INTO billing_invoices(subscription_id,provider,provider_invoice,payment_ref,payment_refs_json,amount_paid,amount_due,currency,status,period_start,period_end,hosted_url,refunded_amount,plan_id,seats,refund_checked_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payment_ref=VALUES(payment_ref),payment_refs_json=VALUES(payment_refs_json),amount_paid=VALUES(amount_paid),amount_due=VALUES(amount_due),currency=VALUES(currency),status=VALUES(status),period_start=VALUES(period_start),period_end=VALUES(period_end),hosted_url=VALUES(hosted_url),refunded_amount=VALUES(refunded_amount),plan_id=VALUES(plan_id),seats=VALUES(seats),refund_checked_at=UTC_TIMESTAMP()',$row);
  $best=sql("SELECT plan_id,seats,period_end FROM billing_invoices WHERE subscription_id=? AND plan_id IS NOT NULL AND status='paid' AND amount_paid>0 AND period_end IS NOT NULL AND (period_start IS NULL OR period_start<=UTC_TIMESTAMP())".(setting('refund_revoke_full',true)?' AND refunded_amount<amount_paid':'').' ORDER BY period_end DESC,id DESC LIMIT 1',[$s['id']])->fetch();$until=$best['period_end']??null;

  sql('UPDATE subscriptions SET provider_id=?,customer_id=?,status=?,period_end=?,cancel_at_end=?,payment_problem=?,last_reconciled_at=UTC_TIMESTAMP(),plan_id=?,seats=? WHERE id=?',[$ref,$customer,$status,$until,$cancel?1:0,$problem?1:0,$best['plan_id']??$s['plan_id'],$best['seats']??$s['seats'],$s['id']]);
  if($best)sql("UPDATE billing_changes SET status='applied',error=NULL WHERE subscription_id=? AND plan_id=? AND seats=? AND effective_at<=UTC_TIMESTAMP() AND status IN ('requesting','scheduled','needs_action')",[$s['id'],$best['plan_id'],$best['seats']]);
  if($until&&strtotime($until.' UTC')>time())sql("UPDATE billing_changes SET status='applied',error=NULL WHERE replacement_subscription=? AND status='replacement_checkout'",[$s['id']]);
  if(!$until&&in_array($status,['cancelled','completed','expired'],true))sql("UPDATE billing_changes SET status='awaiting_end',replacement_subscription=NULL,error='Previous authorization expired. Start a fresh checkout or withdraw this request.' WHERE replacement_subscription=? AND status='replacement_checkout'",[$s['id']]);
  refresh_entitlement((int)$s['user_id'],$s['org_id']?(int)$s['org_id']:null);db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
 if($problem)notify_user((int)$s['user_id'],'payment:'.$s['id'].':'.($failed[0]??gmdate('Y-m')),'billing','Payment needs attention','Your payment provider reports an unpaid renewal. Open Plans & usage to review your invoices. Already paid coverage remains available.','#billing');
 foreach($rows as $row)if($row[12]>0)notify_user((int)$s['user_id'],'refund:'.$row[2].':'.$row[12],'billing','A refund has been recorded','Review the refunded amount and your current paid access in Plans & usage.','#billing');
 audit('billing.reconciled',['subscription'=>$s['id'],'status'=>$status,'paid_through'=>$until],(int)$s['user_id']);
}
function billing_maintenance():void{
 foreach(sql("SELECT * FROM subscriptions WHERE provider_id IS NOT NULL AND (last_reconciled_at IS NULL OR last_reconciled_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 6 HOUR)) AND (period_end>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 31 DAY) OR created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 31 DAY)) ORDER BY last_reconciled_at LIMIT 2")->fetchAll()as $s){if(!setting('billing_'.$s['provider'],false))continue;try{reconcile_subscription($s['provider'],$s['provider_id']);}catch(Throwable $e){sql('UPDATE subscriptions SET last_reconciled_at=UTC_TIMESTAMP() WHERE id=?',[$s['id']]);error_log('Billing reconciliation deferred for subscription '.$s['id']);}}
 foreach(sql("SELECT s.*,MAX(i.provider_invoice) AS unpaid_invoice FROM subscriptions s LEFT JOIN billing_invoices i ON i.subscription_id=s.id AND i.status IN ('open','issued','expired','partially_paid') WHERE s.payment_problem=1 AND NOT EXISTS(SELECT 1 FROM notifications n WHERE n.user_id=s.user_id AND n.kind='billing' AND n.created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)) GROUP BY s.id LIMIT 100")->fetchAll()as $s)notify_user((int)$s['user_id'],'reminder:'.$s['id'].':'.gmdate('Y-m-d'),'billing','Your renewal still needs attention','Check your payment provider invoice in Plans & usage. You can also cancel future renewals.','#billing');
}
