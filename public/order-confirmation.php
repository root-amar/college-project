<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\MenuRepository;
use FoodHub\OrderService;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Order Confirmation | Fresh Bite';
$activePage = '';

$orderReference = trim((string) ($_GET['ref'] ?? ''));
$tokenHash = Security::getAuthorizedOrderTokenHash($orderReference);
$authenticatedCustomerId = Security::authenticatedCustomerId();

$order = null;
$dbUnavailable = false;
$unauthorized = false;

if ($orderReference === '' || $tokenHash === null) {
    $unauthorized = true;
    http_response_code(403);
} else {
    try {
        $conn = Bootstrap::database();
        $service = new OrderService($conn, new MenuRepository($conn));
        $order = $service->getAuthorizedOrder($orderReference, $tokenHash, $authenticatedCustomerId);
        if ($order === null) {
            $unauthorized = true;
            http_response_code(403);
        }
    } catch (RuntimeException) {
        $dbUnavailable = true;
        http_response_code(503);
    }
}

$paymentLabels = [
    'cash_on_delivery' => 'Cash on Delivery',
    'simulated_demo' => 'Simulated Demo Payment (Simulation Only — No Real Charge)',
    'demo_card_placeholder' => 'Simulated Demo Payment (Simulation Only)',
];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container confirmation-wrapper">
        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Unable to load your order confirmation right now. Please try again shortly.
            </div>
        <?php elseif ($unauthorized || $order === null): ?>
            <div class="empty-state">
                <h1>Order Confirmation Unavailable</h1>
                <p class="section-subtitle">
                    For your privacy, Fresh Bite order confirmations can only be viewed within the session that placed the order.
                </p>
                <a href="menu.php" class="btn btn-primary btn-sm">Browse Fresh Bite Menu</a>
            </div>
        <?php else: ?>
            <article class="confirmation-card">
                <div class="alert alert-success" role="status">
                    Thank you for ordering with <strong>Fresh Bite</strong>! Your order has been received.
                </div>

                <div class="confirmation-header">
                    <div>
                        <h1>Order Confirmed</h1>
                        <p class="section-subtitle">Keep your order reference for tracking</p>
                    </div>
                    <span class="confirmation-ref"><?= e($order['order_reference']) ?></span>
                </div>

                <dl class="detail-list">
                    <div>
                        <dt>Customer</dt>
                        <dd><?= e($order['customer_name']) ?></dd>
                    </div>
                    <div>
                        <dt>Email</dt>
                        <dd><?= e($order['customer_email']) ?></dd>
                    </div>
                    <div>
                        <dt>Phone</dt>
                        <dd><?= e($order['phone']) ?></dd>
                    </div>
                    <div>
                        <dt>Delivery Address</dt>
                        <dd><?= e($order['delivery_address']) ?></dd>
                    </div>
                    <div>
                        <dt>Payment Method</dt>
                        <dd><?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?></dd>
                    </div>
                    <div>
                        <dt>Order Status</dt>
                        <dd><span class="category-badge"><?= e(ucfirst(str_replace('_', ' ', $order['status']))) ?></span></dd>
                    </div>
                </dl>

                <div class="cart-table-wrapper">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th scope="col">Dish</th>
                                <th scope="col">Unit Price</th>
                                <th scope="col">Quantity</th>
                                <th scope="col">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($order['items'] as $item): ?>
                                <tr>
                                    <td><?= e($item['item_name_snapshot']) ?></td>
                                    <td><?= e(MenuRepository::formatPrice($item['unit_price'])) ?></td>
                                    <td><?= e((string) $item['quantity']) ?></td>
                                    <td class="price"><?= e(MenuRepository::formatPrice($item['line_total'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="summary-row summary-total">
                    <span>Order Total</span>
                    <span class="price"><?= e(MenuRepository::formatPrice($order['total_amount'])) ?></span>
                </div>

                <div class="menu-card-actions">
                    <a href="menu.php" class="btn btn-primary btn-sm">Order More Food</a>
                    <?php if ($authenticatedCustomerId !== null): ?>
                        <a href="orders.php" class="btn btn-secondary btn-sm">View Order History</a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
