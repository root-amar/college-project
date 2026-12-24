<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\CustomerService;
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
    private ?CustomerService $customerService = null;

    /** @var list<int> */
    private array $createdOrderIds = [];

    /** @var list<int> */
    private array $createdCustomerIds = [];

    protected function setUp(): void
    {
        try {
            $this->conn = Bootstrap::database();
            $this->repo = new MenuRepository($this->conn);
            $this->orderService = new OrderService($this->conn, $this->repo);
            $this->customerService = new CustomerService($this->conn);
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
            foreach ($this->createdCustomerIds as $customerId) {
                $stmt = $this->conn->prepare('DELETE FROM customers WHERE id = ?');
                $stmt->bind_param('i', $customerId);
                $stmt->execute();
                $stmt->close();
            }
            $this->conn->close();
        }
    }

    public function testCreatesTransactionalGuestOrderForBackwardCompatibilityAndTokenProtection(): void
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
            'customer_name' => 'Guest Customer',
            'customer_email' => 'guest@example.com',
            'phone' => '555-123-4567',
            'delivery_address' => '742 Evergreen Terrace',
            'payment_method' => 'simulated_demo',
        ], $cart, $idemKey);

        $this->createdOrderIds[] = $created['order_id'];

        $this->assertNull($created['customer_id']);
        $this->assertStringStartsWith('FB-', $created['order_reference']);
        $this->assertSame($expectedTotal, $created['total_amount']);
        $this->assertCount(2, $created['items']);

        $authorized = $this->orderService->getAuthorizedOrder(
            $created['order_reference'],
            $created['confirmation_token_hash']
        );
        $this->assertNotNull($authorized);
        $this->assertNull($authorized['customer_id']);
        $this->assertSame($expectedTotal, $authorized['total_amount']);
        $this->assertCount(2, $authorized['items']);
        $this->assertSame($first['name'], $authorized['items'][0]['item_name_snapshot']);

        // Unauthorized token hashes and nonexistent references must return null
        $this->assertNull($this->orderService->getAuthorizedOrder($created['order_reference'], str_repeat('0', 64)));
        $this->assertNull($this->orderService->getAuthorizedOrder('FB-DOES-NOT-EXIST', $created['confirmation_token_hash']));

        // Duplicate idempotency key must be rejected cleanly
        $this->expectException(DuplicateOrderException::class);
        $this->orderService->createOrder([
            'customer_name' => 'Guest Customer',
            'customer_email' => 'guest@example.com',
            'phone' => '555-123-4567',
            'delivery_address' => '742 Evergreen Terrace',
            'payment_method' => 'simulated_demo',
        ], $cart, $idemKey);
    }

    public function testAssociatesAuthenticatedCustomerOrdersAndEnforcesIdorIsolation(): void
    {
        \assert(
            $this->repo instanceof MenuRepository
            && $this->orderService instanceof OrderService
            && $this->customerService instanceof CustomerService
        );

        $c1 = $this->customerService->register('Alice One', 'alice_' . bin2hex(random_bytes(4)) . '@example.com', '555-100-1000', 'AlicePass123!');
        $c2 = $this->customerService->register('Bob Two', 'bob_' . bin2hex(random_bytes(4)) . '@example.com', '555-200-2000', 'BobPass123!');
        $this->assertTrue($c1['ok'] && $c2['ok']);

        $aliceId = $c1['customer']['id'];
        $bobId = $c2['customer']['id'];
        $this->createdCustomerIds[] = $aliceId;
        $this->createdCustomerIds[] = $bobId;

        $items = $this->repo->getMenuItems();
        $dish = $items[0];

        // Create guest order (customer_id = NULL)
        $guestOrder = $this->orderService->createOrder([
            'customer_name' => 'Legacy Guest',
            'customer_email' => 'legacy@example.com',
            'phone' => '555-000-0000',
            'delivery_address' => '1 Guest Lane',
            'payment_method' => 'cash_on_delivery',
        ], [$dish['id'] => 1], hash('sha256', 'guest-' . bin2hex(random_bytes(6))));
        $this->createdOrderIds[] = $guestOrder['order_id'];

        // Create Alice's authenticated order
        $aliceOrder = $this->orderService->createOrder([
            'customer_name' => 'Alice One',
            'customer_email' => $c1['customer']['email'],
            'phone' => '555-100-1000',
            'delivery_address' => '10 Alice Ave',
            'payment_method' => 'cash_on_delivery',
        ], [$dish['id'] => 2], hash('sha256', 'alice-' . bin2hex(random_bytes(6))), null, $aliceId);
        $this->createdOrderIds[] = $aliceOrder['order_id'];

        $this->assertSame($aliceId, $aliceOrder['customer_id']);

        // Alice sees only Alice's order; Bob sees neither Alice's order nor the guest order
        $aliceHistory = $this->orderService->getOrdersForCustomer($aliceId);
        $bobHistory = $this->orderService->getOrdersForCustomer($bobId);

        $this->assertSame([$aliceOrder['order_reference']], array_column($aliceHistory, 'order_reference'));
        $this->assertSame([], $bobHistory);

        // Alice can fetch her order by reference; Bob cannot fetch Alice's order or guest order
        $this->assertNotNull($this->orderService->getCustomerOrderByReference($aliceId, $aliceOrder['order_reference']));
        $this->assertNull($this->orderService->getCustomerOrderByReference($aliceId, $guestOrder['order_reference']));
        $this->assertNull($this->orderService->getCustomerOrderByReference($bobId, $aliceOrder['order_reference']));
        $this->assertNull($this->orderService->getCustomerOrderByReference($bobId, $guestOrder['order_reference']));

        // Even with confirmation token hash, Bob's logged-in session cannot view Alice's order confirmation
        $this->assertNull($this->orderService->getAuthorizedOrder(
            $aliceOrder['order_reference'],
            $aliceOrder['confirmation_token_hash'],
            $bobId
        ));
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
