<?php
declare(strict_types=1);
require_once __DIR__.'/product.php';
require_once __DIR__.'/billing-v9.php';
function provider_request(string $provider,string $method,string $path,array $data=[],?string $idempotency=null):array{
    if(!in_array($provider,['stripe','razorpay'],true))fail('Unsupported payment provider.');
    $base=$provider==='stripe'?'https://api.stripe.com/v1/':'https://api.razorpay.com/v1/';$headers=['Accept: application/json'];
    $key=$provider==='stripe'?secret('stripe_secret'):secret('razorpay_key');$secret=$provider==='stripe'?'':secret('razorpay_secret');
    if(!$key||($provider==='razorpay'&&!$secret))fail('The administrator has not configured this payment provider.',503);
    $url=$base.ltrim($path,'/');if($method==='GET'&&$data)$url.='?'.http_build_query($data);
    $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_USERPWD=>$key.':'.$secret,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
    if($provider==='stripe'){$version=trim((string)setting('stripe_api_version',''));if($version!==''&&preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}(?:\.[a-z]+)?$/D',$version))$headers[]='Stripe-Version: '.$version;if($idempotency)$headers[]='Idempotency-Key: '.$idempotency;}
    if($method!=='GET'){curl_setopt($ch,CURLOPT_CUSTOMREQUEST,$method);$headers[]='Content-Type: '.($provider==='stripe'?'application/x-www-form-urlencoded':'application/json');curl_setopt($ch,CURLOPT_POSTFIELDS,$provider==='stripe'?http_build_query($data):json_encode($data));}
    curl_setopt($ch,CURLOPT_HTTPHEADER,$headers);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);unset($ch);$result=json_decode((string)$raw,true);
    if($raw===false||$status<200||$status>=300||!is_array($result)){error_log('Payment provider '.$provider.' HTTP '.$status.' '.$err);fail('The payment provider could not complete this request. Check the gateway configuration or try again.',($status>=400&&$status<500&&$status!==429)?422:502);}return $result;
}
function checkout(int $uid,array $d,?callable $request=null,?int $replacementChange=null):array{
    $request??='provider_request';
    $provider=(string)($d['provider']??'');if(!in_array($provider,['stripe','razorpay'],true)||!setting('billing_'.$provider,false))fail('This payment provider is not enabled.');
    $plan=sql('SELECT * FROM plans WHERE id=? AND active=1',[(int)($d['plan_id']??0)])->fetch();if(!$plan||$plan['price_minor']<1)fail('This plan is not yet available for online purchase.');
    $u=sql('SELECT * FROM users WHERE id=?',[$uid])->fetch();$org=null;$seats=1;
    if($plan['kind']==='organization'){$org=sql('SELECT * FROM organizations WHERE id=? AND owner_id=?',[$u['org_id']??0,$uid])->fetch();if(!$org)fail('Create an organization first; its owner manages the subscription.');$seats=max(1,min((int)$plan['max_seats'],(int)($d['seats']??1)));$members=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$org['id']])->fetchColumn();if($seats<$members)fail('Purchase at least one seat per existing member.');}
    elseif($u['org_id'])fail('Your organization owner manages billing. Leave the organization to buy a personal plan.');
    $url=rtrim((string)setting('public_url'),' /');if(!preg_match('~^https://~',$url)&&!preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::\d+)?/~',$url))fail('Configure the public HTTPS application URL before enabling billing.');
    $lock='wr-billing-'.$uid;if(!(int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn())fail('A checkout is already being created. Try again.',409);
    try{
        if(!$replacementChange&&sql("SELECT id FROM billing_changes WHERE user_id=? AND status IN ('awaiting_end','replacement_checkout') LIMIT 1",[$uid])->fetchColumn())fail('Continue your pending plan change from Subscriptions.',409);
        $active=sql("SELECT id FROM subscriptions WHERE user_id=? AND status NOT IN ('pending','canceled','cancelled','completed','expired','failed') AND period_end>UTC_TIMESTAMP()",[$uid])->fetch();if($active)fail('An active subscription already exists. Use Change plan or seats in your subscription history.');
        $pending=sql("SELECT * FROM subscriptions WHERE user_id=? AND plan_id=? AND provider=? AND seats=? AND status='pending' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR) ORDER BY id DESC LIMIT 1",[$uid,$plan['id'],$provider,$seats])->fetch();if($replacementChange){
            $bound=sql('SELECT replacement_subscription FROM billing_changes WHERE id=? AND user_id=?',[$replacementChange,$uid])->fetchColumn();
            $pending=$bound?sql('SELECT * FROM subscriptions WHERE id=? AND user_id=?',[$bound,$uid])->fetch():null;
            if($pending&&!$pending['checkout_url']&&!empty($pending['checkout_id'])){
                $matches=array_filter(provider_list('razorpay','subscriptions',['plan_id'=>$plan['razorpay_plan']],$request),fn($r)=>(int)($r['notes']['local_subscription']??0)===(int)$pending['id']);
                if(count($matches)!==1)fail('The provider is confirming the previous checkout request. Retry after it is confirmed.',409);
                $remote=array_values($matches)[0];$url=invoice_url('razorpay',$remote['short_url']??null);
                if(!$url||!preg_match('/^sub_[a-zA-Z0-9]+$/',$remote['id']??''))fail('Unable to verify the provider checkout address.',409);
                sql('UPDATE subscriptions SET provider_id=?,checkout_id=NULL,checkout_url=? WHERE id=?',[$remote['id'],$url,$pending['id']]);$pending['checkout_url']=$url;
            }
        }
        if($pending&&$pending['checkout_url'])return ['url'=>$pending['checkout_url'],'subscription'=>$pending['id']];
        if(!$pending){sql('INSERT INTO subscriptions(user_id,org_id,plan_id,provider,seats) VALUES(?,?,?,?,?)',[$uid,$org['id']??null,$plan['id'],$provider,$seats]);$id=(int)db()->lastInsertId();}else $id=(int)$pending['id'];
        if($replacementChange)sql('UPDATE billing_changes SET replacement_subscription=? WHERE id=? AND user_id=?',[$id,$replacementChange,$uid]);
        if($provider==='stripe'){
            if(!$plan['stripe_price'])fail('Set a Stripe Price ID for this plan.');
            $price=$request('stripe','GET','prices/'.rawurlencode($plan['stripe_price']));
            if(($price['recurring']['interval']??'')!=='month'||($price['recurring']['interval_count']??1)!==1||(int)($price['unit_amount']??-1)!==(int)$plan['price_minor']||strtoupper($price['currency']??'')!==$plan['currency'])fail('Stripe monthly price and currency must match the configured plan.');
            $result=$request('stripe','POST','checkout/sessions',['mode'=>'subscription','client_reference_id'=>(string)$id,'customer_email'=>$u['email'],'line_items'=>[['price'=>$plan['stripe_price'],'quantity'=>($plan['per_seat']?$seats:1)]],'subscription_data'=>['metadata'=>['local_subscription'=>(string)$id]],'metadata'=>['local_subscription'=>(string)$id],'success_url'=>$url.'/app.php#billing','cancel_url'=>$url.'/app.php#billing'],'wr-checkout-'.$id);
            $ref=null;$checkout=$result['id'];$redirect=$result['url']??'';
        }else{
            if(!$plan['razorpay_plan'])fail('Set a Razorpay Plan ID for this plan.');$remote=$request('razorpay','GET','plans/'.rawurlencode($plan['razorpay_plan']));
            if(($remote['period']??'')!=='monthly'||(int)($remote['interval']??0)!==1||(int)($remote['item']['amount']??-1)!==(int)$plan['price_minor']||strtoupper($remote['item']['currency']??'')!==$plan['currency'])fail('Razorpay monthly price and currency must match the configured plan.');
            if($replacementChange)sql("UPDATE subscriptions SET checkout_id='awaiting_provider' WHERE id=?",[$id]);
            try{$result=$request('razorpay','POST','subscriptions',['plan_id'=>$plan['razorpay_plan'],'quantity'=>($plan['per_seat']?$seats:1),'total_count'=>120,'customer_notify'=>false,'notes'=>['local_subscription'=>(string)$id]]);}catch(AppError $error){if($replacementChange&&$error->getCode()===422)sql('UPDATE subscriptions SET checkout_id=NULL WHERE id=?',[$id]);throw $error;}$ref=$result['id'];$checkout=null;$redirect=$result['short_url']??'';
        }
        $host=parse_url($redirect,PHP_URL_HOST);if(!str_starts_with($redirect,'https://')||!($provider==='stripe'?($host==='checkout.stripe.com'||str_ends_with((string)$host,'.stripe.com')):($host==='rzp.io'||$host==='razorpay.com'||str_ends_with((string)$host,'.razorpay.com'))))fail('The payment provider returned an unexpected checkout address.',502);
        sql('UPDATE subscriptions SET provider_id=?,checkout_id=?,checkout_url=? WHERE id=?',[$ref,$checkout,$redirect,$id]);audit('billing.checkout',['subscription'=>$id,'provider'=>$provider],$uid);return ['url'=>$redirect,'subscription'=>$id];
    }finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function verify_webhook(string $provider,string $body,string $signature,?int $now=null):bool{
    $key=secret($provider.'_webhook');if($key==='')return false;
    if($provider==='razorpay')return hash_equals(hash_hmac('sha256',$body,$key),$signature);
    $time=null;$signatures=[];foreach(explode(',',$signature)as $pair){[$k,$v]=array_pad(explode('=',trim($pair),2),2,'');if($k==='t')$time=ctype_digit($v)?(int)$v:null;if($k==='v1')$signatures[]=$v;}
    if(!$time||abs(($now??time())-$time)>300)return false;$expected=hash_hmac('sha256',$time.'.'.$body,$key);foreach($signatures as $s)if(hash_equals($expected,$s))return true;return false;
}
function reconcile_subscription(string $provider,string $ref,?int $localId=null,?callable $request=null,?string $refundInvoice=null):void{
    $lock='wr-sub-'.substr(hash('sha256',$provider.$ref),0,40);if(!(int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn())fail('Subscription update is busy. Retry this event.',503);
    try{reconcile_subscription_locked($provider,$ref,$localId,$request,$refundInvoice);}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
require_once __DIR__.'/billing-lifecycle.php';
function handle_billing_event(string $provider,array $event):void{
    $refundInvoice=null;
    if($provider==='stripe'){$obj=$event['data']['object']??[];$type=$event['type']??'';$ref=str_starts_with($type,'customer.subscription.')?($obj['id']??''):($obj['subscription']??$obj['parent']['subscription_details']['subscription']??'');$local=(int)($obj['metadata']['local_subscription']??0);
        if(str_contains($type,'refund')){$payment=$obj['payment_intent']??$obj['charge']??$obj['id']??'';if(is_array($payment))$payment=$payment['id']??'';$invoice=sql("SELECT i.provider_invoice,s.provider_id FROM billing_invoices i JOIN subscriptions s ON s.id=i.subscription_id WHERE i.provider='stripe' AND (i.payment_ref=? OR JSON_CONTAINS(i.payment_refs_json,?)) LIMIT 1",[$payment,json_encode($payment)])->fetch();if($invoice){$ref=$invoice['provider_id'];$refundInvoice=$invoice['provider_invoice'];}elseif($payment){$path=str_starts_with($payment,'pi_')?'payment_intents/':'charges/';$paymentObject=provider_request('stripe','GET',$path.rawurlencode($payment));$customer=$paymentObject['customer']??null;if($customer)foreach(sql("SELECT provider_id FROM subscriptions WHERE provider='stripe' AND customer_id=?",[$customer])->fetchAll()as $sub)reconcile_subscription('stripe',$sub['provider_id'],null,null,'*');}}
    }else{$obj=$event['payload']['subscription']['entity']??[];$ref=$obj['id']??'';$local=(int)($obj['notes']['local_subscription']??0);$payment=$event['payload']['refund']['entity']['payment_id']??$event['payload']['payment']['entity']['id']??null;if(!$ref&&$payment){$p=provider_request('razorpay','GET','payments/'.rawurlencode($payment));if(!empty($p['invoice_id'])){$invoice=provider_request('razorpay','GET','invoices/'.rawurlencode($p['invoice_id']));$ref=$invoice['subscription_id']??'';$refundInvoice=$invoice['id']??null;}}}
    if(is_string($ref)&&$ref!=='')reconcile_subscription($provider,$ref,$local,null,$refundInvoice);
}
function cancel_subscription(int $uid,int $id):void{
    $s=billing_manager($uid,$id);if(!$s['provider_id'])fail('Subscription not found.',404);cancel_billing_change($uid,$id);
    provider_request($s['provider'],'POST','subscriptions/'.rawurlencode($s['provider_id']).($s['provider']==='razorpay'?'/cancel':''),$s['provider']==='razorpay'?['cancel_at_cycle_end'=>(bool)($s['period_end']&&strtotime($s['period_end'].' UTC')>time())]:['cancel_at_period_end'=>'true']);sql('UPDATE subscriptions SET cancel_at_end=1 WHERE id=?',[$id]);audit('billing.cancel_requested',['subscription'=>$id],$uid);
}
