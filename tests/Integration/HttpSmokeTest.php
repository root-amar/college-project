<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\Env;
use PHPUnit\Framework\TestCase;

final class HttpSmokeTest extends TestCase
{
    /** @var resource|null */
    private static $serverProcess = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            self::fail("Unable to allocate local port: $errstr");
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $parts = explode(':', (string) $name);
        self::$port = (int) end($parts);

        $docRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $options = DIRECTORY_SEPARATOR === '\\' ? ['bypass_shell' => true] : [];

        self::$serverProcess = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', $docRoot],
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
            null,
            $options
        );

        if (!is_resource(self::$serverProcess)) {
            self::fail('Failed to start built-in PHP test server.');
        }

        $ready = false;
        for ($i = 0; $i < 30; $i++) {
            $conn = @fsockopen('127.0.0.1', self::$port, $eNo, $eStr, 0.2);
            if ($conn !== false) {
                fclose($conn);
                $ready = true;
                break;
            }
            usleep(100_000);
        }

        if (!$ready) {
            self::fail('Built-in PHP server did not become ready in time.');
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
            self::$serverProcess = null;
        }
    }

    public function testStaticBrandingSecurityHeadersAndAuthGuards(): void
    {
        $cookies = [];

        $home = $this->request('GET', '/index.php', [], $cookies);
        $this->assertSame(200, $home['status']);
        $this->assertArrayHasKey('x-frame-options', $home['headers']);
        $this->assertSame('DENY', $home['headers']['x-frame-options']);
        $this->assertArrayHasKey('content-security-policy', $home['headers']);
        $this->assertStringContainsString('Fresh Bite', $home['body']);
        $this->assertStringContainsString('Login', $home['body']);
        $this->assertStringContainsString('Register', $home['body']);
        $this->assertStringNotContainsString('FoodHub', $home['body']);
        $this->assertStringNotContainsString('FoodByte', $home['body']);
        $this->assertDoesNotMatchRegularExpression('/\s(?:style|onclick)=/i', $home['body']);

        // Protected pages redirect unauthenticated guests to login.php
        foreach ([
            '/checkout.php' => 'login.php?redirect=checkout.php',
            '/account.php' => 'login.php?redirect=account.php',
            '/orders.php' => 'login.php?redirect=orders.php',
            '/order-details.php?ref=FB-123' => 'login.php?redirect=orders.php',
        ] as $path => $expectedLocation) {
            $resp = $this->request('GET', $path, [], $cookies);
            $this->assertSame(303, $resp['status']);
            $this->assertSame($expectedLocation, $resp['headers']['location'] ?? '');
        }

        // Login and registration pages load with CSRF tokens
        $loginPage = $this->request('GET', '/login.php', [], $cookies);
        $this->assertSame(200, $loginPage['status']);
        $this->assertStringContainsString('name="csrf_token"', $loginPage['body']);

        $regPage = $this->request('GET', '/register.php', [], $cookies);
        $this->assertSame(200, $regPage['status']);
        $this->assertStringContainsString('name="csrf_token"', $regPage['body']);

        // CSRF rejections across POST routes
        $this->assertSame(403, $this->request('POST', '/cart.php', ['csrf_token' => 'bad', 'action' => 'clear'], $cookies)['status']);
        $this->assertSame(403, $this->request('POST', '/login.php', ['csrf_token' => 'bad'], $cookies)['status']);
        $this->assertSame(403, $this->request('POST', '/register.php', ['csrf_token' => 'bad'], $cookies)['status']);
        $this->assertSame(403, $this->request('POST', '/logout.php', ['csrf_token' => 'bad'], $cookies)['status']);
        $this->assertSame(403, $this->request('POST', '/checkout.php', ['csrf_token' => 'bad'], $cookies)['status']);

        // Predictable ID or unauthorized ref access must be denied with HTTP 403
        $this->assertSame(403, $this->request('GET', '/order-confirmation.php?id=1', [], $cookies)['status']);
        $this->assertSame(403, $this->request('GET', '/order-confirmation.php?ref=FB-20261223-UNAUTH1234', [], $cookies)['status']);
        $this->assertSame(404, $this->request('GET', '/item-details.php?id=invalid', [], $cookies)['status']);
    }

    public function testEndToEndGuestCartAuthenticationCheckoutOrderHistoryAndIdorProtection(): void
    {
        if (!Env::bool('RUN_DB_TESTS', false)) {
            $this->markTestSkipped('Set RUN_DB_TESTS=1 to run full database-backed HTTP E2E tests.');
        }

        $aliceCookies = [];
        $aliceEmail = 'alice_' . bin2hex(random_bytes(5)) . '@example.com';
        $bobCookies = [];
        $bobEmail = 'bob_' . bin2hex(random_bytes(5)) . '@example.com';
        $createdOrderRefs = [];

        try {
            // 1. Guest browses catalog and adds dishes to cart without logging in
            $menu = $this->request('GET', '/menu.php', [], $aliceCookies);
            $this->assertSame(200, $menu['status']);
            $this->assertStringContainsString('Margherita Pizza', $menu['body']);

            $csrfGuest = $this->extractInputValue($menu['body'], 'csrf_token');
            $this->assertNotSame('', $csrfGuest);

            $addResp = $this->request('POST', '/cart.php', [
                'csrf_token' => $csrfGuest,
                'action' => 'add',
                'menu_item_id' => '1',
                'quantity' => '2',
                'redirect_to' => 'cart.php',
            ], $aliceCookies);
            $this->assertSame(303, $addResp['status']);

            // Update quantity to 3 ($38.97)
            $this->request('POST', '/cart.php', [
                'csrf_token' => $csrfGuest,
                'action' => 'update',
                'menu_item_id' => '1',
                'quantity' => '3',
            ], $aliceCookies);

            // 2. Guest clicks Proceed to Checkout -> redirected to login.php?redirect=checkout.php
            $unauthCheckout = $this->request('GET', '/checkout.php', [], $aliceCookies);
            $this->assertSame(303, $unauthCheckout['status']);
            $this->assertSame('login.php?redirect=checkout.php', $unauthCheckout['headers']['location'] ?? '');

            // 3. Guest registers while preserving cart and rotating session ID
            $sessionBeforeAuth = $aliceCookies['PHPSESSID'] ?? '';
            $regGet = $this->request('GET', '/register.php?redirect=checkout.php', [], $aliceCookies);
            $this->assertSame(200, $regGet['status']);
            $regCsrf = $this->extractInputValue($regGet['body'], 'csrf_token');

            $regPost = $this->request('POST', '/register.php', [
                'csrf_token' => $regCsrf,
                'redirect' => 'checkout.php',
                'name' => 'Alice Customer',
                'email' => $aliceEmail,
                'phone' => '+1 555 019 2834',
                'password' => 'AliceSecure123!',
                'password_confirm' => 'AliceSecure123!',
            ], $aliceCookies);
            $this->assertSame(303, $regPost['status']);
            $this->assertSame('checkout.php', $regPost['headers']['location'] ?? '');

            $sessionAfterReg = $aliceCookies['PHPSESSID'] ?? '';
            $this->assertNotSame('', $sessionAfterReg);
            $this->assertNotSame($sessionBeforeAuth, $sessionAfterReg);

            // 4. Checkout loads with preserved guest cart ($38.97) and prefilled profile
            $checkoutGet = $this->request('GET', '/checkout.php', [], $aliceCookies);
            $this->assertSame(200, $checkoutGet['status']);
            $this->assertStringContainsString('$38.97', $checkoutGet['body']);
            $this->assertStringContainsString('Alice Customer', $checkoutGet['body']);
            $this->assertStringNotContainsString('Card Number', $checkoutGet['body']);

            $checkoutCsrf = $this->extractInputValue($checkoutGet['body'], 'csrf_token');
            $checkoutNonce = $this->extractInputValue($checkoutGet['body'], 'checkout_nonce');

            $orderPost = $this->request('POST', '/checkout.php', [
                'csrf_token' => $checkoutCsrf,
                'checkout_nonce' => $checkoutNonce,
                'customer_name' => 'Alice Customer',
                'customer_email' => $aliceEmail,
                'phone' => '+1 555 019 2834',
                'delivery_address' => '45 Pine Street, Unit 2',
                'payment_method' => 'simulated_demo',
                'total_amount' => '0.01',
            ], $aliceCookies);
            $this->assertSame(303, $orderPost['status']);
            $confirmLocation = $orderPost['headers']['location'] ?? '';
            $this->assertStringStartsWith('order-confirmation.php?ref=FB-', $confirmLocation);

            parse_str((string) parse_url($confirmLocation, PHP_URL_QUERY), $queryParts);
            $aliceOrderRef = (string) ($queryParts['ref'] ?? '');
            $this->assertNotSame('', $aliceOrderRef);
            $createdOrderRefs[] = $aliceOrderRef;

            // Confirmation and Order History succeed for Alice
            $confirmResp = $this->request('GET', '/' . $confirmLocation, [], $aliceCookies);
            $this->assertSame(200, $confirmResp['status']);
            $this->assertStringContainsString('$38.97', $confirmResp['body']);
            $this->assertStringNotContainsString('$0.01', $confirmResp['body']);

            $ordersResp = $this->request('GET', '/orders.php', [], $aliceCookies);
            $this->assertSame(200, $ordersResp['status']);
            $this->assertStringContainsString($aliceOrderRef, $ordersResp['body']);

            $orderDetailsResp = $this->request('GET', '/order-details.php?ref=' . urlencode($aliceOrderRef), [], $aliceCookies);
            $this->assertSame(200, $orderDetailsResp['status']);
            $this->assertStringContainsString('45 Pine Street, Unit 2', $orderDetailsResp['body']);

            // 5. Profile view/update and password change
            $accountGet = $this->request('GET', '/account.php', [], $aliceCookies);
            $this->assertSame(200, $accountGet['status']);
            $this->assertStringContainsString($aliceEmail, $accountGet['body']);
            $accountCsrf = $this->extractInputValue($accountGet['body'], 'csrf_token');

            $profilePost = $this->request('POST', '/account.php', [
                'csrf_token' => $accountCsrf,
                'action' => 'update_profile',
                'name' => 'Alice Updated',
                'phone' => '555-777-8888',
            ], $aliceCookies);
            $this->assertSame(303, $profilePost['status']);

            $pwdPost = $this->request('POST', '/account.php', [
                'csrf_token' => $accountCsrf,
                'action' => 'change_password',
                'current_password' => 'AliceSecure123!',
                'new_password' => 'AliceNewPass456!',
                'confirm_password' => 'AliceNewPass456!',
            ], $aliceCookies);
            $this->assertSame(303, $pwdPost['status']);

            // 6. Logout requires POST + CSRF and terminates session
            $accountAfterPwd = $this->request('GET', '/account.php', [], $aliceCookies);
            $this->assertStringContainsString('Alice Updated', $accountAfterPwd['body']);
            $logoutCsrf = $this->extractInputValue($accountAfterPwd['body'], 'csrf_token');

            $logoutPost = $this->request('POST', '/logout.php', ['csrf_token' => $logoutCsrf], $aliceCookies);
            $this->assertSame(303, $logoutPost['status']);
            $this->assertSame(303, $this->request('GET', '/account.php', [], $aliceCookies)['status']);

            // 7. Failed login returns 401 generic error; valid login with new password regenerates session ID
            $loginGet = $this->request('GET', '/login.php', [], $aliceCookies);
            $loginCsrf = $this->extractInputValue($loginGet['body'], 'csrf_token');
            $badLogin = $this->request('POST', '/login.php', [
                'csrf_token' => $loginCsrf,
                'email' => $aliceEmail,
                'password' => 'AliceSecure123!',
            ], $aliceCookies);
            $this->assertSame(401, $badLogin['status']);
            $this->assertStringContainsString('Invalid email or password.', $badLogin['body']);

            $sessionBeforeLogin = $aliceCookies['PHPSESSID'] ?? '';
            $goodLogin = $this->request('POST', '/login.php', [
                'csrf_token' => $loginCsrf,
                'redirect' => 'orders.php',
                'email' => $aliceEmail,
                'password' => 'AliceNewPass456!',
            ], $aliceCookies);
            $this->assertSame(303, $goodLogin['status']);
            $this->assertNotSame($sessionBeforeLogin, $aliceCookies['PHPSESSID'] ?? '');

            // 8. IDOR check: Separate customer Bob cannot view Alice's order details or confirmation
            $bobRegGet = $this->request('GET', '/register.php', [], $bobCookies);
            $bobCsrf = $this->extractInputValue($bobRegGet['body'], 'csrf_token');
            $this->request('POST', '/register.php', [
                'csrf_token' => $bobCsrf,
                'name' => 'Bob Customer',
                'email' => $bobEmail,
                'phone' => '555-333-4444',
                'password' => 'BobSecure123!',
                'password_confirm' => 'BobSecure123!',
            ], $bobCookies);

            $bobIdorDetails = $this->request('GET', '/order-details.php?ref=' . urlencode($aliceOrderRef), [], $bobCookies);
            $this->assertSame(403, $bobIdorDetails['status']);
            $this->assertStringNotContainsString('45 Pine Street', $bobIdorDetails['body']);

            $bobIdorConfirm = $this->request('GET', '/' . $confirmLocation, [], $bobCookies);
            $this->assertSame(403, $bobIdorConfirm['status']);
            $this->assertStringNotContainsString('45 Pine Street', $bobIdorConfirm['body']);
        } finally {
            $conn = Bootstrap::database();
            foreach ($createdOrderRefs as $ref) {
                $stmt = $conn->prepare('DELETE FROM orders WHERE order_reference = ?');
                $stmt->bind_param('s', $ref);
                $stmt->execute();
                $stmt->close();
            }
            foreach ([$aliceEmail, $bobEmail] as $email) {
                $stmt = $conn->prepare('DELETE FROM customers WHERE email = ?');
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $stmt->close();
            }
            $conn->close();
        }
    }

    private function extractInputValue(string $html, string $fieldName): string
    {
        $pattern = '/name="' . preg_quote($fieldName, '/') . '"\s+value="([^"]+)"/';
        if (preg_match($pattern, $html, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        return '';
    }

    /**
     * @param array<string,string> $postData
     * @param array<string,string> $cookies
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function request(string $method, string $path, array $postData, array &$cookies): array
    {
        $headerLines = [];
        if ($cookies !== []) {
            $pairs = [];
            foreach ($cookies as $k => $v) {
                $pairs[] = $k . '=' . $v;
            }
            $headerLines[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $httpOptions = [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ];

        if ($method === 'POST') {
            $headerLines[] = 'Content-Type: application/x-www-form-urlencoded';
            $httpOptions['content'] = http_build_query($postData);
        }

        if ($headerLines !== []) {
            $httpOptions['header'] = implode("\r\n", $headerLines);
        }

        $context = stream_context_create(['http' => $httpOptions]);
        $body = file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $context);
        $rawHeaders = $http_response_header ?? [];

        $status = 0;
        $headers = [];
        foreach ($rawHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $name = strtolower(trim(substr($line, 0, $pos)));
                $value = trim(substr($line, $pos + 1));
                $headers[$name] = $value;

                if ($name === 'set-cookie') {
                    $cookiePair = explode(';', $value, 2)[0];
                    $eqPos = strpos($cookiePair, '=');
                    if ($eqPos !== false) {
                        $cookieName = trim(substr($cookiePair, 0, $eqPos));
                        $cookieVal = trim(substr($cookiePair, $eqPos + 1));
                        if ($cookieVal === '' || str_contains(strtolower($value), 'max-age=0')) {
                            unset($cookies[$cookieName]);
                        } else {
                            $cookies[$cookieName] = $cookieVal;
                        }
                    }
                }
            }
        }

        return [
            'status' => $status,
            'headers' => $headers,
            'body' => $body === false ? '' : $body,
        ];
    }
}
