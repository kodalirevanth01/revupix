<?php
declare(strict_types=1);
require_once __DIR__.'/r03-entitlements.php';

function r03_integer(mixed $value,int $min,int $max,string $label):int {
    if(is_bool($value)||!is_scalar($value)||($n=filter_var($value,FILTER_VALIDATE_INT))===false||$n<$min||$n>$max)fail($label.' must be a whole number from '.$min.' to '.$max.'.');
    return $n;
}
function r03_search(mixed $value):string {
    if(!is_string($value))fail('Invalid search.');
    return mb_substr(trim($value),0,100);
}
function r03_like(string $value):string {
    return '%'.strtr($value,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
}
function r03_directory(array $query):array {
    owner_only();
    $kind=$query['kind']??'accounts';
    if(!in_array($kind,['accounts','organizations'],true))fail('Choose a directory.');
    $term=r03_search($query['q']??'');
    $filter=$query['filter']??'all';
    $size=r03_integer($query['size']??25,10,100,'Page size');
    $page=r03_integer($query['page']??1,1,10000000,'Page');
    $where=[];$params=[];
    if($kind==='accounts'){
        $from=' FROM users u LEFT JOIN organizations o ON o.id=u.org_id LEFT JOIN plans p ON p.id=u.manual_plan_id';
        if(!empty($query['organization_id'])){$where[]='u.org_id=?';$params[]=r03_integer($query['organization_id'],1,PHP_INT_MAX,'Organization ID');}
        if($term!==''){
            $like=r03_like($term);
            $where[]="(u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR o.name LIKE ? ESCAPE '!' OR CAST(u.id AS CHAR)=?)";
            array_push($params,$like,$like,$like,$term);
        }
        $filters=[
            'all'=>'1=1','active'=>'u.active=1','suspended'=>'u.active=0',
            'creator'=>"u.role='user' AND u.org_id IS NULL",
            'organization_owner'=>"u.role='user' AND o.owner_id=u.id",
            'organization_creator'=>"u.role='user' AND o.id IS NOT NULL AND o.owner_id<>u.id",
            'staff'=>"u.role='admin'",
            'grant'=>"u.manual_plan_id IS NOT NULL AND u.manual_granted_at IS NOT NULL AND (u.manual_plan_until IS NULL OR u.manual_plan_until>UTC_TIMESTAMP())"
        ];
        if(!is_string($filter)||!isset($filters[$filter]))fail('Invalid account filter.');
        $where[]=$filters[$filter];
        $select="SELECT u.id,u.name,u.email,u.role,u.active,u.is_owner,u.org_id,u.email_verified_at,u.created_at,u.video_limit,u.retained_videos_override,u.free_ip_exempt,u.storage_limit,u.manual_plan_id,u.manual_plan_until,u.manual_granted_at,u.manual_reason,o.name AS organization_name,o.owner_id AS organization_owner,p.name AS grant_plan,p.monthly_videos AS grant_videos,p.slug AS grant_slug,p.max_video_seconds AS grant_seconds,p.max_video_dimension AS grant_dimension,p.max_concurrent AS grant_concurrent,
        (SELECT COALESCE(SUM(COALESCE(m.source_bytes,0)+COALESCE(m.output_bytes,0)),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=u.id) AS cleanup_bytes";
        $order='u.id DESC';
    }else{
        $from=' FROM organizations o LEFT JOIN users u ON u.id=o.owner_id LEFT JOIN plans p ON p.id=o.manual_plan_id';
        if($term!==''){
            $like=r03_like($term);
            $where[]="(o.name LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR CAST(o.id AS CHAR)=?)";
            array_push($params,$like,$like,$like,$term);
        }
        $filters=['all'=>'1=1','grant'=>"o.manual_plan_id IS NOT NULL AND o.manual_granted_at IS NOT NULL AND (o.manual_plan_until IS NULL OR o.manual_plan_until>UTC_TIMESTAMP())"];
        if(!is_string($filter)||!isset($filters[$filter]))fail('Invalid organization filter.');
        $where[]=$filters[$filter];
        $select="SELECT o.id,o.name,o.owner_id,o.seat_limit,o.created_at,o.manual_plan_id,o.manual_plan_until,o.manual_granted_at,o.manual_reason,u.name AS owner_name,u.email AS owner_email,p.name AS grant_plan,p.monthly_videos AS grant_videos,p.slug AS grant_slug,p.max_video_seconds AS grant_seconds,p.max_video_dimension AS grant_dimension,p.max_concurrent AS grant_concurrent,
        (SELECT COUNT(*) FROM users m WHERE m.org_id=o.id) AS member_count,
        (SELECT COUNT(DISTINCT LOWER(i.email)) FROM invitations i WHERE i.org_id=o.id AND i.used_at IS NULL AND i.expires_at>UTC_TIMESTAMP() AND NOT EXISTS(SELECT 1 FROM users m WHERE m.org_id=o.id AND LOWER(m.email)=LOWER(i.email))) AS pending_count";
        $order='o.id DESC';
    }
    $from.=' WHERE '.implode(' AND ',$where);
    $total=(int)sql('SELECT COUNT(*)'.$from,$params)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);$offset=($page-1)*$size;
    $rows=sql($select.$from.' ORDER BY '.$order." LIMIT $size OFFSET $offset",$params)->fetchAll();
    foreach($rows as &$row){
        $row['grant_active']=!empty($row['manual_plan_id'])&&!empty($row['manual_granted_at'])&&(empty($row['manual_plan_until'])||strtotime($row['manual_plan_until'].' UTC')>time());
        if($kind==='organizations')$row['effective_seats']=organization_capacity($row);
    }unset($row);
    return ['kind'=>$kind,'q'=>$term,'filter'=>$filter,'page'=>$page,'pages'=>$pages,'size'=>$size,'total'=>$total,'rows'=>$rows];
}
function r03_overview():array {
    owner_only();
    $accounts=sql("SELECT COUNT(*) AS total,COALESCE(SUM(active=1),0) AS active,COALESCE(SUM(active=0),0) AS suspended,COALESCE(SUM(role='user' AND org_id IS NULL),0) AS creators,COALESCE(SUM(role='user' AND org_id IS NOT NULL),0) AS organization_creators FROM users")->fetch();
    $cleanup=sql("SELECT COALESCE(SUM(status='queued'),0) AS queued,COALESCE(SUM(status='running'),0) AS running,COALESCE(SUM(status='done'),0) AS completed,COALESCE(SUM(status='failed'),0) AS failed FROM jobs WHERE type='render'")->fetch();
    $brand=sql("SELECT COALESCE(SUM(status='queued'),0) AS queued,COALESCE(SUM(status='processing'),0) AS running,COALESCE(SUM(status='completed'),0) AS completed,COALESCE(SUM(status='failed'),0) AS failed FROM brand_jobs")->fetch();
    $invoices=sql("SELECT currency,SUM(GREATEST(amount_paid-refunded_amount,0)) AS net_minor,COUNT(*) AS invoices FROM billing_invoices WHERE amount_paid>0 GROUP BY currency ORDER BY currency")->fetchAll();
    $events=sql("SELECT a.id,a.event,a.created_at,u.name AS actor FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 20")->fetchAll();
    $grantCount=0;foreach(['users','organizations'] as $table)$grantCount+=(int)sql("SELECT COUNT(*) FROM $table WHERE manual_plan_id IS NOT NULL AND manual_granted_at IS NOT NULL AND (manual_plan_until IS NULL OR manual_plan_until>UTC_TIMESTAMP())")->fetchColumn();
    $paths=[];foreach(['php','python','ffmpeg','ffprobe'] as $key){$value=(string)cfg($key);$paths[$key]=['path'=>$value,'present'=>$value!==''&&is_file($value)];}
    $heartbeat=(int)sql("SELECT value FROM brand_settings WHERE name='worker_heartbeat'")->fetchColumn();
    return ['accounts'=>$accounts,'organizations'=>(int)sql('SELECT COUNT(*) FROM organizations')->fetchColumn(),'grants'=>$grantCount,'cleanup'=>$cleanup,'brand'=>$brand,
        'revenue'=>$invoices,'events'=>$events,'disk_free'=>disk_free_space(ROOT.'/storage'),'disk_total'=>disk_total_space(ROOT.'/storage'),
        'support_open'=>(int)sql("SELECT COUNT(*) FROM support_tickets WHERE status<>'closed'")->fetchColumn(),'email_failed'=>(int)sql("SELECT COUNT(*) FROM notifications WHERE email_state='failed'")->fetchColumn(),
        'workers'=>['cleanup_online'=>worker_online(),'branding_online'=>$heartbeat>0&&time()-$heartbeat<20,'cleanup_slots'=>1,'brand_slots'=>max(1,min(4,(int)(sql("SELECT value FROM brand_settings WHERE name='premium_workers'")->fetchColumn()?:2))),'encoder_threads'=>(int)setting('worker_threads',4),'minimum_free_gb'=>(int)setting('minimum_free_gb',1),'paused'=>(bool)setting('queue_paused',false),'retry_limit'=>(int)setting('job_retry_limit',2)],
        'paths'=>$paths,'theme'=>setting('saas_theme','midnight'),'readiness'=>release_checks()];
}
function r03_new_password():string{return 'Rv!'.bin2hex(random_bytes(18));}
function r03_occupied(int $orgId):array {
    $members=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$orgId])->fetchColumn();
    $pending=(int)sql("SELECT COUNT(DISTINCT LOWER(i.email)) FROM invitations i WHERE i.org_id=? AND i.used_at IS NULL AND i.expires_at>UTC_TIMESTAMP() AND NOT EXISTS(SELECT 1 FROM users u WHERE u.org_id=i.org_id AND LOWER(u.email)=LOWER(i.email))",[$orgId])->fetchColumn();
    return [$members,$pending];
}
function r03_create_account(int $ownerId,array $d):array{
    $type=$d['workspace']??'creator';if(!in_array($type,['creator','organization','member'],true))fail('Choose an account type.');
    $password=r03_new_password();
    [$name,$email,$hash]=user_fields(['name'=>$d['name']??'','email'=>$d['email']??'','password'=>$password]);
    $verified=($d['verified']??false)===true;
    $orgId=null;$orgName=null;
    db()->beginTransaction();
    try{
        if($type==='member'){
            $orgId=r03_integer($d['organization_id']??0,1,PHP_INT_MAX,'Organization ID');
            $org=sql('SELECT * FROM organizations WHERE id=? FOR UPDATE',[$orgId])->fetch();if(!$org)fail('Organization not found.',404);
            [$members,$pending]=r03_occupied($orgId);
            if($members+$pending>=organization_capacity($org))fail('All organization seats are occupied or reserved for invitations.',409);
            if(sql('SELECT id FROM invitations WHERE org_id=? AND LOWER(email)=? AND used_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1',[$orgId,$email])->fetch())fail('This email already has an active invitation. Ask the recipient to accept it.',409);
            $orgName=$org['name'];
        }
        sql("INSERT INTO users(name,email,password,role,active,email_verified_at,org_id) VALUES(?,?,?,'user',1,?,?)",[$name,$email,$hash,$verified?gmdate('Y-m-d H:i:s'):null,$orgId]);
        $id=(int)db()->lastInsertId();
        if($type==='organization'){
            $orgName=clean_name((string)($d['organization_name']??''),150);if($orgName==='')fail('Enter an organization name.');
            sql('INSERT INTO organizations(name,owner_id) VALUES(?,?)',[$orgName,$id]);$orgId=(int)db()->lastInsertId();
            sql('UPDATE users SET org_id=? WHERE id=?',[$orgId,$id]);
        }
        audit('r03.account.created',['user'=>$id,'workspace'=>$type,'organization'=>$orgId,'verified'=>$verified],$ownerId);
        db()->commit();
        return ['ok'=>true,'id'=>$id,'email'=>$email,'password'=>$password,'organization_id'=>$orgId,'organization_name'=>$orgName];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r03_manage_account(int $ownerId,string $action,array $d):array{
    $id=r03_integer($d['id']??0,1,PHP_INT_MAX,'Account ID');
    if($id===$ownerId)fail('Manage your own sign-in in Account settings.',403);
    $lock=customer_lock($id);
    try{
        db()->beginTransaction();
        $u=sql('SELECT * FROM users WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$u)fail('Account not found.',404);
        if(!empty($u['is_owner']))fail('The SaaS owner account is protected.',403);
        $out=['ok'=>true];
        if($action==='status'){
            if(!isset($d['active'])||!is_bool($d['active']))fail('Choose active or suspended.');
            $active=$d['active'];
            if(!$active&&sql('SELECT id FROM organizations WHERE owner_id=? LIMIT 1',[$id])->fetch())fail('Transfer organization ownership before suspending its owner.',409);
            if((bool)$u['active']!==$active){
                sql('UPDATE users SET active=?,session_version=session_version+1 WHERE id=?',[(int)$active,$id]);
                sql('DELETE FROM api_tokens WHERE user_id=?',[$id]);
                sql("UPDATE account_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[$id]);
            }
            audit('r03.account.status',['user'=>$id,'active'=>$active],$ownerId);
        }elseif($action==='reset'){
            if(!$u['active'])fail('Reactivate this account before resetting its password.',409);
            $password=r03_new_password();
            sql('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$id]);
            sql('DELETE FROM api_tokens WHERE user_id=?',[$id]);
            sql("UPDATE account_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[$id]);
            audit('r03.account.password_reset',['user'=>$id],$ownerId);
            $out+=['email'=>$u['email'],'password'=>$password];
        }elseif($action==='limits'){
            $allowed=array_intersect_key($d,array_flip(['video_limit','unlimited_daily','retained_videos_override','free_ip_exempt','storage_gb','verified']));
            save_account_limits($u,$allowed);
        }else fail('Unknown account action.',404);
        db()->commit();return $out;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{customer_unlock($lock);}
}
function r03_grant(int $ownerId,array $d):array{
    $target=$d['target']??'';$mode=$d['mode']??'';
    if(!in_array($target,['user','organization'],true)||!in_array($mode,['finite','unlimited','revoke'],true))fail('Choose a valid grant action.');
    $id=r03_integer($d['id']??0,1,PHP_INT_MAX,'Recipient ID');
    $company=$target==='organization';$table=$company?'organizations':'users';
    $reason=trim((string)($d['reason']??''));if(mb_strlen($reason)<3||mb_strlen($reason)>500)fail('Enter a reason between 3 and 500 characters.');
    $holder=sql("SELECT * FROM $table WHERE id=?",[$id])->fetch();if(!$holder)fail('Recipient not found.',404);
    $members=$company?array_map('intval',sql('SELECT id FROM users WHERE org_id=? ORDER BY id',[$id])->fetchAll(PDO::FETCH_COLUMN)):[$id];
    if(!$members||count($members)>1000||in_array($ownerId,$members,true))fail('This recipient cannot be managed by this grant action.',409);
    $locks=[];
    try{
        foreach($members as $member)$locks[]=customer_lock($member);
        db()->beginTransaction();
        $holder=sql("SELECT * FROM $table WHERE id=? FOR UPDATE",[$id])->fetch();if(!$holder)fail('Recipient not found.',404);
        if($company){
            $current=array_map('intval',sql('SELECT id FROM users WHERE org_id=? ORDER BY id FOR UPDATE',[$id])->fetchAll(PDO::FETCH_COLUMN));
            if($current!==$members)fail('Organization membership changed. Refresh and try again.',409);
            if(sql("SELECT c.id FROM billing_changes c JOIN subscriptions s ON s.id=c.subscription_id WHERE s.org_id=? AND c.status IN ('requesting','scheduled','needs_action','awaiting_end','replacement_checkout') LIMIT 1",[$id])->fetch())fail('Resolve pending subscription changes first.',409);
        }elseif(!empty($holder['is_owner'])||$holder['role']!=='user'||$holder['org_id'])fail('Choose a personal creator, or grant access to their organization.',403);
        $pid=null;$until=null;$seats=1;$previous=(int)($holder['manual_plan_id']??0);
        if($mode==='revoke'){
            if(!$previous||!$holder['manual_granted_at'])fail('No complimentary access to revoke.',409);
        }else{
            $days=r03_integer($d['days']??0,0,3650,'Access days');
            $until=$days?gmdate('Y-m-d H:i:s',time()+86400*$days):null;
            $videos=$mode==='unlimited'?-1:r03_integer($d['videos']??1000,1,100000000,'Monthly videos');
            $seats=$company?r03_integer($d['seats']??5,1,1000,'Seats'):1;
            if($company){[$occupied,$pending]=r03_occupied($id);if($seats<$occupied+$pending)fail('Seats must cover existing members and outstanding invitations.',409);}
            $seconds=r03_integer($d['max_video_seconds']??3600,1,21600,'Video duration');
            $dimension=r03_integer($d['max_video_dimension']??3840,64,7680,'Video dimension');
            $concurrent=r03_integer($d['max_concurrent']??1,1,4,'Concurrent jobs');
            $slug='r03-complimentary-'.bin2hex(random_bytes(12));
            $name=$mode==='unlimited'?'Complimentary unlimited':'Complimentary monthly';
            sql("INSERT INTO plans(slug,name,kind,monthly_videos,price_minor,currency,max_seats,per_seat,active,max_video_seconds,max_video_dimension,max_concurrent) VALUES(?,?,?,?,0,'INR',?,0,0,?,?,?)",[$slug,$name,$company?'organization':'personal',$videos,$seats,$seconds,$dimension,$concurrent]);
            $pid=(int)db()->lastInsertId();
        }
        sql("UPDATE $table SET manual_plan_id=?,manual_plan_until=?,manual_granted_by=?,manual_reason=?,manual_granted_at=".($pid?'UTC_TIMESTAMP()':'NULL')." WHERE id=?",[$pid,$until,$pid?$ownerId:null,$pid?$reason:null,$id]);
        if($company)sql('UPDATE organizations SET manual_seats=? WHERE id=?',[$seats,$id]);
        refresh_entitlement($company?(int)$holder['owner_id']:$id,$company?$id:null);
        audit('r03.grant.'.$mode,['target'=>$target,'id'=>$id,'previous_plan'=>$previous,'plan'=>$pid,'until'=>$until,'seats'=>$seats,'reason'=>$reason],$ownerId);
        db()->commit();return ['ok'=>true,'mode'=>$mode,'until'=>$until];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{foreach(array_reverse($locks) as $key)customer_unlock($key);}
}
function r03_save_runtime(int $ownerId,array $d):array{
    if(!isset($d['paused'])||!is_bool($d['paused']))fail('Choose whether processing is paused.');
    $brand=r03_integer($d['brand_slots']??1,1,4,'Brand export workers');
    $threads=r03_integer($d['encoder_threads']??1,1,16,'Cleanup encoder threads');
    $minimum=r03_integer($d['minimum_free_gb']??1,0,10000,'Disk reserve (GB)');
    $retry=r03_integer($d['retry_limit']??2,1,5,'Retry attempts');
    db()->beginTransaction();try{
        put_setting('queue_paused',$d['paused']);put_setting('worker_threads',$threads);put_setting('minimum_free_gb',$minimum);put_setting('job_retry_limit',$retry);
        sql("INSERT INTO brand_settings(name,value) VALUES('premium_workers',?) ON DUPLICATE KEY UPDATE value=VALUES(value)",[(string)$brand]);
        audit('r03.runtime.saved',['paused'=>$d['paused'],'brand_slots'=>$brand,'encoder_threads'=>$threads,'minimum_free_gb'=>$minimum,'retry_limit'=>$retry],$ownerId);
        db()->commit();return ['ok'=>true];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r03_save_appearance(int $ownerId,array $d):array{
    $theme=$d['theme']??'';
    if(!in_array($theme,['paper','ivory','midnight'],true))fail('Choose a supported appearance.');
    db()->beginTransaction();try{
        put_setting('saas_theme',$theme);audit('r03.appearance.saved',['theme'=>$theme],$ownerId);
        db()->commit();return ['ok'=>true,'theme'=>$theme];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r03_dispatch(string $action):never{
    $owner=owner_only();$id=(int)$owner['id'];
    header('Cache-Control: no-store');
    if($action==='admin.r03.overview')json_response(r03_overview());
    if($action==='admin.r03.directory')json_response(r03_directory($_GET));
    $d=input();require_password($d);
    $result=match($action){
        'admin.r03.create'=>r03_create_account($id,$d),
        'admin.r03.status'=>r03_manage_account($id,'status',$d),
        'admin.r03.reset'=>r03_manage_account($id,'reset',$d),
        'admin.r03.limits'=>r03_manage_account($id,'limits',$d),
        'admin.r03.grant'=>r03_grant($id,$d),
        'admin.r03.runtime'=>r03_save_runtime($id,$d),
        'admin.r03.appearance'=>r03_save_appearance($id,$d),
        default=>throw new AppError('Unknown owner action.',404)
    };
    json_response($result);
}
