<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

requireRole('Admin');

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeAccount($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function accountYearLabel($year) {
    $labels = [
        1 => '1st Year',
        2 => '2nd Year',
        3 => '3rd Year',
        4 => '4th Year'
    ];

    return $labels[(int) $year] ?? 'Not set';
}

function accountField($source, $key) {
    if (!isset($source[$key]) || !is_string($source[$key])) {
        return '';
    }

    return trim($source[$key]);
}

function validateAccount(array $input, $is_update) {
    $role = $input['role'];
    $errors = [];

    if (!in_array($role, ['Student', 'Student Council'], true)) {
        return ['Choose a valid account type.'];
    }

    if (
        $input['first_name'] === '' ||
        $input['last_name'] === '' ||
        $input['email'] === ''
    ) {
        $errors[] = 'Please fill in all required fields.';
    }

    if (
        strlen($input['first_name']) > 100 ||
        strlen($input['middle_name']) > 100 ||
        strlen($input['last_name']) > 100
    ) {
        $errors[] = 'Names must not exceed 100 characters.';
    }

    if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL) || strlen($input['email']) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($role === 'Student') {
        if (!preg_match('/^[0-9]{2}-[0-9]{4}$/', $input['student_id'])) {
            $errors[] = 'Student ID must follow the format NN-NNNN.';
        }

        if (!in_array($input['year_level'], ['1', '2', '3', '4'], true)) {
            $errors[] = 'Please select a valid year level.';
        }

        if ($input['section'] === '' || strlen($input['section']) > 50) {
            $errors[] = 'Section is required and must not exceed 50 characters.';
        }

        $password_required = !$is_update;
        if ($password_required || $input['password'] !== '') {
            if (!preg_match('/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/', $input['password'])) {
                $errors[] = 'Birthday password must follow MM/DD/YYYY.';
            } else {
                $parts = explode('/', $input['password']);
                if (!checkdate((int) $parts[0], (int) $parts[1], (int) $parts[2])) {
                    $errors[] = 'Please enter a valid birthday.';
                }
            }
        }
    } else {
        $password_required = !$is_update;
        if ($password_required || $input['password'] !== '') {
            if (strlen($input['password']) < 8) {
                $errors[] = 'Password must contain at least 8 characters.';
            } elseif (strlen($input['password']) > 72) {
                $errors[] = 'Password must not exceed 72 characters.';
            }
        }
    }

    return $errors;
}

function findManagedAccount(PDO $pdo, $user_id) {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM users
         WHERE user_id = ?
         AND role IN ('Student', 'Student Council')
         LIMIT 1"
    );
    $stmt->execute([(int) $user_id]);

    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    return $account ?: null;
}

$message = '';
$message_type = '';
$form_error = false;

if (isset($_SESSION['account_flash']) && is_array($_SESSION['account_flash'])) {
    $message = (string) ($_SESSION['account_flash']['message'] ?? '');
    $message_type = (string) ($_SESSION['account_flash']['type'] ?? '');
    unset($_SESSION['account_flash']);
}

$form = [
    'role' => 'Student',
    'first_name' => '',
    'middle_name' => '',
    'last_name' => '',
    'email' => '',
    'student_id' => '',
    'year_level' => '',
    'section' => '',
    'password' => ''
];

$edit_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Invalid request. Please refresh the page and try again.';
        $message_type = 'error';
    } else {
        $action = accountField($_POST, 'action');

        if ($action === 'toggle_status') {
            $user_id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
            $account = $user_id ? findManagedAccount($pdo, $user_id) : null;

            if (!$account) {
                $message = 'That account could not be found.';
                $message_type = 'error';
            } else {
                $next_status = $account['account_status'] === 'Active' ? 'Inactive' : 'Active';

                try {
                    $stmt = $pdo->prepare(
                        "UPDATE users
                         SET account_status = ?
                         WHERE user_id = ?
                         AND role IN ('Student', 'Student Council')"
                    );
                    $stmt->execute([$next_status, $account['user_id']]);

                    mongoQueue($pdo, 'upsert_user', (int) $account['user_id']);

                    auditLog(
                        $pdo,
                        'account_status_changed',
                        'Account',
                        (int) $account['user_id'],
                        $account['role'] . ' account set to ' . $next_status . '.'
                    );

                    $_SESSION['account_flash'] = [
                        'type' => 'success',
                        'message' => $account['first_name'] . ' ' . $account['last_name'] . ' is now ' . strtolower($next_status) . '.'
                    ];

                    header('Location: accounts.php');
                    exit;
                } catch (PDOException $e) {
                    $message = 'The account status could not be updated.';
                    $message_type = 'error';
                }
            }
        } elseif ($action === 'create' || $action === 'update') {
            $is_update = $action === 'update';
            $posted_id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);

            $birthday_password = isset($_POST['birthday_password']) && is_string($_POST['birthday_password'])
                ? $_POST['birthday_password']
                : '';
            $council_password = isset($_POST['council_password']) && is_string($_POST['council_password'])
                ? $_POST['council_password']
                : '';

            $form = [
                'role' => accountField($_POST, 'role'),
                'first_name' => accountField($_POST, 'first_name'),
                'middle_name' => accountField($_POST, 'middle_name'),
                'last_name' => accountField($_POST, 'last_name'),
                'email' => strtolower(accountField($_POST, 'email')),
                'student_id' => accountField($_POST, 'student_id'),
                'year_level' => accountField($_POST, 'year_level'),
                'section' => accountField($_POST, 'section'),
                'password' => ''
            ];

            $existing = null;

            if ($is_update) {
                $existing = $posted_id ? findManagedAccount($pdo, $posted_id) : null;
                if (!$existing) {
                    $message = 'That account could not be found.';
                    $message_type = 'error';
                    $form_error = true;
                } else {
                    $form['role'] = $existing['role'];
                    $edit_id = (int) $existing['user_id'];
                }
            }

            if (!$form_error) {
                $form['password'] = $form['role'] === 'Student'
                    ? $birthday_password
                    : $council_password;
            }

            if (!$form_error) {
                $errors = validateAccount($form, $is_update);

                if ($errors !== []) {
                    $message = $errors[0];
                    $message_type = 'error';
                    $form_error = true;
                }
            }

            if (!$form_error) {
                try {
                    $email_check = $pdo->prepare(
                        "SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1"
                    );
                    $email_check->execute([$form['email'], $is_update ? $edit_id : 0]);

                    if ($email_check->fetch()) {
                        $message = 'That email address is already in use.';
                        $message_type = 'error';
                        $form_error = true;
                    }
                } catch (PDOException $e) {
                    $message = 'The account could not be saved.';
                    $message_type = 'error';
                    $form_error = true;
                }
            }

            if (!$form_error && $form['role'] === 'Student') {
                try {
                    $student_check = $pdo->prepare(
                        "SELECT user_id FROM users WHERE student_id = ? AND user_id != ? LIMIT 1"
                    );
                    $student_check->execute([$form['student_id'], $is_update ? $edit_id : 0]);

                    if ($student_check->fetch()) {
                        $message = 'That Student ID is already in use.';
                        $message_type = 'error';
                        $form_error = true;
                    }
                } catch (PDOException $e) {
                    $message = 'The account could not be saved.';
                    $message_type = 'error';
                    $form_error = true;
                }
            }

            if (!$form_error) {
                $middle = $form['middle_name'] !== '' ? $form['middle_name'] : null;

                try {
                    if ($is_update) {
                        if ($form['role'] === 'Student') {
                            if ($form['password'] !== '') {
                                $stmt = $pdo->prepare(
                                    "UPDATE users
                                     SET student_id = ?, first_name = ?, last_name = ?, middle_name = ?,
                                         email = ?, password = ?, year_level = ?, section = ?
                                     WHERE user_id = ? AND role = 'Student'"
                                );
                                $stmt->execute([
                                    $form['student_id'],
                                    $form['first_name'],
                                    $form['last_name'],
                                    $middle,
                                    $form['email'],
                                    password_hash($form['password'], PASSWORD_DEFAULT),
                                    (int) $form['year_level'],
                                    $form['section'],
                                    $edit_id
                                ]);
                            } else {
                                $stmt = $pdo->prepare(
                                    "UPDATE users
                                     SET student_id = ?, first_name = ?, last_name = ?, middle_name = ?,
                                         email = ?, year_level = ?, section = ?
                                     WHERE user_id = ? AND role = 'Student'"
                                );
                                $stmt->execute([
                                    $form['student_id'],
                                    $form['first_name'],
                                    $form['last_name'],
                                    $middle,
                                    $form['email'],
                                    (int) $form['year_level'],
                                    $form['section'],
                                    $edit_id
                                ]);
                            }
                        } elseif ($form['password'] !== '') {
                            $stmt = $pdo->prepare(
                                "UPDATE users
                                 SET first_name = ?, last_name = ?, middle_name = ?, email = ?, password = ?
                                 WHERE user_id = ? AND role = 'Student Council'"
                            );
                            $stmt->execute([
                                $form['first_name'],
                                $form['last_name'],
                                $middle,
                                $form['email'],
                                password_hash($form['password'], PASSWORD_DEFAULT),
                                $edit_id
                            ]);
                        } else {
                            $stmt = $pdo->prepare(
                                "UPDATE users
                                 SET first_name = ?, last_name = ?, middle_name = ?, email = ?
                                 WHERE user_id = ? AND role = 'Student Council'"
                            );
                            $stmt->execute([
                                $form['first_name'],
                                $form['last_name'],
                                $middle,
                                $form['email'],
                                $edit_id
                            ]);
                        }

                        auditLog(
                            $pdo,
                            'account_updated',
                            'Account',
                            $edit_id,
                            'Updated a ' . $form['role'] . ' account.'
                        );

                        mongoQueue($pdo, 'upsert_user', $edit_id);

                        $_SESSION['account_flash'] = [
                            'type' => 'success',
                            'message' => 'Account updated successfully.'
                        ];
                    } else {
                        if ($form['role'] === 'Student') {
                            $stmt = $pdo->prepare(
                                "INSERT INTO users
                                (student_id, first_name, last_name, middle_name, email, password, year_level, section, role, account_status)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Student', 'Active')"
                            );
                            $stmt->execute([
                                $form['student_id'],
                                $form['first_name'],
                                $form['last_name'],
                                $middle,
                                $form['email'],
                                password_hash($form['password'], PASSWORD_DEFAULT),
                                (int) $form['year_level'],
                                $form['section']
                            ]);
                        } else {
                            $stmt = $pdo->prepare(
                                "INSERT INTO users
                                (student_id, first_name, last_name, middle_name, email, password, role, account_status)
                                VALUES (NULL, ?, ?, ?, ?, ?, 'Student Council', 'Active')"
                            );
                            $stmt->execute([
                                $form['first_name'],
                                $form['last_name'],
                                $middle,
                                $form['email'],
                                password_hash($form['password'], PASSWORD_DEFAULT)
                            ]);
                        }

                        $createdUserId = (int) $pdo->lastInsertId();

                        auditLog(
                            $pdo,
                            'account_created',
                            'Account',
                            $createdUserId,
                            'Created a ' . $form['role'] . ' account.'
                        );

                        mongoQueue($pdo, 'upsert_user', $createdUserId);

                        $_SESSION['account_flash'] = [
                            'type' => 'success',
                            'message' => $form['role'] . ' account created successfully.'
                        ];
                    }

                    header('Location: accounts.php');
                    exit;
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $message = 'That Student ID or email address is already in use.';
                    } else {
                        $message = 'The account could not be saved.';
                    }
                    $message_type = 'error';
                    $form_error = true;
                }
            }
        } else {
            $message = 'Invalid request.';
            $message_type = 'error';
        }
    }
}

if (!$form_error && isset($_GET['edit'])) {
    $requested_id = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    $existing = $requested_id ? findManagedAccount($pdo, $requested_id) : null;

    if ($existing) {
        $edit_id = (int) $existing['user_id'];
        $form = [
            'role' => $existing['role'],
            'first_name' => $existing['first_name'],
            'middle_name' => $existing['middle_name'] ?? '',
            'last_name' => $existing['last_name'],
            'email' => $existing['email'],
            'student_id' => $existing['student_id'] ?? '',
            'year_level' => $existing['year_level'] !== null ? (string) $existing['year_level'] : '',
            'section' => $existing['section'] ?? '',
            'password' => ''
        ];
    }
}

$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$role_filter = isset($_GET['role']) && is_string($_GET['role'])
    ? $_GET['role']
    : '';
$status_filter = isset($_GET['status']) && is_string($_GET['status'])
    ? $_GET['status']
    : '';
$page = isset($_GET['page']) ? filter_var($_GET['page'], FILTER_VALIDATE_INT) : 1;

if (!in_array($role_filter, ['Student', 'Student Council'], true)) {
    $role_filter = '';
}

if (!in_array($status_filter, ['Active', 'Inactive'], true)) {
    $status_filter = '';
}

if ($page === false || $page < 1) {
    $page = 1;
}

$per_page = 10;
$where = ["role IN ('Student', 'Student Council')"];
$params = [];

if ($role_filter !== '') {
    $where[] = 'role = ?';
    $params[] = $role_filter;
}

if ($status_filter !== '') {
    $where[] = 'account_status = ?';
    $params[] = $status_filter;
}

if ($search !== '') {
    $where[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR student_id LIKE ? OR CONCAT(first_name, ' ', last_name) LIKE ?)";
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$where_sql = implode(' AND ', $where);
$list_error = false;
$accounts = [];
$total_accounts = 0;

try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $where_sql");
    $count_stmt->execute($params);
    $total_accounts = (int) $count_stmt->fetchColumn();

    $total_pages = max(1, (int) ceil($total_accounts / $per_page));
    if ($page > $total_pages) {
        $page = $total_pages;
    }

    $offset = ($page - 1) * $per_page;
    $list_stmt = $pdo->prepare(
        "SELECT user_id, student_id, first_name, middle_name, last_name, email,
                year_level, section, role, account_status, created_at
         FROM users
         WHERE $where_sql
         ORDER BY role ASC, last_name ASC, first_name ASC
         LIMIT $per_page OFFSET $offset"
    );
    $list_stmt->execute($params);
    $accounts = $list_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $list_error = true;
    $total_pages = 1;
}

$query_parameters = [];
if ($search !== '') {
    $query_parameters['search'] = $search;
}
if ($role_filter !== '') {
    $query_parameters['role'] = $role_filter;
}
if ($status_filter !== '') {
    $query_parameters['status'] = $status_filter;
}

$page_title = 'Account Management';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">
    <section class="glass-container management-container event-management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Account Management</h2>

        <p class="form-description">
            Create and update student and student council accounts. Inactive accounts cannot sign in.
        </p>

        <?php if ($message !== ''): ?>
            <div class="management-message <?= escapeAccount($message_type) ?>">
                <?= escapeAccount($message) ?>
            </div>
        <?php endif; ?>

        <section class="management-section">
            <h3 class="management-heading">
                <?= $edit_id > 0 ? 'Edit Account' : 'Create Account' ?>
            </h3>

            <form method="POST" action="accounts.php" id="account-form">
                <input type="hidden" name="csrf_token" value="<?= escapeAccount($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="<?= $edit_id > 0 ? 'update' : 'create' ?>">
                <?php if ($edit_id > 0): ?>
                    <input type="hidden" name="user_id" value="<?= $edit_id ?>">
                    <input type="hidden" name="role" value="<?= escapeAccount($form['role']) ?>">
                <?php endif; ?>

                <?php if ($edit_id === 0): ?>
                    <div class="form-group">
                        <label for="role">Account Type</label>
                        <select id="role" name="role" required>
                            <option value="Student" <?= $form['role'] === 'Student' ? 'selected' : '' ?>>Student</option>
                            <option value="Student Council" <?= $form['role'] === 'Student Council' ? 'selected' : '' ?>>Student Council</option>
                        </select>
                    </div>
                <?php else: ?>
                    <p class="form-description">
                        Account type: <?= escapeAccount($form['role']) ?>
                    </p>
                <?php endif; ?>

                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" value="<?= escapeAccount($form['first_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="middle_name">Middle Name</label>
                    <input type="text" id="middle_name" name="middle_name" value="<?= escapeAccount($form['middle_name']) ?>">
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" value="<?= escapeAccount($form['last_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= escapeAccount($form['email']) ?>" required>
                </div>

                <div id="student-fields" <?= $form['role'] !== 'Student' ? 'hidden' : '' ?>>
                    <div class="form-group">
                        <label for="student_id">Student ID</label>
                        <input
                            type="text"
                            id="student_id"
                            name="student_id"
                            value="<?= escapeAccount($form['student_id']) ?>"
                            placeholder="24-3449"
                            data-allowed="student-id"
                        >
                        <p class="input-guide">Format: NN-NNNN. This is the student's login ID.</p>
                    </div>

                    <div class="form-group">
                        <label for="year_level">Year Level</label>
                        <select id="year_level" name="year_level">
                            <option value="">Select year level</option>
                            <?php foreach (['1' => '1st Year', '2' => '2nd Year', '3' => '3rd Year', '4' => '4th Year'] as $value => $label): ?>
                                <option value="<?= $value ?>" <?= $form['year_level'] === (string) $value ? 'selected' : '' ?>>
                                    <?= escapeAccount($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="section">Section</label>
                        <input type="text" id="section" name="section" value="<?= escapeAccount($form['section']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="birthday">Birthday Password</label>
                        <input
                            type="text"
                            id="birthday"
                            name="birthday_password"
                            placeholder="MM/DD/YYYY"
                            data-allowed="birthday"
                            autocomplete="off"
                        >
                        <p class="input-guide">
                            <?= $edit_id > 0
                                ? 'Leave blank to keep the current birthday password.'
                                : 'Students sign in with this birthday.' ?>
                        </p>
                    </div>
                </div>

                <div id="council-fields" <?= $form['role'] === 'Student' ? 'hidden' : '' ?>>
                    <div class="form-group">
                        <label for="council_password">Password</label>
                        <div class="password-wrapper">
                            <input
                                type="password"
                                id="council_password"
                                name="council_password"
                                autocomplete="new-password"
                            >
                            <button type="button" class="password-toggle" data-target="council_password">Show</button>
                        </div>
                        <p class="input-guide">
                            <?= $edit_id > 0
                                ? 'Leave blank to keep the current password. New passwords need at least 8 characters.'
                                : 'At least 8 characters. The council member signs in with this email and password.' ?>
                        </p>
                    </div>
                </div>

                <button type="submit" class="primary-button">
                    <?= $edit_id > 0 ? 'Save Changes' : 'Create Account' ?>
                </button>

                <?php if ($edit_id > 0): ?>
                    <a href="accounts.php" class="back-link">Cancel Editing</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="management-section">
            <h3 class="management-heading">Student and Council Accounts</h3>

            <form method="GET" action="accounts.php" class="registration-filter-form">
                <div class="registration-search-group">
                    <label for="account-search">Search Accounts</label>
                    <input
                        type="text"
                        id="account-search"
                        name="search"
                        value="<?= escapeAccount($search) ?>"
                        placeholder="Search name, email, or student ID"
                    >
                </div>

                <div class="registration-filter-grid">
                    <div class="form-group">
                        <label for="filter-role">Account Type</label>
                        <select id="filter-role" name="role">
                            <option value="">All Types</option>
                            <option value="Student" <?= $role_filter === 'Student' ? 'selected' : '' ?>>Student</option>
                            <option value="Student Council" <?= $role_filter === 'Student Council' ? 'selected' : '' ?>>Student Council</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="filter-status">Status</label>
                        <select id="filter-status" name="status">
                            <option value="">All Statuses</option>
                            <option value="Active" <?= $status_filter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $status_filter === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="registration-filter-actions">
                    <button type="submit" class="primary-button">Apply Filters</button>
                    <a href="accounts.php" class="registration-reset-button">Reset</a>
                </div>
            </form>

            <?php if ($list_error): ?>

                <div class="management-message error">
                    Unable to load accounts.
                </div>

            <?php elseif (empty($accounts)): ?>

                <div class="empty-message">
                    No accounts match your search.
                </div>

            <?php else: ?>

                <div class="registration-results-heading">
                    <strong>
                        <?= number_format($total_accounts) ?>
                        <?= $total_accounts === 1 ? 'account found' : 'accounts found' ?>
                    </strong>
                </div>

                <div class="event-list">
                    <?php foreach ($accounts as $account): ?>
                        <div class="event-item">
                            <div class="event-information">
                                <h4>
                                    <?= escapeAccount(trim($account['first_name'] . ' ' . ($account['middle_name'] ?? '') . ' ' . $account['last_name'])) ?>
                                </h4>
                                <p>Role: <?= escapeAccount($account['role']) ?></p>
                                <p>Email: <?= escapeAccount($account['email']) ?></p>
                                <?php if ($account['role'] === 'Student'): ?>
                                    <p>Student ID: <?= escapeAccount($account['student_id']) ?></p>
                                    <p>
                                        Year and Section:
                                        <?= escapeAccount(accountYearLabel($account['year_level'])) ?>,
                                        <?= escapeAccount($account['section'] ?: 'Not set') ?>
                                    </p>
                                <?php endif; ?>
                                <span class="event-status status-<?= $account['account_status'] === 'Active' ? 'open' : 'cancelled' ?>">
                                    <?= escapeAccount($account['account_status']) ?>
                                </span>
                            </div>

                            <div class="event-actions">
                                <?php
                                $edit_parameters = $query_parameters;
                                $edit_parameters['edit'] = (int) $account['user_id'];
                                ?>
                                <a class="event-edit-button" href="accounts.php?<?= escapeAccount(http_build_query($edit_parameters)) ?>">
                                    Edit
                                </a>

                                <form method="POST" action="accounts.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeAccount($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= (int) $account['user_id'] ?>">
                                    <button type="submit" class="<?= $account['account_status'] === 'Active' ? 'delete-button' : 'event-edit-button' ?>">
                                        <?= $account['account_status'] === 'Active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="registration-filter-actions">
                        <?php if ($page > 1): ?>
                            <?php
                            $previous = $query_parameters;
                            $previous['page'] = $page - 1;
                            ?>
                            <a class="registration-reset-button" href="accounts.php?<?= escapeAccount(http_build_query($previous)) ?>">
                                Previous
                            </a>
                        <?php endif; ?>

                        <span>Page <?= (int) $page ?> of <?= (int) $total_pages ?></span>

                        <?php if ($page < $total_pages): ?>
                            <?php
                            $next = $query_parameters;
                            $next['page'] = $page + 1;
                            ?>
                            <a class="registration-reset-button" href="accounts.php?<?= escapeAccount(http_build_query($next)) ?>">
                                Next
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </section>

    </section>
</div>

<script>
const roleSelect = document.getElementById('role');
const studentFields = document.getElementById('student-fields');
const councilFields = document.getElementById('council-fields');
const birthdayInput = document.getElementById('birthday');
const councilPassword = document.getElementById('council_password');

function currentRole() {
    if (roleSelect) {
        return roleSelect.value;
    }

    return <?= json_encode($form['role']) ?>;
}

function updateAccountFields() {
    const isStudent = currentRole() === 'Student';

    studentFields.hidden = !isStudent;
    councilFields.hidden = isStudent;

    document.getElementById('student_id').required = isStudent;
    document.getElementById('year_level').required = isStudent;
    document.getElementById('section').required = isStudent;
    birthdayInput.required = isStudent && <?= $edit_id > 0 ? 'false' : 'true' ?>;
    councilPassword.required = !isStudent && <?= $edit_id > 0 ? 'false' : 'true' ?>;
}

if (roleSelect) {
    roleSelect.addEventListener('change', updateAccountFields);
}

updateAccountFields();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
