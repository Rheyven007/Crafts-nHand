<?php
declare(strict_types=1);
// Keep personal contacts and policies outside source control. Values are public store information.
$local=is_file(__DIR__.'/commerce-config.local.php') ? require __DIR__.'/commerce-config.local.php' : [];
return array_merge([
 'store_name'=>'Crafts N Hand',
 'support_email'=>getenv('CNH_SUPPORT_EMAIL') ?: '',
 'support_hours'=>getenv('CNH_SUPPORT_HOURS') ?: '',
 'business_address'=>getenv('CNH_BUSINESS_ADDRESS') ?: '',
 'about'=>getenv('CNH_ABOUT') ?: 'Thoughtful handmade pieces for the home and everyday. Discover useful objects with individual character.',
 'privacy'=>getenv('CNH_PRIVACY_POLICY') ?: '',
 'terms'=>getenv('CNH_TERMS') ?: '',
 'returns_policy'=>getenv('CNH_RETURNS_POLICY') ?: '',
 // JSON: [{"city":"Manila","barangays":["Ermita"],"fee":5000,"min_days":2,"max_days":5}]. Empty barangays = all barangays in that city.
 'coverage'=>json_decode(getenv('CNH_COVERAGE_JSON') ?: '[]',true) ?: [],
 'base_url'=>rtrim(getenv('CNH_BASE_URL') ?: '', '/'),
 'mail_enabled'=>getenv('CNH_MAIL_ENABLED') === 'true',
 'mail_from'=>getenv('CNH_MAIL_FROM') ?: '',
],$local);
