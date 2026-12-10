
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Student');

function escapeMyRegistration($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['cancel_registration_csrf'])) {
    $_SESSION['cancel_registration_csrf'] = bin2hex(random_bytes(32));
}

$cancelMessage = '';

if (isset($_GET['cancel'])) {
    if ($_GET['cancel'] === 'success') {
        $cancelMessage = 'Your registration has been successfully cancelled.';
    } elseif ($_GET['cancel'] === 'invalid') {
        $cancelMessage = 'Unable to cancel this registration. It may no longer be pending or may not belong to you.';
    } elseif ($_GET['cancel'] === 'error') {
        $cancelMessage = 'An error occurred while cancelling your registration. Please try again.';
    }
}

$registrations = [];
$members_by_registration = [];
$registration_error = false;

try {
    $stmt = $pdo->prepare("
        SELECT
            r.registration_id,
            r.event_id,
            r.registration_type,
            r.group_name,
            r.submitted_at,
            r.cancelled_at,
            e.event_name,
            e.event_date,
            c.category_name,
            current_status.status,
            current_status.remarks,
            current_status.status_date
        FROM registration_members rm
        INNER JOIN registrations r
            ON rm.registration_id = r.registration_id
        INNER JOIN events e
            ON r.event_id = e.event_id
        LEFT JOIN categories c
            ON e.category_id = c.category_id
        LEFT JOIN (
            SELECT rs.registration_id, rs.status, rs.remarks, rs.status_date
            FROM registration_status rs
            INNER JOIN (
                SELECT
                    registration_id,
                    MAX(status_id) AS latest_status_id
                FROM registration_status
                GROUP BY registration_id
            ) latest
                ON rs.status_id = latest.latest_status_id
        ) current_status
            ON r.registration_id = current_status.registration_id
        WHERE rm.user_id = :user_id
        ORDER BY r.submitted_at DESC
    ");

    $stmt->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($registrations)) {
        $registrationIds = array_column($registrations, 'registration_id');

        $placeholders = implode(
            ',',
            array_fill(0, count($registrationIds), '?')
        );

        $memberStmt = $pdo->prepare("
            SELECT
                rm.registration_id,
                rm.user_id,
                rm.year_level_snapshot,
                rm.section_snapshot,
                u.student_id,
                u.first_name,
                u.middle_name,
                u.last_name
            FROM registration_members rm
            INNER JOIN users u
                ON rm.user_id = u.user_id
            WHERE rm.registration_id IN ($placeholders)
            ORDER BY rm.member_id ASC
        ");

        $memberStmt->execute($registrationIds);

        $allMembers = $memberStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allMembers as $member) {
            $members_by_registration[$member['registration_id']][] = $member;
        }
    }

} catch (PDOException $e) {
    $registration_error = true;
}

$page_title = 'My Registrations';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<main class="page-container">

    <section class="glass-container student-events-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">My Registrations</h2>

        <p class="form-description">
            View and track the status of your ITlympics event registrations.
        </p>

        <?php if ($cancelMessage !== ''): ?>

            <div class="management-message <?= $_GET['cancel'] === 'success' ? 'success' : 'error' ?>">
                <?= escapeMyRegistration($cancelMessage) ?>
            </div>

        <?php endif; ?>

        <?php if ($registration_error): ?>

            <div class="management-message error">
                Unable to load your registration records. Please try again later.
            </div>

        <?php elseif (empty($registrations)): ?>

            <div class="empty-message">
                You have not joined any ITlympics events yet.
            </div>

            <a href="events.php" class="primary-button">
                Browse Available Events
            </a>

        <?php else: ?>

            <div class="student-event-list">

                <?php foreach ($registrations as $registration): ?>

                    <?php
                    $status = $registration['status'] ?? 'Pending';

                    if (!empty($registration['cancelled_at'])) {
                        $status = 'Cancelled';
                    }

                    $statusClass = strtolower($status);
                    $members = $members_by_registration[$registration['registration_id']] ?? [];
                    ?>

                    <article class="student-event-card">

                        <div class="student-event-header">

                            <div>

                                <span class="student-event-category">
                                    <?= escapeMyRegistration($registration['category_name'] ?? 'Uncategorized') ?>
                                </span>

                                <h3>
                                    <?= escapeMyRegistration($registration['event_name']) ?>
                                </h3>

                            </div>

                            <span class="registration-status <?= escapeMyRegistration($statusClass) ?>">
                                <?= escapeMyRegistration($status) ?>
                            </span>

                        </div>

                        <div class="student-event-details">

                            <div>
                                <strong>Registration ID</strong>
                                <span><?= (int) $registration['registration_id'] ?></span>
                            </div>

                            <div>
                                <strong>Registration Type</strong>
                                <span><?= escapeMyRegistration($registration['registration_type']) ?></span>
                            </div>

                            <?php if ($registration['registration_type'] === 'Group'): ?>

                                <div>
                                    <strong>Group Name</strong>
                                    <span>
                                        <?= escapeMyRegistration($registration['group_name'] ?: 'No group name') ?>
                                    </span>
                                </div>

                            <?php endif; ?>

                            <div>
                                <strong>Event Date</strong>
                                <span>
                                    <?= date('F d, Y h:i A', strtotime($registration['event_date'])) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Date Submitted</strong>
                                <span>
                                    <?= date('F d, Y h:i A', strtotime($registration['submitted_at'])) ?>
                                </span>
                            </div>

                            <?php if (!empty($registration['status_date'])): ?>

                                <div>
                                    <strong>Last Status Update</strong>
                                    <span>
                                        <?= date('F d, Y h:i A', strtotime($registration['status_date'])) ?>
                                    </span>
                                </div>

                            <?php endif; ?>

                            <?php if (!empty($registration['cancelled_at'])): ?>

                                <div>
                                    <strong>Date Cancelled</strong>
                                    <span>
                                        <?= date('F d, Y h:i A', strtotime($registration['cancelled_at'])) ?>
                                    </span>
                                </div>

                            <?php endif; ?>

                        </div>

                        <?php if ($registration['registration_type'] === 'Group'): ?>

                            <div class="registration-members">

                                <h4>Group Members</h4>

                                <?php foreach ($members as $member): ?>

                                    <div class="participant-report-row">

                                        <span>
                                            <?= escapeMyRegistration(
                                                $member['first_name'] . ' ' .
                                                ($member['middle_name'] ? $member['middle_name'] . ' ' : '') .
                                                $member['last_name']
                                            ) ?>

                                            (<?= escapeMyRegistration($member['student_id']) ?>)

                                            <?php if ((int) $member['user_id'] === (int) $_SESSION['user_id']): ?>
                                                <strong>You</strong>
                                            <?php endif; ?>

                                            <br>

                                            <small>
                                                <?= (int) $member['year_level_snapshot'] ?>th Year |
                                                <?= escapeMyRegistration($member['section_snapshot']) ?>
                                            </small>
                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                        <?php if ($status === 'Rejected' && !empty($registration['remarks'])): ?>

                            <div class="management-message error">
                                <strong>Remarks from Student Council:</strong>
                                <p>
                                    <?= nl2br(escapeMyRegistration($registration['remarks'])) ?>
                                </p>
                            </div>

                        <?php elseif ($status === 'Pending'): ?>

                            <div class="management-message">
                                Your registration is awaiting Student Council review.
                            </div>

                            <form
                                action="cancel-registration.php"
                                method="POST"
                                onsubmit="return confirm('Are you sure you want to cancel this registration? This will cancel the entire group submission if it is a group registration.');"
                            >
                                <input
                                    type="hidden"
                                    name="registration_id"
                                    value="<?= (int) $registration['registration_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapeMyRegistration($_SESSION['cancel_registration_csrf']) ?>"
                                >

                                <button type="submit" class="delete-button">
                                    Cancel Registration
                                </button>
                            </form>

                        <?php elseif ($status === 'Approved'): ?>

                            <div class="management-message success">
                                Your registration has been approved.
                            </div>

                        <?php elseif ($status === 'Rejected'): ?>

                            <div class="management-message error">
                                Your registration has been rejected.
                            </div>

                        <?php elseif ($status === 'Cancelled'): ?>

                            <div class="management-message error">
                                This registration has been cancelled.
                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <a href="events.php" class="back-link">
            Back to Browse Events
        </a>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
