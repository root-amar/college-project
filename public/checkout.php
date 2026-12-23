<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$pageTitle = 'Checkout | Fresh Bite';
$activePage = 'checkout';
$csrfToken = Security::csrfToken();

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container checkout-wrapper">
        <div class="section-header">
            <h1>Checkout</h1>
            <p class="section-subtitle">Delivery details and safe payment selection</p>
        </div>

        <form class="form-card" method="post" action="checkout.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="alert alert-info">
                Cart persistence and order submission are scheduled for Phase 2. Raw payment card numbers are intentionally not collected on self-hosted forms.
            </div>

            <div class="form-group">
                <label class="form-label" for="customer-name">Full Name</label>
                <input class="form-control" id="customer-name" name="customer_name" type="text" autocomplete="name" placeholder="Alex Rivera" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="delivery-address">Delivery Address</label>
                <input class="form-control" id="delivery-address" name="delivery_address" type="text" autocomplete="street-address" placeholder="123 Main St, Apartment 4B" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="contact-phone">Phone Number</label>
                <input class="form-control" id="contact-phone" name="phone" type="tel" autocomplete="tel" placeholder="+1 555 010 9988" required>
            </div>

            <fieldset class="form-group form-fieldset">
                <legend class="form-label">Payment Method</legend>
                <div class="radio-group">
                    <label class="radio-option" for="pay-cod">
                        <input id="pay-cod" type="radio" name="payment_method" value="cash_on_delivery" checked>
                        <span>Cash on Delivery</span>
                    </label>
                    <label class="radio-option" for="pay-demo">
                        <input id="pay-demo" type="radio" name="payment_method" value="demo_card_placeholder">
                        <span>Simulated Demo Payment (Phase 2)</span>
                    </label>
                </div>
            </fieldset>

            <div>
                <button class="btn btn-disabled" type="button" disabled aria-disabled="true">Place Order (Enabled in Phase 2)</button>
            </div>
        </form>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
