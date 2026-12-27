<?php
declare(strict_types=1);

namespace Tests;

use App\Services\OrderService;
use PHPUnit\Framework\TestCase;

final class OrderServiceTest extends TestCase
{
    /** @return string[] */
    private function states(array $timeline): array
    {
        return array_map(static fn(array $s): string => $s['state'], $timeline);
    }

    public function testTimelinePlacedIsCurrentRestUpcoming(): void
    {
        $timeline = OrderService::timeline('placed', [], '2026-12-27 10:00:00');
        self::assertSame(['current', 'upcoming', 'upcoming', 'upcoming'], $this->states($timeline));
        self::assertSame('2026-12-27 10:00:00', $timeline[0]['timestamp']);
        self::assertNull($timeline[1]['timestamp']);
    }

    public function testTimelineShippedMarksEarlierStepsDone(): void
    {
        $timeline = OrderService::timeline('shipped', [
            ['status' => 'placed', 'created_at' => '2026-12-25 09:00:00'],
            ['status' => 'confirmed', 'created_at' => '2026-12-25 12:00:00'],
            ['status' => 'shipped', 'created_at' => '2026-12-26 08:30:00'],
        ], '2026-12-25 09:00:00');
        self::assertSame(['done', 'done', 'current', 'upcoming'], $this->states($timeline));
        self::assertSame('2026-12-26 08:30:00', $timeline[2]['timestamp']);
        self::assertNull($timeline[3]['timestamp']);
    }

    public function testTimelineDeliveredWithoutHistoryInventsNoTimestamps(): void
    {
        // Pre-history-table order: only created_at was ever recorded.
        $timeline = OrderService::timeline('delivered', [], '2026-12-20 10:00:00');
        self::assertSame(['done', 'done', 'done', 'current'], $this->states($timeline));
        self::assertSame('2026-12-20 10:00:00', $timeline[0]['timestamp']);
        self::assertNull($timeline[1]['timestamp']);
        self::assertNull($timeline[3]['timestamp']);
    }

    public function testTimelineCancelledKeepsReachedStepsAndTerminalEntry(): void
    {
        $timeline = OrderService::timeline('cancelled', [
            ['status' => 'placed', 'created_at' => '2026-12-25 09:00:00'],
            ['status' => 'confirmed', 'created_at' => '2026-12-25 10:00:00'],
            ['status' => 'cancelled', 'created_at' => '2026-12-26 09:00:00'],
        ], '2026-12-25 09:00:00');
        self::assertSame(
            ['done', 'done', 'upcoming', 'upcoming', 'cancelled'],
            $this->states($timeline)
        );
        self::assertSame('2026-12-26 09:00:00', $timeline[4]['timestamp']);
    }

    public function testTimelineEarliestHistoryWinsAndUnknownStatusFallsBack(): void
    {
        $timeline = OrderService::timeline('bogus', [
            ['status' => 'placed', 'created_at' => '2026-12-25 11:00:00'],
            ['status' => 'placed', 'created_at' => '2026-12-25 09:00:00'],
            ['status' => '', 'created_at' => '2026-12-25 08:00:00'],
        ]);
        self::assertSame('current', $timeline[0]['state']);
        self::assertSame('2026-12-25 09:00:00', $timeline[0]['timestamp']);
    }

    public function testInvoiceWithoutCoupon(): void
    {
        $invoice = OrderService::invoice(
            ['subtotal' => '500.00', 'shipping' => '79.00', 'total' => '579.00'],
            [['product_name' => 'Mouse', 'unit_price' => '250.00', 'quantity' => 2]]
        );
        self::assertSame(500.0, $invoice['items_subtotal']);
        self::assertSame(0.0, $invoice['discount']);
        self::assertSame(500.0, $invoice['discounted_subtotal']);
        self::assertSame(76.27, $invoice['gst_included']);
        self::assertSame(423.73, $invoice['taxable_value']);
        self::assertSame(579.0, $invoice['total']);
        self::assertNull($invoice['coupon_code']);
        self::assertTrue($invoice['consistent']);
    }

    public function testInvoiceDerivesCouponDiscountAndGstAfterDiscount(): void
    {
        // WELCOME10 on ₹1,180: discount ₹118, free shipping (>= ₹999),
        // GST extracted from discounted ₹1,062 = ₹162, taxable ₹900.
        $invoice = OrderService::invoice(
            ['subtotal' => 1180, 'shipping' => 0, 'total' => 1062],
            [['product_name' => 'Keyboard', 'unit_price' => 1180, 'quantity' => 1]]
        );
        self::assertSame(118.0, $invoice['discount']);
        self::assertSame(1062.0, $invoice['discounted_subtotal']);
        self::assertSame(162.0, $invoice['gst_included']);
        self::assertSame(900.0, $invoice['taxable_value']);
        self::assertTrue($invoice['consistent']);
    }

    public function testInvoiceFreeShippingCouponShowsNoDiscount(): void
    {
        // FREESHIP: shipping stored as 0, so derived discount is 0 —
        // the saving was the waived fee, not a price discount.
        $invoice = OrderService::invoice(
            ['subtotal' => 400, 'shipping' => 0, 'total' => 400, 'coupon_code' => 'FREESHIP'],
            [['product_name' => 'Cable', 'unit_price' => 200, 'quantity' => 2]]
        );
        self::assertSame(0.0, $invoice['discount']);
        self::assertSame('FREESHIP', $invoice['coupon_code']);
        self::assertSame(61.02, $invoice['gst_included']);
        self::assertTrue($invoice['consistent']);
    }

    public function testInvoiceFlagsInconsistentStoredFigures(): void
    {
        $itemsMismatch = OrderService::invoice(
            ['subtotal' => 500, 'shipping' => 79, 'total' => 579],
            [['product_name' => 'Mouse', 'unit_price' => 100, 'quantity' => 1]]
        );
        self::assertFalse($itemsMismatch['consistent']);

        // Total above subtotal + shipping would imply a negative discount.
        $negativeDiscount = OrderService::invoice(
            ['subtotal' => 500, 'shipping' => 79, 'total' => 999],
            [['product_name' => 'Mouse', 'unit_price' => 500, 'quantity' => 1]]
        );
        self::assertSame(0.0, $negativeDiscount['discount']);
        self::assertFalse($negativeDiscount['consistent']);
    }
}
