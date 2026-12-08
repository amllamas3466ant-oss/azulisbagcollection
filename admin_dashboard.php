<?php
/*
 * ADMIN DASHBOARD - admin only.
 * This single require blocks every visitor who is not logged in through
 * admin_login.php, before any HTML or data is produced.
 */
require_once __DIR__ . '/require_admin.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/products.php';

if (empty($_SESSION['admin_delete_token'])) {
    $_SESSION['admin_delete_token'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Azulis | Admin Dashboard';
$displayProductName = static fn($name): string => str_replace([' — ', ' ? '], ' - ', (string) $name);

/* ---------- 1. Bags the owner has hidden ---------- */
$hiddenIds = [];

$hiddenResult = $conn->query('SELECT product_id FROM hidden_products');

if ($hiddenResult) {
    while ($row = $hiddenResult->fetch_row()) {
        $hiddenIds[(int) $row[0]] = true;
    }
}

/* ---------- 2. Order statuses + a shared "go back" redirect ---------- */
$orderStatuses = ['Pending', 'Shipped', 'Delivered', 'Cancelled'];

/**
 * Send the owner back to the dashboard, keeping the category filter
 * and jumping to the section they were working in.
 */
function redirect_back(string $hash = ''): void
{
    $cat = trim((string) ($_POST['return_cat'] ?? ''));
    $url = 'admin_dashboard.php' . ($cat !== '' ? '?cat=' . urlencode($cat) : '');

    if ($hash !== '') {
        $url .= '#' . $hash;
    }

    header('Location: ' . $url);
    exit;
}

/* ---------- 3. Hide or show one bag (no stock / back in stock) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_product') {
    $productId = (int) ($_POST['product_id'] ?? 0);

    if (isset($products[$productId])) {
        if (isset($hiddenIds[$productId])) {
            $stmt = $conn->prepare('DELETE FROM hidden_products WHERE product_id = ?');
            $message = 'is back in stock and visible in the shop again.';
        } else {
            $stmt = $conn->prepare('INSERT IGNORE INTO hidden_products (product_id) VALUES (?)');
            $message = 'is now out of stock and hidden from the shop.';
        }

        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $stmt->close();

        set_flash('success', $displayProductName($products[$productId]['name']) . ' ' . $message);
    }

    // Redirect back so refreshing the page cannot repeat the action.
    redirect_back('admin-items');
}

/* ---------- 3b. Save edits to an existing bag ---------- */
$productCategories = [
    'handbags'  => 'Handbags',
    'crossbody' => 'Crossbody',
    'totes'     => 'Totes',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_product') {
    $productId = (int) ($_POST['product_id'] ?? 0);

    $name        = trim((string) ($_POST['name'] ?? ''));
    $category    = trim((string) ($_POST['category'] ?? ''));
    $tag         = trim((string) ($_POST['tag'] ?? ''));
    $priceInput  = str_replace([',', ' '], '', (string) ($_POST['price'] ?? ''));
    $image       = trim((string) ($_POST['image'] ?? ''));
    $dimensions  = trim((string) ($_POST['dimensions'] ?? ''));
    $material    = trim((string) ($_POST['material'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    $errors = [];

    if ($name === '') {
        $errors[] = 'The item name is required.';
    }

    if (!isset($productCategories[$category])) {
        $errors[] = 'Choose a valid category.';
    }

    if ($priceInput === '' || !is_numeric($priceInput) || (float) $priceInput <= 0) {
        $errors[] = 'Enter a price greater than 0.';
    }

    if ($image === '') {
        $errors[] = 'The photo file name is required.';
    }

    if (!isset($products[$productId])) {
        $errors[] = 'That item could not be found.';
    }

    if ($errors) {
        set_flash('error', implode(' ', $errors));
        redirect_back('admin-items');
    }

    $price = round((float) $priceInput, 2);

    $stmt = $conn->prepare(
        'UPDATE products
         SET name = ?, category = ?, tag = ?, price = ?, image = ?, dimensions = ?, material = ?, description = ?
         WHERE id = ?'
    );
    $stmt->bind_param('sssdssssi', $name, $category, $tag, $price, $image, $dimensions, $material, $description, $productId);
    $stmt->execute();
    $stmt->close();

    set_flash('success', $displayProductName($name) . ' was updated.');

    redirect_back('admin-items');
}

/* ---------- 3c. Add a new bag to the catalog ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_product') {
    $name        = trim((string) ($_POST['name'] ?? ''));
    $category    = trim((string) ($_POST['category'] ?? ''));
    $tag         = trim((string) ($_POST['tag'] ?? ''));
    $priceInput  = str_replace([',', ' '], '', (string) ($_POST['price'] ?? ''));
    $image       = trim((string) ($_POST['image'] ?? ''));
    $dimensions  = trim((string) ($_POST['dimensions'] ?? ''));
    $material    = trim((string) ($_POST['material'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    $errors = [];

    if ($name === '') {
        $errors[] = 'The item name is required.';
    }

    if (!isset($productCategories[$category])) {
        $errors[] = 'Choose a valid category.';
    }

    if ($priceInput === '' || !is_numeric($priceInput) || (float) $priceInput <= 0) {
        $errors[] = 'Enter a price greater than 0.';
    }

    if ($image === '') {
        $errors[] = 'The photo file name is required.';
    }

    if ($errors) {
        set_flash('error', implode(' ', $errors));
        redirect_back('admin-items');
    }

    $price = round((float) $priceInput, 2);
    $stmt = $conn->prepare(
        'INSERT INTO products (name, category, tag, price, image, dimensions, material, description)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssdssss', $name, $category, $tag, $price, $image, $dimensions, $material, $description);
    $stmt->execute();
    $stmt->close();

    set_flash('success', $displayProductName($name) . ' was added to the inventory.');
    $_POST['return_cat'] = $category;
    redirect_back('admin-items');
}

/* ---------- 3d. Permanently delete a discontinued bag ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_product') {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $expectsJson = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $sendDeleteResponse = static function (bool $success, string $message, int $status = 200, array $data = []) use ($expectsJson): void {
        if ($expectsJson) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                array_merge(['success' => $success, 'message' => $message], $data),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            exit;
        }

        set_flash($success ? 'success' : 'error', $message);
        redirect_back('admin-items');
    };

    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (
        !isset($_SESSION['admin_delete_token'])
        || !hash_equals((string) $_SESSION['admin_delete_token'], $submittedToken)
    ) {
        $sendDeleteResponse(false, 'Your security token expired. Refresh the dashboard and try again.', 403);
    }

    if (!isset($products[$productId])) {
        $sendDeleteResponse(false, 'That bag could not be found.', 404);
    }

    $productName = $displayProductName($products[$productId]['name']);
    $imagePath = (string) $products[$productId]['image'];
    $wasHidden = isset($hiddenIds[$productId]);

    try {
        $orderCountStmt = $conn->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
        $orderCountStmt->bind_param('i', $productId);
        $orderCountStmt->execute();
        $linkedOrderCount = (int) $orderCountStmt->get_result()->fetch_row()[0];
        $orderCountStmt->close();
    } catch (Throwable $error) {
        error_log('Unable to verify order references before deleting a product: ' . $error->getMessage());
        $sendDeleteResponse(false, 'Unable to verify this bag’s order history. No changes were made.', 500);
    }

    if ($linkedOrderCount > 0) {
        $sendDeleteResponse(
            false,
            'This bag is linked to existing orders. Keep it or switch it OFF (Out of Stock) to preserve order history.',
            409
        );
    }

    $transactionStarted = false;
    try {
        $conn->begin_transaction();
        $transactionStarted = true;

        $hiddenStmt = $conn->prepare('DELETE FROM hidden_products WHERE product_id = ?');
        $hiddenStmt->bind_param('i', $productId);
        $hiddenStmt->execute();
        $hiddenStmt->close();

        $deleteStmt = $conn->prepare('DELETE FROM products WHERE id = ?');
        $deleteStmt->bind_param('i', $productId);
        $deleteStmt->execute();
        $deleted = $deleteStmt->affected_rows === 1;
        $deleteStmt->close();

        if (!$deleted) {
            throw new RuntimeException('The product row was not deleted.');
        }

        $conn->commit();
        $transactionStarted = false;
    } catch (Throwable $error) {
        if ($transactionStarted) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log('Unable to roll back a failed product deletion: ' . $rollbackError->getMessage());
            }
        }
        error_log('Unable to delete an admin product: ' . $error->getMessage());
        $sendDeleteResponse(false, 'The bag could not be deleted. Please try again.', 500);
    }

    $imageCleanupWarning = false;
    try {
        $sharedImageStmt = $conn->prepare('SELECT COUNT(*) FROM products WHERE image = ?');
        $sharedImageStmt->bind_param('s', $imagePath);
        $sharedImageStmt->execute();
        $imageIsShared = (int) $sharedImageStmt->get_result()->fetch_row()[0] > 0;
        $sharedImageStmt->close();

        $relativeImage = str_replace('\\', '/', trim($imagePath));
        $imageExtension = strtolower(pathinfo($relativeImage, PATHINFO_EXTENSION));
        $safeImagePath = $relativeImage !== ''
            && $relativeImage[0] !== '/'
            && strpos($relativeImage, '/') === false
            && strpos($relativeImage, "\0") === false
            && !preg_match('/^[a-z][a-z0-9+.-]*:/i', $relativeImage)
            && !preg_match('~(^|/)\.\.?(/|$)~', $relativeImage)
            && in_array($imageExtension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'], true);

        if (!$imageIsShared && $safeImagePath) {
            $projectRoot = realpath(__DIR__);
            $candidatePath = $projectRoot
                ? $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeImage)
                : '';
            $resolvedPath = $candidatePath !== '' ? realpath($candidatePath) : false;
            $rootPrefix = $projectRoot ? rtrim($projectRoot, "\\/") . DIRECTORY_SEPARATOR : '';
            $insideProject = $resolvedPath !== false
                && $rootPrefix !== ''
                && strncasecmp($resolvedPath, $rootPrefix, strlen($rootPrefix)) === 0;

            if ($insideProject && is_file($resolvedPath) && !is_link($candidatePath)) {
                $sourceFiles = glob(__DIR__ . DIRECTORY_SEPARATOR . '*.{php,css,js,html,htm}', GLOB_BRACE);
                $imageIsReferenced = $sourceFiles === false;

                foreach ($sourceFiles ?: [] as $sourceFile) {
                    $source = file_get_contents($sourceFile);
                    if ($source === false) {
                        $imageIsReferenced = true;
                        break;
                    }

                    if (
                        stripos($source, $relativeImage) !== false
                        || stripos($source, basename($relativeImage)) !== false
                    ) {
                        $imageIsReferenced = true;
                        break;
                    }
                }

                if (!$imageIsReferenced && !unlink($candidatePath)) {
                    $imageCleanupWarning = true;
                    error_log('Deleted product but could not remove its unused local image: ' . $candidatePath);
                }
            }
        }
    } catch (Throwable $error) {
        $imageCleanupWarning = true;
        error_log('Deleted product but could not verify or remove its image: ' . $error->getMessage());
    }

    $message = $productName . ' has been deleted';
    if ($imageCleanupWarning) {
        $message .= '. Its image file could not be removed.';
    }

    $sendDeleteResponse(true, $message, 200, [
        'productId' => $productId,
        'count' => max(0, count($products) - 1),
        'hiddenCount' => max(0, count($hiddenIds) - ($wasHidden ? 1 : 0)),
    ]);
}

/* ---------- 4. Change an order's status ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $orderId   = (int) ($_POST['order_id'] ?? 0);
    $newStatus = trim((string) ($_POST['status'] ?? ''));

    // Only the four allowed statuses can ever reach the database.
    if ($orderId > 0 && in_array($newStatus, $orderStatuses, true)) {
        // Make sure the order really exists before saying it was updated.
        $check = $conn->prepare('SELECT id FROM orders WHERE id = ? LIMIT 1');
        $check->bind_param('i', $orderId);
        $check->execute();
        $orderExists = $check->get_result()->num_rows === 1;
        $check->close();

        if ($orderExists) {
            $stmt = $conn->prepare('UPDATE orders SET status = ? WHERE id = ?');
            $stmt->bind_param('si', $newStatus, $orderId);
            $stmt->execute();
            $stmt->close();

            set_flash('success', 'Order #' . $orderId . ' is now ' . $newStatus . '.');
        } else {
            set_flash('error', 'Order #' . $orderId . ' was not found.');
        }
    } else {
        set_flash('error', 'That order status could not be updated.');
    }

    redirect_back('orders');
}

/* ---------- 5. Visible items first, hidden items moved below ---------- */
$visibleItems = [];
$hiddenItems  = [];

foreach ($products as $productId => $product) {
    if (isset($hiddenIds[$productId])) {
        $hiddenItems[] = $product;
    } else {
        $visibleItems[] = $product;
    }
}

$allItems = array_merge($visibleItems, $hiddenItems);

/* ---------- 6. Category filter for the item cards ---------- */
$categories = [
    'all'       => 'All Bags',
    'handbags'  => 'Handbags',
    'crossbody' => 'Crossbody',
    'totes'     => 'Totes',
];

$activeCategory = $_GET['cat'] ?? 'all';

if (!isset($categories[$activeCategory])) {
    $activeCategory = 'all';
}

$filteredItems = $activeCategory === 'all'
    ? $visibleItems
    : array_values(array_filter(
        $visibleItems,
        static fn($item) => $item['category'] === $activeCategory
    ));

/* ---------- 7. Small summary numbers ---------- */
$customerCount = (int) $conn->query('SELECT COUNT(*) FROM users')->fetch_row()[0];
$orderCount    = (int) $conn->query('SELECT COUNT(*) FROM orders')->fetch_row()[0];

$revenueRow = $conn->query('SELECT COALESCE(SUM(total), 0) FROM orders')->fetch_row();
$revenue    = (float) $revenueRow[0];

$pendingCount = (int) $conn->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'")->fetch_row()[0];

/* ---------- 8. Latest orders with the customer who placed them ---------- */
$orders = $conn->query(
    'SELECT o.id, o.customer_name, o.total, o.status, o.created_at, u.email
     FROM orders o
     JOIN users u ON u.id = o.user_id
     ORDER BY o.created_at DESC
     LIMIT 10'
)->fetch_all(MYSQLI_ASSOC);

/* The bags inside each of those orders, grouped by order id. */
$orderItems = [];

if ($orders) {
    $itemsStmt = $conn->prepare(
        'SELECT product_id, product_name, price, quantity
         FROM order_items
         WHERE order_id = ?
         ORDER BY id'
    );

    foreach ($orders as $order) {
        $orderedId = (int) $order['id'];

        $itemsStmt->bind_param('i', $orderedId);
        $itemsStmt->execute();
        $orderItems[$orderedId] = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $itemsStmt->close();
}

/* ---------- 9. Registered customers ---------- */
$customers = $conn->query(
    'SELECT id, full_name, email, username, created_at
     FROM users
     ORDER BY created_at DESC
     LIMIT 10'
)->fetch_all(MYSQLI_ASSOC);

$flash = get_flash();

$money = static fn($amount) => '₱' . number_format((float) $amount, 2);
$adminName = $_SESSION['admin_name'] ?? 'Admin';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="shop.css">
    <link rel="stylesheet" href="styles.css?v=20261208-footer-1">
    <link rel="stylesheet" href="admin-dashboard.css?v=20261208-7">
    <link rel="stylesheet" href="admin-portal.css?v=20261208-2">
</head>
<body class="admin-dashboard-page">

    <header class="admin-dashboard-header admin-portal-header">
        <a href="Index.php" class="logo"><img src="Logo.png" alt="Azulis Logo"></a>
        <nav class="admin-dashboard-nav admin-portal-nav" aria-label="Admin navigation">
            <a href="admin_dashboard.php" class="active">Dashboard</a>
            <a href="admin_account.php">Account</a>
        </nav>
        <div class="admin-portal-actions">
            <span class="admin-portal-name"><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></span>
            <a class="admin-portal-store" href="shop.php" target="_blank" rel="noopener noreferrer">
                View Store <span aria-hidden="true">↗</span>
            </a>
            <a href="admin_logout.php" class="admin-portal-logout" title="Log Out" aria-label="Log out">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                <span>Log out</span>
            </a>
        </div>
    </header>

    <main class="admin-main">

        <section class="admin-heading-row">
            <div class="admin-heading">
                <p class="eyebrow">Admin Area</p>
                <h1>Welcome, <?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?>!</h1>
                <p>Here is everything that is happening with Azulis right now.</p>
            </div>
            <button type="button" class="admin-add-cta" data-open-add-product
                    aria-controls="adminAddProductPanel" aria-expanded="false">
                <span aria-hidden="true">+</span> Add New Bag
            </button>
        </section>

        <?php if ($flash): ?>
            <div class="toast-notif <?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="status" aria-live="polite">
                <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="admin-add-panel" id="adminAddProductPanel" aria-labelledby="adminAddProductHeading" hidden>
            <div class="admin-add-panel-heading">
                <div>
                    <p class="eyebrow">New Inventory</p>
                    <h2 id="adminAddProductHeading">Add a bag to the catalog</h2>
                </div>
                <button type="button" class="admin-add-close" data-close-add-product aria-label="Close add bag form">&times;</button>
            </div>
            <form method="post" action="admin_dashboard.php" class="admin-form admin-add-product-form">
                <input type="hidden" name="action" value="create_product">
                <input type="hidden" name="return_cat" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                <?php $formItem = ['category' => 'handbags']; include __DIR__ . '/admin_item_fields.php'; ?>
                <div class="admin-actions">
                    <button type="submit">Add Bag</button>
                </div>
            </form>
        </section>

        <!-- SUMMARY CARDS -->
        <section class="admin-stats">
            <article class="stat-card">
                <p class="stat-label">Customers</p>
                <p class="stat-value"><?= $customerCount ?></p>
            </article>

            <a class="stat-card stat-card-link" href="#orders" aria-label="View all <?= $orderCount ?> orders">
                <p class="stat-label">Orders</p>
                <p class="stat-value"><?= $orderCount ?></p>
            </a>

            <a class="stat-card stat-card-link is-pending" href="#orders" aria-label="View <?= $pendingCount ?> pending orders">
                <p class="stat-label">Pending <span class="stat-indicator" aria-hidden="true"></span></p>
                <p class="stat-value"><?= $pendingCount ?></p>
            </a>

            <article class="stat-card">
                <p class="stat-label">Total Sales</p>
                <p class="stat-value"><?= $money($revenue) ?></p>
            </article>
        </section>

        <!-- ALL ITEMS: one separate card per bag, filtered by category -->
        <section class="admin-items" id="admin-items">

            <div class="admin-items-head">
                <p class="eyebrow">Inventory</p>
                <h2>All Items (<span id="adminItemCount"><?= count($allItems) ?></span>)</h2>
                <p class="admin-panel-note">
                    Switch a bag <strong>off</strong> when it has no stock &mdash; it leaves the shop and moves to the
                    <strong>Out of Stock</strong> table below. Use <strong>Edit details</strong> to change a price, photo or description.
                    <strong id="adminHiddenSummaryCount"><?= count($hiddenItems) ?></strong>
                    <span id="adminHiddenSummaryText"><?= count($hiddenItems) === 1 ? 'bag is' : 'bags are' ?> currently turned off.</span>
                </p>
            </div>
            <div class="admin-inventory-toolbar">
                <div class="filter-tabs admin-filter-tabs" role="group" aria-label="Filter inventory by category">
                    <?php foreach ($categories as $key => $label): ?>
                        <a class="filter-btn <?= $activeCategory === $key ? 'active' : '' ?>"
                           href="admin_dashboard.php?cat=<?= urlencode($key) ?>#admin-items"
                           <?= $activeCategory === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
                    <?php endforeach; ?>
                </div>
                <label class="admin-search">
                    <span class="sr-only">Search bags by name</span>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="adminBagSearch" placeholder="Search bags by name..." autocomplete="off">
                </label>
            </div>

            <?php if (!$filteredItems): ?>
                <p class="admin-empty">No items in this category yet.</p>
            <?php else: ?>
                <div class="product-grid admin-item-grid" id="adminProductGrid">
                    <?php foreach ($filteredItems as $item): ?>
                        <?php
                        $displayName = $displayProductName($item['name']);
                        $displayTag = trim((string) $item['tag']) !== '' ? $item['tag'] : 'Featured';
                        ?>
                        <article class="product-card admin-product-card"
                                 data-product-id="<?= (int) $item['id'] ?>"
                                 data-search="<?= htmlspecialchars(strtolower($displayName), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="product-image-wrap">
                                <span class="product-badge"><?= htmlspecialchars($displayTag, ENT_QUOTES, 'UTF-8') ?></span>

                                <img src="<?= htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>">
                            </div>

                            <div class="product-info">
                                <span class="product-cat"><?= ucfirst(htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8')) ?></span>
                                <h2 class="product-title"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></h2>
                                <p class="product-price"><?= $money($item['price']) ?></p>

                                <div class="admin-card-footer">
                                    <form method="post" action="admin_dashboard.php" class="admin-item-form">
                                        <input type="hidden" name="action" value="toggle_product">
                                        <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="return_cat" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit"
                                                class="stock-switch is-on"
                                                role="switch"
                                                aria-checked="true"
                                                aria-label="Hide <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?> from the store">
                                            <span class="stock-switch-track"><span class="stock-switch-knob"></span></span>
                                            <span class="stock-switch-label">In Stock</span>
                                        </button>
                                    </form>

                                    <details class="admin-item-edit">
                                        <summary>Edit Details</summary>
                                        <div class="admin-edit-popover">
                                        <form method="post" action="admin_dashboard.php" id="edit-product-<?= (int) $item['id'] ?>" class="admin-form admin-item-fields">
                                            <input type="hidden" name="action" value="update_product">
                                            <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                            <input type="hidden" name="return_cat" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                            <?php $formItem = $item; $formItem['name'] = $displayName; include __DIR__ . '/admin_item_fields.php'; ?>
                                        </form>
                                        <div class="admin-edit-footer">
                                            <button type="button"
                                                    class="admin-delete-trigger"
                                                    data-delete-product
                                                    data-product-id="<?= (int) $item['id'] ?>"
                                                    data-product-name="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-return-cat="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                                Delete Bag
                                            </button>
                                            <button type="submit" form="edit-product-<?= (int) $item['id'] ?>" class="admin-save-button">
                                                Save Changes
                                            </button>
                                        </div>
                                        </div>
                                    </details>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="admin-empty admin-search-empty" id="adminSearchEmpty" hidden>No bags match your search.</p>
            <?php endif; ?>
        </section>

        <!-- OUT OF STOCK: turned-off bags live in their own table -->
        <section class="admin-panel admin-hidden-panel" id="admin-hidden">
            <h2>Out of Stock (<span id="adminHiddenItemCount"><?= count($hiddenItems) ?></span>)</h2>

            <?php if (!$hiddenItems): ?>
                <p class="admin-empty">No items are turned off &mdash; every bag is currently in the shop.</p>
            <?php else: ?>
                <p class="admin-panel-note" id="adminHiddenNote">
                    These bags are <strong>hidden from the shop</strong> and cannot be ordered.
                    Switch one <strong>on</strong> once the stock is back.
                </p>

                <p class="admin-empty" id="adminNoHiddenItems" hidden>No items are turned off &mdash; every bag is currently in the shop.</p>
                <div class="admin-table-wrap" id="adminHiddenTableWrap">
                    <table class="admin-table admin-hidden-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hiddenItems as $item): ?>
                                <?php $displayName = $displayProductName($item['name']); ?>
                                <tr data-product-id="<?= (int) $item['id'] ?>">
                                    <td>
                                        <div class="hidden-item-cell">
                                            <img class="hidden-thumb"
                                                 src="<?= htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') ?>"
                                                 alt="">
                                            <span><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    </td>
                                    <td><?= ucfirst(htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8')) ?></td>
                                    <td><?= $money($item['price']) ?></td>
                                    <td>
                                        <form method="post" action="admin_dashboard.php">
                                            <input type="hidden" name="action" value="toggle_product">
                                            <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                            <input type="hidden" name="return_cat" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit"
                                                    class="stock-switch is-off"
                                                    role="switch"
                                                    aria-checked="false"
                                                    aria-label="Show <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?> in the store">
                                                <span class="stock-switch-track"><span class="stock-switch-knob"></span></span>
                                                <span class="stock-switch-label">Hidden</span>
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="admin-delete-trigger admin-hidden-delete"
                                                data-delete-product
                                                data-hidden-product="true"
                                                data-product-id="<?= (int) $item['id'] ?>"
                                                data-product-name="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>"
                                                data-return-cat="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                            Delete Bag
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- ORDERS TABLE -->
        <section class="admin-panel" id="orders">
            <h2>Latest Orders</h2>

            <?php if (!$orders): ?>
                <p class="admin-empty">No orders yet. Orders appear here after a logged-in customer checks out.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Email</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>#<?= (int) $order['id'] ?></td>
                                    <td><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($order['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $money($order['total']) ?></td>
                                    <td>
                                        <form method="post" action="admin_dashboard.php" class="order-status-form">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <input type="hidden" name="return_cat" value="<?= htmlspecialchars($activeCategory, ENT_QUOTES, 'UTF-8') ?>">
                                            <select name="status" aria-label="Status of order #<?= (int) $order['id'] ?>">
                                                <?php foreach ($orderStatuses as $statusOption): ?>
                                                    <option value="<?= $statusOption ?>" <?= $order['status'] === $statusOption ? 'selected' : '' ?>><?= $statusOption ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="admin-mini-btn">Save</button>
                                        </form>
                                    </td>
                                    <td><?= date('M j, Y g:i A', strtotime($order['created_at'])) ?></td>
                                </tr>

                                <?php $items = $orderItems[(int) $order['id']] ?? []; ?>
                                <tr class="order-items-row">
                                    <td colspan="6">
                                        <details class="order-details">
                                            <summary>
                                                <i class="fa-solid fa-chevron-down"></i>
                                                <?= count($items) ?> <?= count($items) === 1 ? 'bag' : 'bags' ?> in order #<?= (int) $order['id'] ?>
                                            </summary>

                                            <?php if (!$items): ?>
                                                <p class="admin-empty">No items were saved for this order.</p>
                                            <?php else: ?>
                                                <table class="order-items-mini">
                                                    <thead>
                                                        <tr>
                                                            <th>Bag</th>
                                                            <th>Price</th>
                                                            <th>Qty</th>
                                                            <th>Subtotal</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($items as $item): ?>
                                                            <?php $itemProduct = $products[(int) $item['product_id']] ?? null; ?>
                                                            <tr>
                                                                <td>
                                                                    <div class="order-item-name">
                                                                        <?php if ($itemProduct): ?>
                                                                            <img class="hidden-thumb"
                                                                                 src="<?= htmlspecialchars($itemProduct['image'], ENT_QUOTES, 'UTF-8') ?>"
                                                                                 alt="">
                                                                        <?php endif; ?>
                                                                        <span><?= htmlspecialchars($displayProductName($item['product_name']), ENT_QUOTES, 'UTF-8') ?></span>
                                                                    </div>
                                                                </td>
                                                                <td><?= $money($item['price']) ?></td>
                                                                <td>&times;<?= (int) $item['quantity'] ?></td>
                                                                <td><?= $money($item['price'] * $item['quantity']) ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            <?php endif; ?>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- CUSTOMERS TABLE -->
        <section class="admin-panel">
            <h2>Registered Customers</h2>

            <?php if (!$customers): ?>
                <p class="admin-empty">No customer accounts yet.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Username</th>
                                <th>Joined</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($customers as $customer): ?>
                                <tr>
                                    <td><?= (int) $customer['id'] ?></td>
                                    <td><?= htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($customer['username'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= date('M j, Y', strtotime($customer['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    </main>

    <dialog class="admin-delete-dialog" id="adminDeleteDialog" aria-labelledby="adminDeleteTitle">
        <form method="post" action="admin_dashboard.php" id="adminDeleteForm">
            <input type="hidden" name="action" value="delete_product">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_delete_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="product_id" value="">
            <input type="hidden" name="return_cat" value="">
            <p class="eyebrow">Permanent action</p>
            <h2 id="adminDeleteTitle">Delete this bag?</h2>
            <p id="adminDeleteMessage"></p>
            <p class="admin-delete-feedback" id="adminDeleteFeedback" role="alert" hidden></p>
            <div class="admin-delete-actions">
                <button type="button" class="admin-delete-cancel" data-cancel-delete>Cancel</button>
                <button type="submit" class="admin-delete-confirm">Confirm Delete</button>
            </div>
        </form>
    </dialog>
    <div class="admin-live-toast" id="adminActionToast" role="status" aria-live="polite" hidden></div>

    <script>
        (() => {
            const addPanel = document.getElementById('adminAddProductPanel');
            const addButton = document.querySelector('[data-open-add-product]');
            const closeButton = document.querySelector('[data-close-add-product]');

            if (addPanel && addButton && closeButton) {
                addButton.addEventListener('click', () => {
                    addPanel.hidden = false;
                    addButton.setAttribute('aria-expanded', 'true');
                    addPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const firstField = addPanel.querySelector('input[name="name"]');
                    if (firstField) firstField.focus({ preventScroll: true });
                });

                closeButton.addEventListener('click', () => {
                    addPanel.hidden = true;
                    addButton.setAttribute('aria-expanded', 'false');
                    addButton.focus();
                });
            }

            const searchInput = document.getElementById('adminBagSearch');
            if (searchInput) {
                const emptyMessage = document.getElementById('adminSearchEmpty');

                searchInput.addEventListener('input', () => {
                    const query = searchInput.value.trim().toLowerCase();
                    let visibleCount = 0;
                    const cards = [...document.querySelectorAll('.admin-product-card')];

                    cards.forEach(card => {
                        const matches = card.dataset.search.includes(query);
                        card.hidden = !matches;
                        if (matches) visibleCount++;
                    });

                    if (emptyMessage) emptyMessage.hidden = visibleCount > 0;
                });
            }

            const deleteDialog = document.getElementById('adminDeleteDialog');
            const deleteForm = document.getElementById('adminDeleteForm');
            const deleteMessage = document.getElementById('adminDeleteMessage');
            const deleteFeedback = document.getElementById('adminDeleteFeedback');
            const deleteConfirmButton = deleteForm ? deleteForm.querySelector('.admin-delete-confirm') : null;
            const liveToast = document.getElementById('adminActionToast');
            let lastDeleteTrigger = null;
            let toastTimer = null;

            const updateEmptyInventoryMessage = () => {
                const grid = document.getElementById('adminProductGrid');
                const emptyMessage = document.getElementById('adminSearchEmpty');
                const search = document.getElementById('adminBagSearch');
                if (!grid || !emptyMessage) return;

                const cards = [...grid.querySelectorAll('.admin-product-card')];
                if (cards.length === 0) {
                    emptyMessage.textContent = 'No items in this category yet.';
                    emptyMessage.hidden = false;
                    return;
                }

                const query = search ? search.value.trim().toLowerCase() : '';
                const hasVisibleMatch = cards.some(card => {
                    const matches = card.dataset.search.includes(query);
                    card.hidden = !matches;
                    return matches;
                });
                emptyMessage.textContent = 'No bags match your search.';
                emptyMessage.hidden = hasVisibleMatch;
            };

            const showDeleteToast = message => {
                if (!liveToast) return;

                window.clearTimeout(toastTimer);
                liveToast.textContent = message;
                liveToast.hidden = false;
                window.requestAnimationFrame(() => liveToast.classList.add('is-visible'));
                toastTimer = window.setTimeout(() => {
                    liveToast.classList.remove('is-visible');
                    window.setTimeout(() => { liveToast.hidden = true; }, 180);
                }, 3600);
            };

            document.querySelectorAll('[data-delete-product]').forEach(trigger => {
                trigger.addEventListener('click', () => {
                    if (!deleteDialog || !deleteForm) return;

                    lastDeleteTrigger = trigger;
                    deleteForm.elements.namedItem('product_id').value = trigger.dataset.productId;
                    deleteForm.elements.namedItem('return_cat').value = trigger.dataset.returnCat || '';
                    deleteMessage.textContent = `Are you sure you want to permanently delete ${trigger.dataset.productName}? This action cannot be undone.`;
                    deleteFeedback.hidden = true;
                    deleteFeedback.textContent = '';

                    if (typeof deleteDialog.showModal === 'function') {
                        deleteDialog.showModal();
                    } else if (window.confirm(deleteMessage.textContent)) {
                        deleteForm.requestSubmit();
                    }
                });
            });

            if (deleteDialog) {
                deleteDialog.querySelector('[data-cancel-delete]').addEventListener('click', () => {
                    deleteDialog.close();
                    if (lastDeleteTrigger && document.contains(lastDeleteTrigger)) lastDeleteTrigger.focus();
                });
            }

            if (deleteForm && deleteConfirmButton) {
                deleteForm.addEventListener('submit', async event => {
                    event.preventDefault();
                    deleteFeedback.hidden = true;
                    deleteConfirmButton.disabled = true;
                    deleteConfirmButton.textContent = 'Deleting...';

                    try {
                        const response = await fetch(deleteForm.action, {
                            method: 'POST',
                            body: new FormData(deleteForm),
                            headers: { Accept: 'application/json' }
                        });
                        let result;

                        try {
                            result = await response.json();
                        } catch (error) {
                            throw new Error('The server returned an invalid response. Please refresh and try again.');
                        }

                        if (!response.ok || !result.success) {
                            deleteFeedback.textContent = result.message || 'The bag could not be deleted. Please try again.';
                            deleteFeedback.hidden = false;
                            return;
                        }

                        const productId = String(result.productId);
                        const card = [...document.querySelectorAll('.admin-product-card')]
                            .find(item => item.dataset.productId === productId);
                        const row = [...document.querySelectorAll('.admin-hidden-table tbody tr')]
                            .find(item => item.dataset.productId === productId);

                        if (card) card.remove();
                        if (row) row.remove();

                        const itemCount = document.getElementById('adminItemCount');
                        if (itemCount && result.count !== undefined) itemCount.textContent = String(result.count);

                        const hiddenCount = document.getElementById('adminHiddenItemCount');
                        const hiddenSummaryCount = document.getElementById('adminHiddenSummaryCount');
                        const hiddenSummaryText = document.getElementById('adminHiddenSummaryText');
                        if (hiddenCount && result.hiddenCount !== undefined) hiddenCount.textContent = String(result.hiddenCount);
                        if (hiddenSummaryCount && hiddenSummaryText && result.hiddenCount !== undefined) {
                            hiddenSummaryCount.textContent = String(result.hiddenCount);
                            hiddenSummaryText.textContent = `${result.hiddenCount === 1 ? 'bag is' : 'bags are'} currently turned off.`;
                        }

                        const hiddenTable = document.getElementById('adminHiddenTableWrap');
                        const hiddenNote = document.getElementById('adminHiddenNote');
                        const noHiddenItems = document.getElementById('adminNoHiddenItems');
                        if (hiddenTable && hiddenTable.querySelectorAll('tbody tr').length === 0) {
                            hiddenTable.hidden = true;
                            if (hiddenNote) hiddenNote.hidden = true;
                            if (noHiddenItems) noHiddenItems.hidden = false;
                        }

                        updateEmptyInventoryMessage();
                        deleteDialog.close();
                        showDeleteToast(result.message);
                    } catch (error) {
                        console.error('Product deletion failed:', error);
                        deleteFeedback.textContent = error.message || 'Could not reach the server. Please try again.';
                        deleteFeedback.hidden = false;
                    } finally {
                        deleteConfirmButton.disabled = false;
                        deleteConfirmButton.textContent = 'Confirm Delete';
                    }
                });
            }

            const editDetails = [...document.querySelectorAll('.admin-item-edit')];
            editDetails.forEach(details => {
                const card = details.closest('.admin-product-card');
                details.addEventListener('toggle', () => {
                    if (card) card.classList.toggle('has-edit-open', details.open);
                    if (details.open) {
                        editDetails.forEach(other => {
                            if (other !== details) other.open = false;
                        });
                    }
                });
            });
        })();
    </script>

    <?php include __DIR__ . '/footer.php'; ?>

</body>
</html>
