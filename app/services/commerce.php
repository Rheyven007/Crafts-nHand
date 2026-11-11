<?php
declare(strict_types=1);
require_once __DIR__.'/delivery.php';
function commerceConfig(): array {return require __DIR__.'/../commerce-config.php';}
function publicCommerceConfig(): array {$c=commerceConfig();return array_merge(array_intersect_key($c,array_flip(['store_name','support_email','support_hours','business_address','about','privacy','terms','returns_policy','coverage','mail_enabled'])),['delivery_configured'=>deliverySetupReady($c),'delivery_preview'=>deliveryPreviewAvailable()]);}
function rateLimit(string $scope,int $max=8): void {
 $key=hash('sha256',$scope.'|'.($_SERVER['REMOTE_ADDR']??'cli'));
 query('INSERT INTO rate_limits(fingerprint,attempts,started_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=IF(started_at<UTC_TIMESTAMP()-INTERVAL 1 HOUR,1,attempts+1),started_at=IF(started_at<UTC_TIMESTAMP()-INTERVAL 1 HOUR,UTC_TIMESTAMP(),started_at)',[$key]);
 if((int)one('SELECT attempts FROM rate_limits WHERE fingerprint=?',[$key])['attempts']>$max)fail('Too many requests. Please try again later.',429);
}
function queueMail(int $userId,string $subject,string $body): void {
 $u=one('SELECT email,contact_email,is_guest FROM users WHERE id=?',[$userId]);if(!$u)return;$email=$u['is_guest']?$u['contact_email']:$u['email'];
 if($email&&filter_var($email,FILTER_VALIDATE_EMAIL))query('INSERT INTO mail_outbox(recipient,subject,body) VALUES(?,?,?)',[$email,substr($subject,0,200),$body]);
}
function makeAccessToken(int $uid,string $purpose,int $minutes): string {
 $token=bin2hex(random_bytes(32));query('INSERT INTO access_tokens(user_id,token_hash,purpose,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MINUTE))',[$uid,hash('sha256',$token),$purpose,$minutes]);return $token;
}
function consumeAccessToken(string $token,string $purpose): array {
 $t=one('SELECT * FROM access_tokens WHERE token_hash=? AND purpose=? AND used_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE',[hash('sha256',$token),$purpose]);
 if(!$t)fail('This link has expired or has already been used.',422);query('UPDATE access_tokens SET used_at=UTC_TIMESTAMP() WHERE id=?',[$t['id']]);return $t;
}

function productExtras(int $id): array {
 $p=one("SELECT * FROM products WHERE id=? AND status='published'",[$id]);if(!$p)fail('Product not found.',404);
 $p['specifications']=json_decode($p['specifications']??'{}',true)?:[];
 $p['images']=rows('SELECT id,image,alt FROM product_images WHERE product_id=? ORDER BY position,id',[$id]);
 $p['reviews']=rows("SELECT r.rating,r.body,r.created_at,SUBSTRING_INDEX(u.name,' ',1) AS author FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? AND r.status='approved' ORDER BY r.id DESC LIMIT 100",[$id]);return $p;
}
function commerceRoute(string $method,string $path,array $d): mixed {
 if($path==='/store-config'&&$method==='GET')return publicCommerceConfig();
 if($path==='/delivery-quote'&&$method==='POST')return deliveryQuote($d);
 if(in_array($path,['/guest','/guest-access','/guest-access/redeem'],true))fail('Guest checkout is no longer available. Please sign in or create an account.',410);
 if($path==='/forgot-password'&&$method==='POST'){
  rateLimit('reset',6);$c=commerceConfig();if(!$c['mail_enabled']||!preg_match('#^https://#',$c['base_url']))fail('Email recovery is not available yet. Contact the store for assistance.',503);
  $email=strtolower(required($d,'email',190));$u=one('SELECT id FROM users WHERE email=? AND active=1 AND is_guest=0',[$email]);
  if($u)tx(function()use($u,$c){query("UPDATE access_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[$u['id']]);$token=makeAccessToken((int)$u['id'],'reset',30);queueMail((int)$u['id'],'Reset your Crafts N Hand password','Use this single-use link within 30 minutes: '.$c['base_url'].'/#reset/'.$token);});
  return ['message'=>'If an eligible account exists, a reset email will be sent.'];
 }
 if($path==='/reset-password'&&$method==='POST'){
  rateLimit('reset-submit',15);$password=required($d,'password',200);if(strlen($password)<12)fail('Use at least 12 characters.');
  tx(function()use($d,$password){$t=consumeAccessToken(required($d,'token',100),'reset');query('UPDATE users SET password=?,auth_version=auth_version+1 WHERE id=? AND active=1 AND is_guest=0',[password_hash($password,PASSWORD_DEFAULT),$t['user_id']]);});return ['ok'=>true];
 }
 if($path==='/profile'){
  $u=actor();if($method==='GET')return one('SELECT name,email,contact_email,phone,is_guest FROM users WHERE id=?',[$u['id']]);
  if($method==='POST'){
   $user=one('SELECT * FROM users WHERE id=?',[$u['id']]);if($user['is_guest'])fail('Guest accounts cannot change credentials.');
   if(!empty($d['new_password'])&&!password_verify((string)($d['current_password']??''),$user['password']))fail('Current password is incorrect.',403);
   $password=(string)($d['new_password']??'');if($password!==''&&strlen($password)<12)fail('Use at least 12 characters.');
   $phone=trim((string)($d['phone']??''));if($phone!==''&&!preg_match('/^[+0-9 ()-]{7,30}$/',$phone))fail('Enter a valid phone number.');
   $contact=trim((string)($d['contact_email']??''));if($contact!==''&&(!filter_var($contact,FILTER_VALIDATE_EMAIL)||strlen($contact)>190))fail('Enter a valid contact email.');
   query('UPDATE users SET phone=?,contact_email=? WHERE id=?',[$phone,$contact,$u['id']]);
   query('UPDATE users SET name=?,password=?,auth_version=auth_version+1 WHERE id=?',[required($d,'name',100),$password!==''?password_hash($password,PASSWORD_DEFAULT):$user['password'],$u['id']]);$_SESSION['auth_version']=(int)$user['auth_version']+1;session_regenerate_id(true);audit('profile_updated','user:'.$u['id']);return ['ok'=>true];
  }
 }
 if(preg_match('#^/products/(\d+)$#',$path,$m)&&$method==='GET')return productExtras((int)$m[1]);
 if($path==='/wishlist'){
  $u=role(['customer']);if($method==='GET')return array_map('intval',array_column(rows('SELECT product_id FROM wishlist WHERE user_id=?',[$u['id']]),'product_id'));
  if($method==='POST'){ $id=integer($d['product_id']??0,1);productExtras($id);if(!empty($d['saved']))query('INSERT IGNORE INTO wishlist(user_id,product_id) VALUES(?,?)',[$u['id'],$id]);else query('DELETE FROM wishlist WHERE user_id=? AND product_id=?',[$u['id'],$id]);return ['ok'=>true];}
 }
 if(preg_match('#^/products/(\d+)/review$#',$path,$m)&&$method==='POST'){
  $u=role(['customer']);$id=(int)$m[1];$verified=one("SELECT oi.id FROM order_items oi JOIN variants v ON v.id=oi.variant_id JOIN orders o ON o.id=oi.order_id WHERE o.user_id=? AND o.status='delivered' AND v.product_id=? LIMIT 1",[$u['id'],$id]);if(!$verified)fail('Reviews are available after delivery of a purchased item.',403);
  query("INSERT INTO reviews(user_id,product_id,rating,body) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),body=VALUES(body),status='pending'",[$u['id'],$id,integer($d['rating']??0,1,5),required($d,'body',2000)]);return ['ok'=>true];
 }
 if($path==='/reviews'&&$method==='GET'){role(['admin']);return rows('SELECT r.*,p.name AS product_name FROM reviews r JOIN products p ON p.id=r.product_id ORDER BY r.id DESC LIMIT 200');}
 if(preg_match('#^/reviews/(\d+)$#',$path,$m)&&$method==='POST'){role(['admin']);if(!in_array($d['status']??'',['approved','rejected'],true))fail('Invalid review decision.');query('UPDATE reviews SET status=? WHERE id=?',[$d['status'],$m[1]]);audit('review_moderated','review:'.$m[1]);return ['ok'=>true];}
 if($path==='/stock-alerts'&&$method==='POST'){$u=role(['customer']);$id=integer($d['variant_id']??0,1);if(!one("SELECT v.id FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND p.status='published'",[$id]))fail('Product unavailable.',404);query('INSERT INTO stock_alerts(user_id,variant_id) VALUES(?,?) ON DUPLICATE KEY UPDATE sent_at=NULL',[$u['id'],$id]);return ['ok'=>true];}
 if(preg_match('#^/catalog/(\d+)/specifications$#',$path,$m)&&$method==='POST'){
  role(['admin']);$spec=[];foreach(['materials','dimensions','care','maker','lead_time','personalization'] as $key)$spec[$key]=mb_substr(trim((string)($d[$key]??'')),0,1000);
  query('UPDATE products SET specifications=? WHERE id=?',[json_encode($spec),$m[1]]);audit('specifications_updated','product:'.$m[1]);return ['ok'=>true];
 }
 if(preg_match('#^/catalog/(\d+)/gallery$#',$path,$m)){
  role(['admin']);$id=(int)$m[1];if($method==='GET')return rows('SELECT * FROM product_images WHERE product_id=? ORDER BY position,id',[$id]);
  if($method==='POST'){
   if((int)one('SELECT COUNT(*) AS n FROM product_images WHERE product_id=?',[$id])['n']>=10)fail('Use up to ten gallery images.');
   $old=one('SELECT image FROM products WHERE id=?',[$id]);if(!$old)fail('Product not found.',404);
   $f=$_FILES['image']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>3000000)fail('Upload a JPG, PNG or WebP up to 3 MB.');
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png','image/webp'])||!getimagesize($f['tmp_name']))fail('Use a valid JPG, PNG or WebP image.');
   $name=bin2hex(random_bytes(20));$dir=__DIR__.'/../../storage/products';if(!is_dir($dir))mkdir($dir,0700,true);if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))fail('Could not save image.',500);
   try{query('INSERT INTO product_images(product_id,image,alt) VALUES(?,?,?)',[$id,'upload:'.$name,mb_substr(trim((string)($d['alt']??'')),0,200)]);}catch(Throwable $e){unlink($dir.'/'.$name);throw $e;}audit('gallery_image_added','product:'.$id);return ['ok'=>true];
  }
 }
 if(preg_match('#^/gallery/(\d+)$#',$path,$m)&&$method==='DELETE'){role(['admin']);query('DELETE FROM product_images WHERE id=?',[$m[1]]);return ['ok'=>true];}
 if(preg_match('#^/returns/(\d+)/refund$#',$path,$m)&&$method==='POST'){
  role(['admin']);return tx(function()use($m,$d){$r=one('SELECT * FROM returns WHERE id=? FOR UPDATE',[$m[1]]);if(!$r||$r['status']!=='resolved')fail('Resolve the inspected return before recording payment.');if($r['refund_status']==='paid')return ['ok'=>true];$status=$d['status']??'';if(!in_array($status,['pending','paid','failed'],true))fail('Choose a valid payment status.');$ref=required($d,'reference',200);query('UPDATE returns SET refund_status=?,refund_reference=?,refund_paid_at=IF(?=\'paid\',UTC_TIMESTAMP(),NULL) WHERE id=?',[$status,$ref,$status,$r['id']]);queueMail((int)$r['user_id'],'Refund update','Your refund is '.$status.'. Reference: '.$ref);audit('refund_'.$status,'return:'.$r['id']);return ['ok'=>true];});
 }
 if(preg_match('#^/orders/(\d+)/receipt$#',$path,$m)&&$method==='GET'){
  $o=orderDetail((int)$m[1]);$u=actor();if(!in_array($u['role'],['customer','admin']))fail('Not allowed.',403);$h=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$cash=fn($v)=>'PHP '.number_format((int)$v/100,2);
  header('Content-Type: text/html; charset=utf-8');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
  echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Order summary '.$h($o['reference']).'</title><style>body{font:16px/1.6 Arial;max-width:800px;margin:50px auto;padding:24px;color:#111}table{width:100%;border-collapse:collapse}td,th{padding:12px;text-align:left;border-bottom:1px solid #ddd}h1{font-size:32px}</style><h1>Crafts N Hand</h1><h2>Order summary '.$h($o['reference']).'</h2><p>'.$h($o['created_at']).' UTC · '.$h($o['status']).'</p><table><tr><th>Item</th><th>Quantity</th><th>Amount</th></tr>';
  foreach($o['items'] as $i)echo '<tr><td>'.$h($i['name']).'</td><td>'.$h($i['quantity']).'</td><td>'.$cash($i['price']*$i['quantity']).'</td></tr>';
  echo '</table><p>Delivery: '.$cash($o['fee']).'</p><h2>Total: '.$cash($o['total']).'</h2><p>Payment: Cash on Delivery · '.$h($o['cash_status']).'</p><p>Order summary only. This document is not a tax invoice or proof of payment. Use your browser’s Print command to save a PDF.</p></html>';exit;
 }
 if($path==='/reports'&&$method==='GET'){
  role(['admin']);$days=max(1,min(365,(int)($_GET['days']??30)));
  return ['days'=>$days,'sales'=>rows("SELECT DATE(created_at) AS day,COUNT(*) AS orders,COALESCE(SUM(CASE WHEN status='delivered' THEN total ELSE 0 END),0) AS delivered_sales FROM orders WHERE created_at>=UTC_TIMESTAMP()-INTERVAL ? DAY GROUP BY DATE(created_at) ORDER BY day",[$days]),'top_products'=>rows("SELECT oi.name,SUM(oi.quantity) AS quantity,SUM(oi.price*oi.quantity) AS sales FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.status='delivered' AND o.created_at>=UTC_TIMESTAMP()-INTERVAL ? DAY GROUP BY oi.name ORDER BY sales DESC LIMIT 10",[$days]),'refunds'=>one("SELECT COALESCE(SUM(refund_amount),0) AS amount FROM returns WHERE refund_status='paid' AND refund_paid_at>=UTC_TIMESTAMP()-INTERVAL ? DAY",[$days])];
 }
 if($path==='/export/inventory'&&$method==='GET'){
  role(['admin','staff']);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="inventory.csv"');$out=fopen('php://output','w');fputcsv($out,['name','category','description','sku','variant','price_centavos','on_hand','reserved','damaged','reorder_point']);
  $stmt=query('SELECT p.name,p.category,p.description,v.sku,v.name,v.price,v.on_hand,v.reserved,v.damaged,v.reorder_point FROM variants v JOIN products p ON p.id=v.product_id ORDER BY p.id,v.id');
  while($row=$stmt->fetch(PDO::FETCH_NUM)){foreach($row as &$value)if(is_string($value)&&preg_match('/^[=+@-]/',ltrim($value)))$value="'".$value;unset($value);fputcsv($out,$row);}fclose($out);exit;
 }
 if($path==='/import/catalog'&&$method==='POST'){
  role(['admin']);$file=$_FILES['csv']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>1000000)fail('Choose a CSV up to 1 MB.');
  $handle=fopen($file['tmp_name'],'r');$header=fgetcsv($handle,0,',','"','');if(!$header)fail('CSV has no header.');$header=array_map(fn($h)=>trim($h),$header);$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);$keys=['name','category','description','sku','variant','price_centavos'];foreach($keys as $key)if(!in_array($key,$header,true))fail('Missing CSV column: '.$key);
  $records=[];while(($row=fgetcsv($handle,0,',','"',''))!==false){if(count($row)===1&&($row[0]===null||trim($row[0])===''))continue;if(count($row)!==count($header))fail('CSV columns do not match the header.');$r=array_combine($header,$row);$record=[];foreach(['name'=>150,'category'=>80,'description'=>3000,'sku'=>80,'variant'=>80] as $key=>$max)$record[$key]=required($r,$key,$max);$record['price']=integer($r['price_centavos'],0,100000000);$records[]=$record;if(count($records)>300)fail('Import up to 300 rows at a time.');}fclose($handle);if(!$records)fail('No catalog rows found.');
  $skus=array_column($records,'sku');if(count(array_unique(array_map('strtolower',$skus)))!==count($skus))fail('Each SKU must occur only once per import.');
  return tx(function()use($records){foreach($records as $r){$v=one('SELECT id FROM variants WHERE sku=? FOR UPDATE',[$r['sku']]);if($v){query('UPDATE variants SET name=?,price=? WHERE id=?',[$r['variant'],$r['price'],$v['id']]);continue;}$p=one('SELECT id FROM products WHERE name=? AND category=? ORDER BY id LIMIT 1',[$r['name'],$r['category']]);if(!$p){query("INSERT INTO products(name,category,description,status) VALUES(?,?,?,'draft')",[$r['name'],$r['category'],$r['description']]);$p=['id'=>(int)db()->lastInsertId()];}query('INSERT INTO variants(product_id,name,sku,price) VALUES(?,?,?,?)',[$p['id'],$r['variant'],$r['sku'],$r['price']]);}audit('catalog_import','catalog',['rows'=>count($records)]);return ['rows'=>count($records)];});
 }
 if($path==='/export/orders'&&$method==='GET'){
  role(['admin']);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="orders.csv"');$out=fopen('php://output','w');fputcsv($out,['Reference','Created UTC','Status','Subtotal centavos','Delivery centavos','Total centavos','Cash status']);$stmt=query('SELECT reference,created_at,status,subtotal,fee,total,cash_status FROM orders ORDER BY id');while($row=$stmt->fetch(PDO::FETCH_NUM))fputcsv($out,$row);fclose($out);exit;
 }
 return null;
}
