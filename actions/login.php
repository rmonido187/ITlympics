
<?php

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/audit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

$role = isset($_POST['role']) && is_string($_POST['role'])
    ? $_POST['role']
    : '';

if ($role === 'Student') {
    $login_page = '../student/index.php';
} elseif ($role === 'Student Council') {
    $login_page = '../student-council/index.php';
} elseif ($role === 'Admin') {
    $login_page = '../admin/index.php';
} else {
    header('Location: ../index.php');
    exit;
}

$csrf_token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : '';

if (
    !isset($_SESSION['login_csrf']) ||
    !is_string($_SESSION['login_csrf']) ||
    !hash_equals($_SESSION['login_csrf'], $csrf_token)
) {
    header('Location: ' . $login_page . '?error=csrf');
    exit;
}

$username = isset($_POST['username']) && is_string($_POST['username'])
    ? trim($_POST['username'])
    : '';

$password = isset($_POST['password']) && is_string($_POST['password'])
    ? $_POST['password']
    : '';

$attempted_username = substr($username, 0, 150);

if ($username === '' || $password === '') {
    auditLog(
        $pdo,
        'login_failed',
        'Account',
        null,
        'Login attempt failed because required fields were empty. Account identifier: ' . $attempted_username
    );

    header('Location: ' . $login_page . '?error=empty');
    exit;
}

if ($role === 'Student') {

    if (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $username)) {
        auditLog(
            $pdo,
            'login_failed',
            'Account',
            null,
            'Invalid Student ID format. Attempted identifier: ' . $attempted_username
        );

        header('Location: ../student/index.php?error=student_id');
        exit;
    }

    if (!preg_match('/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/', $password)) {
        auditLog(
            $pdo,
            'login_failed',
            'Account',
            null,
            'Invalid birthday password format. Student ID: ' . $attempted_username
        );

        header('Location: ../student/index.php?error=birthday_format');
        exit;
    }

    $parts = explode('/', $password);

    $month = (int) $parts[0];
    $day = (int) $parts[1];
    $year = (int) $parts[2];

    if (!checkdate($month, $day, $year)) {
        auditLog(
            $pdo,
            'login_failed',
            'Account',
            null,
            'Invalid birthday password date. Student ID: ' . $attempted_username
        );

        header('Location: ../student/index.php?error=birthday_invalid');
        exit;
    }

    $stmt = $pdo->prepare(
        "SELECT *
         FROM users
         WHERE student_id = ?
         AND role = 'Student'
         LIMIT 1"
    );

    $stmt->execute([$username]);

    $user = $stmt->fetch();

} else {

    if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
        auditLog(
            $pdo,
            'login_failed',
            'Account',
            null,
            'Invalid email format. Attempted identifier: ' . $attempted_username
        );

        header('Location: ' . $login_page . '?error=email');
        exit;
    }

    $stmt = $pdo->prepare(
        "SELECT *
         FROM users
         WHERE email = ?
         AND role = ?
         LIMIT 1"
    );

    $stmt->execute([$username, $role]);

    $user = $stmt->fetch();
}

if (!$user || !password_verify($password, $user['password'])) {
    auditLog(
        $pdo,
        'login_failed',
        'Account',
        null,
        'Incorrect login credentials. Role: ' . $role . '. Attempted identifier: ' . $attempted_username
    );

    header('Location: ' . $login_page . '?error=credentials');
    exit;
}

if ($user['account_status'] !== 'Active') {
    auditLog(
        $pdo,
        'login_blocked',
        'Account',
        (int) $user['user_id'],
        'Login blocked because the account is inactive.'
    );

    header('Location: ' . $login_page . '?error=inactive');
    exit;
}

session_regenerate_id(true);

unset($_SESSION['login_csrf']);

$_SESSION['user_id'] = $user['user_id'];
$_SESSION['role'] = $user['role'];
$_SESSION['name'] = $user['first_name'] . ' ' . $user['last_name'];

auditLog(
    $pdo,
    'login_success',
    'Account',
    (int) $user['user_id'],
    'Successful login.'
);

if ($user['role'] === 'Student') {
    header('Location: ../student/events.php');
    exit;
}

if ($user['role'] === 'Student Council') {
    header('Location: ../student-council/dashboard.php');
    exit;
}

if ($user['role'] === 'Admin') {
    header('Location: ../admin/dashboard.php');
    exit;
}

$_SESSION = [];
session_destroy();

header('Location: ../index.php');
exit;
