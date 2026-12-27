<?php
declare(strict_types=1);

namespace Tests;

use App\Services\CartService;
use App\Services\CouponService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CouponServiceTest extends TestCase
{
    public function testNormalizeCodeIsForgiving(): void
    {
        self::assertSame('WELCOME10', CouponService::normalizeCode(' welcome-10 '));
        self::assertSame('FREESHIP', CouponService::normalizeCode('free ship'));
        self::assertSame('', CouponService::normalizeCode('  '));
    }

    public function testUnknownAndEmptyCodesAreRejected(): void
    {
        self::assertFalse(CouponService::validate('NOPE', 1000.0)['ok']);
        self::assertFalse(CouponService::validate('', 1000.0)['ok']);
    }

    public function testMinimumSubtotalIsEnforced(): void
    {
        $result = CouponService::validate('WELCOME10', 498.99);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('499', (string) $result['error']);
        self::assertTrue(CouponService::validate('WELCOME10', 499.0)['ok']);
    }

    public function testExpiredCouponIsRejectedButLastDayIsValid(): void
    {
        $catalog = [
            'OLD10' => [
                'type' => 'percent', 'value' => 10.0, 'max_discount' => 100.0,
                'min_subtotal' => 0.0, 'expires' => '2026-12-31', 'description' => 'test',
            ],
        ];
        self::assertTrue(
            CouponService::validate('OLD10', 500.0, new DateTimeImmutable('2026-12-31'), $catalog)['ok']
        );
        $expired = CouponService::validate('OLD10', 500.0, new DateTimeImmutable('2027-01-01'), $catalog);
        self::assertFalse($expired['ok']);
        self::assertStringContainsString('expired', (string) $expired['error']);
    }

    public function testPercentDiscountIsCapped(): void
    {
        $coupon = CouponService::CATALOG['WELCOME10'];
        self::assertSame(100.0, CouponService::discountFor($coupon, 1000.0));
        self::assertSame(500.0, CouponService::discountFor($coupon, 10000.0)); // cap
        self::assertSame(0.0, CouponService::discountFor(CouponService::CATALOG['FREESHIP'], 1000.0));
    }

    public function testTotalsApplyDiscountBeforeGstReporting(): void
    {
        // ₹1,180 subtotal, 10% off = ₹118 discount, discounted ₹1,062.
        // GST component is 18/118 of the discounted amount = ₹162.00.
        $totals = CartService::totals([['price' => 1180, 'quantity' => 1]], 'WELCOME10');
        self::assertSame('WELCOME10', $totals['coupon_code']);
        self::assertSame(118.0, $totals['discount']);
        self::assertSame(1062.0, $totals['discounted_subtotal']);
        self::assertSame(162.0, $totals['gst_included']);
        self::assertSame(0.0, $totals['shipping']); // pre-coupon subtotal ≥ ₹999
        self::assertSame(1062.0, $totals['total']);
        self::assertNull($totals['coupon_error']);
    }

    public function testFreeShippingCouponWaivesFee(): void
    {
        $totals = CartService::totals([['price' => 500, 'quantity' => 1]], 'FREESHIP');
        self::assertSame(0.0, $totals['discount']);
        self::assertSame(0.0, $totals['shipping']);
        self::assertSame(500.0, $totals['total']);
    }

    public function testCouponBelowMinimumSurfacesErrorAndNoDiscount(): void
    {
        // e.g. coupon applied, then items removed so subtotal drops
        $totals = CartService::totals([['price' => 300, 'quantity' => 1]], 'WELCOME10');
        self::assertNull($totals['coupon_code']);
        self::assertSame(0.0, $totals['discount']);
        self::assertNotNull($totals['coupon_error']);
        self::assertSame(379.0, $totals['total']); // 300 + 79 shipping
    }

    public function testNoCouponKeepsOriginalTotals(): void
    {
        $totals = CartService::totals([['price' => 500, 'quantity' => 1]]);
        self::assertSame(0.0, $totals['discount']);
        self::assertSame(500.0, $totals['discounted_subtotal']);
        self::assertNull($totals['coupon_code']);
        self::assertNull($totals['coupon_error']);
        self::assertSame(579.0, $totals['total']);
    }
}
