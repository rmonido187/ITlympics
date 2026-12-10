
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

requireRole('Student Council');

date_default_timezone_set('Asia/Manila');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeRegistration($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $message = 'Invalid request. Please refresh the page and try again.';
        $message_type = 'error';

    } else {

        $registration_id = filter_var(
            $_POST['registration_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $decision = $_POST['decision'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');

        if (
            !$registration_id ||
            !in_array($decision, ['Approved', 'Rejected'], true) ||
            strlen($remarks) > 2000
        ) {

            $message = 'Invalid review information.';
            $message_type = 'error';

        } else {

            try {

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT registration_id
                    FROM registrations
                    WHERE registration_id = ?
                    AND cancelled_at IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$registration_id]);

                if (!$stmt->fetch()) {

                    throw new Exception('Registration not found or already cancelled.');

                } else {

                    $stmt = $pdo->prepare("
                        SELECT status
                        FROM registration_status
                        WHERE registration_id = ?
                        ORDER BY status_date DESC, status_id DESC
                        LIMIT 1
                        FOR UPDATE
                    ");

                    $stmt->execute([$registration_id]);
                    $current_status = $stmt->fetchColumn();

                    $allowed_review = (
                        $current_status === 'Pending'
                        && in_array($decision, ['Approved', 'Rejected'], true)
                    ) || (
                        $current_status === 'Approved'
                        && $decision === 'Rejected'
                    );

                    if (!$allowed_review) {

                        throw new Exception(
                            'This registration can no longer be reviewed using the selected action.'
                        );

                    } elseif (
                        $current_status === 'Approved'
                        && $decision === 'Rejected'
                        && $remarks === ''
                    ) {

                        throw new Exception(
                            'Please provide a reason when rejecting an approved registration.'
                        );

                    } else {

                        $stmt = $pdo->prepare("
                            INSERT INTO registration_status
                            (
                                registration_id,
                                reviewed_by,
                                status,
                                remarks
                            )
                            VALUES (?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $registration_id,
                            $_SESSION['user_id'],
                            $decision,
                            $remarks !== '' ? $remarks : null
                        ]);

                        auditLog(
                            $pdo,
                            'registration_' . strtolower($decision),
                            'Registration',
                            (int) $registration_id,
                            'Registration ' . $registration_id . ' was ' . strtolower($decision) .
                            '. Remarks: ' . ($remarks !== '' ? $remarks : 'None')
                        );

                        mongoQueue($pdo, 'upsert_registration', (int) $registration_id);

                        $pdo->commit();

                        header('Location: registrations.php?status=' . strtolower($decision));
                        exit;
                    }
                }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e instanceof PDOException
                    ? 'Unable to process the review. Please try again.'
                    : $e->getMessage();

                $message_type = 'error';
            }
        }
    }
}

$messages = [
    'approved' => ['Registration successfully approved.', 'success'],
    'rejected' => ['Registration successfully rejected.', 'success']
];

$status_message = $_GET['status'] ?? '';

if (isset($messages[$status_message])) {
    $message = $messages[$status_message][0];
    $message_type = $messages[$status_message][1];
}

$stmt = $pdo->query("
    SELECT
        r.registration_id,
        r.event_id,
        r.submitted_by,
        r.registration_type,
        r.group_name,
        r.submitted_at,
        r.cancelled_at,
        e.event_name,
        submitter.student_id AS submitter_student_id,
        submitter.first_name AS submitter_first_name,
        submitter.middle_name AS submitter_middle_name,
        submitter.last_name AS submitter_last_name,
        current_status.status,
        current_status.remarks,
        current_status.status_date
    FROM registrations r
    INNER JOIN events e
        ON r.event_id = e.event_id
    INNER JOIN users submitter
        ON r.submitted_by = submitter.user_id
    LEFT JOIN registration_status current_status
        ON current_status.status_id = (
            SELECT rs.status_id
            FROM registration_status rs
            WHERE rs.registration_id = r.registration_id
            ORDER BY rs.status_date DESC, rs.status_id DESC
            LIMIT 1
        )
    ORDER BY r.submitted_at DESC, r.registration_id DESC
");

$registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT
        rm.registration_id,
        u.student_id,
        u.first_name,
        u.middle_name,
        u.last_name,
        rm.year_level_snapshot,
        rm.section_snapshot
    FROM registration_members rm
    INNER JOIN users u
        ON rm.user_id = u.user_id
    ORDER BY rm.registration_id, u.last_name, u.first_name
");

$all_members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$members_by_registration = [];
$available_sections = [];

foreach ($all_members as $member) {
    $members_by_registration[$member['registration_id']][] = $member;

    $section = $member['section_snapshot'];

    if ($section !== '' && !in_array($section, $available_sections, true)) {
        $available_sections[] = $section;
    }
}

sort($available_sections);

$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['filter_status'] ?? '';
$year_filter = $_GET['filter_year'] ?? '';
$section_filter = $_GET['filter_section'] ?? '';
$sort = $_GET['sort'] ?? 'newest';

$allowed_statuses = ['Pending', 'Approved', 'Rejected', 'Cancelled'];
$allowed_years = ['1', '2', '3', '4'];
$allowed_sorts = [
    'newest',
    'oldest',
    'event_asc',
    'event_desc',
    'participant_asc',
    'participant_desc'
];

if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = '';
}

if (!in_array($year_filter, $allowed_years, true)) {
    $year_filter = '';
}

if (!in_array($section_filter, $available_sections, true)) {
    $section_filter = '';
}

if (!in_array($sort, $allowed_sorts, true)) {
    $sort = 'newest';
}

$filtered_registrations = [];

foreach ($registrations as $registration) {

    $registration_id = (int) $registration['registration_id'];
    $members = $members_by_registration[$registration_id] ?? [];

    $current_status = !empty($registration['cancelled_at'])
        ? 'Cancelled'
        : ($registration['status'] ?? 'Unknown');

    $registration['_current_status'] = $current_status;

    if ($status_filter !== '' && $current_status !== $status_filter) {
        continue;
    }

    $matching_member_found = false;

    foreach ($members as $member) {

        $matches_year = (
            $year_filter === '' ||
            (string) $member['year_level_snapshot'] === $year_filter
        );

        $matches_section = (
            $section_filter === '' ||
            $member['section_snapshot'] === $section_filter
        );

        if ($matches_year && $matches_section) {
            $matching_member_found = true;
            break;
        }
    }

    if (($year_filter !== '' || $section_filter !== '') && !$matching_member_found) {
        continue;
    }

    $submitter_name = trim(
        $registration['submitter_first_name'] . ' ' .
        ($registration['submitter_middle_name'] ?? '') . ' ' .
        $registration['submitter_last_name']
    );

    $search_content = [
        $registration['event_name'],
        $registration['registration_type'],
        $registration['group_name'],
        $submitter_name,
        $registration['submitter_student_id'],
        $current_status
    ];

    $participant_names = [];

    foreach ($members as $member) {

        $member_name = trim(
            $member['first_name'] . ' ' .
            ($member['middle_name'] ?? '') . ' ' .
            $member['last_name']
        );

        $participant_names[] = $member_name;

        $search_content[] = $member_name;
        $search_content[] = $member['student_id'];
        $search_content[] = $member['section_snapshot'];
        $search_content[] = $member['year_level_snapshot'];
    }

    $search_matches = true;

    if ($search !== '') {

        $search_matches = false;
        $search_term = strtolower($search);

        foreach ($search_content as $content) {

            if (stripos((string) $content, $search_term) !== false) {
                $search_matches = true;
                break;
            }
        }
    }

    if (!$search_matches) {
        continue;
    }

    sort($participant_names);

    $registration['_submitter_name'] = $submitter_name;
    $registration['_sort_name'] = $participant_names[0] ?? $submitter_name;

    $filtered_registrations[] = $registration;
}

usort($filtered_registrations, function ($a, $b) use ($sort) {

    switch ($sort) {

        case 'oldest':
            return strtotime($a['submitted_at']) <=> strtotime($b['submitted_at']);

        case 'event_asc':
            return strcasecmp($a['event_name'], $b['event_name']);

        case 'event_desc':
            return strcasecmp($b['event_name'], $a['event_name']);

        case 'participant_asc':
            return strcasecmp($a['_sort_name'], $b['_sort_name']);

        case 'participant_desc':
            return strcasecmp($b['_sort_name'], $a['_sort_name']);

        case 'newest':
        default:
            return strtotime($b['submitted_at']) <=> strtotime($a['submitted_at']);
    }
});

$page_title = 'Registration Management';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">
    <section class="glass-container management-container registration-management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Registration Management</h2>

        <p class="form-description">
            Review student event registrations and manage their approval status.
        </p>

        <?php if ($message !== ''): ?>
            <div class="management-message <?= escapeRegistration($message_type) ?>">
                <?= escapeRegistration($message) ?>
            </div>
        <?php endif; ?>

        <section class="management-section">

            <h3 class="management-heading">Submitted Registrations</h3>

            <form method="GET" action="registrations.php" class="registration-filter-form">

                <div class="registration-search-group">
                    <label for="registration-search">Search Participants and Registrations</label>
                    <input
                        type="text"
                        id="registration-search"
                        name="search"
                        value="<?= escapeRegistration($search) ?>"
                        placeholder="Search event, name, Student ID, group, or section..."
                    >
                </div>

                <div class="registration-filter-grid">

                    <div class="form-group">
                        <label for="filter-status">Registration Status</label>
                        <select id="filter-status" name="filter_status">
                            <option value="">All Statuses</option>
                            <?php foreach ($allowed_statuses as $status): ?>
                                <option
                                    value="<?= escapeRegistration($status) ?>"
                                    <?= $status_filter === $status ? 'selected' : '' ?>
                                >
                                    <?= escapeRegistration($status) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="filter-year">Year Level</label>
                        <select id="filter-year" name="filter_year">
                            <option value="">All Year Levels</option>
                            <option value="1" <?= $year_filter === '1' ? 'selected' : '' ?>>1st Year</option>
                            <option value="2" <?= $year_filter === '2' ? 'selected' : '' ?>>2nd Year</option>
                            <option value="3" <?= $year_filter === '3' ? 'selected' : '' ?>>3rd Year</option>
                            <option value="4" <?= $year_filter === '4' ? 'selected' : '' ?>>4th Year</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="filter-section">Section</label>
                        <select id="filter-section" name="filter_section">
                            <option value="">All Sections</option>
                            <?php foreach ($available_sections as $section): ?>
                                <option
                                    value="<?= escapeRegistration($section) ?>"
                                    <?= $section_filter === $section ? 'selected' : '' ?>
                                >
                                    <?= escapeRegistration($section) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="registration-sort">Sort By</label>
                        <select id="registration-sort" name="sort">
                            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                            <option value="event_asc" <?= $sort === 'event_asc' ? 'selected' : '' ?>>Event Name: A-Z</option>
                            <option value="event_desc" <?= $sort === 'event_desc' ? 'selected' : '' ?>>Event Name: Z-A</option>
                            <option value="participant_asc" <?= $sort === 'participant_asc' ? 'selected' : '' ?>>Participant Name: A-Z</option>
                            <option value="participant_desc" <?= $sort === 'participant_desc' ? 'selected' : '' ?>>Participant Name: Z-A</option>
                        </select>
                    </div>

                </div>

                <div class="registration-filter-actions">
                    <button type="submit" class="primary-button">
                        Apply Filters
                    </button>

                    <a href="registrations.php" class="registration-reset-button">
                        Reset
                    </a>
                </div>

            </form>

            <div class="registration-results-heading">
                <strong>
                    <?= count($filtered_registrations) ?>
                    <?= count($filtered_registrations) === 1 ? 'registration found' : 'registrations found' ?>
                </strong>
            </div>

            <?php if (empty($filtered_registrations)): ?>

                <p class="empty-message">
                    No registrations match your search or selected filters.
                </p>

            <?php else: ?>

                <div class="event-list">

                    <?php foreach ($filtered_registrations as $registration): ?>

                        <?php
                        $registration_id = (int) $registration['registration_id'];
                        $members = $members_by_registration[$registration_id] ?? [];
                        $current_status = $registration['_current_status'];
                        ?>

                        <div class="event-item">

                            <div class="event-information">

                                <h4>
                                    <?= escapeRegistration($registration['event_name']) ?>
                                </h4>

                                <p>
                                    Registration ID:
                                    <?= $registration_id ?>
                                </p>

                                <p>
                                    Registration Type:
                                    <?= escapeRegistration($registration['registration_type']) ?>
                                </p>

                                <?php if ($registration['registration_type'] === 'Group'): ?>
                                    <p>
                                        Group Name:
                                        <?= escapeRegistration($registration['group_name'] ?: 'Not provided') ?>
                                    </p>
                                <?php endif; ?>

                                <p>
                                    Submitted By:
                                    <?= escapeRegistration($registration['_submitter_name']) ?>
                                </p>

                                <p>
                                    Submitter Student ID:
                                    <?= escapeRegistration($registration['submitter_student_id'] ?: 'Not available') ?>
                                </p>

                                <p>
                                    Submitted At:
                                    <?= escapeRegistration(date(
                                        'M d, Y h:i A',
                                        strtotime($registration['submitted_at'])
                                    )) ?>
                                </p>

                                <?php if (!empty($registration['cancelled_at'])): ?>
                                    <p>
                                        Cancelled At:
                                        <?= escapeRegistration(date(
                                            'M d, Y h:i A',
                                            strtotime($registration['cancelled_at'])
                                        )) ?>
                                    </p>
                                <?php endif; ?>

                                <p>
                                    Current Status:
                                    <strong><?= escapeRegistration($current_status) ?></strong>
                                </p>

                                <p>
                                    Latest Remarks:
                                    <?= escapeRegistration($registration['remarks'] ?: 'No remarks') ?>
                                </p>

                                <section class="management-section">

                                    <h3 class="management-heading">
                                        Registered Members (<?= count($members) ?>)
                                    </h3>

                                    <?php if (!empty($members)): ?>

                                        <?php foreach ($members as $member): ?>

                                            <div class="registration-member-item">

                                                <strong>
                                                    <?= escapeRegistration(
                                                        trim(
                                                            $member['first_name'] . ' ' .
                                                            ($member['middle_name'] ?? '') . ' ' .
                                                            $member['last_name']
                                                        )
                                                    ) ?>
                                                </strong>

                                                <span>
                                                    Student ID:
                                                    <?= escapeRegistration($member['student_id']) ?>
                                                </span>

                                                <span>
                                                    Year Level:
                                                    <?= (int) $member['year_level_snapshot'] ?>
                                                </span>

                                                <span>
                                                    Section:
                                                    <?= escapeRegistration($member['section_snapshot']) ?>
                                                </span>

                                            </div>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <p>No member records found.</p>

                                    <?php endif; ?>

                                </section>

                                <?php if (
                                    empty($registration['cancelled_at'])
                                    && in_array($current_status, ['Pending', 'Approved'], true)
                                ): ?>

                                    <form method="POST" action="registrations.php">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= escapeRegistration($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="registration_id"
                                            value="<?= $registration_id ?>"
                                        >

                                        <div class="form-group">
                                            <label for="remarks-<?= $registration_id ?>">
                                                Review Remarks
                                                <?= $current_status === 'Approved' ? '(Required for rejection)' : '(Optional)' ?>
                                            </label>

                                            <textarea
                                                id="remarks-<?= $registration_id ?>"
                                                name="remarks"
                                                rows="3"
                                                maxlength="2000"
                                                <?= $current_status === 'Approved' ? 'required' : '' ?>
                                                placeholder="<?= $current_status === 'Approved' ? 'Explain why this approved registration is being rejected.' : 'Enter remarks (optional)' ?>"
                                            ></textarea>
                                        </div>

                                        <div class="event-actions">

                                            <?php if ($current_status === 'Pending'): ?>

                                                <button
                                                    type="submit"
                                                    name="decision"
                                                    value="Approved"
                                                    class="primary-button"
                                                    onclick="return confirm('Approve this registration?');"
                                                >
                                                    Approve
                                                </button>

                                            <?php endif; ?>

                                            <button
                                                type="submit"
                                                name="decision"
                                                value="Rejected"
                                                class="delete-button"
                                                onclick="return confirm('Reject this registration?');"
                                            >
                                                <?= $current_status === 'Approved' ? 'Revoke Approval and Reject' : 'Reject' ?>
                                            </button>

                                        </div>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
