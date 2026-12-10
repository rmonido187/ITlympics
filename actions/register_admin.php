<?php

require_once __DIR__ . '/../includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../student-council/register.php');
    exit;
}

$first_name = trim($_POST['first_name'] ?? '');
$middle_name = trim($_POST['middle_name'] ?? '');
$last_name = trim($_POST['last_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$invitation_code = trim($_POST['invitation_code'] ?? '');

if (
    $first_name === '' ||
    $last_name === '' ||
    $email === '' ||
    $password === '' ||
    $invitation_code === ''
) {
    exit('Please fill in all required fields.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit('Invalid email address.');
}

if (strlen($password) < 8) {
    exit('Password must contain at least 8 characters.');
}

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
        exit('Invalid, expired, or already used invitation code.');
    }

    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO users
        (student_id, first_name, last_name, middle_name,
        email, password, role, account_status)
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
         WHERE invitation_id = ? AND used_at IS NULL"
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

    header('Location: ../student-council/index.php?registered=1');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === '23000') {
        exit('Email address already exists.');
    }

    exit('Account creation failed.');

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    exit('Account creation failed.');
}