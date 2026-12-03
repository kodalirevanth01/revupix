<?php
declare(strict_types=1);
function session_register(array $user):void {
    $_SESSION['auth_version']=(int)($user['auth_version']??1);$_SESSION['v3_registered']=true;
    query('INSERT INTO studio_sessions(token,user_id,label,ip) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE last_at=UTC_TIMESTAMP()', [hash('sha256',session_id()),$user['id'],mb_substr($_SERVER['HTTP_USER_AGENT']??'Browser',0,200),$_SERVER['REMOTE_ADDR']??'']);
}
function session_valid(array $u):bool {
    if((int)($_SESSION['auth_version']??1)!==(int)$u['auth_version'])return false;
    if(empty($_SESSION['v3_registered']))session_register($u);
    $token=hash('sha256',session_id());$row=one('SELECT user_id FROM studio_sessions WHERE token=?',[$token]);
    if(!$row||(int)$row['user_id']!==(int)$u['id'])return false;
    query('UPDATE studio_sessions SET last_at=UTC_TIMESTAMP() WHERE token=? AND last_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)',[$token]);return true;
}
function base32_decode(string $s):string {$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split(strtoupper($s)) as $c){$i=strpos($alphabet,$c);if($i===false)fail('Invalid authenticator secret.');$bits.=str_pad(decbin($i),5,'0',STR_PAD_LEFT);} $out='';foreach(str_split($bits,8) as $b)if(strlen($b)===8)$out.=chr(bindec($b));return $out;}
function totp_code(string $secret,int $step):string {$mac=hash_hmac('sha1',pack('N2',0,$step),base32_decode($secret),true);$offset=ord($mac[19])&15;$n=unpack('N',substr($mac,$offset,4))[1]&0x7fffffff;return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);}
function secret_encrypt(string $s):string {$key=hex2bin(trim(file_get_contents(ROOT.'/config/auth.key')));$nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return base64_encode($nonce.sodium_crypto_secretbox($s,$nonce,$key));}
function secret_decrypt(string $s):string {$raw=base64_decode($s,true);$key=hex2bin(trim(file_get_contents(ROOT.'/config/auth.key')));$plain=sodium_crypto_secretbox_open(substr($raw,24),substr($raw,0,24),$key);if($plain===false)throw new RuntimeException('Authenticator configuration could not be read.');return $plain;}
function recovery_consume(int $uid,string $code):bool {
    db()->beginTransaction();try{$u=one('SELECT recovery_codes FROM users WHERE id=? FOR UPDATE',[$uid]);$codes=json_decode($u['recovery_codes']??'[]',true);$found=false;
    foreach($codes as $i=>$hash)if(hash_equals($hash,hash('sha256',strtoupper(trim($code))))){unset($codes[$i]);$found=true;break;}
    if($found)query('UPDATE users SET recovery_codes=? WHERE id=?',[json_encode(array_values($codes)),$uid]);db()->commit();return $found;}catch(Throwable $e){db()->rollBack();throw $e;}
}
function auth_factor(array $u,string $code):bool {
    if(empty($u['totp_secret']))return true;
    if(preg_match('/^\d{6}$/D',$code)){$secret=secret_decrypt($u['totp_secret']);$step=(int)floor(time()/30);for($s=$step-1;$s<=$step+1;$s++)if(hash_equals(totp_code($secret,$s),$code)){return query('UPDATE users SET totp_last=? WHERE id=? AND totp_last<?',[$s,$u['id'],$s])->rowCount()===1;}}
    return recovery_consume((int)$u['id'],$code);
}
function require_password(int $uid,array $b):array {$u=one('SELECT * FROM users WHERE id=?',[$uid]);if(!password_verify((string)($b['password']??''),$u['password_hash']))fail('Current password is incorrect.',403);return $u;}
function rate_check(string $scope,int $limit=8):string {$key=hash('sha256',$scope.'|'.($_SERVER['REMOTE_ADDR']??''));$r=one('SELECT failures FROM login_attempts WHERE key_hash=? AND last_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)',[$key]);if(($r['failures']??0)>=$limit)fail('Too many attempts. Try again in 15 minutes.',429);query('INSERT INTO login_attempts(key_hash,failures,last_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE failures=IF(last_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),1,failures+1),last_at=UTC_TIMESTAMP()',[$key]);return $key;}
