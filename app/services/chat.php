<?php
declare(strict_types=1);
function chatActor(): array {
 $u=role(['customer','admin']);if(one('SELECT id FROM users WHERE id=? AND is_guest=1',[$u['id']]))fail('Sign in with a customer account.',403);return $u;
}
function chatThread(int $id,array $u): array {
 $t=one('SELECT t.*,p.name AS product_name FROM chat_threads t LEFT JOIN products p ON p.id=t.product_id WHERE t.id=?',[$id]);
 if(!$t||($u['role']==='customer'&&(int)$t['customer_id']!==(int)$u['id']))fail('Conversation not found.',404);return $t;
}
function chatRoute(string $method,string $path,array $d): mixed {
 if(!str_starts_with($path,'/chat'))return null;$u=chatActor();
 if($path==='/chat/badges'&&$method==='GET'){
  $messages=one('SELECT COUNT(*) AS total FROM chat_messages m JOIN chat_threads t ON t.id=m.thread_id WHERE m.sender_id<>? AND m.id>COALESCE((SELECT message_id FROM chat_reads WHERE thread_id=t.id AND user_id=?),0)'.($u['role']==='customer'?' AND t.customer_id=?':''),$u['role']==='customer'?[$u['id'],$u['id'],$u['id']]:[$u['id'],$u['id']]);
  $notifications=one("SELECT COUNT(*) AS total FROM notifications WHERE user_id=? AND seen=0 AND message NOT LIKE 'New chat message%'",[$u['id']]);return ['chat'=>(int)$messages['total'],'notifications'=>(int)$notifications['total'],'support'=>supportUnread(supportIdentity())];
 }
 if($path==='/chat'&&$method==='GET')return rows("SELECT t.id,t.product_id,t.updated_at,p.name AS product_name,u.name AS customer,(SELECT COALESCE(NULLIF(body,''),IF(product_id IS NOT NULL,'Shared a product','Shared an image')) FROM chat_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS preview,(SELECT COUNT(*) FROM chat_messages m WHERE m.thread_id=t.id AND m.sender_id<>? AND m.id>COALESCE((SELECT message_id FROM chat_reads WHERE thread_id=t.id AND user_id=?),0)) AS unread FROM chat_threads t JOIN users u ON u.id=t.customer_id LEFT JOIN products p ON p.id=t.product_id".($u['role']==='customer'?' WHERE t.customer_id=?':'').' ORDER BY t.updated_at DESC,t.id DESC LIMIT 100',$u['role']==='customer'?[$u['id'],$u['id'],$u['id']]:[$u['id'],$u['id']]);
 if($path==='/chat'&&$method==='POST'){
  if($u['role']!=='customer')fail('Choose a customer conversation to reply.',403);rateLimit('chat-start',60);
  $product=empty($d['product_id'])?null:integer($d['product_id'],1);if($product&&!one("SELECT id FROM products WHERE id=? AND status='published'",[$product]))fail('Product not found.',404);
  return tx(function()use($u,$product){query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);$t=one('SELECT id FROM chat_threads WHERE customer_id=? ORDER BY id LIMIT 1',[$u['id']]);if($t)return $t;query('INSERT INTO chat_threads(customer_id) VALUES(?)',[$u['id']]);return ['id'=>(int)db()->lastInsertId()];});
 }
 if(preg_match('#^/chat/(\d+)$#',$path,$m)&&$method==='GET'){
  $t=chatThread((int)$m[1],$u);$messages=rows('SELECT m.id,m.sender_id,m.body,m.created_at,(m.image_key IS NOT NULL) AS has_image,m.product_id,p.name AS product_name,p.image AS product_image,p.status AS product_status,(SELECT MIN(price) FROM variants WHERE product_id=p.id) AS product_price,u.name,u.role FROM chat_messages m JOIN users u ON u.id=m.sender_id LEFT JOIN products p ON p.id=m.product_id WHERE m.thread_id=? AND m.id>? ORDER BY m.id LIMIT 100',[$t['id'],max(0,(int)($_GET['after']??0))]);return ['thread'=>$t,'messages'=>$messages];
 }
 if(preg_match('#^/chat/(\d+)/read$#',$path,$m)&&$method==='POST'){
  $t=chatThread((int)$m[1],$u);$id=integer($d['message_id']??0);if($id&&!one('SELECT id FROM chat_messages WHERE id=? AND thread_id=?',[$id,$t['id']]))fail('Message not found.',404);
  query('INSERT INTO chat_reads(thread_id,user_id,message_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE message_id=GREATEST(message_id,VALUES(message_id))',[$t['id'],$u['id'],$id]);return ['ok'=>true];
 }
 if(preg_match('#^/chat/(\d+)/messages$#',$path,$m)&&$method==='POST'){
  $t=chatThread((int)$m[1],$u);rateLimit('chat-send',180);$body=trim((string)($d['body']??''));if(mb_strlen($body)>3000)fail('Use up to 3000 characters.');$product=empty($d['product_id'])?null:integer($d['product_id'],1);if($product&&!one("SELECT id FROM products WHERE id=? AND status='published'",[$product]))fail('Product not found.',404);$key=null;$mime=null;$file=null;
  if(isset($_FILES['image'])&&$_FILES['image']['error']!==UPLOAD_ERR_NO_FILE){$f=$_FILES['image'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>3000000)fail('Choose an image up to 3 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$size=getimagesize($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)||!$size||$size[0]*$size[1]>25000000)fail('Use a JPG, PNG or WebP image up to 25 megapixels.');$key=bin2hex(random_bytes(20));$dir=__DIR__.'/../../storage/chat';if(!is_dir($dir))mkdir($dir,0700,true);$file=$dir.'/'.$key;if(!move_uploaded_file($f['tmp_name'],$file))fail('Could not save image.',500);}
  if($body===''&&!$key&&!$product)fail('Write a message, share a product or choose an image.');
  try{return tx(function()use($t,$u,$body,$key,$mime,$product){query('INSERT INTO chat_messages(thread_id,sender_id,body,image_key,image_mime,product_id) VALUES(?,?,?,?,?,?)',[$t['id'],$u['id'],$body,$key,$mime,$product]);$id=(int)db()->lastInsertId();query('UPDATE chat_threads SET updated_at=UTC_TIMESTAMP() WHERE id=?',[$t['id']]);$recipients=$u['role']==='admin'?[['id'=>$t['customer_id']]]:rows("SELECT id FROM users WHERE role='admin' AND active=1");foreach($recipients as $recipient)query('INSERT INTO notifications(user_id,message) VALUES(?,?)',[$recipient['id'],'New chat message'.($t['product_name']?' about '.$t['product_name']:'').'. Open Messages to reply.']);return ['id'=>$id];});}catch(Throwable $e){if($file)is_file($file)&&unlink($file);throw $e;}
 }
 if(preg_match('#^/chat/images/(\d+)$#',$path,$m)&&$method==='GET'){
  $message=one('SELECT thread_id,image_key,image_mime FROM chat_messages WHERE id=?',[$m[1]]);if(!$message||!$message['image_key'])fail('Image not found.',404);chatThread((int)$message['thread_id'],$u);$file=__DIR__.'/../../storage/chat/'.$message['image_key'];if(!is_file($file))fail('Image not found.',404);header('Content-Type: '.$message['image_mime']);header('Content-Disposition: inline; filename="chat-image"');readfile($file);exit;
 }
 fail('Chat endpoint not found.',404);
}
