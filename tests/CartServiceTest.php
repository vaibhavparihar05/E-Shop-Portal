<?php
declare(strict_types=1);

namespace Tests;

use App\Services\CartService;
use PHPUnit\Framework\TestCase;

final class CartServiceTest extends TestCase
{
    public function testEmptyCartTotalsAreZero(): void
    {
        $totals = CartService::totals([]);
        self::assertSame(0.0, $totals['subtotal']);
        self::assertSame(0.0, $totals['shipping']);
        self::assertSame(0.0, $totals['total']);
        self::assertSame(0, $totals['item_count']);
    }

    public function testFreeShippingAboveThreshold(): void
    {
        $totals = CartService::totals([
            ['price' => 129900, 'quantity' => 1],
            ['price' => 1299, 'quantity' => 2],
        ]);
        self::assertSame(132498.0, $totals['subtotal']);
        self::assertSame(0.0, $totals['shipping']);
        self::assertSame(132498.0, $totals['total']);
        self::assertSame(3, $totals['item_count']);
    }

    public function testShippingFeeBelowThreshold(): void
    {
        $totals = CartService::totals([['price' => 500, 'quantity' => 1]]);
        self::assertSame(79.0, $totals['shipping']);
        self::assertSame(579.0, $totals['total']);
    }

    public function testGstComponentIsReportedNotAdded(): void
    {
        $totals = CartService::totals([['price' => 1180, 'quantity' => 1]]);
        self::assertSame(180.0, $totals['gst_included']);
        self::assertSame(1180.0, $totals['total']);
    }

    public function testClampQuantityRespectsStockAndCap(): void
    {
        self::assertSame(0, CartService::clampQuantity(3, 0));
        self::assertSame(2, CartService::clampQuantity(5, 2));
        self::assertSame(10, CartService::clampQuantity(99, 50));
        self::assertSame(1, CartService::clampQuantity(0, 5));
    }
}
