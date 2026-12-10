
<?php

require_once __DIR__ . '/session.php';

function roleHome($role) {
    if ($role === 'Student') {
        return '../student/events.php';
    }

    if ($role === 'Admin') {
        return '../admin/dashboard.php';
    }

    if ($role === 'Student Council') {
        return '../student-council/dashboard.php';
    }

    return '../index.php';
}

function requireAnyRole(array $roles) {
    $current = $_SESSION['role'] ?? '';

    if (isset($_SESSION['user_id']) && in_array($current, $roles, true)) {
        return;
    }

    if (isset($_SESSION['user_id'])) {
        header('Location: ' . roleHome($current));
        exit;
    }

    if ($roles === ['Student']) {
        header('Location: ../student/index.php');
    } elseif ($roles === ['Admin']) {
        header('Location: ../admin/index.php');
    } elseif ($roles === ['Student Council']) {
        header('Location: ../student-council/index.php');
    } else {
        header('Location: ../index.php');
    }

    exit;
}

function requireRole($role) {
    requireAnyRole([$role]);
}

function isLoggedIn() {
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

function redirectIfLoggedIn() {
    if (!isLoggedIn()) {
        return;
    }

    header('Location: ' . roleHome($_SESSION['role']));
    exit;
}
