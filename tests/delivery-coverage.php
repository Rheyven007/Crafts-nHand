<?php
declare(strict_types=1);
require __DIR__.'/../app/auth.php';
require __DIR__.'/../app/services/delivery.php';
function check(bool $result,string $label): void {if(!$result)throw new RuntimeException($label);echo "PASS $label\n";}
function rejected(callable $fn,int $status,string $label): void {try{$fn();throw new RuntimeException($label);}catch(ApiError $e){check($e->status===$status,$label);}}
$_SERVER['HTTP_HOST']='127.0.0.1:8080';$_SERVER['REMOTE_ADDR']='127.0.0.1';
$base=['fee'=>5000,'zone'=>'Local preview','delivery_ready'=>true,'delivery_preview'=>true];$empty=['coverage'=>[]];
$manila=['country'=>'PH','province'=>'Metro Manila','city'=>'City of Manila','barangay'=>'Brgy. Ermita'];
$q=deliveryQuote($manila,$empty,$base);check($q['fee']===5000&&$q['preview']===true&&$q['min_days']===null,'Local preview uses existing fee without inventing an ETA');
$q=deliveryQuote(['province'=>'Davao del Sur','city'=>'Davao','barangay'=>'Poblacion'],$empty,$base);check($q['preview']===true,'Local preview accepts another valid Philippine city');
$_SERVER['REMOTE_ADDR']='203.0.113.20';rejected(fn()=>deliveryQuote($manila,$empty,$base),503,'Remote visitors cannot use local preview coverage');
check(!deliverySetupReady($empty,$base),'Unconfigured live store is not marked delivery-ready');
$settings=['coverage'=>[['province'=>'Metro Manila','city'=>'Manila','barangays'=>['Ermita'],'fee'=>7500,'min_days'=>2,'max_days'=>5]]];
$q=deliveryQuote($manila,$settings,$base);check($q['fee']===7500&&!$q['preview'],'Configured coverage matches city and barangay prefixes');
rejected(fn()=>deliveryQuote(array_merge($manila,['barangay'=>'Other barangay']),$settings,$base),422,'Unserved barangays remain restricted');
rejected(fn()=>deliveryQuote(['province'=>'Laguna','city'=>'Santa Rosa','barangay'=>'Poblacion'],['coverage'=>[['province'=>'Nueva Ecija','city'=>'Santa Rosa','barangays'=>[],'fee'=>5000]]],$base),422,'Cities with the same name in different provinces do not match');
rejected(fn()=>deliveryQuote(array_merge($manila,['country'=>'US']),$settings,$base),422,'Non-Philippine addresses are rejected');
