<?php
/*
 * CHECKOUT - customers only.
 *
 * This one line is the lock on the door: without a logged-in customer the
 * script stops immediately and sends the visitor to login.php.
 * So even if someone edits the HTML or calls checkout.php directly,
 * no order can be placed without logging in.
 */
require_once __DIR__ . '/require_user.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/products.php';

$pageTitle = 'Azulis | Checkout';

$errors = [];
$userId = (int) $_SESSION['user_id'];

/* ------------------------------------------------------------------
   A) ORDER CONFIRMATION
   After a successful checkout we redirect to checkout.php?order=12 and
   show a receipt. The user_id check keeps people out of other orders.
   ------------------------------------------------------------------ */
$confirmation = null;
$orderId = (int) ($_GET['order'] ?? 0);

if ($orderId > 0) {
    $stmt = $conn->prepare(
        'SELECT id, customer_name, phone, address, total, status, created_at
         FROM orders WHERE id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($order) {
        $itemStmt = $conn->prepare(
            'SELECT product_name, price, quantity FROM order_items WHERE order_id = ?'
        );
        $itemStmt->bind_param('i', $orderId);
        $itemStmt->execute();
        $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemStmt->close();

        $confirmation = ['order' => $order, 'items' => $items];
    }
}

/* ------------------------------------------------------------------
   B) REBUILD THE CART
   shop.php posts its cart as JSON: [{"id":4,"qty":2}, ...]
   We only trust the product id and quantity. The price always comes
   from products.php, so a tampered browser cart cannot change totals.
   ------------------------------------------------------------------ */
$cartLines = [];   // [product_id => quantity]

// Bags hidden by the owner cannot be ordered, even from an old cart.
$hiddenIds = [];
$hiddenResult = $conn->query('SELECT product_id FROM hidden_products');

if ($hiddenResult) {
    while ($row = $hiddenResult->fetch_row()) {
        $hiddenIds[(int) $row[0]] = true;
    }
}

$postedCart = $_POST['cart'] ?? '';

if (is_string($postedCart) && $postedCart !== '') {
    $decoded = json_decode($postedCart, true);

    if (is_array($decoded)) {
        foreach ($decoded as $line) {
            $productId = (int) ($line['id'] ?? 0);
            $quantity  = (int) ($line['qty'] ?? 0);

            if (isset($products[$productId]) && !isset($hiddenIds[$productId]) && $quantity > 0 && $quantity <= 99) {
                $cartLines[$productId] = ($cartLines[$productId] ?? 0) + $quantity;
            }
        }
    }
}

$cartTotal = 0.00;
foreach ($cartLines as $productId => $quantity) {
    $cartTotal += $products[$productId]['price'] * $quantity;
}
$cartItemCount = array_sum($cartLines);

// The id + quantity list goes back into the hidden field of the form.
$cartForForm = [];
foreach ($cartLines as $productId => $quantity) {
    $cartForForm[] = ['id' => $productId, 'qty' => $quantity];
}
$cartJson = htmlspecialchars(json_encode($cartForForm), ENT_QUOTES, 'UTF-8');

/* ------------------------------------------------------------------
   C) SAVE THE ORDER
   ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'place_order') {
    $name    = trim($_POST['customer_name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($name === '') {
        $errors[] = 'Please enter the name for delivery.';
    }

    if ($phone === '') {
        $errors[] = 'Please enter a contact number.';
    } elseif (!preg_match('/\A[0-9]+\z/', $phone)) {
        $errors[] = 'Please use digits only for the contact number.';
    }

    if ($address === '') {
        $errors[] = 'Please enter the delivery address.';
    }

    if (!$cartLines) {
        $errors[] = 'Your shopping bag is empty.';
    }

    if (!$errors) {
        // An order touches two tables, so both writes succeed or neither does.
        $conn->begin_transaction();

        try {
            $total = $cartTotal;

            $stmt = $conn->prepare(
                'INSERT INTO orders (user_id, customer_name, phone, address, total)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('isssd', $userId, $name, $phone, $address, $total);
            $stmt->execute();
            $newOrderId = (int) $conn->insert_id;
            $stmt->close();

            $itemStmt = $conn->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, price, quantity)
                 VALUES (?, ?, ?, ?, ?)'
            );

            foreach ($cartLines as $productId => $quantity) {
                $productName = $products[$productId]['name'];
                $price       = (float) $products[$productId]['price'];
                $itemStmt->bind_param('iisdi', $newOrderId, $productId, $productName, $price, $quantity);
                $itemStmt->execute();
            }

            $itemStmt->close();
            $conn->commit();

            // Redirect after saving so a page refresh cannot place the order twice.
            header('Location: checkout.php?order=' . $newOrderId);
            exit;
        } catch (Throwable $error) {
            $conn->rollback();
            $errors[] = 'Your order could not be saved. Please try again.';
        }
    }
}

$selectedPayment = $_POST['payment_preview'] ?? 'cod';
if (!in_array($selectedPayment, ['cod', 'gcash', 'bank_transfer'], true)) {
    $selectedPayment = 'cod';
}
$checkoutStep = $confirmation ? 3 : ($cartLines ? 2 : 1);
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
    <link rel="stylesheet" href="checkout.css?v=20261208-2">
</head>
<body class="checkout-page">

    <header class="checkout-page-header">
        <a href="Index.php" class="logo"><img src="Logo.png" alt="Azulis Logo"></a>
        <nav>
            <a href="Index.php">Home</a>
            <a href="shop.php" class="active">Products</a>
            <a href="about.php">About Us</a>
            <a href="contact.php">Contact</a>
        </nav>
        <div class="icons">
            <a href="logout.php" class="checkout-logout" title="Log Out">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                <span>Log out</span>
            </a>
        </div>
    </header>

    <main class="checkout-main">
        <div class="checkout-container">
            <div class="checkout-topline">
                <a href="shop.php" class="checkout-back-link"><span aria-hidden="true">&larr;</span> Back to shop</a>
                <ol class="checkout-progress" aria-label="Checkout progress">
                    <li class="<?= $checkoutStep > 1 ? 'is-complete' : ($checkoutStep === 1 ? 'is-current' : '') ?>" <?= $checkoutStep === 1 ? 'aria-current="step"' : '' ?>>
                        <span class="checkout-step-number">1</span><span>Cart</span>
                    </li>
                    <li class="<?= $checkoutStep > 2 ? 'is-complete' : ($checkoutStep === 2 ? 'is-current' : '') ?>" <?= $checkoutStep === 2 ? 'aria-current="step"' : '' ?>>
                        <span class="checkout-step-number">2</span><span>Checkout</span>
                    </li>
                    <li class="<?= $checkoutStep === 3 ? 'is-current' : '' ?>" <?= $checkoutStep === 3 ? 'aria-current="step"' : '' ?>>
                        <span class="checkout-step-number">3</span><span>Confirmation</span>
                    </li>
                </ol>
            </div>

        <?php if ($confirmation): ?>

            <section class="checkout-card checkout-single-card checkout-confirmation">
                <p class="eyebrow">Order Confirmed</p>
                <h1>Thank you for your order</h1>
                <p class="checkout-note">
                    Order #<?= (int) $confirmation['order']['id'] ?> was saved to your account.
                    Our team will contact you about delivery.
                </p>

                <table class="checkout-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Qty</th>
                            <th>Price</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($confirmation['items'] as $item): ?>
                            <tr>
                                <td><?= htmlspecialchars(str_replace([' — ', ' ? '], ' - ', (string) $item['product_name']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $item['quantity'] ?></td>
                                <td>₱<?= number_format((float) $item['price'], 2) ?></td>
                                <td>₱<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <p class="checkout-total">
                    Total paid on delivery: <strong>₱<?= number_format((float) $confirmation['order']['total'], 2) ?></strong>
                </p>

                <p class="checkout-note">
                    Delivering to<br>
                    <strong><?= htmlspecialchars($confirmation['order']['customer_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                    <?= nl2br(htmlspecialchars($confirmation['order']['address'], ENT_QUOTES, 'UTF-8')) ?><br>
                    <?= htmlspecialchars($confirmation['order']['phone'], ENT_QUOTES, 'UTF-8') ?>
                </p>

                <a href="shop.php" class="checkout-btn">Continue Shopping</a>
            </section>

            <script>
                // The order is safely stored in the database, so clear the browser cart.
                localStorage.removeItem('azulis_cart');
            </script>

        <?php elseif (!$cartLines): ?>

            <!-- ============ EMPTY CART ============ -->
            <section class="checkout-card checkout-single-card checkout-empty">
                <p class="eyebrow">Checkout</p>
                <h1>Your bag is empty</h1>
                <p class="checkout-note">Add a bag to your cart first, then come back here to order.</p>
                <a href="shop.php" class="checkout-btn">Browse Bags</a>
            </section>

        <?php else: ?>

            <form class="checkout-layout" method="post" action="checkout.php">
                <input type="hidden" name="action" value="place_order">
                <input type="hidden" name="cart" value="<?= $cartJson ?>">

                <section class="checkout-card checkout-details">
                    <p class="eyebrow">Checkout</p>
                    <h1>Complete Your Order</h1>
                    <p class="checkout-user">
                        <span>Logged in as</span>
                        <strong><?= htmlspecialchars(current_user_name(), ENT_QUOTES, 'UTF-8') ?></strong>
                        <span class="checkout-user-email">(<?= htmlspecialchars($_SESSION['user_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>)</span>
                    </p>

                    <?php foreach ($errors as $error): ?>
                        <div class="form-alert error" role="alert">
                            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endforeach; ?>

                    <section class="checkout-section" aria-labelledby="deliveryHeading">
                        <h2 id="deliveryHeading">Delivery Information</h2>
                        <div class="checkout-fields">
                            <div class="checkout-field">
                                <label for="customer_name">Full Name</label>
                                <input type="text" id="customer_name" name="customer_name"
                                       value="<?= htmlspecialchars($_POST['customer_name'] ?? current_user_name(), ENT_QUOTES, 'UTF-8') ?>"
                                       autocomplete="name" required>
                            </div>
                            <div class="checkout-field">
                                <label for="phone">Contact Number</label>
                                <input type="tel" id="phone" name="phone" inputmode="numeric" pattern="[0-9]*"
                                       value="<?= htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                       placeholder="09XX XXX XXXX" autocomplete="tel" required>
                            </div>
                            <div class="checkout-field checkout-field-full">
                                <label for="address">Complete Delivery Address</label>
                                <textarea id="address" name="address" rows="3"
                                          placeholder="Street/Barangay, City/Municipality, Province, Postal Code"
                                          autocomplete="street-address" required><?= htmlspecialchars($_POST['address'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </section>

                    <fieldset class="checkout-section payment-section">
                        <legend>Payment Method</legend>
                        <div class="payment-options">
                            <label class="payment-option">
                                <input type="radio" name="payment_preview" value="cod" <?= $selectedPayment === 'cod' ? 'checked' : '' ?>>
                                <span class="payment-option-card">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/><path d="M7 15h3"/></svg>
                                    <span>Cash on Delivery</span>
                                </span>
                            </label>
                            <label class="payment-option">
                                <input type="radio" name="payment_preview" value="gcash" <?= $selectedPayment === 'gcash' ? 'checked' : '' ?>>
                                <span class="payment-option-card">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4"/></svg>
                                    <span>GCash</span>
                                </span>
                            </label>
                            <label class="payment-option">
                                <input type="radio" name="payment_preview" value="bank_transfer" <?= $selectedPayment === 'bank_transfer' ? 'checked' : '' ?>>
                                <span class="payment-option-card">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-6 9 6"/><path d="M4 10h16M5 10v9m4-9v9m6-9v9m4-9v9M3 21h18"/></svg>
                                    <span>Bank Transfer</span>
                                </span>
                            </label>
                        </div>
                        <p class="payment-note">Payment selection is for display only. Orders are currently processed as Cash on Delivery.</p>
                    </fieldset>
                </section>

                <aside class="checkout-card checkout-summary" aria-labelledby="summaryHeading">
                    <div class="checkout-summary-heading">
                        <h2 id="summaryHeading">Order Summary</h2>
                        <span class="checkout-item-count"><?= $cartItemCount ?> <?= $cartItemCount === 1 ? 'item' : 'items' ?></span>
                    </div>

                    <div class="checkout-summary-items">
                        <?php foreach ($cartLines as $productId => $quantity): ?>
                            <?php
                            $product = $products[$productId];
                            $cleanName = str_replace([' — ', ' ? '], ' - ', (string) $product['name']);
                            $nameParts = explode(' - ', $cleanName, 2);
                            ?>
                            <article class="checkout-item">
                                <img src="<?= htmlspecialchars($product['image'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>">
                                <div class="checkout-item-details">
                                    <h3><?= htmlspecialchars($nameParts[0], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <?php if (isset($nameParts[1])): ?>
                                        <p class="checkout-item-variant"><?= htmlspecialchars($nameParts[1], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                    <span class="checkout-quantity">Qty: <?= (int) $quantity ?></span>
                                </div>
                                <strong class="checkout-item-subtotal">₱<?= number_format((float) $product['price'] * $quantity, 2) ?></strong>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div class="checkout-cost-breakdown">
                        <div><span>Subtotal</span><strong>₱<?= number_format($cartTotal, 2) ?></strong></div>
                        <div><span>Standard Delivery</span><strong>Free</strong></div>
                        <div class="checkout-grand-total"><span>Total</span><strong>₱<?= number_format($cartTotal, 2) ?></strong></div>
                    </div>

                    <button type="submit" class="checkout-btn checkout-place-order">Place Order</button>
                    <p class="checkout-trust"><i class="fa-solid fa-lock" aria-hidden="true"></i> Secure checkout <span>·</span> Handcrafted in Marikina</p>
                </aside>
            </form>

        <?php endif; ?>
        </div>

    </main>

    <script>
        const phoneInput = document.getElementById('phone');
        if (phoneInput) {
            phoneInput.addEventListener('input', () => {
                phoneInput.value = phoneInput.value.replace(/[^0-9]/g, '');
            });
        }
    </script>

    <?php include __DIR__ . '/footer.php'; ?>

</body>
</html>
