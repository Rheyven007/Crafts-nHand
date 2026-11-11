<?php
declare(strict_types=1);
require __DIR__.'/../app/database.php';require __DIR__.'/../app/auth.php';require __DIR__.'/../app/services/workflows.php';
$_SESSION=['user_id'=>(int)$argv[1]];
while(microtime(true)<(float)$argv[3])usleep(1000);
try{$o=checkout(['key'=>$argv[2],'address'=>null,'recipient'=>'Test Recipient','phone'=>'09000000000','street'=>'123 Fictional Lane','barangay'=>'Sample','city'=>'Manila','postal_code'=>'1000','zone'=>'Demo Manila','items'=>[['variant_id'=>5,'quantity'=>1]]]);echo json_encode(['id'=>$o['id']]);}catch(ApiError $e){echo json_encode(['error'=>$e->status]);}
