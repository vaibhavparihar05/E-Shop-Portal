<?php
declare(strict_types=1);

namespace Tests;

use App\Services\WishlistService;
use PHPUnit\Framework\TestCase;

final class WishlistServiceTest extends TestCase
{
    public function testNormalizeCleansSessionData(): void
    {
        self::assertSame([3, 1, 2], WishlistService::normalize([3, '1', 3, 0, -5, 'x', 2]));
        self::assertSame([], WishlistService::normalize([]));
    }

    public function testAddDedupesAndRejectsInvalidIds(): void
    {
        self::assertSame([1, 2], WishlistService::add([1], 2));
        self::assertSame([1, 2], WishlistService::add([1, 2], 2));
        self::assertSame([1], WishlistService::add([1], 0));
        self::assertSame([1], WishlistService::add([1], -3));
    }

    public function testAddRespectsCap(): void
    {
        $full = range(1, WishlistService::MAX_ITEMS);
        self::assertSame($full, WishlistService::add($full, 9999));
        self::assertSame(WishlistService::MAX_ITEMS, WishlistService::count($full));
    }

    public function testRemoveAndContains(): void
    {
        self::assertSame([1, 3], WishlistService::remove([1, 2, 3], 2));
        self::assertSame([1, 2], WishlistService::remove([1, 2], 99));
        self::assertTrue(WishlistService::contains([1, 2], 2));
        self::assertFalse(WishlistService::contains([1, 2], 3));
    }

    public function testToggleRoundTrip(): void
    {
        $saved = WishlistService::toggle([1], 2);
        self::assertSame([1, 2], $saved['ids']);
        self::assertTrue($saved['saved']);

        $unsaved = WishlistService::toggle($saved['ids'], 2);
        self::assertSame([1], $unsaved['ids']);
        self::assertFalse($unsaved['saved']);
    }

    public function testToggleOnFullWishlistReportsNotSaved(): void
    {
        $full = range(1, WishlistService::MAX_ITEMS);
        $result = WishlistService::toggle($full, 9999);
        self::assertSame($full, $result['ids']);
        self::assertFalse($result['saved']);
    }
}
