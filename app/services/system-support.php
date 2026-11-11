<?php
declare(strict_types=1);
function supportIdentity(): array {
 $u=isset($_SESSION['user_id'])?actor():null;
 if(!isset($_SESSION['support_key']))$_SESSION['support_key']=bin2hex(random_bytes(32));
 return ['user'=>$u,'staff'=>$u&&$u['role']==='system','hash'=>hash('sha256',$_SESSION['support_key']),'reader'=>$u?'user:'.$u['id']:'guest:'.hash('sha256',$_SESSION['support_key'])];
}
function supportThread(int $id,array $identity): array {
 $t=one('SELECT * FROM system_support_threads WHERE id=?',[$id]);
 if(!$t||(!$identity['staff']&&(!isset($identity['user']['id'])||(int)$t['user_id']!==(int)$identity['user']['id'])&&!hash_equals($t['session_hash'],$identity['hash'])))fail('Support conversation not found.',404);return $t;
}
function supportUnread(array $identity): int {
 $where=$identity['staff']?'':' AND (t.session_hash=?'.($identity['user']?' OR t.user_id=?':'').')';$args=[$identity['reader'],$identity['staff']?0:1];
 if(!$identity['staff']){$args[]=$identity['hash'];if($identity['user'])$args[]=$identity['user']['id'];}
 return (int)one('SELECT COUNT(*) AS total FROM system_support_messages m JOIN system_support_threads t ON t.id=m.thread_id WHERE m.id>COALESCE((SELECT message_id FROM system_support_reads WHERE thread_id=t.id AND reader_key=?),0) AND m.is_staff=?'.$where,$args)['total'];
}
function systemSupportRoute(string $method,string $path,array $d): mixed {
 $identity=supportIdentity();$u=$identity['user'];
 if($path==='/support/badges'&&$method==='GET')return ['support'=>supportUnread($identity)];
 if($path==='/support'&&$method==='GET'){
  $args=[$identity['reader'],$identity['staff']?0:1];$where='';if(!$identity['staff']){$where=' WHERE (t.session_hash=?'.($u?' OR t.user_id=?':'').')';$args[]=$identity['hash'];if($u)$args[]=$u['id'];}
  return rows('SELECT t.id,t.name,t.subject,t.updated_at,(SELECT body FROM system_support_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS preview,(SELECT COUNT(*) FROM system_support_messages m WHERE m.thread_id=t.id AND m.id>COALESCE((SELECT message_id FROM system_support_reads WHERE thread_id=t.id AND reader_key=?),0) AND m.is_staff=?) AS unread FROM system_support_threads t'.$where.' ORDER BY updated_at DESC,t.id DESC LIMIT 100',$args);
 }
 if($path==='/support'&&$method==='POST'){
  if($identity['staff'])fail('Choose a support conversation to reply.',422);if(!filter_var($d['request_agent']??false,FILTER_VALIDATE_BOOLEAN))fail('Choose Talk to a real agent to start a live support conversation.',422);rateLimit('public-support-create',15);$body=required($d,'body',3000);$name=$u?$u['name']:required($d,'name',100);$email=trim((string)($d['email']??''));if($email!==''&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190))fail('Enter a valid email address.');
  return tx(function()use($u,$identity,$body,$name,$email){$t=one('SELECT id FROM system_support_threads WHERE session_hash=?'.($u?' OR user_id=?':'').' ORDER BY id LIMIT 1',$u?[$identity['hash'],$u['id']]:[$identity['hash']]);if(!$t){query('INSERT INTO system_support_threads(user_id,session_hash,name,email) VALUES(?,?,?,?)',[$u['id']??null,$identity['hash'],$name,$email?:null]);$id=(int)db()->lastInsertId();}else $id=(int)$t['id'];query('INSERT INTO system_support_messages(thread_id,sender_id,is_staff,body) VALUES(?,?,0,?)',[$id,$u['id']??null,$body]);query('UPDATE system_support_threads SET updated_at=UTC_TIMESTAMP() WHERE id=?',[$id]);return ['id'=>$id];});
 }
 if(preg_match('#^/support/(\d+)$#',$path,$m)){
  $t=supportThread((int)$m[1],$identity);
  if($method==='GET')return ['thread'=>['id'=>$t['id'],'name'=>$t['name'],'subject'=>$t['subject']],'staff'=>$identity['staff'],'messages'=>rows('SELECT id,is_staff,body,created_at FROM system_support_messages WHERE thread_id=? AND id>? ORDER BY id LIMIT 100',[$t['id'],max(0,(int)($_GET['after']??0))])];
  if($method==='POST'){rateLimit('public-support-message',90);$body=required($d,'body',3000);return tx(function()use($t,$u,$identity,$body){query('INSERT INTO system_support_messages(thread_id,sender_id,is_staff,body) VALUES(?,?,?,?)',[$t['id'],$u['id']??null,$identity['staff']?1:0,$body]);$id=(int)db()->lastInsertId();query('UPDATE system_support_threads SET updated_at=UTC_TIMESTAMP() WHERE id=?',[$t['id']]);return ['id'=>$id];});}
 }
 if(preg_match('#^/support/(\d+)/read$#',$path,$m)&&$method==='POST'){$t=supportThread((int)$m[1],$identity);$id=integer($d['message_id']??0);if($id&&!one('SELECT id FROM system_support_messages WHERE id=? AND thread_id=?',[$id,$t['id']]))fail('Message not found.',404);query('INSERT INTO system_support_reads(thread_id,reader_key,message_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE message_id=GREATEST(message_id,VALUES(message_id))',[$t['id'],$identity['reader'],$id]);return ['ok'=>true];}
 fail('Support endpoint not found.',404);
}
function assistantReply(array $d): array {
 rateLimit('faq-assistant',120);$text=mb_strtolower(required($d,'message',500));$c=require __DIR__.'/../config.php';
 if(preg_match('/real agent|human|live agent|talk to.*agent|kausap.*tao/',$text)){if(preg_match('/product|order|stock|price|item/',$text))return ['message'=>'For products or orders, the store administrator can help you directly in product chat.','actions'=>[['label'=>'Talk to the store administrator','route'=>'chat']]];return ['message'=>'If you prefer a person, you can ask a system administrator for help with the website or your account. Start live support when you are ready.','actions'=>[['label'=>'Talk to a real agent','route'=>'support-agent']]];}
 $system=preg_match('/system|bug|error|broken|login|log in|sign.?in|sign.?up|register|password|account|website|hindi|ayaw|sira/', $text);
 if(!$system&&preg_match('/issue|problem/',$text)&&!preg_match('/product|stock|price|item|order|deliver|ship|return|refund|payment/',$text))$system=true;
 if($system)return ['message'=>'For account access, sign-up, password or website problems, Contact Support can help even without an account. Never send your password in a message.','actions'=>[['label'=>'Contact system support','route'=>'support']]];
 if(preg_match('/payment|pay|cod|bayad/',$text))$answer='The store accepts Cash on Delivery. Your full total is shown at checkout. For product questions, talk to the store administrator.';
 elseif(preg_match('/deliver|shipping|ship|fee|address|province|city/',$text))$answer='Save your Philippine delivery address under Account settings. Delivery availability and the exact fee are confirmed at checkout. The store administrator can help with order or product questions.';
 elseif(preg_match('/return|refund|cancel/',$text))$answer='Open My orders to check your order and available actions. Return requests follow the store policy shown in Delivery & returns. Ask the store administrator about your order.';
 elseif(preg_match('/product|stock|price|size|color|material|item|order|produkto/',$text))$answer='The store administrator can help with products, stock, prices, options and orders. You can share the product directly in your conversation. Sign in to use product chat.';
 else return ['message'=>'I am the Crafts N Hand FAQ assistant. I can help with common questions about payment, delivery and using the site. Product or order questions go to the store administrator; website and account problems go to Contact Support.','actions'=>[['label'=>'Product chat','route'=>'chat'],['label'=>'Contact system support','route'=>'support']]];
 return ['message'=>$answer,'actions'=>[['label'=>'Ask the store administrator','route'=>'chat'],['label'=>'Delivery & returns','route'=>'help']]];
}
