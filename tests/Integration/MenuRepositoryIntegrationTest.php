<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\Env;
use FoodHub\MenuRepository;
use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MenuRepositoryIntegrationTest extends TestCase
{
    private ?mysqli $conn = null;

    protected function setUp(): void
    {
        try {
            $this->conn = Bootstrap::database();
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

    public function testReadsSeededCategoriesAndItems(): void
    {
        \assert($this->conn instanceof mysqli);
        $repo = new MenuRepository($this->conn);

        $categories = $repo->getCategories();
        $slugs = array_column($categories, 'slug');
        $this->assertSame(['pizza', 'burgers', 'sushi', 'desserts'], $slugs);

        $allItems = $repo->getMenuItems();
        $this->assertCount(6, $allItems);

        $pizzaItems = $repo->getMenuItems('pizza');
        $this->assertCount(2, $pizzaItems);
        $this->assertSame('Margherita Pizza', $pizzaItems[0]['name']);

        $burgerSearch = $repo->getMenuItems(null, 'Cheeseburger');
        $this->assertCount(1, $burgerSearch);
        $this->assertSame('8.99', $burgerSearch[0]['price']);
    }

    public function testEscapesLikeWildcardsAndPreventsSqlInjection(): void
    {
        \assert($this->conn instanceof mysqli);
        $repo = new MenuRepository($this->conn);

        $this->assertSame([], $repo->getMenuItems(null, '%'));
        $this->assertSame([], $repo->getMenuItems(null, "' OR '1'='1"));
        $this->assertSame([], $repo->getMenuItems("' OR '1'='1", null));
    }

    public function testFetchesItemByIdAndReturnsNullForInvalidIds(): void
    {
        \assert($this->conn instanceof mysqli);
        $repo = new MenuRepository($this->conn);

        $items = $repo->getMenuItems(null, 'Margherita Pizza');
        $this->assertNotEmpty($items);

        $fetched = $repo->getMenuItemById($items[0]['id']);
        $this->assertNotNull($fetched);
        $this->assertSame('Margherita Pizza', $fetched['name']);

        $this->assertNull($repo->getMenuItemById(0));
        $this->assertNull($repo->getMenuItemById(-5));
        $this->assertNull($repo->getMenuItemById(999999));
    }
}
