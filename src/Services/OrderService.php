<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure order presentation logic (no DB/session access) so it is
 * unit-testable: status timeline for tracking, and invoice totals
 * derived from the stored order row.
 *
 * Honesty notes:
 * - Only the order's created_at was recorded before the
 *   order_status_history table existed. For older orders the timeline
 *   shows progression state without inventing timestamps for steps
 *   that were never recorded (timestamp stays null).
 * - The coupon code/discount are not persisted on the order record
 *   (see README roadmap). The discount is therefore derived as
 *   subtotal + shipping - total, which is exact for orders placed by
 *   this app: subtotal is stored pre-coupon, shipping post-coupon,
 *   total = discounted subtotal + shipping.
 */
final class OrderService
{
    /** Forward fulfilment steps, in order. 'cancelled' is terminal, not a step. */
    public const STEPS = ['placed', 'confirmed', 'shipped', 'delivered'];

    public const LABELS = [
        'placed' => 'Order placed',
        'confirmed' => 'Confirmed',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    /**
     * Build the tracking timeline for an order.
     *
     * @param array<int, array{status?: string, created_at?: ?string}> $history
     *        status-history rows, any order; earliest timestamp per status wins
     * @return array<int, array{status: string, label: string,
     *        state: 'done'|'current'|'upcoming'|'cancelled', timestamp: ?string}>
     */
    public static function timeline(string $status, array $history = [], ?string $createdAt = null): array
    {
        $status = strtolower(trim($status));
        if (!in_array($status, [...self::STEPS, 'cancelled'], true)) {
            $status = 'placed';
        }

        $timestamps = [];
        foreach ($history as $row) {
            $rowStatus = strtolower(trim((string) ($row['status'] ?? '')));
            $at = $row['created_at'] ?? null;
            if ($rowStatus === '' || !is_string($at) || $at === '') {
                continue;
            }
            if (!isset($timestamps[$rowStatus]) || $at < $timestamps[$rowStatus]) {
                $timestamps[$rowStatus] = $at;
            }
        }
        // The order row itself proves when it was placed.
        if (!isset($timestamps['placed']) && $createdAt !== null && $createdAt !== '') {
            $timestamps['placed'] = $createdAt;
        }

        if ($status === 'cancelled') {
            // Steps with a recorded timestamp were genuinely reached;
            // the rest never happened. Cancellation is the terminal entry.
            $steps = [];
            foreach (self::STEPS as $step) {
                $steps[] = [
                    'status' => $step,
                    'label' => self::LABELS[$step],
                    'state' => isset($timestamps[$step]) ? 'done' : 'upcoming',
                    'timestamp' => $timestamps[$step] ?? null,
                ];
            }
            $steps[] = [
                'status' => 'cancelled',
                'label' => self::LABELS['cancelled'],
                'state' => 'cancelled',
                'timestamp' => $timestamps['cancelled'] ?? null,
            ];
            return $steps;
        }

        $currentIndex = (int) array_search($status, self::STEPS, true);
        $steps = [];
        foreach (self::STEPS as $index => $step) {
            $steps[] = [
                'status' => $step,
                'label' => self::LABELS[$step],
                'state' => $index < $currentIndex ? 'done'
                    : ($index === $currentIndex ? 'current' : 'upcoming'),
                'timestamp' => $timestamps[$step] ?? null,
            ];
        }
        return $steps;
    }

    /**
     * Invoice figures for a stored order + its items.
     *
     * Prices are GST-inclusive (see CartService): the GST component is
     * extracted from the discounted subtotal for transparency, not
     * added on top. Shipping carries no GST component here, matching
     * how checkout reported it.
     *
     * @param array{subtotal?: float|int|string, shipping?: float|int|string,
     *              total?: float|int|string, coupon_code?: ?string} $order
     * @param array<int, array{product_name?: string, unit_price?: float|int|string,
     *              quantity?: int|string}> $items
     * @return array{lines: array<int, array{name: string, unit_price: float,
     *        quantity: int, line_total: float}>, items_subtotal: float,
     *        subtotal: float, discount: float, discounted_subtotal: float,
     *        taxable_value: float, gst_included: float, gst_rate: float,
     *        shipping: float, total: float, coupon_code: ?string,
     *        consistent: bool}
     */
    public static function invoice(array $order, array $items): array
    {
        $lines = [];
        $itemsSubtotal = 0.0;
        foreach ($items as $item) {
            $quantity = max(0, (int) ($item['quantity'] ?? 0));
            $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);
            $lineTotal = round($unitPrice * $quantity, 2);
            $itemsSubtotal += $lineTotal;
            $lines[] = [
                'name' => (string) ($item['product_name'] ?? ''),
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'line_total' => $lineTotal,
            ];
        }
        $itemsSubtotal = round($itemsSubtotal, 2);

        $subtotal = round((float) ($order['subtotal'] ?? 0), 2);
        $shipping = round((float) ($order['shipping'] ?? 0), 2);
        $total = round((float) ($order['total'] ?? 0), 2);

        // Derived, not stored (see class docblock). Never negative:
        // a negative value would mean inconsistent stored figures.
        $rawDiscount = round($subtotal + $shipping - $total, 2);
        $discount = max(0.0, $rawDiscount);
        $discounted = round($total - $shipping, 2);
        $gstIncluded = round($discounted - ($discounted / (1 + CartService::GST_RATE)), 2);

        $couponCode = $order['coupon_code'] ?? null;
        $couponCode = is_string($couponCode) && trim($couponCode) !== '' ? trim($couponCode) : null;

        return [
            'lines' => $lines,
            'items_subtotal' => $itemsSubtotal,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discounted_subtotal' => $discounted,
            'taxable_value' => round($discounted - $gstIncluded, 2),
            'gst_included' => $gstIncluded,
            'gst_rate' => CartService::GST_RATE,
            'shipping' => $shipping,
            'total' => $total,
            'coupon_code' => $couponCode,
            // Stored figures agree with each other and with the items.
            'consistent' => $rawDiscount >= 0.0
                && abs($itemsSubtotal - $subtotal) <= 0.01
                && $discounted >= 0.0,
        ];
    }
}
