<?php
declare(strict_types=1);
require __DIR__.'/../app/auth.php';
require __DIR__.'/../app/services/philippines.php';
$base=['country'=>'PH','province'=>'Metro Manila','city'=>'Manila','postal_code'=>'1000'];
validatePhilippineAddress($base);
validatePhilippineAddress(['country'=>'PH','province'=>'Cavite','city'=>'City of Imus','postal_code'=>'4103']);
foreach([['country'=>'US'],['province'=>'California'],['province'=>'Laguna','city'=>'Manila'],['postal_code'=>'abcd'],['postal_code'=>'12345']] as $change){try{validatePhilippineAddress(array_merge($base,$change));throw new RuntimeException('Invalid address was accepted.');}catch(ApiError $error){if($error->status!==422)throw $error;}}
echo "Philippine address validation passed.\n";
