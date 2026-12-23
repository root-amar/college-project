<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\MenuRepository;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$activePage = 'menu';
$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$item = null;
$dbUnavailable = false;

if ($itemId !== false && $itemId !== null) {
    try {
        $repo = new MenuRepository(Bootstrap::database());
        $item = $repo->getMenuItemById((int) $itemId);
    } catch (RuntimeException) {
        $dbUnavailable = true;
        http_response_code(503);
    }
}

if (!$dbUnavailable && $item === null) {
    http_response_code(404);
}

$pageTitle = $item !== null ? ($item['name'] . ' | Fresh Bite') : 'Dish Not Found | Fresh Bite';

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container detail-wrapper">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="menu.php">&larr; Back to Menu</a>
        </nav>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Unable to load dish details right now. Please try again once the database is available.
            </div>
        <?php elseif ($item === null): ?>
            <div class="empty-state">
                <h1>Dish Not Found</h1>
                <p class="section-subtitle">The requested menu item does not exist or is currently unavailable.</p>
                <a href="menu.php" class="btn btn-primary btn-sm">Browse All Dishes</a>
            </div>
        <?php else: ?>
            <article class="item-detail-card">
                <header>
                    <h1><?= e($item['name']) ?></h1>
                    <div class="detail-meta">
                        <a class="category-badge" href="menu.php?category=<?= e(urlencode($item['category_slug'])) ?>">
                            Category: <?= e($item['category_name']) ?>
                        </a>
                        <span class="price"><?= e(MenuRepository::formatPrice($item['price'])) ?></span>
                    </div>
                </header>

                <section>
                    <h2>Overview</h2>
                    <p class="menu-card-desc"><?= e($item['description']) ?></p>
                </section>

                <div class="alert alert-info">
                    Cart and online ordering will be activated in Phase 2.
                </div>

                <div>
                    <button type="button" class="btn btn-disabled" disabled aria-disabled="true">
                        Add to Cart - <?= e(MenuRepository::formatPrice($item['price'])) ?> (Phase 2)
                    </button>
                </div>
            </article>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
