<?php
declare(strict_types=1);
require __DIR__.'/../app/database.php';$c=require __DIR__.'/../app/commerce-config.php';
if(!preg_match('#^https://#',$c['base_url'])){http_response_code(503);exit('Configure CNH_BASE_URL first.');}
header('Content-Type: application/xml; charset=utf-8');$h=fn($v)=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$h($c['base_url'].'/').'</loc></url>';
foreach(rows("SELECT DISTINCT p.id FROM products p JOIN variants v ON v.product_id=p.id WHERE p.status='published'") as $p)echo '<url><loc>'.$h($c['base_url'].'/product.php?id='.$p['id']).'</loc></url>';echo '</urlset>';
