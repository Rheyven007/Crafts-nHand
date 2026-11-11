<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
$c=require __DIR__.'/../app/commerce-config.php';
if(!$c['mail_enabled']||!filter_var($c['mail_from'],FILTER_VALIDATE_EMAIL))exit("Configure CNH_MAIL_ENABLED and a valid CNH_MAIL_FROM plus your host mail transport.\n");
// Single worker lock. mail() must be backed by a configured authenticated host MTA.
$lock=fopen(__DIR__.'/../storage/mail-worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit("Worker already running.\n");
foreach(rows("SELECT a.*,u.email,u.contact_email,u.is_guest,p.name FROM stock_alerts a JOIN users u ON u.id=a.user_id JOIN variants v ON v.id=a.variant_id JOIN products p ON p.id=v.product_id WHERE a.sent_at IS NULL AND v.on_hand>v.reserved AND p.status='published' AND u.active=1") as $a){
 tx(function()use($a){query('INSERT INTO mail_outbox(recipient,subject,body) VALUES(?,?,?)',[$a['is_guest']?$a['contact_email']:$a['email'],'Back in stock: '.$a['name'],'The item you followed is available again. Stock is not reserved; visit the store to check availability.']);query('UPDATE stock_alerts SET sent_at=UTC_TIMESTAMP() WHERE user_id=? AND variant_id=?',[$a['user_id'],$a['variant_id']]);});
}
foreach(rows("SELECT * FROM mail_outbox WHERE status='queued' AND attempts<5 ORDER BY id LIMIT 50") as $m){
 $ok=false;try{$ok=mail($m['recipient'],'=?UTF-8?B?'.base64_encode($m['subject']).'?=',$m['body'],['From'=>$c['mail_from'],'Content-Type'=>'text/plain; charset=UTF-8']);}catch(Throwable $e){}
 query("UPDATE mail_outbox SET attempts=attempts+1,status=?,sent_at=IF(?=1,UTC_TIMESTAMP(),NULL),last_error=? WHERE id=?",[$ok?'sent':($m['attempts']>=4?'failed':'queued'),$ok?1:0,$ok?null:'Mail transport rejected the message',$m['id']]);
}
query('DELETE FROM access_tokens WHERE expires_at<UTC_TIMESTAMP()-INTERVAL 1 DAY');query('DELETE FROM rate_limits WHERE started_at<UTC_TIMESTAMP()-INTERVAL 1 DAY');
echo "Mail queue processed. Transport acceptance does not guarantee inbox delivery.\n";
