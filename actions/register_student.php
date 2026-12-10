<?php

require_once __DIR__ . '/../includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../student/register.php');
    exit;
}

$student_id = trim($_POST['student_id'] ?? '');
$first_name = trim($_POST['first_name'] ?? '');
$middle_name = trim($_POST['middle_name'] ?? '');
$last_name = trim($_POST['last_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$year_level = $_POST['year_level'] ?? '';
$section = trim($_POST['section'] ?? '');
$birthday = trim($_POST['birthday'] ?? '');

if (
    $student_id === '' ||
    $first_name === '' ||
    $last_name === '' ||
    $email === '' ||
    $year_level === '' ||
    $section === '' ||
    $birthday === ''
) {
    exit('Please fill in all required fields.');
}

if (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $student_id)) {
    exit('Invalid student ID format.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit('Invalid email address.');
}

if (!in_array($year_level, ['1', '2', '3', '4'], true)) {
    exit('Invalid year level.');
}

if (!preg_match('/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/', $birthday)) {
    exit('Birthday must follow MM/DD/YYYY.');
}

$parts = explode('/', $birthday);

if (!checkdate((int)$parts[0], (int)$parts[1], (int)$parts[2])) {
    exit('Invalid birthday.');
}

$hashed_password = password_hash($birthday, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare(
        "INSERT INTO users
        (student_id, first_name, last_name, middle_name,
        email, password, year_level, section, role, account_status)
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

    header('Location: ../student/index.php?registered=1');
    exit;

} catch (PDOException $e) {

    if ($e->getCode() === '23000') {
        exit('Student ID or email already exists.');
    }

    exit('Account creation failed.');
}