<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../includes/db.php';

try {
    $counts = mongoBackfill($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, mongoRedact($e->getMessage()) . PHP_EOL);
    exit(1);
}

foreach ($counts as $collection => $count) {
    echo $collection . ' ' . $count . PHP_EOL;
}

echo "synced\n";
