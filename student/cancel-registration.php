
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Student');

function redirectCancellation($result)
{
    header('Location: my-registrations.php?cancel=' . $result);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectCancellation('invalid');
}

$csrfToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['cancel_registration_csrf'] ?? '';

if (
    empty($csrfToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $csrfToken)
) {
    redirectCancellation('invalid');
}

$registrationId = filter_input(INPUT_POST, 'registration_id', FILTER_VALIDATE_INT);

if (!$registrationId || $registrationId < 1) {
    redirectCancellation('invalid');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            r.registration_id,
            r.cancelled_at
        FROM registrations r
        INNER JOIN registration_members rm
            ON r.registration_id = rm.registration_id
        WHERE r.registration_id = :registration_id
            AND rm.user_id = :user_id
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        ':registration_id' => $registrationId,
        ':user_id' => $_SESSION['user_id']
    ]);

    $registration = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$registration || !empty($registration['cancelled_at'])) {
        $pdo->rollBack();
        redirectCancellation('invalid');
    }

    $statusStmt = $pdo->prepare("
        SELECT status
        FROM registration_status
        WHERE registration_id = :registration_id
        ORDER BY status_id DESC
        LIMIT 1
    ");

    $statusStmt->execute([
        ':registration_id' => $registrationId
    ]);

    $currentStatus = $statusStmt->fetchColumn();

    if ($currentStatus !== 'Pending') {
        $pdo->rollBack();
        redirectCancellation('invalid');
    }

    $cancelStmt = $pdo->prepare("
        UPDATE registrations
        SET cancelled_at = CURRENT_TIMESTAMP
        WHERE registration_id = :registration_id
            AND cancelled_at IS NULL
    ");

    $cancelStmt->execute([
        ':registration_id' => $registrationId
    ]);

    if ($cancelStmt->rowCount() !== 1) {
        $pdo->rollBack();
        redirectCancellation('invalid');
    }

    mongoQueue($pdo, 'upsert_registration', (int) $registrationId);

    $pdo->commit();

    redirectCancellation('success');

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    redirectCancellation('error');
}
