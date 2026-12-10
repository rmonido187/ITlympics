
<?php

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/audit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

$csrf_token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : '';

if (
    !isset($_SESSION['logout_csrf']) ||
    !is_string($_SESSION['logout_csrf']) ||
    !hash_equals($_SESSION['logout_csrf'], $csrf_token)
) {
    http_response_code(403);
    exit('Invalid logout request.');
}

if (isset($_SESSION['user_id'])) {
    auditLog(
        $pdo,
        'logout',
        'Account',
        (int) $_SESSION['user_id'],
        'User logged out successfully.'
    );
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]
    );
}

session_destroy();

header('Location: ../index.php');
exit;
