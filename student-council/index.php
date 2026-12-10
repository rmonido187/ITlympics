
<?php

require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) {
    if ($_SESSION['role'] === 'Student Council') {
        header('Location: dashboard.php');
        exit;
    }

    if ($_SESSION['role'] === 'Student') {
        header('Location: ../student/events.php');
        exit;
    }

    if ($_SESSION['role'] === 'Admin') {
        header('Location: ../admin/dashboard.php');
        exit;
    }
}

if (
    !isset($_SESSION['login_csrf']) ||
    !is_string($_SESSION['login_csrf'])
) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$error_messages = [
    'empty' => 'Please fill in all fields.',
    'email' => 'Please enter a valid email address.',
    'credentials' => 'Invalid email address or password.',
    'inactive' => 'Your account is inactive. Please contact the administrator.',
    'role' => 'Invalid account role.',
    'csrf' => 'Invalid or expired form submission. Please refresh the page and try again.'
];

$error = isset($_GET['error']) && is_string($_GET['error'])
    ? $_GET['error']
    : '';

$success = isset($_GET['registered']);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Council Login | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="page-container">
    <div class="glass-container">

        <div class="brand">
            <h1>IT<span>LYMPICS</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Student Council Login</h2>

        <p class="form-description">
            Sign in to access the event management system.
        </p>

        <?php if ($success): ?>
            <div class="message success">
                Your Student Council account has been created successfully. You may now log in.
            </div>
        <?php endif; ?>

        <?php if (isset($error_messages[$error])): ?>
            <div class="message error">
                <?= htmlspecialchars($error_messages[$error], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="../actions/login.php" method="POST">

            <input type="hidden" name="role" value="Student Council">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="form-group">
                <label for="username">Email Address</label>
                <input
                    type="email"
                    id="username"
                    name="username"
                    placeholder="Enter your registered email"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>

                <div class="password-wrapper">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        data-target="password"
                    >
                        Show
                    </button>
                </div>
            </div>

            <button type="submit" class="primary-button">
                Login
            </button>

        </form>

        <div class="form-links">
            Need a Student Council account?
            <a href="register.php">Register here</a>
        </div>

        <a href="../index.php" class="back-link">
            Back to account selection
        </a>

        <div class="page-footer">
            <p>ITlympics | PLV</p>
        </div>

    </div>
</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
