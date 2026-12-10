
<?php

require_once __DIR__ . '/session.php';

$page_title = $page_title ?? 'ITlympics';
$base_path = $base_path ?? '../';

$current_page = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['role'] ?? '';

if (isset($_SESSION['user_id'])) {
    if (
        !isset($_SESSION['logout_csrf']) ||
        !is_string($_SESSION['logout_csrf'])
    ) {
        $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
    }
}

if ($user_role === 'Student Council') {
    $home_link = $base_path . 'student-council/dashboard.php';

    $navigation = [
        'dashboard.php' => ['label' => 'Dashboard', 'url' => $base_path . 'student-council/dashboard.php'],
        'events.php' => ['label' => 'Event Management', 'url' => $base_path . 'student-council/events.php'],
        'categories.php' => ['label' => 'Category Management', 'url' => $base_path . 'student-council/categories.php'],
        'registrations.php' => ['label' => 'Registration Management', 'url' => $base_path . 'student-council/registrations.php']
    ];
} elseif ($user_role === 'Admin') {
    $home_link = $base_path . 'admin/dashboard.php';

    $navigation = [
        'dashboard.php' => ['label' => 'Dashboard', 'url' => $base_path . 'admin/dashboard.php'],
        'accounts.php' => ['label' => 'Account Management', 'url' => $base_path . 'admin/accounts.php'],
        'invitations.php' => ['label' => 'Invitation Codes', 'url' => $base_path . 'admin/invitations.php'],
        'events.php' => ['label' => 'Event Management', 'url' => $base_path . 'student-council/events.php'],
        'categories.php' => ['label' => 'Category Management', 'url' => $base_path . 'student-council/categories.php'],
        'activity-logs.php' => ['label' => 'Activity Logs', 'url' => $base_path . 'admin/activity-logs.php']
    ];
} else {
    $home_link = $base_path . 'student/events.php';

    $navigation = [
        'events.php' => ['label' => 'Browse Events', 'url' => $base_path . 'student/events.php'],
        'my-registrations.php' => ['label' => 'My Registrations', 'url' => $base_path . 'student/my-registrations.php']
    ];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?> | ITlympics</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($base_path, ENT_QUOTES, 'UTF-8') ?>assets/css/style.css">
</head>
<body>

<div class="portal-wrapper">

    <header class="portal-header">

        <div class="portal-brand">
            <a href="<?= htmlspecialchars($home_link, ENT_QUOTES, 'UTF-8') ?>">ITLYMPICS</a>
            <span>College of Information Technology</span>
        </div>

        <div class="portal-user">
            <span>
                <?= htmlspecialchars($_SESSION['name'] ?? 'User', ENT_QUOTES, 'UTF-8') ?>
            </span>

            <form action="<?= htmlspecialchars($base_path, ENT_QUOTES, 'UTF-8') ?>actions/logout.php" method="POST">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['logout_csrf'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                >
                <button type="submit" class="logout-button">
                    Logout
                </button>
            </form>
        </div>

    </header>

    <nav class="portal-navigation">

        <?php foreach ($navigation as $nav_page => $item): ?>

            <a
                href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>"
                class="<?= $current_page === $nav_page ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>

        <?php endforeach; ?>

    </nav>

    <main class="portal-main">
