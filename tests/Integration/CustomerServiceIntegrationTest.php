<?php
declare(strict_types=1);

namespace FoodHub\Tests\Integration;

use FoodHub\Bootstrap;
use FoodHub\CustomerService;
use FoodHub\Env;
use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CustomerServiceIntegrationTest extends TestCase
{
    private ?mysqli $conn = null;
    private ?CustomerService $service = null;

    /** @var list<int> */
    private array $createdCustomerIds = [];

    protected function setUp(): void
    {
        try {
            $this->conn = Bootstrap::database();
            $this->service = new CustomerService($this->conn);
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
            foreach ($this->createdCustomerIds as $customerId) {
                $stmt = $this->conn->prepare('DELETE FROM customers WHERE id = ?');
                $stmt->bind_param('i', $customerId);
                $stmt->execute();
                $stmt->close();
            }
            $this->conn->close();
        }
    }

    public function testRegistersAuthenticatesHandlesDuplicatesAndProtectsHashes(): void
    {
        \assert($this->conn instanceof mysqli && $this->service instanceof CustomerService);

        $email = 'customer_' . bin2hex(random_bytes(5)) . '@example.com';
        $reg = $this->service->register('Alex Rivera', $email, '+1 555 010 9988', 'InitialPass123!');

        $this->assertTrue($reg['ok']);
        $this->assertArrayHasKey('customer', $reg);
        $customerId = $reg['customer']['id'];
        $this->createdCustomerIds[] = $customerId;
        $this->assertArrayNotHasKey('password_hash', $reg['customer']);

        // Verify password is stored hashed, never plaintext
        $stmt = $this->conn->prepare('SELECT password_hash FROM customers WHERE id = ?');
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $this->assertIsArray($row);
        $this->assertNotSame('InitialPass123!', $row['password_hash']);
        $this->assertTrue(password_verify('InitialPass123!', (string) $row['password_hash']));

        // Duplicate email (case-insensitive) must be rejected cleanly
        $dup = $this->service->register('Duplicate User', strtoupper($email), '555-999-0000', 'AnotherPass123!');
        $this->assertFalse($dup['ok']);
        $this->assertStringContainsString('already exists', $dup['message']);

        // Authenticate valid and invalid credentials
        $authOk = $this->service->authenticate(strtoupper($email), 'InitialPass123!');
        $this->assertNotNull($authOk);
        $this->assertSame($customerId, $authOk['id']);
        $this->assertArrayNotHasKey('password_hash', $authOk);

        $this->assertNull($this->service->authenticate($email, 'WrongPass999!'));
        $this->assertNull($this->service->authenticate('unknown_' . $email, 'InitialPass123!'));

        // Profile fetch never exposes password_hash and updates persist cleanly
        $profile = $this->service->getById($customerId);
        $this->assertNotNull($profile);
        $this->assertArrayNotHasKey('password_hash', $profile);
        $this->assertSame('Alex Rivera', $profile['name']);

        $upd = $this->service->updateProfile($customerId, 'Alex Updated', '555-222-3333');
        $this->assertTrue($upd['ok']);
        $reloaded = $this->service->getById($customerId);
        $this->assertSame('Alex Updated', $reloaded['name'] ?? null);
        $this->assertSame('555-222-3333', $reloaded['phone'] ?? null);

        // Password change requires valid current password
        $badPwd = $this->service->changePassword($customerId, 'WrongCurrent1!', 'NewSecretPass1!');
        $this->assertFalse($badPwd['ok']);

        $goodPwd = $this->service->changePassword($customerId, 'InitialPass123!', 'NewSecretPass1!');
        $this->assertTrue($goodPwd['ok']);
        $this->assertNull($this->service->authenticate($email, 'InitialPass123!'));
        $this->assertNotNull($this->service->authenticate($email, 'NewSecretPass1!'));
    }
}
