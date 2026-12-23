<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\DuplicateOrderException;
use FoodHub\Env;
use FoodHub\MenuRepository;
use FoodHub\OrderService;
use InvalidArgumentException;
use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OrderServiceIntegrationTest extends TestCase
{
    private ?mysqli $conn = null;
    private ?MenuRepository $repo = null;
    private ?OrderService $orderService = null;

    /** @var list<int> */
    private array $createdOrderIds = [];

    protected function setUp(): void
    {
        try {
            $this->conn = Bootstrap::database();
            $this->repo = new MenuRepository($this->conn);
            $this->orderService = new OrderService($this->conn, $this->repo);
        } catch (RuntimeException $e) {
            if (Env::bool('RUN_DB_TESTS', false)) {
                $this->fail('Expected MySQL test database connection when RUN_DB_TESTS=1: ' . $e->getMessage());
            }
            $this->markTestSkipped('MySQL test database is unavailable locally.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->conn instanceof mysqli) {
            foreach ($this->createdOrderIds as $orderId) {
                $stmt = $this->conn->prepare('DELETE FROM orders WHERE id = ?');
                $stmt->bind_param('i', $orderId);
                $stmt->execute();
                $stmt->close();
            }
            $this->conn->close();
        }
    }

    public function testCreatesTransactionalOrderWithAuthoritativePricingAndTokenProtection(): void
    {
        \assert($this->repo instanceof MenuRepository && $this->orderService instanceof OrderService);

        $items = $this->repo->getMenuItems();
        $first = $items[0];
        $second = $items[1];

        $cart = [
            $first['id'] => 2,
            $second['id'] => 3,
        ];

        $expectedCents = (MenuRepository::toCents($first['price']) * 2)
            + (MenuRepository::toCents($second['price']) * 3);
        $expectedTotal = number_format($expectedCents / 100, 2, '.', '');

        $idemKey = hash('sha256', 'order-test-' . bin2hex(random_bytes(8)));
        $created = $this->orderService->createOrder([
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'phone' => '555-123-4567',
            'delivery_address' => '742 Evergreen Terrace',
            'payment_method' => 'simulated_demo',
        ], $cart, $idemKey);

        $this->createdOrderIds[] = $created['order_id'];

        $this->assertStringStartsWith('FB-', $created['order_reference']);
        $this->assertSame($expectedTotal, $created['total_amount']);
        $this->assertCount(2, $created['items']);

        $authorized = $this->orderService->getAuthorizedOrder(
            $created['order_reference'],
            $created['confirmation_token_hash']
        );
        $this->assertNotNull($authorized);
        $this->assertSame($expectedTotal, $authorized['total_amount']);
        $this->assertCount(2, $authorized['items']);
        $this->assertSame($first['name'], $authorized['items'][0]['item_name_snapshot']);

        // Unauthorized token hashes and nonexistent references must return null
        $this->assertNull($this->orderService->getAuthorizedOrder($created['order_reference'], str_repeat('0', 64)));
        $this->assertNull($this->orderService->getAuthorizedOrder('FB-DOES-NOT-EXIST', $created['confirmation_token_hash']));

        // Duplicate idempotency key must be rejected cleanly
        $this->expectException(DuplicateOrderException::class);
        $this->orderService->createOrder([
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'phone' => '555-123-4567',
            'delivery_address' => '742 Evergreen Terrace',
            'payment_method' => 'simulated_demo',
        ], $cart, $idemKey);
    }

    public function testRollsBackTransactionCompletelyWhenOrderFailsBeforeCommit(): void
    {
        \assert($this->conn instanceof mysqli && $this->repo instanceof MenuRepository && $this->orderService instanceof OrderService);

        $beforeOrders = $this->countRows('orders');
        $beforeItems = $this->countRows('order_items');

        $items = $this->repo->getMenuItems();
        $first = $items[0];
        $idemKey = hash('sha256', 'rollback-test-' . bin2hex(random_bytes(8)));

        try {
            $this->orderService->createOrder([
                'customer_name' => 'Rollback User',
                'customer_email' => 'rollback@example.com',
                'phone' => '555-987-6543',
                'delivery_address' => '99 Rollback Lane',
                'payment_method' => 'cash_on_delivery',
            ], [$first['id'] => 1], $idemKey, static function (): void {
                throw new RuntimeException('Simulated persistence failure before commit.');
            });
            $this->fail('Expected RuntimeException during simulated failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated persistence failure before commit.', $e->getMessage());
        }

        $this->assertSame($beforeOrders, $this->countRows('orders'));
        $this->assertSame($beforeItems, $this->countRows('order_items'));
    }

    public function testRejectsEmptyOrInvalidCartOrders(): void
    {
        \assert($this->orderService instanceof OrderService);

        $this->expectException(InvalidArgumentException::class);
        $this->orderService->createOrder([
            'customer_name' => 'Empty Cart',
            'customer_email' => 'empty@example.com',
            'phone' => '555-111-2222',
            'delivery_address' => '100 Empty Street',
            'payment_method' => 'cash_on_delivery',
        ], [], 'empty-cart-key');
    }

    private function countRows(string $table): int
    {
        \assert($this->conn instanceof mysqli);
        $allowed = ['orders', 'order_items'];
        \assert(in_array($table, $allowed, true));

        $res = $this->conn->query('SELECT COUNT(*) AS cnt FROM `' . $table . '`');
        $row = $res->fetch_assoc();
        return (int) ($row['cnt'] ?? 0);
    }
}
