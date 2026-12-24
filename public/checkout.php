<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\CartService;
use FoodHub\CheckoutValidator;
use FoodHub\CustomerService;
use FoodHub\DuplicateOrderException;
use FoodHub\MenuRepository;
use FoodHub\OrderService;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? null;
    if (!Security::verifyCsrfToken(is_string($submittedCsrf) ? $submittedCsrf : null)) {
        http_response_code(403);
        $pageTitle = 'Checkout | Fresh Bite';
        $activePage = 'checkout';
        require dirname(__DIR__) . '/templates/header.php';
        ?>
        <section class="section">
            <div class="container detail-wrapper">
                <div class="alert alert-error" role="alert">
                    Security verification failed for your checkout request. Please return to checkout and try again.
                </div>
                <a href="checkout.php" class="btn btn-primary btn-sm">Return to Checkout</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/templates/footer.php';
        exit;
    }
}

$customerId = Security::authenticatedCustomerId();
if ($customerId === null) {
    Security::flash('info', 'Please sign in or register to proceed with Fresh Bite checkout. Your cart has been saved.');
    header('Location: login.php?redirect=checkout.php', true, 303);
    exit;
}

$pageTitle = 'Checkout | Fresh Bite';
$activePage = 'checkout';

$conn = null;
$cartService = null;
$orderService = null;
$dbUnavailable = false;

$summary = [
    'items' => [],
    'unavailable_ids' => [],
    'has_unavailable' => false,
    'item_count' => 0,
    'total_cents' => 0,
    'total_formatted' => '$0.00',
];

$formData = [
    'customer_name' => '',
    'customer_email' => '',
    'phone' => '',
    'delivery_address' => '',
    'payment_method' => 'cash_on_delivery',
];
$errors = [];
$generalError = null;

try {
    $conn = Bootstrap::database();
    $menuRepo = new MenuRepository($conn);
    $cartService = new CartService($menuRepo);
    $orderService = new OrderService($conn, $menuRepo);
    $customerService = new CustomerService($conn);

    $customerRecord = $customerService->getById($customerId);
    if ($customerRecord === null) {
        Security::logoutCustomer();
        Security::startSecureSession();
        Security::flash('warning', 'Your account session is no longer valid. Please sign in again.');
        header('Location: login.php?redirect=checkout.php', true, 303);
        exit;
    }

    $formData['customer_name'] = $customerRecord['name'];
    $formData['customer_email'] = $customerRecord['email'];
    $formData['phone'] = $customerRecord['phone'];

    $summary = $cartService->getSummary();
} catch (RuntimeException) {
    $dbUnavailable = true;
    http_response_code(503);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedNonce = $_POST['checkout_nonce'] ?? null;
    $validation = CheckoutValidator::validate($_POST);
    $formData = $validation['data'];
    if ($formData['payment_method'] === '') {
        $formData['payment_method'] = 'cash_on_delivery';
    }

    if ($dbUnavailable || $cartService === null || $orderService === null) {
        $generalError = 'Checkout is temporarily unavailable because the database cannot be reached.';
    } elseif (!Security::verifyCheckoutNonce(is_string($submittedNonce) ? $submittedNonce : null)) {
        http_response_code(409);
        $generalError = 'This checkout form has already been submitted or expired. Please review your order details and submit again.';
        Security::consumeCheckoutNonce();
    } elseif ($summary['items'] === []) {
        http_response_code(400);
        $generalError = 'Your cart is empty. Add at least one dish before placing an order.';
    } elseif ($summary['has_unavailable']) {
        http_response_code(409);
        $generalError = 'One or more dishes in your cart are no longer available. Please review your cart first.';
    } elseif (!$validation['valid']) {
        http_response_code(422);
        $errors = $validation['errors'];
        $generalError = 'Please correct the highlighted fields below.';
    } else {
        $idempotencyKey = hash('sha256', session_id() . '|' . (string) $submittedNonce);

        try {
            $created = $orderService->createOrder(
                $validation['data'],
                $cartService->getRawItems(),
                $idempotencyKey,
                null,
                $customerId
            );

            Security::consumeCheckoutNonce();
            $cartService->clear();
            Security::authorizeOrderConfirmation($created['order_reference'], $created['confirmation_token']);

            header('Location: order-confirmation.php?ref=' . urlencode($created['order_reference']), true, 303);
            exit;
        } catch (DuplicateOrderException) {
            http_response_code(409);
            Security::consumeCheckoutNonce();
            $generalError = 'This checkout submission was already processed. Please verify your cart before ordering again.';
        } catch (Throwable $e) {
            error_log('[Fresh Bite Checkout Error] ' . $e->getMessage());
            http_response_code(500);
            $generalError = 'We could not complete your order right now. Your cart was preserved—please try again.';
        }
    }
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();
$checkoutNonce = Security::checkoutNonce();
$cartItemCount = $summary['item_count'];

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container checkout-wrapper">
        <div class="section-header">
            <h1>Fresh Bite Checkout</h1>
            <p class="section-subtitle">Confirm delivery details and select your payment option</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($dbUnavailable): ?>
            <div class="alert alert-error" role="alert">
                Checkout is temporarily unavailable because the database cannot be reached.
            </div>
        <?php elseif ($summary['items'] === []): ?>
            <?php if ($generalError !== null): ?>
                <div class="alert alert-error" role="alert"><?= e($generalError) ?></div>
            <?php endif; ?>
            <div class="empty-state">
                <h2>Your cart is empty</h2>
                <p class="section-subtitle">Add dishes from the Fresh Bite menu before checking out.</p>
                <a href="menu.php" class="btn btn-primary btn-sm">Browse Menu</a>
            </div>
        <?php else: ?>
            <?php if ($generalError !== null): ?>
                <div class="alert alert-error" role="alert"><?= e($generalError) ?></div>
            <?php endif; ?>

            <div class="checkout-layout">
                <form class="form-card" method="post" action="checkout.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="checkout_nonce" value="<?= e($checkoutNonce) ?>">

                    <div class="form-group">
                        <label class="form-label" for="customer-name">Full Name</label>
                        <input
                            class="form-control"
                            id="customer-name"
                            name="customer_name"
                            type="text"
                            autocomplete="name"
                            value="<?= e($formData['customer_name']) ?>"
                            placeholder="Alex Rivera"
                            maxlength="120"
                            <?= isset($errors['customer_name']) ? 'aria-invalid="true" aria-describedby="err-customer-name"' : '' ?>
                            required
                        >
                        <?php if (isset($errors['customer_name'])): ?>
                            <span id="err-customer-name" class="field-error"><?= e($errors['customer_name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="customer-email">Email Address</label>
                        <input
                            class="form-control"
                            id="customer-email"
                            name="customer_email"
                            type="email"
                            autocomplete="email"
                            value="<?= e($formData['customer_email']) ?>"
                            placeholder="alex@example.com"
                            maxlength="190"
                            <?= isset($errors['customer_email']) ? 'aria-invalid="true" aria-describedby="err-customer-email"' : '' ?>
                            required
                        >
                        <?php if (isset($errors['customer_email'])): ?>
                            <span id="err-customer-email" class="field-error"><?= e($errors['customer_email']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contact-phone">Phone Number</label>
                        <input
                            class="form-control"
                            id="contact-phone"
                            name="phone"
                            type="tel"
                            autocomplete="tel"
                            value="<?= e($formData['phone']) ?>"
                            placeholder="+1 555 010 9988"
                            maxlength="30"
                            <?= isset($errors['phone']) ? 'aria-invalid="true" aria-describedby="err-phone"' : '' ?>
                            required
                        >
                        <?php if (isset($errors['phone'])): ?>
                            <span id="err-phone" class="field-error"><?= e($errors['phone']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="delivery-address">Delivery Address</label>
                        <textarea
                            class="form-control"
                            id="delivery-address"
                            name="delivery_address"
                            rows="3"
                            autocomplete="street-address"
                            placeholder="123 Main St, Apartment 4B"
                            maxlength="500"
                            <?= isset($errors['delivery_address']) ? 'aria-invalid="true" aria-describedby="err-delivery-address"' : '' ?>
                            required
                        ><?= e($formData['delivery_address']) ?></textarea>
                        <?php if (isset($errors['delivery_address'])): ?>
                            <span id="err-delivery-address" class="field-error"><?= e($errors['delivery_address']) ?></span>
                        <?php endif; ?>
                    </div>

                    <fieldset class="form-group form-fieldset">
                        <legend class="form-label">Payment Method</legend>
                        <div class="radio-group">
                            <label class="radio-option" for="pay-cod">
                                <input
                                    id="pay-cod"
                                    type="radio"
                                    name="payment_method"
                                    value="cash_on_delivery"
                                    <?= $formData['payment_method'] === 'cash_on_delivery' ? 'checked' : '' ?>
                                >
                                <span>
                                    <span class="radio-option-title">Cash on Delivery</span>
                                    <span class="radio-option-desc">Pay in cash when your Fresh Bite order arrives.</span>
                                </span>
                            </label>
                            <label class="radio-option" for="pay-demo">
                                <input
                                    id="pay-demo"
                                    type="radio"
                                    name="payment_method"
                                    value="simulated_demo"
                                    <?= $formData['payment_method'] === 'simulated_demo' ? 'checked' : '' ?>
                                >
                                <span>
                                    <span class="radio-option-title">Simulated Demo Payment</span>
                                    <span class="radio-option-desc">Simulation only — no card details are collected and no real financial transaction occurs.</span>
                                </span>
                            </label>
                        </div>
                        <?php if (isset($errors['payment_method'])): ?>
                            <span class="field-error"><?= e($errors['payment_method']) ?></span>
                        <?php endif; ?>
                    </fieldset>

                    <div class="menu-card-actions">
                        <button class="btn btn-primary" type="submit">
                            Place Order &mdash; <?= e($summary['total_formatted']) ?>
                        </button>
                        <a href="cart.php" class="btn btn-secondary">Edit Cart</a>
                    </div>
                </form>

                <aside class="summary-card" aria-label="Order summary">
                    <h2>Order Summary</h2>
                    <div class="summary-list">
                        <?php foreach ($summary['items'] as $item): ?>
                            <div class="summary-row">
                                <span><?= e((string) $item['quantity']) ?> &times; <?= e($item['name']) ?></span>
                                <span><?= e($item['line_total_formatted']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <div class="summary-row summary-total">
                            <span>Total</span>
                            <span class="price"><?= e($summary['total_formatted']) ?></span>
                        </div>
                    </div>
                    <p class="field-help">Prices are verified against the Fresh Bite menu database when your order is placed.</p>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
