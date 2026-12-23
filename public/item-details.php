<?php
declare(strict_types=1);

use FoodHub\Bootstrap;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Margherita Pizza | FoodHub';
$activePage = 'menu';

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container detail-wrapper">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="menu.php">&larr; Back to Menu</a>
        </nav>

        <article class="item-detail-card">
            <header>
                <h1>Margherita Pizza</h1>
                <div class="detail-meta">
                    <span class="category-badge">Category: Pizza</span>
                    <span class="price">$12.99</span>
                </div>
            </header>

            <section>
                <h2>Overview</h2>
                <p class="menu-card-desc">Our classic Margherita pizza is made with fresh mozzarella, crushed tomatoes, and basil on our signature crust.</p>
            </section>

            <div class="alert alert-info">
                Cart and online ordering will be activated in Phase 2.
            </div>

            <div>
                <button type="button" class="btn btn-disabled" disabled aria-disabled="true">Add to Cart (Coming in Phase 2)</button>
            </div>
        </article>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
