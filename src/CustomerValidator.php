<?php
declare(strict_types=1);

namespace FoodHub;

/**
 * Shared server-side input validation for Fresh Bite customers and checkout forms.
 */
final class CustomerValidator
{
    public const MIN_PASSWORD_LENGTH = 8;
    public const MAX_PASSWORD_BYTES = 72;

    /**
     * @param array<string,mixed> $input
     * @return array{
     *   valid:bool,
     *   data:array{name:string,email:string,phone:string,password:string,password_confirm:string},
     *   errors:array<string,string>
     * }
     */
    public static function validateRegistration(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $passwordConfirm = (string) ($input['password_confirm'] ?? '');

        $errors = [];

        if (($err = self::validateName($name)) !== null) {
            $errors['name'] = $err;
        }
        if (($err = self::validateEmail($email)) !== null) {
            $errors['email'] = $err;
        }
        if (($err = self::validatePhone($phone)) !== null) {
            $errors['phone'] = $err;
        }
        self::validateNewPasswordPair($password, $passwordConfirm, 'password', 'password_confirm', $errors);

        return [
            'valid' => $errors === [],
            'data' => [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password' => $password,
                'password_confirm' => $passwordConfirm,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{
     *   valid:bool,
     *   data:array{email:string,password:string},
     *   errors:array<string,string>
     * }
     */
    public static function validateLogin(array $input): array
    {
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        $errors = [];
        if (($err = self::validateEmail($email)) !== null) {
            $errors['email'] = $err;
        }
        if ($password === '') {
            $errors['password'] = 'Please enter your password.';
        }

        return [
            'valid' => $errors === [],
            'data' => [
                'email' => $email,
                'password' => $password,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{
     *   valid:bool,
     *   data:array{name:string,phone:string},
     *   errors:array<string,string>
     * }
     */
    public static function validateProfileUpdate(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));

        $errors = [];
        if (($err = self::validateName($name)) !== null) {
            $errors['name'] = $err;
        }
        if (($err = self::validatePhone($phone)) !== null) {
            $errors['phone'] = $err;
        }

        return [
            'valid' => $errors === [],
            'data' => [
                'name' => $name,
                'phone' => $phone,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{
     *   valid:bool,
     *   data:array{current_password:string,new_password:string,confirm_password:string},
     *   errors:array<string,string>
     * }
     */
    public static function validatePasswordChange(array $input): array
    {
        $currentPassword = (string) ($input['current_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        $confirmPassword = (string) ($input['confirm_password'] ?? '');

        $errors = [];
        if ($currentPassword === '') {
            $errors['current_password'] = 'Please enter your current password.';
        }

        self::validateNewPasswordPair($newPassword, $confirmPassword, 'new_password', 'confirm_password', $errors);

        return [
            'valid' => $errors === [],
            'data' => [
                'current_password' => $currentPassword,
                'new_password' => $newPassword,
                'confirm_password' => $confirmPassword,
            ],
            'errors' => $errors,
        ];
    }

    public static function validateName(string $name): ?string
    {
        $len = mb_strlen($name);
        if ($name === '') {
            return 'Please enter your full name.';
        }
        if ($len < 2 || $len > 120) {
            return 'Full name must be between 2 and 120 characters.';
        }
        return null;
    }

    public static function validateEmail(string $email): ?string
    {
        if ($email === '') {
            return 'Please enter your email address.';
        }
        if (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Please enter a valid email address.';
        }
        return null;
    }

    public static function validatePhone(string $phone): ?string
    {
        $digitsOnly = preg_replace('/\D/', '', $phone) ?? '';
        if ($phone === '') {
            return 'Please enter your phone number.';
        }
        if (
            !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)
            || strlen($digitsOnly) < 7
            || strlen($digitsOnly) > 15
        ) {
            return 'Please enter a valid phone number (7 to 15 digits).';
        }
        return null;
    }

    /**
     * @param array<string,string> $errors
     */
    private static function validateNewPasswordPair(
        string $password,
        string $confirm,
        string $passwordKey,
        string $confirmKey,
        array &$errors
    ): void {
        if ($password === '') {
            $errors[$passwordKey] = 'Please enter a password.';
        } elseif (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $errors[$passwordKey] = 'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.';
        } elseif (strlen($password) > self::MAX_PASSWORD_BYTES) {
            $errors[$passwordKey] = 'Password must not exceed ' . self::MAX_PASSWORD_BYTES . ' characters.';
        }

        if ($confirm === '') {
            $errors[$confirmKey] = 'Please confirm your password.';
        } elseif (!hash_equals($password, $confirm)) {
            $errors[$confirmKey] = 'Password confirmation does not match.';
        }
    }
}
