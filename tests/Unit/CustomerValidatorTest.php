<?php
declare(strict_types=1);

namespace FoodHub\Tests\Unit;

use FoodHub\CustomerValidator;
use PHPUnit\Framework\TestCase;

final class CustomerValidatorTest extends TestCase
{
    public function testValidatesRegistrationLoginProfileAndPasswordChange(): void
    {
        $reg = CustomerValidator::validateRegistration([
            'name' => '  Maya Patel ',
            'email' => '  MAYA@Example.COM ',
            'phone' => '+1 (555) 234-5678',
            'password' => 'StrongPass123!',
            'password_confirm' => 'StrongPass123!',
        ]);
        $this->assertTrue($reg['valid']);
        $this->assertSame('Maya Patel', $reg['data']['name']);
        $this->assertSame('maya@example.com', $reg['data']['email']);

        $login = CustomerValidator::validateLogin([
            'email' => ' MAYA@example.com ',
            'password' => 'StrongPass123!',
        ]);
        $this->assertTrue($login['valid']);
        $this->assertSame('maya@example.com', $login['data']['email']);

        $profile = CustomerValidator::validateProfileUpdate([
            'name' => 'Maya P.',
            'phone' => '555-345-6789',
        ]);
        $this->assertTrue($profile['valid']);

        $pwdChange = CustomerValidator::validatePasswordChange([
            'current_password' => 'StrongPass123!',
            'new_password' => 'NewerPass456!',
            'confirm_password' => 'NewerPass456!',
        ]);
        $this->assertTrue($pwdChange['valid']);
    }

    public function testRejectsInvalidRegistrationAndMismatchedPasswords(): void
    {
        $reg = CustomerValidator::validateRegistration([
            'name' => 'A',
            'email' => 'bad-email',
            'phone' => '123',
            'password' => 'short',
            'password_confirm' => 'different',
        ]);
        $this->assertFalse($reg['valid']);
        $this->assertArrayHasKey('name', $reg['errors']);
        $this->assertArrayHasKey('email', $reg['errors']);
        $this->assertArrayHasKey('phone', $reg['errors']);
        $this->assertArrayHasKey('password', $reg['errors']);
        $this->assertArrayHasKey('password_confirm', $reg['errors']);

        $tooLong = CustomerValidator::validateRegistration([
            'name' => 'Alex Rivera',
            'email' => 'alex@example.com',
            'phone' => '555-123-4567',
            'password' => str_repeat('a', 73),
            'password_confirm' => str_repeat('a', 73),
        ]);
        $this->assertFalse($tooLong['valid']);
        $this->assertArrayHasKey('password', $tooLong['errors']);

        $pwdChange = CustomerValidator::validatePasswordChange([
            'current_password' => '',
            'new_password' => '123',
            'confirm_password' => '456',
        ]);
        $this->assertFalse($pwdChange['valid']);
        $this->assertArrayHasKey('current_password', $pwdChange['errors']);
        $this->assertArrayHasKey('new_password', $pwdChange['errors']);
        $this->assertArrayHasKey('confirm_password', $pwdChange['errors']);
    }
}
