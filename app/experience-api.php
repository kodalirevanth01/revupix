<?php
declare(strict_types=1);
// Included only after authentication and the main CSRF/method guard.
if(str_starts_with($action,'security.'))json_response(security_action($action,$uid,$post?input():[]));
if($action==='notifications')json_response(notification_state($uid));
if($action==='notifications.read'){$d=input();sql('UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND (?=0 OR id=?)',[$uid,(int)($d['id']??0),(int)($d['id']??0)]);json_response(['ok'=>true]);}
if($action==='notifications.preference'){$d=input();sql('UPDATE users SET notify_email=? WHERE id=?',[!empty($d['email'])?1:0,$uid]);json_response(['ok'=>true]);}
if($action==='queue.state')json_response(queue_state($uid));
if($action==='batch.uploading'){$d=input();$b=own_batch((int)($d['id']??0),$uid);sql('UPDATE batches SET upload_open_until=? WHERE id=?',[!empty($d['active'])?gmdate('Y-m-d H:i:s',time()+7200):null,$b['id']]);json_response(['ok'=>true]);}
if($action==='project.save'){$d=input();$b=own_batch((int)($d['id']??0),$uid);$name=clean_name((string)($d['name']??''),120);$labels=$d['labels']??[];if(!$name||!is_array($labels)||count($labels)>8)fail('Enter a project name and up to eight labels.');$labels=array_values(array_unique(array_filter(array_map(fn($l)=>clean_name((string)$l,24),$labels))));sql('UPDATE batches SET name=?,labels_json=? WHERE id=?',[$name,json_encode($labels),$b['id']]);json_response(['ok'=>true]);}
if($action==='billing.invoices')json_response(['invoices'=>sql('SELECT i.id,i.provider,i.provider_invoice,i.amount_paid,i.amount_due,i.currency,i.status,i.period_start,i.period_end,i.hosted_url,i.refunded_amount,i.created_at FROM billing_invoices i JOIN subscriptions s ON s.id=i.subscription_id WHERE s.user_id=? ORDER BY i.id DESC LIMIT 100',[$uid])->fetchAll()]);
if(in_array($action,['support','support.ticket','support.create','support.reply'],true)){
 $staff=$u['role']==='admin'&&!empty($_GET['staff']);
 if($action==='support')json_response(['tickets'=>sql('SELECT t.id,t.subject,t.category,t.status,t.media_id,t.updated_at,u.name AS customer FROM support_tickets t JOIN users u ON u.id=t.user_id'.($staff?'':' WHERE t.user_id=?').' ORDER BY t.updated_at DESC LIMIT 100',$staff?[]:[$uid])->fetchAll(),'staff'=>$staff]);
 if($action==='support.ticket')json_response(support_ticket((int)($_GET['id']??0),$uid,$staff));
 if($action==='support.create')json_response(['id'=>create_ticket($uid,input())]);
 $d=input();$staff=$u['role']==='admin'&&!empty($d['staff']);$t=support_ticket((int)($d['id']??0),$uid,$staff);$body=trim((string)($d['body']??''));$status=(string)($d['status']??($staff?'waiting':'open'));if(mb_strlen($body)<1||mb_strlen($body)>5000||!in_array($status,['open','waiting','closed'],true))fail('Enter a reply up to 5,000 characters.');
 if((int)sql('SELECT COUNT(*) FROM support_messages WHERE author_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)',[$uid])->fetchColumn()>=10)fail('Please wait before posting another reply.',429);
 db()->beginTransaction();try{sql('INSERT INTO support_messages(ticket_id,author_id,is_staff,body) VALUES(?,?,?,?)',[$t['id'],$uid,$staff?1:0,$body]);$message=(int)db()->lastInsertId();sql('UPDATE support_tickets SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$status,$t['id']]);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
 if($staff)notify_user((int)$t['user_id'],'support:'.$message,'support','A reply to your support request',$t['subject'].': open Support to read the reply.','#support');audit('support.replied',['ticket'=>$t['id'],'staff'=>$staff],$uid);json_response(['ok'=>true]);
}
if(in_array($action,['admin.operations','admin.housekeeping','backup.pin','admin.email-retry'],true)){
 admin();if($action==='admin.operations')json_response(operations_snapshot());$d=input();require_password($d);
 if($action==='admin.housekeeping')json_response(['removed'=>cleanup_abandoned(),'retention'=>retention_sweep()]);
 if($action==='backup.pin'){owner_only();sql('UPDATE backups SET pinned=? WHERE id=?',[!empty($d['pinned'])?1:0,(int)($d['id']??0)]);json_response(['ok'=>true]);}
 if($action==='admin.email-retry'){sql("UPDATE notifications SET email_state='pending',email_attempts=0,email_next_at=NULL WHERE email_state='failed'");json_response(['ok'=>true]);}
}
