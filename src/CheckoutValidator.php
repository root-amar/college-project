<?php
declare(strict_types=1);

namespace FoodHub;

/**
 * Server-side validation for Fresh Bite checkout fields.
 */
final class CheckoutValidator
{
    public const ALLOWED_PAYMENT_METHODS = [
        'cash_on_delivery',
        'simulated_demo',
    ];

    /**
     * @param array<string,mixed> $input
     * @return array{
     *   valid:bool,
     *   data:array{customer_name:string,customer_email:string,phone:string,delivery_address:string,payment_method:string},
     *   errors:array<string,string>
     * }
     */
    public static function validate(array $input): array
    {
        $customerName = trim((string) ($input['customer_name'] ?? ''));
        $customerEmail = trim((string) ($input['customer_email'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $deliveryAddress = trim((string) ($input['delivery_address'] ?? ''));
        $paymentMethod = trim((string) ($input['payment_method'] ?? ''));

        $errors = [];

        $nameLen = mb_strlen($customerName);
        if ($customerName === '') {
            $errors['customer_name'] = 'Please enter your full name.';
        } elseif ($nameLen < 2 || $nameLen > 120) {
            $errors['customer_name'] = 'Full name must be between 2 and 120 characters.';
        }

        if ($customerEmail === '') {
            $errors['customer_email'] = 'Please enter your email address.';
        } elseif (mb_strlen($customerEmail) > 190 || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors['customer_email'] = 'Please enter a valid email address.';
        }

        $digitsOnly = preg_replace('/\D/', '', $phone) ?? '';
        if ($phone === '') {
            $errors['phone'] = 'Please enter your phone number.';
        } elseif (
            !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)
            || strlen($digitsOnly) < 7
            || strlen($digitsOnly) > 15
        ) {
            $errors['phone'] = 'Please enter a valid phone number (7 to 15 digits).';
        }

        $addrLen = mb_strlen($deliveryAddress);
        if ($deliveryAddress === '') {
            $errors['delivery_address'] = 'Please enter your delivery address.';
        } elseif ($addrLen < 5 || $addrLen > 500) {
            $errors['delivery_address'] = 'Delivery address must be between 5 and 500 characters.';
        }

        if (!in_array($paymentMethod, self::ALLOWED_PAYMENT_METHODS, true)) {
            $errors['payment_method'] = 'Please select a supported payment method.';
        }

        return [
            'valid' => $errors === [],
            'data' => [
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'phone' => $phone,
                'delivery_address' => $deliveryAddress,
                'payment_method' => $paymentMethod,
            ],
            'errors' => $errors,
        ];
    }
}
