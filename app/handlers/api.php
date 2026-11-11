<?php
declare(strict_types=1);
require_once __DIR__.'/../services/commerce.php';
require_once __DIR__.'/../services/google.php';
require_once __DIR__.'/../services/chat.php';
require_once __DIR__.'/../services/system-support.php';
require_once __DIR__.'/../services/philippines.php';
function route(string $method,string $path,array $d): mixed {
    if(isset($_SESSION['user_id'])){ $current=one('SELECT auth_version,active FROM users WHERE id=?',[$_SESSION['user_id']]); if(!$current||!$current['active']||(int)($_SESSION['auth_version']??0)!==(int)$current['auth_version']){unset($_SESSION['user_id']);} }
    if($method==='POST'&&$path==='/google-login')return googleLogin($d);
    if(str_starts_with($path,'/chat'))return chatRoute($method,$path,$d);
    if(str_starts_with($path,'/support'))return systemSupportRoute($method,$path,$d);
    if($path==='/assistant'&&$method==='POST')return assistantReply($d);
    if($path==='/philippines'&&$method==='GET')return philippinesData();
    $commerce=commerceRoute($method,$path,$d);if($commerce!==null)return $commerce;
    if($method==='GET'&&$path==='/session')return ['csrf'=>$_SESSION['csrf'],'user'=>isset($_SESSION['user_id'])?one('SELECT id,name,email,role,active,is_guest,phone,contact_email FROM users WHERE id=? AND active=1',[$_SESSION['user_id']]):null,'config'=>array_merge(['quick_signin'=>localQuickSignInAvailable()],array_intersect_key(require __DIR__.'/../config.php',array_flip(['fee','zone','return_days','demo','delivery_ready','google_client_id'])),['delivery_ready'=>deliverySetupReady(),'delivery_preview'=>deliveryPreviewAvailable()])];
    if($method==='POST'&&$path==='/login'){
        $email=strtolower(required($d,'email',190));$fingerprint=hash('sha256',($_SERVER['REMOTE_ADDR']??'cli').'|'.$email);
        $attempt=one('SELECT * FROM login_attempts WHERE fingerprint=?',[$fingerprint]);
        if($attempt&&strtotime($attempt['started_at'].' UTC')>time()-900&&(int)$attempt['attempts']>=10)fail('Too many attempts. Try again in 15 minutes.',429);
        $u=one('SELECT * FROM users WHERE email=?',[$email]);$c=require __DIR__.'/../config.php';$blockedDemoEmail=str_ends_with($email,'@cnh.demo')&&!$c['demo'];
        if(!$u||!$u['active']||$blockedDemoEmail||!password_verify((string)($d['password']??''),$u['password'])){
            query('INSERT INTO login_attempts(fingerprint,attempts,started_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=IF(started_at<UTC_TIMESTAMP()-INTERVAL 15 MINUTE,1,attempts+1),started_at=IF(started_at<UTC_TIMESTAMP()-INTERVAL 15 MINUTE,UTC_TIMESTAMP(),started_at)',[$fingerprint]);fail('Email or password is incorrect.',401);
        }
        query('DELETE FROM login_attempts WHERE fingerprint=?',[$fingerprint]);session_regenerate_id(true);$_SESSION['user_id']=(int)$u['id'];$_SESSION['auth_version']=(int)($u['auth_version']??0);if($u['role']==='customer')mergeGuestCart((int)$u['id']);$_SESSION['csrf']=bin2hex(random_bytes(32));audit('login','user:'.$u['id']);return ['ok'=>true];
    }
    if($method==='POST'&&$path==='/demo-login'){
        $c=require __DIR__.'/../config.php';
        $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
        $remote=(string)($_SERVER['REMOTE_ADDR']??'');
        if((!$c['demo']&&!localQuickSignInAvailable())||!in_array($host,['localhost','127.0.0.1','::1'],true)||!in_array($remote,['127.0.0.1','::1'],true))fail('Endpoint not found.',404);
        $roles=['customer','admin','staff','express','system'];$role=(string)($d['role']??'');
        if(!in_array($role,$roles,true))fail('Choose an available preview workspace.');
        $email=$role.'@cnh.demo';$u=one('SELECT id,role,active,auth_version FROM users WHERE email=?',[$email]);
        if(!$u||!(int)$u['active'])fail('That preview workspace is not installed.',404);
        session_regenerate_id(true);$_SESSION['user_id']=(int)$u['id'];$_SESSION['auth_version']=(int)($u['auth_version']??0);
        if($u['role']==='customer')mergeGuestCart((int)$u['id']);
        $_SESSION['csrf']=bin2hex(random_bytes(32));audit('demo_login','user:'.$u['id']);return ['ok'=>true];
    }
    if($method==='POST'&&$path==='/logout'){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];}
    if($method==='POST'&&$path==='/register'){
        rateLimit('registration',15);$name=required($d,'name',100);$email=strtolower(required($d,'email',190));$password=required($d,'password',200);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12)fail('Use a valid email and a password of at least 12 characters.');
        if(one('SELECT id FROM users WHERE email=?',[$email]))fail('An account already uses this email.',409);
        query('INSERT INTO users(name,email,password) VALUES(?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);session_regenerate_id(true);$_SESSION['user_id']=(int)db()->lastInsertId();$_SESSION['auth_version']=0;mergeGuestCart($_SESSION['user_id']);$_SESSION['csrf']=bin2hex(random_bytes(32));audit('register','user:'.$_SESSION['user_id']);return ['ok'=>true];
    }
    if($method==='GET'&&$path==='/catalog')return rows("SELECT p.*,v.id AS variant_id,v.sku,v.name AS variant,v.price,v.on_hand-v.reserved AS available, COALESCE((SELECT SUM(oi.quantity) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.variant_id=v.id AND o.status='delivered'),0) AS sold FROM products p JOIN variants v ON v.product_id=p.id WHERE p.status='published' ORDER BY p.id,v.id");
    if($path==='/cart'&&$method==='GET')return cartRead();
    if($path==='/cart'&&$method==='POST')return cartWrite($d);
    if($method==='POST'&&preg_match('#^/catalog/(\d+)/image$#',$path,$m))return productImageUpload((int)$m[1]);
    if($method==='GET'&&preg_match('#^/product-image/([a-f0-9]{40})$#',$path,$m))return productImageRead($m[1]);
    if($method==='GET'&&$path==='/workspace')return workspace();
    if($method==='GET'&&$path==='/orders')return orderList();
    if($method==='POST'&&$path==='/orders')return checkout($d);
    if(preg_match('#^/orders/(\d+)(?:/(action|returns|tracking))?$#',$path,$m)){
        $id=(int)$m[1];$part=$m[2]??'';
        if($method==='GET'&&$part==='')return orderDetail($id);
        if($method==='POST'&&$part==='action')return orderAction($id,$d);
        if($method==='POST'&&$part==='returns')return requestReturn($id,$d);
        if($method==='GET'&&$part==='tracking')return tracking($id);
    }
    if($method==='GET'&&$path==='/returns')return returnList();
    if(preg_match('#^/returns/(\d+)/(action|photo|tracking)$#',$path,$m)){
        $id=(int)$m[1];$part=$m[2];
        if($method==='POST'&&$part==='action')return returnAction($id,$d);
        if($part==='photo'&&in_array($method,['GET','POST']))return returnPhoto($id,$method);
        if($method==='GET'&&$part==='tracking'){$r=authorizedReturn($id);return tracking((int)$r['order_id'],$id);}
    }
    if($path==='/addresses'){
        $u=role(['customer']);if($method==='GET')return rows('SELECT * FROM addresses WHERE user_id=?',[$u['id']]);
        if($method==='POST'){$a=addressData($d,false);if(!empty($d['id'])){if(!one('SELECT id FROM addresses WHERE id=? AND user_id=?',[$d['id'],$u['id']]))fail('Address not found.',404);query('UPDATE addresses SET label=?,data=? WHERE id=? AND user_id=?',[required($d,'label',80),json_encode($a),$d['id'],$u['id']]);return ['ok'=>true];}query('INSERT INTO addresses(user_id,label,data) VALUES(?,?,?)',[$u['id'],required($d,'label',80),json_encode($a)]);return ['ok'=>true];}
    }
    if($method==='DELETE'&&preg_match('#^/addresses/(\d+)$#',$path,$m)){$u=role(['customer']);query('DELETE FROM addresses WHERE id=? AND user_id=?',[$m[1],$u['id']]);return ['ok'=>true];}
    if($method==='POST'&&$path==='/notifications/read'){$u=actor();query('UPDATE notifications SET seen=1 WHERE user_id=?',[$u['id']]);return ['ok'=>true];}
    if($method==='POST'&&$path==='/inventory'){
        role(['staff']);return tx(function()use($d){$id=integer($d['variant_id']??0,1);$delta=integer($d['delta']??null,-100000,100000);if(!$delta)fail('Enter a nonzero stock change.');$reason=required($d,'reason');$v=one('SELECT * FROM variants WHERE id=? FOR UPDATE',[$id]);if(!$v)fail('Variant not found.',404);if($v['on_hand']+$delta<$v['reserved'])fail('Adjustment would make available stock negative.',409);query('UPDATE variants SET on_hand=on_hand+? WHERE id=?',[$delta,$id]);movement($id,$delta,'adjustment',$reason);audit('stock_adjustment','variant:'.$id,['delta'=>$delta]);return ['ok'=>true];});
    }
    if($method==='POST'&&preg_match('#^/catalog(?:/(\d+))?$#',$path,$m)){
        role(['admin']);return tx(function()use($d,$m){$name=required($d,'name',150);$cat=required($d,'category',80);$desc=required($d,'description',3000);$status=$d['status']??'draft';if(!in_array($status,['draft','published','archived']))fail('Invalid publication status.');$image=$d['image']??'coaster';if($image==='current'&&isset($m[1]))$image=one('SELECT image FROM products WHERE id=?',[$m[1]])['image']??'';if(!in_array($image,['coaster','tote','charm','basket','journal','vase'])&&!(isset($m[1])&&one('SELECT id FROM products WHERE id=? AND image=?',[$m[1],$image])))fail('Choose a valid product image.');
        if(isset($m[1])){if(!one('SELECT id FROM products WHERE id=?',[$m[1]]))fail('Product not found.',404);query('UPDATE products SET name=?,category=?,description=?,status=?,image=? WHERE id=?',[$name,$cat,$desc,$status,$image,$m[1]]);$id=(int)$m[1];}else{query('INSERT INTO products(name,category,description,status,image) VALUES(?,?,?,?,?)',[$name,$cat,$desc,$status,$image]);$id=(int)db()->lastInsertId();}audit('catalog_edit','product:'.$id,['status'=>$status]);return ['id'=>$id];});
    }
    if($method==='POST'&&preg_match('#^/variants(?:/(\d+))?$#',$path,$m)){
        role(['admin']);return tx(function()use($d,$m){$price=integer($d['price']??null,0,100000000);$reorder=integer($d['reorder_point']??3,0,100000);$name=required($d,'name',80);$sku=required($d,'sku',80);if(one('SELECT id FROM variants WHERE sku=? AND id<>?',[$sku,$m[1]??0]))fail('SKU already exists.',409);
        if(isset($m[1])){query('UPDATE variants SET name=?,sku=?,price=?,reorder_point=? WHERE id=?',[$name,$sku,$price,$reorder,$m[1]]);$id=(int)$m[1];}else{$p=integer($d['product_id']??0,1);if(!one('SELECT id FROM products WHERE id=?',[$p]))fail('Product not found.',404);query('INSERT INTO variants(product_id,name,sku,price,reorder_point) VALUES(?,?,?,?,?)',[$p,$name,$sku,$price,$reorder]);$id=(int)db()->lastInsertId();}audit('variant_edit','variant:'.$id);return ['id'=>$id];});
    }
    if($path==='/cash'&&$method==='GET')return cashList();
    if($path==='/cash'&&$method==='POST')return submitCash($d);
    if($method==='POST'&&preg_match('#^/cash/(\d+)/review$#',$path,$m))return reviewCash((int)$m[1],$d);
    if($method==='POST'&&preg_match('#^/users/(\d+)$#',$path,$m)){
        $u=role(['system']);$id=(int)$m[1];if($id===(int)$u['id'])fail('Use another system administrator to change your own access.');$r=required($d,'role',20);if(!in_array($r,['customer','admin','staff','express','system']))fail('Invalid role.');$active=integer($d['active']??1,0,1);
        return tx(function()use($id,$r,$active){query('SELECT id FROM users WHERE id=? FOR UPDATE',[$id]);if(!one('SELECT id FROM users WHERE id=?',[$id]))fail('User not found.',404);
        if(one("SELECT id FROM orders WHERE courier_id=? AND status IN ('out_for_delivery','delivery_failed','returning_to_warehouse')",[$id])||one("SELECT id FROM returns WHERE courier_id=? AND status IN ('pickup_scheduled','out_for_pickup','pickup_missed','picked_up')",[$id]))fail('Complete assigned courier jobs before changing access.',409);
        query('UPDATE users SET role=?,active=? WHERE id=?',[$r,$active,$id]);audit('access_change','user:'.$id,['role'=>$r,'active'=>$active]);return ['ok'=>true];});
    }
    if($method==='GET'&&$path==='/audit') {role(['system']);$where=[];$args=[];foreach(['actor_id','action','entity'] as $key)if(!empty($_GET[$key])){$where[]="$key = ?";$args[]=$_GET[$key];}if(!empty($_GET['date'])){$where[]='DATE(created_at)=?';$args[]=$_GET['date'];}return rows('SELECT * FROM audit'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY id DESC LIMIT 300',$args);}
    fail('Endpoint not found.',404);
}
function cartRead(): array {
    if(empty($_SESSION['user_id']))return $_SESSION['guest_cart']??[];
    $u=role(['customer']);return rows('SELECT variant_id,quantity FROM cart_items WHERE user_id=? ORDER BY variant_id',[$u['id']]);
}
function cartWrite(array $d): array {
    $items=$d['items']??null;if(!is_array($items)||count($items)>50)fail('Invalid cart.');$cart=[];
    foreach($items as $i){if(!is_array($i))fail('Invalid cart item.');$id=integer($i['variant_id']??0,1);$qty=integer($i['quantity']??0,1,99);if(isset($cart[$id]))fail('Duplicate cart item.');if(!one("SELECT v.id FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND p.status='published'",[$id]))fail('Product is unavailable.',409);$cart[$id]=$qty;}
    if(empty($_SESSION['user_id'])){$_SESSION['guest_cart']=array_map(fn($id,$q)=>['variant_id'=>$id,'quantity'=>$q],array_keys($cart),array_values($cart));return $_SESSION['guest_cart'];}
    $u=role(['customer']);return tx(function()use($u,$cart){query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);query('DELETE FROM cart_items WHERE user_id=?',[$u['id']]);foreach($cart as $id=>$qty)query('INSERT INTO cart_items(user_id,variant_id,quantity) VALUES(?,?,?)',[$u['id'],$id,$qty]);return cartRead();});
}
function mergeGuestCart(int $id): void {
    $guest=$_SESSION['guest_cart']??[];if(!$guest)return;
    tx(function()use($id,$guest){query('SELECT id FROM users WHERE id=? FOR UPDATE',[$id]);foreach($guest as $i){if(one("SELECT v.id FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND p.status='published'",[$i['variant_id']]))query('INSERT INTO cart_items(user_id,variant_id,quantity) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity=LEAST(99,quantity+VALUES(quantity))',[$id,$i['variant_id'],$i['quantity']]);}});unset($_SESSION['guest_cart']);
}
function productImageUpload(int $id): array {
    role(['admin']);if(!one('SELECT id FROM products WHERE id=?',[$id]))fail('Product not found.',404);$f=$_FILES['image']??null;
    if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>3000000)fail('Upload a JPG, PNG or WebP up to 3 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png','image/webp'])||!getimagesize($f['tmp_name']))fail('Use a valid JPG, PNG or WebP image.');
    $name=bin2hex(random_bytes(20));$dir=__DIR__.'/../../storage/products';if(!is_dir($dir))mkdir($dir,0700,true);if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))fail('Could not save image.',500);
    try{tx(function()use($id,$name){query('UPDATE products SET image=? WHERE id=?',['upload:'.$name,$id]);audit('product_image','product:'.$id);});}catch(Throwable $e){unlink($dir.'/'.$name);throw $e;}return ['ok'=>true];
}
function productImageRead(string $name): never {
    $p=one('SELECT status FROM products WHERE image=?',['upload:'.$name]) ?: one('SELECT p.status FROM product_images i JOIN products p ON p.id=i.product_id WHERE i.image=?',['upload:'.$name]);if(!$p)fail('Image not found.',404);
    if($p['status']!=='published')role(['admin']);$file=__DIR__.'/../../storage/products/'.$name;if(!is_file($file))fail('Image not found.',404);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);if(!in_array($mime,['image/jpeg','image/png','image/webp']))fail('Image not found.',404);header('Content-Type: '.$mime);header('Content-Disposition: inline');readfile($file);exit;
}
function orderList(): array {
    $u=actor();if($u['role']==='system')fail('Customer records are restricted.',403);
    $where='';$args=[];if($u['role']==='customer'){$where=' WHERE user_id=?';$args=[$u['id']];}elseif($u['role']==='express'){$where=" WHERE status IN ('awaiting_confirmation','ready') OR courier_id=?";$args=[$u['id']];}
    $offset=max(0,(int)($_GET['offset']??0));$list=rows('SELECT * FROM orders'.$where.' ORDER BY id DESC LIMIT 50 OFFSET '.$offset,$args);
    if($list){$ids=array_column($list,'id');$items=rows('SELECT oi.order_id,oi.name,oi.quantity,p.image FROM order_items oi JOIN variants v ON v.id=oi.variant_id JOIN products p ON p.id=v.product_id WHERE oi.order_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY oi.id',$ids);$itemsByOrder=[];foreach($items as $item)$itemsByOrder[$item['order_id']][]=$item;foreach($list as &$o)$o['items']=$itemsByOrder[$o['id']]??[];unset($o);}
    foreach($list as &$o){unset($o['checkout_key']);if($u['role']==='staff'||($u['role']==='express'&&$o['status']!=='awaiting_confirmation'&&((int)$o['courier_id']!==(int)$u['id']||!in_array($o['status'],['out_for_delivery','delivery_failed','returning_to_warehouse']))))unset($o['address']);}
    return $list;
}
function orderDetail(int $id): array {
    $o=ownedOrder($id);$u=actor();unset($o['checkout_key']);
    if($u['role']==='staff'||($u['role']==='express'&&$o['status']!=='awaiting_confirmation'&&(!in_array($o['status'],['out_for_delivery','delivery_failed','returning_to_warehouse'])||(int)$o['courier_id']!==(int)$u['id'])))unset($o['address']);
    $o['items']=rows('SELECT oi.*,p.image FROM order_items oi JOIN variants v ON v.id=oi.variant_id JOIN products p ON p.id=v.product_id WHERE oi.order_id=?',[$id]);$o['events']=rows('SELECT id,action,note,return_id,created_at FROM events WHERE order_id=? ORDER BY id',[$id]);return $o;
}
function authorizedReturn(int $id): array {
    $u=actor();$r=one('SELECT * FROM returns WHERE id=?',[$id]);if(!$r)fail('Return not found.',404);
    if($u['role']==='system'||($u['role']==='customer'&&(int)$r['user_id']!==(int)$u['id'])||($u['role']==='express'&&$r['status']!=='approved'&&(int)$r['courier_id']!==(int)$u['id']))fail('Return not found.',404);return $r;
}
function returnList(): array {
    $u=actor();if($u['role']==='system')fail('Customer records are restricted.',403);$where='';$args=[];
    if($u['role']==='customer'){$where=' WHERE r.user_id=?';$args=[$u['id']];}elseif($u['role']==='express'){$where=" WHERE r.status='approved' OR r.courier_id=?";$args=[$u['id']];}
    $list=rows('SELECT r.*,o.reference FROM returns r JOIN orders o ON o.id=r.order_id'.$where.' ORDER BY r.id DESC LIMIT 250',$args);
    foreach($list as &$r){$r['has_photo']=(bool)$r['photo_path'];unset($r['photo_path'],$r['photo_mime']);$r['items']=rows('SELECT ri.*,oi.name,oi.price FROM return_items ri JOIN order_items oi ON oi.id=ri.order_item_id WHERE ri.return_id=?',[$r['id']]);$r['events']=rows('SELECT action,note,created_at FROM events WHERE return_id=? ORDER BY id',[$r['id']]);
    if($u['role']==='express'&&(int)$r['courier_id']===(int)$u['id']&&in_array($r['status'],['pickup_scheduled','out_for_pickup','pickup_missed']))$r['address']=one('SELECT address FROM orders WHERE id=?',[$r['order_id']])['address'];}
    return $list;
}
function tracking(int $orderId,?int $returnId=null): array {
    $c=require __DIR__.'/../config.php'; if(!$c['demo'])return ['active'=>false,'label'=>'Courier tracking is not connected','position'=>null,'stale'=>false,'eta'=>null];
    $u=actor();if($returnId){$r=authorizedReturn($returnId);$active=in_array($r['status'],['out_for_pickup','picked_up']);}else{$o=ownedOrder($orderId);$active=in_array($o['status'],['out_for_delivery','returning_to_warehouse']);}
    if(!$active)return ['active'=>false,'label'=>'Demo tracking','position'=>null,'stale'=>false];
    $p=one('SELECT x,y,created_at FROM positions WHERE order_id=? AND return_id <=> ? ORDER BY id DESC LIMIT 1',[$orderId,$returnId]);
    return ['active'=>true,'label'=>'Demo tracking · fictional coordinates','position'=>$p,'stale'=>!$p||strtotime($p['created_at'].' UTC')<time()-30,'eta'=>'Approximately 15–30 demo minutes'];
}
function workspace(): array {
    $u=actor();$data=['notifications'=>rows('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 30',[$u['id']])];
    if(in_array($u['role'],['admin','staff'])){$data['inventory']=rows('SELECT v.*,p.name AS product_name,p.category,p.status,p.description,p.image FROM variants v JOIN products p ON p.id=v.product_id ORDER BY v.id');$data['products']=rows('SELECT * FROM products ORDER BY id');$data['movements']=rows('SELECT m.*,v.sku,u.name AS actor FROM movements m JOIN variants v ON v.id=m.variant_id JOIN users u ON u.id=m.actor_id ORDER BY m.id DESC LIMIT 300');}
    if($u['role']==='admin')$data['report']=['orders'=>rows('SELECT status,COUNT(*) AS count FROM orders GROUP BY status'),'cash'=>one("SELECT COALESCE(SUM(CASE WHEN cash_status='collected' THEN cash_collected ELSE 0 END),0) AS outstanding,COALESCE(SUM(CASE WHEN cash_status='reconciled' THEN cash_collected ELSE 0 END),0) AS reconciled,COALESCE(SUM(CASE WHEN cash_status='exception' THEN cash_collected ELSE 0 END),0) AS exception_amount FROM orders"),'returns'=>rows('SELECT status,COUNT(*) AS count FROM returns GROUP BY status')];
    if($u['role']==='system'){$data['health']=['jobs'=>rows('SELECT * FROM job_status ORDER BY name'),'database'=>'Connected','server_time'=>gmdate('c'),'failures'=>rows('SELECT * FROM failures ORDER BY id DESC LIMIT 30'),'stale_tracking'=>rows("SELECT o.id,o.reference,o.status,MAX(p.created_at) AS last_update FROM orders o LEFT JOIN positions p ON p.order_id=o.id AND p.return_id IS NULL WHERE o.status IN ('out_for_delivery','returning_to_warehouse') GROUP BY o.id HAVING last_update IS NULL OR last_update<UTC_TIMESTAMP()-INTERVAL 30 SECOND"),'stale_pickups'=>rows("SELECT r.id,r.status,MAX(p.created_at) AS last_update FROM returns r LEFT JOIN positions p ON p.return_id=r.id WHERE r.status IN ('out_for_pickup','picked_up') GROUP BY r.id HAVING last_update IS NULL OR last_update<UTC_TIMESTAMP()-INTERVAL 30 SECOND"),'overdue_confirmation'=>(int)one("SELECT COUNT(*) AS n FROM orders WHERE status='awaiting_confirmation' AND created_at<UTC_TIMESTAMP()-INTERVAL 24 HOUR")['n'],'overdue_pickups'=>(int)one("SELECT COUNT(*) AS n FROM returns WHERE status IN ('pickup_scheduled','pickup_missed') AND updated_at<UTC_TIMESTAMP()-INTERVAL 24 HOUR")['n']];$data['users']=rows('SELECT id,name,role,active,created_at FROM users ORDER BY id');}
    return $data;
}
function cashList(): array {
    $u=role(['admin','express']);$args=$u['role']==='express'?[$u['id']]:[];$where=$args?' WHERE b.courier_id=?':'';
    return ['batches'=>rows('SELECT b.*,u.name AS courier FROM cash_batches b JOIN users u ON u.id=b.courier_id'.$where.' ORDER BY b.id DESC',$args),
    'unbatched'=>rows("SELECT o.id,o.reference,o.cash_collected,o.courier_id FROM orders o LEFT JOIN cash_batch_orders bo ON bo.order_id=o.id WHERE o.cash_status='collected' AND bo.order_id IS NULL".($args?' AND o.courier_id=?':''),$args)];
}
function submitCash(array $d): array {
    $u=role(['express']);$ids=array_values(array_unique(array_map(fn($id)=>integer($id,1),$d['order_ids']??[])));sort($ids);if(!$ids)fail('Select collected orders.');
    return tx(function()use($ids,$u){$amount=0;$existing=[];foreach($ids as $id){$o=one('SELECT * FROM orders WHERE id=? FOR UPDATE',[$id]);if(!$o||(int)$o['courier_id']!==(int)$u['id'])fail('Invalid cash collection.',403);$b=one('SELECT batch_id FROM cash_batch_orders WHERE order_id=?',[$id]);if($b){$existing[]=(int)$b['batch_id'];continue;}if($o['cash_status']!=='collected')fail('Cash has not been collected.');$amount+=(int)$o['cash_collected'];}
    if($existing){if(count($existing)===count($ids)&&count(array_unique($existing))===1)return ['id'=>$existing[0]];fail('Some orders already belong to a handover batch.',409);}
    query('INSERT INTO cash_batches(courier_id,amount) VALUES(?,?)',[$u['id'],$amount]);$bid=(int)db()->lastInsertId();foreach($ids as $id)query('INSERT INTO cash_batch_orders(batch_id,order_id) VALUES(?,?)',[$bid,$id]);audit('cash_handover','batch:'.$bid,['amount'=>$amount]);return ['id'=>$bid];});
}
function reviewCash(int $id,array $d): array {
    role(['admin']);return tx(function()use($id,$d){$b=one('SELECT * FROM cash_batches WHERE id=? FOR UPDATE',[$id]);if(!$b)fail('Batch not found.',404);$amount=integer($d['amount']??-1,0,100000000);$note=required($d,'note');$state=$amount===(int)$b['amount']?'reconciled':'exception';if($b['status']===$state)return $b;if($b['status']==='reconciled')fail('This handover is already reconciled.',409);
    query('UPDATE cash_batches SET status=?,note=? WHERE id=?',[$state,$note,$id]);query('UPDATE orders o JOIN cash_batch_orders bo ON bo.order_id=o.id SET o.cash_status=? WHERE bo.batch_id=?',[$state,$id]);audit('cash_'.$state,'batch:'.$id,['expected'=>(int)$b['amount'],'received'=>$amount]);return ['status'=>$state];});
}
function returnPhoto(int $id,string $method): mixed {
    $r=authorizedReturn($id);
    if($method==='GET'){if(!$r['photo_path'])fail('Photo not found.',404);header('Content-Type: '.$r['photo_mime']);header('Content-Disposition: inline; filename="return-evidence"');readfile(__DIR__.'/../../storage/'.$r['photo_path']);exit;}
    $u=role(['customer']);if((int)$r['user_id']!==(int)$u['id']||$r['status']!=='requested')fail('Photo uploads are allowed on your pending requests only.',403);
    $f=$_FILES['photo']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>3000000)fail('Upload a JPG, PNG or WebP up to 3 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png','image/webp'])||!getimagesize($f['tmp_name']))fail('Use a valid JPG, PNG or WebP image.');
    $name=bin2hex(random_bytes(20));$dir=__DIR__.'/../../storage';if(!is_dir($dir))mkdir($dir,0700,true);if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))fail('Could not save photo.',500);
    query('UPDATE returns SET photo_path=?,photo_mime=? WHERE id=?',[$name,$mime,$id]);audit('return_photo','return:'.$id);return ['ok'=>true];
}
