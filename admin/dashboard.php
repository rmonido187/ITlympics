<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Admin');

$stats_error = false;
$stats = [
    'student_count' => 0,
    'council_count' => 0,
    'inactive_count' => 0,
    'unused_invitations' => 0,
    'event_count' => 0
];

try {
    $account_stats = $pdo->query(
        "SELECT
            SUM(role = 'Student') AS student_count,
            SUM(role = 'Student Council') AS council_count,
            SUM(account_status = 'Inactive' AND role IN ('Student', 'Student Council')) AS inactive_count
         FROM users"
    )->fetch(PDO::FETCH_ASSOC);

    $stats['student_count'] = (int) ($account_stats['student_count'] ?? 0);
    $stats['council_count'] = (int) ($account_stats['council_count'] ?? 0);
    $stats['inactive_count'] = (int) ($account_stats['inactive_count'] ?? 0);

    $stats['unused_invitations'] = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM admin_invitation_codes
         WHERE used_at IS NULL
         AND (expires_at IS NULL OR expires_at > NOW())"
    )->fetchColumn();

    $stats['event_count'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM events"
    )->fetchColumn();
} catch (PDOException $e) {
    $stats_error = true;
}

$page_title = 'Administrator Dashboard';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container dashboard-page-container">
    <section class="glass-container dashboard-container">

        <h2 class="form-title">Administrator Dashboard</h2>

        <p class="dashboard-welcome">
            Welcome back, <?= htmlspecialchars($_SESSION['name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?>.
        </p>

        <p class="dashboard-description">
            Manage student and student council accounts, issue invitation codes, and manage events.
        </p>

        <section class="dashboard-statistics">

            <div class="dashboard-section-heading">
                <h3>System Overview</h3>
                <span>Accounts, codes, and events</span>
            </div>

            <?php if ($stats_error): ?>

                <div class="management-message error">
                    Unable to load dashboard statistics. Please try again later.
                </div>

            <?php else: ?>

                <div class="dashboard-stat-grid">

                    <div class="dashboard-stat-card">
                        <span>Students</span>
                        <strong><?= $stats['student_count'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card">
                        <span>Student Council</span>
                        <strong><?= $stats['council_count'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card pending">
                        <span>Inactive Accounts</span>
                        <strong><?= $stats['inactive_count'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card approved">
                        <span>Open Invitations</span>
                        <strong><?= $stats['unused_invitations'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card">
                        <span>Events</span>
                        <strong><?= $stats['event_count'] ?></strong>
                    </div>

                </div>

            <?php endif; ?>

        </section>

        <section class="dashboard-management">

            <div class="dashboard-section-heading">
                <h3>Administration</h3>
                <span>Choose a section to manage</span>
            </div>

            <div class="dashboard-management-grid">

                <a href="accounts.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">01</span>
                    <h4>Account Management</h4>
                    <p>Create student and student council accounts, and activate or deactivate them.</p>
                    <span class="dashboard-card-link">Manage Accounts <span>→</span></span>
                </a>

                <a href="invitations.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">02</span>
                    <h4>Invitation Codes</h4>
                    <p>Generate and revoke invitation codes used for student council registration.</p>
                    <span class="dashboard-card-link">Manage Codes <span>→</span></span>
                </a>

                <a href="../student-council/events.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">03</span>
                    <h4>Event Management</h4>
                    <p>Create, update, and manage ITlympics competitions and their details.</p>
                    <span class="dashboard-card-link">Manage Events <span>→</span></span>
                </a>

                <a href="../student-council/categories.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">04</span>
                    <h4>Category Management</h4>
                    <p>Organize the categories used to group ITlympics events.</p>
                    <span class="dashboard-card-link">Manage Categories <span>→</span></span>
                </a>

                <a href="activity-logs.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">05</span>
                    <h4>Activity Logs</h4>
                    <p>Review sign-ins and administrative actions recorded in the system.</p>
                    <span class="dashboard-card-link">View Logs <span>→</span></span>
                </a>

            </div>

        </section>

    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
