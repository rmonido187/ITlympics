
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

redirectIfLoggedIn();

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';

$student_id = '';
$first_name = '';
$middle_name = '';
$last_name = '';
$email = '';
$year_level = '';
$section = '';
$birthday = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Invalid form submission. Please refresh the page and try again.';
    } else {

        $student_id = isset($_POST['student_id']) && is_string($_POST['student_id'])
            ? trim($_POST['student_id'])
            : '';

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

        $year_level = isset($_POST['year_level']) && is_string($_POST['year_level'])
            ? $_POST['year_level']
            : '';

        $section = isset($_POST['section']) && is_string($_POST['section'])
            ? trim($_POST['section'])
            : '';

        $birthday = isset($_POST['birthday']) && is_string($_POST['birthday'])
            ? trim($_POST['birthday'])
            : '';

        if (
            $student_id === '' ||
            $first_name === '' ||
            $last_name === '' ||
            $email === '' ||
            $year_level === '' ||
            $section === '' ||
            $birthday === ''
        ) {
            $message = 'Please fill in all required fields.';
        } elseif (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $student_id)) {
            $message = 'Student ID must follow the format NN-NNNN.';
        } elseif (
            strlen($first_name) > 100 ||
            strlen($middle_name) > 100 ||
            strlen($last_name) > 100
        ) {
            $message = 'Names must not exceed 100 characters.';
        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150
        ) {
            $message = 'Please enter a valid email address.';
        } elseif (!in_array($year_level, ['1', '2', '3', '4'], true)) {
            $message = 'Please select a valid year level.';
        } elseif (strlen($section) > 50) {
            $message = 'Section must not exceed 50 characters.';
        } elseif (!preg_match('/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/', $birthday)) {
            $message = 'Birthday must follow MM/DD/YYYY.';
        } else {

            $parts = explode('/', $birthday);

            if (!checkdate((int) $parts[0], (int) $parts[1], (int) $parts[2])) {
                $message = 'Please enter a valid birthday.';
            } else {

                $hashed_password = password_hash($birthday, PASSWORD_DEFAULT);

                try {

                    $stmt = $pdo->prepare(
                        "INSERT INTO users
                        (
                            student_id,
                            first_name,
                            last_name,
                            middle_name,
                            email,
                            password,
                            year_level,
                            section,
                            role,
                            account_status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Student', 'Active')"
                    );

                    $stmt->execute([
                        $student_id,
                        $first_name,
                        $last_name,
                        $middle_name !== '' ? $middle_name : null,
                        $email,
                        $hashed_password,
                        $year_level,
                        $section
                    ]);

                    mongoQueue($pdo, 'upsert_user', (int) $pdo->lastInsertId());

                    header('Location: index.php?registered=1');
                    exit;

                } catch (PDOException $e) {

                    if ($e->getCode() === '23000') {
                        $message = 'Student ID or email address already exists.';
                    } else {
                        $message = 'Account creation failed. Please try again.';
                    }
                }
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
    <title>Student Registration | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

    <main class="page-container">
        <section class="glass-container">

            <div class="brand">
                <h1>IT<span>lympics</span></h1>
                <p>College of Information Technology</p>
            </div>

            <h2 class="form-title">Create Student Account</h2>

            <p class="form-description">
                Register to participate in ITlympics events.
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
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">
                    <label for="student_id">Student ID</label>
                    <input
                        type="text"
                        id="student_id"
                        name="student_id"
                        placeholder="24-3449"
                        pattern="[0-9]{2}-[0-9]{4}"
                        maxlength="7"
                        data-allowed="student-id"
                        value="<?= htmlspecialchars($student_id, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                    <p class="input-guide">
                        Format: 2 digits, hyphen, 4 digits
                    </p>
                </div>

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
                    <label for="year_level">Year Level</label>
                    <select id="year_level" name="year_level" required>
                        <option value="">Select Year Level</option>
                        <option value="1" <?= $year_level === '1' ? 'selected' : '' ?>>1st Year</option>
                        <option value="2" <?= $year_level === '2' ? 'selected' : '' ?>>2nd Year</option>
                        <option value="3" <?= $year_level === '3' ? 'selected' : '' ?>>3rd Year</option>
                        <option value="4" <?= $year_level === '4' ? 'selected' : '' ?>>4th Year</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="section">Section</label>
                    <input
                        type="text"
                        id="section"
                        name="section"
                        placeholder="e.g. 3-9"
                        maxlength="50"
                        value="<?= htmlspecialchars($section, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="birthday">Birthday Password</label>

                    <div class="password-wrapper">
                        <input
                            type="password"
                            id="birthday"
                            name="birthday"
                            placeholder="MM/DD/YYYY"
                            pattern="[0-9]{2}/[0-9]{2}/[0-9]{4}"
                            maxlength="10"
                            data-allowed="birthday"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            data-target="birthday"
                        >Show</button>
                    </div>

                    <p class="input-guide">
                        Format: Month/Day/Year (e.g. 03/05/2006)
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
