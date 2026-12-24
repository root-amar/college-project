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
        $customerEmail = mb_strtolower(trim((string) ($input['customer_email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $deliveryAddress = trim((string) ($input['delivery_address'] ?? ''));
        $paymentMethod = trim((string) ($input['payment_method'] ?? ''));

        $errors = [];

        if (($err = CustomerValidator::validateName($customerName)) !== null) {
            $errors['customer_name'] = $err;
        }
        if (($err = CustomerValidator::validateEmail($customerEmail)) !== null) {
            $errors['customer_email'] = $err;
        }
        if (($err = CustomerValidator::validatePhone($phone)) !== null) {
            $errors['phone'] = $err;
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
