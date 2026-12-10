
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

requireAnyRole(['Student Council', 'Admin']);

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeEvent($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dateForInput($value)
{
    if (!$value) {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date('Y-m-d\TH:i', $timestamp) : '';
}

function validEventInteger($value, $minimum = 1)
{
    if (!is_string($value) && !is_int($value)) {
        return false;
    }

    $value = (string) $value;

    if ($value === '' || !ctype_digit($value)) {
        return false;
    }

    if (strlen($value) > 10) {
        return false;
    }

    $number = (int) $value;

    return $number >= $minimum && $number <= 2147483647;
}

function parseEventDateTime($value)
{
    if (!is_string($value) || $value === '') {
        return false;
    }

    $timezone = new DateTimeZone('Asia/Manila');

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d\TH:i',
        $value,
        $timezone
    );

    $errors = DateTimeImmutable::getLastErrors();

    if (
        !$date ||
        ($errors !== false && (
            $errors['warning_count'] > 0 ||
            $errors['error_count'] > 0
        )) ||
        $date->format('Y-m-d\TH:i') !== $value
    ) {
        return false;
    }

    return $date;
}

function redirectEvent($status)
{
    header('Location: events.php?status=' . urlencode($status));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        redirectEvent('failed');
    }

    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? $_POST['action']
        : '';

    if ($action === 'save') {

        $rawEventId = $_POST['event_id'] ?? '';
        $rawCategoryId = $_POST['category_id'] ?? '';

        $eventName = $_POST['event_name'] ?? '';
        $description = $_POST['description'] ?? '';
        $registrationType = $_POST['registration_type_allowed'] ?? '';

        $minGroupSize = $_POST['min_group_size'] ?? '';
        $maxGroupSize = $_POST['max_group_size'] ?? '';
        $participantLimit = $_POST['participant_limit'] ?? '';

        $registrationStart = $_POST['registration_start'] ?? '';
        $registrationEnd = $_POST['registration_end'] ?? '';
        $eventDate = $_POST['event_date'] ?? '';

        $venue = $_POST['venue'] ?? '';
        $eventStatus = $_POST['event_status'] ?? 'Draft';

        $stringFields = [
            $rawEventId,
            $rawCategoryId,
            $eventName,
            $description,
            $registrationType,
            $minGroupSize,
            $maxGroupSize,
            $participantLimit,
            $registrationStart,
            $registrationEnd,
            $eventDate,
            $venue,
            $eventStatus
        ];

        foreach ($stringFields as $field) {
            if (!is_string($field)) {
                redirectEvent('invalid');
            }
        }

        $eventName = trim($eventName);
        $description = trim($description);
        $venue = trim($venue);

        $eventId = null;

        if ($rawEventId !== '') {

            if (!validEventInteger($rawEventId)) {
                redirectEvent('invalid');
            }

            $eventId = (int) $rawEventId;
        }

        if (!validEventInteger($rawCategoryId)) {
            redirectEvent('invalid');
        }

        $categoryId = (int) $rawCategoryId;

        $allowedTypes = ['Solo', 'Group', 'Both'];
        $allowedStatuses = ['Draft', 'Open', 'Closed', 'Cancelled'];

        if (
            $eventName === '' ||
            strlen($eventName) > 150 ||
            strlen($description) > 5000 ||
            strlen($venue) > 255 ||
            !in_array($registrationType, $allowedTypes, true)
        ) {
            redirectEvent('invalid');
        }

        if (
            $eventId !== null &&
            !in_array($eventStatus, $allowedStatuses, true)
        ) {
            redirectEvent('invalid');
        }

        $startDate = parseEventDateTime($registrationStart);
        $endDate = parseEventDateTime($registrationEnd);
        $eventDateValue = parseEventDateTime($eventDate);

        if (!$startDate || !$endDate || !$eventDateValue) {
            redirectEvent('invalid');
        }

        if (
            $startDate >= $endDate ||
            $eventDateValue < $endDate
        ) {
            redirectEvent('invalid');
        }

        $participantLimitValue = null;

        if ($participantLimit !== '') {

            if (!validEventInteger($participantLimit)) {
                redirectEvent('invalid');
            }

            $participantLimitValue = (int) $participantLimit;
        }

        $minSize = null;
        $maxSize = null;

        if (in_array($registrationType, ['Group', 'Both'], true)) {

            if (
                !validEventInteger($minGroupSize, 2) ||
                !validEventInteger($maxGroupSize, 2)
            ) {
                redirectEvent('invalid');
            }

            $minSize = (int) $minGroupSize;
            $maxSize = (int) $maxGroupSize;

            if ($minSize > $maxSize) {
                redirectEvent('invalid');
            }
        }

        $categoryCheck = $pdo->prepare("
            SELECT category_id
            FROM categories
            WHERE category_id = ?
            LIMIT 1
        ");

        $categoryCheck->execute([$categoryId]);

        if (!$categoryCheck->fetchColumn()) {
            redirectEvent('invalid');
        }

        if ($eventId !== null) {

            $eventCheck = $pdo->prepare("
                SELECT event_id
                FROM events
                WHERE event_id = ?
                LIMIT 1
            ");

            $eventCheck->execute([$eventId]);

            if (!$eventCheck->fetchColumn()) {
                redirectEvent('invalid');
            }
        }

        $registrationStartValue = $startDate->format('Y-m-d H:i:s');
        $registrationEndValue = $endDate->format('Y-m-d H:i:s');
        $eventDateDatabaseValue = $eventDateValue->format('Y-m-d H:i:s');

        try {

            if ($eventId !== null) {

                $stmt = $pdo->prepare("
                    UPDATE events
                    SET category_id = ?,
                        event_name = ?,
                        description = ?,
                        registration_type_allowed = ?,
                        min_group_size = ?,
                        max_group_size = ?,
                        participant_limit = ?,
                        registration_start = ?,
                        registration_end = ?,
                        event_date = ?,
                        venue = ?,
                        event_status = ?
                    WHERE event_id = ?
                ");

                $stmt->execute([
                    $categoryId,
                    $eventName,
                    $description,
                    $registrationType,
                    $minSize,
                    $maxSize,
                    $participantLimitValue,
                    $registrationStartValue,
                    $registrationEndValue,
                    $eventDateDatabaseValue,
                    $venue,
                    $eventStatus,
                    $eventId
                ]);

                auditLog(
                    $pdo,
                    'event_updated',
                    'Event',
                    $eventId,
                    'Updated event: ' . $eventName
                );

                mongoQueue($pdo, 'upsert_event', (int) $eventId);

                redirectEvent('updated');
            }

            $stmt = $pdo->prepare("
                INSERT INTO events (
                    category_id,
                    event_name,
                    description,
                    registration_type_allowed,
                    min_group_size,
                    max_group_size,
                    participant_limit,
                    registration_start,
                    registration_end,
                    event_date,
                    venue,
                    event_status,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?)
            ");

            $stmt->execute([
                $categoryId,
                $eventName,
                $description,
                $registrationType,
                $minSize,
                $maxSize,
                $participantLimitValue,
                $registrationStartValue,
                $registrationEndValue,
                $eventDateDatabaseValue,
                $venue,
                $_SESSION['user_id']
            ]);

            $newEventId = (int) $pdo->lastInsertId();

            auditLog(
                $pdo,
                'event_created',
                'Event',
                $newEventId,
                'Created event: ' . $eventName
            );

            mongoQueue($pdo, 'upsert_event', $newEventId);

            redirectEvent('created');

        } catch (PDOException $e) {

            redirectEvent('failed');
        }
    }

    if ($action === 'delete') {

        $rawEventId = $_POST['event_id'] ?? '';

        if (!validEventInteger($rawEventId)) {
            redirectEvent('invalid');
        }

        $eventId = (int) $rawEventId;

        try {

            $pdo->beginTransaction();

            $eventLock = $pdo->prepare("
                SELECT event_id, event_name
                FROM events
                WHERE event_id = ?
                FOR UPDATE
            ");

            $eventLock->execute([$eventId]);
            $lockedEvent = $eventLock->fetch(PDO::FETCH_ASSOC);

            if (!$lockedEvent) {
                $pdo->rollBack();
                redirectEvent('invalid');
            }

            $registrationCheck = $pdo->prepare("
                SELECT COUNT(*)
                FROM registrations
                WHERE event_id = ?
            ");

            $registrationCheck->execute([$eventId]);

            if ((int) $registrationCheck->fetchColumn() > 0) {
                $pdo->rollBack();
                redirectEvent('used');
            }

            $delete = $pdo->prepare("
                DELETE FROM events
                WHERE event_id = ?
            ");

            $delete->execute([$eventId]);

            auditLog(
                $pdo,
                'event_deleted',
                'Event',
                $eventId,
                'Deleted event: ' . $lockedEvent['event_name']
            );

            mongoQueue($pdo, 'delete_event', $eventId);

            $pdo->commit();

            redirectEvent('deleted');

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            redirectEvent('failed');
        }
    }

    redirectEvent('invalid');
}

$message = '';
$messageType = 'error';

$messages = [
    'created' => ['Event created successfully.', 'success'],
    'updated' => ['Event updated successfully.', 'success'],
    'deleted' => ['Event deleted successfully.', 'success'],
    'invalid' => ['Please check the information you entered.', 'error'],
    'used' => ['This event cannot be deleted because it already has registrations.', 'error'],
    'failed' => ['Something went wrong. Please try again.', 'error']
];

$status = isset($_GET['status']) && is_string($_GET['status'])
    ? $_GET['status']
    : '';

if (isset($messages[$status])) {
    [$message, $messageType] = $messages[$status];
}

$categories = $pdo->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$editEvent = null;

if (isset($_GET['edit'])) {

    $editId = $_GET['edit'];

    if (is_string($editId) && validEventInteger($editId)) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM events
            WHERE event_id = ?
        ");

        $stmt->execute([(int) $editId]);
        $editEvent = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

$events = $pdo->query("
    SELECT
        e.*,
        c.category_name,
        (
            SELECT COUNT(*)
            FROM registrations r
            WHERE r.event_id = e.event_id
        ) AS registration_count
    FROM events e
    INNER JOIN categories c
        ON e.category_id = c.category_id
    ORDER BY e.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Event Management';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">
    <div class="glass-container management-container event-management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Event Management</h2>

        <p class="form-description">
            Create, update, and manage ITlympics events.
        </p>

        <?php if ($message !== ''): ?>

            <div class="management-message <?= escapeEvent($messageType) ?>">
                <?= escapeEvent($message) ?>
            </div>

        <?php endif; ?>

        <?php if (empty($categories)): ?>

            <div class="management-message error">
                You need to create at least one category before creating an event.
                <a href="categories.php">Go to Category Management</a>.
            </div>

        <?php else: ?>

            <section class="management-section">

                <h3 class="management-heading">
                    <?= $editEvent ? 'Edit Event' : 'Create New Event' ?>
                </h3>

                <form method="POST" action="events.php" class="event-form">

                    <input type="hidden" name="csrf_token" value="<?= escapeEvent($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="event_id" value="<?= escapeEvent($editEvent['event_id'] ?? '') ?>">

                    <div class="form-group">
                        <label for="event_name">Event Name</label>
                        <input
                            type="text"
                            id="event_name"
                            name="event_name"
                            maxlength="150"
                            value="<?= escapeEvent($editEvent['event_name'] ?? '') ?>"
                            placeholder="Enter event name"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="category_id">Event Category</label>
                        <select id="category_id" name="category_id" required>
                            <option value="">Select a category</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= escapeEvent($category['category_id']) ?>"
                                    <?= isset($editEvent['category_id']) && (int) $editEvent['category_id'] === (int) $category['category_id'] ? 'selected' : '' ?>
                                >
                                    <?= escapeEvent($category['category_name']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="description">Event Description</label>
                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            maxlength="5000"
                            placeholder="Describe the event"
                        ><?= escapeEvent($editEvent['description'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="registration_type_allowed">Registration Type</label>
                        <select
                            id="registration_type_allowed"
                            name="registration_type_allowed"
                            required
                        >
                            <option value="Solo" <?= ($editEvent['registration_type_allowed'] ?? 'Both') === 'Solo' ? 'selected' : '' ?>>
                                Solo
                            </option>

                            <option value="Group" <?= ($editEvent['registration_type_allowed'] ?? '') === 'Group' ? 'selected' : '' ?>>
                                Group
                            </option>

                            <option value="Both" <?= ($editEvent['registration_type_allowed'] ?? 'Both') === 'Both' ? 'selected' : '' ?>>
                                Both Solo and Group
                            </option>
                        </select>
                    </div>

                    <div class="event-group-limits" id="groupLimits">

                        <div class="form-group">
                            <label for="min_group_size">Minimum Group Size</label>
                            <input
                                type="number"
                                id="min_group_size"
                                name="min_group_size"
                                min="2"
                                max="2147483647"
                                value="<?= escapeEvent($editEvent['min_group_size'] ?? '2') ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="max_group_size">Maximum Group Size</label>
                            <input
                                type="number"
                                id="max_group_size"
                                name="max_group_size"
                                min="2"
                                max="2147483647"
                                value="<?= escapeEvent($editEvent['max_group_size'] ?? '5') ?>"
                            >
                        </div>

                    </div>

                    <div class="form-group">
                        <label for="participant_limit">Participant Limit</label>
                        <input
                            type="number"
                            id="participant_limit"
                            name="participant_limit"
                            min="1"
                            max="2147483647"
                            value="<?= escapeEvent($editEvent['participant_limit'] ?? '') ?>"
                            placeholder="Leave blank for no limit"
                        >
                    </div>

                    <div class="form-group">
                        <label for="registration_start">Registration Start</label>
                        <input
                            type="datetime-local"
                            id="registration_start"
                            name="registration_start"
                            value="<?= escapeEvent(dateForInput($editEvent['registration_start'] ?? '')) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="registration_end">Registration End</label>
                        <input
                            type="datetime-local"
                            id="registration_end"
                            name="registration_end"
                            value="<?= escapeEvent(dateForInput($editEvent['registration_end'] ?? '')) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="event_date">Event Date and Time</label>
                        <input
                            type="datetime-local"
                            id="event_date"
                            name="event_date"
                            value="<?= escapeEvent(dateForInput($editEvent['event_date'] ?? '')) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="venue">Venue</label>
                        <input
                            type="text"
                            id="venue"
                            name="venue"
                            maxlength="255"
                            value="<?= escapeEvent($editEvent['venue'] ?? '') ?>"
                            placeholder="Enter event venue"
                        >
                    </div>

                    <?php if ($editEvent): ?>

                        <div class="form-group">
                            <label for="event_status">Event Status</label>
                            <select id="event_status" name="event_status" required>

                                <?php foreach (['Draft', 'Open', 'Closed', 'Cancelled'] as $eventStatusOption): ?>

                                    <option
                                        value="<?= escapeEvent($eventStatusOption) ?>"
                                        <?= $editEvent['event_status'] === $eventStatusOption ? 'selected' : '' ?>
                                    >
                                        <?= escapeEvent($eventStatusOption) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                    <?php else: ?>

                        <p class="event-draft-note">
                            New events are automatically published as Open. You can change their status when editing an event.
                        </p>

                    <?php endif; ?>

                    <button type="submit" class="primary-button">
                        <?= $editEvent ? 'Save Changes' : 'Create Event' ?>
                    </button>

                    <?php if ($editEvent): ?>
                        <a href="events.php" class="back-link">Cancel Editing</a>
                    <?php endif; ?>

                </form>

            </section>

        <?php endif; ?>

        <section class="management-section">

            <h3 class="management-heading">Existing Events</h3>

            <?php if (empty($events)): ?>

                <div class="empty-message">
                    No events have been created yet.
                </div>

            <?php else: ?>

                <div class="event-list">

                    <?php foreach ($events as $event): ?>

                        <div class="event-item">

                            <div class="event-information">

                                <h4><?= escapeEvent($event['event_name']) ?></h4>

                                <p>
                                    Category: <?= escapeEvent($event['category_name']) ?>
                                </p>

                                <p>
                                    Registration: <?= escapeEvent($event['registration_type_allowed']) ?>
                                </p>

                                <p>
                                    Registration Period:
                                    <?= escapeEvent(date('M d, Y h:i A', strtotime($event['registration_start']))) ?>
                                    to
                                    <?= escapeEvent(date('M d, Y h:i A', strtotime($event['registration_end']))) ?>
                                </p>

                                <p>
                                    Event Date:
                                    <?= escapeEvent(date('M d, Y h:i A', strtotime($event['event_date']))) ?>
                                </p>

                                <p>
                                    Venue: <?= escapeEvent($event['venue'] ?: 'Not specified') ?>
                                </p>

                                <p>
                                    Registrations: <?= escapeEvent($event['registration_count']) ?>

                                    <?php if ($event['participant_limit'] !== null): ?>
                                        / <?= escapeEvent($event['participant_limit']) ?>
                                    <?php endif; ?>
                                </p>

                                <span class="event-status status-<?= strtolower(escapeEvent($event['event_status'])) ?>">
                                    <?= escapeEvent($event['event_status']) ?>
                                </span>

                            </div>

                            <div class="event-actions">

                                <a
                                    href="events.php?edit=<?= escapeEvent($event['event_id']) ?>"
                                    class="event-edit-button"
                                >
                                    Edit
                                </a>

                                <?php if ((int) $event['registration_count'] === 0): ?>

                                    <form
                                        method="POST"
                                        action="events.php"
                                        onsubmit="return confirm('Are you sure you want to delete this event?');"
                                    >

                                        <input type="hidden" name="csrf_token" value="<?= escapeEvent($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="event_id" value="<?= escapeEvent($event['event_id']) ?>">

                                        <button type="submit" class="delete-button">
                                            Delete
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <footer class="page-footer">
            ITlympics Event Checking and Registration System
        </footer>

    </div>
</div>

<script>
const registrationType = document.getElementById("registration_type_allowed");
const groupLimits = document.getElementById("groupLimits");
const minGroupSize = document.getElementById("min_group_size");
const maxGroupSize = document.getElementById("max_group_size");

function updateGroupLimits() {
    if (!registrationType || !groupLimits) {
        return;
    }

    const requiresGroup =
        registrationType.value === "Group" ||
        registrationType.value === "Both";

    groupLimits.style.display = requiresGroup ? "grid" : "none";

    minGroupSize.required = requiresGroup;
    maxGroupSize.required = requiresGroup;
}

if (registrationType) {
    registrationType.addEventListener("change", updateGroupLimits);
    updateGroupLimits();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
