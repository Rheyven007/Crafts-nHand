<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require __DIR__.'/../app/database.php';
foreach(['009_chat.sql','010_shared_chat.sql'] as $version){if(one('SELECT version FROM schema_migrations WHERE version=?',[$version]))continue;db()->exec(file_get_contents(__DIR__.'/../database/migrations/'.$version));query('INSERT INTO schema_migrations(version) VALUES(?)',[$version]);echo "Applied $version\n";}
echo "Chat is ready.\n";
