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

$pageTitle = 'Login | Fresh Bite';
$activePage = 'login';

$emailValue = '';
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
                    Security verification failed for your sign-in request. Please refresh and try again.
                </div>
                <a href="login.php" class="btn btn-primary btn-sm">Return to Login</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/templates/footer.php';
        exit;
    }

    $validation = CustomerValidator::validateLogin($_POST);
    $emailValue = $validation['data']['email'];

    if (!$validation['valid']) {
        http_response_code(422);
        $errors = $validation['errors'];
        $generalError = 'Please enter a valid email address and password.';
    } else {
        try {
            $service = new CustomerService(Bootstrap::database());
            $customer = $service->authenticate($validation['data']['email'], $validation['data']['password']);

            if ($customer === null) {
                http_response_code(401);
                $generalError = 'Invalid email or password.';
            } else {
                Security::loginCustomer($customer['id'], $customer['name'], $customer['email']);
                Security::flash('success', 'Welcome back to Fresh Bite, ' . $customer['name'] . '!');
                header('Location: ' . $redirectTarget, true, 303);
                exit;
            }
        } catch (RuntimeException) {
            http_response_code(503);
            $generalError = 'Sign-in is temporarily unavailable because the database cannot be reached.';
        }
    }
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();
$registerUrl = 'register.php' . ($redirectTarget !== 'account.php' ? '?redirect=' . urlencode($redirectTarget) : '');

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container auth-wrapper">
        <div class="section-header">
            <h1>Customer Login</h1>
            <p class="section-subtitle">Sign in to your Fresh Bite account</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($generalError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($generalError) ?></div>
        <?php endif; ?>

        <form class="form-card" method="post" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="redirect" value="<?= e($redirectTarget) ?>">

            <div class="form-group">
                <label class="form-label" for="login-email">Email Address</label>
                <input
                    class="form-control"
                    id="login-email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    value="<?= e($emailValue) ?>"
                    placeholder="alex@example.com"
                    maxlength="190"
                    <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="err-login-email"' : '' ?>
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <span id="err-login-email" class="field-error"><?= e($errors['email']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="login-password">Password</label>
                <input
                    class="form-control"
                    id="login-password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="err-login-password"' : '' ?>
                    required
                >
                <?php if (isset($errors['password'])): ?>
                    <span id="err-login-password" class="field-error"><?= e($errors['password']) ?></span>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">Sign In</button>

            <p class="auth-switch">
                New to Fresh Bite? <a href="<?= e($registerUrl) ?>">Create an account</a>
            </p>
        </form>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
