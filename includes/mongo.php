<?php

loadMongoEnv(__DIR__ . '/../.env');

function loadMongoEnv(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        $separator = strpos($line, '=');
        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));
        if ($key === '') {
            continue;
        }

        if (
            strlen($value) >= 2 &&
            (($value[0] === '"' && substr($value, -1) === '"') ||
                ($value[0] === "'" && substr($value, -1) === "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

function mongoRedact(string $message): string
{
    $uri = getenv('MONGO_URI');
    if (is_string($uri) && $uri !== '') {
        $message = str_replace($uri, '[redacted-uri]', $message);
        if (preg_match('#://([^:/]+):([^@]+)@#', $uri, $credentials) === 1) {
            $message = str_replace($credentials[2], '[redacted]', $message);
        }
    }

    $redacted = preg_replace('#://[^:]+:[^@]+@#', '://[redacted]@', $message);

    return is_string($redacted) ? $redacted : $message;
}

function mongoQueue(PDO $pdo, string $operation, int $documentId): void
{
    if ($documentId < 1) {
        return;
    }

    if ($pdo->inTransaction()) {
        $GLOBALS['mongo_sync_queue'][] = [
            'operation' => $operation,
            'document_id' => $documentId
        ];
        return;
    }

    mongoRun($pdo, $operation, $documentId, null);
}

function mongoDiscardQueue(): void
{
    $GLOBALS['mongo_sync_queue'] = [];
}

function mongoFlushQueue(PDO $pdo): void
{
    $pending = $GLOBALS['mongo_sync_queue'] ?? [];
    $GLOBALS['mongo_sync_queue'] = [];

    foreach ($pending as $item) {
        $operation = $item['operation'] ?? null;
        $documentId = (int) ($item['document_id'] ?? 0);

        try {
            if (!is_string($operation) || $documentId < 1) {
                throw new RuntimeException('Invalid MongoDB sync queue item.');
            }

            mongoRun($pdo, $operation, $documentId, null);
        } catch (Throwable $e) {
            if (!is_string($operation) || $documentId < 1) {
                continue;
            }

            $error = mongoRedact($e->getMessage());
            if (strlen($error) > 480) {
                $error = substr($error, 0, 480);
            }

            mongoInsertOutbox($pdo, $operation, $documentId, $error);
        }
    }
}

function mongoRun(PDO $pdo, string $operation, int $documentId, ?int $outboxId): void
{
    try {
        if (!function_exists('mongoApply')) {
            throw new RuntimeException('MongoDB sync is not loaded.');
        }

        mongoApply($pdo, $operation, $documentId);

        if ($outboxId !== null) {
            $stmt = $pdo->prepare(
                "UPDATE mongo_outbox
                 SET sent_at = NOW(), last_error = NULL
                 WHERE outbox_id = ?"
            );
            $stmt->execute([$outboxId]);
        }
    } catch (Throwable $e) {
        $error = mongoRedact($e->getMessage());
        if (strlen($error) > 480) {
            $error = substr($error, 0, 480);
        }

        if ($outboxId !== null) {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE mongo_outbox
                     SET attempts = attempts + 1, last_error = ?
                     WHERE outbox_id = ?"
                );
                $stmt->execute([$error, $outboxId]);
            } catch (Throwable $updateError) {
                return;
            }
            return;
        }

        mongoInsertOutbox($pdo, $operation, $documentId, $error);
    }
}

function mongoEnsureOutbox(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mongo_outbox (
            outbox_id INT AUTO_INCREMENT PRIMARY KEY,
            operation VARCHAR(40) NOT NULL,
            document_id INT NOT NULL,
            attempts INT NOT NULL DEFAULT 0,
            last_error VARCHAR(500) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME DEFAULT NULL,
            KEY idx_mongo_outbox_pending (sent_at, attempts, outbox_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $ready = true;
}

function mongoInsertOutbox(PDO $pdo, string $operation, int $documentId, string $error): void
{
    try {
        mongoEnsureOutbox($pdo);

        $existing = $pdo->prepare(
            "SELECT outbox_id
             FROM mongo_outbox
             WHERE sent_at IS NULL
               AND operation = ?
               AND document_id = ?
             LIMIT 1"
        );
        $existing->execute([$operation, $documentId]);

        if ($existing->fetchColumn()) {
            $stmt = $pdo->prepare(
                "UPDATE mongo_outbox
                 SET attempts = attempts + 1, last_error = ?
                 WHERE sent_at IS NULL
                   AND operation = ?
                   AND document_id = ?"
            );
            $stmt->execute([$error, $operation, $documentId]);
            mongoScheduleOutboxFlush();
            return;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO mongo_outbox (operation, document_id, attempts, last_error)
             VALUES (?, ?, 1, ?)"
        );
        $stmt->execute([$operation, $documentId, $error]);
        mongoScheduleOutboxFlush();
    } catch (Throwable $e) {
        return;
    }
}

function mongoOutboxLockPath(): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'itlympics-mongo-outbox.lock';
}

function mongoPhpBinary(): string
{
    $candidates = [
        'C:\\xampp\\php\\php.exe',
        PHP_BINARY
    ];

    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || $candidate === '' || !is_file($candidate)) {
            continue;
        }

        if (preg_match('/php(?:\.exe)?$/i', $candidate) === 1) {
            return $candidate;
        }
    }

    return '';
}

function mongoScheduleOutboxFlush(): void
{
    if (PHP_SAPI === 'cli' || defined('ITLYMPICS_OUTBOX_WORKER')) {
        return;
    }

    static $scheduled = false;
    if ($scheduled) {
        return;
    }
    $scheduled = true;

    $php = mongoPhpBinary();
    $script = __DIR__ . '/../actions/flush_mongo_outbox.php';
    if ($php === '' || !is_file($script)) {
        return;
    }

    $lock = fopen(mongoOutboxLockPath(), 'c');
    if ($lock === false) {
        return;
    }

    $busy = !flock($lock, LOCK_EX | LOCK_NB);
    if (!$busy) {
        flock($lock, LOCK_UN);
    }
    fclose($lock);
    if ($busy) {
        return;
    }

    $command = 'start /B "" '
        . escapeshellarg($php) . ' '
        . escapeshellarg($script)
        . ' > NUL 2>&1';
    $handle = @popen($command, 'r');
    if (is_resource($handle)) {
        pclose($handle);
    }
}

function mongoFlushOutbox(PDO $pdo): void
{
    try {
        mongoEnsureOutbox($pdo);

        $stmt = $pdo->query(
            "SELECT outbox_id, operation, document_id
             FROM mongo_outbox
             WHERE sent_at IS NULL
               AND attempts < 20
             ORDER BY outbox_id
             LIMIT 20"
        );

        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            mongoRun(
                $pdo,
                $row['operation'],
                (int) $row['document_id'],
                (int) $row['outbox_id']
            );
        }
    } catch (Throwable $e) {
        return;
    }
}

function mongoManager(): MongoDB\Driver\Manager
{
    static $manager = null;

    if ($manager instanceof MongoDB\Driver\Manager) {
        return $manager;
    }

    if (!extension_loaded('mongodb')) {
        throw new RuntimeException('The MongoDB PHP extension is not enabled.');
    }

    $uri = getenv('MONGO_URI');
    if (!is_string($uri) || trim($uri) === '') {
        throw new RuntimeException('MONGO_URI is not set.');
    }

    $manager = new MongoDB\Driver\Manager(trim($uri), [
        'serverSelectionTimeoutMS' => 8000,
        'connectTimeoutMS' => 8000
    ]);

    return $manager;
}

function mongoDatabaseName(): string
{
    static $name = null;
    if (is_string($name)) {
        return $name;
    }

    $uri = getenv('MONGO_URI');
    if (!is_string($uri) || trim($uri) === '') {
        throw new RuntimeException('MONGO_URI is not set.');
    }

    $parts = parse_url(trim($uri));
    $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';
    $database = explode('?', trim($path, '/'))[0];

    if ($database === '') {
        throw new RuntimeException('MONGO_URI is missing a database name.');
    }

    $name = $database;
    return $name;
}

function mongoEnsureIndexes(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $definitions = [
        'users' => [
            ['key' => ['email' => 1], 'name' => 'uniq_email', 'unique' => true],
            [
                'key' => ['student_id' => 1],
                'name' => 'uniq_student_id',
                'unique' => true,
                'partialFilterExpression' => ['student_id' => ['$type' => 'string']]
            ]
        ],
        'categories' => [
            ['key' => ['category_name' => 1], 'name' => 'uniq_category_name', 'unique' => true]
        ],
        'events' => [
            ['key' => ['category._id' => 1], 'name' => 'category'],
            ['key' => ['event_status' => 1], 'name' => 'event_status']
        ],
        'registrations' => [
            ['key' => ['event._id' => 1, 'members.user_id' => 1], 'name' => 'event_member'],
            ['key' => ['event._id' => 1, 'status' => 1, 'cancelled_at' => 1], 'name' => 'event_status'],
            ['key' => ['members.user_id' => 1], 'name' => 'member_user'],
            ['key' => ['status' => 1, 'cancelled_at' => 1], 'name' => 'status_open']
        ],
        'invitation_codes' => [
            ['key' => ['used_at' => 1], 'name' => 'used_at']
        ],
        'audit_logs' => [
            ['key' => ['created_at' => -1], 'name' => 'created_at'],
            ['key' => ['actor_user_id' => 1], 'name' => 'actor_user_id'],
            ['key' => ['action' => 1], 'name' => 'action']
        ]
    ];

    $database = mongoDatabaseName();
    $manager = mongoManager();

    foreach ($definitions as $collection => $indexes) {
        $command = new MongoDB\Driver\Command([
            'createIndexes' => $collection,
            'indexes' => $indexes
        ]);
        $manager->executeCommand($database, $command);
    }

    $ready = true;
}

function mongoReplace(string $collection, array $document): void
{
    mongoBulkReplace($collection, [$document]);
}

function mongoBulkReplace(string $collection, array $documents): void
{
    if ($documents === []) {
        mongoEnsureIndexes();
        return;
    }

    mongoEnsureIndexes();

    foreach (array_chunk($documents, 500) as $chunk) {
        $bulk = new MongoDB\Driver\BulkWrite(['ordered' => false]);
        foreach ($chunk as $document) {
            $bulk->update(
                ['_id' => $document['_id']],
                $document,
                ['upsert' => true]
            );
        }

        mongoManager()->executeBulkWrite(mongoDatabaseName() . '.' . $collection, $bulk);
    }
}

function mongoRemove(string $collection, int $id): void
{
    mongoBulkRemove($collection, [$id]);
}

function mongoBulkRemove(string $collection, array $ids): void
{
    if ($ids === []) {
        return;
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        $bulk = new MongoDB\Driver\BulkWrite(['ordered' => false]);
        foreach ($chunk as $id) {
            $bulk->delete(['_id' => (int) $id], ['limit' => 1]);
        }

        mongoManager()->executeBulkWrite(mongoDatabaseName() . '.' . $collection, $bulk);
    }
}

function mongoUpdateMany(string $collection, array $filter, array $set, array $options = []): void
{
    $options['multi'] = true;

    $bulk = new MongoDB\Driver\BulkWrite();
    $bulk->update($filter, ['$set' => $set], $options);
    mongoManager()->executeBulkWrite(mongoDatabaseName() . '.' . $collection, $bulk);
}

class ItlympicsPDO extends PDO
{
    public function commit(): bool
    {
        try {
            $ok = parent::commit();
        } catch (Throwable $e) {
            mongoDiscardQueue();
            throw $e;
        }

        try {
            mongoFlushQueue($this);
        } catch (Throwable $e) {
            error_log(mongoRedact($e->getMessage()));
        }

        return $ok;
    }

    public function rollBack(): bool
    {
        if (!$this->inTransaction()) {
            return false;
        }

        $ok = parent::rollBack();
        if ($ok) {
            mongoDiscardQueue();
        }

        return $ok;
    }
}
