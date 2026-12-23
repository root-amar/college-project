<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\MenuRepository;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Menu | Fresh Bite';
$activePage = 'menu';

$selectedCategory = trim((string) ($_GET['category'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$categories = [];
$menuItems = [];
$dbUnavailable = false;

try {
    $repo = new MenuRepository(Bootstrap::database());
    $categories = $repo->getCategories();
    $menuItems = $repo->getMenuItems(
        $selectedCategory !== '' ? $selectedCategory : null,
        $searchQuery !== '' ? $searchQuery : null
    );
} catch (RuntimeException) {
    $dbUnavailable = true;
    http_response_code(503);
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();

$currentUrlParams = [];
if ($selectedCategory !== '') {
    $currentUrlParams['category'] = $selectedCategory;
}
if ($searchQuery !== '') {
    $currentUrlParams['q'] = $searchQuery;
}
$currentMenuUrl = 'menu.php' . ($currentUrlParams !== [] ? '?' . http_build_query($currentUrlParams) : '');

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <h1>Fresh Bite Menu</h1>
            <p class="section-subtitle">Freshly prepared dishes ready to add to your cart</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
                <?php if ($flash['type'] === 'success'): ?>
                    <a href="cart.php">View Cart</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                The menu catalog is temporarily unavailable. Please verify your database connection and imported schema.
            </div>
        <?php else: ?>
            <div class="filter-bar">
                <nav class="filter-pills" aria-label="Filter menu by category">
                    <a
                        class="filter-pill"
                        href="menu.php<?= $searchQuery !== '' ? '?q=' . e(urlencode($searchQuery)) : '' ?>"
                        <?= $selectedCategory === '' ? 'aria-current="true"' : '' ?>
                    >
                        All
                    </a>
                    <?php foreach ($categories as $category): ?>
                        <?php
                        $queryParams = ['category' => $category['slug']];
                        if ($searchQuery !== '') {
                            $queryParams['q'] = $searchQuery;
                        }
                        $filterHref = 'menu.php?' . http_build_query($queryParams);
                        ?>
                        <a
                            class="filter-pill"
                            href="<?= e($filterHref) ?>"
                            <?= $selectedCategory === $category['slug'] ? 'aria-current="true"' : '' ?>
                        >
                            <?= e($category['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <form class="search-form" method="get" action="menu.php" role="search">
                    <?php if ($selectedCategory !== ''): ?>
                        <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                    <?php endif; ?>
                    <label class="sr-only" for="menu-search">Search dishes</label>
                    <input
                        class="form-control"
                        id="menu-search"
                        name="q"
                        type="search"
                        value="<?= e($searchQuery) ?>"
                        placeholder="Search dishes..."
                        maxlength="100"
                    >
                    <button class="btn btn-secondary btn-sm" type="submit">Search</button>
                </form>
            </div>

            <?php if ($menuItems === []): ?>
                <div class="empty-state">
                    <h2>No matching dishes found</h2>
                    <p class="section-subtitle">Try clearing your category filter or searching with a different keyword.</p>
                    <a href="menu.php" class="btn btn-primary btn-sm">View Full Menu</a>
                </div>
            <?php else: ?>
                <div class="menu-grid">
                    <?php foreach ($menuItems as $item): ?>
                        <article class="card">
                            <div class="menu-card-header">
                                <h2 class="menu-card-title"><?= e($item['name']) ?></h2>
                                <span class="category-badge"><?= e($item['category_name']) ?></span>
                            </div>
                            <p class="menu-card-desc"><?= e($item['description']) ?></p>
                            <div class="menu-card-footer">
                                <span class="price"><?= e(MenuRepository::formatPrice($item['price'])) ?></span>
                                <div class="menu-card-actions">
                                    <a href="item-details.php?id=<?= e((string) $item['id']) ?>" class="btn btn-secondary btn-sm">Details</a>
                                    <form method="post" action="cart.php">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="menu_item_id" value="<?= e((string) $item['id']) ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <input type="hidden" name="redirect_to" value="<?= e($currentMenuUrl) ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Add to Cart</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
