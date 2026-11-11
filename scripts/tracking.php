<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
$config=require __DIR__.'/../app/config.php';
if(!$config['demo']){fwrite(STDERR,"Simulated tracking is disabled outside explicit development demo mode.\n");exit(2);}
require __DIR__.'/../app/services/jobs.php';
function tick(): void {
 $jobs=rows("SELECT id,updated_at,status FROM orders WHERE status IN ('out_for_delivery','returning_to_warehouse')");
 foreach($jobs as $j)sample((int)$j['id'],null,$j['updated_at'],$j['status']==='returning_to_warehouse');
 foreach(rows("SELECT id,order_id,updated_at,status FROM returns WHERE status IN ('out_for_pickup','picked_up')") as $j)sample((int)$j['order_id'],(int)$j['id'],$j['updated_at'],$j['status']==='picked_up');
 query('DELETE FROM positions WHERE created_at<UTC_TIMESTAMP()-INTERVAL 1 DAY');
}
function sample(int $orderId,?int $returnId,string $start,bool $reverse): void {
 $t=min(1,max(0,(time()-strtotime($start.' UTC'))/180));if($reverse)$t=1-$t;
 $x=70+660*$t;$y=170-70*sin($t*pi())+25*sin($t*pi()*3);
 query('INSERT INTO positions(order_id,return_id,x,y) VALUES(?,?,?,?)',[$orderId,$returnId,round($x,3),round($y,3)]);
}
do {runJob('tracking',fn()=>tick());if(!in_array('--once',$argv,true))sleep(5);}while(!in_array('--once',$argv,true));
