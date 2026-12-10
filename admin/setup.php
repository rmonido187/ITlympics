<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

if (isLoggedIn()) {
    header('Location: ' . roleHome($_SESSION['role']));
    exit;
}

$admin_count = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'Admin'"
)->fetchColumn();

if ($admin_count > 0) {
    header('Location: index.php');
    exit;
}

if (
    !isset($_SESSION['admin_setup_csrf']) ||
    !is_string($_SESSION['admin_setup_csrf'])
) {
    $_SESSION['admin_setup_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$first_name = '';
$middle_name = '';
$last_name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['admin_setup_csrf'], $csrf_token)) {
        $message = 'Invalid or expired form submission. Please refresh the page and try again.';
    } else {
        $first_name = isset($_POST['first_name']) && is_string($_POST['first_name'])
            ? trim($_POST['first_name'])
            : '';
        $middle_name = isset($_POST['middle_name']) && is_string($_POST['middle_name'])
            ? trim($_POST['middle_name'])
            : '';
        $last_name = isset($_POST['last_name']) && is_string($_POST['last_name'])
            ? trim($_POST['last_name'])
            : '';
        $email = isset($_POST['email']) && is_string($_POST['email'])
            ? strtolower(trim($_POST['email']))
            : '';
        $password = isset($_POST['password']) && is_string($_POST['password'])
            ? $_POST['password']
            : '';
        $confirm_password = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password']
            : '';

        if (
            $first_name === '' ||
            $last_name === '' ||
            $email === '' ||
            $password === '' ||
            $confirm_password === ''
        ) {
            $message = 'Please fill in all required fields.';
        } elseif (
            strlen($first_name) > 100 ||
            strlen($middle_name) > 100 ||
            strlen($last_name) > 100
        ) {
            $message = 'Names must not exceed 100 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $message = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $message = 'Password must contain at least 8 characters.';
        } elseif (strlen($password) > 72) {
            $message = 'Password must not exceed 72 characters.';
        } elseif (!hash_equals($password, $confirm_password)) {
            $message = 'Passwords do not match.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (student_id, first_name, last_name, middle_name, email, password, role, account_status)
                    VALUES (NULL, ?, ?, ?, ?, ?, 'Admin', 'Active')"
                );

                $stmt->execute([
                    $first_name,
                    $last_name,
                    $middle_name !== '' ? $middle_name : null,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT)
                ]);

                $createdUserId = (int) $pdo->lastInsertId();

                auditLog(
                    $pdo,
                    'admin_account_created',
                    'Account',
                    $createdUserId,
                    'First administrator account created.'
                );

                mongoQueue($pdo, 'upsert_user', $createdUserId);

                unset($_SESSION['admin_setup_csrf']);

                header('Location: index.php?registered=1');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $message = 'That email address is already in use.';
                } else {
                    $message = 'Account creation failed. Confirm that the Admin role exists in the database, then try again.';
                }
            }
        }
    }
}

function setupValue($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Administrator | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="page-container">
    <div class="glass-container">

        <div class="brand">
            <h1>IT<span>LYMPICS</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Create Administrator</h2>

        <p class="form-description">
            This page is available only while the system has no administrator account.
        </p>

        <?php if ($message !== ''): ?>
            <div class="message error">
                <?= setupValue($message) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="setup.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= setupValue($_SESSION['admin_setup_csrf']) ?>"
            >

            <div class="form-group">
                <label for="first_name">First Name</label>
                <input type="text" id="first_name" name="first_name" value="<?= setupValue($first_name) ?>" required>
            </div>

            <div class="form-group">
                <label for="middle_name">Middle Name</label>
                <input type="text" id="middle_name" name="middle_name" value="<?= setupValue($middle_name) ?>">
            </div>

            <div class="form-group">
                <label for="last_name">Last Name</label>
                <input type="text" id="last_name" name="last_name" value="<?= setupValue($last_name) ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?= setupValue($email) ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-target="password">Show</button>
                </div>
                <p class="input-guide">Use at least 8 characters.</p>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="password-wrapper">
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-target="confirm_password">Show</button>
                </div>
            </div>

            <button type="submit" class="primary-button">Create Administrator</button>

        </form>

        <a href="index.php" class="back-link">Back to administrator login</a>

        <div class="page-footer">
            <p>ITlympics | PLV</p>
        </div>

    </div>
</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
