<?php
$cartUserLoggedIn = function_exists('is_user_logged_in') && is_user_logged_in();
?>
<div class="cart-overlay" id="cartOverlay" aria-hidden="true"></div>
<aside class="cart-drawer" id="cartDrawer" role="dialog" aria-modal="true" aria-label="Shopping cart" aria-hidden="true">
    <div class="cart-drawer-header">
        <h2>Your Shopping Cart</h2>
        <button type="button" class="cart-close" id="closeCartBtn" aria-label="Close shopping cart">&times;</button>
    </div>
    <div class="cart-items" id="cartItemsContainer"></div>
    <div class="cart-footer" id="cartFooter" hidden>
        <div class="cart-subtotal"><span>Subtotal</span><strong id="cartSubtotal">₱0.00</strong></div>
        <p>Shipping and taxes calculated at checkout.</p>
        <?php if ($cartUserLoggedIn): ?>
            <form method="post" action="checkout.php" id="checkoutForm">
                <input type="hidden" name="cart" id="checkoutCart" value="">
                <button type="submit" class="checkout-btn">Proceed to Checkout</button>
            </form>
        <?php else: ?>
            <a href="login.php?next=shop.php" class="checkout-btn">Log In to Checkout</a>
        <?php endif; ?>
    </div>
</aside>
<script src="cart.js" defer></script>
