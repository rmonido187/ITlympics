
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../includes/db.php';

try {

    $invitation_code = bin2hex(random_bytes(16));
    $code_hash = password_hash($invitation_code, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO admin_invitation_codes (code_hash, expires_at)
         VALUES (?, DATE_ADD(NOW(), INTERVAL 1 DAY))"
    );

    $stmt->execute([$code_hash]);

    mongoQueue($pdo, 'upsert_invitation', (int) $pdo->lastInsertId());

    echo "Student Council Invitation Code Generated\n";
    echo "------------------------------------------\n";
    echo "Invitation Code: " . $invitation_code . "\n";
    echo "Expires: 24 hours after generation\n";
    echo "Status: Unused\n";

} catch (PDOException $e) {

    echo "Failed to generate invitation code.\n";

}
