<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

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

    public function testStaticAndFallbackEndpointsReturnSafeResponsesAndHeaders(): void
    {
        $home = $this->request('/index.php');
        $this->assertSame(200, $home['status']);
        $this->assertArrayHasKey('x-frame-options', $home['headers']);
        $this->assertSame('DENY', $home['headers']['x-frame-options']);
        $this->assertArrayHasKey('content-security-policy', $home['headers']);
        $this->assertStringContainsString('FoodHub', $home['body']);
        $this->assertDoesNotMatchRegularExpression('/\s(?:style|onclick)=/i', $home['body']);

        $checkout = $this->request('/checkout.php');
        $this->assertSame(200, $checkout['status']);
        $this->assertStringContainsString('name="csrf_token"', $checkout['body']);
        $this->assertStringContainsString('Cash on Delivery', $checkout['body']);
        $this->assertStringNotContainsString('placeholder="Card Number"', $checkout['body']);

        $invalidItem = $this->request('/item-details.php?id=invalid');
        $this->assertSame(404, $invalidItem['status']);
    }

    public function testDatabaseBackedCatalogEndpointsWhenDatabaseIsEnabled(): void
    {
        if (!Env::bool('RUN_DB_TESTS', false)) {
            $this->markTestSkipped('Set RUN_DB_TESTS=1 to run full database-backed HTTP smoke tests.');
        }

        $home = $this->request('/index.php');
        $this->assertSame(200, $home['status']);
        $this->assertStringContainsString('Pizza', $home['body']);
        $this->assertStringContainsString('Desserts', $home['body']);

        $menu = $this->request('/menu.php');
        $this->assertSame(200, $menu['status']);
        $this->assertStringContainsString('Margherita Pizza', $menu['body']);
        $this->assertStringContainsString('Cheeseburger', $menu['body']);
        $this->assertStringContainsString('California Roll', $menu['body']);
        $this->assertStringContainsString('Chocolate Lava Cake', $menu['body']);

        $filtered = $this->request('/menu.php?category=pizza');
        $this->assertSame(200, $filtered['status']);
        $this->assertStringContainsString('Margherita Pizza', $filtered['body']);
        $this->assertStringNotContainsString('Cheeseburger', $filtered['body']);

        $xssAttempt = $this->request('/menu.php?q=' . urlencode('<script>alert(1)</script>'));
        $this->assertSame(200, $xssAttempt['status']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $xssAttempt['body']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $xssAttempt['body']);

        $detail = $this->request('/item-details.php?id=1');
        $this->assertSame(200, $detail['status']);
        $this->assertStringContainsString('Margherita Pizza', $detail['body']);

        $missing = $this->request('/item-details.php?id=999999');
        $this->assertSame(404, $missing['status']);
    }

    /**
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function request(string $path): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);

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
                $headers[$name] = trim(substr($line, $pos + 1));
            }
        }

        return [
            'status' => $status,
            'headers' => $headers,
            'body' => $body === false ? '' : $body,
        ];
    }
}
