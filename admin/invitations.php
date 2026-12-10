<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

requireRole('Admin');

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeInvitation($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$expiry_options = [
    1 => '24 hours',
    7 => '7 days',
    30 => '30 days'
];

$message = '';
$message_type = '';
$revealed_code = '';

if (isset($_SESSION['invitation_flash']) && is_array($_SESSION['invitation_flash'])) {
    $message = (string) ($_SESSION['invitation_flash']['message'] ?? '');
    $message_type = (string) ($_SESSION['invitation_flash']['type'] ?? '');
    unset($_SESSION['invitation_flash']);
}

if (isset($_SESSION['invitation_code_plain']) && is_string($_SESSION['invitation_code_plain'])) {
    $revealed_code = $_SESSION['invitation_code_plain'];
    unset($_SESSION['invitation_code_plain']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Invalid request. Please refresh the page and try again.';
        $message_type = 'error';
    } else {
        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        if ($action === 'generate') {
            $days = isset($_POST['expires_in']) && is_string($_POST['expires_in'])
                ? (int) $_POST['expires_in']
                : 0;

            if (!isset($expiry_options[$days])) {
                $message = 'Please choose a valid expiration period.';
                $message_type = 'error';
            } else {
                try {
                    $plain_code = bin2hex(random_bytes(16));

                    $stmt = $pdo->prepare(
                        "INSERT INTO admin_invitation_codes (code_hash, expires_at)
                         VALUES (?, DATE_ADD(NOW(), INTERVAL {$days} DAY))"
                    );
                    $stmt->execute([
                        password_hash($plain_code, PASSWORD_DEFAULT)
                    ]);

                    $invitationId = (int) $pdo->lastInsertId();

                    auditLog(
                        $pdo,
                        'invitation_generated',
                        'Invitation',
                        $invitationId,
                        'Generated a student council invitation code that expires in ' . $expiry_options[$days] . '.'
                    );

                    mongoQueue($pdo, 'upsert_invitation', $invitationId);

                    $_SESSION['invitation_code_plain'] = $plain_code;
                    $_SESSION['invitation_flash'] = [
                        'type' => 'success',
                        'message' => 'Invitation code generated. Copy it now. It will not be shown again.'
                    ];

                    header('Location: invitations.php');
                    exit;
                } catch (PDOException $e) {
                    $message = 'The invitation code could not be generated.';
                    $message_type = 'error';
                }
            }
        } elseif ($action === 'revoke') {
            $invitation_id = filter_var($_POST['invitation_id'] ?? '', FILTER_VALIDATE_INT);

            if ($invitation_id === false || $invitation_id < 1) {
                $message = 'Invalid invitation code.';
                $message_type = 'error';
            } else {
                try {
                    $stmt = $pdo->prepare(
                        "DELETE FROM admin_invitation_codes
                         WHERE invitation_id = ?
                         AND used_at IS NULL"
                    );
                    $stmt->execute([$invitation_id]);

                    if ($stmt->rowCount() === 1) {
                        auditLog(
                            $pdo,
                            'invitation_revoked',
                            'Invitation',
                            (int) $invitation_id,
                            'Revoked an unused student council invitation code.'
                        );

                        mongoQueue($pdo, 'delete_invitation', (int) $invitation_id);

                        $_SESSION['invitation_flash'] = [
                            'type' => 'success',
                            'message' => 'The unused invitation code was revoked.'
                        ];
                    } else {
                        $_SESSION['invitation_flash'] = [
                            'type' => 'error',
                            'message' => 'That code was already used or no longer exists.'
                        ];
                    }

                    header('Location: invitations.php');
                    exit;
                } catch (PDOException $e) {
                    $message = 'The invitation code could not be revoked.';
                    $message_type = 'error';
                }
            }
        } else {
            $message = 'Invalid request.';
            $message_type = 'error';
        }
    }
}

$codes = [];
$list_error = false;

try {
    $codes = $pdo->query(
        "SELECT
            c.invitation_id,
            c.created_at,
            c.expires_at,
            c.used_at,
            c.used_by,
            u.first_name,
            u.last_name,
            u.email
         FROM admin_invitation_codes c
         LEFT JOIN users u ON u.user_id = c.used_by
         ORDER BY c.created_at DESC, c.invitation_id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $list_error = true;
}

function invitationStatus(array $code) {
    if (!empty($code['used_at'])) {
        return 'Used';
    }

    if (!empty($code['expires_at']) && strtotime($code['expires_at']) <= time()) {
        return 'Expired';
    }

    return 'Available';
}

$page_title = 'Invitation Codes';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">
    <section class="glass-container management-container event-management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Invitation Codes</h2>

        <p class="form-description">
            Generate codes for new student council accounts. Council members enter the code on the
            <a href="../student-council/register.php">Student Council registration page</a>.
        </p>

        <?php if ($message !== ''): ?>
            <div class="management-message <?= escapeInvitation($message_type) ?>">
                <?= escapeInvitation($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($revealed_code !== ''): ?>
            <div class="invitation-code-box">
                <span>Invitation code</span>
                <strong><?= escapeInvitation($revealed_code) ?></strong>
            </div>
        <?php endif; ?>

        <section class="management-section">
            <h3 class="management-heading">Generate a Code</h3>

            <form method="POST" action="invitations.php">
                <input type="hidden" name="csrf_token" value="<?= escapeInvitation($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="generate">

                <div class="form-group">
                    <label for="expires_in">Expires In</label>
                    <select id="expires_in" name="expires_in" required>
                        <?php foreach ($expiry_options as $days => $label): ?>
                            <option value="<?= (int) $days ?>" <?= $days === 1 ? 'selected' : '' ?>>
                                <?= escapeInvitation($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="primary-button">Generate Invitation Code</button>
            </form>
        </section>

        <section class="management-section">
            <h3 class="management-heading">Issued Codes</h3>

            <?php if ($list_error): ?>

                <div class="management-message error">
                    Unable to load invitation codes.
                </div>

            <?php elseif (empty($codes)): ?>

                <div class="empty-message">
                    No invitation codes have been generated yet.
                </div>

            <?php else: ?>

                <div class="event-list">
                    <?php foreach ($codes as $code): ?>
                        <?php $status = invitationStatus($code); ?>
                        <div class="event-item">
                            <div class="event-information">
                                <h4>Code #<?= (int) $code['invitation_id'] ?></h4>
                                <p>
                                    Created:
                                    <?= escapeInvitation(date('M d, Y h:i A', strtotime($code['created_at']))) ?>
                                </p>
                                <p>
                                    Expires:
                                    <?= $code['expires_at']
                                        ? escapeInvitation(date('M d, Y h:i A', strtotime($code['expires_at'])))
                                        : 'No expiration' ?>
                                </p>
                                <?php if ($status === 'Used'): ?>
                                    <p>
                                        Used by:
                                        <?= escapeInvitation(trim(($code['first_name'] ?? '') . ' ' . ($code['last_name'] ?? ''))) ?>
                                        <?php if (!empty($code['email'])): ?>
                                            (<?= escapeInvitation($code['email']) ?>)
                                        <?php endif; ?>
                                    </p>
                                    <p>
                                        Used on:
                                        <?= escapeInvitation(date('M d, Y h:i A', strtotime($code['used_at']))) ?>
                                    </p>
                                <?php endif; ?>
                                <span class="event-status status-<?= $status === 'Available' ? 'open' : ($status === 'Used' ? 'closed' : 'cancelled') ?>">
                                    <?= escapeInvitation($status) ?>
                                </span>
                            </div>

                            <?php if ($status !== 'Used'): ?>
                                <div class="event-actions">
                                    <form method="POST" action="invitations.php" data-confirm="Revoke this unused invitation code?">
                                        <input type="hidden" name="csrf_token" value="<?= escapeInvitation($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="revoke">
                                        <input type="hidden" name="invitation_id" value="<?= (int) $code['invitation_id'] ?>">
                                        <button type="submit" class="delete-button">Revoke</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>
        </section>

    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
