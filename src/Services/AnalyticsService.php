<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure, DB-free aggregation for the admin dashboard. The repository
 * fetches bounded raw rows with prepared statements; every number the
 * dashboard shows is computed here so it can be unit-tested without a
 * database.
 *
 * Honest definitions (also stated in the UI):
 * - Revenue counts non-cancelled orders only, by the day the order was
 *   placed (created_at). A later cancellation removes it from revenue;
 *   there is no payment/settlement data behind these figures — this is
 *   a demo store, so "revenue" means recorded order totals.
 * - Coupon discount is derived, not stored: max(0, subtotal + shipping
 *   - total) per non-cancelled order (same derivation as the invoice),
 *   minus the stored loyalty_discount so points are not mislabelled
 *   as coupon. The coupon code itself is not persisted on the order.
 * - Top products rank by units sold in non-cancelled orders, using the
 *   product name snapshot stored on the order item.
 */
final class AnalyticsService
{
    public const STATUSES = ['placed', 'confirmed', 'shipped', 'delivered', 'cancelled'];
    public const LOW_STOCK_THRESHOLD = 5;

    /**
     * Zero-filled revenue series for the last $days days ending on
     * $today (inclusive), oldest first. Orders outside the window or
     * cancelled are ignored; malformed dates are skipped, not guessed.
     *
     * @param array<int, array<string, mixed>> $orders rows with total/status/created_at
     * @return array<int, array{date: string, revenue: float, orders: int}>
     */
    public static function revenueByDay(array $orders, int $days, string $today): array
    {
        $days = max(1, min(90, $days));
        $end = self::parseDate($today) ?? new \DateTimeImmutable('today');
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $end->modify("-{$i} days")->format('Y-m-d');
            $series[$date] = ['date' => $date, 'revenue' => 0.0, 'orders' => 0];
        }
        foreach ($orders as $order) {
            if (($order['status'] ?? '') === 'cancelled') {
                continue;
            }
            $date = substr((string) ($order['created_at'] ?? ''), 0, 10);
            if (!isset($series[$date])) {
                continue;
            }
            $series[$date]['revenue'] = round($series[$date]['revenue'] + (float) ($order['total'] ?? 0), 2);
            $series[$date]['orders']++;
        }
        return array_values($series);
    }

    /**
     * Counts for every known status (zero-filled, pipeline order) plus
     * any unknown status found in the data, appended rather than hidden.
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array<string, int>
     */
    public static function ordersByStatus(array $orders): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($orders as $order) {
            $status = (string) ($order['status'] ?? '');
            if ($status === '') {
                continue;
            }
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * Best sellers by units, then revenue, then name (stable).
     * Cancelled orders' items are excluded by the caller passing each
     * item's order status; items without a status are counted.
     *
     * @param array<int, array<string, mixed>> $items product_name/quantity/unit_price[/status]
     * @return array<int, array{name: string, units: int, revenue: float}>
     */
    public static function topProducts(array $items, int $limit = 5): array
    {
        $byName = [];
        foreach ($items as $item) {
            if (($item['status'] ?? '') === 'cancelled') {
                continue;
            }
            $name = trim((string) ($item['product_name'] ?? ''));
            $qty = (int) ($item['quantity'] ?? 0);
            if ($name === '' || $qty <= 0) {
                continue;
            }
            $byName[$name] ??= ['name' => $name, 'units' => 0, 'revenue' => 0.0];
            $byName[$name]['units'] += $qty;
            $byName[$name]['revenue'] = round(
                $byName[$name]['revenue'] + $qty * (float) ($item['unit_price'] ?? 0),
                2
            );
        }
        $ranked = array_values($byName);
        usort($ranked, static fn(array $a, array $b): int =>
            [$b['units'], $b['revenue'], $a['name']] <=> [$a['units'], $a['revenue'], $b['name']]);
        return array_slice($ranked, 0, max(0, $limit));
    }

    /**
     * Products at or below the threshold (out of stock first, then
     * lowest stock, then name). Negative stock is clamped to 0 in the
     * report but still alerts.
     *
     * @param array<int, array<string, mixed>> $products id/name/stock
     * @return array<int, array{id: int, name: string, stock: int, out_of_stock: bool}>
     */
    public static function lowStock(array $products, int $threshold = self::LOW_STOCK_THRESHOLD): array
    {
        $alerts = [];
        foreach ($products as $product) {
            $stock = (int) ($product['stock'] ?? 0);
            if ($stock > $threshold) {
                continue;
            }
            $alerts[] = [
                'id' => (int) ($product['id'] ?? 0),
                'name' => (string) ($product['name'] ?? ''),
                'stock' => max(0, $stock),
                'out_of_stock' => $stock <= 0,
            ];
        }
        usort($alerts, static fn(array $a, array $b): int =>
            [$a['stock'], $a['name']] <=> [$b['stock'], $b['name']]);
        return $alerts;
    }

    /**
     * Derived coupon discount across non-cancelled orders.
     *
     * @param array<int, array<string, mixed>> $orders subtotal/shipping/total/status
     * @return array{total: float, orders_with_discount: int}
     */
    public static function couponDiscount(array $orders): array
    {
        $total = 0.0;
        $count = 0;
        foreach ($orders as $order) {
            if (($order['status'] ?? '') === 'cancelled') {
                continue;
            }
            $discount = round(
                (float) ($order['subtotal'] ?? 0) + (float) ($order['shipping'] ?? 0)
                - (float) ($order['total'] ?? 0)
                - max(0.0, (float) ($order['loyalty_discount'] ?? 0)),
                2
            );
            if ($discount > 0) {
                $total = round($total + $discount, 2);
                $count++;
            }
        }
        return ['total' => $total, 'orders_with_discount' => $count];
    }

    /**
     * Review average/count/distribution from raw ratings. Ratings
     * outside 1-5 are ignored rather than clamped into the average.
     *
     * @param array<int, mixed> $ratings
     * @return array{count: int, average: float, distribution: array<int, int>}
     */
    public static function reviewSummary(array $ratings): array
    {
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $sum = 0;
        $count = 0;
        foreach ($ratings as $rating) {
            $value = (int) $rating;
            if ((float) $rating !== (float) $value || $value < 1 || $value > 5) {
                continue;
            }
            $distribution[$value]++;
            $sum += $value;
            $count++;
        }
        return [
            'count' => $count,
            'average' => $count === 0 ? 0.0 : round($sum / $count, 2),
            'distribution' => $distribution,
        ];
    }

    /**
     * Headline figures for a set of orders: revenue, order count,
     * average order value (non-cancelled), cancellation rate.
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array{revenue: float, orders: int, cancelled: int,
     *               average_order_value: float, cancellation_rate: float}
     */
    public static function headline(array $orders): array
    {
        $revenue = 0.0;
        $kept = 0;
        $cancelled = 0;
        foreach ($orders as $order) {
            if (($order['status'] ?? '') === 'cancelled') {
                $cancelled++;
                continue;
            }
            $kept++;
            $revenue = round($revenue + (float) ($order['total'] ?? 0), 2);
        }
        $total = $kept + $cancelled;
        return [
            'revenue' => $revenue,
            'orders' => $kept,
            'cancelled' => $cancelled,
            'average_order_value' => $kept === 0 ? 0.0 : round($revenue / $kept, 2),
            'cancellation_rate' => $total === 0 ? 0.0 : round($cancelled / $total * 100, 1),
        ];
    }

    private static function parseDate(string $date): ?\DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
        return $parsed === false ? null : $parsed;
    }
}
