
<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/mongo.php';

function auditLog(
    PDO $pdo,
    string $action,
    ?string $entity_type = null,
    ?int $entity_id = null,
    ?string $description = null
) {
    $actor_user_id = $_SESSION['user_id'] ?? null;
    $actor_role = $_SESSION['role'] ?? null;
    $actor_name = null;

    if ($actor_user_id !== null) {
        $stmt = $pdo->prepare("
            SELECT first_name, middle_name, last_name, role
            FROM users
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$actor_user_id]);
        $actor = $stmt->fetch();

        if ($actor) {
            $actor_name = trim(
                $actor['first_name'] . ' ' .
                ($actor['middle_name'] ?? '') . ' ' .
                $actor['last_name']
            );

            $actor_role = $actor['role'];
        }
    }

    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (
            actor_user_id,
            actor_name,
            actor_role,
            action,
            entity_type,
            entity_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $actor_user_id,
        $actor_name,
        $actor_role,
        $action,
        $entity_type,
        $entity_id,
        $description,
        $ip_address
    ]);

    mongoQueue($pdo, 'upsert_audit', (int) $pdo->lastInsertId());
}
