<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\CartService;
use FoodHub\Env;
use FoodHub\MenuRepository;
use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CartServiceIntegrationTest extends TestCase
{
    private ?mysqli $conn = null;
    private ?MenuRepository $repo = null;
    private ?CartService $cart = null;

    protected function setUp(): void
    {
        $_SESSION = [];

        try {
            $this->conn = Bootstrap::database();
            $this->repo = new MenuRepository($this->conn);
            $this->cart = new CartService($this->repo);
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
            $this->conn->close();
        }
    }

    public function testAddUpdateRemoveAndServerSidePriceCalculation(): void
    {
        \assert($this->repo instanceof MenuRepository && $this->cart instanceof CartService);

        $items = $this->repo->getMenuItems();
        $this->assertGreaterThanOrEqual(2, count($items));

        $first = $items[0];
        $second = $items[1];

        $add1 = $this->cart->addItem($first['id'], 2);
        $this->assertTrue($add1['ok']);

        $add2 = $this->cart->addItem($second['id'], 1);
        $this->assertTrue($add2['ok']);

        $summary = $this->cart->getSummary();
        $this->assertSame(3, $summary['item_count']);

        $expectedCents = (MenuRepository::toCents($first['price']) * 2) + MenuRepository::toCents($second['price']);
        $this->assertSame($expectedCents, $summary['total_cents']);

        $upd = $this->cart->updateItem($first['id'], 3);
        $this->assertTrue($upd['ok']);
        $updatedSummary = $this->cart->getSummary();
        $expectedUpdatedCents = (MenuRepository::toCents($first['price']) * 3) + MenuRepository::toCents($second['price']);
        $this->assertSame($expectedUpdatedCents, $updatedSummary['total_cents']);

        $rem = $this->cart->removeItem($second['id']);
        $this->assertTrue($rem['ok']);
        $afterRemove = $this->cart->getSummary();
        $this->assertCount(1, $afterRemove['items']);
        $this->assertSame(3, $afterRemove['item_count']);

        $this->cart->clear();
        $empty = $this->cart->getSummary();
        $this->assertSame([], $empty['items']);
        $this->assertSame(0, $empty['total_cents']);
        $this->assertSame('$0.00', $empty['total_formatted']);
    }

    public function testRejectsInvalidIdsNegativesZeroAndOverMaxQuantities(): void
    {
        \assert($this->repo instanceof MenuRepository && $this->cart instanceof CartService);

        $items = $this->repo->getMenuItems();
        $validId = $items[0]['id'];

        $this->assertFalse($this->cart->addItem(0, 1)['ok']);
        $this->assertFalse($this->cart->addItem(-3, 1)['ok']);
        $this->assertFalse($this->cart->addItem(999999, 1)['ok']);

        $this->assertFalse($this->cart->addItem($validId, 0)['ok']);
        $this->assertFalse($this->cart->addItem($validId, -2)['ok']);
        $this->assertFalse($this->cart->addItem($validId, CartService::MAX_ITEM_QUANTITY + 1)['ok']);

        $this->assertTrue($this->cart->addItem($validId, 15)['ok']);
        $this->assertFalse($this->cart->addItem($validId, 6)['ok']);

        $this->assertFalse($this->cart->updateItem($validId, 0)['ok']);
        $this->assertFalse($this->cart->updateItem($validId, -1)['ok']);
        $this->assertFalse($this->cart->updateItem($validId, CartService::MAX_ITEM_QUANTITY + 1)['ok']);
        $this->assertFalse($this->cart->removeItem(999999)['ok']);

        $this->assertSame([$validId => 15], $this->cart->getRawItems());
    }
}
