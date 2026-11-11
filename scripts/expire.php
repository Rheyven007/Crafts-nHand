<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
require __DIR__.'/../app/services/jobs.php';
require __DIR__.'/../app/services/commerce.php';
// Execute every minute. Order locks make competing cancellation/confirmation safe.
function expireOrders(): int {
$count=0;
foreach(rows("SELECT id FROM orders WHERE status='awaiting_confirmation' AND created_at<UTC_TIMESTAMP()-INTERVAL 24 HOUR") as $candidate){
 $changed=tx(function()use($candidate){$o=one('SELECT * FROM orders WHERE id=? FOR UPDATE',[$candidate['id']]);if($o['status']!=='awaiting_confirmation'||strtotime($o['created_at'].' UTC')>time()-86400)return false;
 foreach(rows('SELECT * FROM order_items WHERE order_id=? ORDER BY variant_id',[$o['id']]) as $i)query('UPDATE variants SET reserved=reserved-? WHERE id=?',[$i['quantity'],$i['variant_id']]);
 query("UPDATE orders SET status='expired',updated_at=UTC_TIMESTAMP() WHERE id=?",[$o['id']]);query("INSERT INTO events(order_id,actor_id,action,note) VALUES(?,?,'expired','Unconfirmed order expired after 24 hours.')",[$o['id'],$o['user_id']]);query('INSERT INTO notifications(user_id,message) VALUES(?,?)',[$o['user_id'],$o['reference'].': expired']);queueMail((int)$o['user_id'],'Order '.$o['reference'].' expired','Your unconfirmed order expired after 24 hours. Please visit the store to place a new order if still needed.');query("INSERT INTO audit(role,action,entity,result,changes) VALUES('system','expiry',?,'success','{}')",['order:'.$o['id']]);return true;
 });$count+=(int)$changed;
}
return $count;
}
$count=runJob('expiry',fn()=>expireOrders());
echo "Expired $count orders.\n";
