<?php
declare(strict_types=1);

namespace FoodHub\Tests\Unit;

use FoodHub\Database;
use FoodHub\MenuRepository;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MenuRepositoryUnitTest extends TestCase
{
    public function testFormatsPriceWithTwoDecimals(): void
    {
        $this->assertSame('$12.99', MenuRepository::formatPrice('12.99'));
        $this->assertSame('$8.00', MenuRepository::formatPrice(8));
        $this->assertSame('$7.90', MenuRepository::formatPrice(7.9));
    }

    public function testDatabaseConnectionFailureDoesNotLeakCredentialsOrHost(): void
    {
        try {
            Database::connect([
                'host' => '127.0.0.1',
                'port' => 65500,
                'name' => 'secret_db_name',
                'user' => 'secret_user_name',
                'pass' => 'secret_pass_value',
            ]);
            $this->fail('Expected RuntimeException when connecting to closed port.');
        } catch (RuntimeException $e) {
            $this->assertSame('Database service is currently unavailable.', $e->getMessage());
            $this->assertStringNotContainsString('secret_db_name', $e->getMessage());
            $this->assertStringNotContainsString('secret_user_name', $e->getMessage());
            $this->assertStringNotContainsString('secret_pass_value', $e->getMessage());
        }
    }
}
