
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

redirectIfLoggedIn();

$message = '';

$first_name = '';
$middle_name = '';
$last_name = '';
$email = '';

if (empty($_SESSION['admin_register_csrf'])) {
    $_SESSION['admin_register_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION['admin_register_csrf'], $csrf_token)
    ) {
        $message = 'Invalid or expired form submission. Please refresh the page and try again.';
    } else {

        $first_name = is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '';
        $middle_name = is_string($_POST['middle_name'] ?? null) ? trim($_POST['middle_name']) : '';
        $last_name = is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '';
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $invitation_code = is_string($_POST['invitation_code'] ?? null) ? trim($_POST['invitation_code']) : '';

        if (
            $first_name === '' ||
            $last_name === '' ||
            $email === '' ||
            $password === '' ||
            $invitation_code === ''
        ) {
            $message = 'Please fill in all required fields.';
        } elseif (
            strlen($first_name) > 100 ||
            strlen($middle_name) > 100 ||
            strlen($last_name) > 100
        ) {
            $message = 'Names must not exceed 100 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $message = 'Please enter a valid email address with a maximum of 150 characters.';
        } elseif (strlen($password) < 8) {
            $message = 'Password must contain at least 8 characters.';
        } elseif (strlen($password) > 72) {
            $message = 'Password must not exceed 72 characters.';
        } elseif (strlen($invitation_code) > 255) {
            $message = 'Invalid invitation code.';
        } else {

            try {

                $pdo->beginTransaction();

                $stmt = $pdo->query(
                    "SELECT invitation_id, code_hash
                     FROM admin_invitation_codes
                     WHERE used_at IS NULL
                     AND (expires_at IS NULL OR expires_at > NOW())
                     FOR UPDATE"
                );

                $codes = $stmt->fetchAll();
                $valid_code = null;

                foreach ($codes as $code) {
                    if (password_verify($invitation_code, $code['code_hash'])) {
                        $valid_code = $code;
                        break;
                    }
                }

                if (!$valid_code) {

                    $pdo->rollBack();
                    $message = 'Invalid, expired, or already used invitation code.';

                } else {

                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare(
                        "INSERT INTO users
                        (
                            student_id,
                            first_name,
                            last_name,
                            middle_name,
                            email,
                            password,
                            role,
                            account_status
                        )
                        VALUES (NULL, ?, ?, ?, ?, ?, 'Student Council', 'Active')"
                    );

                    $stmt->execute([
                        $first_name,
                        $last_name,
                        $middle_name !== '' ? $middle_name : null,
                        $email,
                        $hashed_password
                    ]);

                    $user_id = $pdo->lastInsertId();

                    $stmt = $pdo->prepare(
                        "UPDATE admin_invitation_codes
                         SET used_at = NOW(), used_by = ?
                         WHERE invitation_id = ?
                         AND used_at IS NULL
                         AND (expires_at IS NULL OR expires_at > NOW())"
                    );

                    $stmt->execute([
                        $user_id,
                        $valid_code['invitation_id']
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('Invitation code could not be consumed.');
                    }

                    mongoQueue($pdo, 'upsert_user', (int) $user_id);
                    mongoQueue($pdo, 'upsert_invitation', (int) $valid_code['invitation_id']);

                    $pdo->commit();

                    unset($_SESSION['admin_register_csrf']);

                    header('Location: index.php?registered=1');
                    exit;
                }

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($e->getCode() === '23000') {
                    $message = 'Email address already exists.';
                } else {
                    $message = 'Account creation failed. Please try again.';
                }

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = 'Account creation failed. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Council Registration | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

    <main class="page-container">
        <section class="glass-container">

            <div class="brand">
                <h1>IT<span>lympics</span></h1>
                <p>College of Information Technology</p>
            </div>

            <h2 class="form-title">Student Council Registration</h2>

            <p class="form-description">
                Create an account using your authorized invitation code.
            </p>

            <?php if ($message !== ''): ?>
                <p class="form-description">
                    <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['admin_register_csrf'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input
                        type="text"
                        id="first_name"
                        name="first_name"
                        maxlength="100"
                        value="<?= htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="middle_name">Middle Name</label>
                    <input
                        type="text"
                        id="middle_name"
                        name="middle_name"
                        maxlength="100"
                        value="<?= htmlspecialchars($middle_name, ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input
                        type="text"
                        id="last_name"
                        name="last_name"
                        maxlength="100"
                        value="<?= htmlspecialchars($last_name, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="150"
                        value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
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
                            minlength="8"
                            maxlength="72"
                            required
                            autocomplete="new-password"
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            data-target="password"
                        >Show</button>
                    </div>

                    <p class="input-guide">
                        Minimum of 8 characters.
                    </p>
                </div>

                <div class="form-group">
                    <label for="invitation_code">Invitation Code</label>
                    <input
                        type="text"
                        id="invitation_code"
                        name="invitation_code"
                        maxlength="255"
                        required
                        autocomplete="off"
                    >
                    <p class="input-guide">
                        This code must be provided by an authorized system administrator.
                    </p>
                </div>

                <button type="submit" class="primary-button">
                    Create Account
                </button>

            </form>

            <a href="index.php" class="back-link">
                Already have an account? Log In
            </a>

            <a href="../index.php" class="back-link">
                &larr; Back to Main Page
            </a>

            <div class="page-footer">
                ITlympics Event Checking and Registration System
            </div>

        </section>
    </main>

    <script src="../assets/js/script.js"></script>

</body>
</html>
