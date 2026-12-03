<?php
declare(strict_types=1);
require_once __DIR__.'/saas-owner.php';
require_once __DIR__.'/saas-config.php';
require_once __DIR__.'/cloud-storage.php';

$owner=owner_only();
if($action==='admin.saas.state'){
    $data=saas_owner_state((int)$owner['id']);
    json_response($data+[
        'is_owner'=>true,'settings'=>saas_safe_settings(),
        'plans'=>sql('SELECT id,name,kind,active,price_minor,currency,max_seats,monthly_videos,per_seat FROM plans ORDER BY id')->fetchAll(),
        'cloud'=>cloud_storage_admin_state(),
        'theme'=>['default'=>setting('saas_theme','midnight')],
        'readiness'=>release_checks(),'runtime'=>saas_runtime_state(),
    ]);
}
if(str_starts_with($action,'admin.saas.cloud.')){
    $data=in_array($action,['admin.saas.cloud.state','admin.saas.cloud.jobs'],true)?[]:input();
    if($data||!in_array($action,['admin.saas.cloud.state','admin.saas.cloud.jobs'],true))require_password($data);
    json_response(cloud_storage_admin_action($action,$owner,$data));
}
if($action==='admin.saas.settings.save')json_response(saas_save_settings(input()));
if($action==='admin.saas.runtime.save')json_response(saas_runtime_save(input()));
if($action==='admin.saas.email.test')json_response(saas_send_test_email(input()));
if($action==='admin.saas.payment.check'){
    $data=input();require_password($data);
    json_response(['ok'=>true,'plans'=>check_gateway_plans((string)($data['provider']??''))]);
}
json_response(saas_owner_action($action,$owner,input()));
