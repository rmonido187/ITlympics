
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Student');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeRegistration($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function registrationMessage($message, $type = 'error')
{
    return [
        'message' => $message,
        'type' => $type
    ];
}

function isRegistrationOpen($start, $end)
{
    $timezone = new DateTimeZone('Asia/Manila');

    $now = new DateTime('now', $timezone);
    $registrationStart = new DateTime($start, $timezone);
    $registrationEnd = new DateTime($end, $timezone);

    return $now >= $registrationStart && $now <= $registrationEnd;
}

$event_id = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_id = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
}

if (!$event_id || $event_id < 1) {
    header('Location: events.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        e.*,
        c.category_name
    FROM events e
    LEFT JOIN categories c
        ON e.category_id = c.category_id
    WHERE e.event_id = :event_id
      AND e.event_status = 'Open'
    LIMIT 1
");

$stmt->execute([
    ':event_id' => $event_id
]);

$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    header('Location: events.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        user_id,
        student_id,
        first_name,
        middle_name,
        last_name,
        year_level,
        section,
        account_status
    FROM users
    WHERE user_id = :user_id
      AND role = 'Student'
    LIMIT 1
");

$stmt->execute([
    ':user_id' => $_SESSION['user_id']
]);

$currentStudent = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$currentStudent || $currentStudent['account_status'] !== 'Active') {
    header('Location: events.php');
    exit;
}

$message = '';
$message_type = '';

$registration_type = '';
$group_name = '';
$member_student_ids = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals($_SESSION['csrf_token'], $submitted_token)
    ) {

        $message = 'Invalid request. Please refresh the page and try again.';
        $message_type = 'error';

    } else {

        $registration_type = is_string($_POST['registration_type'] ?? null)
            ? $_POST['registration_type']
            : '';

        $group_name = is_string($_POST['group_name'] ?? null)
            ? trim($_POST['group_name'])
            : '';

        $member_student_ids = is_string($_POST['member_student_ids'] ?? null)
            ? trim($_POST['member_student_ids'])
            : '';

        if (
            !is_string($_POST['registration_type'] ?? null) ||
            !is_string($_POST['group_name'] ?? '') ||
            !is_string($_POST['member_student_ids'] ?? '')
        ) {

            $message = 'Invalid form data. Please submit the form again.';
            $message_type = 'error';

        } elseif (strlen($group_name) > 100) {

            $message = 'Group name must not exceed 100 characters.';
            $message_type = 'error';

        } elseif (strlen($member_student_ids) > 5000) {

            $message = 'Group member input is too long.';
            $message_type = 'error';

        } elseif (!isRegistrationOpen($event['registration_start'], $event['registration_end'])) {

            $message = 'The registration period for this event is not currently open.';
            $message_type = 'error';

        } elseif (!in_array($registration_type, ['Solo', 'Group'], true)) {

            $message = 'Please select a valid registration type.';
            $message_type = 'error';

        } elseif (
            $event['registration_type_allowed'] === 'Solo'
            && $registration_type !== 'Solo'
        ) {

            $message = 'This event only accepts solo registrations.';
            $message_type = 'error';

        } elseif (
            $event['registration_type_allowed'] === 'Group'
            && $registration_type !== 'Group'
        ) {

            $message = 'This event only accepts group registrations.';
            $message_type = 'error';

        } else {

            $memberStudentIds = [];

            if ($registration_type === 'Group') {

                $memberStudentIds = preg_split(
                    '/[\s,;]+/',
                    $member_student_ids,
                    -1,
                    PREG_SPLIT_NO_EMPTY
                );

                $memberStudentIds = array_values(array_unique($memberStudentIds));

                foreach ($memberStudentIds as $studentId) {
                    if (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $studentId)) {
                        $message = 'All group member Student IDs must follow the format NN-NNNN.';
                        $message_type = 'error';
                        break;
                    }
                }

                if ($message === '' && $currentStudent['student_id'] !== null) {
                    $memberStudentIds = array_values(
                        array_filter(
                            $memberStudentIds,
                            function ($id) use ($currentStudent) {
                                return $id !== $currentStudent['student_id'];
                            }
                        )
                    );
                }

                $groupSize = count($memberStudentIds) + 1;

                if ($message === '' && (
                    $groupSize < (int) $event['min_group_size']
                    || $groupSize > (int) $event['max_group_size']
                )) {

                    $message = 'Your group must have between '
                        . (int) $event['min_group_size']
                        . ' and '
                        . (int) $event['max_group_size']
                        . ' members, including yourself.';

                    $message_type = 'error';

                } elseif ($message === '' && count($memberStudentIds) < 1) {

                    $message = 'Please enter the Student IDs of your other group members.';
                    $message_type = 'error';
                }

            } else {

                $memberStudentIds = [];
            }

            if ($message === '') {

                try {

                    $pdo->beginTransaction();

                    $lockStmt = $pdo->prepare("
                        SELECT event_id
                        FROM events
                        WHERE event_id = :event_id
                          AND event_status = 'Open'
                        FOR UPDATE
                    ");

                    $lockStmt->execute([
                        ':event_id' => $event_id
                    ]);

                    if (!$lockStmt->fetchColumn()) {
                        throw new Exception('This event is no longer available.');
                    }

                    if (!isRegistrationOpen($event['registration_start'], $event['registration_end'])) {
                        throw new Exception('The registration period for this event is closed.');
                    }

                    $members = [
                        $currentStudent
                    ];

                    if ($registration_type === 'Group') {

                        $placeholders = implode(
                            ',',
                            array_fill(0, count($memberStudentIds), '?')
                        );

                        $memberStmt = $pdo->prepare("
                            SELECT
                                user_id,
                                student_id,
                                first_name,
                                middle_name,
                                last_name,
                                year_level,
                                section,
                                account_status
                            FROM users
                            WHERE student_id IN ($placeholders)
                              AND role = 'Student'
                              AND account_status = 'Active'
                        ");

                        $memberStmt->execute($memberStudentIds);

                        $otherMembers = $memberStmt->fetchAll(PDO::FETCH_ASSOC);

                        if (count($otherMembers) !== count($memberStudentIds)) {
                            throw new Exception(
                                'One or more Student IDs are invalid or do not belong to active student accounts.'
                            );
                        }

                        $members = array_merge($members, $otherMembers);
                    }

                    foreach ($members as $member) {

                        if (
                            $member['year_level'] === null
                            || $member['section'] === null
                            || trim((string) $member['section']) === ''
                        ) {
                            throw new Exception(
                                'All group members must have a valid year level and section in their accounts.'
                            );
                        }
                    }

                    $memberUserIds = array_column($members, 'user_id');

                    $memberPlaceholders = implode(
                        ',',
                        array_fill(0, count($memberUserIds), '?')
                    );

                    $duplicateStmt = $pdo->prepare("
                        SELECT COUNT(DISTINCT rm.user_id)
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
                            ON r.registration_id = latest.registration_id
                        INNER JOIN registration_status rs
                            ON latest.latest_status_id = rs.status_id
                        WHERE r.event_id = ?
                          AND r.cancelled_at IS NULL
                          AND rs.status IN ('Pending', 'Approved')
                          AND rm.user_id IN ($memberPlaceholders)
                    ");

                    $duplicateStmt->execute(
                        array_merge([$event_id], $memberUserIds)
                    );

                    if ((int) $duplicateStmt->fetchColumn() > 0) {
                        throw new Exception(
                            'One or more members already have a pending or approved registration for this event.'
                        );
                    }

                    if ($event['participant_limit'] !== null) {

                        $capacityStmt = $pdo->prepare("
                            SELECT COUNT(*)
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
                                ON r.registration_id = latest.registration_id
                            INNER JOIN registration_status rs
                                ON latest.latest_status_id = rs.status_id
                            WHERE r.event_id = ?
                              AND r.cancelled_at IS NULL
                              AND rs.status IN ('Pending', 'Approved')
                        ");

                        $capacityStmt->execute([$event_id]);

                        $currentParticipants = (int) $capacityStmt->fetchColumn();

                        if (
                            $currentParticipants + count($members)
                            > (int) $event['participant_limit']
                        ) {
                            throw new Exception(
                                'There are not enough remaining participant slots for this registration.'
                            );
                        }
                    }

                    $insertRegistration = $pdo->prepare("
                        INSERT INTO registrations (
                            event_id,
                            submitted_by,
                            registration_type,
                            group_name
                        )
                        VALUES (
                            :event_id,
                            :submitted_by,
                            :registration_type,
                            :group_name
                        )
                    ");

                    $insertRegistration->execute([
                        ':event_id' => $event_id,
                        ':submitted_by' => $currentStudent['user_id'],
                        ':registration_type' => $registration_type,
                        ':group_name' => $registration_type === 'Group' && $group_name !== ''
                            ? $group_name
                            : null
                    ]);

                    $registration_id = $pdo->lastInsertId();

                    $insertMember = $pdo->prepare("
                        INSERT INTO registration_members (
                            registration_id,
                            user_id,
                            year_level_snapshot,
                            section_snapshot
                        )
                        VALUES (
                            :registration_id,
                            :user_id,
                            :year_level_snapshot,
                            :section_snapshot
                        )
                    ");

                    foreach ($members as $member) {

                        $insertMember->execute([
                            ':registration_id' => $registration_id,
                            ':user_id' => $member['user_id'],
                            ':year_level_snapshot' => $member['year_level'],
                            ':section_snapshot' => $member['section']
                        ]);
                    }

                    $insertStatus = $pdo->prepare("
                        INSERT INTO registration_status (
                            registration_id,
                            reviewed_by,
                            status,
                            remarks
                        )
                        VALUES (
                            :registration_id,
                            NULL,
                            'Pending',
                            NULL
                        )
                    ");

                    $insertStatus->execute([
                        ':registration_id' => $registration_id
                    ]);

                    mongoQueue($pdo, 'upsert_registration', (int) $registration_id);

                    $pdo->commit();

                    header('Location: events.php?status=registered');
                    exit;

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = $e instanceof PDOException
                        ? 'Unable to complete your registration. Please check your information and try again.'
                        : $e->getMessage();

                    $message_type = 'error';
                }
            }
        }
    }
}

$page_title = 'Event Registration';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

$registrationIsOpen = isRegistrationOpen(
    $event['registration_start'],
    $event['registration_end']
);

?>

<main class="page-container">
    <section class="glass-container registration-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Event Registration</h2>

        <p class="form-description">
            Complete the registration form for your selected event.
        </p>

        <div class="registration-event-summary">

            <h3><?= escapeRegistration($event['event_name']) ?></h3>

            <p>
                Category:
                <?= escapeRegistration($event['category_name'] ?? 'Uncategorized') ?>
            </p>

            <p>
                Event Date:
                <?= date('F d, Y h:i A', strtotime($event['event_date'])) ?>
            </p>

            <p>
                Venue:
                <?= escapeRegistration($event['venue']) ?>
            </p>

            <p>
                Registration Type:
                <?= escapeRegistration($event['registration_type_allowed']) ?>
            </p>

            <?php if (in_array($event['registration_type_allowed'], ['Group', 'Both'], true)): ?>
                <p>
                    Group Size:
                    <?= (int) $event['min_group_size'] ?>
                    to
                    <?= (int) $event['max_group_size'] ?>
                    members
                </p>
            <?php endif; ?>

        </div>

        <?php if ($message !== ''): ?>

            <div class="management-message <?= escapeRegistration($message_type) ?>">
                <?= escapeRegistration($message) ?>
            </div>

        <?php endif; ?>

        <?php if (!$registrationIsOpen): ?>

            <div class="empty-message">
                Registration for this event is not currently open.
            </div>

        <?php else: ?>

            <form method="POST" action="event-register.php?event_id=<?= (int) $event_id ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeRegistration($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="event_id"
                    value="<?= (int) $event_id ?>"
                >

                <div class="form-group">
                    <label>Submitting Student</label>

                    <input
                        type="text"
                        value="<?= escapeRegistration(
                            $currentStudent['first_name'] . ' ' .
                            $currentStudent['last_name'] . ' (' .
                            $currentStudent['student_id'] . ')'
                        ) ?>"
                        readonly
                    >
                </div>

                <?php if ($event['registration_type_allowed'] === 'Both'): ?>

                    <div class="form-group">
                        <label for="registration_type">Registration Type</label>

                        <select
                            name="registration_type"
                            id="registration_type"
                            required
                        >
                            <option value="">Select registration type</option>
                            <option value="Solo" <?= $registration_type === 'Solo' ? 'selected' : '' ?>>
                                Solo
                            </option>
                            <option value="Group" <?= $registration_type === 'Group' ? 'selected' : '' ?>>
                                Group
                            </option>
                        </select>
                    </div>

                <?php else: ?>

                    <input
                        type="hidden"
                        name="registration_type"
                        value="<?= escapeRegistration($event['registration_type_allowed']) ?>"
                    >

                    <div class="form-group">
                        <label>Registration Type</label>

                        <input
                            type="text"
                            value="<?= escapeRegistration($event['registration_type_allowed']) ?>"
                            readonly
                        >
                    </div>

                <?php endif; ?>

                <div
                    id="group-fields"
                    style="<?= $registration_type === 'Group' || ($event['registration_type_allowed'] === 'Group') ? '' : 'display:none;' ?>"
                >

                    <div class="form-group">
                        <label for="group_name">Group Name (Optional)</label>

                        <input
                            type="text"
                            name="group_name"
                            id="group_name"
                            maxlength="100"
                            value="<?= escapeRegistration($group_name) ?>"
                            placeholder="Enter your group name"
                        >
                    </div>

                    <div class="form-group">
                        <label for="member_student_ids">
                            Other Group Members' Student IDs
                        </label>

                        <textarea
                            name="member_student_ids"
                            id="member_student_ids"
                            rows="5"
                            maxlength="5000"
                            placeholder="Enter one Student ID per line"
                        ><?= escapeRegistration($member_student_ids) ?></textarea>

                        <p class="form-description">
                            Do not include your own Student ID. Separate each member using a new line or comma.
                            Your account will automatically be included.
                        </p>
                    </div>

                </div>

                <button type="submit" class="primary-button">
                    Submit Registration
                </button>

            </form>

        <?php endif; ?>

        <a href="events.php" class="back-link">
            Back to Browse Events
        </a>

    </section>
</main>

<script>
const registrationType = document.getElementById('registration_type');
const groupFields = document.getElementById('group-fields');

if (registrationType && groupFields) {
    registrationType.addEventListener('change', function () {
        groupFields.style.display = this.value === 'Group' ? 'block' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
