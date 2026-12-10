<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

define('ITLYMPICS_OUTBOX_WORKER', true);

require_once __DIR__ . '/../includes/db.php';

$lock = fopen(mongoOutboxLockPath(), 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

try {
    mongoFlushOutbox($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, mongoRedact($e->getMessage()) . PHP_EOL);
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
