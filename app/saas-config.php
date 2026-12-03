<?php
declare(strict_types=1);

/** Owner console configuration. Secret values are never returned by a read endpoint. */
function saas_configuration_keys(): array {
    return [
        'numbers'=>['usage_warning_percent'=>[0,99],'free_max_video_seconds'=>[1,21600],
            'free_max_video_dimension'=>[64,7680],'free_max_concurrent'=>[1,4],
            'abandoned_upload_hours'=>[1,8760],'unfinished_media_days'=>[0,3650],
            'temporary_file_hours'=>[1,8760],'backup_keep'=>[1,1000],'backup_days'=>[1,3650],
            'minimum_free_gb'=>[0,10000],'worker_threads'=>[1,16],'job_retry_limit'=>[1,5],
            'job_retry_delay'=>[5,3600],'free_videos'=>[0,100000000],'ip_free_videos'=>[0,100000000],
            'retained_videos'=>[1,1000],'retention_grace_days'=>[1,365],'retention_days'=>[0,3650],
            'storage_gb'=>[1,10000],'smtp_port'=>[1,65535]],
        'bools'=>['queue_paused','quality_checks','quality_retry','refund_revoke_full','enforce_ip',
            'delete_sources','allow_registration','require_verified_email','billing_stripe','billing_razorpay','force_https'],
        'texts'=>['public_url','support_email','extension_store_url','smtp_host','smtp_user','smtp_from',
            'mail_mode','business_name','business_address','smtp_provider','smtp_encryption','stripe_api_version','saas_theme'],
        'long'=>['refund_policy','additional_terms'],
        'secrets'=>['stripe_secret','stripe_webhook','razorpay_key','razorpay_secret','razorpay_webhook','smtp_password'],
    ];
}

function saas_safe_settings(): array {
    $keys=saas_configuration_keys();
    $allowed=array_merge(array_keys($keys['numbers']),$keys['bools'],$keys['texts'],$keys['long'],['watch_roots','paid_retention_unlimited','free_period']);
    $out=[];
    foreach($allowed as $key) $out[$key]=setting($key);
    foreach($keys['secrets'] as $key) $out[$key]=(string)setting($key,'')!=='';
    $out['smtp_provider']??='custom';
    $out['smtp_encryption']??=(int)($out['smtp_port']??587)===465?'ssl':'tls';
    $out['saas_theme']??='midnight';
    $out['stripe_api_version']??='';
    return $out;
}

function saas_validate_url(string $value): string {
    $local=preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::[0-9]+)?(?:/|$)~iD',$value);
    if (!filter_var($value,FILTER_VALIDATE_URL) || (!str_starts_with(strtolower($value),'https://') && !$local)
        || parse_url($value,PHP_URL_USER) || parse_url($value,PHP_URL_PASS)
        || parse_url($value,PHP_URL_QUERY) || parse_url($value,PHP_URL_FRAGMENT)) {
        fail('Enter the public HTTPS application URL ending at its public folder. HTTP is allowed only for localhost.');
    }
    return rtrim($value,'/');
}

function saas_save_settings(array $d): array {
    $owner=owner_only();require_password($d);
    $scope=(string)($d['scope']??'general');
    $scopes=[
        'email'=>['smtp_provider','smtp_encryption','mail_mode','smtp_host','smtp_port','smtp_user','smtp_password','smtp_from'],
        'payments'=>['billing_stripe','billing_razorpay','stripe_secret','stripe_webhook','stripe_api_version','razorpay_key','razorpay_secret','razorpay_webhook'],
        'appearance'=>['saas_theme'],
        'general'=>['public_url','support_email','extension_store_url','force_https','allow_registration','require_verified_email','business_name','business_address','refund_policy','additional_terms'],
    ];
    if(!isset($scopes[$scope]))fail('Choose a valid configuration section.');
    $values=$d['settings']??[];
    if(!is_array($values)||!$values)fail('Provide settings to save.');
    $keys=saas_configuration_keys();$validated=[];
    foreach($values as $key=>$value){
        if(!in_array($key,$scopes[$scope],true))fail('This setting does not belong to the selected configuration section.');
        if(in_array($key,$keys['bools'],true)){
            $parsed=filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
            if($parsed===null)fail('Use a true or false value for '.$key.'.');
            $validated[$key]=$parsed;continue;
        }
        if(isset($keys['numbers'][$key])){
            $number=filter_var($value,FILTER_VALIDATE_INT);
            if($number===false||$number<$keys['numbers'][$key][0]||$number>$keys['numbers'][$key][1])fail('Choose a valid value for '.$key.'.');
            $validated[$key]=$number;continue;
        }
        if(!is_string($value))fail('Enter text for '.$key.'.');
        if(in_array($key,$keys['secrets'],true)){
            if(strlen($value)>4096)fail('This credential is too long.');
            if($value==='')continue;
            if($key==='smtp_password'&&($values['smtp_provider']??setting('smtp_provider'))==='gmail')$value=preg_replace('/\s+/','',$value);
            if($value==='')continue;
            $validated[$key]=protect_secret($value);continue;
        }
        $value=trim($value);$limit=in_array($key,$keys['long'],true)?10000:500;
        if(strlen($value)>$limit||str_contains($value,"\0"))fail('The value for '.$key.' is too long or invalid.');
        if(in_array($key,['support_email','smtp_from'],true)&&$value!==''&&!filter_var($value,FILTER_VALIDATE_EMAIL))fail('Enter a valid email address.');
        if($key==='public_url')$value=saas_validate_url($value);
        if($key==='smtp_host'&&$value!==''&&!preg_match('/^(?=.{1,253}$)[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/D',$value))fail('Enter an SMTP hostname without a URL, port or credentials.');
        if(in_array($key,['smtp_user','smtp_from','smtp_host'],true)&&preg_match('/[\r\n]/',$value))fail('Email settings cannot contain line breaks.');
        if($key==='extension_store_url'&&$value!==''&&!str_starts_with($value,'https://chromewebstore.google.com/detail/'))fail('Use the Chrome Web Store listing URL.');
        foreach(['mail_mode'=>['disabled','log','smtp'],'smtp_provider'=>['custom','gmail'],'smtp_encryption'=>['tls','ssl'],'saas_theme'=>['paper','ivory','midnight']] as $name=>$choices){
            if($key===$name&&!in_array($value,$choices,true))fail('Choose a valid '.$name.'.');
        }
        if($key==='stripe_api_version'&&$value!==''&&!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}(?:\.[a-z]+)?$/D',$value))fail('Use the Stripe API version shown in your merchant dashboard, or leave it blank.');
        $validated[$key]=$value;
    }
    $clears=$d['clear_secrets']??[];
    if(!is_array($clears))fail('Credential reset choices must be a list.');
    foreach($clears as $key){
        if(!is_string($key)||!in_array($key,$keys['secrets'],true)||!in_array($key,$scopes[$scope],true))fail('Invalid credential reset selection.');
        if(isset($validated[$key]))fail('Choose either a replacement or removal for a credential.');
        $validated[$key]='';
    }
    $effective=static fn(string $key,mixed $fallback=null):mixed=>array_key_exists($key,$validated)?$validated[$key]:setting($key,$fallback);
    if($scope==='email'&&$effective('mail_mode','disabled')==='smtp'){
        if(!$effective('smtp_host')||!$effective('smtp_user')||!filter_var((string)$effective('smtp_from'),FILTER_VALIDATE_EMAIL)||!$effective('smtp_password'))fail('SMTP needs a hostname, username, sender address and saved app password.');
        if($effective('smtp_provider','custom')==='gmail'){
            $port=(int)$effective('smtp_port',587);$encryption=$effective('smtp_encryption',$port===465?'ssl':'tls');
            if(strtolower((string)$effective('smtp_host'))!=='smtp.gmail.com'||!filter_var((string)$effective('smtp_user'),FILTER_VALIDATE_EMAIL)
                ||!(($port===587&&$encryption==='tls')||($port===465&&$encryption==='ssl')))fail('Gmail uses smtp.gmail.com with your complete email address and either port 587 / STARTTLS or 465 / TLS.');
        }
    }
    if($scope==='general'&&$effective('force_https',false)&&!str_starts_with((string)$effective('public_url'),'https://'))fail('Save an HTTPS public URL before requiring HTTPS.');
    db()->beginTransaction();
    try{
        foreach($validated as $key=>$value)put_setting($key,$value);
        audit('owner.configuration_saved',['section'=>$scope,'fields'=>array_keys($validated)],(int)$owner['id']);
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    return ['ok'=>true,'settings'=>saas_safe_settings(),'theme'=>['default'=>setting('saas_theme','midnight')]];
}

function saas_runtime_state(): array {
    $paths=[];foreach(['ffmpeg','ffprobe','python','php']as $key)$paths[$key]=(string)(cfg($key)??'');
    return ['paths'=>$paths,'checks'=>runtime_requirements(),'overrides'=>setting('runtime_binaries',[]),
        'capacity'=>['cleanup_workers'=>(int)setting('cleanup_workers',2),'brand_workers'=>(int)setting('brand_workers',2),'encoder_threads'=>(int)setting('worker_threads',4)]];
}

function saas_runtime_save(array $d): array {
    $owner=owner_only();require_password($d);$paths=$d['paths']??[];
    if(!is_array($paths)||array_diff(array_keys($paths),['ffmpeg','ffprobe','python','php']))fail('Provide supported executable paths.');
    $current=setting('runtime_binaries',[]);if(!is_array($current))$current=[];
    foreach($paths as $key=>$value){
        if(!is_string($value)||strlen($value)>1000||preg_match('/[\x00-\x1f]/',$value))fail('Invalid executable path.');
        $value=trim($value);
        if($value===''){unset($current[$key]);continue;}
        if(!str_starts_with($value,'/')&&!preg_match('~^[a-zA-Z]:[\\\\/]~',$value))fail('Use an absolute path to the '.$key.' executable.');
        $real=realpath($value);
        if(!$real||!is_file($real)||(PHP_OS_FAMILY!=='Windows'&&(!function_exists('is_executable')||!is_executable($real))))fail('The '.$key.' path is not an accessible executable on this server.');
        $current[$key]=$real;
    }
    $capacity=$d['capacity']??[];$capacityValues=[];
    if(!is_array($capacity)||array_diff(array_keys($capacity),['cleanup_workers','brand_workers','encoder_threads']))fail('Provide supported processing capacity settings.');
    foreach($capacity as $key=>$value){
        $number=filter_var($value,FILTER_VALIDATE_INT);$maximum=$key==='encoder_threads'?16:8;
        if($number===false||$number<1||$number>$maximum)fail('Processing capacity must be between 1 and '.$maximum.'.');
        $capacityValues[$key==='encoder_threads'?'worker_threads':$key]=$number;
    }
    db()->beginTransaction();
    try{
        put_setting('runtime_binaries',$current);
        foreach($capacityValues as $key=>$value)put_setting($key,$value);
        audit('owner.runtime_paths_saved',['fields'=>array_keys($paths),'capacity_fields'=>array_keys($capacityValues)],(int)$owner['id']);
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    return ['ok'=>true,'message'=>'Executable paths saved. Restart the unified worker so its running processes use the new configuration.'];
}

function saas_send_test_email(array $d): array {
    $owner=owner_only();require_password($d);
    if(setting('mail_mode')!=='smtp')fail('Enable SMTP before sending a live delivery test.');
    if((int)sql("SELECT COUNT(*) FROM audit_log WHERE user_id=? AND event='email.test_sent' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)",[$owner['id']])->fetchColumn())fail('Wait one minute before sending another test.',429);
    $recipient=($d['destination']??'owner')==='sender'?(string)setting('smtp_from'):$owner['email'];
    if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))fail('Configure a valid sender email first.');
    account_mail($recipient,'Email delivery test','Your owner workspace sent this delivery test. Confirm that this message arrived in the inbox before relying on registration or password-reset emails.');
    put_setting('saas_email_last_test',['accepted_at'=>gmdate('Y-m-d H:i:s'),'recipient'=>$recipient]);
    audit('email.test_sent',['transport'=>'smtp'],(int)$owner['id']);
    return ['ok'=>true,'message'=>'The SMTP server accepted the test. Check '.$recipient.' to confirm inbox delivery.'];
}
