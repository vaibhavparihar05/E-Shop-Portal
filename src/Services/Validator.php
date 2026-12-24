<?php
declare(strict_types=1);

namespace App\Services;

/** Small, pure input validators (unit-testable, no DB). */
final class Validator
{
    /** @return array<string,string> field => error message */
    public static function registration(array $input): array
    {
        $errors = [];
        if (mb_strlen(trim((string) ($input['name'] ?? ''))) < 2) {
            $errors['name'] = 'Please enter your full name.';
        }
        if (!filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if (mb_strlen((string) ($input['password'] ?? '')) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        $phone = preg_replace('/\D+/', '', (string) ($input['phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[6-9]\d{9}$/', (string) $phone)) {
            $errors['phone'] = 'Please enter a valid 10-digit Indian mobile number.';
        }
        return $errors;
    }

    /** @return array<string,string> */
    public static function checkout(array $input): array
    {
        $errors = [];
        if (mb_strlen(trim((string) ($input['address'] ?? ''))) < 10) {
            $errors['address'] = 'Please enter a complete delivery address.';
        }
        if (!preg_match('/^\d{6}$/', trim((string) ($input['pincode'] ?? '')))) {
            $errors['pincode'] = 'Pincode must be 6 digits.';
        }
        if (!in_array($input['payment_method'] ?? '', ['cod', 'upi', 'card'], true)) {
            $errors['payment_method'] = 'Please choose a payment method.';
        }
        return $errors;
    }

    /** @return array<string,string> */
    public static function product(array $input): array
    {
        $errors = [];
        if (mb_strlen(trim((string) ($input['name'] ?? ''))) < 2) {
            $errors['name'] = 'Product name is required.';
        }
        if (!is_numeric($input['price'] ?? null) || (float) $input['price'] <= 0) {
            $errors['price'] = 'Price must be greater than zero.';
        }
        if (!is_numeric($input['stock'] ?? null) || (int) $input['stock'] < 0) {
            $errors['stock'] = 'Stock cannot be negative.';
        }
        if ((int) ($input['category_id'] ?? 0) <= 0) {
            $errors['category_id'] = 'Please choose a category.';
        }
        return $errors;
    }
}
