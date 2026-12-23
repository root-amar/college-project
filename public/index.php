<?php
declare(strict_types=1);

use FoodHub\Bootstrap;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'FoodHub | Food Delivery Platform';
$activePage = 'home';

$categories = [
    ['name' => 'Pizza', 'slug' => 'pizza'],
    ['name' => 'Burgers', 'slug' => 'burgers'],
    ['name' => 'Sushi', 'slug' => 'sushi'],
    ['name' => 'Desserts', 'slug' => 'desserts'],
];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="hero">
    <div class="hero-content">
        <h1>Delicious Food, Delivered Fast.</h1>
        <p>Order your favorite meals from the best local restaurants.</p>
        <div class="cta-buttons">
            <a href="menu.php" class="btn btn-primary">Browse Menu</a>
            <a href="checkout.php" class="btn btn-secondary">Go to Checkout</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header centered">
            <h2>Popular Categories</h2>
            <p class="section-subtitle">Explore dishes by category</p>
        </div>
        <div class="category-grid">
            <?php foreach ($categories as $category): ?>
                <a class="category-card" href="menu.php?category=<?= e(urlencode($category['slug'])) ?>">
                    <span class="category-card-title"><?= e($category['name']) ?></span>
                    <span class="category-card-meta">Browse <?= e($category['name']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
