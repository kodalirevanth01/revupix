<?php
declare(strict_types=1);
/** Tenant SMTP profiles use the platform's existing AES-GCM secret storage.
 * No tenant-supplied SMTP server handles account verification, password resets,
 * support, billing, or ownership/security messages. */

function r02_mail_profile_key(int $orgId): string { return 'r02_org_mail_'.$orgId; }
function r02_mail_schema_ready(): bool {
    static $ready=null;
    return $ready ??= (bool)sql("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND COLUMN_NAME='mail_org_id'")->fetchColumn();
}
function r02_mail_organization(int $id): ?array {
    if($id<1)return null;
    return sql('SELECT id,name,owner_id,created_at FROM organizations WHERE id=?',[$id])->fetch()?:null;
}
function r02_org_mail_profile(int $id): array {
    $org=r02_mail_organization($id);
    if(!$org)return ['mode'=>'disabled'];
    $raw=setting(r02_mail_profile_key($id),null);
    if($raw===null)return ['mode'=>'inherit'];
    // An unreadable secret must not silently send with someone else's identity.
    $decoded=json_decode(secret(r02_mail_profile_key($id)),true);
    if(!is_array($decoded)||(int)($decoded['org_id']??0)!==$id||($decoded['org_created']??null)!==(string)$org['created_at'])return ['mode'=>'disabled','invalid'=>true];
    return $decoded;
}
function r02_mail_mode(?int $orgId=null): string {
    if(!$orgId)return (string)setting('mail_mode','disabled');
    $profile=r02_org_mail_profile($orgId);
    $mode=$profile['mode']??'disabled';
    return $mode==='inherit'?(string)setting('mail_mode','disabled'):($mode==='custom'?'smtp':'disabled');
}
function r02_mail_actor(int $uid,string $scope): array {
    $u=sql('SELECT * FROM users WHERE id=? AND active=1',[$uid])->fetch();
    if(!$u)fail('Account unavailable.',401);
    if($scope==='platform'){
        if($u['role']!=='admin'||empty($u['is_owner']))fail('Only the SaaS owner manages platform email.',403);
        return ['user'=>$u,'org'=>null];
    }
    if($scope!=='organization')fail('Choose platform or organization email.');
    $org=r02_mail_organization((int)($u['org_id']??0));
    if(!$org||((int)$org['owner_id']!==$uid&&($u['org_role']??'')!=='admin'))fail('Only this organization’s owner or administrator manages its email.',403);
    return ['user'=>$u,'org'=>$org];
}
function r02_mail_capabilities(int $uid): array {
    $u=sql('SELECT * FROM users WHERE id=? AND active=1',[$uid])->fetch();
    if(!$u)fail('Account unavailable.',401);
    $org=r02_mail_organization((int)($u['org_id']??0));
    return ['platform'=>$u['role']==='admin'&&!empty($u['is_owner']),
        'organization'=>(bool)($org&&((int)$org['owner_id']===$uid||($u['org_role']??'')==='admin')),
        'organization_name'=>$org['name']??null,'schema_ready'=>r02_mail_schema_ready()];
}
function r02_mail_state(int $uid,string $scope): array {
    $actor=r02_mail_actor($uid,$scope);
    if($scope==='platform'){
        $port=(int)setting('smtp_port',587);
        return ['mode'=>(string)setting('mail_mode','disabled'),'provider'=>(string)setting('smtp_provider','custom'),
            'host'=>(string)setting('smtp_host',''),'port'=>$port,'encryption'=>(string)setting('smtp_encryption',$port===465?'ssl':'tls'),
            'username'=>(string)setting('smtp_user',''),'from'=>(string)setting('smtp_from',''),'password_saved'=>secret('smtp_password')!=='',
            'name'=>'Platform','test_recipient'=>$actor['user']['email'],'effective_mode'=>r02_mail_mode()];
    }
    $org=$actor['org'];$p=r02_org_mail_profile((int)$org['id']);
    return ['mode'=>$p['mode']??'inherit','provider'=>$p['provider']??'gmail','host'=>$p['host']??'smtp.gmail.com','port'=>$p['port']??587,
        'encryption'=>$p['encryption']??'tls','username'=>$p['username']??'','from'=>$p['from']??'','password_saved'=>!empty($p['password']),
        'name'=>$org['name'],'test_recipient'=>$actor['user']['email'],'effective_mode'=>r02_mail_mode((int)$org['id']),
        'invalid'=>!empty($p['invalid'])];
}
/** Validate an SMTP submission endpoint. Tenants may use only globally routed
 * IPv4 endpoints on 465/587. Pin the DNS result at send time to prevent DNS rebinding. */
function r02_public_ipv4(string $ip): bool {
    return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)!==false
        && !preg_match('/^(?:0\.|22[4-9]\.|23[0-9]\.|24[0-9]\.|25[0-5]\.)/',$ip);
}
function r02_smtp_ip(string $host): string {
    $records=@dns_get_record($host,DNS_A);
    $ips=array_values(array_unique(array_column(is_array($records)?$records:[],'ip')));
    if(!$ips)fail('SMTP hostname has no public IPv4 address.',422);
    foreach($ips as $ip)if(!r02_public_ipv4($ip))fail('Private, reserved and loopback SMTP endpoints are not allowed.',422);
    return $ips[0];
}
function r02_smtp_validate(array $d,string $oldPassword='',bool $tenant=false): array {
    $provider=(string)($d['provider']??'custom');$host=strtolower(trim((string)($d['host']??'')));
    $port=filter_var($d['port']??587,FILTER_VALIDATE_INT);$encryption=(string)($d['encryption']??'tls');
    $username=trim((string)($d['username']??''));$from=trim((string)($d['from']??''));$password=(string)($d['password']??'');
    if(!in_array($provider,['gmail','custom'],true))fail('Choose Gmail or custom SMTP.');
    if($provider==='gmail'){
        $host='smtp.gmail.com';
        $password=preg_replace('/\s+/','',$password);
        if(!filter_var($username,FILTER_VALIDATE_EMAIL)||strcasecmp($from,$username)!==0)fail('Gmail requires the complete account email as both username and sender.');
    }
    if(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)||filter_var($host,FILTER_VALIDATE_IP))fail('Enter an SMTP DNS hostname, not an IP address or URL.');
    if(!in_array($port,[465,587],true)||($port===465?$encryption!=='ssl':$encryption!=='tls'))fail('Use port 587 with STARTTLS or 465 with implicit TLS.');
    if($username===''||strlen($username)>190||preg_match('/[\x00-\x1f\x7f]/',$username)||!filter_var($from,FILTER_VALIDATE_EMAIL)||strlen($from)>190)fail('Enter a valid SMTP username and sender address.');
    if($password==='')$password=$oldPassword;
    if($password===''||strlen($password)>1024||preg_match('/[\x00-\x1f\x7f]/',$password))fail('Enter a valid SMTP app password or SMTP credential.');
    if($tenant)r02_smtp_ip($host);
    return compact('provider','host','port','encryption','username','from','password');
}
/** A saved credential may only be reused for the same authenticated endpoint.
 * In particular, an organization admin cannot move an existing secret to a server they control. */
function r02_reusable_password(array $d,array $old,string $password): string {
    $provider=(string)($d['provider']??'custom');
    $host=$provider==='gmail'?'smtp.gmail.com':strtolower(trim((string)($d['host']??'')));
    return $provider===($old['provider']??'custom')&&$host===strtolower((string)($old['host']??''))
        &&(int)($d['port']??587)===(int)($old['port']??587)&&($d['encryption']??'tls')===($old['encryption']??'tls')
        &&trim((string)($d['username']??''))===($old['username']??'')?$password:'';
}
function r02_mail_save(int $uid,string $scope,array $d): array {
    $actor=r02_mail_actor($uid,$scope);require_password($d);
    if(!r02_mail_schema_ready())fail('Apply the R02 email database update first.',409);
    $mode=(string)($d['mode']??'');
    if($scope==='platform'){
        if(!in_array($mode,['disabled','log','smtp'],true))fail('Choose a platform email mode.');
        $old=r02_mail_state($uid,'platform');
        $p=$mode==='smtp'?r02_smtp_validate($d,r02_reusable_password($d,$old,secret('smtp_password'))):null;
        db()->beginTransaction();try{
            if($p){
                foreach(['smtp_provider'=>'provider','smtp_host'=>'host','smtp_port'=>'port','smtp_encryption'=>'encryption','smtp_user'=>'username','smtp_from'=>'from'] as $key=>$field)put_setting($key,$p[$field]);
                put_setting('smtp_password',protect_secret($p['password']));
            }
            put_setting('mail_mode',$mode);
            audit('r02.mail.platform_saved',['mode'=>$mode],$uid);db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }else{
        if(!in_array($mode,['inherit','custom','disabled'],true))fail('Choose an organization email mode.');
        $org=$actor['org'];$id=(int)$org['id'];$old=r02_org_mail_profile($id);
        $p=$mode==='custom'?r02_smtp_validate($d,r02_reusable_password($d,$old,(string)($old['password']??'')),true):[];
        db()->beginTransaction();try{
            // Serialize against changes to organization ownership/membership.
            $locked=sql('SELECT id,owner_id,created_at FROM organizations WHERE id=? FOR UPDATE',[$id])->fetch();
            $member=sql('SELECT * FROM users WHERE id=? AND active=1 FOR UPDATE',[$uid])->fetch();
            if(!$locked||!$member||(int)($member['org_id']??0)!==$id||((int)$locked['owner_id']!==$uid&&($member['org_role']??'')!=='admin'))fail('Organization access changed. Refresh and try again.',403);
            $p=['mode'=>$mode,'org_id'=>$id,'org_created'=>(string)$locked['created_at']]+$p;
            put_setting(r02_mail_profile_key($id),protect_secret(json_encode($p,JSON_THROW_ON_ERROR)));
            audit('r02.mail.organization_saved',['organization'=>$id,'mode'=>$mode],$uid);db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
    return ['ok'=>true,'profile'=>r02_mail_state($uid,$scope)];
}
function r02_org_smtp_send(array $p,string $to,string $subject,string $body,string $orgName): void {
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)||strlen($to)>190)fail('Invalid recipient email.');
    // Revalidate stored profile before every delivery, including DNS resolution.
    $p=r02_smtp_validate($p,'',false);$ip=r02_smtp_ip($p['host']);
    $subject=preg_replace('/[\x00-\x1f\x7f]+/u',' ',$orgName.' | '.$subject);
    $subject=mb_encode_mimeheader($subject,'UTF-8','B',"\r\n",9);
    $body.="\n\n".$orgName." | Revupix";
    $message='From: '.$p['from']."\r\nTo: ".$to."\r\nSubject: ".$subject."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($body),76,"\r\n");
    $offset=0;$length=strlen($message);
    $ch=curl_init(($p['encryption']==='ssl'?'smtps://':'smtp://').$p['host'].':'.$p['port']);
    if(!$ch)fail('Unable to initialize SMTP.',502);
    try{
        $options=[CURLOPT_UPLOAD=>true,CURLOPT_INFILESIZE=>$length,CURLOPT_READFUNCTION=>static function($ch,$stream,int $size)use($message,&$offset):string{$chunk=substr($message,$offset,$size);$offset+=strlen($chunk);return $chunk;},
            CURLOPT_MAIL_FROM=>$p['from'],CURLOPT_MAIL_RCPT=>[$to],CURLOPT_USERNAME=>$p['username'],CURLOPT_PASSWORD=>$p['password'],
            CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_RETURNTRANSFER=>true,CURLOPT_USE_SSL=>CURLUSESSL_ALL,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_RESOLVE=>[$p['host'].':'.$p['port'].':'.$ip],CURLOPT_PROTOCOLS=>CURLPROTO_SMTP|CURLPROTO_SMTPS];
        if(cfg('smtp_ca_file'))$options[CURLOPT_CAINFO]=cfg('smtp_ca_file');
        if(!curl_setopt_array($ch,$options))fail('Could not initialize secure SMTP.',502);
        $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if($ok===false||$offset!==$length||$status<200||$status>=300){error_log('Organization SMTP failed (transport '.curl_errno($ch).', response '.$status.').');fail('Email was not accepted by the organization SMTP server. Check the credentials and network.',502);}
    }finally{unset($ch);}
}
function r02_scoped_mail(string $to,string $subject,string $body,int $orgId): bool {
    $profile=r02_org_mail_profile($orgId);$mode=$profile['mode']??'disabled';
    if($mode==='inherit')return false; // Caller uses platform SMTP, without tenant credentials.
    if($mode!=='custom')fail('Organization email is disabled or needs configuration.',503);
    $org=r02_mail_organization($orgId);if(!$org)fail('Organization unavailable.',404);
    r02_org_smtp_send($profile,$to,$subject,$body,(string)$org['name']);return true;
}
function r02_mail_test(int $uid,string $scope,array $d): array {
    $actor=r02_mail_actor($uid,$scope);require_password($d);
    $orgId=$scope==='organization'?(int)$actor['org']['id']:null;
    if(r02_mail_mode($orgId)!=='smtp')fail('Save an enabled SMTP configuration before sending a live test.');
    $lock='r02-mail-test:'.($orgId?'org-'.$orgId:'platform');
    if(!(int)sql('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn())fail('A test is already running.',429);
    try{
        if((int)sql("SELECT COUNT(*) FROM audit_log WHERE event='r02.mail.test_attempt' AND user_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)",[$uid])->fetchColumn())fail('Wait one minute before another test.',429);
        audit('r02.mail.test_attempt',['scope'=>$scope,'organization'=>$orgId],$uid);
        account_mail((string)$actor['user']['email'],'Email delivery test','Revupix accepted a request to test your saved SMTP configuration. Confirm receipt of this message.',$orgId);
        audit('r02.mail.test_accepted',['scope'=>$scope,'organization'=>$orgId],$uid);
        return ['ok'=>true,'message'=>'The SMTP server accepted the test. Check your own inbox and spam folder to confirm delivery.'];
    }finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function r02_notification_org(array $user,string $kind): ?int {
    // A message's tenant is fixed when created; never resolve a different tenant at delivery.
    $org=(int)($user['org_id']??0);
    return $org>0&&in_array($kind,['batch','brand','storage','usage','workflow'],true)?$org:null;
}
