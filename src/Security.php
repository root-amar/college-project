<?php
declare(strict_types=1);

namespace FoodHub;

/**
 * Security primitives for HTML escaping, CSRF tokens, session hardening,
 * customer authentication state, single-use checkout nonces, and confirmation authorization.
 */
final class Security
{
    private const CSRF_SESSION_KEY = '_foodhub_csrf_token';
    private const CHECKOUT_NONCE_KEY = '_foodhub_checkout_nonce';
    private const FLASH_SESSION_KEY = '_foodhub_flashes';
    private const AUTHORIZED_ORDERS_KEY = '_foodhub_authorized_orders';
    private const CUSTOMER_ID_KEY = '_foodhub_customer_id';
    private const CUSTOMER_NAME_KEY = '_foodhub_customer_name';
    private const CUSTOMER_EMAIL_KEY = '_foodhub_customer_email';

    private const ALLOWED_INTERNAL_PAGES = [
        'index.php',
        'menu.php',
        'item-details.php',
        'cart.php',
        'checkout.php',
        'login.php',
        'register.php',
        'account.php',
        'orders.php',
        'order-details.php',
    ];

    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function applySecurityHeaders(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self'; "
            . "style-src 'self' https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com; "
            . "img-src 'self' data:; "
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "frame-ancestors 'none'"
        );
    }

    public static function startSecureSession(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function regenerateSession(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function csrfToken(): string
    {
        self::ensureSessionBucket();

        $existing = $_SESSION[self::CSRF_SESSION_KEY] ?? null;
        if (is_string($existing) && strlen($existing) === 64) {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::CSRF_SESSION_KEY] = $token;
        return $token;
    }

    public static function rotateCsrfToken(): string
    {
        self::ensureSessionBucket();
        unset($_SESSION[self::CSRF_SESSION_KEY]);
        return self::csrfToken();
    }

    public static function verifyCsrfToken(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        $expected = $_SESSION[self::CSRF_SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submittedToken);
    }

    public static function loginCustomer(int $customerId, string $name, string $email): void
    {
        self::ensureSessionBucket();
        self::regenerateSession();

        $_SESSION[self::CUSTOMER_ID_KEY] = $customerId;
        $_SESSION[self::CUSTOMER_NAME_KEY] = $name;
        $_SESSION[self::CUSTOMER_EMAIL_KEY] = $email;

        self::rotateCsrfToken();
        self::consumeCheckoutNonce();
    }

    public static function updateAuthenticatedCustomerName(string $name): void
    {
        self::ensureSessionBucket();
        if (self::authenticatedCustomerId() !== null) {
            $_SESSION[self::CUSTOMER_NAME_KEY] = $name;
        }
    }

    public static function authenticatedCustomerId(): ?int
    {
        if (!isset($_SESSION[self::CUSTOMER_ID_KEY])) {
            return null;
        }

        $id = (int) $_SESSION[self::CUSTOMER_ID_KEY];
        return $id > 0 ? $id : null;
    }

    /**
     * @return array{id:int,name:string,email:string}|null
     */
    public static function authenticatedCustomer(): ?array
    {
        $id = self::authenticatedCustomerId();
        if ($id === null) {
            return null;
        }

        return [
            'id' => $id,
            'name' => (string) ($_SESSION[self::CUSTOMER_NAME_KEY] ?? ''),
            'email' => (string) ($_SESSION[self::CUSTOMER_EMAIL_KEY] ?? ''),
        ];
    }

    public static function logoutCustomer(): void
    {
        $_SESSION = [];

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => true,
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
            session_destroy();
        }
    }

    public static function checkoutNonce(): string
    {
        self::ensureSessionBucket();

        $existing = $_SESSION[self::CHECKOUT_NONCE_KEY] ?? null;
        if (is_string($existing) && strlen($existing) === 64) {
            return $existing;
        }

        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::CHECKOUT_NONCE_KEY] = $nonce;
        return $nonce;
    }

    public static function verifyCheckoutNonce(?string $submittedNonce): bool
    {
        if (!is_string($submittedNonce) || $submittedNonce === '') {
            return false;
        }

        $expected = $_SESSION[self::CHECKOUT_NONCE_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submittedNonce);
    }

    public static function consumeCheckoutNonce(): void
    {
        self::ensureSessionBucket();
        unset($_SESSION[self::CHECKOUT_NONCE_KEY]);
    }

    public static function authorizeOrderConfirmation(string $orderReference, string $rawToken): void
    {
        self::ensureSessionBucket();

        if (!isset($_SESSION[self::AUTHORIZED_ORDERS_KEY]) || !is_array($_SESSION[self::AUTHORIZED_ORDERS_KEY])) {
            $_SESSION[self::AUTHORIZED_ORDERS_KEY] = [];
        }

        $_SESSION[self::AUTHORIZED_ORDERS_KEY][$orderReference] = hash('sha256', $rawToken);
    }

    public static function getAuthorizedOrderTokenHash(string $orderReference): ?string
    {
        if ($orderReference === '' || !isset($_SESSION[self::AUTHORIZED_ORDERS_KEY]) || !is_array($_SESSION[self::AUTHORIZED_ORDERS_KEY])) {
            return null;
        }

        $hash = $_SESSION[self::AUTHORIZED_ORDERS_KEY][$orderReference] ?? null;
        return is_string($hash) && strlen($hash) === 64 ? $hash : null;
    }

    public static function flash(string $type, string $message): void
    {
        self::ensureSessionBucket();

        if (!in_array($type, ['success', 'error', 'warning', 'info'], true)) {
            $type = 'info';
        }

        if (!isset($_SESSION[self::FLASH_SESSION_KEY]) || !is_array($_SESSION[self::FLASH_SESSION_KEY])) {
            $_SESSION[self::FLASH_SESSION_KEY] = [];
        }

        $_SESSION[self::FLASH_SESSION_KEY][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * @return list<array{type:string,message:string}>
     */
    public static function consumeFlashes(): array
    {
        if (!isset($_SESSION[self::FLASH_SESSION_KEY]) || !is_array($_SESSION[self::FLASH_SESSION_KEY])) {
            return [];
        }

        $flashes = $_SESSION[self::FLASH_SESSION_KEY];
        unset($_SESSION[self::FLASH_SESSION_KEY]);

        $clean = [];
        foreach ($flashes as $entry) {
            if (is_array($entry) && isset($entry['type'], $entry['message'])) {
                $clean[] = [
                    'type' => (string) $entry['type'],
                    'message' => (string) $entry['message'],
                ];
            }
        }

        return $clean;
    }

    public static function sanitizeInternalRedirect(?string $target, string $fallback = 'cart.php'): string
    {
        if (!is_string($target)) {
            return $fallback;
        }

        $trimmed = trim($target);
        if (
            $trimmed === ''
            || str_contains($trimmed, "\r")
            || str_contains($trimmed, "\n")
            || str_contains($trimmed, '\\')
            || str_starts_with($trimmed, '//')
        ) {
            return $fallback;
        }

        $parsed = parse_url($trimmed);
        if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user']) || isset($parsed['pass'])) {
            return $fallback;
        }

        $path = ltrim((string) ($parsed['path'] ?? ''), '/');
        if (!in_array($path, self::ALLOWED_INTERNAL_PAGES, true)) {
            return $fallback;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
        return $path . $query;
    }

    private static function ensureSessionBucket(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
            self::startSecureSession();
        }

        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
    }
}
