
<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('Admin');

date_default_timezone_set('Asia/Manila');

function escapeLog($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$action_filter = isset($_GET['action']) && is_string($_GET['action'])
    ? $_GET['action']
    : '';

$role_filter = isset($_GET['role']) && is_string($_GET['role'])
    ? $_GET['role']
    : '';

$page = isset($_GET['page']) && filter_var($_GET['page'], FILTER_VALIDATE_INT)
    ? max(1, (int) $_GET['page'])
    : 1;

$per_page = 20;

$action_stmt = $pdo->query("
    SELECT DISTINCT action
    FROM audit_logs
    ORDER BY action ASC
");

$available_actions = $action_stmt->fetchAll(PDO::FETCH_COLUMN);

$allowed_roles = ['Student', 'Student Council', 'Admin'];

if (!in_array($action_filter, $available_actions, true)) {
    $action_filter = '';
}

if (!in_array($role_filter, $allowed_roles, true)) {
    $role_filter = '';
}

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        actor_name LIKE ?
        OR actor_role LIKE ?
        OR action LIKE ?
        OR entity_type LIKE ?
        OR CAST(entity_id AS CHAR) LIKE ?
        OR description LIKE ?
        OR ip_address LIKE ?
    )";

    $search_term = '%' . $search . '%';

    for ($i = 0; $i < 7; $i++) {
        $params[] = $search_term;
    }
}

if ($action_filter !== '') {
    $where[] = "action = ?";
    $params[] = $action_filter;
}

if ($role_filter !== '') {
    $where[] = "actor_role = ?";
    $params[] = $role_filter;
}

$where_sql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$count_stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM audit_logs
    $where_sql
");

$count_stmt->execute($params);

$total_logs = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_logs / $per_page));

$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare("
    SELECT
        log_id,
        actor_user_id,
        actor_name,
        actor_role,
        action,
        entity_type,
        entity_id,
        description,
        ip_address,
        created_at
    FROM audit_logs
    $where_sql
    ORDER BY created_at DESC, log_id DESC
    LIMIT $per_page OFFSET $offset
");

$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$query_parameters = [];

if ($search !== '') {
    $query_parameters['search'] = $search;
}

if ($action_filter !== '') {
    $query_parameters['action'] = $action_filter;
}

if ($role_filter !== '') {
    $query_parameters['role'] = $role_filter;
}

$page_title = 'Activity Logs';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">
    <section class="glass-container management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Activity Logs</h2>

        <p class="form-description">
            Monitor account activity and administrative actions performed in the ITlympics system.
        </p>

        <section class="management-section">

            <h3 class="management-heading">Recorded Activities</h3>

            <form method="GET" action="activity-logs.php" class="registration-filter-form">

                <div class="registration-search-group">
                    <label for="log-search">Search Activity Logs</label>

                    <input
                        type="text"
                        id="log-search"
                        name="search"
                        value="<?= escapeLog($search) ?>"
                        placeholder="Search name, action, record, description, or IP address..."
                    >
                </div>

                <div class="registration-filter-grid">

                    <div class="form-group">
                        <label for="filter-action">Action</label>

                        <select id="filter-action" name="action">
                            <option value="">All Actions</option>

                            <?php foreach ($available_actions as $available_action): ?>
                                <option
                                    value="<?= escapeLog($available_action) ?>"
                                    <?= $action_filter === $available_action ? 'selected' : '' ?>
                                >
                                    <?= escapeLog(ucwords(str_replace('_', ' ', $available_action))) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="filter-role">Account Role</label>

                        <select id="filter-role" name="role">
                            <option value="">All Roles</option>

                            <?php foreach ($allowed_roles as $allowed_role): ?>
                                <option
                                    value="<?= escapeLog($allowed_role) ?>"
                                    <?= $role_filter === $allowed_role ? 'selected' : '' ?>
                                >
                                    <?= escapeLog($allowed_role) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                </div>

                <div class="registration-filter-actions">

                    <button type="submit" class="primary-button">
                        Apply Filters
                    </button>

                    <a href="activity-logs.php" class="registration-reset-button">
                        Reset
                    </a>

                </div>

            </form>

            <div class="registration-results-heading">
                <strong>
                    <?= number_format($total_logs) ?>
                    <?= $total_logs === 1 ? 'activity found' : 'activities found' ?>
                </strong>
            </div>

            <?php if (empty($logs)): ?>

                <p class="empty-message">
                    No activity logs match your search or selected filters.
                </p>

            <?php else: ?>

                <div class="event-list">

                    <?php foreach ($logs as $log): ?>

                        <div class="event-item">

                            <div class="event-information">

                                <h4>
                                    <?= escapeLog(ucwords(str_replace('_', ' ', $log['action']))) ?>
                                </h4>

                                <p>
                                    Log ID:
                                    <?= (int) $log['log_id'] ?>
                                </p>

                                <p>
                                    Performed By:
                                    <?= escapeLog($log['actor_name'] ?: 'Unauthenticated Account') ?>
                                </p>

                                <p>
                                    Account Role:
                                    <?= escapeLog($log['actor_role'] ?: 'Not available') ?>
                                </p>

                                <p>
                                    Affected Record:
                                    <?= escapeLog($log['entity_type'] ?: 'Not specified') ?>

                                    <?php if ($log['entity_id'] !== null): ?>
                                        #<?= (int) $log['entity_id'] ?>
                                    <?php endif; ?>
                                </p>

                                <p>
                                    Description:
                                    <?= escapeLog($log['description'] ?: 'No description provided') ?>
                                </p>

                                <p>
                                    IP Address:
                                    <?= escapeLog($log['ip_address'] ?: 'Not available') ?>
                                </p>

                                <p>
                                    Date and Time:
                                    <?= escapeLog(date(
                                        'M d, Y h:i:s A',
                                        strtotime($log['created_at'])
                                    )) ?>
                                </p>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <?php if ($total_pages > 1): ?>

                    <div class="registration-filter-actions">

                        <?php if ($page > 1): ?>

                            <?php
                            $previous_parameters = $query_parameters;
                            $previous_parameters['page'] = $page - 1;
                            ?>

                            <a
                                href="activity-logs.php?<?= escapeLog(http_build_query($previous_parameters)) ?>"
                                class="registration-reset-button"
                            >
                                Previous
                            </a>

                        <?php endif; ?>

                        <span>
                            Page <?= $page ?> of <?= $total_pages ?>
                        </span>

                        <?php if ($page < $total_pages): ?>

                            <?php
                            $next_parameters = $query_parameters;
                            $next_parameters['page'] = $page + 1;
                            ?>

                            <a
                                href="activity-logs.php?<?= escapeLog(http_build_query($next_parameters)) ?>"
                                class="registration-reset-button"
                            >
                                Next
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </section>

    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
