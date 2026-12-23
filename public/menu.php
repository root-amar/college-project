<?php
declare(strict_types=1);

use FoodHub\Bootstrap;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Menu | FoodHub';
$activePage = 'menu';

$menuItems = [
    [
        'id' => 1,
        'name' => 'Margherita Pizza',
        'category' => 'Pizza',
        'description' => 'Classic cheese and tomato pizza with fresh basil.',
        'price' => '12.99',
    ],
    [
        'id' => 2,
        'name' => 'Cheeseburger',
        'category' => 'Burgers',
        'description' => 'Juicy beef patty with melted cheddar.',
        'price' => '8.99',
    ],
    [
        'id' => 3,
        'name' => 'California Roll',
        'category' => 'Sushi',
        'description' => 'Crab, avocado, and cucumber rolled in seasoned rice.',
        'price' => '7.99',
    ],
];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <h1>Our Menu</h1>
            <p class="section-subtitle">Freshly prepared dishes available to browse</p>
        </div>

        <div class="menu-grid">
            <?php foreach ($menuItems as $item): ?>
                <article class="card">
                    <div class="menu-card-header">
                        <h2 class="menu-card-title"><?= e($item['name']) ?></h2>
                        <span class="category-badge"><?= e($item['category']) ?></span>
                    </div>
                    <p class="menu-card-desc"><?= e($item['description']) ?></p>
                    <div class="menu-card-footer">
                        <span class="price">$<?= e($item['price']) ?></span>
                        <a href="item-details.php?id=<?= e((string) $item['id']) ?>" class="btn btn-primary btn-sm">View Details</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
