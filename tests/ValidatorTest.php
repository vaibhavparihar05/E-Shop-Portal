<?php
declare(strict_types=1);

namespace Tests;

use App\Services\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testValidRegistrationPasses(): void
    {
        $errors = Validator::registration([
            'name' => 'Vaibhav Parihar',
            'email' => 'vaibhav@example.com',
            'password' => 'secret123',
            'phone' => '9876543210',
        ]);
        self::assertSame([], $errors);
    }

    public function testInvalidRegistrationReportsFields(): void
    {
        $errors = Validator::registration([
            'name' => 'V',
            'email' => 'not-an-email',
            'password' => 'short',
            'phone' => '12345',
        ]);
        self::assertArrayHasKey('name', $errors);
        self::assertArrayHasKey('email', $errors);
        self::assertArrayHasKey('password', $errors);
        self::assertArrayHasKey('phone', $errors);
    }

    public function testCheckoutValidation(): void
    {
        self::assertSame([], Validator::checkout([
            'address' => '302 Galaxy Living, Hinjewadi, Pune',
            'pincode' => '411057',
            'payment_method' => 'upi',
        ]));
        $errors = Validator::checkout([
            'address' => 'short',
            'pincode' => '4110',
            'payment_method' => 'bitcoin',
        ]);
        self::assertCount(3, $errors);
    }

    public function testProductValidation(): void
    {
        $errors = Validator::product([
            'name' => '',
            'price' => -5,
            'stock' => -1,
            'category_id' => 0,
        ]);
        self::assertCount(4, $errors);
    }
}
