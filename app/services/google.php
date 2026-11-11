<?php
declare(strict_types=1);
function googleLogin(array $d): array {
    rateLimit('google-login',20);
    $config=require __DIR__.'/../config.php';
    if(!$config['google_client_id'])fail('Google sign-in is not configured.',503);
    $autoload=__DIR__.'/../../vendor/autoload.php';
    if(!is_file($autoload))fail('Google sign-in is temporarily unavailable.',503);
    require_once $autoload;
    $client=new Google\Client(['client_id'=>$config['google_client_id']]);
    try{$claims=$client->verifyIdToken(required($d,'credential',12000));}catch(Throwable $e){fail('Google sign-in could not be verified. Please try again.',401);}
    if(!$claims||empty($claims['sub'])||empty($claims['email_verified'])||empty($claims['email']))fail('Use a verified Google account.',401);
    $u=one('SELECT * FROM users WHERE google_sub=?',[$claims['sub']]);
    if(!$u){
        // Never silently link an existing password or privileged account by email.
        if(one('SELECT id FROM users WHERE email=?',[$claims['email']]))fail('An account already uses this email. Sign in with your password.',409);
        $name=mb_substr(trim((string)($claims['name']??'Google customer')),0,100);
        query('INSERT INTO users(name,email,password,google_sub) VALUES(?,?,?,?)',[$name,$claims['email'],password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),$claims['sub']]);
        $u=one('SELECT * FROM users WHERE id=?',[(int)db()->lastInsertId()]);
    }
    if(!$u['active']||$u['role']!=='customer'||$u['is_guest'])fail('This account cannot use Google sign-in.',403);
    session_regenerate_id(true);$_SESSION['user_id']=(int)$u['id'];$_SESSION['auth_version']=(int)$u['auth_version'];
    mergeGuestCart((int)$u['id']);$_SESSION['csrf']=bin2hex(random_bytes(32));audit('google_login','user:'.$u['id']);return ['ok'=>true];
}
