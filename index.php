<?php

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    if ($_SESSION['role'] === 'Student') {
        header('Location: student/events.php');
        exit;
    }

    if ($_SESSION['role'] === 'Student Council') {
        header('Location: student-council/dashboard.php');
        exit;
    }

    if ($_SESSION['role'] === 'Admin') {
        header('Location: admin/dashboard.php');
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ITlympics | Login Selection</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="page-container">
    <div class="glass-container">

        <div class="brand">
            <h1>IT<span>LYMPICS</span></h1>
            <p>College of Information Technology<br>Pamantasan ng Lungsod ng Valenzuela</p>
        </div>

        <h2 class="form-title">Welcome to ITlympics</h2>

        <p class="form-description">
            Select your account type to continue.
        </p>

        <a href="student/index.php" class="role-button">
            <div class="role-button-content">
                <h3>Student</h3>
                <p>Register for competitions and monitor your event entries.</p>
            </div>
            <span class="role-arrow">&rsaquo;</span>
        </a>

        <a href="student-council/index.php" class="role-button">
            <div class="role-button-content">
                <h3>Student Council</h3>
                <p>Manage events, review registrations, and monitor participants.</p>
            </div>
            <span class="role-arrow">&rsaquo;</span>
        </a>

        <a href="admin/index.php" class="role-button">
            <div class="role-button-content">
                <h3>Administrator</h3>
                <p>Manage accounts, invitation codes, and events.</p>
            </div>
            <span class="role-arrow">&rsaquo;</span>
        </a>

        <div class="page-footer">
            <p>ITlympics Event Checking and Registration System</p>
            <p>PLV | College of Information Technology</p>
        </div>

    </div>
</div>

</body>
</html>