<?php
declare(strict_types=1);

namespace FoodHub\Tests\Unit;

use FoodHub\CheckoutValidator;
use PHPUnit\Framework\TestCase;

final class CheckoutValidatorTest extends TestCase
{
    public function testAcceptsValidCashAndSimulatedDemoMethods(): void
    {
        $cod = CheckoutValidator::validate([
            'customer_name' => '  Alex Rivera  ',
            'customer_email' => 'alex@example.com',
            'phone' => '+1 (555) 010-9988',
            'delivery_address' => '123 Main St, Apt 4B',
            'payment_method' => 'cash_on_delivery',
        ]);

        $this->assertTrue($cod['valid']);
        $this->assertSame([], $cod['errors']);
        $this->assertSame('Alex Rivera', $cod['data']['customer_name']);

        $sim = CheckoutValidator::validate([
            'customer_name' => 'Priya Nair',
            'customer_email' => 'priya@example.org',
            'phone' => '555-019-2834',
            'delivery_address' => '42 Oak Avenue, Suite 2',
            'payment_method' => 'simulated_demo',
        ]);

        $this->assertTrue($sim['valid']);
        $this->assertSame('simulated_demo', $sim['data']['payment_method']);
    }

    public function testRejectsInvalidFieldsAndUnsupportedPaymentMethods(): void
    {
        $result = CheckoutValidator::validate([
            'customer_name' => 'A',
            'customer_email' => 'not-an-email',
            'phone' => '123',
            'delivery_address' => 'Hi',
            'payment_method' => 'credit_card',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('customer_name', $result['errors']);
        $this->assertArrayHasKey('customer_email', $result['errors']);
        $this->assertArrayHasKey('phone', $result['errors']);
        $this->assertArrayHasKey('delivery_address', $result['errors']);
        $this->assertArrayHasKey('payment_method', $result['errors']);
    }
}
