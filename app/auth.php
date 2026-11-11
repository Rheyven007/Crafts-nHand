<?php
declare(strict_types=1);
function fail(string $message,int $status=422): never { throw new ApiError($message,$status); }
class ApiError extends RuntimeException { public function __construct(string $message,public int $status=422){parent::__construct($message);} }
function actor(): array {
    $u=one('SELECT id,name,email,role,active FROM users WHERE id=?',[$_SESSION['user_id']??0]);
    if(!$u || !$u['active']) fail('Please sign in.',401); return $u;
}
function role(array $roles): array { $u=actor(); if(!in_array($u['role'],$roles,true)) fail('This action is not allowed for your role.',403); return $u; }
function required(array $d,string $key,int $max=500): string { $v=trim((string)($d[$key]??'')); if($v==='' || mb_strlen($v)>$max) fail("Provide a valid $key (up to $max characters)."); return $v; }
function integer(mixed $v,int $min=0,int $max=1000000): int { if(filter_var($v,FILTER_VALIDATE_INT)===false || (int)$v<$min || (int)$v>$max) fail('Invalid quantity or amount.'); return (int)$v; }
function audit(string $action,string $entity,array $changes=[],string $result='success'): void {
    $u=isset($_SESSION['user_id'])?one('SELECT id,role FROM users WHERE id=?',[$_SESSION['user_id']]):null;
    query('INSERT INTO audit(actor_id,role,action,entity,result,changes) VALUES(?,?,?,?,?,?)',[$u['id']??null,$u['role']??'guest',$action,$entity,$result,json_encode($changes)]);
}
function ownedOrder(int $id,bool $lock=false): array {
    $u=actor(); $o=one('SELECT * FROM orders WHERE id=?'.($lock?' FOR UPDATE':''),[$id]); if(!$o) fail('Order not found.',404);
    if($u['role']==='customer' && (int)$o['user_id']!== (int)$u['id']) fail('Order not found.',404);
    if($u['role']==='system') fail('Operational customer details are restricted.',403);
    if($u['role']==='express' && $o['status']!=='awaiting_confirmation' && (int)$o['courier_id']!==(int)$u['id'] && $o['status']!=='ready') fail('Job is not assigned to you.',403);
    return $o;
}

function localQuickSignInAvailable(): bool {
    $c=require __DIR__.'/config.php';
    $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
    return !empty($c['local_quick_signin']) && in_array($host,['localhost','127.0.0.1','::1'],true) && in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
}
