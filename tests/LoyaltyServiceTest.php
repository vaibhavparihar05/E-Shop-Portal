<?php
declare(strict_types=1);

namespace Tests;

use App\Services\AnalyticsService;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class LoyaltyServiceTest extends TestCase
{
    public function testEarnIsFivePointsPerHundredRoundedDown(): void
    {
        self::assertSame(0, LoyaltyService::earnForOrderTotal(0.0));
        self::assertSame(0, LoyaltyService::earnForOrderTotal(19.99));
        self::assertSame(1, LoyaltyService::earnForOrderTotal(20.0));
        self::assertSame(49, LoyaltyService::earnForOrderTotal(999.0));
        self::assertSame(50, LoyaltyService::earnForOrderTotal(1000.0));
        self::assertSame(0, LoyaltyService::earnForOrderTotal(-500.0));
    }

    public function testMaxRedeemableIsCappedByFractionBalanceAndMinimum(): void
    {
        // 20% of ₹1,000 = 200 points, balance is the limit here.
        self::assertSame(150, LoyaltyService::maxRedeemablePoints(1000.0, 150));
        self::assertSame(200, LoyaltyService::maxRedeemablePoints(1000.0, 5000));
        // Cap below the 10-point minimum redeems nothing.
        self::assertSame(0, LoyaltyService::maxRedeemablePoints(49.0, 5000));
        self::assertSame(10, LoyaltyService::maxRedeemablePoints(50.0, 5000));
        // Balance below the minimum redeems nothing.
        self::assertSame(0, LoyaltyService::maxRedeemablePoints(1000.0, 9));
        self::assertSame(0, LoyaltyService::maxRedeemablePoints(0.0, 5000));
    }

    public function testRedemptionClampsToCapAndFlagsIt(): void
    {
        $result = LoyaltyService::redemption(500, 1000.0, 5000);
        self::assertSame(200, $result['points']);
        self::assertSame(200.0, $result['discount']); // 1 point = ₹1
        self::assertTrue($result['capped']);
        self::assertNull($result['error']);

        $exact = LoyaltyService::redemption(50, 1000.0, 5000);
        self::assertSame(50, $exact['points']);
        self::assertFalse($exact['capped']);
    }

    public function testRedemptionErrorsWhenItCannotApply(): void
    {
        $belowMinimum = LoyaltyService::redemption(5, 1000.0, 5000);
        self::assertSame(0, $belowMinimum['points']);
        self::assertNotNull($belowMinimum['error']);

        $lowBalance = LoyaltyService::redemption(50, 1000.0, 9);
        self::assertSame(0, $lowBalance['points']);
        self::assertStringContainsString('10', (string) $lowBalance['error']);

        $smallOrder = LoyaltyService::redemption(50, 40.0, 5000);
        self::assertSame(0, $smallOrder['points']);
        self::assertNotNull($smallOrder['error']);

        // No request is not an error.
        $none = LoyaltyService::redemption(0, 1000.0, 0);
        self::assertSame(0, $none['points']);
        self::assertNull($none['error']);
    }

    public function testExpiryIs365DaysAfterCredit(): void
    {
        self::assertSame(
            '2027-12-27 10:00:00',
            LoyaltyService::expiryFor(new DateTimeImmutable('2026-12-27 10:00:00'))
        );
    }

    public function testSummarizeConsumesEarliestExpiryFirstAndExpiresRemainder(): void
    {
        $summary = LoyaltyService::summarize([
            ['id' => 1, 'type' => 'earn', 'points' => 100,
             'created_at' => '2025-01-10 10:00:00', 'expires_at' => '2026-01-10 10:00:00'],
            ['id' => 2, 'type' => 'earn', 'points' => 50,
             'created_at' => '2025-06-01 10:00:00', 'expires_at' => '2026-06-01 10:00:00'],
            // Redeem 80 before the first lot expires: FIFO leaves 20 of
            // lot 1 (which then expires) and all 50 of lot 2.
            ['id' => 3, 'type' => 'redeem', 'points' => -80,
             'created_at' => '2025-12-01 10:00:00', 'expires_at' => null],
        ], new DateTimeImmutable('2026-02-01 10:00:00'));

        self::assertSame(50, $summary['balance']);
        self::assertSame(20, $summary['expired_points']);
        self::assertSame(150, $summary['lifetime_earned']);
        self::assertSame(80, $summary['lifetime_redeemed']);
        self::assertSame('2026-06-01 10:00:00', $summary['next_expiry']);
        self::assertSame(0, $summary['expiring_soon_points']);
        self::assertSame(0, $summary['deficit']);
    }

    public function testSummarizeExpiredLotsCannotBeSpentAndDeficitIsCarried(): void
    {
        $summary = LoyaltyService::summarize([
            ['id' => 1, 'type' => 'earn', 'points' => 10,
             'created_at' => '2024-01-01 10:00:00', 'expires_at' => '2025-01-01 10:00:00'],
            // Spending after expiry cannot draw on the dead lot.
            ['id' => 2, 'type' => 'redeem', 'points' => -10,
             'created_at' => '2025-06-01 10:00:00', 'expires_at' => null],
            // Future earnings pay the deficit off first: 20 - 10 = 10.
            ['id' => 3, 'type' => 'earn', 'points' => 20,
             'created_at' => '2025-07-01 10:00:00', 'expires_at' => '2026-07-01 10:00:00'],
        ], new DateTimeImmutable('2025-08-01 10:00:00'));

        self::assertSame(10, $summary['balance']);
        self::assertSame(10, $summary['expired_points']);
        self::assertSame(0, $summary['deficit']);
    }

    public function testSummarizeRefundReversalAndExpiringSoon(): void
    {
        $summary = LoyaltyService::summarize([
            ['id' => 1, 'type' => 'earn', 'points' => 100,
             'created_at' => '2026-01-01 10:00:00', 'expires_at' => '2027-01-01 10:00:00'],
            ['id' => 2, 'type' => 'redeem', 'points' => -40,
             'created_at' => '2026-02-01 10:00:00', 'expires_at' => null],
            ['id' => 3, 'type' => 'redeem_refund', 'points' => 40,
             'created_at' => '2026-02-05 10:00:00', 'expires_at' => '2027-02-05 10:00:00'],
            ['id' => 4, 'type' => 'earn_reversal', 'points' => -100,
             'created_at' => '2026-03-01 10:00:00', 'expires_at' => null],
        ], new DateTimeImmutable('2027-01-20 10:00:00'));

        // Reversal consumed the original lot's 60 + refund lot's 40.
        self::assertSame(0, $summary['balance']);
        self::assertSame(100, $summary['lifetime_earned']);
        self::assertSame(40, $summary['lifetime_redeemed']);
        self::assertSame(40, $summary['lifetime_refunded']);
        self::assertSame(100, $summary['lifetime_reversed']);

        $soon = LoyaltyService::summarize([
            ['id' => 1, 'type' => 'earn', 'points' => 30,
             'created_at' => '2026-01-15 10:00:00', 'expires_at' => '2027-01-15 10:00:00'],
        ], new DateTimeImmutable('2026-12-27 10:00:00'));
        self::assertSame(30, $soon['balance']);
        self::assertSame(30, $soon['expiring_soon_points']);
        self::assertSame('2027-01-15 10:00:00', $soon['next_expiry']);
    }

    public function testCartTotalsStackCouponThenLoyaltyAndEarnOnTotal(): void
    {
        // ₹1,180, WELCOME10 −₹118 → ₹1,062; loyalty cap 20% = 212
        // points; discounted ₹850, GST 18/118 of ₹850 = ₹129.66,
        // free shipping (pre-discount subtotal ≥ ₹999), earn 5% of
        // the ₹850 total = 42 points.
        $totals = CartService::totals(
            [['price' => 1180, 'quantity' => 1]],
            'WELCOME10',
            null,
            500,
            1000
        );
        self::assertSame(118.0, $totals['coupon_discount']);
        self::assertSame(212, $totals['loyalty_points_redeemed']);
        self::assertSame(212.0, $totals['loyalty_discount']);
        self::assertSame(330.0, $totals['discount']);
        self::assertSame(850.0, $totals['discounted_subtotal']);
        self::assertSame(129.66, $totals['gst_included']);
        self::assertSame(850.0, $totals['total']);
        self::assertSame(42, $totals['loyalty_points_to_earn']);
        self::assertSame(212, $totals['loyalty_max_redeemable']);
        self::assertNull($totals['loyalty_error']);
    }

    public function testCartTotalsLoyaltyErrorLeavesPriceUnchanged(): void
    {
        // Guest / no balance: redemption cannot apply, error surfaces,
        // totals stay at the plain price (+ shipping below ₹999).
        $totals = CartService::totals([['price' => 500, 'quantity' => 1]], null, null, 50, 0);
        self::assertSame(0, $totals['loyalty_points_redeemed']);
        self::assertSame(0.0, $totals['loyalty_discount']);
        self::assertNotNull($totals['loyalty_error']);
        self::assertSame(579.0, $totals['total']);
        self::assertSame(28, $totals['loyalty_points_to_earn']); // 5% of 579
    }

    public function testInvoiceAndAnalyticsSplitLoyaltyFromCoupon(): void
    {
        $invoice = OrderService::invoice(
            ['subtotal' => 1000, 'shipping' => 0, 'total' => 800,
             'loyalty_discount' => 50, 'loyalty_points_redeemed' => 50,
             'loyalty_points_earned' => 40, 'loyalty_state' => 'pending'],
            [['product_name' => 'Keyboard', 'unit_price' => 1000, 'quantity' => 1]]
        );
        self::assertSame(200.0, $invoice['discount']);
        self::assertSame(150.0, $invoice['coupon_discount']);
        self::assertSame(50.0, $invoice['loyalty_discount']);
        self::assertSame(50, $invoice['loyalty_points_redeemed']);
        self::assertSame(40, $invoice['loyalty_points_earned']);
        self::assertTrue($invoice['consistent']);

        // Analytics must not mislabel points as coupon discount.
        $coupon = AnalyticsService::couponDiscount([
            ['status' => 'delivered', 'subtotal' => 1000, 'shipping' => 0,
             'total' => 800, 'loyalty_discount' => 50],
            ['status' => 'delivered', 'subtotal' => 1000, 'shipping' => 0,
             'total' => 950, 'loyalty_discount' => 50],
        ]);
        self::assertSame(150.0, $coupon['total']);
        self::assertSame(1, $coupon['orders_with_discount']);
    }
}
