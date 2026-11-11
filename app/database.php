<?php
declare(strict_types=1);
function db(): PDO {
    static $pdo;
    if (!$pdo) { $c=require __DIR__.'/config.php'; $pdo=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci"); $pdo->exec("SET time_zone = '+00:00'"); }
    return $pdo;
}
function query(string $sql,array $args=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($args); return $s; }
function rows(string $sql,array $args=[]): array { return query($sql,$args)->fetchAll(); }
function one(string $sql,array $args=[]): ?array { return query($sql,$args)->fetch() ?: null; }
function tx(callable $fn): mixed { db()->beginTransaction(); try { $r=$fn(); db()->commit(); return $r; } catch(Throwable $e) { if(db()->inTransaction()) db()->rollBack(); throw $e; } }
