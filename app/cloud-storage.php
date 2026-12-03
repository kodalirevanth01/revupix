<?php
declare(strict_types=1);
require_once __DIR__.'/schema-indexes.php';

/**
 * Owner-managed private AWS S3 / Google Cloud Storage mirrors.
 * This file deliberately does not bootstrap either application. It can run from
 * the main application or the embedded editor without sharing its rewritten SQL.
 * HTTP callers must apply their ordinary authentication, CSRF and password gates.
 */
function cloud_storage_root(): string { return dirname(__DIR__); }
function cloud_storage_db(): PDO {
    if (function_exists('sql')) return db();
    static $connection;
    if (!$connection) {
        $connection=new PDO(cfg('dsn'),cfg('db_user'),cfg('db_password'),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
        $connection->exec("SET time_zone='+00:00'");
    }
    return $connection;
}
function cloud_storage_sql(string $query,array $params=[]): PDOStatement {
    $statement=cloud_storage_db()->prepare($query);$statement->execute($params);return $statement;
}
function cloud_storage_setting(string $name,mixed $fallback=null): mixed {
    $value=cloud_storage_sql('SELECT value_json FROM settings WHERE name=?',[$name])->fetchColumn();
    return $value===false?$fallback:json_decode($value,true);
}
function cloud_storage_put_setting(string $name,mixed $value): void {
    cloud_storage_sql('INSERT INTO settings(name,value_json) VALUES(?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)',[$name,json_encode($value,JSON_THROW_ON_ERROR)]);
}
function cloud_storage_ready(bool $refresh=false): bool {
    static $cached=null,$checkedAt=0;
    if (!$refresh && $cached!==null && time()-$checkedAt<10) return $cached;
    $checkedAt=time();$cached=false;
    try {
        if ((int)cloud_storage_setting('cloud_storage_schema_version',0)!==1) return false;
        $required=[
            'cloud_storage_profiles'=>['id','provider','name','bucket','region','prefix','credentials_enc','enabled','verified_at','last_test_error','created_by','created_at','updated_at'],
            'cloud_storage_objects'=>['id','profile_id','user_id','engine','resource_id','variant','source_version','object_key','bytes','sha256','remote_version','mime','status','attempts','available_at','last_error','lifecycle_checked_at','synced_at','created_at','updated_at'],
        ];
        $present=[];
        foreach (cloud_storage_sql("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cloud_storage_profiles','cloud_storage_objects')")->fetchAll() as $column) $present[$column['TABLE_NAME']][]=$column['COLUMN_NAME'];
        foreach ($required as $table=>$columns) if (array_diff($columns,$present[$table]??[])) return false;
        $expected=[
            'cloud_storage_profiles.PRIMARY'=>['id'],
            'cloud_storage_objects.PRIMARY'=>['id'],
            'cloud_storage_objects.cloud_source_version'=>['profile_id','user_id','engine','resource_id','variant','source_version'],
            'cloud_storage_objects.cloud_remote_key'=>['profile_id','object_key'],
            'cloud_storage_objects.cloud_queue'=>['status','available_at','id'],
            'cloud_storage_objects.cloud_account'=>['user_id','engine','resource_id','variant'],
            'cloud_storage_objects.cloud_lifecycle'=>['lifecycle_checked_at','id'],
        ];
        $indexes=[];$unique=[];
        foreach (cloud_storage_sql("SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cloud_storage_profiles','cloud_storage_objects') ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll() as $index) {
            $key=$index['TABLE_NAME'].'.'.$index['INDEX_NAME'];$indexes[$key][]=$index['COLUMN_NAME'];$unique[$key]=(int)$index['NON_UNIQUE']===0;
        }
        foreach ($expected as $name=>$columns) if (($indexes[$name]??[])!==$columns) return false;
        foreach (['cloud_storage_profiles.PRIMARY','cloud_storage_objects.PRIMARY','cloud_storage_objects.cloud_source_version','cloud_storage_objects.cloud_remote_key'] as $name) if (empty($unique[$name])) return false;
        if (!schema_stage_indexes_ready(cloud_storage_db(),'cloud')) return false;
        return $cached=true;
    } catch (Throwable $e) { return false; }
}
function cloud_storage_require_schema(): void {
    if (!cloud_storage_ready()) fail('Apply the cloud storage database update first.',409);
}
/** The backup/restore service acquires this same lock before changing metadata. */
function cloud_storage_lock_name(): string {
    return 'revupix_cloud_'.substr(hash('sha256',(string)cloud_storage_sql('SELECT DATABASE()')->fetchColumn()),0,40);
}
function cloud_storage_coordinated(callable $operation,int $wait=0): mixed {
    static $depth=0;
    if ($depth>0) return $operation();
    if (is_file(cloud_storage_root().'/storage/maintenance')) fail('Cloud storage is paused for maintenance.',503);
    $lock=cloud_storage_lock_name();
    if (!(int)cloud_storage_sql('SELECT GET_LOCK(?,?)',[$lock,max(0,min(15,$wait))])->fetchColumn()) fail('A cloud transfer or backup is in progress. Try again shortly.',409);
    $depth++;
    try {
        if (is_file(cloud_storage_root().'/storage/maintenance')) fail('Cloud storage is paused for maintenance.',503);
        return $operation();
    } finally { $depth--;cloud_storage_sql('SELECT RELEASE_LOCK(?)',[$lock]); }
}
function cloud_storage_owner(?array $user=null): array {
    $user??=function_exists('user')?user():null;
    $owner=$user?cloud_storage_sql("SELECT id,name,email FROM users WHERE id=? AND active=1 AND role='admin' AND is_owner=1",[(int)$user['id']])->fetch():false;
    if (!$owner) fail('Only the SaaS owner can configure cloud storage.',403);
    return $owner;
}
function cloud_storage_main_user_id(int $brandUserId): int {
    return (int)cloud_storage_sql('SELECT user_id FROM suite_accounts WHERE brand_user_id=?',[$brandUserId])->fetchColumn();
}
function cloud_storage_key(): string {
    $hex=trim((string)file_get_contents(cloud_storage_root().'/config/app.key'));
    if (!preg_match('/^[a-f0-9]{64}$/iD',$hex)) throw new RuntimeException('Application encryption key is unavailable.');
    return hex2bin($hex);
}
function cloud_storage_encrypt(array $credentials): string {
    $iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt(json_encode($credentials,JSON_THROW_ON_ERROR),'aes-256-gcm',cloud_storage_key(),OPENSSL_RAW_DATA,$iv,$tag);
    if ($cipher===false) throw new RuntimeException('Cloud credential encryption failed.');
    return base64_encode($iv.$tag.$cipher);
}
function cloud_storage_credentials(array $profile): array {
    $bytes=base64_decode((string)$profile['credentials_enc'],true);
    if ($bytes===false || strlen($bytes)<29) throw new RuntimeException('Cloud credentials are unavailable.');
    $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',cloud_storage_key(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16));
    $credentials=$plain===false?null:json_decode($plain,true);
    if (!is_array($credentials)) throw new RuntimeException('Cloud credentials cannot be decrypted with this application key.');
    return $credentials;
}
function cloud_storage_location(array $data): array {
    $provider=(string)($data['provider']??'');$bucket=trim((string)($data['bucket']??''));
    if (!in_array($provider,['s3','gcs'],true)) fail('Choose AWS S3 or Google Cloud Storage.');
    // General-purpose buckets only. Reject URLs, ports, IPs, path separators and
    // credential-bearing hostnames before deriving the fixed service endpoint.
    if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D',$bucket) || str_contains($bucket,'..') || filter_var($bucket,FILTER_VALIDATE_IP)) fail('Use a bucket name of 3–63 lowercase letters, digits, dots or hyphens.');
    $region=$provider==='s3'?trim((string)($data['region']??'us-east-1')):'';
    if ($provider==='s3' && !preg_match('/^[a-z]{2}(?:-[a-z]+){1,3}-[1-9][0-9]?$/D',$region)) fail('Enter the bucket’s AWS region, for example ap-south-1.');
    $prefix=trim((string)($data['prefix']??'revupix'),'/');
    if ($prefix==='' || strlen($prefix)>120 || !preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D',$prefix)) fail('Use a storage prefix containing letters, digits, hyphens, underscores and single slashes.');
    return ['provider'=>$provider,'bucket'=>$bucket,'region'=>$region,'prefix'=>$prefix];
}
function cloud_storage_validate_credentials(string $provider,array $data,array $previous=[]): array {
    if ($provider==='s3') {
        $id=trim((string)($data['aws_access_key_id']??''));$secret=(string)($data['aws_secret_access_key']??'');
        $token=trim((string)($data['aws_session_token']??''));
        $id=$id!==''?$id:(string)($previous['access_key_id']??'');
        $secret=$secret!==''?$secret:(string)($previous['secret_access_key']??'');
        // Supplying a new keypair clears an old temporary-session token. A caller
        // may explicitly clear it when rotating temporary to long-lived keys.
        if ($token==='' && empty($data['clear_session_token']) && empty($data['aws_access_key_id']) && empty($data['aws_secret_access_key'])) $token=(string)($previous['session_token']??'');
        if (!preg_match('/^[A-Z0-9]{16,128}$/D',$id) || !preg_match('/^[\x21-\x7e]{16,256}$/D',$secret) || strlen($token)>8192 || preg_match('/[\r\n\x00]/',$token)) fail('Enter a valid AWS access key and secret; temporary credentials also need their session token.');
        return ['access_key_id'=>$id,'secret_access_key'=>$secret,'session_token'=>$token];
    }
    $raw=$data['gcs_service_account_json']??'';
    if ($raw==='' && $previous) return $previous;
    if (!is_string($raw) || strlen($raw)>32768) fail('Paste a service-account JSON key smaller than 32 KB.');
    $account=json_decode($raw,true);
    if (!is_array($account) || ($account['type']??'')!=='service_account' || !filter_var($account['client_email']??'',FILTER_VALIDATE_EMAIL) || !str_ends_with((string)$account['client_email'],'.gserviceaccount.com')) fail('Use a Google Cloud service-account JSON key.');
    $key=(string)($account['private_key']??'');
    if (strlen($key)>16384 || !function_exists('openssl_pkey_get_private')) fail('A valid RSA private key and the PHP OpenSSL extension are required.');
    $private=openssl_pkey_get_private($key);$details=$private?openssl_pkey_get_details($private):false;
    if (!$details || $details['type']!==OPENSSL_KEYTYPE_RSA || $details['bits']<2048) fail('The service-account key must contain a valid RSA private key of at least 2048 bits.');
    $keyId=(string)($account['private_key_id']??'');
    if ($keyId!=='' && !preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$keyId)) fail('The service-account key identifier is invalid.');
    // Ignore token_uri, auth_uri and every other URL supplied in the JSON.
    return ['client_email'=>$account['client_email'],'private_key'=>$key,'private_key_id'=>$keyId];
}
function cloud_storage_profile(int $id): array {
    $profile=cloud_storage_sql('SELECT * FROM cloud_storage_profiles WHERE id=?',[$id])->fetch();
    if (!$profile) fail('Cloud storage profile not found.',404);
    return $profile;
}
function cloud_storage_public_profile(array $profile): array {
    $result=[];foreach (['id','provider','name','bucket','region','prefix','verified_at','last_test_error','created_at','updated_at'] as $key) $result[$key]=$profile[$key]??null;
    $result['id']=(int)$profile['id'];$result['enabled']=(bool)$profile['enabled'];
    $result['credentials_set']=!empty($profile['credentials_enc']);return $result;
}
function cloud_storage_query_string(array $parameters): string {
    $encoded=[];foreach ($parameters as $key=>$value) $encoded[rawurlencode((string)$key)]=rawurlencode((string)$value);
    ksort($encoded,SORT_STRING);$parts=[];
    foreach ($encoded as $key=>$value) $parts[]=$key.'='.$value;
    return implode('&',$parts);
}
function cloud_storage_sigv4(string $method,string $host,string $uri,array $query,array $headers,string $payloadHash,array $credentials,string $region,?int $timestamp=null): array {
    $timestamp??=time();$date=gmdate('Ymd',$timestamp);$stamp=gmdate('Ymd\THis\Z',$timestamp);
    $headers['host']=$host;$headers['x-amz-date']=$stamp;$headers['x-amz-content-sha256']=$payloadHash;
    if (!empty($credentials['session_token'])) $headers['x-amz-security-token']=$credentials['session_token'];
    $canonical=[];
    foreach ($headers as $name=>$value) {
        if (!preg_match('/^[a-z0-9-]+$/iD',(string)$name) || preg_match('/[\r\n\x00]/',(string)$value)) throw new RuntimeException('Invalid signed request header.');
        $canonical[strtolower((string)$name)]=preg_replace('/[ \t]+/',' ',trim((string)$value));
    }
    ksort($canonical,SORT_STRING);$signed=implode(';',array_keys($canonical));$lines='';
    foreach ($canonical as $name=>$value) $lines.=$name.':'.$value."\n";
    $request=strtoupper($method)."\n".$uri."\n".cloud_storage_query_string($query)."\n".$lines."\n".$signed."\n".$payloadHash;
    $scope=$date.'/'.$region.'/s3/aws4_request';
    $toSign="AWS4-HMAC-SHA256\n".$stamp."\n".$scope."\n".hash('sha256',$request);
    $key=hash_hmac('sha256',$date,'AWS4'.$credentials['secret_access_key'],true);
    foreach ([$region,'s3','aws4_request'] as $part) $key=hash_hmac('sha256',$part,$key,true);
    $signature=hash_hmac('sha256',$toSign,$key);
    $wire=[];foreach ($canonical as $name=>$value) $wire[]=$name.': '.$value;
    $wire[]='Authorization: AWS4-HMAC-SHA256 Credential='.$credentials['access_key_id'].'/'.$scope.', SignedHeaders='.$signed.', Signature='.$signature;
    return ['headers'=>$wire,'signature'=>$signature,'canonical_request'=>$request,'string_to_sign'=>$toSign];
}
function cloud_storage_base64url(string $bytes): string { return rtrim(strtr(base64_encode($bytes),'+/','-_'),'='); }
function cloud_storage_gcs_assertion(array $credentials,?int $timestamp=null): string {
    $timestamp??=time();$head=['alg'=>'RS256','typ'=>'JWT'];
    if (!empty($credentials['private_key_id'])) $head['kid']=$credentials['private_key_id'];
    $claims=['iss'=>$credentials['client_email'],'scope'=>'https://www.googleapis.com/auth/devstorage.read_write','aud'=>'https://oauth2.googleapis.com/token','iat'=>$timestamp-30,'exp'=>$timestamp+3570];
    $base=cloud_storage_base64url(json_encode($head,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)).'.'.cloud_storage_base64url(json_encode($claims,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    $signature='';
    if (!openssl_sign($base,$signature,$credentials['private_key'],OPENSSL_ALGO_SHA256)) throw new RuntimeException('Google Cloud request signing failed.');
    return $base.'.'.cloud_storage_base64url($signature);
}
function cloud_storage_endpoint_allowed(string $url): bool {
    $parts=parse_url($url);
    return is_array($parts) && ($parts['scheme']??'')==='https' && !isset($parts['user']) && !isset($parts['pass'])
        && !isset($parts['fragment']) && !isset($parts['port'])
        && (bool)preg_match('/^(?:storage\.googleapis\.com|oauth2\.googleapis\.com|s3\.[a-z]{2}(?:-[a-z]+){1,3}-[1-9][0-9]?\.amazonaws\.com(?:\.cn)?)$/D',(string)($parts['host']??''));
}
/** Streaming bodies; bounded metadata responses; no redirects or ambient proxy. */
function cloud_storage_http(string $method,string $url,array $headers=[],?string $upload=null,?string $download=null,?string $body=null,int $downloadLimit=0): array {
    if (!cloud_storage_endpoint_allowed($url)) throw new RuntimeException('Cloud endpoint is not allowed.');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for cloud storage.');
    $host=(string)parse_url($url,PHP_URL_HOST);
    $addresses=gethostbynamel($host)?:[];
    if (!$addresses && function_exists('dns_get_record')) $addresses=array_column(dns_get_record($host,DNS_AAAA)?:[],'ipv6');
    if (!$addresses) throw new RuntimeException('The cloud service hostname could not be resolved.');
    foreach ($addresses as $address) if (!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('The cloud service resolved to a non-public address.');
    $ip=str_contains($addresses[0],':')?'['.$addresses[0].']':$addresses[0];
    $curl=curl_init($url);$reader=null;$writer=null;$response='';$received=0;$responseHeaders=[];$lastHeartbeat=0;
    try {
        if ($upload!==null) { $reader=fopen($upload,'rb');if (!$reader) throw new RuntimeException('The local source could not be opened.'); }
        if ($download!==null) { $writer=fopen($download,'xb');if (!$writer) throw new RuntimeException('The local download cache could not be created.');@chmod($download,0600); }
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>15,
            CURLOPT_TIMEOUT=>($upload!==null || $download!==null)?1800:60,CURLOPT_LOW_SPEED_LIMIT=>1024,CURLOPT_LOW_SPEED_TIME=>90,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_HTTPHEADER=>[...$headers,'Expect:'],
            CURLOPT_NOPROGRESS=>false,
            CURLOPT_XFERINFOFUNCTION=>static function($handle,$downloadTotal,$downloaded,$uploadTotal,$uploaded)use(&$lastHeartbeat):int {
                if (PHP_SAPI==='cli' && time()-$lastHeartbeat>=15) {
                    $lastHeartbeat=time();
                    try { cloud_storage_put_setting('cloud_storage_worker_heartbeat',$lastHeartbeat); }
                    catch (Throwable $error) { return 1; }
                }
                return 0;
            },
            CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$responseHeaders):int {
                if (str_starts_with($line,'HTTP/')) $responseHeaders=[];
                elseif (str_contains($line,':')) { [$name,$value]=explode(':',$line,2);$responseHeaders[strtolower(trim($name))]=trim($value); }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response,&$received,$writer,$downloadLimit):int {
                $length=strlen($chunk);$received+=$length;
                if ($writer) { if ($downloadLimit<1 || $received>$downloadLimit) return 0;$written=fwrite($writer,$chunk);return $written===false?0:$written; }
                if ($received>2097152) return 0;$response.=$chunk;return $length;
            },
        ]);
        if ($reader) curl_setopt_array($curl,[CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$reader,CURLOPT_INFILESIZE=>filesize($upload),CURLOPT_CUSTOMREQUEST=>$method]);
        elseif ($body!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,$body);
        if ($method==='HEAD') curl_setopt($curl,CURLOPT_NOBODY,true);
        $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$errno=curl_errno($curl);
        if ($ok===false) throw new RuntimeException('Cloud transfer failed (transport '.$errno.'). Check connectivity, free disk space and transfer limits.');
        return ['status'=>$status,'headers'=>$responseHeaders,'body'=>$response,'bytes'=>$received];
    } finally {
        if (is_resource($reader)) fclose($reader);if (is_resource($writer)) fclose($writer);curl_close($curl);
    }
}
function cloud_storage_response(array $response,array $allowed=[200]): array {
    if (!in_array((int)$response['status'],$allowed,true)) {
        $hint=match((int)$response['status']) { 301,307,308=>'Check the configured bucket region.',401,403=>'Check credentials and bucket permissions.',404=>'Check that the bucket or object exists.',409,412=>'The remote object or bucket policy changed.',429=>'The cloud provider rate limited this request.',default=>'Check provider availability and configuration.' };
        throw new RuntimeException('Cloud service returned HTTP '.(int)$response['status'].'. '.$hint);
    }
    return $response;
}
function cloud_storage_gcs_token(array $profile): string {
    static $tokens=[];$cache=hash('sha256',$profile['credentials_enc']);
    if (isset($tokens[$cache]) && $tokens[$cache]['expires']>time()+90) return $tokens[$cache]['token'];
    $assertion=cloud_storage_gcs_assertion(cloud_storage_credentials($profile));
    $body=http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$assertion],'','&',PHP_QUERY_RFC3986);
    $response=cloud_storage_response(cloud_storage_http('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],null,null,$body));
    $data=json_decode($response['body'],true);$token=(string)($data['access_token']??'');
    if ($token==='' || strlen($token)>16384 || preg_match('/[\r\n\x00]/',$token) || strtolower((string)($data['token_type']??''))!=='bearer') throw new RuntimeException('Google Cloud did not return a usable access token.');
    $tokens[$cache]=['token'=>$token,'expires'=>time()+max(60,min(3600,(int)($data['expires_in']??0)))];return $token;
}
function cloud_storage_s3_request(array $profile,string $method,string $key='',array $query=[],array $headers=[],?string $upload=null,?string $download=null,int $limit=0): array {
    $location=cloud_storage_location($profile);$host='s3.'.$location['region'].(str_starts_with($location['region'],'cn-')?'.amazonaws.com.cn':'.amazonaws.com');
    $uri='/'.rawurlencode($location['bucket']).($key!==''?'/'.implode('/',array_map('rawurlencode',explode('/',$key))):'');
    $hash=$upload!==null?hash_file('sha256',$upload):hash('sha256','');
    if ($hash===false) throw new RuntimeException('The local source could not be hashed.');
    $signed=cloud_storage_sigv4($method,$host,$uri,$query,$headers,$hash,cloud_storage_credentials($profile),$location['region']);
    $url='https://'.$host.$uri.($query?'?'.cloud_storage_query_string($query):'');
    return cloud_storage_http($method,$url,$signed['headers'],$upload,$download,null,$limit);
}
function cloud_storage_gcs_request(array $profile,string $method,string $path,array $query=[],array $headers=[],?string $upload=null,?string $download=null,int $limit=0): array {
    $url='https://storage.googleapis.com'.$path.($query?'?'.cloud_storage_query_string($query):'');
    return cloud_storage_http($method,$url,['Authorization: Bearer '.cloud_storage_gcs_token($profile),...$headers],$upload,$download,null,$limit);
}
function cloud_storage_assert_private(array $profile,bool $force=false): void {
    if (!$force && !empty($profile['verified_at']) && strtotime($profile['verified_at'].' UTC')>time()-300) return;
    try {
        if ($profile['provider']==='s3') {
            $response=cloud_storage_response(cloud_storage_s3_request($profile,'GET','',['publicAccessBlock'=>'']));
            foreach (['BlockPublicAcls','IgnorePublicAcls','BlockPublicPolicy','RestrictPublicBuckets'] as $flag) {
                if (!preg_match('~<(?:[A-Za-z0-9_]+:)?'.$flag.'>\s*true\s*</(?:[A-Za-z0-9_]+:)?'.$flag.'>~i',$response['body'])) throw new RuntimeException('Enable all four Block Public Access settings on this S3 bucket.');
            }
            $policy=cloud_storage_s3_request($profile,'GET','',['policyStatus'=>'']);
            if ($policy['status']===404 && preg_match('~<Code>NoSuchBucketPolicy</Code>~',$policy['body'])) { /* No public bucket policy. */ }
            else {
                cloud_storage_response($policy);
                if (!preg_match('~<(?:[A-Za-z0-9_]+:)?IsPublic>\s*false\s*</(?:[A-Za-z0-9_]+:)?IsPublic>~i',$policy['body'])) throw new RuntimeException('Remove the public policy from this S3 bucket before enabling cloud storage.');
            }
        } else {
            $response=cloud_storage_response(cloud_storage_gcs_request($profile,'GET','/storage/v1/b/'.rawurlencode($profile['bucket']),['fields'=>'iamConfiguration']));
            $settings=json_decode($response['body'],true)['iamConfiguration']??[];
            if (empty($settings['uniformBucketLevelAccess']['enabled']) || ($settings['publicAccessPrevention']??'')!=='enforced') throw new RuntimeException('Enable uniform bucket-level access and explicitly enforce public access prevention on this Google Cloud bucket.');
        }
        cloud_storage_sql('UPDATE cloud_storage_profiles SET verified_at=UTC_TIMESTAMP(),last_test_error=NULL WHERE id=?',[$profile['id']]);
    } catch (Throwable $error) {
        cloud_storage_sql('UPDATE cloud_storage_profiles SET verified_at=NULL,last_test_error=? WHERE id=?',[cloud_storage_safe_error($error),$profile['id']]);throw $error;
    }
}
function cloud_storage_safe_error(Throwable $error): string {
    // Exceptions in this library never embed provider response bodies, keys,
    // signed headers, JWTs or local file paths.
    return substr(preg_replace('/[\x00-\x1f\x7f]/',' ', $error->getMessage()),0,500);
}
function cloud_storage_remote_stat(array $profile,string $key,?string $version=null): array {
    if ($profile['provider']==='s3') {
        $query=$version!==null&&$version!==''?['versionId'=>$version]:[];
        $response=cloud_storage_s3_request($profile,'HEAD',$key,$query);
        if ($response['status']===404) return ['missing'=>true,'bytes'=>-1,'sha256'=>'','version'=>null];
        cloud_storage_response($response);
        return ['bytes'=>(int)($response['headers']['content-length']??-1),'sha256'=>(string)($response['headers']['x-amz-meta-revupix-sha256']??''),'version'=>$response['headers']['x-amz-version-id']??null];
    }
    $query=['fields'=>'size,md5Hash,generation'];if ($version!==null && $version!=='') $query['generation']=$version;
    $response=cloud_storage_gcs_request($profile,'GET','/storage/v1/b/'.rawurlencode($profile['bucket']).'/o/'.rawurlencode($key),$query);
    if ($response['status']===404) return ['missing'=>true,'bytes'=>-1,'md5'=>'','version'=>null];
    cloud_storage_response($response);
    $data=json_decode($response['body'],true);
    return ['bytes'=>(int)($data['size']??-1),'md5'=>(string)($data['md5Hash']??''),'version'=>(string)($data['generation']??'')];
}
function cloud_storage_remote_upload(array $profile,string $key,string $path,string $mime,string $sha256): array {
    $bytes=filesize($path);if ($bytes===false || $bytes<1 || $bytes>5368709120) throw new RuntimeException('Cloud transfers support files from 1 byte through 5 GiB.');
    if (!preg_match('~^[a-zA-Z0-9.+_-]+/[a-zA-Z0-9.+_-]+$~D',$mime)) $mime='application/octet-stream';
    if ($profile['provider']==='s3') {
        $response=cloud_storage_s3_request($profile,'PUT',$key,[],['content-type'=>$mime,'content-length'=>(string)$bytes,'if-none-match'=>'*','x-amz-checksum-sha256'=>base64_encode(hex2bin($sha256)),'x-amz-meta-revupix-sha256'=>$sha256],$path);
        // A network retry of an immutable key must not create another version.
        cloud_storage_response($response,[200,201,412]);
        $remote=cloud_storage_remote_stat($profile,$key);
        if ($remote['bytes']!==$bytes || !hash_equals($sha256,$remote['sha256'])) throw new RuntimeException('The S3 object did not match the local file checksum and size.');
    } else {
        $md5=base64_encode(hash_file('md5',$path,true));
        $response=cloud_storage_gcs_request($profile,'POST','/upload/storage/v1/b/'.rawurlencode($profile['bucket']).'/o',['uploadType'=>'media','name'=>$key,'ifGenerationMatch'=>'0'],['Content-Type: '.$mime,'Content-Length: '.$bytes,'X-Goog-Hash: md5='.$md5],$path);
        cloud_storage_response($response,[200,201,412]);
        $remote=cloud_storage_remote_stat($profile,$key);
        if ($remote['bytes']!==$bytes || !hash_equals($md5,$remote['md5'])) throw new RuntimeException('The Google Cloud object did not match the local file checksum and size.');
    }
    return $remote;
}
function cloud_storage_remote_download(array $profile,string $key,string $temporary,int $bytes,?string $version=null): void {
    $query=$version!==null&&$version!==''?[($profile['provider']==='s3'?'versionId':'generation')=>$version]:[];
    if ($profile['provider']==='s3') $response=cloud_storage_s3_request($profile,'GET',$key,$query,[],null,$temporary,$bytes);
    else $response=cloud_storage_gcs_request($profile,'GET','/storage/v1/b/'.rawurlencode($profile['bucket']).'/o/'.rawurlencode($key),['alt'=>'media']+$query,[],null,$temporary,$bytes);
    cloud_storage_response($response);
}
function cloud_storage_remote_delete(array $profile,string $key,?string $version=null): void {
    if ($version===null || $version==='') {
        $metadata=cloud_storage_remote_stat($profile,$key);
        if (!empty($metadata['missing'])) return;
        $version=$metadata['version']??null;
    }
    $query=$version!==null&&$version!==''?[($profile['provider']==='s3'?'versionId':'generation')=>$version]:[];
    $response=$profile['provider']==='s3'?cloud_storage_s3_request($profile,'DELETE',$key,$query):cloud_storage_gcs_request($profile,'DELETE','/storage/v1/b/'.rawurlencode($profile['bucket']).'/o/'.rawurlencode($key),$query);
    cloud_storage_response($response,[200,204,404]);
}

function cloud_storage_cache_path(string $relative,bool $brand=false): string {
    if (!preg_match('~^(uploads|outputs|exports)/[A-Za-z0-9_.-]+$~D',$relative)) throw new RuntimeException('Invalid media cache path.');
    $base=cloud_storage_root().($brand?'/modules/brand/storage':'/storage');$path=$base.'/'.$relative;
    $realBase=realpath($base);$parent=realpath(dirname($path));
    if (!$realBase || !$parent || !str_starts_with($parent.DIRECTORY_SEPARATOR,$realBase.DIRECTORY_SEPARATOR) || is_link($path)) throw new RuntimeException('The media cache directory is unavailable or unsafe.');
    return $path;
}
/** Return only the owning account's currently usable source/output. */
function cloud_storage_source(int $uid,string $engine,int $id,string $variant,bool $allowInactive=false): ?array {
    if ($uid<1 || $id<1 || !in_array($engine,['cleanup','brand'],true) || !in_array($variant,['source','output'],true)) return null;
    $account=cloud_storage_sql('SELECT active FROM users WHERE id=?',[$uid])->fetch();
    if (!$account || (!$allowInactive && !$account['active'])) return null;
    if ($engine==='cleanup') {
        $row=cloud_storage_sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.id=? AND b.user_id=?',[$id,$uid])->fetch();
        if (!$row || !empty($row['expired_at']) || $row['status']==='uploading' || !preg_match('/^[a-f0-9]{32}$/D',$row['token'])) return null;
        if ($variant==='output' && ($row['status']!=='done' || (int)$row['output_bytes']<1)) return null;
        $ext=$row['kind']==='video'?'mp4':'png';$mime=$variant==='source'?(string)$row['mime']:($ext==='mp4'?'video/mp4':'image/png');
        $bytes=(int)($variant==='source'?($row['source_bytes']??$row['expected_bytes']):$row['output_bytes']);
        $path=cloud_storage_cache_path(($variant==='source'?'uploads/':'outputs/').$row['token'].($variant==='source'?'.media':'.'.$ext));
        $identity=[$row['token'],$variant,$bytes,$variant==='output'?($row['completed_at']??''):null,$variant==='output'?($row['options_json']??''):null];
        $name=$variant==='output'?pathinfo($row['name'],PATHINFO_FILENAME).'_finished.'.$ext:$row['name'];
    } else {
        $table=$variant==='source'?'brand_assets':'brand_jobs';
        $row=cloud_storage_sql("SELECT r.* FROM $table r JOIN suite_accounts a ON a.brand_user_id=r.user_id WHERE r.id=? AND a.user_id=?",[$id,$uid])->fetch();
        if (!$row || !empty($row['trashed_at'])) return null;
        if ($variant==='output' && ($row['status']!=='completed' || empty($row['output_path']) || (int)$row['output_bytes']<1)) return null;
        $relative=(string)($variant==='source'?$row['path']:$row['output_path']);$path=cloud_storage_cache_path($relative,true);
        $bytes=(int)($variant==='source'?$row['bytes']:$row['output_bytes']);
        $extension=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
        $mime=$variant==='source'?$row['mime']:(['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webm'=>'video/webm','mkv'=>'video/x-matroska','mp4'=>'video/mp4'][$extension]??'application/octet-stream');
        $identity=[$relative,$bytes,$variant==='output'?($row['finished_at']??''):null];
        $name=$row['name'];if ($variant==='output' && !str_ends_with(strtolower($name),'.'.$extension)) $name.='.'.$extension;
    }
    if ($bytes<1) return null;
    return ['user_id'=>$uid,'engine'=>$engine,'resource_id'=>$id,'variant'=>$variant,'path'=>$path,'bytes'=>$bytes,'mime'=>$mime,'name'=>$name,'version'=>hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR)),'active'=>(bool)$account['active']];
}
function cloud_storage_object_key(array $profile,int $uid,string $engine,int $id,string $variant): string {
    if ($uid<1 || $id<1 || !in_array($engine,['cleanup','brand'],true) || !in_array($variant,['source','output'],true)) throw new RuntimeException('Invalid cloud resource identity.');
    return $profile['prefix'].'/accounts/'.$uid.'/'.$engine.'/'.$id.'/'.$variant.'/'.bin2hex(random_bytes(20));
}
function cloud_storage_active_profile(): ?array {
    if (!cloud_storage_ready()) return null;
    if (cloud_storage_setting('cloud_storage_restore_pending',false)) return null;
    $id=(int)cloud_storage_setting('cloud_storage_profile_id',0);if (!$id) return null;
    $profile=cloud_storage_sql('SELECT * FROM cloud_storage_profiles WHERE id=? AND enabled=1',[$id])->fetch();
    return $profile && !empty($profile['verified_at'])?$profile:null;
}
function cloud_storage_enqueue_source(int $uid,string $engine,int $resourceId,string $variant): ?int {
    if (!cloud_storage_ready()) return null;
    try { return cloud_storage_coordinated(fn()=>cloud_storage_enqueue_source_unlocked($uid,$engine,$resourceId,$variant)); }
    catch (Throwable $error) { if (in_array((int)$error->getCode(),[409,503],true)) return null;throw $error; }
}
function cloud_storage_enqueue_source_unlocked(int $uid,string $engine,int $resourceId,string $variant): ?int {
    $profile=cloud_storage_active_profile();if (!$profile) return null;
    $source=cloud_storage_source($uid,$engine,$resourceId,$variant);
    if (!$source || !is_file($source['path']) || is_link($source['path'])) return null;
    $bytes=filesize($source['path']);if (!$bytes || $bytes>5368709120) return null;
    cloud_storage_sql("INSERT IGNORE INTO cloud_storage_objects(profile_id,user_id,engine,resource_id,variant,source_version,object_key,bytes,mime) VALUES(?,?,?,?,?,?,?,?,?)",[$profile['id'],$uid,$engine,$resourceId,$variant,$source['version'],cloud_storage_object_key($profile,$uid,$engine,$resourceId,$variant),$bytes,$source['mime']]);
    $id=(int)cloud_storage_sql('SELECT id FROM cloud_storage_objects WHERE profile_id=? AND user_id=? AND engine=? AND resource_id=? AND variant=? AND source_version=?',[$profile['id'],$uid,$engine,$resourceId,$variant,$source['version']])->fetchColumn();
    // Restoring a recycled asset can revive the same source version. Wait until
    // its previous deletion has finished, then give the new mirror a fresh key.
    // The enclosing cloud lock prevents an old delete from touching this upload.
    // Failed uploads and pending/failed deletions keep their existing retry state.
    if ($id && (string)cloud_storage_sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$id])->fetchColumn()==='deleted') {
        cloud_storage_sql("UPDATE cloud_storage_objects SET status='queued',object_key=?,bytes=?,mime=?,sha256=NULL,remote_version=NULL,synced_at=NULL,lifecycle_checked_at=NULL,last_error=NULL,attempts=0,available_at=UTC_TIMESTAMP() WHERE id=? AND status='deleted'",[cloud_storage_object_key($profile,$uid,$engine,$resourceId,$variant),$bytes,$source['mime'],$id]);
    }
    cloud_storage_sql("UPDATE cloud_storage_objects SET status='delete_pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE user_id=? AND engine=? AND resource_id=? AND variant=? AND source_version<>? AND status NOT IN ('deleted','delete_pending','deleting')",[$uid,$engine,$resourceId,$variant,$source['version']]);
    return $id?:null;
}
/** Bounded rotating discovery also covers file creation paths without a hook. */
function cloud_storage_scan(int $limit=50): array {
    if (!cloud_storage_ready()) return ['examined'=>0,'queued'=>0];
    try { return cloud_storage_coordinated(fn()=>cloud_storage_scan_unlocked($limit)); }
    catch (Throwable $error) { if (in_array((int)$error->getCode(),[409,503],true)) return ['examined'=>0,'queued'=>0,'paused'=>true];throw $error; }
}
function cloud_storage_scan_unlocked(int $limit=50): array {
    if (!cloud_storage_active_profile()) return ['examined'=>0,'queued'=>0];
    $perKind=max(1,min(50,(int)ceil($limit/4)));$examined=0;$queued=0;
    foreach ([['cleanup','source'],['cleanup','output'],['brand','source'],['brand','output']] as [$engine,$variant]) {
        $setting='cloud_storage_cursor_'.$engine.'_'.$variant;$cursor=(int)cloud_storage_setting($setting,0);
        if ($engine==='cleanup') {
            $query="SELECT m.id,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id JOIN users u ON u.id=b.user_id WHERE u.active=1 AND m.expired_at IS NULL AND m.id>? AND ".($variant==='source'?"m.status<>'uploading'":"m.status='done' AND m.output_bytes>0")." ORDER BY m.id LIMIT $perKind";
        } else {
            $table=$variant==='source'?'brand_assets':'brand_jobs';
            $query="SELECT r.id,a.user_id FROM $table r JOIN suite_accounts a ON a.brand_user_id=r.user_id JOIN users u ON u.id=a.user_id WHERE u.active=1 AND r.trashed_at IS NULL AND r.id>?".($variant==='output'?" AND r.status='completed' AND r.output_bytes>0":'')." ORDER BY r.id LIMIT $perKind";
        }
        $rows=cloud_storage_sql($query,[$cursor])->fetchAll();
        if (!$rows && $cursor) { $cursor=0;$rows=cloud_storage_sql($query,[0])->fetchAll(); }
        foreach ($rows as $row) {
            $examined++;$cursor=(int)$row['id'];
            $before=(int)cloud_storage_sql('SELECT COUNT(*) FROM cloud_storage_objects WHERE user_id=? AND engine=? AND resource_id=? AND variant=?',[$row['user_id'],$engine,$row['id'],$variant])->fetchColumn();
            try { $id=cloud_storage_enqueue_source((int)$row['user_id'],$engine,(int)$row['id'],$variant); }
            catch (Throwable $error) { $id=null; }
            $after=(int)cloud_storage_sql('SELECT COUNT(*) FROM cloud_storage_objects WHERE user_id=? AND engine=? AND resource_id=? AND variant=?',[$row['user_id'],$engine,$row['id'],$variant])->fetchColumn();
            if ($id && $after>$before) $queued++;
        }
        cloud_storage_put_setting($setting,$cursor);
    }
    return ['examined'=>$examined,'queued'=>$queued];
}
function cloud_storage_forget_source(int $uid,string $engine,int $resourceId,?string $variant=null): void {
    if (!cloud_storage_ready()) return;
    try { cloud_storage_coordinated(fn()=>cloud_storage_forget_source_unlocked($uid,$engine,$resourceId,$variant)); }
    catch (Throwable $error) { if (!in_array((int)$error->getCode(),[409,503],true)) throw $error; }
    // If a transfer/backup owns the lock, the lifecycle sweep sees the deleted or
    // expired source on its next pass; every read independently checks the source.
}
function cloud_storage_forget_source_unlocked(int $uid,string $engine,int $resourceId,?string $variant=null): void {
    $params=[$uid,$engine,$resourceId];$filter='';if ($variant!==null) { $filter=' AND variant=?';$params[]=$variant; }
    cloud_storage_sql("UPDATE cloud_storage_objects SET status='delete_pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE user_id=? AND engine=? AND resource_id=?$filter AND status NOT IN ('deleted','delete_pending','deleting')",$params);
}
function cloud_storage_lifecycle_sweep(int $limit=50): int {
    $limit=max(1,min(500,$limit));$removed=0;
    $rows=cloud_storage_sql("SELECT * FROM cloud_storage_objects WHERE status NOT IN ('deleted','delete_pending','deleting','delete_failed') ORDER BY lifecycle_checked_at IS NOT NULL,lifecycle_checked_at,id LIMIT $limit")->fetchAll();
    foreach ($rows as $row) {
        // Inactive accounts remain inaccessible, but suspension is not deletion.
        $source=cloud_storage_source((int)$row['user_id'],$row['engine'],(int)$row['resource_id'],$row['variant'],true);
        if (!$source || !hash_equals($row['source_version'],$source['version'])) {
            cloud_storage_sql("UPDATE cloud_storage_objects SET status='delete_pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE id=?",[$row['id']]);$removed++;
        }
        cloud_storage_sql('UPDATE cloud_storage_objects SET lifecycle_checked_at=UTC_TIMESTAMP() WHERE id=?',[$row['id']]);
    }
    return $removed;
}
/** Worker calls are bounded; advisory leases protect concurrent supervisors. */
function cloud_storage_tick(int $limit=2): array {
    $empty=['synced'=>0,'deleted'=>0,'failed'=>0,'revoked'=>0];if (!cloud_storage_ready()) return $empty;
    try { return cloud_storage_coordinated(fn()=>cloud_storage_tick_unlocked($limit)); }
    catch (Throwable $error) { if (in_array((int)$error->getCode(),[409,503],true)) return $empty+['paused'=>true];throw $error; }
}
function cloud_storage_tick_unlocked(int $limit=2): array {
    $report=['synced'=>0,'deleted'=>0,'failed'=>0,'revoked'=>0];if (!cloud_storage_ready()) return $report;
    if (cloud_storage_setting('cloud_storage_restore_pending',false)) return $report+['paused'=>true,'restore_pending'=>true];
    cloud_storage_put_setting('cloud_storage_worker_heartbeat',time());
    $report['revoked']=cloud_storage_lifecycle_sweep(50);$limit=max(1,min(20,$limit));
    $rows=cloud_storage_sql("SELECT o.id FROM cloud_storage_objects o JOIN cloud_storage_profiles p ON p.id=o.profile_id WHERE o.available_at<=UTC_TIMESTAMP() AND ((o.status IN ('queued','processing') AND p.enabled=1) OR o.status IN ('delete_pending','deleting')) ORDER BY o.status IN ('delete_pending','deleting') DESC,o.id LIMIT ".($limit*3))->fetchAll();
    $handled=0;
    foreach ($rows as $candidate) {
        if ($handled>=$limit) break;$lock='revupix.cloud.object.'.(int)$candidate['id'];
        if (!(int)cloud_storage_sql('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()) continue;
        $row=null;$deleting=false;
        try {
            $row=cloud_storage_sql('SELECT * FROM cloud_storage_objects WHERE id=?',[$candidate['id']])->fetch();
            if (!$row || !in_array($row['status'],['queued','processing','delete_pending','deleting'],true)) continue;
            $profile=cloud_storage_profile((int)$row['profile_id']);$deleting=in_array($row['status'],['delete_pending','deleting'],true);$handled++;
            if ($deleting) {
                cloud_storage_sql("UPDATE cloud_storage_objects SET status='deleting',attempts=attempts+1 WHERE id=?",[$row['id']]);
                cloud_storage_remote_delete($profile,$row['object_key'],$row['remote_version']);
                cloud_storage_sql("UPDATE cloud_storage_objects SET status='deleted',last_error=NULL WHERE id=?",[$row['id']]);$report['deleted']++;continue;
            }
            $source=cloud_storage_source((int)$row['user_id'],$row['engine'],(int)$row['resource_id'],$row['variant'],true);
            if (!$source || !hash_equals($row['source_version'],$source['version'])) { cloud_storage_sql("UPDATE cloud_storage_objects SET status='delete_pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE id=?",[$row['id']]);continue; }
            if (!$source['active']) { cloud_storage_sql("UPDATE cloud_storage_objects SET status='queued',available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE) WHERE id=?",[$row['id']]);continue; }
            if (!$profile['enabled']) continue;
            cloud_storage_sql("UPDATE cloud_storage_objects SET status='processing',attempts=attempts+1 WHERE id=? AND status IN ('queued','processing')",[$row['id']]);
            cloud_storage_assert_private($profile);
            if (!is_file($source['path']) || is_link($source['path'])) throw new RuntimeException('The local source is unavailable. Restore the file or remove this transfer.');
            $hash=hash_file('sha256',$source['path']);if (!$hash) throw new RuntimeException('The local source could not be hashed.');
            $remote=cloud_storage_remote_upload($profile,$row['object_key'],$source['path'],$source['mime'],$hash);
            $current=cloud_storage_source((int)$row['user_id'],$row['engine'],(int)$row['resource_id'],$row['variant']);
            $unchanged=$current && hash_equals($row['source_version'],$current['version']) && is_file($source['path']) && hash_equals($hash,(string)hash_file('sha256',$source['path']));
            cloud_storage_sql("UPDATE cloud_storage_objects SET status=CASE WHEN status='processing' THEN ? ELSE status END,bytes=?,sha256=?,remote_version=?,synced_at=UTC_TIMESTAMP(),last_error=NULL,attempts=0,available_at=UTC_TIMESTAMP() WHERE id=?",[$unchanged?'ready':'delete_pending',$remote['bytes'],$hash,$remote['version'],$row['id']]);
            if ($unchanged) $report['synced']++;
        } catch (Throwable $error) {
            if ($row) {
                $attempt=(int)$row['attempts']+1;$state=$deleting?($attempt>=5?'delete_failed':'delete_pending'):($attempt>=5?'failed':'queued');
                cloud_storage_sql("UPDATE cloud_storage_objects SET status=CASE WHEN status='delete_pending' AND ?=0 THEN status ELSE ? END,last_error=?,available_at=? WHERE id=?",[$deleting?1:0,$state,cloud_storage_safe_error($error),gmdate('Y-m-d H:i:s',time()+min(3600,30*(2**min($attempt,6)))),$row['id']]);
            }
            $report['failed']++;
        } finally { cloud_storage_sql('SELECT RELEASE_LOCK(?)',[$lock]); }
    }
    cloud_storage_put_setting('cloud_storage_worker_heartbeat',time());return $report;
}
/**
 * Authorized restoration only. A caller must pass the media owner's main account
 * ID after its normal private-review/share permission check, never a client UID.
 */
function cloud_storage_restore(int $uid,string $engine,int $resourceId,string $variant): ?string {
    if (!cloud_storage_ready()) return null;
    return cloud_storage_coordinated(fn()=>cloud_storage_restore_unlocked($uid,$engine,$resourceId,$variant),15);
}
function cloud_storage_restore_unlocked(int $uid,string $engine,int $resourceId,string $variant): ?string {
    if (!cloud_storage_ready()) return null;
    if (cloud_storage_setting('cloud_storage_restore_pending',false)) fail('Cloud storage is paused after a backup restore. Ask the product owner to enable, test and activate the storage connection.',409);
    $source=cloud_storage_source($uid,$engine,$resourceId,$variant);if (!$source) return null;
    if (is_file($source['path']) && !is_link($source['path'])) return $source['path'];
    $row=cloud_storage_sql("SELECT * FROM cloud_storage_objects WHERE user_id=? AND engine=? AND resource_id=? AND variant=? AND source_version=? AND status='ready' AND sha256 IS NOT NULL ORDER BY synced_at DESC,id DESC LIMIT 1",[$uid,$engine,$resourceId,$variant,$source['version']])->fetch();
    if (!$row) return null;
    $lock='revupix.cloud.restore.'.$uid.'.'.$engine.'.'.$resourceId.'.'.$variant;
    if (!(int)cloud_storage_sql('SELECT GET_LOCK(?,15)',[$lock])->fetchColumn()) fail('This file is being restored. Try again shortly.',409);
    $temporary=$source['path'].'.cloud-'.bin2hex(random_bytes(12)).'.part';
    try {
        if (is_file($source['path']) && !is_link($source['path'])) return $source['path'];
        $profile=cloud_storage_profile((int)$row['profile_id']);
        cloud_storage_remote_download($profile,$row['object_key'],$temporary,(int)$row['bytes'],$row['remote_version']);
        if (filesize($temporary)!==(int)$row['bytes'] || !hash_equals($row['sha256'],(string)hash_file('sha256',$temporary))) throw new RuntimeException('The cloud download failed its checksum or size verification.');
        $current=cloud_storage_source($uid,$engine,$resourceId,$variant);
        $stillReady=(string)cloud_storage_sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$row['id']])->fetchColumn()==='ready';
        if (!$current || !$stillReady || !hash_equals($source['version'],$current['version'])) fail('This file is no longer available.',410);
        if (is_link($source['path'])) throw new RuntimeException('The media cache path changed.');
        if (!is_file($source['path']) && !rename($temporary,$source['path'])) throw new RuntimeException('The cloud download could not be stored in the local cache.');
        return $source['path'];
    } finally { if (is_file($temporary)) @unlink($temporary);cloud_storage_sql('SELECT RELEASE_LOCK(?)',[$lock]); }
}
/** Server-side download descriptor; never serialize its local path to a client. */
function cloud_storage_download(int $uid,int $objectId): array {
    cloud_storage_require_schema();
    if (cloud_storage_setting('cloud_storage_restore_pending',false)) fail('Cloud storage is paused after a backup restore. Ask the product owner to enable, test and activate the storage connection.',409);
    $row=cloud_storage_sql("SELECT * FROM cloud_storage_objects WHERE id=? AND user_id=? AND status='ready'",[$objectId,$uid])->fetch();
    if (!$row) fail('Cloud file not found.',404);
    $source=cloud_storage_source($uid,$row['engine'],(int)$row['resource_id'],$row['variant']);
    if (!$source || !hash_equals($row['source_version'],$source['version'])) fail('This cloud file is no longer available.',410);
    $path=cloud_storage_restore($uid,$row['engine'],(int)$row['resource_id'],$row['variant']);
    if (!$path) fail('This cloud file could not be restored.',404);
    return ['path'=>$path,'mime'=>$source['mime'],'name'=>$source['name']];
}

function cloud_storage_counts(?int $uid=null): array {
    $result=['queued'=>0,'processing'=>0,'ready'=>0,'failed'=>0,'delete_pending'=>0,'deleting'=>0,'delete_failed'=>0,'deleted'=>0,'bytes'=>0];
    $where=$uid!==null?' WHERE user_id=?':'';
    foreach (cloud_storage_sql('SELECT status,COUNT(*) AS total,COALESCE(SUM(bytes),0) AS bytes FROM cloud_storage_objects'.$where.' GROUP BY status',$uid!==null?[$uid]:[])->fetchAll() as $row) {
        if (array_key_exists($row['status'],$result)) $result[$row['status']]=(int)$row['total'];
        if ($row['status']==='ready') $result['bytes']+=(int)$row['bytes'];
    }
    return $result;
}
function cloud_storage_recent(?int $uid=null): array {
    $where=$uid!==null?' WHERE user_id=?':'';
    $rows=cloud_storage_sql('SELECT id,engine,resource_id,variant,status,attempts,bytes,last_error,synced_at,updated_at FROM cloud_storage_objects'.$where.' ORDER BY updated_at DESC,id DESC LIMIT 40',$uid!==null?[$uid]:[])->fetchAll();
    foreach ($rows as &$row) foreach (['id','resource_id','attempts','bytes'] as $field) $row[$field]=(int)$row[$field];unset($row);
    return $rows;
}
function cloud_storage_admin_state(?array $user=null): array {
    cloud_storage_owner($user);
    if (!cloud_storage_ready()) return ['schema_ready'=>false,'provider'=>'local','active_profile_id'=>0,'configured'=>false,'profiles'=>[],'queue'=>[],'recent'=>[]];
    $active=(int)cloud_storage_setting('cloud_storage_profile_id',0);$profiles=[];$selected=null;
    foreach (cloud_storage_sql('SELECT * FROM cloud_storage_profiles ORDER BY id')->fetchAll() as $profile) {
        $public=cloud_storage_public_profile($profile);$profiles[]=$public;if ((int)$profile['id']===$active) $selected=$public;
    }
    $heartbeat=(int)cloud_storage_setting('cloud_storage_worker_heartbeat',0);
    return ['schema_ready'=>true,'provider'=>$selected['provider']??'local','active_profile_id'=>$active,'configured'=>(bool)($selected && $selected['credentials_set'] && $selected['enabled'] && $selected['verified_at'] && !cloud_storage_setting('cloud_storage_restore_pending',false)),
        'restore_pending'=>(bool)cloud_storage_setting('cloud_storage_restore_pending',false),
        'bucket'=>$selected['bucket']??'','region'=>$selected['region']??'','prefix'=>$selected['prefix']??'revupix','profiles'=>$profiles,'queue'=>cloud_storage_counts(),'recent'=>cloud_storage_recent(),
        'worker_online'=>$heartbeat>time()-180,'worker_last_seen'=>$heartbeat?gmdate('c',$heartbeat):null,'local_working_copies'=>true,'maximum_file_bytes'=>5368709120];
}
function cloud_storage_user_state(int $uid): array {
    $user=cloud_storage_sql('SELECT active FROM users WHERE id=?',[$uid])->fetch();if (!$user || !$user['active']) fail('Please sign in to continue.',401);
    if (!cloud_storage_ready()) return ['enabled'=>false,'provider'=>'local','queue'=>[],'recent'=>[]];
    $active=cloud_storage_active_profile();
    // Never return bucket names, keys, credential ciphertext, or other accounts.
    return ['enabled'=>(bool)$active,'provider'=>$active['provider']??'local','local_working_copies'=>true,'queue'=>cloud_storage_counts($uid),'recent'=>cloud_storage_recent($uid)];
}
function cloud_storage_test_profile(array $profile): array {
    $directory=cloud_storage_root().'/storage/tmp';if (!is_dir($directory) || !is_writable($directory)) throw new RuntimeException('The application temporary directory must be writable.');
    $tag=bin2hex(random_bytes(20));$source=$directory.'/cloud-test-'.$tag.'.source';$download=$directory.'/cloud-test-'.$tag.'.download';
    $key=$profile['prefix'].'/connection-tests/'.$tag;$version=null;$created=false;$testError=null;
    try {
        cloud_storage_assert_private($profile,true);
        $payload="Revupix private storage verification\n".bin2hex(random_bytes(64));
        $handle=fopen($source,'xb');if (!$handle) throw new RuntimeException('The storage test file could not be created.');
        @chmod($source,0600);try { if (fwrite($handle,$payload)!==strlen($payload)) throw new RuntimeException('The storage test file could not be written.'); } finally { fclose($handle); }
        $hash=hash('sha256',$payload);$created=true;
        $remote=cloud_storage_remote_upload($profile,$key,$source,'text/plain',$hash);$version=$remote['version'];
        cloud_storage_remote_download($profile,$key,$download,strlen($payload),$version);
        if (!hash_equals($hash,(string)hash_file('sha256',$download))) throw new RuntimeException('The cloud storage test download failed its checksum check.');
        cloud_storage_remote_delete($profile,$key,$version);$created=false;
        cloud_storage_sql('UPDATE cloud_storage_profiles SET verified_at=UTC_TIMESTAMP(),last_test_error=NULL WHERE id=?',[$profile['id']]);
        return ['privacy'=>true,'write'=>true,'read'=>true,'delete'=>true,'checksum'=>true];
    } catch (Throwable $error) { $testError=$error;throw $error; }
    finally {
        if ($created) {
            try { cloud_storage_remote_delete($profile,$key,$version); }
            catch (Throwable $cleanupError) { if ($testError===null) $testError=$cleanupError; }
        }
        if (is_file($source)) @unlink($source);if (is_file($download)) @unlink($download);
        if ($testError!==null) cloud_storage_sql('UPDATE cloud_storage_profiles SET verified_at=NULL,last_test_error=? WHERE id=?',[cloud_storage_safe_error($testError),$profile['id']]);
    }
}
function cloud_storage_admin_action(string $action,array $user,array $data=[]): array {
    cloud_storage_owner($user);cloud_storage_require_schema();
    if (in_array($action,['jobs','state','admin.saas.cloud.jobs','admin.saas.cloud.state'],true)) return ['ok'=>true,'cloud'=>cloud_storage_admin_state($user)];
    return cloud_storage_coordinated(fn()=>cloud_storage_admin_action_unlocked($action,$user,$data),5);
}
function cloud_storage_admin_action_unlocked(string $action,array $user,array $data=[]): array {
    $owner=cloud_storage_owner($user);cloud_storage_require_schema();
    $verb=str_starts_with($action,'admin.saas.cloud.')?substr($action,17):$action;
    $extra=[];
    if ($verb==='save') {
        $id=max(0,(int)($data['id']??0));$previous=$id?cloud_storage_profile($id):null;$location=cloud_storage_location($data);
        if ($previous) foreach (['provider','bucket','region','prefix'] as $field) if ($location[$field]!==$previous[$field]) fail('Create a new storage profile to change provider, bucket, region or prefix. Existing cloud copies keep their original profile.',409);
        $oldCredentials=$previous?cloud_storage_credentials($previous):[];
        $credentials=cloud_storage_validate_credentials($location['provider'],$data,$oldCredentials);
        $changed=!$previous || $oldCredentials!==$credentials;$encrypted=$changed?cloud_storage_encrypt($credentials):$previous['credentials_enc'];
        $name=trim((string)($data['name']??($previous['name']??($location['provider']==='s3'?'AWS S3 storage':'Google Cloud storage'))));
        if ($name==='' || strlen($name)>100 || preg_match('/[\x00-\x1f\x7f]/',$name)) fail('Enter a storage profile name of at most 100 characters.');
        $enabled=array_key_exists('enabled',$data)?!empty($data['enabled']):($previous?(bool)$previous['enabled']:true);
        if ($previous) cloud_storage_sql('UPDATE cloud_storage_profiles SET name=?,credentials_enc=?,enabled=?,verified_at=?,last_test_error=? WHERE id=?',[$name,$encrypted,$enabled?1:0,$changed?null:$previous['verified_at'],$changed?null:$previous['last_test_error'],$id]);
        else {
            cloud_storage_sql('INSERT INTO cloud_storage_profiles(provider,name,bucket,region,prefix,credentials_enc,enabled,created_by) VALUES(?,?,?,?,?,?,?,?)',[$location['provider'],$name,$location['bucket'],$location['region'],$location['prefix'],$encrypted,$enabled?1:0,$owner['id']]);$id=(int)cloud_storage_db()->lastInsertId();
        }
        $saved=cloud_storage_profile($id);
        if (!$enabled && (int)cloud_storage_setting('cloud_storage_profile_id',0)===$id) cloud_storage_put_setting('cloud_storage_profile_id',0);
        if (!empty($data['activate']) && $enabled && !empty($saved['verified_at']) && !cloud_storage_setting('cloud_storage_restore_pending',false)) cloud_storage_put_setting('cloud_storage_profile_id',$id);
        $extra=['profile_id'=>$id,'needs_test'=>empty($saved['verified_at'])];
    } elseif ($verb==='test') {
        $profile=cloud_storage_profile((int)($data['id']??0));$extra=['profile_id'=>(int)$profile['id'],'test'=>cloud_storage_test_profile($profile)];
    } elseif ($verb==='activate') {
        $id=max(0,(int)($data['id']??0));
        if ($id) {
            $profile=cloud_storage_profile($id);
            if (!$profile['enabled'] || empty($profile['verified_at'])) fail('Enable this profile and pass its storage connection test before activating it.',409);
            cloud_storage_assert_private($profile,true);
        }
        cloud_storage_put_setting('cloud_storage_profile_id',$id);
        if ($id) cloud_storage_put_setting('cloud_storage_restore_pending',false);
    } elseif ($verb==='sync') {
        if (!cloud_storage_active_profile()) fail('Test and activate a cloud storage profile first.',409);
        $extra['scan']=cloud_storage_scan(max(4,min(200,(int)($data['limit']??50))));
    } elseif ($verb==='retry') {
        $id=max(0,(int)($data['id']??0));
        cloud_storage_sql("UPDATE cloud_storage_objects SET status=CASE WHEN status='delete_failed' THEN 'delete_pending' ELSE 'queued' END,attempts=0,available_at=UTC_TIMESTAMP(),last_error=NULL WHERE status IN ('failed','delete_failed')".($id?' AND id=?':''),$id?[$id]:[]);
    } elseif (!in_array($verb,['jobs','state'],true)) fail('Unknown cloud storage action.',404);
    if (function_exists('sql') && function_exists('audit') && !in_array($verb,['jobs','state'],true)) audit('cloud_storage.'.$verb,['profile_id'=>$extra['profile_id']??($data['id']??null)],(int)$owner['id']);
    return ['ok'=>true,'cloud'=>cloud_storage_admin_state($owner)]+$extra;
}
