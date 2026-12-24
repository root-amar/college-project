<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\MenuRepository;
use FoodHub\OrderService;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$customerId = Security::authenticatedCustomerId();
if ($customerId === null) {
    Security::flash('info', 'Please sign in to view your Fresh Bite order details.');
    header('Location: login.php?redirect=orders.php', true, 303);
    exit;
}

$pageTitle = 'Order Details | Fresh Bite';
$activePage = 'orders';

$orderReference = trim((string) ($_GET['ref'] ?? ''));
$order = null;
$dbUnavailable = false;
$unauthorized = false;

if ($orderReference === '' || isset($_GET['id'])) {
    $unauthorized = true;
    http_response_code(403);
} else {
    try {
        $conn = Bootstrap::database();
        $service = new OrderService($conn, new MenuRepository($conn));
        $order = $service->getCustomerOrderByReference($customerId, $orderReference);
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
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="orders.php">&larr; Back to Order History</a>
        </nav>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Unable to load order details right now. Please try again shortly.
            </div>
        <?php elseif ($unauthorized || $order === null): ?>
            <div class="empty-state">
                <h1>Order Unavailable</h1>
                <p class="section-subtitle">
                    You do not have permission to view this Fresh Bite order.
                </p>
                <a href="orders.php" class="btn btn-primary btn-sm">View Your Orders</a>
            </div>
        <?php else: ?>
            <article class="confirmation-card">
                <div class="confirmation-header">
                    <div>
                        <h1>Order Details</h1>
                        <p class="section-subtitle">Placed on <?= e($order['created_at']) ?></p>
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
            </article>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
