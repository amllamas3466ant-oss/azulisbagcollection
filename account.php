<?php
/*
 * MY ACCOUNT - the page behind the profile icon in the shop header.
 *
 * Only a logged-in customer can open it: require_user.php sends guests
 * to login.php first, so every order below belongs to one user_id.
 *
 * The customer can change their contact number and delivery address.
 * Their orders, and the bags inside each order, come from the
 * "orders" and "order_items" tables (the ones admin fills at checkout).
 */
require_once __DIR__ . '/require_user.php';
require_once __DIR__ . '/db.php';

$pageTitle = 'Azulis | My Account';
$userId    = (int) $_SESSION['user_id'];
$errors    = [];

$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

/* ------------------------------------------------------------------
   1) SAVE THE CONTACT NUMBER + ADDRESS
   ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_info') {
    $contactNumber = trim($_POST['contact_number'] ?? '');
    $address       = trim($_POST['address'] ?? '');

    if ($contactNumber === '') {
        $errors[] = 'Please enter your contact number.';
    } elseif (!preg_match('/^[0-9+()\-\s]{7,30}$/', $contactNumber)) {
        $errors[] = 'Use numbers only for your contact number, for example 09171234567.';
    }

    if ($address === '') {
        $errors[] = 'Please enter your delivery address.';
    } elseif (strlen($address) > 255) {
        $errors[] = 'Your address is too long (255 characters max).';
    }

    if (!$errors) {
        $update = $conn->prepare('UPDATE users SET contact_number = ?, address = ? WHERE id = ?');
        $update->bind_param('ssi', $contactNumber, $address, $userId);
        $update->execute();
        $update->close();

        set_flash('success', 'Your details were updated.');
        header('Location: account.php');
        exit;
    }
}

/* ------------------------------------------------------------------
   2) THE CUSTOMER ROW
   ------------------------------------------------------------------ */
$userStmt = $conn->prepare(
    'SELECT full_name, email, username, contact_number, address, created_at
     FROM users WHERE id = ? LIMIT 1'
);
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$user) {
    // The account was removed while the session was still open.
    header('Location: logout.php');
    exit;
}

/* ------------------------------------------------------------------
   3) THIS CUSTOMER'S ORDERS (+ THE BAGS INSIDE EACH ONE)
   The admin sets the status in the dashboard; the customer sees it here.
   ------------------------------------------------------------------ */
$statusLabels = [
    'Pending'   => 'Packing',
    'Shipped'   => 'Shipped',
    'Delivered' => 'Delivered',
    'Cancelled' => 'Cancelled',
];

$statusClasses = [
    'Pending'   => 'is-packing',
    'Shipped'   => 'is-shipped',
    'Delivered' => 'is-delivered',
    'Cancelled' => 'is-cancelled',
];

$orderStmt = $conn->prepare(
    'SELECT id, phone, address, total, status, created_at
     FROM orders
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC'
);
$orderStmt->bind_param('i', $userId);
$orderStmt->execute();
$orders = $orderStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$orderStmt->close();

$orderItems = [];

if ($orders) {
    $itemStmt = $conn->prepare(
        'SELECT product_name, price, quantity
         FROM order_items
         WHERE order_id = ?
         ORDER BY id'
    );

    foreach ($orders as $order) {
        $orderId = (int) $order['id'];

        $itemStmt->bind_param('i', $orderId);
        $itemStmt->execute();
        $orderItems[$orderId] = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $itemStmt->close();
}

// Counting for the order status tiles.
$totalOrders = count($orders);
$counts = ['Shipped' => 0, 'Delivered' => 0];

foreach ($orders as $order) {
    if (isset($counts[$order['status']])) {
        $counts[$order['status']]++;
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($pageTitle) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="shop.css">
    <link rel="stylesheet" href="styles.css?v=20261208-footer-1">
    <link rel="stylesheet" href="cart.css">
</head>
<body>

    <header class="account-page-header">
        <a href="Index.php" class="logo"><img src="Logo.png" alt="Azulis Logo"></a>
        <nav>
            <a href="Index.php">Home</a>
            <a href="shop.php">Products</a>
            <a href="about.php">About Us</a>
            <a href="contact.php">Contact</a>
        </nav>
        <div class="icons">
            <a href="account.php" title="My Account" aria-label="My Account" class="account-link-active"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>
            <a href="logout.php" class="account-logout" title="Log Out"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg><span>Log out</span></a>
            <a href="shop.php#searchInput" title="Search" aria-label="Search"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></a>
            <a href="#cart" class="cart-link" title="Cart" aria-label="Open shopping cart"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg><span class="cart-badge" id="cartCount" aria-live="polite"></span></a>
        </div>
    </header>

    <main class="account-main">

        <section class="account-hero">
            <p class="eyebrow">My Account</p>
            <h1>Hello, <?= $e($user['full_name']) ?></h1>
            <p class="account-sub">Your details and every bag you have ordered with Azulis.</p>
        </section>

        <!-- ORDER COUNTERS -->
        <section class="account-stats" aria-label="Order status filters">
            <button type="button" class="account-stat" data-order-filter="all" aria-pressed="true">
                <span class="account-stat-heading">
                    <span class="account-stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l1 13H4L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
                    </span>
                    <span class="account-stat-label">Total Orders</span>
                </span>
                <strong><?= $totalOrders ?></strong>
            </button>
            <button type="button" class="account-stat is-shipped" data-order-filter="shipped" aria-pressed="false">
                <span class="account-stat-heading">
                    <span class="account-stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h11v11H3z"/><path d="M14 10h4l3 3v4h-7z"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg>
                    </span>
                    <span class="account-stat-label">Shipped</span>
                </span>
                <strong><?= $counts['Shipped'] ?></strong>
            </button>
            <button type="button" class="account-stat is-delivered" data-order-filter="delivered" aria-pressed="false">
                <span class="account-stat-heading">
                    <span class="account-stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg>
                    </span>
                    <span class="account-stat-label">Delivered</span>
                </span>
                <strong><?= $counts['Delivered'] ?></strong>
            </button>
        </section>

        <?php if ($flash): ?>
            <div class="toast-notif <?= $e($flash['type']) ?>" role="status" aria-live="polite">
                <?= $e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="account-grid">

            <!-- MY INFO -->
            <section class="account-panel">
                <h2>My Info</h2>

                <?php foreach ($errors as $error): ?>
                    <div class="form-alert error"><?= $e($error) ?></div>
                <?php endforeach; ?>

                <dl class="account-details">
                    <div>
                        <dt>Full name</dt>
                        <dd><?= $e($user['full_name']) ?></dd>
                    </div>
                    <div>
                        <dt>Email</dt>
                        <dd><?= $e($user['email']) ?></dd>
                    </div>
                    <div>
                        <dt>Username</dt>
                        <dd><?= $e($user['username']) ?></dd>
                    </div>
                    <div>
                        <dt>Contact number</dt>
                        <dd><?= $user['contact_number'] !== '' ? $e($user['contact_number']) : '<a class="account-add-link" href="#account-contact-number" data-account-edit-target="account-contact-number">+ Add phone number</a>' ?></dd>
                    </div>
                    <div>
                        <dt>Address</dt>
                        <dd><?= $user['address'] !== '' ? nl2br($e($user['address'])) : '<a class="account-add-link" href="#account-address" data-account-edit-target="account-address">+ Add shipping address</a>' ?></dd>
                    </div>
                    <div>
                        <dt>Member since</dt>
                        <dd><?= $e(date('M j, Y', strtotime($user['created_at']))) ?></dd>
                    </div>
                </dl>

                <details class="account-edit">
                    <summary><i class="fa-solid fa-pen"></i> Change my info</summary>

                    <form method="post" action="account.php" class="account-form">
                        <input type="hidden" name="action" value="update_info">

                        <label>
                            Contact number
                            <input type="text" id="account-contact-number" name="contact_number" value="<?= $e($user['contact_number']) ?>" placeholder="09171234567" required>
                        </label>

                        <label>
                            Delivery address
                            <textarea id="account-address" name="address" rows="3" placeholder="House / street, barangay, city, province" required><?= $e($user['address']) ?></textarea>
                        </label>

                        <button type="submit" class="account-save-btn">Save Changes</button>
                    </form>
                </details>
            </section>

            <!-- MY ORDERS -->
            <section class="account-panel">
                <h2>My Orders</h2>

                <?php if (!$orders): ?>
                    <p class="admin-empty">No orders yet. Add a bag to your cart and check out to see it here.</p>
                <?php else: ?>
                    <div class="account-orders">
                        <p class="account-filter-empty" id="accountFilterEmpty" hidden>No orders match this status.</p>
                        <?php foreach ($orders as $order): ?>
                            <?php
                                $items  = $orderItems[(int) $order['id']] ?? [];
                                $status = $order['status'];
                                $bagCount = 0;

                                foreach ($items as $item) {
                                    $bagCount += (int) $item['quantity'];
                                }
                            ?>
                            <details class="account-order" open data-order-status="<?= $e(strtolower($status)) ?>">
                                <summary class="account-order-head">
                                    <div>
                                        <span class="account-order-id">Order #<?= (int) $order['id'] ?></span>
                                        <span class="account-order-date"><?= $e(date('M j, Y g:i A', strtotime($order['created_at']))) ?></span>
                                    </div>
                                    <span class="account-status <?= $e($statusClasses[$status] ?? 'is-packing') ?>">
                                        <?= $e($statusLabels[$status] ?? $status) ?>
                                    </span>
                                    <span class="account-order-chevron" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m3 6 5 5 5-5"/></svg>
                                    </span>
                                </summary>

                                <ul class="account-order-items">
                                    <?php foreach ($items as $item): ?>
                                        <li>
                                            <span class="account-item-name"><?= $e($item['product_name']) ?></span>
                                            <span class="account-item-qty">&times;<?= (int) $item['quantity'] ?></span>
                                            <span class="account-item-price">₱<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></span>
                                        </li>
                                    <?php endforeach; ?>

                                    <?php if (!$items): ?>
                                        <li class="account-item-empty">No items were saved for this order.</li>
                                    <?php endif; ?>
                                </ul>

                                <footer class="account-order-foot">
                                    <div class="account-order-meta">
                                        <span class="account-order-bag-count"><?= $bagCount ?> <?= $bagCount === 1 ? 'bag' : 'bags' ?></span>
                                        <span class="account-order-address">
                                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                            <span class="account-order-address-text">
                                                Deliver to: <?= nl2br($e($order['address'])) ?>
                                                <span class="account-order-phone">Phone: <?= $e($order['phone']) ?></span>
                                            </span>
                                        </span>
                                    </div>
                                    <strong>₱<?= number_format((float) $order['total'], 2) ?></strong>
                                </footer>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        </div>
    </main>

    <script>
        (() => {
            const filterButtons = [...document.querySelectorAll('[data-order-filter]')];
            const orders = [...document.querySelectorAll('[data-order-status]')];
            const emptyMessage = document.getElementById('accountFilterEmpty');

            filterButtons.forEach(button => {
                button.addEventListener('click', () => {
                    const filter = button.dataset.orderFilter;
                    let visibleCount = 0;

                    orders.forEach(order => {
                        const visible = filter === 'all' || order.dataset.orderStatus === filter;
                        order.hidden = !visible;
                        if (visible) visibleCount++;
                    });

                    filterButtons.forEach(filterButton => {
                        filterButton.setAttribute('aria-pressed', String(filterButton === button));
                    });

                    if (emptyMessage) emptyMessage.hidden = visibleCount > 0;
                });
            });

            document.querySelectorAll('[data-account-edit-target]').forEach(link => {
                link.addEventListener('click', () => {
                    const field = document.getElementById(link.dataset.accountEditTarget);
                    const editor = field && field.closest('.account-edit');
                    if (!field || !editor) return;

                    editor.open = true;
                    requestAnimationFrame(() => field.focus());
                });
            });
        })();
    </script>

    <?php include __DIR__ . '/cart_drawer.php'; ?>
    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
