<?php
declare(strict_types=1);

namespace FoodHub;

use mysqli;
use mysqli_sql_exception;

/**
 * Customer registration, authentication, and profile persistence using mysqli prepared statements.
 * Never exposes password hashes in returned customer structures.
 */
final class CustomerService
{
    private const DUMMY_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(private readonly mysqli $conn)
    {
    }

    /**
     * @return array{ok:bool,message:string,customer?:array{id:int,name:string,email:string,phone:string}}
     */
    public function register(string $name, string $email, string $phone, string $password): array
    {
        $normalizedEmail = mb_strtolower(trim($email));
        $cleanName = trim($name);
        $cleanPhone = trim($phone);
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $sql = 'INSERT INTO customers (name, email, phone, password_hash) VALUES (?, ?, ?, ?)';

        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('ssss', $cleanName, $normalizedEmail, $cleanPhone, $passwordHash);
            $stmt->execute();
            $customerId = (int) $this->conn->insert_id;
            $stmt->close();

            return [
                'ok' => true,
                'message' => 'Your Fresh Bite account has been created.',
                'customer' => [
                    'id' => $customerId,
                    'name' => $cleanName,
                    'email' => $normalizedEmail,
                    'phone' => $cleanPhone,
                ],
            ];
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                return [
                    'ok' => false,
                    'message' => 'An account with this email address already exists.',
                ];
            }

            error_log('[Fresh Bite Customer Register Error] ' . $e->getMessage());
            return [
                'ok' => false,
                'message' => 'Unable to create your account right now. Please try again.',
            ];
        }
    }

    /**
     * @return array{id:int,name:string,email:string,phone:string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $normalizedEmail = mb_strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            return null;
        }

        $sql = 'SELECT id, name, email, phone, password_hash
                FROM customers
                WHERE email = ?
                LIMIT 1';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $normalizedEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!is_array($row)) {
            password_verify($password, self::DUMMY_HASH);
            return null;
        }

        $storedHash = (string) $row['password_hash'];
        if (!password_verify($password, $storedHash)) {
            return null;
        }

        $customerId = (int) $row['id'];
        if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $rehashStmt = $this->conn->prepare('UPDATE customers SET password_hash = ? WHERE id = ?');
            $rehashStmt->bind_param('si', $newHash, $customerId);
            $rehashStmt->execute();
            $rehashStmt->close();
        }

        return [
            'id' => $customerId,
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'phone' => (string) $row['phone'],
        ];
    }

    /**
     * @return array{id:int,name:string,email:string,phone:string,created_at:string}|null
     */
    public function getById(int $customerId): ?array
    {
        if ($customerId <= 0) {
            return null;
        }

        $sql = 'SELECT id, name, email, phone, created_at
                FROM customers
                WHERE id = ?
                LIMIT 1';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'phone' => (string) $row['phone'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function updateProfile(int $customerId, string $name, string $phone): array
    {
        if ($customerId <= 0) {
            return ['ok' => false, 'message' => 'Customer account not found.'];
        }

        $cleanName = trim($name);
        $cleanPhone = trim($phone);

        $stmt = $this->conn->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?');
        $stmt->bind_param('ssi', $cleanName, $cleanPhone, $customerId);
        $stmt->execute();
        $stmt->close();

        return ['ok' => true, 'message' => 'Your Fresh Bite profile has been updated.'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function changePassword(int $customerId, string $currentPassword, string $newPassword): array
    {
        if ($customerId <= 0) {
            return ['ok' => false, 'message' => 'Customer account not found.'];
        }

        $stmt = $this->conn->prepare('SELECT password_hash FROM customers WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!is_array($row) || !password_verify($currentPassword, (string) $row['password_hash'])) {
            return ['ok' => false, 'message' => 'Your current password is incorrect.'];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updStmt = $this->conn->prepare('UPDATE customers SET password_hash = ? WHERE id = ?');
        $updStmt->bind_param('si', $newHash, $customerId);
        $updStmt->execute();
        $updStmt->close();

        return ['ok' => true, 'message' => 'Your password has been updated securely.'];
    }
}
