<?php
declare(strict_types=1);
require_once __DIR__.'/philippines.php';
function deliveryPreviewAvailable(?array $base=null): bool {
 $base??=require __DIR__.'/../config.php';
 $host=strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
 return (!empty($base['delivery_preview'])||!empty($base['demo']))&&in_array($host,['localhost','127.0.0.1','::1'],true)&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
}
function deliverySetupReady(?array $settings=null,?array $base=null): bool {
 $settings??=require __DIR__.'/../commerce-config.php';$base??=require __DIR__.'/../config.php';
 return !empty($base['delivery_ready'])&&(!empty($settings['coverage'])||deliveryPreviewAvailable($base));
}
function barangayNameKey(string $value): string {return mb_strtolower(trim(preg_replace('/\s+/u',' ',preg_replace('/^(barangay|brgy\.?)\s+/iu','',trim($value)))));}
function deliveryQuote(array $d,?array $settings=null,?array $base=null): array {
 $settings??=require __DIR__.'/../commerce-config.php';$base??=require __DIR__.'/../config.php';
 $location=validatePhilippineLocation($d);$barangay=required($d,'barangay',150);
 if(empty($settings['coverage'])){
  if(deliveryPreviewAvailable($base)&&!empty($base['delivery_ready']))return ['fee'=>(int)$base['fee'],'min_days'=>null,'max_days'=>null,'city'=>$location['city'],'province'=>$location['province'],'preview'=>true];
  fail('The store has not configured its delivery areas yet. Please ask the store administrator.',503);
 }
 foreach($settings['coverage'] as $area){
  if(!empty($area['province'])&&philippineNameKey((string)$area['province'])!==philippineNameKey($location['province']))continue;
  if(philippineNameKey((string)($area['city']??''))!==philippineNameKey($location['city']))continue;
  $barangays=$area['barangays']??[];
  if($barangays&&!in_array(barangayNameKey($barangay),array_map(fn($v)=>barangayNameKey((string)$v),$barangays),true))continue;
  $fee=filter_var($area['fee']??null,FILTER_VALIDATE_INT);
  $hasEstimate=isset($area['min_days'],$area['max_days']);$min=$hasEstimate?filter_var($area['min_days'],FILTER_VALIDATE_INT):null;$max=$hasEstimate?filter_var($area['max_days'],FILTER_VALIDATE_INT):null;
  if($fee===false||$fee<0||($hasEstimate&&($min===false||$min<1||$max===false||$max<$min)))fail('The store delivery settings need attention. Please ask the store administrator.',503);
  return ['fee'=>$fee,'min_days'=>$min,'max_days'=>$max,'city'=>$location['city'],'province'=>$location['province'],'preview'=>false];
 }
 fail('This address is outside the store delivery coverage. Ask the store administrator about available delivery options.',422);
}
