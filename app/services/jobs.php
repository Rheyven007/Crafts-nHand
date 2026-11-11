<?php
declare(strict_types=1);
function runJob(string $name,callable $work): mixed {
    query("INSERT INTO job_status(name,status,last_started) VALUES(?,'running',UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE status='running',last_started=UTC_TIMESTAMP(),error_code=NULL",[$name]);
    try {
        $result=$work();
        query("UPDATE job_status SET status='healthy',last_finished=UTC_TIMESTAMP(),last_success=UTC_TIMESTAMP(),error_code=NULL WHERE name=?",[$name]);
        return $result;
    } catch(Throwable $e) {
        try {query("UPDATE job_status SET status='failed',last_finished=UTC_TIMESTAMP(),error_code=? WHERE name=?",[$name.'_failed',$name]);query('INSERT INTO failures(code) VALUES(?)',[$name.'_failed']);}catch(Throwable $ignored){}
        throw $e;
    }
}
