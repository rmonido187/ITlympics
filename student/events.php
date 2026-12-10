
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

date_default_timezone_set('Asia/Manila');

requireRole('Student');

$stmt = $pdo->query("
    SELECT
        e.event_id,
        e.event_name,
        e.description,
        e.venue,
        e.event_date,
        e.registration_start,
        e.registration_end,
        e.registration_type_allowed,
        e.min_group_size,
        e.max_group_size,
        e.participant_limit,
        c.category_name
    FROM events e
    LEFT JOIN categories c
        ON e.category_id = c.category_id
    WHERE e.event_status = 'Open'
    ORDER BY e.event_date ASC
");

$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

function escapeStudentEvent($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function getRegistrationStatus($start, $end)
{
    $timezone = new DateTimeZone('Asia/Manila');

    $now = new DateTime('now', $timezone);
    $registrationStart = new DateTime($start, $timezone);
    $registrationEnd = new DateTime($end, $timezone);

    if ($now < $registrationStart) {
        return ['Upcoming', 'upcoming'];
    }

    if ($now > $registrationEnd) {
        return ['Registration Closed', 'closed'];
    }

    return ['Registration Open', 'open'];
}

$page_title = 'Browse Events';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<main class="page-container">
    <section class="glass-container student-events-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Available ITlympics Events</h2>

        <p class="form-description">
            Welcome, <?= escapeStudentEvent($_SESSION['name'] ?? 'Student') ?>!
        </p>

        <p class="form-description">
            Browse the available events and register before the deadline.
        </p>

        <?php if (isset($_GET['status']) && $_GET['status'] === 'registered'): ?>

            <div class="management-message success">
                Your registration has been submitted successfully and is awaiting review.
            </div>

        <?php endif; ?>

        <?php if (count($events) > 0): ?>

            <div class="student-event-list">

                <?php foreach ($events as $event): ?>

                    <?php
                    [$registrationLabel, $registrationClass] = getRegistrationStatus(
                        $event['registration_start'],
                        $event['registration_end']
                    );

                    $registrationIsOpen = $registrationClass === 'open';
                    ?>

                    <article class="student-event-card">

                        <div class="student-event-header">

                            <div>
                                <span class="student-event-category">
                                    <?= escapeStudentEvent($event['category_name'] ?? 'Uncategorized') ?>
                                </span>

                                <h3>
                                    <?= escapeStudentEvent($event['event_name']) ?>
                                </h3>
                            </div>

                            <span class="registration-status <?= $registrationClass ?>">
                                <?= escapeStudentEvent($registrationLabel) ?>
                            </span>

                        </div>

                        <p class="student-event-description">
                            <?= nl2br(escapeStudentEvent($event['description'] ?? 'No description provided.')) ?>
                        </p>

                        <div class="student-event-details">

                            <div>
                                <strong>Venue</strong>
                                <span><?= escapeStudentEvent($event['venue']) ?></span>
                            </div>

                            <div>
                                <strong>Event Schedule</strong>
                                <span>
                                    <?= date('F d, Y h:i A', strtotime($event['event_date'])) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Registration Start</strong>
                                <span>
                                    <?= date('F d, Y h:i A', strtotime($event['registration_start'])) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Registration End</strong>
                                <span>
                                    <?= date('F d, Y h:i A', strtotime($event['registration_end'])) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Registration Type</strong>
                                <span>
                                    <?= escapeStudentEvent($event['registration_type_allowed']) ?>
                                </span>
                            </div>

                            <?php if (in_array($event['registration_type_allowed'], ['Group', 'Both'], true)): ?>

                                <div>
                                    <strong>Group Size</strong>
                                    <span>
                                        <?= (int) $event['min_group_size'] ?>
                                        to
                                        <?= (int) $event['max_group_size'] ?>
                                        members
                                    </span>
                                </div>

                            <?php endif; ?>

                            <div>
                                <strong>Participant Limit</strong>
                                <span>
                                    <?= $event['participant_limit'] !== null
                                        ? (int) $event['participant_limit'] . ' participants'
                                        : 'No limit'
                                    ?>
                                </span>
                            </div>

                        </div>

                        <div class="student-event-actions">

                            <?php if ($registrationIsOpen): ?>

                                <a
                                    href="event-register.php?event_id=<?= (int) $event['event_id'] ?>"
                                    class="primary-button"
                                >
                                    Register Now
                                </a>

                            <?php elseif ($registrationClass === 'upcoming'): ?>

                                <button class="primary-button" disabled>
                                    Registration Not Yet Open
                                </button>

                            <?php else: ?>

                                <button class="primary-button" disabled>
                                    Registration Closed
                                </button>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-message">
                No events are currently available. Please check again later.
            </div>

        <?php endif; ?>

    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
