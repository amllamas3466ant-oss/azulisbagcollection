<?php
require_once __DIR__ . '/auth.php';
$userLoggedIn = is_user_logged_in();
$pageTitle = "Azulis | Contact Us";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="contact.css?v=20261208-2">
    <link rel="stylesheet" href="styles.css?v=20261208-footer-1">
    <link rel="stylesheet" href="cart.css">
</head>

<body>

    <!-- NAVIGATION BAR -->
    <header class="hero-background-header">
        <a href="index.php" class="logo">
            <img src="Logo.png" alt="Azulis Logo">
        </a>

        <nav>
            <a href="index.php">Home</a>
            <a href="shop.php">Products</a>
            <a href="about.php">About Us</a>
            <a href="contact.php" class="active">Contact</a>
        </nav>

        <div class="icons">
            <?php if ($userLoggedIn): ?>
                <a href="account.php" class="profile-link" title="My Account" aria-label="My Account"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>
            <?php else: ?>
                <a href="login.php?next=contact.php" title="Log In" aria-label="Log In"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>
            <?php endif; ?>
            <a href="shop.php#searchInput" title="Search" aria-label="Search">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </a>
            <a href="#cart" class="cart-link" title="Cart" aria-label="Open shopping cart">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="9" cy="21" r="1"></circle>
                    <circle cx="20" cy="21" r="1"></circle>
                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                </svg>
                <span class="cart-badge" id="cartCount" aria-live="polite"></span>
            </a>
        </div>
    </header>

    <!-- CONTACT HERO -->
    <section class="contact-hero">
        <div class="hero-text">
            <p class="eyebrow">GET IN TOUCH</p>
            <h1>Contact Us</h1>
            <p class="hero-subtitle">We’d love to hear from you.</p>
            <p class="hero-description">
                Whether you have a question, feedback, or need assistance,
                our team is here to help. Reach out to us anytime!
            </p>
        </div>
    </section>

    <!-- CONTACT DETAILS AND MAP -->
    <main class="contact-section">

        <section class="contact-details">
            <div class="contact-item">
                <div class="contact-icon">
                    <i class="fa-solid fa-phone"></i>
                </div>
                <div>
                    <h3>Phone</h3>
                    <p>0915 276 5696</p>
                </div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>
                <div>
                    <h3>Address</h3>
                    <p>
                        Block 4, Lot 9, Kabayani Road,<br>
                        Paradise, Marikina City, 1800,<br>
                        Metro Manila, Philippines
                    </p>
                </div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">
                    <i class="fa-solid fa-envelope"></i>
                </div>
                <div>
                    <h3>Email</h3>
                    <a href="mailto:marivic@azulisbagcollection.com">
                        marivic@azulisbagcollection.com
                    </a>
                </div>
            </div>

        
            <div class="social-section">
                <h3>Follow Us</h3>
                           <!-- Follow Us -->
<div class="social-links">
    <a href="https://www.facebook.com/AzulisBagCollection"
       target="_blank" rel="noopener noreferrer"
       aria-label="Visit Azulis on Facebook">
        <i class="fa-brands fa-facebook-f"></i>
    </a>

    <a href="https://www.instagram.com/azulisbag/"
       target="_blank" rel="noopener noreferrer"
       aria-label="Visit Azulis on Instagram">
        <i class="fa-brands fa-instagram"></i>
    </a>

    <a href="https://www.tiktok.com/@azulisbagcollection"
       target="_blank" rel="noopener noreferrer"
       aria-label="Visit Azulis on TikTok">
        <i class="fa-brands fa-tiktok"></i>
    </a>
</div>
            </div>
        </section>

        <!-- GOOGLE MAP -->
        <section class="map-container">
            <iframe
                src="https://maps.google.com/maps?q=Block%204%20Lot%209%20Kabayani%20Road%20Marikina%20City%20Philippines&t=&z=15&ie=UTF8&iwloc=&output=embed"
                loading="lazy"
                title="Azulis Location Map"
                allowfullscreen>
            </iframe>
        </section>

    </main>

    <?php include __DIR__ . '/cart_drawer.php'; ?>
    <?php include __DIR__ . '/footer.php'; ?>

</body>
</html>