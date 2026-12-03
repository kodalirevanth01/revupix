<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
try{
    $headers=function_exists('getallheaders')?array_change_key_case(getallheaders(),CASE_LOWER):[];
    $authorization=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??$headers['authorization']??'';
    if(!preg_match('/^Bearer (wms_[a-f0-9]{64})$/D',$authorization,$m))fail('A bearer API token is required.',401);
    $token=one('SELECT t.*,u.active FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP()',[hash('sha256',$m[1])]);if(!$token||!$token['active'])fail('API token is expired or revoked.',401);
    $map=['state'=>'read','batch.state'=>'read','batch.run'=>'read','premium.analysis'=>'read','upload.begin'=>'upload','upload.chunk'=>'upload','upload.finish'=>'upload','upload.abort'=>'upload','batch.save'=>'batch','batch.apply'=>'export','batch.cancel'=>'export','batch.retry'=>'export','premium.preview'=>'export','premium.archive'=>'export'];$action=$_GET['action']??'state';$scope=$map[$action]??fail('This action is not exposed by API v1.',403);if(!in_array($scope,json_decode($token['scopes'],true),true))fail('The API token lacks the required '.$scope.' scope.',403);
    $canonical=platform_query('SELECT u.active,u.session_version FROM users u JOIN suite_accounts s ON s.user_id=u.id WHERE s.brand_user_id=?',[$token['user_id']])->fetch();if(!$canonical||!$canonical['active']||(int)$canonical['session_version']!==(int)$token['suite_version'])fail('API key is expired or revoked.',401);$GLOBALS['suite_api_verified']=true;
    $GLOBALS['api_user']=one('SELECT id,name,email,role,active,created_at FROM users WHERE id=?',[$token['user_id']]);query('UPDATE api_tokens SET last_at=UTC_TIMESTAMP() WHERE id=?',[$token['id']]);audit('api.request',$action,(int)$token['user_id']);
    require __DIR__.'/api.php';
}catch(AppError $e){json_out(['error'=>$e->getMessage()],$e->getCode()?:400);}catch(Throwable $e){error_log((string)$e);json_out(['error'=>'API request failed.'],500);}
