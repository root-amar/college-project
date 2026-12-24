<?php
declare(strict_types=1);

use FoodHub\Bootstrap;
use FoodHub\Security;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::init();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php', true, 303);
    exit;
}

$submittedCsrf = $_POST['csrf_token'] ?? null;
if (!Security::verifyCsrfToken(is_string($submittedCsrf) ? $submittedCsrf : null)) {
    http_response_code(403);
    $pageTitle = 'Logout Failed | Fresh Bite';
    require dirname(__DIR__) . '/templates/header.php';
    ?>
    <section class="section">
        <div class="container detail-wrapper">
            <div class="alert alert-error" role="alert">
                Security verification failed for logout. Please try again from the navigation bar.
            </div>
            <a href="index.php" class="btn btn-primary btn-sm">Return Home</a>
        </div>
    </section>
    <?php
    require dirname(__DIR__) . '/templates/footer.php';
    exit;
}

Security::logoutCustomer();
Security::startSecureSession();
Security::flash('info', 'You have been signed out of Fresh Bite.');

header('Location: index.php', true, 303);
exit;
