<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure cart maths (no DB/session access) so it is unit-testable.
 * Prices are GST-inclusive (Indian retail convention): the GST component
 * is reported for transparency, not added on top.
 */
final class CartService
{
    public const GST_RATE = 0.18;
    public const FREE_SHIPPING_THRESHOLD = 999.0;
    public const SHIPPING_FEE = 79.0;

    /**
     * @param array<int, array{price: float|int|string, quantity: int}> $items
     * @return array{subtotal: float, gst_included: float, shipping: float, total: float, item_count: int}
     */
    public static function totals(array $items): array
    {
        $subtotal = 0.0;
        $count = 0;
        foreach ($items as $item) {
            $quantity = max(0, (int) $item['quantity']);
            $subtotal += (float) $item['price'] * $quantity;
            $count += $quantity;
        }
        $subtotal = round($subtotal, 2);
        $shipping = ($subtotal === 0.0 || $subtotal >= self::FREE_SHIPPING_THRESHOLD)
            ? 0.0
            : self::SHIPPING_FEE;
        return [
            'subtotal' => $subtotal,
            'gst_included' => round($subtotal - ($subtotal / (1 + self::GST_RATE)), 2),
            'shipping' => $shipping,
            'total' => round($subtotal + $shipping, 2),
            'item_count' => $count,
        ];
    }

    /** Sanitise a requested quantity against available stock. */
    public static function clampQuantity(int $requested, int $stock): int
    {
        if ($stock <= 0) {
            return 0;
        }
        return max(1, min($requested, $stock, 10));
    }
}
