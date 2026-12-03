<?php
declare(strict_types=1);
function client_link(string $token):array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))fail('Review link is invalid.',404);
    return one('SELECT l.* FROM client_links l JOIN users u ON u.id=l.user_id WHERE l.token_hash=? AND l.revoked=0 AND l.expires_at>UTC_TIMESTAMP() AND u.active=1',[hash('sha256',$token)])??fail('This review link has expired or was revoked.',404);
}
function client_access(string $token):array {
    $link=client_link($token);if($link['password_hash']&&!isset($_SESSION['client_grants'][$link['id']]))fail('Enter the review password.',401);return $link;
}
function client_jobs(array $link):array {
    $out=[];foreach(json_decode($link['job_ids'],true) as $id){$j=own('jobs',(int)$id,(int)$link['user_id']);if($j['status']!=='completed')fail('A review export is unavailable.',404);$out[]=['id'=>$j['id'],'name'=>$j['name'],'metadata'=>json_decode($j['output_metadata'],true),'path'=>$j['output_path']];}return $out;
}
