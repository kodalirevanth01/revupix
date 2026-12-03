<?php
declare(strict_types=1);
require_once __DIR__.'/premium-integrations.php';
const DRIVE_SCOPE='https://www.googleapis.com/auth/drive.file';
function drive_callback_url():string {
    $public=platform_query("SELECT value_json FROM settings WHERE name='public_url'")->fetchColumn();$base=$public?rtrim((string)json_decode($public,true),'/').'/brand/':'';
    if($base===''){$host=(string)($_SERVER['HTTP_HOST']??'');$script=str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??''));if(!preg_match('/^[a-zA-Z0-9.\[\]:-]+$/D',$host)||!str_starts_with($script,'/')||str_contains($script,':')||str_contains($script,'..'))fail('Set public_url in private configuration to the browser address ending in /.');$base=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'?'https':'http').'://'.$host.rtrim(str_replace('\\','/',dirname($script)),'/').'/';}
    $p=parse_url($base);if(!$p||empty($p['host'])||(isset($p['user'])||isset($p['pass']))||isset($p['query'])||isset($p['fragment'])||str_contains($base,"\r")||str_contains($base,"\n")||!in_array($p['scheme']??'',['http','https'],true)||(($p['scheme']??'')!=='https'&&!in_array($p['host'],['localhost','127.0.0.1','[::1]'],true)))fail('Google Drive requires HTTPS, except on localhost. Check public_url.');
    return rtrim($base,'/').'/google-drive-callback.php';
}
function drive_item(int $uid):?array {$r=one("SELECT * FROM premium_items WHERE user_id=? AND kind='drive' ORDER BY id DESC LIMIT 1",[$uid]);if($r)$r['definition']=json_decode($r['definition'],true);return $r;}
function drive_save(array $item,array $d):void {query('UPDATE premium_items SET definition=? WHERE id=? AND user_id=?',[json_encode($d),$item['id'],$item['user_id']]);}
function drive_connection(int $uid,int $id,string $epoch=''):array {
    if(!premium_preferences($uid)['external_enabled'])fail('External services are disabled. Enable them before saving to Google Drive.',403);
    if(!one('SELECT id FROM users WHERE id=? AND active=1',[$uid]))fail('Account is disabled.',403);
    $item=premium_own($id,$uid,'drive');$d=$item['definition'];if(empty($d['connected'])||($epoch!==''&&!hash_equals($epoch,$d['epoch']??'')))fail('Connect Google Drive again before uploading.',409);return $item;
}
function drive_status(int $uid):array {
    $item=drive_item($uid);$d=$item['definition']??[];$transfers=query("SELECT id,name,definition,created_at FROM premium_items WHERE user_id=? AND kind='drive_transfer' ORDER BY id DESC LIMIT 100",[$uid])->fetchAll();
    foreach($transfers as &$r){$r['definition']=json_decode($r['definition'],true);unset($r['definition']['credential']);}unset($r);
    return ['configured'=>(bool)$item,'connected'=>(bool)($d['connected']??false),'client_id'=>$d['client_id']??'','callback_url'=>drive_callback_url(),'auto_upload'=>(bool)($d['auto_upload']??false),'external_enabled'=>premium_preferences($uid)['external_enabled'],'transfers'=>$transfers];
}
function drive_configure(int $uid,array $b):void {
    $client=trim((string)($b['client_id']??''));if(!preg_match('/^[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/D',$client))fail('Enter the Google OAuth web application client ID.');$old=drive_item($uid);$d=$old['definition']??[];$secret=$old?json_decode(secret_decrypt($d['credential']),true):[];$password=(string)($b['client_secret']??'');
    if($password===''&&($d['client_id']??'')!==$client)fail('Enter the client secret for this client ID.');if(strlen($password)>500)fail('Invalid client secret.');$changed=$client!==($d['client_id']??'')||($password!==''&&!hash_equals($secret['client_secret']??'',$password));
    if($changed){$secret=['client_secret'=>$password];$d=['connected'=>false,'auto_upload'=>false];}if(empty($secret['client_secret']))fail('Enter the Google OAuth client secret.');
    $d['client_id']=$client;$d['credential']=secret_encrypt(json_encode($secret));$d['redirect_uri']=drive_callback_url();
    if($old)drive_save($old,$d);else query("INSERT INTO premium_items(user_id,kind,name,definition) VALUES(?,'drive','Google Drive',?)",[$uid,json_encode($d)]);
}
function drive_begin(int $uid):string {
    if(!premium_preferences($uid)['external_enabled'])fail('Enable external services before connecting Google Drive.',403);$item=drive_item($uid)??fail('Save your Google OAuth configuration first.');$state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(32));$redirect=drive_callback_url();
    $_SESSION['drive_oauth']=['hash'=>hash('sha256',$state),'uid'=>$uid,'id'=>$item['id'],'client_id'=>$item['definition']['client_id'],'expires'=>time()+600,'redirect'=>$redirect,'verifier'=>$verifier];
    return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$item['definition']['client_id'],'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>DRIVE_SCOPE,'access_type'=>'offline','prompt'=>'consent','state'=>$state,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256']);
}
function drive_http(string $method,string $url,array $headers=[],?string $body=null,?callable $heartbeat=null):array {
    // Test injection is CLI-only and never configurable through a web request.
    if(PHP_SAPI==='cli'&&isset($GLOBALS['drive_test_transport']))return ($GLOBALS['drive_test_transport'])($method,$url,$headers,$body,$heartbeat);
    $p=parse_url($url);if(($p['scheme']??'')!=='https'||!in_array($p['host']??'',['www.googleapis.com','oauth2.googleapis.com'],true)||isset($p['user'])||isset($p['pass'])||isset($p['port']))fail('Unexpected Google service destination.');
    $c=premium_curl([],$url);$responseHeaders=[];$text='';$tick=0;$stopped=false;
    curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>120,CURLOPT_HEADERFUNCTION=>function($c,$line)use(&$responseHeaders){$parts=explode(':',$line,2);if(count($parts)===2)$responseHeaders[strtolower(trim($parts[0]))]=trim($parts[1]);return strlen($line);},CURLOPT_WRITEFUNCTION=>function($c,$bytes)use(&$text){if(strlen($text)+strlen($bytes)>2097152)return 0;$text.=$bytes;return strlen($bytes);},CURLOPT_NOPROGRESS=>false,CURLOPT_XFERINFOFUNCTION=>function()use($heartbeat,&$tick,&$stopped){if($heartbeat&&time()>$tick){$tick=time();try{$heartbeat();}catch(Throwable $e){$stopped=true;return 1;}}return 0;}]);if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,$body);
    $ok=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);if($stopped)fail('Google Drive transfer stopped.');return ['status'=>$ok===false?0:$code,'headers'=>$responseHeaders,'body'=>json_decode($text,true)??[]];
}
function drive_token_response(array $response):array {if($response['status']!==200||empty($response['body']['access_token']))fail('Google authorization failed. Check the OAuth setup or reconnect your Google account.',409);return $response['body'];}
function drive_callback(int $uid,array $query):void {
    $pending=$_SESSION['drive_oauth']??null;unset($_SESSION['drive_oauth']);if(!$pending||$pending['uid']!==$uid||$pending['expires']<time()||!hash_equals($pending['hash'],hash('sha256',(string)($query['state']??''))))fail('This Google authorization request is invalid or expired. Start Connect again.',403);
    if(!empty($query['error']))fail('Google authorization was not completed. You can connect again.');if(empty($query['code'])||strlen((string)$query['code'])>4096)fail('Google did not return an authorization code.');if(!premium_preferences($uid)['external_enabled'])fail('External services are disabled.',403);
    $item=premium_own((int)$pending['id'],$uid,'drive');$d=$item['definition'];if($pending['client_id']!==$d['client_id'])fail('OAuth settings changed. Start Connect again.');$secret=json_decode(secret_decrypt($d['credential']),true);
    $token=drive_token_response(drive_http('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['client_id'=>$d['client_id'],'client_secret'=>$secret['client_secret'],'code'=>(string)$query['code'],'code_verifier'=>$pending['verifier'],'redirect_uri'=>$pending['redirect'],'grant_type'=>'authorization_code'])));
    if(!in_array(DRIVE_SCOPE,explode(' ',$token['scope']??''),true)||empty($token['refresh_token']))fail('Grant file access and offline access to connect. Reconnect with consent.');
    $secret=['client_secret'=>$secret['client_secret'],'access_token'=>$token['access_token'],'refresh_token'=>$token['refresh_token'],'expires'=>time()+(int)($token['expires_in']??3600)];$d['credential']=secret_encrypt(json_encode($secret));$d['connected']=true;$d['auto_upload']=false;$d['epoch']=bin2hex(random_bytes(16));unset($d['folder_id']);drive_save($item,$d);premium_notify($uid,'Google Drive connected. Automatic uploads are off until you enable them.');
}
function drive_access_token(array &$item,bool $force=false):string {
    $d=$item['definition'];$secret=json_decode(secret_decrypt($d['credential']),true);if(!$force&&($secret['expires']??0)>time()+120)return $secret['access_token'];
    $token=drive_token_response(drive_http('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['client_id'=>$d['client_id'],'client_secret'=>$secret['client_secret'],'refresh_token'=>$secret['refresh_token'],'grant_type'=>'refresh_token'])));$secret['access_token']=$token['access_token'];$secret['expires']=time()+(int)($token['expires_in']??3600);if(!empty($token['refresh_token']))$secret['refresh_token']=$token['refresh_token'];$d['credential']=secret_encrypt(json_encode($secret));
    // Do not resurrect a connection that was disconnected during token refresh.
    drive_connection((int)$item['user_id'],(int)$item['id'],$d['epoch']);$updated=query("UPDATE premium_items SET definition=JSON_SET(definition,'$.credential',?) WHERE id=? AND user_id=? AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.connected'))='true' AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.epoch'))=?",[$d['credential'],$item['id'],$item['user_id'],$d['epoch']]);if(!$updated->rowCount())fail('Google Drive connection changed. Reconnect before uploading.');$item=premium_own((int)$item['id'],(int)$item['user_id'],'drive');return $secret['access_token'];
}
function drive_request(array &$item,string $method,string $url,array $headers=[],?string $body=null,?callable $heartbeat=null):array {
    $token=drive_access_token($item);$r=drive_http($method,$url,array_merge(['Authorization: Bearer '.$token],$headers),$body,$heartbeat);
    if($r['status']===401){$token=drive_access_token($item,true);$r=drive_http($method,$url,array_merge(['Authorization: Bearer '.$token],$headers),$body,$heartbeat);}return $r;
}
function drive_check_response(array $r,array $allowed=[200,201]):array {if(!in_array($r['status'],$allowed,true)){if($r['status']===403)fail('Google Drive denied the transfer. Check storage quota, API access and permissions.');fail('Google Drive returned HTTP '.$r['status'].'. Retry the transfer or reconnect.');}return $r['body'];}
function drive_queue(int $uid,int $jobId,bool $automatic=false):int {
    $item=drive_item($uid)??fail('Connect Google Drive first.');$item=drive_connection($uid,(int)$item['id']);$j=own('jobs',$jobId,$uid);if($j['status']!=='completed'||!$j['output_path'])fail('Choose a completed export.');$lock=hash('sha256','drive:'.$uid.':'.$jobId.':'.$item['definition']['epoch']);if((int)query('SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1)fail('This transfer is busy.',409);
    try{$old=one("SELECT id,definition FROM premium_items WHERE user_id=? AND kind='drive_transfer' AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.job_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.epoch'))=? ORDER BY id DESC LIMIT 1",[$uid,$jobId,$item['definition']['epoch']]);
        if($old){$d=json_decode($old['definition'],true);if(in_array($d['status'],['queued','uploading','completed'],true))return (int)$old['id'];$id=(int)$old['id'];if(one("SELECT id FROM studio_tasks WHERE id=? AND status='processing'",[$d['task_id']]))fail('The previous transfer is still stopping. Wait a moment before retrying.',409);$d['status']='queued';$d['error']=null;}else{$d=['job_id'=>$jobId,'drive_id'=>(int)$item['id'],'epoch'=>$item['definition']['epoch'],'key'=>bin2hex(random_bytes(16)),'status'=>'queued','uploaded'=>0,'bytes'=>(int)$j['output_bytes']];$id=0;}
        db()->beginTransaction();try{if(!$id){query("INSERT INTO premium_items(user_id,kind,name,definition) VALUES(?,'drive_transfer',?,?)",[$uid,$j['name'],json_encode($d)]);$id=(int)db()->lastInsertId();}query("INSERT INTO studio_tasks(user_id,kind,input) VALUES(?,'drive_upload',?)",[$uid,json_encode(['transfer_id'=>$id])]);$task=(int)db()->lastInsertId();$d['task_id']=$task;query('UPDATE premium_items SET definition=? WHERE id=?',[json_encode($d),$id]);db()->commit();return $id;}catch(Throwable $e){db()->rollBack();throw $e;}
    }finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function drive_update_transfer(int $id,int $uid,array $changes):array {
    db()->beginTransaction();try{$row=one("SELECT definition FROM premium_items WHERE id=? AND user_id=? AND kind='drive_transfer' FOR UPDATE",[$id,$uid])??fail('Transfer not found.',404);$d=json_decode($row['definition'],true);if($d['status']==='cancelled'&&($changes['status']??'')!=='cancelled')fail('Transfer cancelled.',409);$d=array_replace($d,$changes);query('UPDATE premium_items SET definition=? WHERE id=?',[json_encode($d),$id]);db()->commit();return $d;}catch(Throwable $e){db()->rollBack();throw $e;}
}
function drive_cancel(int $id,int $uid):void {$r=premium_own($id,$uid,'drive_transfer');if($r['definition']['status']==='completed')fail('This transfer is already complete.');$d=drive_update_transfer($id,$uid,['status'=>'cancelled']);query("UPDATE studio_tasks SET status='cancelled',finished_at=UTC_TIMESTAMP() WHERE id=? AND status='queued'",[$d['task_id']]);}
function drive_offset(array $r,int $size):int {$range=$r['headers']['range']??'';if($range==='')return 0;if(!preg_match('/^bytes=0-(\d+)$/D',$range,$m)||(int)$m[1]>=$size)fail('Google Drive returned an invalid upload offset.');return (int)$m[1]+1;}
function drive_upload(array $task):array {
    $uid=(int)$task['user_id'];$id=(int)json_decode($task['input'],true)['transfer_id'];$transfer=premium_own($id,$uid,'drive_transfer');$d=$transfer['definition'];$fp=null;
    try{if($d['status']==='cancelled'||(int)$d['task_id']!==(int)$task['id'])return ['cancelled'=>true];$connection=drive_connection($uid,(int)$d['drive_id'],$d['epoch']);$job=own('jobs',(int)$d['job_id'],$uid);if($job['status']!=='completed')fail('Export is unavailable.');$path=storage($job['output_path']);$size=filesize($path);$md5=hash_file('md5',$path);$d=drive_update_transfer($id,$uid,['status'=>'uploading','error'=>null]);
        $beat=function()use($id,$uid,$d,$task){$now=premium_own($id,$uid,'drive_transfer')['definition'];if($now['status']!=='uploading'||(int)$now['task_id']!==(int)$task['id'])fail('Transfer cancelled or replaced.');drive_connection($uid,(int)$d['drive_id'],$d['epoch']);query('UPDATE studio_tasks SET heartbeat_at=UTC_TIMESTAMP() WHERE id=?',[$task['id']]);};$beat();
        $fields='id,name,size,md5Checksum,webViewLink';$query="trashed = false and appProperties has { key='studioTransfer' and value='".$d['key']."' }";
        $existing=drive_check_response(drive_request($connection,'GET','https://www.googleapis.com/drive/v3/files?'.http_build_query(['q'=>$query,'fields'=>'files('.$fields.')','pageSize'=>1]),[],null,$beat));$finished=$existing['files'][0]??null;
        if(!$finished){
            $session=!empty($d['credential'])?secret_decrypt($d['credential']):null;$offset=0;
            if($session){$probe=drive_request($connection,'PUT',$session,['Content-Length: 0','Content-Range: bytes */'.$size],'',$beat);if(in_array($probe['status'],[200,201],true))$finished=$probe['body'];elseif($probe['status']===308)$offset=drive_offset($probe,$size);elseif(in_array($probe['status'],[404,410],true))$session=null;else drive_check_response($probe);}
            if(!$finished&&!$session){
                $folder=$connection['definition']['folder_id']??null;if(!$folder){$f=drive_check_response(drive_request($connection,'POST','https://www.googleapis.com/drive/v3/files?fields=id',['Content-Type: application/json'],json_encode(['name'=>'Watermark Studio','mimeType'=>'application/vnd.google-apps.folder']),$beat));$folder=$f['id']??fail('Google Drive did not create the folder.');$current=drive_connection($uid,(int)$connection['id'],$d['epoch']);$current['definition']['folder_id']=$folder;drive_save($current,$current['definition']);$connection=$current;}
                $ext=pathinfo($path,PATHINFO_EXTENSION);$mime=['mp4'=>'video/mp4','mkv'=>'video/x-matroska','png'=>'image/png'][$ext]??'application/octet-stream';$metadata=['name'=>$job['name'].' - '.$job['id'].'.'.$ext,'parents'=>[$folder],'appProperties'=>['studioTransfer'=>$d['key']]];
                $r=drive_request($connection,'POST','https://www.googleapis.com/upload/drive/v3/files?'.http_build_query(['uploadType'=>'resumable','fields'=>$fields]),['Content-Type: application/json','X-Upload-Content-Type: '.$mime,'X-Upload-Content-Length: '.$size],json_encode($metadata),$beat);drive_check_response($r);$session=$r['headers']['location']??'';$p=parse_url($session);if(($p['scheme']??'')!=='https'||($p['host']??'')!=='www.googleapis.com'||!str_starts_with($p['path']??'','/upload/')||isset($p['user'])||isset($p['pass'])||isset($p['port']))fail('Google Drive returned an unexpected upload destination.');$d=drive_update_transfer($id,$uid,['credential'=>secret_encrypt($session),'uploaded'=>0]);
            }
            if(!$finished){$fp=fopen($path,'rb');$retries=0;
                while(!$finished&&$offset<$size){$beat();fseek($fp,$offset);$chunk=fread($fp,min(8388608,$size-$offset));if($chunk===false||$chunk==='')fail('Could not read the local export.');$end=$offset+strlen($chunk)-1;
                    $r=drive_request($connection,'PUT',$session,['Content-Type: application/octet-stream','Content-Length: '.strlen($chunk),'Content-Range: bytes '.$offset.'-'.$end.'/'.$size],$chunk,$beat);unset($chunk);
                    if(in_array($r['status'],[200,201],true)){$finished=$r['body'];break;}
                    if($r['status']===308){$next=drive_offset($r,$size);if($next<=$offset||$next>$end+1)fail('Google Drive made no valid upload progress. Retry the transfer.');$offset=$next;$retries=0;drive_update_transfer($id,$uid,['uploaded'=>$offset]);continue;}
                    if(($r['status']===0||$r['status']===429||$r['status']>=500)&&$retries++<3){usleep(min(4,2**$retries)*250000);$probe=drive_request($connection,'PUT',$session,['Content-Length: 0','Content-Range: bytes */'.$size],'',$beat);if(in_array($probe['status'],[200,201],true)){$finished=$probe['body'];break;}if($probe['status']===308){$offset=drive_offset($probe,$size);continue;}}
                    drive_check_response($r);
                }
            }
        }
        if(!$finished||!preg_match('/^[a-zA-Z0-9_-]+$/D',$finished['id']??'')||(int)($finished['size']??-1)!==$size||!hash_equals($md5,strtolower($finished['md5Checksum']??'')))fail('Google Drive copy could not be verified. The local export was retained.');
        $url='https://drive.google.com/file/d/'.$finished['id'].'/view';drive_update_transfer($id,$uid,['status'=>'completed','uploaded'=>$size,'remote_id'=>$finished['id'],'web_url'=>$url,'md5'=>$md5,'credential'=>null]);premium_notify($uid,'Verified Google Drive copy ready: '.$job['name']);return ['transfer_id'=>$id,'job_id'=>$job['id'],'web_url'=>$url,'verified'=>true];
    }catch(Throwable $e){$current=premium_own($id,$uid,'drive_transfer')['definition'];if($current['status']==='cancelled')return ['cancelled'=>true];drive_update_transfer($id,$uid,['status'=>'failed','error'=>mb_substr($e->getMessage(),0,500)]);throw $e;}finally{if(is_resource($fp))fclose($fp);}
}
function drive_api(string $action,array $u,array $b):void {
    $uid=(int)$u['id'];switch($action){
        case 'drive.status':json_out(drive_status($uid));
        case 'drive.configure':drive_configure($uid,$b);json_out(['ok'=>true]);
        case 'drive.connect':json_out(['url'=>drive_begin($uid)]);
        case 'drive.auto':$item=drive_item($uid)??fail('Connect Google Drive first.');if(!empty($b['enabled']))$item=drive_connection($uid,(int)$item['id']);$d=$item['definition'];$d['auto_upload']=!empty($b['enabled']);drive_save($item,$d);json_out(['ok'=>true]);
        case 'drive.upload':$ids=array_values(array_unique(array_map('intval',$b['job_ids']??[])));if(!$ids||count($ids)>150)fail('Choose 1–150 completed exports.');foreach($ids as $id){$j=own('jobs',$id,$uid);if($j['status']!=='completed')fail('Choose completed exports.');}$queued=[];foreach($ids as $id)$queued[]=drive_queue($uid,$id);json_out(['transfer_ids'=>$queued]);
        case 'drive.retry':$t=premium_own((int)$b['id'],$uid,'drive_transfer');json_out(['transfer_id'=>drive_queue($uid,(int)$t['definition']['job_id'])]);
        case 'drive.cancel':drive_cancel((int)$b['id'],$uid);json_out(['ok'=>true]);
        case 'drive.disconnect':$item=drive_item($uid)??fail('Google Drive is not configured.');$d=$item['definition'];$s=json_decode(secret_decrypt($d['credential']),true);$d['credential']=secret_encrypt(json_encode(['client_secret'=>$s['client_secret']]));$d['connected']=false;$d['auto_upload']=false;unset($d['folder_id']);drive_save($item,$d);foreach(query("SELECT id,definition FROM premium_items WHERE user_id=? AND kind='drive_transfer'",[$uid])->fetchAll() as $t)if(in_array(json_decode($t['definition'],true)['status'],['queued','uploading'],true))drive_cancel((int)$t['id'],$uid);unset($_SESSION['drive_oauth']);json_out(['ok'=>true]);
        default:fail('Unknown Google Drive action.',404);
    }
}
