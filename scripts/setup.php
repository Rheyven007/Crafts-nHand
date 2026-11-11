<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$seedDemo=in_array('--seed-demo',$argv,true);
if($seedDemo){$config=require __DIR__.'/../app/config.php';if(!$config['demo'])throw new RuntimeException('Demo seed data is disabled. Set CNH_ENV=development and CNH_DEMO=true for a private local demo.');}
require __DIR__.'/../app/database.php';
$pdo=db();
if(one("SHOW TABLES LIKE 'users'")){
    $columns=array_column(rows('SHOW COLUMNS FROM users'),'Field');
    if(!in_array('name',$columns)||!in_array('active',$columns))throw new RuntimeException('This database contains another application. Choose an empty, dedicated database.');
}
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version VARCHAR(100) PRIMARY KEY,applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
foreach(glob(__DIR__.'/../database/migrations/*.sql') as $file){$version=basename($file);if(one('SELECT version FROM schema_migrations WHERE version=?',[$version]))continue;if($version==='006_commerce.sql'){
    // Resume this migration safely when an older storefront setup already added some columns.
    $additions=['users'=>['is_guest'=>'BOOLEAN NOT NULL DEFAULT 0','contact_email'=>'VARCHAR(190) NULL','auth_version'=>'INT NOT NULL DEFAULT 0'],'products'=>['specifications'=>'JSON NULL'],'variants'=>['reorder_point'=>'INT NOT NULL DEFAULT 3'],'returns'=>['refund_status'=>"VARCHAR(20) NOT NULL DEFAULT 'not_requested'",'refund_paid_at'=>'DATETIME NULL']];
    foreach($additions as $table=>$definitions){$existing=array_column(rows('SHOW COLUMNS FROM '.$table),'Field');foreach($definitions as $column=>$definition)if(!in_array($column,$existing,true))$pdo->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);}
    foreach(explode(';',file_get_contents($file)) as $statement){$statement=trim($statement);if(str_starts_with($statement,'CREATE TABLE'))$pdo->exec($statement);}
}else{$pdo->exec(file_get_contents($file));}
query('INSERT INTO schema_migrations(version) VALUES(?)',[$version]);echo "Applied $version\n";}
if($seedDemo){
    require __DIR__.'/../database/seeds/demo.php';
    echo "Development demo seed installed; existing records were preserved.\n";
}else{
    echo "Setup complete without demo seed data. Existing records were preserved.\n";
}

