<?php
declare(strict_types=1);

namespace Tests;

use App\Security\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfAndFormatTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenIsStableWithinSessionAndValidates(): void
    {
        $token = Csrf::token();
        self::assertNotSame('', $token);
        self::assertSame($token, Csrf::token());
        self::assertTrue(Csrf::validate($token));
    }

    public function testInvalidTokensAreRejected(): void
    {
        Csrf::token();
        self::assertFalse(Csrf::validate(null));
        self::assertFalse(Csrf::validate(''));
        self::assertFalse(Csrf::validate('wrong-token'));
    }

    public function testFormatInr(): void
    {
        self::assertSame('₹1,299.00', format_inr(1299));
        self::assertSame('₹129,900.00', format_inr('129900'));
        self::assertSame('₹0.00', format_inr(0));
    }

    public function testEscapeHelper(): void
    {
        self::assertSame('&lt;script&gt;', e('<script>'));
        self::assertSame('&quot;x&quot;', e('"x"'));
    }
}
