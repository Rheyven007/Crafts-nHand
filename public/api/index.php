<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
session_name('cnh_session');
$sessionPath=__DIR__.'/../../storage/sessions';
if(!is_dir($sessionPath))mkdir($sessionPath,0700,true);
session_save_path($sessionPath);
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','path'=>'/']);
ini_set('session.use_strict_mode','1');session_start();
require __DIR__.'/../../app/database.php';
require __DIR__.'/../../app/auth.php';
require __DIR__.'/../../app/services/workflows.php';
require __DIR__.'/../../app/handlers/api.php';
try {
    if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
    $method=$_SERVER['REQUEST_METHOD']; $path='/'.trim((string)($_GET['path']??''),'/');
    $d=[];
    if($method!=='GET') {
        if(!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail('Session expired. Refresh and try again.',419);
        if((int)($_SERVER['CONTENT_LENGTH']??0)>3500000)fail('Request is too large.',413);
        if(str_contains($_SERVER['CONTENT_TYPE']??'','application/json')){$d=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);if(!is_array($d))fail('Invalid request.');} else $d=$_POST;
    }
    $result=route($method,$path,$d);
    echo json_encode(['data'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch(ApiError $e){try{if(($method??'GET')!=='GET')audit('request_rejected',substr($path??'request',0,80),[],(string)$e->status);}catch(Throwable $ignored){}http_response_code($e->status);echo json_encode(['error'=>$e->getMessage()]);}
catch(JsonException $e){http_response_code(400);echo json_encode(['error'=>'Invalid JSON request.']);}
catch(Throwable $e){
    try{query('INSERT INTO failures(code) VALUES(?)',['internal_error']);}catch(Throwable $ignored){}
    error_log('CNH internal failure: '.get_class($e).' code='.$e->getCode().' driver='.($e instanceof PDOException?($e->errorInfo[1]??'unknown'):'n/a').' at '.basename($e->getFile()).':'.$e->getLine());http_response_code(500);echo json_encode(['error'=>'The service is temporarily unavailable. Please try again or contact the store.']);
}
