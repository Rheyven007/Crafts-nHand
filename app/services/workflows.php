<?php
declare(strict_types=1);
require_once __DIR__.'/commerce.php';
function event(array $o,string $action,string $note='',?int $returnId=null): void {
    $u=actor(); query('INSERT INTO events(order_id,return_id,actor_id,action,note) VALUES(?,?,?,?,?)',[$o['id'],$returnId,$u['id'],$action,$note]);
    query('INSERT INTO notifications(user_id,message) VALUES(?,?)',[$o['user_id'],$o['reference'].': '.str_replace('_',' ',$action).($note?' — '.$note:'')]);
    audit($action,($returnId?'return:'.$returnId:'order:'.$o['id']));
    queueMail((int)$o['user_id'],'Order '.$o['reference'].' update',str_replace('_',' ',$action).($note?' — '.$note:'').'. View your order for details.');
}
function movement(int $variant,int $delta,string $kind,string $reason): void {
    query('INSERT INTO movements(variant_id,actor_id,delta,kind,reason) VALUES(?,?,?,?,?)',[$variant,actor()['id'],$delta,$kind,mb_substr($reason,0,500)]);
}
function addressData(array $d,bool $checkout=true): array {
    validatePhilippineAddress($d);
    $c=require __DIR__.'/../config.php'; if($checkout&&!$c['delivery_ready'])fail('Checkout is unavailable until the delivery zone and fee are configured.',503); $a=[];
    foreach(['recipient','phone','province','city','postal_code','street','barangay'] as $k) $a[$k]=required($d,$k,150);
    if(!preg_match('/^[+0-9 ()-]{7,25}$/',$a['phone'])) fail('Enter a valid phone number.');
    $a['country']='PH';$a['zone']=$c['zone'];
    if($checkout&&isset($d['zone'])&&$d['zone']!==$c['zone']) fail('This address is outside the configured delivery zone.');
    if($checkout)deliveryQuote($a);
    $a['landmark']=substr(trim((string)($d['landmark']??'')),0,200); $a['notes']=substr(trim((string)($d['notes']??'')),0,300); return $a;
}
function checkout(array $d): array {
    $u=role(['customer']);if(one('SELECT id FROM users WHERE id=? AND is_guest=1',[$u['id']]))fail('Sign in with a customer account to place orders.',403); $settings=commerceConfig();$base=require __DIR__.'/../config.php';if(!$base['demo']&&(!$settings['privacy']||!$settings['terms']||!$settings['returns_policy']))fail('The store is still completing its shopping policies. Please contact support.',503); $key=required($d,'key',100); $a=addressData($d); $items=$d['items']??[];
    if(!is_array($items)||!count($items)||count($items)>50) fail('Your cart must contain 1–50 variants.');
    $buyNow=($d['buy_now']??false)===true;$quote=deliveryQuote($a);
    return tx(function()use($u,$key,$a,$items,$buyNow,$quote){
        // Serialize checkouts for one customer, including idempotency lookup.
        query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);
        if($old=one('SELECT * FROM orders WHERE user_id=? AND checkout_key=?',[$u['id'],$key])) return $old;
        $cart=[]; foreach($items as $i){$id=integer($i['variant_id']??0,1);$cart[$id]=($cart[$id]??0)+integer($i['quantity']??0,1,99);} ksort($cart);
        $lines=[];$subtotal=0;
        foreach($cart as $id=>$qty){$v=one('SELECT v.*,p.name AS product_name,p.status FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? FOR UPDATE',[$id]);
            if(!$v||$v['status']!=='published'||$v['on_hand']-$v['reserved']<$qty) fail('An item has insufficient available stock. Refresh your cart.',409);
            query('UPDATE variants SET reserved=reserved+? WHERE id=?',[$qty,$id]);$subtotal+=$qty*$v['price'];$lines[]=[$v,$qty];
        }
        if($subtotal>1000000000)fail('Order exceeds the allowed order value.');
        $c=require __DIR__.'/../config.php';$ref='CNH-'.strtoupper(bin2hex(random_bytes(5)));
        query('INSERT INTO orders(reference,user_id,checkout_key,address,subtotal,fee,total) VALUES(?,?,?,?,?,?,?)',[$ref,$u['id'],$key,json_encode($a),$subtotal,$quote['fee'],$subtotal+$quote['fee']]);$id=(int)db()->lastInsertId();
        foreach($lines as [$v,$qty]) query('INSERT INTO order_items(order_id,variant_id,name,price,quantity) VALUES(?,?,?,?,?)',[$id,$v['id'],$v['product_name'].' · '.$v['name'],$v['price'],$qty]);
        if(!$buyNow)query('DELETE FROM cart_items WHERE user_id=?',[$u['id']]);
        $o=one('SELECT * FROM orders WHERE id=?',[$id]);event($o,'awaiting_confirmation');return $o;
    });
}
function orderAction(int $id,array $d): array {
 return tx(function()use($id,$d){$o=ownedOrder($id,true);$u=actor();$a=required($d,'action',40);$s=$o['status'];$target=null;$note=trim((string)($d['note']??''));
    $rules=['confirm'=>[['express'],'awaiting_confirmation','confirmed'],'pack'=>[['staff'],'confirmed','packing'],'ready'=>[['staff'],'packing','ready'],
      'dispatch'=>[['express'],'ready','out_for_delivery'],'deliver'=>[['express'],'out_for_delivery','delivered'],
      'fail'=>[['express'],'out_for_delivery','delivery_failed'],'retry'=>[['admin','express'],'delivery_failed','out_for_delivery'],
      'handback'=>[['admin','express'],'delivery_failed','returning_to_warehouse'],'receive_handback'=>[['staff'],'returning_to_warehouse','warehouse_received']];
    if(isset($rules[$a])){[$roles,$from,$target]=$rules[$a];role($roles); if($s===$target) return $o; if($s!==$from) fail('This order has moved to another stage.',409);}
    elseif($a==='clarify'){role(['express']);if($s!=='awaiting_confirmation')fail('Order is no longer awaiting confirmation.',409);$note=required($d,'note');event($o,'clarification_needed',$note);return $o;}
    elseif($a==='review_cancellation') {
        role(['admin']);if(one("SELECT id FROM events WHERE order_id=? AND action='cancellation_reviewed'",[$id]))return $o;
        if(!one("SELECT id FROM events WHERE order_id=? AND action='cancellation_requested'",[$id]))fail('No cancellation request is awaiting review.');
        $decision=required($d,'decision',20);$note=required($d,'note');
        if(!in_array($decision,['continue','cancel']))fail('Choose a cancellation decision.');
        if($decision==='cancel'&&!in_array($s,['packing','ready']))fail('Dispatched goods must follow the failed delivery and warehouse handback workflow.',409);
        event($o,'cancellation_reviewed',($decision==='cancel'?'Cancellation approved. ':'Fulfillment continues. ').$note);
        if($decision==='continue')return $o;$target='cancelled';
    }
    elseif($a==='cancel') {role(['customer','admin']);if(in_array($s,['cancelled','expired']))return $o;if(!in_array($s,['awaiting_confirmation','confirmed'])){if($u['role']==='customer'){if(!one("SELECT id FROM events WHERE order_id=? AND action='cancellation_requested'",[$id]))event($o,'cancellation_requested','Operations will review this request.');return $o;}fail('Use the delivery exception workflow after packing starts.',409);} $target='cancelled';}
    elseif($a==='acknowledge'){role(['customer']);if($s!=='delivered') fail('Only delivered orders can be acknowledged.');if(!$o['acknowledged_at']){query('UPDATE orders SET acknowledged_at=UTC_TIMESTAMP() WHERE id=?',[$id]);event($o,'customer_received');}return one('SELECT * FROM orders WHERE id=?',[$id]);}
    else fail('Unknown order action.');
    if(in_array($a,['deliver','fail']) && (int)$o['courier_id']!==(int)$u['id']) fail('Only the assigned courier can update delivery.',403);
    if($a==='dispatch'){
        query('UPDATE orders SET courier_id=? WHERE id=?',[$u['id'],$id]);
        foreach(rows('SELECT * FROM order_items WHERE order_id=? ORDER BY variant_id',[$id]) as $i){query('UPDATE variants SET on_hand=on_hand-?,reserved=reserved-? WHERE id=?',[$i['quantity'],$i['quantity'],$i['variant_id']]);movement((int)$i['variant_id'],-(int)$i['quantity'],'dispatch',$o['reference']);}
    }
    if($a==='deliver'){if(integer($d['amount']??-1,0,2147483647)!==(int)$o['total'])fail('Collect the exact COD amount.');$proof=required($d,'proof',200);query("UPDATE orders SET cash_status='collected',cash_collected=?,proof=?,delivered_at=UTC_TIMESTAMP() WHERE id=?",[$o['total'],$proof,$id]);}
    if($a==='fail'){ $note=required($d,'note');query('UPDATE orders SET cash_collected=0 WHERE id=?',[$id]); }
    if($a==='receive_handback'){
       $note=required($d,'note');$conditions=$d['items']??[];
       foreach(rows('SELECT * FROM order_items WHERE order_id=? ORDER BY variant_id',[$id]) as $i){$good=integer($conditions[$i['id']]??-1,0,(int)$i['quantity']);$bad=$i['quantity']-$good;query('UPDATE variants SET on_hand=on_hand+?,damaged=damaged+? WHERE id=?',[$good,$bad,$i['variant_id']]);movement((int)$i['variant_id'],$good,'handback_inspection',$o['reference'].' · '.$note);}
    }
    if($target==='cancelled') foreach(rows('SELECT * FROM order_items WHERE order_id=? ORDER BY variant_id',[$id]) as $i)query('UPDATE variants SET reserved=reserved-? WHERE id=?',[$i['quantity'],$i['variant_id']]);
    query('UPDATE orders SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$target,$id]);event($o,$target,$note);return one('SELECT * FROM orders WHERE id=?',[$id]);
 });
}
function requestReturn(int $id,array $d): array {
 role(['customer']);return tx(function()use($id,$d){$o=ownedOrder($id,true);$c=require __DIR__.'/../config.php';
 if($o['status']!=='delivered'||strtotime($o['delivered_at'].' UTC')<time()-$c['return_days']*86400)fail('Returns are available within seven days of delivery.');
 $reason=required($d,'reason');$selected=$d['items']??[];if(!is_array($selected)||!count($selected))fail('Select return items.');
 $lines=[];foreach($selected as $itemId=>$qty){$qty=integer($qty,0,99);if(!$qty)continue;$i=one('SELECT * FROM order_items WHERE id=? AND order_id=?',[$itemId,$id]);if(!$i)fail('Invalid return item.');$used=one("SELECT COALESCE(SUM(ri.quantity),0) AS qty FROM return_items ri JOIN returns r ON r.id=ri.return_id WHERE ri.order_item_id=? AND r.status<>'declined'",[$itemId]);if($qty>$i['quantity']-$used['qty'])fail('Return quantity exceeds the eligible balance.');$lines[]=[$itemId,$qty];}
 if(!$lines)fail('Select at least one return item.');query('INSERT INTO returns(order_id,user_id,reason) VALUES(?,?,?)',[$id,actor()['id'],$reason]);$rid=(int)db()->lastInsertId();foreach($lines as [$item,$qty])query('INSERT INTO return_items(return_id,order_item_id,quantity) VALUES(?,?,?)',[$rid,$item,$qty]);event($o,'return_requested',$reason,$rid);return ['id'=>$rid];});
}
function returnAction(int $id,array $d): array {
 return tx(function()use($id,$d){$r0=authorizedReturn($id);$o=one('SELECT * FROM orders WHERE id=? FOR UPDATE',[$r0['order_id']]);$r=one('SELECT * FROM returns WHERE id=? FOR UPDATE',[$id]);$a=required($d,'action',40);
 $rules=['approve'=>[['admin'],'requested','approved'],'decline'=>[['admin'],'requested','declined'],'schedule'=>[['express'],'approved','pickup_scheduled'],
 'start'=>[['express'],'pickup_scheduled','out_for_pickup'],'pickup'=>[['express'],'out_for_pickup','picked_up'],'miss'=>[['express'],'out_for_pickup','pickup_missed'],
 'reschedule'=>[['express'],'pickup_missed','pickup_scheduled'],'receive'=>[['staff'],'picked_up','warehouse_received'],'inspect'=>[['staff'],'warehouse_received','inspected'],'resolve'=>[['admin'],'inspected','resolved']];
 if(!isset($rules[$a]))fail('Unknown return action.');[$roles,$from,$to]=$rules[$a];$u=role($roles);if($r['status']===$to)return $r;if($r['status']!==$from)fail('Return has moved to another stage.',409);
 if($u['role']==='express'&&$r['courier_id']&&(int)$r['courier_id']!==(int)$u['id'])fail('Pickup is assigned to another courier.',403);
 $note=trim((string)($d['note']??''));if(in_array($a,['approve','decline','miss','inspect','resolve']))$note=required($d,'note');
 if($a==='schedule')query('UPDATE returns SET courier_id=? WHERE id=?',[$u['id'],$id]);
 if($a==='pickup')query('UPDATE returns SET proof=? WHERE id=?',[required($d,'proof',200),$id]);
 if($a==='receive'||$a==='inspect'){
 foreach(rows('SELECT ri.*,oi.variant_id,oi.price FROM return_items ri JOIN order_items oi ON oi.id=ri.order_item_id WHERE ri.return_id=? ORDER BY oi.variant_id',[$id]) as $i){
    if($a==='receive'){$qty=integer($d['items'][$i['id']]??-1,0,(int)$i['quantity']);query('UPDATE return_items SET received=? WHERE id=?',[$qty,$i['id']]);}
    else{$good=integer($d['items'][$i['id']]??-1,0,(int)$i['received']);query('UPDATE return_items SET resalable=? WHERE id=?',[$good,$i['id']]);query('UPDATE variants SET on_hand=on_hand+?,damaged=damaged+? WHERE id=?',[$good,$i['received']-$good,$i['variant_id']]);movement((int)$i['variant_id'],$good,'return_inspection','Return #'.$id.' · '.$note);}
 }}
 if($a==='resolve'){$amount=(int)one('SELECT COALESCE(SUM(ri.received*oi.price),0) AS amount FROM return_items ri JOIN order_items oi ON oi.id=ri.order_item_id WHERE ri.return_id=?',[$id])['amount'];query('UPDATE returns SET refund_status=?,refund_amount=?,refund_reference=? WHERE id=?',['pending',$amount,required($d,'reference',200),$id]);}
 query('UPDATE returns SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$to,$id]);event($o,'return_'.$to,$note,$id);return one('SELECT * FROM returns WHERE id=?',[$id]);
 });
}
