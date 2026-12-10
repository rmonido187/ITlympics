
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Student Council');

if (
    !isset($_SESSION['logout_csrf']) ||
    !is_string($_SESSION['logout_csrf'])
) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
}

$stats_error = false;
$report_error = false;

try {
    $stmt = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM events) AS total_events,
            (SELECT COUNT(*) FROM categories) AS total_categories,
            COALESCE(SUM(current_status.status = 'Pending'), 0) AS pending_registrations,
            COALESCE(SUM(current_status.status = 'Approved'), 0) AS approved_registrations,
            COALESCE(SUM(current_status.status = 'Rejected'), 0) AS rejected_registrations
        FROM (
            SELECT
                rs.registration_id,
                rs.status
            FROM registration_status rs
            INNER JOIN (
                SELECT
                    registration_id,
                    MAX(status_id) AS latest_status_id
                FROM registration_status
                GROUP BY registration_id
            ) latest
                ON rs.status_id = latest.latest_status_id
            INNER JOIN registrations r
                ON r.registration_id = rs.registration_id
            WHERE r.cancelled_at IS NULL
        ) current_status"
    );

    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $stats_error = true;
    $stats = [];
}

$participant_total = 0;
$participants_by_year = [];
$participants_by_section = [];

try {
    $stmt = $pdo->query("
        SELECT COUNT(rm.member_id)
        FROM registration_members rm
        INNER JOIN registrations r
            ON rm.registration_id = r.registration_id
        INNER JOIN (
            SELECT
                registration_id,
                MAX(status_id) AS latest_status_id
            FROM registration_status
            GROUP BY registration_id
        ) latest
            ON latest.registration_id = r.registration_id
        INNER JOIN registration_status current_status
            ON current_status.status_id = latest.latest_status_id
        WHERE current_status.status = 'Approved'
        AND r.cancelled_at IS NULL
    ");

    $participant_total = (int) $stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            rm.year_level_snapshot AS year_level,
            COUNT(rm.member_id) AS participant_count
        FROM registration_members rm
        INNER JOIN registrations r
            ON rm.registration_id = r.registration_id
        INNER JOIN (
            SELECT
                registration_id,
                MAX(status_id) AS latest_status_id
            FROM registration_status
            GROUP BY registration_id
        ) latest
            ON latest.registration_id = r.registration_id
        INNER JOIN registration_status current_status
            ON current_status.status_id = latest.latest_status_id
        WHERE current_status.status = 'Approved'
        AND r.cancelled_at IS NULL
        GROUP BY rm.year_level_snapshot
        ORDER BY rm.year_level_snapshot
    ");

    $participants_by_year = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT
            rm.section_snapshot AS section,
            COUNT(rm.member_id) AS participant_count
        FROM registration_members rm
        INNER JOIN registrations r
            ON rm.registration_id = r.registration_id
        INNER JOIN (
            SELECT
                registration_id,
                MAX(status_id) AS latest_status_id
            FROM registration_status
            GROUP BY registration_id
        ) latest
            ON latest.registration_id = r.registration_id
        INNER JOIN registration_status current_status
            ON current_status.status_id = latest.latest_status_id
        WHERE current_status.status = 'Approved'
        AND r.cancelled_at IS NULL
        GROUP BY rm.section_snapshot
        ORDER BY rm.section_snapshot
    ");

    $participants_by_section = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $report_error = true;
}

function dashboardYearLabel($year) {
    $labels = [
        1 => '1st Year',
        2 => '2nd Year',
        3 => '3rd Year',
        4 => '4th Year'
    ];

    return $labels[(int) $year] ?? 'Unknown Year Level';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Council Dashboard | ITlympics</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<main class="page-container dashboard-page-container">

    <section class="glass-container dashboard-container">

        <div class="brand dashboard-brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Student Council Dashboard</h2>

        <p class="dashboard-welcome">
            Welcome back, <?= htmlspecialchars($_SESSION['name'] ?? 'Student Council', ENT_QUOTES, 'UTF-8') ?>!
        </p>

        <p class="dashboard-description">
            Manage events, review registrations, and monitor participants from this dashboard.
        </p>

        <section class="dashboard-statistics">

            <div class="dashboard-section-heading">
                <h3>System Overview</h3>
                <span>Current system records</span>
            </div>

            <?php if ($stats_error): ?>

                <div class="management-message error">
                    Unable to load dashboard statistics. Please try again later.
                </div>

            <?php else: ?>

                <div class="dashboard-stat-grid">

                    <div class="dashboard-stat-card">
                        <span>Total Events</span>
                        <strong><?= (int) $stats['total_events'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card">
                        <span>Total Categories</span>
                        <strong><?= (int) $stats['total_categories'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card pending">
                        <span>Pending</span>
                        <strong><?= (int) $stats['pending_registrations'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card approved">
                        <span>Approved</span>
                        <strong><?= (int) $stats['approved_registrations'] ?></strong>
                    </div>

                    <div class="dashboard-stat-card rejected">
                        <span>Rejected</span>
                        <strong><?= (int) $stats['rejected_registrations'] ?></strong>
                    </div>

                </div>

            <?php endif; ?>

        </section>

        <section class="dashboard-participant-report">

            <div class="dashboard-section-heading">
                <h3>Participant Report</h3>
                <span>Based on approved registrations</span>
            </div>

            <?php if ($report_error): ?>

                <div class="management-message error">
                    Unable to load participant reports. Please try again later.
                </div>

            <?php else: ?>

                <div class="participant-total-card">
                    <span>Total Approved Participants</span>
                    <strong><?= $participant_total ?></strong>
                </div>

                <div class="participant-report-grid">

                    <div class="participant-report-card">
                        <h4>Participants by Year Level</h4>

                        <?php if (empty($participants_by_year)): ?>

                            <p class="participant-empty">
                                No approved participants yet.
                            </p>

                        <?php else: ?>

                            <?php foreach ($participants_by_year as $year): ?>

                                <div class="participant-report-row">
                                    <span>
                                        <?= htmlspecialchars(
                                            dashboardYearLabel($year['year_level']),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </span>

                                    <strong>
                                        <?= (int) $year['participant_count'] ?>
                                    </strong>
                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>
                    </div>

                    <div class="participant-report-card">
                        <h4>Participants by Section</h4>

                        <?php if (empty($participants_by_section)): ?>

                            <p class="participant-empty">
                                No approved participants yet.
                            </p>

                        <?php else: ?>

                            <?php foreach ($participants_by_section as $section): ?>

                                <div class="participant-report-row">
                                    <span>
                                        <?= htmlspecialchars(
                                            $section['section'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </span>

                                    <strong>
                                        <?= (int) $section['participant_count'] ?>
                                    </strong>
                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>
                    </div>

                </div>

            <?php endif; ?>

        </section>

        <section class="dashboard-management">

            <div class="dashboard-section-heading">
                <h3>System Management</h3>
                <span>Choose a section to manage</span>
            </div>

            <div class="dashboard-management-grid">

                <a href="events.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">01</span>
                    <h4>Event Management</h4>
                    <p>Create, update, and manage ITlympics competitions and their details.</p>
                    <span class="dashboard-card-link">Manage Events <span>→</span></span>
                </a>

                <a href="categories.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">02</span>
                    <h4>Category Management</h4>
                    <p>Organize competition categories and maintain their information.</p>
                    <span class="dashboard-card-link">Manage Categories <span>→</span></span>
                </a>

                <a href="registrations.php" class="dashboard-management-card">
                    <span class="dashboard-card-number">03</span>
                    <h4>Registration Management</h4>
                    <p>Review student submissions and approve or reject registration requests.</p>
                    <span class="dashboard-card-link">Review Registrations <span>→</span></span>
                </a>

            </div>

        </section>

        <form action="../actions/logout.php" method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['logout_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <button type="submit" class="dashboard-logout">
                Log Out
            </button>
        </form>

        <div class="page-footer">
            ITlympics Event Checking and Registration System
        </div>

    </section>

</main>

</body>
</html>
