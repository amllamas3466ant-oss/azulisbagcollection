(() => {
    const cartLink = document.querySelector('.cart-link');
    const cartDrawer = document.getElementById('cartDrawer');
    const cartOverlay = document.getElementById('cartOverlay');
    const cartItems = document.getElementById('cartItemsContainer');
    const cartFooter = document.getElementById('cartFooter');
    const cartBadge = document.getElementById('cartCount');
    const checkoutCart = document.getElementById('checkoutCart');

    if (!cartLink || !cartDrawer || !cartOverlay || !cartItems || !cartFooter || !cartBadge) {
        return;
    }

    let cart = loadCart();
    let lastFocusedElement;

    function loadCart() {
        let savedCart;
        try {
            savedCart = localStorage.getItem('azulis_cart');
        } catch (error) {
            console.error('Unable to read the saved shopping cart.', error);
            return [];
        }

        if (!savedCart) return [];

        try {
            const parsedCart = JSON.parse(savedCart);
            if (!Array.isArray(parsedCart)) {
                throw new TypeError('Saved cart must be a list.');
            }

            return parsedCart.filter(item =>
                item &&
                typeof item.name === 'string' &&
                typeof item.image === 'string' &&
                Number.isFinite(Number(item.price)) &&
                Number.isInteger(Number(item.qty)) &&
                Number(item.qty) > 0
            ).map(item => ({
                id: Number(item.id) || 0,
                name: item.name,
                image: item.image,
                price: Number(item.price),
                qty: Number(item.qty)
            }));
        } catch (error) {
            console.error('Unable to parse the saved shopping cart.', error);
            try {
                localStorage.removeItem('azulis_cart');
            } catch (storageError) {
                console.error('Unable to clear the invalid shopping cart.', storageError);
            }
            return [];
        }
    }

    function saveCart() {
        try {
            localStorage.setItem('azulis_cart', JSON.stringify(cart));
        } catch (error) {
            console.error('Unable to save the shopping cart.', error);
        }
    }

    function formatPrice(price) {
        return Number(price).toLocaleString('en-PH', { minimumFractionDigits: 2 });
    }

    function renderCart() {
        saveCart();
        cartItems.replaceChildren();

        const totalQuantity = cart.reduce((total, item) => total + item.qty, 0);
        cartBadge.textContent = totalQuantity > 99 ? '99+' : (totalQuantity || '');
        cartLink.setAttribute(
            'aria-label',
            `Open shopping cart, ${totalQuantity} ${totalQuantity === 1 ? 'item' : 'items'}`
        );
        cartFooter.hidden = cart.length === 0;
        if (checkoutCart) {
            checkoutCart.value = JSON.stringify(cart.map(item => ({ id: item.id, qty: item.qty })));
        }

        if (cart.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'empty-cart-msg';
            emptyMessage.textContent = 'Your bag is currently empty.';
            cartItems.append(emptyMessage);
            return;
        }

        let subtotal = 0;
        cart.forEach((item, index) => {
            subtotal += item.price * item.qty;

            const row = document.createElement('article');
            row.className = 'cart-item';

            const image = document.createElement('img');
            image.src = item.image;
            image.alt = item.name;

            const details = document.createElement('div');
            details.className = 'cart-item-info';

            const title = document.createElement('h3');
            title.className = 'cart-item-title';
            title.textContent = item.name;

            const price = document.createElement('p');
            price.className = 'cart-item-price';
            price.textContent = `₱${formatPrice(item.price)}`;

            const controls = document.createElement('div');
            controls.className = 'cart-qty-controls';

            const decreaseButton = document.createElement('button');
            decreaseButton.type = 'button';
            decreaseButton.className = 'qty-btn';
            decreaseButton.dataset.cartAction = 'decrease';
            decreaseButton.dataset.index = String(index);
            decreaseButton.setAttribute('aria-label', 'Decrease quantity');
            decreaseButton.textContent = '−';

            const quantity = document.createElement('span');
            quantity.textContent = String(item.qty);

            const increaseButton = document.createElement('button');
            increaseButton.type = 'button';
            increaseButton.className = 'qty-btn';
            increaseButton.dataset.cartAction = 'increase';
            increaseButton.dataset.index = String(index);
            increaseButton.setAttribute('aria-label', 'Increase quantity');
            increaseButton.textContent = '+';

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'remove-item-btn';
            removeButton.dataset.cartAction = 'remove';
            removeButton.dataset.index = String(index);
            removeButton.textContent = 'Remove';

            controls.append(decreaseButton, quantity, increaseButton, removeButton);
            details.append(title, price, controls);
            row.append(image, details);
            cartItems.append(row);
        });

        document.getElementById('cartSubtotal').textContent = `₱${formatPrice(subtotal)}`;
    }

    function setCartOpen(isOpen) {
        const wasOpen = cartDrawer.classList.contains('open');
        cartDrawer.classList.toggle('open', isOpen);
        cartOverlay.classList.toggle('open', isOpen);
        cartDrawer.setAttribute('aria-hidden', String(!isOpen));
        cartOverlay.setAttribute('aria-hidden', String(!isOpen));
        document.body.classList.toggle('cart-open', isOpen);

        if (isOpen) {
            lastFocusedElement = document.activeElement;
            document.getElementById('closeCartBtn').focus();
        } else if (wasOpen) {
            (lastFocusedElement || cartLink).focus();
        }
    }

    cartLink.addEventListener('click', event => {
        event.preventDefault();
        cart = loadCart();
        renderCart();
        setCartOpen(true);
    });

    document.getElementById('closeCartBtn').addEventListener('click', () => setCartOpen(false));
    cartOverlay.addEventListener('click', () => setCartOpen(false));
    cartItems.addEventListener('click', event => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest('[data-cart-action]');
        if (!button) return;

        const index = Number(button.dataset.index);
        const item = cart[index];
        if (!Number.isInteger(index) || !item) return;

        if (button.dataset.cartAction === 'remove' || (button.dataset.cartAction === 'decrease' && item.qty === 1)) {
            cart.splice(index, 1);
        } else if (button.dataset.cartAction === 'decrease') {
            item.qty--;
        } else if (button.dataset.cartAction === 'increase') {
            item.qty++;
        } else {
            return;
        }

        renderCart();
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && cartDrawer.classList.contains('open')) {
            setCartOpen(false);
        }
    });

    window.addEventListener('storage', event => {
        if (event.key === 'azulis_cart' || event.key === null) {
            cart = loadCart();
            renderCart();
        }
    });

    renderCart();
})();
