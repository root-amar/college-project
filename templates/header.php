<?php
declare(strict_types=1);

use FoodHub\CartService;

$pageTitle = $pageTitle ?? 'Fresh Bite';
$activePage = $activePage ?? '';
$cartItemCount = $cartItemCount ?? CartService::sessionItemCount();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <header class="site-header">
        <nav class="navbar" aria-label="Main navigation">
            <a href="index.php" class="logo">Fresh Bite</a>
            <div class="nav-links">
                <a href="index.php"<?= $activePage === 'home' ? ' aria-current="page"' : '' ?>>Home</a>
                <a href="menu.php"<?= $activePage === 'menu' ? ' aria-current="page"' : '' ?>>Our Menu</a>
                <a href="cart.php"<?= $activePage === 'cart' ? ' aria-current="page"' : '' ?>>
                    Cart<?php if ($cartItemCount > 0): ?> <span class="nav-cart-badge" aria-label="<?= e((string) $cartItemCount) ?> items in cart"><?= e((string) $cartItemCount) ?></span><?php endif; ?>
                </a>
                <a href="checkout.php"<?= $activePage === 'checkout' ? ' aria-current="page"' : '' ?>>Checkout</a>
            </div>
        </nav>
    </header>
    <main id="main-content">
