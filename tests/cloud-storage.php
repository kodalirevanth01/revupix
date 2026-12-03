<?php
declare(strict_types=1);
// Pure PHP/OpenSSL contract tests: no configuration, database, disk writes,
// credentials, network requests or provider account are used.
if (PHP_SAPI!=='cli') exit(1);
class AppError extends RuntimeException {}
function fail(string $message,int $code=400): never { throw new AppError($message,$code); }
require __DIR__.'/../app/cloud-storage.php';
$checks=0;
function cloud_check(bool $condition,string $label): void { global $checks;if (!$condition) throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS '.$label."\n"; }
function cloud_reject(callable $operation,string $label): void { $rejected=false;try { $operation(); } catch (Throwable $e) { $rejected=true; }cloud_check($rejected,$label); }

$base=['provider'=>'s3','bucket'=>'private-media-example','region'=>'ap-south-1','prefix'=>'revupix/production'];
cloud_check(cloud_storage_location($base)===$base,'A valid owner S3 location is preserved');
foreach (['https://bucket.example','127.0.0.1','user@bucket','bucket/../escape','a..b','ab','Bucket'] as $bad) cloud_reject(fn()=>cloud_storage_location(array_replace($base,['bucket'=>$bad])),'Unsafe bucket rejected: '.$bad);
foreach (['../escape','safe/../escape','safe//nested','https://evil.test','',str_repeat('a',121)] as $bad) cloud_reject(fn()=>cloud_storage_location(array_replace($base,['prefix'=>$bad])),'Invalid prefix rejected');
cloud_reject(fn()=>cloud_storage_location(array_replace($base,['region'=>'us-east-1.evil.test'])),'Region cannot inject a hostname');
cloud_check(cloud_storage_location(array_replace($base,['provider'=>'gcs']))['region']==='','Google Cloud ignores the AWS-only region');

foreach (['https://storage.googleapis.com/storage/v1/b/test','https://oauth2.googleapis.com/token','https://s3.ap-south-1.amazonaws.com/bucket/key','https://s3.cn-north-1.amazonaws.com.cn/bucket/key'] as $url) cloud_check(cloud_storage_endpoint_allowed($url),'Fixed HTTPS provider endpoint accepted');
foreach (['http://storage.googleapis.com/a','https://storage.googleapis.com.evil.test/a','https://evil.test/a','https://user@storage.googleapis.com/a','https://user:secret@storage.googleapis.com/a','https://storage.googleapis.com:443/a','https://storage.googleapis.com/a#fragment','file:///etc/passwd','https://169.254.169.254/latest/meta-data'] as $url) cloud_check(!cloud_storage_endpoint_allowed($url),'Non-provider or credential-bearing endpoint rejected');

// Published AWS example values, not real credentials. Source:
// https://docs.aws.amazon.com/AmazonS3/latest/developerguide/sig-v4-header-based-auth.html
$credentials=['access_key_id'=>'AKIAIOSFODNN7EXAMPLE','secret_access_key'=>'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY','session_token'=>''];
$at=strtotime('2013-05-24T00:00:00Z');
$get=cloud_storage_sigv4('GET','examplebucket.s3.amazonaws.com','/test.txt',[],['range'=>'bytes=0-9'],hash('sha256',''),$credentials,'us-east-1',$at);
cloud_check($get['signature']==='f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41','AWS published GET signature vector');
cloud_check(hash('sha256',$get['canonical_request'])==='7344ae5b7ee6c3e7e6b0fe0640412a37625d1fbfff95c48bbb2dc43964946972','AWS published canonical request digest');
$put=cloud_storage_sigv4('PUT','examplebucket.s3.amazonaws.com','/test%24file.text',[],['date'=>'Fri, 24 May 2013 00:00:00 GMT','x-amz-storage-class'=>'REDUCED_REDUNDANCY'],hash('sha256','Welcome to Amazon S3.'),$credentials,'us-east-1',$at);
cloud_check($put['signature']==='98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd','AWS published PUT signature vector');
cloud_check(cloud_storage_query_string(['z'=>'a b','a'=>'/x','!'=>'token'])==='%21=token&a=%2Fx&z=a%20b','Query parameters are encoded before sorting');
$temporary=cloud_storage_sigv4('GET','examplebucket.s3.amazonaws.com','/test.txt',[],[],hash('sha256',''),array_replace($credentials,['session_token'=>'TemporarySessionToken']), 'us-east-1',$at);
cloud_check(str_contains($temporary['canonical_request'],'x-amz-security-token:TemporarySessionToken'),'Temporary AWS token is signed');
cloud_reject(fn()=>cloud_storage_sigv4('GET','examplebucket.s3.amazonaws.com','/test.txt',[],['range'=>"bytes=0-9\r\nInjected: yes"],hash('sha256',''),$credentials,'us-east-1',$at),'Signed header injection is rejected');

$one=cloud_storage_object_key($base,7,'cleanup',13,'source');$two=cloud_storage_object_key($base,8,'cleanup',13,'source');
cloud_check(str_starts_with($one,'revupix/production/accounts/7/cleanup/13/source/'),'Cloud keys include the authorized main account namespace');
cloud_check(str_starts_with($two,'revupix/production/accounts/8/') && $one!==$two,'Different accounts cannot collide');
cloud_check($one!==cloud_storage_object_key($base,7,'cleanup',13,'source'),'Every immutable object key is unpredictable');
cloud_reject(fn()=>cloud_storage_object_key($base,7,'../../escape',13,'source'),'Object engine cannot traverse prefixes');
$public=cloud_storage_public_profile($base+['id'=>2,'name'=>'Private storage','enabled'=>1,'credentials_enc'=>'CIPHERTEXT_SHOULD_NOT_LEAVE_SERVER']);
cloud_check($public['credentials_set']===true && !array_key_exists('credentials_enc',$public) && !str_contains(json_encode($public),'CIPHERTEXT_SHOULD_NOT_LEAVE_SERVER'),'Owner profile projection redacts encrypted credentials');

// Generated ephemeral RSA key: proves RS256 signature independently with OpenSSL.
$rsa=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
if (!$rsa) throw new RuntimeException('PHP OpenSSL RSA support is required for these tests.');
openssl_pkey_export($rsa,$private);$publicKey=openssl_pkey_get_details($rsa)['key'];
$gcs=['client_email'=>'cloud-test@example-test.iam.gserviceaccount.com','private_key'=>$private,'private_key_id'=>'unit-test'];
$assertion=cloud_storage_gcs_assertion($gcs,1700000000);$segments=explode('.',$assertion);
$decode=static fn(string $part)=>base64_decode(strtr($part,'-_','+/'));
$header=json_decode($decode($segments[0]),true);$claims=json_decode($decode($segments[1]),true);
cloud_check($header['alg']==='RS256' && $header['typ']==='JWT','Google assertion uses the supported algorithm');
cloud_check($claims['aud']==='https://oauth2.googleapis.com/token','Google assertion has a fixed audience');
cloud_check($claims['scope']==='https://www.googleapis.com/auth/devstorage.read_write' && !isset($claims['sub']),'Google scope is limited to storage with no delegated user');
cloud_check($claims['exp']-$claims['iat']===3600,'Google assertion lifetime is at most one hour');
cloud_check(openssl_verify($segments[0].'.'.$segments[1],$decode($segments[2]),$publicKey,OPENSSL_ALGO_SHA256)===1,'Google assertion verifies with the independent RSA public key');
$json=json_encode($gcs+['type'=>'service_account','token_uri'=>'https://attacker.example/token']);
$accepted=cloud_storage_validate_credentials('gcs',['gcs_service_account_json'=>$json]);
cloud_check(!isset($accepted['token_uri']) && $accepted['client_email']===$gcs['client_email'],'Untrusted JSON token URLs are discarded');
cloud_reject(fn()=>cloud_storage_validate_credentials('gcs',['gcs_service_account_json'=>'{"type":"authorized_user"}']),'User OAuth credentials are not treated as service-account keys');
echo "PASS $checks cloud storage PHP/OpenSSL contracts. No cloud requests were made.\n";
