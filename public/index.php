<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\MenuRepository;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Fresh Bite | Fresh Food Delivered Fast';
$activePage = 'home';

$categories = [];
$dbUnavailable = false;

try {
    $repo = new MenuRepository(Bootstrap::database());
    $categories = $repo->getCategories();
} catch (RuntimeException) {
    $dbUnavailable = true;
}

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="hero">
    <div class="hero-content">
        <h1>Delicious Food, Delivered Fast.</h1>
        <p>Order your favorite freshly prepared meals with Fresh Bite.</p>
        <div class="cta-buttons">
            <a href="menu.php" class="btn btn-primary">Browse Menu</a>
            <a href="cart.php" class="btn btn-secondary">View Cart</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header centered">
            <h2>Popular Categories</h2>
            <p class="section-subtitle">Explore Fresh Bite dishes by category</p>
        </div>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-warning" role="status">
                Menu categories are currently unavailable. Ensure MySQL is running and import <code>database/schema.sql</code> and <code>database/seed.sql</code>.
            </div>
        <?php elseif ($categories === []): ?>
            <div class="empty-state">
                <p>No menu categories have been added yet.</p>
                <a href="menu.php" class="btn btn-primary btn-sm">View Menu</a>
            </div>
        <?php else: ?>
            <div class="category-grid">
                <?php foreach ($categories as $category): ?>
                    <a class="category-card" href="menu.php?category=<?= e(urlencode($category['slug'])) ?>">
                        <span class="category-card-title"><?= e($category['name']) ?></span>
                        <?php if ($category['description'] !== null && $category['description'] !== ''): ?>
                            <span class="menu-card-desc"><?= e($category['description']) ?></span>
                        <?php endif; ?>
                        <span class="category-card-meta">Browse <?= e($category['name']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
