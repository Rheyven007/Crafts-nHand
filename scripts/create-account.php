<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
$name=trim((string)getenv('CNH_ACCOUNT_NAME'));$email=strtolower(trim((string)getenv('CNH_ACCOUNT_EMAIL')));$password=(string)getenv('CNH_ACCOUNT_PASSWORD');$role=(string)getenv('CNH_ACCOUNT_ROLE');
if(!$name||mb_strlen($name)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12||!in_array($role,['admin','system'],true)){
    fwrite(STDERR,"Set CNH_ACCOUNT_NAME, CNH_ACCOUNT_EMAIL, CNH_ACCOUNT_PASSWORD (12+ characters) and CNH_ACCOUNT_ROLE (admin or system).\n");exit(1);
}
if(one('SELECT id FROM users WHERE email=?',[$email])){fwrite(STDERR,"An account already uses that email.\n");exit(1);}
tx(function()use($name,$email,$password,$role){query('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);$id=(int)db()->lastInsertId();query("INSERT INTO audit(role,action,entity,result,changes) VALUES('system','account_provisioned',?,'success',?)",['user:'.$id,json_encode(['role'=>$role])]);});
echo "Account created.\n";
