
<?php

require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) {
    if ($_SESSION['role'] === 'Student') {
        header('Location: events.php');
        exit;
    }

    if ($_SESSION['role'] === 'Student Council') {
        header('Location: ../student-council/dashboard.php');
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
    'student_id' => 'Invalid Student ID format. Use NN-NNNN.',
    'birthday_format' => 'Invalid birthday format. Use MM/DD/YYYY.',
    'birthday_invalid' => 'Please enter a valid birthday.',
    'credentials' => 'Invalid Student ID or birthday.',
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
    <title>Student Login | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="page-container">
    <div class="glass-container">

        <div class="brand">
            <h1>IT<span>LYMPICS</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Student Login</h2>

        <p class="form-description">
            Sign in using your Student ID and birthday.
        </p>

        <?php if ($success): ?>
            <div class="message success">
                Your student account has been created successfully. You may now log in.
            </div>
        <?php endif; ?>

        <?php if (isset($error_messages[$error])): ?>
            <div class="message error">
                <?= htmlspecialchars($error_messages[$error], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="../actions/login.php" method="POST">

            <input type="hidden" name="role" value="Student">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="form-group">
                <label for="username">Student ID</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Example: 24-3449"
                    pattern="[0-9]{2}-[0-9]{4}"
                    maxlength="7"
                    data-allowed="student-id"
                    autocomplete="username"
                    required
                >
                <p class="input-guide">Format: NN-NNNN</p>
            </div>

            <div class="form-group">
                <label for="password">Birthday</label>

                <div class="password-wrapper">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="MM/DD/YYYY"
                        pattern="[0-9]{2}/[0-9]{2}/[0-9]{4}"
                        maxlength="10"
                        data-allowed="birthday"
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

                <p class="input-guide">Format: MM/DD/YYYY</p>
            </div>

            <button type="submit" class="primary-button">
                Login
            </button>

        </form>

        <div class="form-links">
            Don't have an account?
            <a href="register.php">Create an account</a>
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
