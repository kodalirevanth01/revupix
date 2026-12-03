<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';
require_once __DIR__.'/organizations.php';
require_once __DIR__.'/saas-auth.php';
require_once __DIR__.'/cloud-storage.php';
function release_checks():array{
    $health = runtime_health();
    return [
        'database'=>['ready'=>(bool)sql('SELECT 1')->fetchColumn(),'label'=>'MySQL connection'],
        'workspaces'=>['ready'=>workspaces_schema_ready(true),'label'=>'Creator, organization and team database update'],
        'saas'=>['ready'=>saas_schema_ready(true),'label'=>'Owner accounts, forced password changes and complimentary grants'],
        'cloud_schema'=>['ready'=>cloud_storage_ready(),'label'=>'Private cloud storage database update'],
        'cloud'=>['ready'=>cloud_storage_active_profile()!==null,'label'=>'Private AWS S3 or Google Cloud Storage profile verified','optional'=>true],
        'account_controls'=>['ready'=>(int)setting('release_85_schema',0)>=1,'label'=>'Retention, erasure, account allowances and subscription changes'],
        'worker'=>['ready'=>worker_online(),'label'=>'Processing worker'],
        'branding_worker'=>['ready'=>$health['branding']['online'],'label'=>'Branding worker'],
        'daily'=>['ready'=>(int)setting('product_version',0)>=8,'label'=>'Daily per-email usage counting'],
        'video_care'=>['ready'=>(int)setting('schema_version',0)>=4,'label'=>'Video care schema'],
        'operations'=>['ready'=>(int)setting('schema_version',0)>=6,'label'=>'Quality, support, billing lifecycle and security schema'],
        'automatic'=>['ready'=>(int)setting('schema_version',0)>=5,'label'=>'Automatic cleanup and live-frame schema'],
        'https'=>['ready'=>str_starts_with((string)setting('public_url'),'https://')&&(bool)setting('force_https'),'label'=>'Public HTTPS URL and enforcement'],
        'email'=>['ready'=>setting('mail_mode')==='smtp'&&(bool)setting('smtp_host')&&filter_var(setting('smtp_from'),FILTER_VALIDATE_EMAIL)!==false&&secret('smtp_password')!=='','label'=>'SMTP configuration (confirm inbox delivery separately)'],
        'business'=>['ready'=>(bool)setting('business_name')&&(bool)setting('business_address')&&filter_var(setting('support_email'),FILTER_VALIDATE_EMAIL)!==false&&(bool)setting('refund_policy'),'label'=>'Business identity, support and refund policy'],
        'stripe'=>['ready'=>(bool)setting('billing_stripe')&&secret('stripe_secret')!==''&&secret('stripe_webhook')!==''&&(int)sql("SELECT COUNT(*) FROM plans WHERE active=1 AND price_minor>0 AND stripe_price<>''")->fetchColumn()>0,'label'=>'Stripe keys, webhook and priced plan','optional'=>true],
        'razorpay'=>['ready'=>(bool)setting('billing_razorpay')&&secret('razorpay_key')!==''&&secret('razorpay_secret')!==''&&secret('razorpay_webhook')!==''&&(int)sql("SELECT COUNT(*) FROM plans WHERE active=1 AND price_minor>0 AND razorpay_plan<>''")->fetchColumn()>0,'label'=>'Razorpay keys, webhook and priced plan','optional'=>true],
        'extension'=>['ready'=>(bool)setting('extension_store_url'),'label'=>'Chrome Web Store listing (unpacked install is available)','optional'=>true],
        ...runtime_requirements(),
    ];
}
function check_gateway_plans(string $provider,?callable $request=null):array{
    if(!in_array($provider,['stripe','razorpay'],true))fail('Choose Stripe or Razorpay.');
    $request??='provider_request';$field=$provider==='stripe'?'stripe_price':'razorpay_plan';$out=[];
    foreach(sql('SELECT * FROM plans WHERE active=1 AND price_minor>0')->fetchAll()as $p){
        if(!$p[$field])continue;
        if(!preg_match('/^[a-zA-Z0-9_]+$/',$p[$field]))fail('Invalid gateway plan reference.');
        $r=$request($provider,'GET',($provider==='stripe'?'prices/':'plans/').$p[$field]);
        $valid=$provider==='stripe'?($r['active']??false)&&($r['recurring']['interval']??'')==='month'&&(int)($r['recurring']['interval_count']??0)===1&&(int)($r['unit_amount']??-1)===(int)$p['price_minor']&&strtoupper($r['currency']??'')===$p['currency']:($r['period']??'')==='monthly'&&(int)($r['interval']??0)===1&&(int)($r['item']['amount']??-1)===(int)$p['price_minor']&&strtoupper($r['item']['currency']??'')===$p['currency'];
        $out[]=['name'=>$p['name'],'matches'=>(bool)$valid];
    }
    if(!$out)fail('Configure a priced monthly plan and its gateway reference first.');return $out;
}
