<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\CartService;
use FoodHub\MenuRepository;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Your Cart | Fresh Bite';
$activePage = 'cart';

$cartService = null;
$summary = [
    'items' => [],
    'unavailable_ids' => [],
    'has_unavailable' => false,
    'item_count' => 0,
    'total_cents' => 0,
    'total_formatted' => '$0.00',
];
$dbUnavailable = false;

try {
    $repo = new MenuRepository(Bootstrap::database());
    $cartService = new CartService($repo);
} catch (RuntimeException) {
    $dbUnavailable = true;
    http_response_code(503);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? null;
    if (!Security::verifyCsrfToken(is_string($submittedCsrf) ? $submittedCsrf : null)) {
        http_response_code(403);
        require dirname(__DIR__) . '/templates/header.php';
        ?>
        <section class="section">
            <div class="container detail-wrapper">
                <div class="alert alert-error" role="alert">
                    Security verification failed for your cart request. Please refresh the page and try again.
                </div>
                <a href="cart.php" class="btn btn-primary btn-sm">Return to Cart</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/templates/footer.php';
        exit;
    }

    if ($cartService === null) {
        Security::flash('error', 'Unable to update your cart because the database is currently unavailable.');
        header('Location: cart.php', true, 303);
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $redirectTarget = Security::sanitizeInternalRedirect($_POST['redirect_to'] ?? null, 'cart.php');
    $menuItemId = filter_var($_POST['menu_item_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);

    switch ($action) {
        case 'add':
            if ($menuItemId === false || $quantity === false) {
                $result = ['ok' => false, 'message' => 'Please provide a valid dish and quantity.'];
            } else {
                $result = $cartService->addItem((int) $menuItemId, (int) $quantity);
            }
            Security::flash($result['ok'] ? 'success' : 'error', $result['message']);
            break;

        case 'update':
            if ($menuItemId === false || $quantity === false) {
                $result = ['ok' => false, 'message' => 'Please provide a valid quantity.'];
            } else {
                $result = $cartService->updateItem((int) $menuItemId, (int) $quantity);
            }
            Security::flash($result['ok'] ? 'success' : 'error', $result['message']);
            break;

        case 'remove':
            if ($menuItemId === false) {
                $result = ['ok' => false, 'message' => 'Invalid cart item selected for removal.'];
            } else {
                $result = $cartService->removeItem((int) $menuItemId);
            }
            Security::flash($result['ok'] ? 'success' : 'error', $result['message']);
            break;

        case 'clear':
            $cartService->clear();
            Security::flash('info', 'Your Fresh Bite cart has been cleared.');
            break;

        default:
            Security::flash('error', 'Unsupported cart action requested.');
            break;
    }

    header('Location: ' . $redirectTarget, true, 303);
    exit;
}

if ($cartService !== null) {
    $summary = $cartService->getSummary();
    if ($summary['has_unavailable']) {
        foreach ($summary['unavailable_ids'] as $missingId) {
            $cartService->removeItem($missingId);
        }
        Security::flash('warning', 'One or more previously selected dishes are no longer available and were removed from your cart.');
    }
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();
$cartItemCount = $summary['item_count'];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <h1>Your Fresh Bite Cart</h1>
            <p class="section-subtitle">Review quantities before completing your order</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Your cart is temporarily unavailable because the database cannot be reached.
            </div>
        <?php elseif ($summary['items'] === []): ?>
            <div class="empty-state">
                <h2>Your cart is empty</h2>
                <p class="section-subtitle">Browse Fresh Bite dishes and add your favorites to get started.</p>
                <a href="menu.php" class="btn btn-primary btn-sm">Browse Menu</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div>
                    <div class="cart-table-wrapper">
                        <table class="cart-table">
                            <thead>
                                <tr>
                                    <th scope="col">Dish</th>
                                    <th scope="col">Unit Price</th>
                                    <th scope="col">Quantity</th>
                                    <th scope="col">Subtotal</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($summary['items'] as $item): ?>
                                    <tr>
                                        <td>
                                            <a class="cart-item-link" href="item-details.php?id=<?= e((string) $item['id']) ?>">
                                                <?= e($item['name']) ?>
                                            </a>
                                            <div><span class="category-badge"><?= e($item['category_name']) ?></span></div>
                                        </td>
                                        <td><?= e($item['unit_price_formatted']) ?></td>
                                        <td>
                                            <form class="inline-qty-form" method="post" action="cart.php">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="update">
                                                <input type="hidden" name="menu_item_id" value="<?= e((string) $item['id']) ?>">
                                                <label class="sr-only" for="qty-<?= e((string) $item['id']) ?>">
                                                    Quantity for <?= e($item['name']) ?>
                                                </label>
                                                <input
                                                    class="qty-input"
                                                    id="qty-<?= e((string) $item['id']) ?>"
                                                    name="quantity"
                                                    type="number"
                                                    min="1"
                                                    max="<?= e((string) CartService::MAX_ITEM_QUANTITY) ?>"
                                                    value="<?= e((string) $item['quantity']) ?>"
                                                    required
                                                >
                                                <button type="submit" class="btn btn-secondary btn-sm">Update</button>
                                            </form>
                                        </td>
                                        <td class="price"><?= e($item['line_total_formatted']) ?></td>
                                        <td>
                                            <form method="post" action="cart.php">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="remove">
                                                <input type="hidden" name="menu_item_id" value="<?= e((string) $item['id']) ?>">
                                                <button type="submit" class="btn btn-ghost btn-sm">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="cart-actions-bar">
                        <a href="menu.php" class="btn btn-secondary btn-sm">&larr; Continue Browsing</a>
                        <form method="post" action="cart.php" data-confirm="Clear all items from your Fresh Bite cart?">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="clear">
                            <button type="submit" class="btn btn-ghost btn-sm">Clear Cart</button>
                        </form>
                    </div>
                </div>

                <aside class="summary-card" aria-label="Cart summary">
                    <h2>Order Summary</h2>
                    <div class="summary-list">
                        <div class="summary-row">
                            <span>Items (<?= e((string) $summary['item_count']) ?>)</span>
                            <span><?= e($summary['total_formatted']) ?></span>
                        </div>
                        <div class="summary-row summary-total">
                            <span>Total</span>
                            <span class="price"><?= e($summary['total_formatted']) ?></span>
                        </div>
                    </div>
                    <a href="checkout.php" class="btn btn-primary">Proceed to Checkout</a>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
