<?php
declare(strict_types=1);

namespace Tests;

use App\Services\AnalyticsService;
use PHPUnit\Framework\TestCase;

final class AnalyticsServiceTest extends TestCase
{
    private function order(float $total, string $status, string $createdAt, ?float $subtotal = null, float $shipping = 0.0): array
    {
        return [
            'total' => $total,
            'subtotal' => $subtotal ?? $total,
            'shipping' => $shipping,
            'status' => $status,
            'created_at' => $createdAt,
        ];
    }

    public function testRevenueByDayZeroFillsAndExcludesCancelledAndOutsideWindow(): void
    {
        $series = AnalyticsService::revenueByDay([
            $this->order(1000, 'delivered', '2026-12-27 10:00:00'),
            $this->order(500, 'placed', '2026-12-27 11:00:00'),
            $this->order(999, 'cancelled', '2026-12-27 12:00:00'),
            $this->order(250, 'shipped', '2026-12-25 09:00:00'),
            $this->order(777, 'delivered', '2026-12-20 09:00:00'), // before 7-day window
            $this->order(333, 'delivered', 'not-a-date'),
        ], 7, '2026-12-27');

        self::assertCount(7, $series);
        self::assertSame('2026-12-21', $series[0]['date']);
        self::assertSame(['date' => '2026-12-27', 'revenue' => 1500.0, 'orders' => 2], $series[6]);
        self::assertSame(250.0, $series[4]['revenue']); // 2026-12-25
        self::assertSame(0.0, $series[1]['revenue']);   // zero-filled day
        self::assertSame(1750.0, array_sum(array_column($series, 'revenue')));
    }

    public function testRevenueByDayThirtyDayWindowAndClampedRange(): void
    {
        $series = AnalyticsService::revenueByDay([], 30, '2026-12-27');
        self::assertCount(30, $series);
        self::assertSame('2026-11-28', $series[0]['date']);
        self::assertSame('2026-12-27', $series[29]['date']);
        self::assertCount(1, AnalyticsService::revenueByDay([], 0, '2026-12-27'));
        self::assertCount(90, AnalyticsService::revenueByDay([], 365, '2026-12-27'));
    }

    public function testOrdersByStatusZeroFillsPipelineAndKeepsUnknown(): void
    {
        $counts = AnalyticsService::ordersByStatus([
            $this->order(1, 'placed', '2026-12-27'),
            $this->order(1, 'placed', '2026-12-27'),
            $this->order(1, 'delivered', '2026-12-27'),
            $this->order(1, 'refunded', '2026-12-27'),
            $this->order(1, '', '2026-12-27'),
        ]);
        self::assertSame(
            ['placed' => 2, 'confirmed' => 0, 'shipped' => 0, 'delivered' => 1, 'cancelled' => 0, 'refunded' => 1],
            $counts
        );
    }

    public function testTopProductsRanksUnitsThenRevenueAndExcludesCancelled(): void
    {
        $top = AnalyticsService::topProducts([
            ['product_name' => 'Phone', 'quantity' => 2, 'unit_price' => 10000, 'status' => 'delivered'],
            ['product_name' => 'Case', 'quantity' => 5, 'unit_price' => 500, 'status' => 'shipped'],
            ['product_name' => 'Phone', 'quantity' => 1, 'unit_price' => 10000, 'status' => 'placed'],
            ['product_name' => 'Case', 'quantity' => 10, 'unit_price' => 500, 'status' => 'cancelled'],
            ['product_name' => 'Cable', 'quantity' => 3, 'unit_price' => 300, 'status' => 'delivered'],
            ['product_name' => '', 'quantity' => 9, 'unit_price' => 1, 'status' => 'delivered'],
        ], 2);
        self::assertSame([
            ['name' => 'Case', 'units' => 5, 'revenue' => 2500.0],
            ['name' => 'Phone', 'units' => 3, 'revenue' => 30000.0],
        ], $top);
    }

    public function testLowStockThresholdOrderingAndOutOfStock(): void
    {
        $alerts = AnalyticsService::lowStock([
            ['id' => 1, 'name' => 'Plenty', 'stock' => 50],
            ['id' => 2, 'name' => 'Edge', 'stock' => 5],
            ['id' => 3, 'name' => 'Gone', 'stock' => 0],
            ['id' => 4, 'name' => 'Almost', 'stock' => 2],
        ]);
        self::assertSame(['Gone', 'Almost', 'Edge'], array_column($alerts, 'name'));
        self::assertTrue($alerts[0]['out_of_stock']);
        self::assertFalse($alerts[1]['out_of_stock']);
    }

    public function testCouponDiscountDerivedAndCancelledExcluded(): void
    {
        $result = AnalyticsService::couponDiscount([
            // WELCOME10-style: subtotal 1180, shipping 0, total 1062 -> 118 off
            $this->order(1062, 'delivered', '2026-12-27', 1180, 0),
            // FREESHIP-style: shipping already 0 in stored figures -> no derived discount
            $this->order(500, 'placed', '2026-12-27', 500, 0),
            // No coupon: subtotal + shipping = total
            $this->order(1079, 'shipped', '2026-12-27', 1000, 79),
            // Cancelled with a discount does not count
            $this->order(900, 'cancelled', '2026-12-27', 1000, 0),
        ]);
        self::assertSame(['total' => 118.0, 'orders_with_discount' => 1], $result);
    }

    public function testReviewSummaryAverageDistributionAndInvalidIgnored(): void
    {
        $summary = AnalyticsService::reviewSummary([5, 4, 4, 3, 1, 0, 6, 'x']);
        self::assertSame(5, $summary['count']);
        self::assertSame(3.4, $summary['average']);
        self::assertSame([5 => 1, 4 => 2, 3 => 1, 2 => 0, 1 => 1], $summary['distribution']);

        $empty = AnalyticsService::reviewSummary([]);
        self::assertSame(0, $empty['count']);
        self::assertSame(0.0, $empty['average']);
    }

    public function testHeadlineAovAndCancellationRate(): void
    {
        $headline = AnalyticsService::headline([
            $this->order(1000, 'delivered', '2026-12-27'),
            $this->order(3000, 'placed', '2026-12-27'),
            $this->order(500, 'cancelled', '2026-12-27'),
            $this->order(500, 'cancelled', '2026-12-27'),
        ]);
        self::assertSame(4000.0, $headline['revenue']);
        self::assertSame(2, $headline['orders']);
        self::assertSame(2000.0, $headline['average_order_value']);
        self::assertSame(50.0, $headline['cancellation_rate']);

        $empty = AnalyticsService::headline([]);
        self::assertSame(0.0, $empty['average_order_value']);
        self::assertSame(0.0, $empty['cancellation_rate']);
    }
}
