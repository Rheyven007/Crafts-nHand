<?php
declare(strict_types=1);
function philippinesData(): array {static $data;if(!$data)$data=json_decode(file_get_contents(__DIR__.'/../../public/assets/data/philippines.json'),true,512,JSON_THROW_ON_ERROR);return $data;}
function philippineNameKey(string $value): string {return mb_strtolower(trim(preg_replace('/\s+/u',' ',preg_replace('/^City of | City$/iu','',trim($value)))));}
function validatePhilippineLocation(array $d): array {
 if(isset($d['country'])&&$d['country']!=='PH')fail('Delivery addresses must be in the Philippines.');
 $province=null;foreach(philippinesData()['provinces'] as $item)if(philippineNameKey($item['name'])===philippineNameKey((string)($d['province']??''))){$province=$item;break;}
 if(!$province)fail('Choose a Philippine province or Metro Manila.');
 foreach($province['cities'] as $city)if(philippineNameKey($city['name'])===philippineNameKey((string)($d['city']??'')))return ['province'=>$province['name'],'city'=>$city['name'],'country'=>'PH'];
 fail('Choose a city or municipality in the selected province.');
}
function validatePhilippineAddress(array $d): void {
 validatePhilippineLocation($d);
 if(!preg_match('/^\d{4}$/',(string)($d['postal_code']??'')))fail('Enter a four-digit Philippine postal code.');
}
