<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
$version='008_registration_rate_limits.sql';
db()->exec(file_get_contents(__DIR__.'/../database/migrations/'.$version));
query('INSERT IGNORE INTO schema_migrations(version) VALUES(?)',[$version]);
echo "Registration rate-limit table is ready. Existing accounts were preserved.\n";
