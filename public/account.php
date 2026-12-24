<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\CustomerService;
use FoodHub\CustomerValidator;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

$customerId = Security::authenticatedCustomerId();
if ($customerId === null) {
    Security::flash('info', 'Please sign in to view your Fresh Bite account.');
    header('Location: login.php?redirect=account.php', true, 303);
    exit;
}

$pageTitle = 'My Account | Fresh Bite';
$activePage = 'account';

$customerService = null;
$customer = null;
$dbUnavailable = false;

$profileErrors = [];
$passwordErrors = [];
$profileForm = ['name' => '', 'phone' => ''];

try {
    $customerService = new CustomerService(Bootstrap::database());
    $customer = $customerService->getById($customerId);

    if ($customer === null) {
        Security::logoutCustomer();
        Security::startSecureSession();
        Security::flash('warning', 'Your session has expired. Please sign in again.');
        header('Location: login.php', true, 303);
        exit;
    }

    $profileForm = [
        'name' => $customer['name'],
        'phone' => $customer['phone'],
    ];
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
                    Security verification failed for your account update. Please refresh and try again.
                </div>
                <a href="account.php" class="btn btn-primary btn-sm">Return to Account</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/templates/footer.php';
        exit;
    }

    if ($dbUnavailable || $customerService === null || $customer === null) {
        Security::flash('error', 'Account updates are temporarily unavailable because the database cannot be reached.');
        header('Location: account.php', true, 303);
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_profile') {
        $validation = CustomerValidator::validateProfileUpdate($_POST);
        $profileForm = $validation['data'];

        if (!$validation['valid']) {
            http_response_code(422);
            $profileErrors = $validation['errors'];
        } else {
            $res = $customerService->updateProfile($customerId, $validation['data']['name'], $validation['data']['phone']);
            if ($res['ok']) {
                Security::updateAuthenticatedCustomerName($validation['data']['name']);
                Security::flash('success', $res['message']);
                header('Location: account.php', true, 303);
                exit;
            }
            http_response_code(500);
            Security::flash('error', $res['message']);
        }
    } elseif ($action === 'change_password') {
        $validation = CustomerValidator::validatePasswordChange($_POST);

        if (!$validation['valid']) {
            http_response_code(422);
            $passwordErrors = $validation['errors'];
        } else {
            $res = $customerService->changePassword(
                $customerId,
                $validation['data']['current_password'],
                $validation['data']['new_password']
            );

            if ($res['ok']) {
                Security::regenerateSession();
                Security::rotateCsrfToken();
                Security::flash('success', $res['message']);
                header('Location: account.php', true, 303);
                exit;
            }

            http_response_code(422);
            $passwordErrors['current_password'] = $res['message'];
        }
    }
}

$flashes = Security::consumeFlashes();
$csrfToken = Security::csrfToken();

require dirname(__DIR__) . '/templates/header.php';
?>
<section class="section">
    <div class="container account-wrapper">
        <div class="section-header">
            <h1>Fresh Bite Account</h1>
            <p class="section-subtitle">Manage your profile details, password, and order history</p>
        </div>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($dbUnavailable || $customer === null): ?>
            <div class="alert alert-error" role="alert">
                Unable to load your Fresh Bite account details right now.
            </div>
        <?php else: ?>
            <div class="confirmation-card mb-lg">
                <div class="confirmation-header">
                    <div>
                        <h2>Account Overview</h2>
                        <p class="section-subtitle">Signed in as <?= e($customer['email']) ?></p>
                    </div>
                    <a href="orders.php" class="btn btn-secondary btn-sm">View Order History</a>
                </div>
                <dl class="detail-list">
                    <div>
                        <dt>Full Name</dt>
                        <dd><?= e($customer['name']) ?></dd>
                    </div>
                    <div>
                        <dt>Email Address</dt>
                        <dd><?= e($customer['email']) ?></dd>
                    </div>
                    <div>
                        <dt>Phone Number</dt>
                        <dd><?= e($customer['phone']) ?></dd>
                    </div>
                    <div>
                        <dt>Member Since</dt>
                        <dd><?= e($customer['created_at']) ?></dd>
                    </div>
                </dl>
            </div>

            <div class="account-grid">
                <form class="form-card" method="post" action="account.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <h2>Update Profile</h2>

                    <div class="form-group">
                        <label class="form-label" for="profile-name">Full Name</label>
                        <input
                            class="form-control"
                            id="profile-name"
                            name="name"
                            type="text"
                            autocomplete="name"
                            value="<?= e($profileForm['name']) ?>"
                            maxlength="120"
                            <?= isset($profileErrors['name']) ? 'aria-invalid="true" aria-describedby="err-profile-name"' : '' ?>
                            required
                        >
                        <?php if (isset($profileErrors['name'])): ?>
                            <span id="err-profile-name" class="field-error"><?= e($profileErrors['name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profile-phone">Phone Number</label>
                        <input
                            class="form-control"
                            id="profile-phone"
                            name="phone"
                            type="tel"
                            autocomplete="tel"
                            value="<?= e($profileForm['phone']) ?>"
                            maxlength="30"
                            <?= isset($profileErrors['phone']) ? 'aria-invalid="true" aria-describedby="err-profile-phone"' : '' ?>
                            required
                        >
                        <?php if (isset($profileErrors['phone'])): ?>
                            <span id="err-profile-phone" class="field-error"><?= e($profileErrors['phone']) ?></span>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">Save Profile</button>
                </form>

                <form class="form-card" method="post" action="account.php" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="change_password">

                    <h2>Change Password</h2>

                    <div class="form-group">
                        <label class="form-label" for="current-password">Current Password</label>
                        <input
                            class="form-control"
                            id="current-password"
                            name="current_password"
                            type="password"
                            autocomplete="current-password"
                            <?= isset($passwordErrors['current_password']) ? 'aria-invalid="true" aria-describedby="err-current-password"' : '' ?>
                            required
                        >
                        <?php if (isset($passwordErrors['current_password'])): ?>
                            <span id="err-current-password" class="field-error"><?= e($passwordErrors['current_password']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="new-password">New Password</label>
                        <input
                            class="form-control"
                            id="new-password"
                            name="new_password"
                            type="password"
                            autocomplete="new-password"
                            minlength="<?= e((string) CustomerValidator::MIN_PASSWORD_LENGTH) ?>"
                            maxlength="<?= e((string) CustomerValidator::MAX_PASSWORD_BYTES) ?>"
                            <?= isset($passwordErrors['new_password']) ? 'aria-invalid="true" aria-describedby="err-new-password"' : '' ?>
                            required
                        >
                        <span class="field-help">At least <?= e((string) CustomerValidator::MIN_PASSWORD_LENGTH) ?> characters.</span>
                        <?php if (isset($passwordErrors['new_password'])): ?>
                            <span id="err-new-password" class="field-error"><?= e($passwordErrors['new_password']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm-password">Confirm New Password</label>
                        <input
                            class="form-control"
                            id="confirm-password"
                            name="confirm_password"
                            type="password"
                            autocomplete="new-password"
                            <?= isset($passwordErrors['confirm_password']) ? 'aria-invalid="true" aria-describedby="err-confirm-password"' : '' ?>
                            required
                        >
                        <?php if (isset($passwordErrors['confirm_password'])): ?>
                            <span id="err-confirm-password" class="field-error"><?= e($passwordErrors['confirm_password']) ?></span>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-secondary btn-sm">Update Password</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/templates/footer.php'; ?>
