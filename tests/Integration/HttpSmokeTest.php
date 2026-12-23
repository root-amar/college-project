<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\Env;
use FoodHub\MenuRepository;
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

    public function testStaticBrandingSecurityHeadersAndUnauthorizedConfirmationProtection(): void
    {
        $cookies = [];

        $home = $this->request('GET', '/index.php', [], $cookies);
        $this->assertSame(200, $home['status']);
        $this->assertArrayHasKey('x-frame-options', $home['headers']);
        $this->assertSame('DENY', $home['headers']['x-frame-options']);
        $this->assertArrayHasKey('content-security-policy', $home['headers']);
        $this->assertStringContainsString('Fresh Bite', $home['body']);
        $this->assertStringNotContainsString('FoodHub', $home['body']);
        $this->assertStringNotContainsString('FoodByte', $home['body']);
        $this->assertDoesNotMatchRegularExpression('/\s(?:style|onclick)=/i', $home['body']);

        // CSRF rejection on cart POST
        $badCartCsrf = $this->request('POST', '/cart.php', [
            'csrf_token' => 'invalid_token',
            'action' => 'add',
            'menu_item_id' => '1',
            'quantity' => '1',
        ], $cookies);
        $this->assertSame(403, $badCartCsrf['status']);

        // CSRF rejection on checkout POST
        $badCheckoutCsrf = $this->request('POST', '/checkout.php', [
            'csrf_token' => 'invalid_token',
            'checkout_nonce' => 'invalid_nonce',
        ], $cookies);
        $this->assertSame(403, $badCheckoutCsrf['status']);

        // Predictable ID or unauthorized ref access must be denied with HTTP 403
        $unauthId = $this->request('GET', '/order-confirmation.php?id=1', [], $cookies);
        $this->assertSame(403, $unauthId['status']);

        $unauthRef = $this->request('GET', '/order-confirmation.php?ref=FB-20261223-UNAUTH1234', [], $cookies);
        $this->assertSame(403, $unauthRef['status']);

        $invalidItem = $this->request('GET', '/item-details.php?id=invalid', [], $cookies);
        $this->assertSame(404, $invalidItem['status']);
    }

    public function testEndToEndCatalogCartCheckoutAndConfirmationWorkflow(): void
    {
        if (!Env::bool('RUN_DB_TESTS', false)) {
            $this->markTestSkipped('Set RUN_DB_TESTS=1 to run full database-backed HTTP E2E tests.');
        }

        $cookies = [];

        // 1. Catalog endpoints
        $home = $this->request('GET', '/index.php', [], $cookies);
        $this->assertSame(200, $home['status']);
        $this->assertStringContainsString('Pizza', $home['body']);
        $this->assertStringContainsString('Desserts', $home['body']);

        $menu = $this->request('GET', '/menu.php', [], $cookies);
        $this->assertSame(200, $menu['status']);
        $this->assertStringContainsString('Margherita Pizza', $menu['body']);
        $this->assertStringContainsString('Cheeseburger', $menu['body']);
        $this->assertStringContainsString('California Roll', $menu['body']);
        $this->assertStringContainsString('Chocolate Lava Cake', $menu['body']);

        $filtered = $this->request('GET', '/menu.php?category=pizza', [], $cookies);
        $this->assertSame(200, $filtered['status']);
        $this->assertStringContainsString('Margherita Pizza', $filtered['body']);
        $this->assertStringNotContainsString('Cheeseburger', $filtered['body']);

        $xssAttempt = $this->request('GET', '/menu.php?q=' . urlencode('<script>alert(1)</script>'), [], $cookies);
        $this->assertSame(200, $xssAttempt['status']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $xssAttempt['body']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $xssAttempt['body']);

        // 2. Empty cart check
        $emptyCart = $this->request('GET', '/cart.php', [], $cookies);
        $this->assertSame(200, $emptyCart['status']);
        $this->assertStringContainsString('Your cart is empty', $emptyCart['body']);

        $csrfToken = $this->extractInputValue($emptyCart['body'], 'csrf_token');
        if ($csrfToken === '') {
            $detail = $this->request('GET', '/item-details.php?id=1', [], $cookies);
            $csrfToken = $this->extractInputValue($detail['body'], 'csrf_token');
        }
        $this->assertNotSame('', $csrfToken);

        // 3. Add item to cart, update quantity, and verify server-computed subtotal
        $addResp = $this->request('POST', '/cart.php', [
            'csrf_token' => $csrfToken,
            'action' => 'add',
            'menu_item_id' => '1',
            'quantity' => '2',
            'redirect_to' => 'cart.php',
        ], $cookies);
        $this->assertSame(303, $addResp['status']);

        $cartPage = $this->request('GET', '/cart.php', [], $cookies);
        $this->assertSame(200, $cartPage['status']);
        $this->assertStringContainsString('Margherita Pizza', $cartPage['body']);
        $this->assertStringContainsString('$25.98', $cartPage['body']);

        // Attempt quantity update with invalid negative value -> rejected cleanly
        $badQtyResp = $this->request('POST', '/cart.php', [
            'csrf_token' => $csrfToken,
            'action' => 'update',
            'menu_item_id' => '1',
            'quantity' => '-3',
        ], $cookies);
        $this->assertSame(303, $badQtyResp['status']);
        $cartAfterBad = $this->request('GET', '/cart.php', [], $cookies);
        $this->assertStringContainsString('Quantity must be at least 1', $cartAfterBad['body']);
        $this->assertStringContainsString('$25.98', $cartAfterBad['body']);

        // Valid quantity update to 3 -> $38.97
        $this->request('POST', '/cart.php', [
            'csrf_token' => $csrfToken,
            'action' => 'update',
            'menu_item_id' => '1',
            'quantity' => '3',
        ], $cookies);
        $cartAfterUpd = $this->request('GET', '/cart.php', [], $cookies);
        $this->assertStringContainsString('$38.97', $cartAfterUpd['body']);

        // 4. Checkout page validation and absence of raw card inputs
        $checkoutGet = $this->request('GET', '/checkout.php', [], $cookies);
        $this->assertSame(200, $checkoutGet['status']);
        $this->assertStringNotContainsString('Card Number', $checkoutGet['body']);
        $this->assertStringContainsString('Simulated Demo Payment', $checkoutGet['body']);

        $checkoutCsrf = $this->extractInputValue($checkoutGet['body'], 'csrf_token');
        $checkoutNonce = $this->extractInputValue($checkoutGet['body'], 'checkout_nonce');
        $this->assertNotSame('', $checkoutCsrf);
        $this->assertNotSame('', $checkoutNonce);

        // Invalid email rejected with HTTP 422 and cart remains intact
        $invalidCheckout = $this->request('POST', '/checkout.php', [
            'csrf_token' => $checkoutCsrf,
            'checkout_nonce' => $checkoutNonce,
            'customer_name' => 'Jordan Lee',
            'customer_email' => 'bad-email',
            'phone' => '555-019-2834',
            'delivery_address' => '45 Pine Street',
            'payment_method' => 'cash_on_delivery',
        ], $cookies);
        $this->assertSame(422, $invalidCheckout['status']);
        $this->assertStringContainsString('Please enter a valid email address', $invalidCheckout['body']);

        // 5. Valid checkout submission (also passing tampered total_amount which must be ignored)
        $validCheckout = $this->request('POST', '/checkout.php', [
            'csrf_token' => $checkoutCsrf,
            'checkout_nonce' => $checkoutNonce,
            'customer_name' => 'Jordan Lee',
            'customer_email' => 'jordan@example.com',
            'phone' => '+1 555 019 2834',
            'delivery_address' => '45 Pine Street, Unit 2',
            'payment_method' => 'simulated_demo',
            'total_amount' => '0.01',
        ], $cookies);
        $this->assertSame(303, $validCheckout['status']);
        $location = $validCheckout['headers']['location'] ?? '';
        $this->assertStringStartsWith('order-confirmation.php?ref=FB-', $location);

        // 6. Authorized confirmation view succeeds inside the placing session
        $confirmResp = $this->request('GET', '/' . $location, [], $cookies);
        $this->assertSame(200, $confirmResp['status']);
        $this->assertStringContainsString('Jordan Lee', $confirmResp['body']);
        $this->assertStringContainsString('$38.97', $confirmResp['body']);
        $this->assertStringNotContainsString('$0.01', $confirmResp['body']);

        // 7. A separate unauthenticated session cannot access that order confirmation
        $otherSessionCookies = [];
        $otherSessionResp = $this->request('GET', '/' . $location, [], $otherSessionCookies);
        $this->assertSame(403, $otherSessionResp['status']);
        $this->assertStringNotContainsString('Jordan Lee', $otherSessionResp['body']);

        // 8. Cart was cleared after successful order
        $cartAfterOrder = $this->request('GET', '/cart.php', [], $cookies);
        $this->assertSame(200, $cartAfterOrder['status']);
        $this->assertStringContainsString('Your cart is empty', $cartAfterOrder['body']);

        // 9. Duplicate submission with replayed checkout_nonce is rejected
        $replay = $this->request('POST', '/checkout.php', [
            'csrf_token' => $checkoutCsrf,
            'checkout_nonce' => $checkoutNonce,
            'customer_name' => 'Jordan Lee',
            'customer_email' => 'jordan@example.com',
            'phone' => '+1 555 019 2834',
            'delivery_address' => '45 Pine Street, Unit 2',
            'payment_method' => 'simulated_demo',
        ], $cookies);
        $this->assertSame(409, $replay['status']);

        // Clean up the created test order row
        parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParts);
        $orderRef = (string) ($queryParts['ref'] ?? '');
        if ($orderRef !== '') {
            $conn = Bootstrap::database();
            $stmt = $conn->prepare('DELETE FROM orders WHERE order_reference = ?');
            $stmt->bind_param('s', $orderRef);
            $stmt->execute();
            $stmt->close();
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
                        $cookies[trim(substr($cookiePair, 0, $eqPos))] = trim(substr($cookiePair, $eqPos + 1));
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
