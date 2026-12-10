
<?php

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

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($_SESSION['csrf_token'], $submitted_token)) {
        $message = 'Invalid request. Please refresh the page and try again.';
        $message_type = 'error';
    } else {

        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        if ($action === 'add') {

            $category_name = isset($_POST['category_name']) && is_string($_POST['category_name'])
                ? trim($_POST['category_name'])
                : '';

            $description = isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '';

            if ($category_name === '' || strlen($category_name) > 100) {
                $message = 'Please enter a valid category name.';
                $message_type = 'error';

            } elseif (strlen($description) > 1000) {
                $message = 'The description must not exceed 1000 characters.';
                $message_type = 'error';

            } else {

                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO categories (category_name, description)
                        VALUES (:category_name, :description)
                    ");

                    $stmt->execute([
                        ':category_name' => $category_name,
                        ':description' => $description
                    ]);

                    $newCategoryId = (int) $pdo->lastInsertId();

                    auditLog(
                        $pdo,
                        'category_created',
                        'Category',
                        $newCategoryId,
                        'Created category: ' . $category_name
                    );

                    mongoQueue($pdo, 'upsert_category', $newCategoryId);

                    header('Location: categories.php?status=added');
                    exit;

                } catch (PDOException $e) {

                    if ($e->getCode() === '23000') {
                        header('Location: categories.php?status=duplicate');
                        exit;
                    }

                    $message = 'Unable to add the category. Please try again.';
                    $message_type = 'error';
                }
            }

        } elseif ($action === 'delete') {

            $category_id = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);

            if (!$category_id || $category_id < 1) {
                header('Location: categories.php?status=invalid');
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT category_name
                FROM categories
                WHERE category_id = :category_id
                LIMIT 1
            ");

            $stmt->execute([
                ':category_id' => $category_id
            ]);

            $category = $stmt->fetch();

            if (!$category) {
                header('Location: categories.php?status=invalid');
                exit;
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM events
                WHERE category_id = :category_id
            ");

            $stmt->execute([
                ':category_id' => $category_id
            ]);

            $event_count = (int) $stmt->fetchColumn();

            if ($event_count > 0) {
                header('Location: categories.php?status=used');
                exit;
            }

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    DELETE FROM categories
                    WHERE category_id = :category_id
                ");

                $stmt->execute([
                    ':category_id' => $category_id
                ]);

                if ($stmt->rowCount() > 0) {

                    auditLog(
                        $pdo,
                        'category_deleted',
                        'Category',
                        (int) $category_id,
                        'Deleted category: ' . $category['category_name']
                    );

                    mongoQueue($pdo, 'delete_category', (int) $category_id);

                    $pdo->commit();

                    header('Location: categories.php?status=deleted');
                    exit;
                }

                $pdo->rollBack();

                header('Location: categories.php?status=invalid');
                exit;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                header('Location: categories.php?status=failed');
                exit;
            }
        }
    }
}

if (isset($_GET['status']) && is_string($_GET['status'])) {

    $status = $_GET['status'];

    $messages = [
        'added' => ['Category successfully added.', 'success'],
        'deleted' => ['Category successfully deleted.', 'success'],
        'duplicate' => ['This category already exists.', 'error'],
        'used' => ['This category cannot be deleted because it is assigned to an event.', 'error'],
        'invalid' => ['Invalid category request.', 'error'],
        'failed' => ['The operation could not be completed.', 'error']
    ];

    if (isset($messages[$status])) {
        $message = $messages[$status][0];
        $message_type = $messages[$status][1];
    }
}

$stmt = $pdo->query("
    SELECT
        c.category_id,
        c.category_name,
        c.description,
        c.created_at,
        COUNT(e.event_id) AS event_count
    FROM categories c
    LEFT JOIN events e ON c.category_id = e.category_id
    GROUP BY
        c.category_id,
        c.category_name,
        c.description,
        c.created_at
    ORDER BY c.category_name ASC
");

$categories = $stmt->fetchAll();

$page_title = 'Category Management';
$base_path = '../';

require_once __DIR__ . '/../includes/header.php';

?>

<main class="page-container">
    <section class="glass-container management-container">

        <div class="brand">
            <h1>IT<span>lympics</span></h1>
            <p>College of Information Technology</p>
        </div>

        <h2 class="form-title">Category Management</h2>

        <p class="form-description">
            Create and manage the categories used to organize ITlympics events.
        </p>

        <?php if ($message !== ''): ?>
            <div class="management-message <?= htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="management-section">

            <h3 class="management-heading">Add New Category</h3>

            <form method="POST" action="categories.php" data-validate>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <input type="hidden" name="action" value="add">

                <div class="form-group">
                    <label for="category_name">Category Name</label>

                    <input
                        type="text"
                        id="category_name"
                        name="category_name"
                        maxlength="100"
                        placeholder="Enter category name"
                        required
                        data-help="Enter a unique name for the event category."
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description</label>

                    <textarea
                        id="description"
                        name="description"
                        maxlength="1000"
                        rows="4"
                        placeholder="Enter category description"
                        data-help="Describe the types of events that belong to this category."
                    ></textarea>
                </div>

                <button type="submit" class="primary-button">
                    Add Category
                </button>

            </form>

        </section>

        <section class="management-section">

            <h3 class="management-heading">Existing Categories</h3>

            <?php if (count($categories) > 0): ?>

                <div class="form-group">
                    <label for="category-search">Search Categories</label>

                    <input
                        type="text"
                        id="category-search"
                        placeholder="Type to filter categories..."
                        data-filter="category-list"
                    >
                </div>

                <div class="category-list" id="category-list">

                    <?php foreach ($categories as $category): ?>

                        <div class="category-item" data-filter-item>

                            <div class="category-information">

                                <h4>
                                    <?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>
                                </h4>

                                <p>
                                    <?= htmlspecialchars($category['description'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                </p>

                                <span class="category-count">
                                    <?= (int) $category['event_count'] ?>
                                    <?= (int) $category['event_count'] === 1 ? 'event' : 'events' ?>
                                </span>

                            </div>

                            <form method="POST" action="categories.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                <input type="hidden" name="action" value="delete">

                                <input
                                    type="hidden"
                                    name="category_id"
                                    value="<?= (int) $category['category_id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="delete-button"
                                    data-confirm="Are you sure you want to delete this category?"
                                    data-help="Delete this category if it is not assigned to any event."
                                    <?= (int) $category['event_count'] > 0 ? 'disabled' : '' ?>
                                >
                                    Delete
                                </button>

                            </form>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="empty-message">
                    No categories have been created yet.
                </p>

            <?php endif; ?>

        </section>

    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
