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
    Security::flash('info', 'Please sign in to view your Fresh Bite order history.');
    header('Location: login.php?redirect=orders.php', true, 303);
    exit;
}

$pageTitle = 'Order History | Fresh Bite';
$activePage = 'orders';

$orders = [];
$dbUnavailable = false;

try {
    $conn = Bootstrap::database();
    $service = new OrderService($conn, new MenuRepository($conn));
    $orders = $service->getOrdersForCustomer($customerId);
} catch (RuntimeException) {
    $dbUnavailable = true;
    http_response_code(503);
}

$paymentLabels = [
    'cash_on_delivery' => 'Cash on Delivery',
    'simulated_demo' => 'Simulated Demo Payment',
    'demo_card_placeholder' => 'Simulated Demo Payment',
];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <h1>Your Fresh Bite Orders</h1>
            <p class="section-subtitle">Orders placed with your Fresh Bite account</p>
        </div>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Unable to load your order history right now. Please try again shortly.
            </div>
        <?php elseif ($orders === []): ?>
            <div class="empty-state">
                <h2>No orders yet</h2>
                <p class="section-subtitle">You have not placed any Fresh Bite orders with this account yet.</p>
                <a href="menu.php" class="btn btn-primary btn-sm">Browse Fresh Bite Menu</a>
            </div>
        <?php else: ?>
            <div class="cart-table-wrapper">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th scope="col">Order Reference</th>
                            <th scope="col">Date</th>
                            <th scope="col">Payment Method</th>
                            <th scope="col">Status</th>
                            <th scope="col">Total</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><span class="confirmation-ref"><?= e($order['order_reference']) ?></span></td>
                                <td><?= e($order['created_at']) ?></td>
                                <td><?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?></td>
                                <td><span class="category-badge"><?= e(ucfirst(str_replace('_', ' ', $order['status']))) ?></span></td>
                                <td class="price"><?= e(MenuRepository::formatPrice($order['total_amount'])) ?></td>
                                <td>
                                    <a
                                        href="order-details.php?ref=<?= e(urlencode($order['order_reference'])) ?>"
                                        class="btn btn-secondary btn-sm"
                                    >
                                        View Details
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
