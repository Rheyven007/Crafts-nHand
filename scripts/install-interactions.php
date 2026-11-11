<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
$version='011_system_support.sql';
if(!one('SELECT version FROM schema_migrations WHERE version=?',[$version])){db()->exec(file_get_contents(__DIR__.'/../database/migrations/'.$version));query('INSERT INTO schema_migrations(version) VALUES(?)',[$version]);}
echo "Public system support is ready.\n";
