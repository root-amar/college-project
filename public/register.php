<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\CustomerService;
use FoodHub\CustomerValidator;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$rawRedirect = $_POST['redirect'] ?? $_GET['redirect'] ?? null;
$redirectTarget = Security::sanitizeInternalRedirect(is_string($rawRedirect) ? $rawRedirect : null, 'account.php');
if (in_array(strtok($redirectTarget, '?'), ['login.php', 'register.php'], true)) {
    $redirectTarget = 'account.php';
}

if (Security::authenticatedCustomerId() !== null) {
    header('Location: ' . $redirectTarget, true, 303);
    exit;
}

$pageTitle = 'Register | Fresh Bite';
$activePage = 'register';

$formData = [
    'name' => '',
    'email' => '',
    'phone' => '',
];
$errors = [];
$generalError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? null;
    if (!Security::verifyCsrfToken(is_string($submittedCsrf) ? $submittedCsrf : null)) {
        http_response_code(403);
        require dirname(__DIR__) . '/templates/header.php';
        ?>
        <section class="section">
            <div class="container auth-wrapper">
                <div class="alert alert-error" role="alert">
                    Security verification failed for your registration request. Please refresh and try again.
                </div>
                <a href="register.php" class="btn btn-primary btn-sm">Return to Register</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/templates/footer.php';
        exit;
    }

    $validation = CustomerValidator::validateRegistration($_POST);
    $formData = [
        'name' => $validation['data']['name'],
        'email' => $validation['data']['email'],
        'phone' => $validation['data']['phone'],
    ];

    if (!$validation['valid']) {
        http_response_code(422);
        $errors = $validation['errors'];
        $generalError = 'Please fix the highlighted registration details.';
    } else {
        try {
            $service = new CustomerService(Bootstrap::database());
            $result = $service->register(
                $validation['data']['name'],
                $validation['data']['email'],
                $validation['data']['phone'],
                $validation['data']['password']
            );

            if (!$result['ok'] || !isset($result['customer'])) {
                http_response_code(409);
                $errors['email'] = $result['message'];
                $generalError = $result['message'];
            } else {
                $customer = $result['customer'];
                Security::loginCustomer($customer['id'], $customer['name'], $customer['email']);
                Security::flash('success', 'Your Fresh Bite account has been created.');
                header('Location: ' . $redirectTarget, true, 303);
                exit;
            }
        } catch (RuntimeException) {
            http_response_code(503);
            $generalError = 'Registration is temporarily unavailable because the database cannot be reached.';
        }
    }
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();
$loginUrl = 'login.php' . ($redirectTarget !== 'account.php' ? '?redirect=' . urlencode($redirectTarget) : '');

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container auth-wrapper">
        <div class="section-header">
            <h1>Create a Fresh Bite Account</h1>
            <p class="section-subtitle">Register to complete checkout and view your order history</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($generalError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($generalError) ?></div>
        <?php endif; ?>

        <form class="form-card" method="post" action="register.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="redirect" value="<?= e($redirectTarget) ?>">

            <div class="form-group">
                <label class="form-label" for="reg-name">Full Name</label>
                <input
                    class="form-control"
                    id="reg-name"
                    name="name"
                    type="text"
                    autocomplete="name"
                    value="<?= e($formData['name']) ?>"
                    placeholder="Alex Rivera"
                    maxlength="120"
                    <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="err-reg-name"' : '' ?>
                    required
                >
                <?php if (isset($errors['name'])): ?>
                    <span id="err-reg-name" class="field-error"><?= e($errors['name']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="reg-email">Email Address</label>
                <input
                    class="form-control"
                    id="reg-email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    value="<?= e($formData['email']) ?>"
                    placeholder="alex@example.com"
                    maxlength="190"
                    <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="err-reg-email"' : '' ?>
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <span id="err-reg-email" class="field-error"><?= e($errors['email']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="reg-phone">Phone Number</label>
                <input
                    class="form-control"
                    id="reg-phone"
                    name="phone"
                    type="tel"
                    autocomplete="tel"
                    value="<?= e($formData['phone']) ?>"
                    placeholder="+1 555 010 9988"
                    maxlength="30"
                    <?= isset($errors['phone']) ? 'aria-invalid="true" aria-describedby="err-reg-phone"' : '' ?>
                    required
                >
                <?php if (isset($errors['phone'])): ?>
                    <span id="err-reg-phone" class="field-error"><?= e($errors['phone']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="reg-password">Password</label>
                <input
                    class="form-control"
                    id="reg-password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    minlength="<?= e((string) CustomerValidator::MIN_PASSWORD_LENGTH) ?>"
                    maxlength="<?= e((string) CustomerValidator::MAX_PASSWORD_BYTES) ?>"
                    <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="err-reg-password"' : '' ?>
                    required
                >
                <span class="field-help">At least <?= e((string) CustomerValidator::MIN_PASSWORD_LENGTH) ?> characters.</span>
                <?php if (isset($errors['password'])): ?>
                    <span id="err-reg-password" class="field-error"><?= e($errors['password']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="reg-password-confirm">Confirm Password</label>
                <input
                    class="form-control"
                    id="reg-password-confirm"
                    name="password_confirm"
                    type="password"
                    autocomplete="new-password"
                    <?= isset($errors['password_confirm']) ? 'aria-invalid="true" aria-describedby="err-reg-password-confirm"' : '' ?>
                    required
                >
                <?php if (isset($errors['password_confirm'])): ?>
                    <span id="err-reg-password-confirm" class="field-error"><?= e($errors['password_confirm']) ?></span>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">Create Account</button>

            <p class="auth-switch">
                Already have a Fresh Bite account? <a href="<?= e($loginUrl) ?>">Sign in</a>
            </p>
        </form>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
