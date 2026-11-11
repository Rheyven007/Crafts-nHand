<?php
declare(strict_types=1);
$accounts=[['Maya Santos','customer'],['Bea Reyes','admin'],['Noah Cruz','staff'],['Eli Garcia','express'],['Sam Rivera','system'],['Luca Flores','customer2'],['Alex Ramos','express2']];
$seedPassword=(string)(getenv('CNH_DEMO_SEED_PASSWORD')?:bin2hex(random_bytes(24)));
if(strlen($seedPassword)<12)throw new RuntimeException('CNH_DEMO_SEED_PASSWORD must be at least 12 characters.');
foreach($accounts as [$name,$label]){if(one('SELECT id FROM users WHERE email=?',[$label.'@cnh.demo']))continue;$role=preg_replace('/\d+$/','',$label);query('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)',[$name,$label.'@cnh.demo',password_hash($seedPassword,PASSWORD_DEFAULT),$role]);}
if(!one('SELECT id FROM products LIMIT 1')){
 tx(function(){
 $catalog=[
 ['Woven coaster set','Home & living','A little warmth for your daily rituals. Four handwoven coasters made with natural fibers.','coaster',[['Natural','CNH-COAST-N',18000,20],['Terracotta','CNH-COAST-T',18000,2]]],
 ['Hand-painted tote','Bags & accessories','Carry a small piece of art. A sturdy cotton tote, painted with a playful botanical motif.','tote',[['Sage','CNH-TOTE-S',35000,15],['Ochre','CNH-TOTE-O',35000,8]]],
 ['Clay charm keychain','Bags & accessories','A tiny companion with plenty of character. Hand-shaped clay with a polished brass ring.','charm',[['Peach','CNH-CHARM-P',12000,1],['Sky','CNH-CHARM-B',12000,0]]],
 ['Everyday woven basket','Home & living','A home for all the little things, woven slowly by hand.','basket',[['Natural','CNH-BASKET-N',48000,9]]],
 ['Botanical pocket journal','Paper & gifts','Make room for your next idea. A hand-bound journal with recycled paper and a leaf print cover.','journal',[['Forest','CNH-JOURNAL-F',22000,12]]],
 ['Little clay vase','Home & living','Soft curves, earthy texture. A small handmade vase for stems and sunny corners.','vase',[['Sand','CNH-VASE-S',29000,7]]],
 ];
 foreach($catalog as [$name,$cat,$desc,$image,$variants]){query('INSERT INTO products(name,category,description,image) VALUES(?,?,?,?)',[$name,$cat,$desc,$image]);$id=(int)db()->lastInsertId();foreach($variants as [$variant,$sku,$price,$stock])query('INSERT INTO variants(product_id,name,sku,price,on_hand) VALUES(?,?,?,?,?)',[$id,$variant,$sku,$price,$stock]);}
 });
}
