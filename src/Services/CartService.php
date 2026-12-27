<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Pure cart maths (no DB/session access) so it is unit-testable.
 * Prices are GST-inclusive (Indian retail convention): the GST component
 * is reported for transparency, not added on top.
 *
 * Coupon order of operations (see CouponService): free-shipping
 * threshold on the pre-coupon subtotal, discount applied before the
 * GST component is reported (discount reduces taxable value), shipping
 * added last (waived by a free-shipping coupon).
 */
final class CartService
{
    public const GST_RATE = 0.18;
    public const FREE_SHIPPING_THRESHOLD = 999.0;
    public const SHIPPING_FEE = 79.0;

    /**
     * @param array<int, array{price: float|int|string, quantity: int}> $items
     * @return array{subtotal: float, discount: float, discounted_subtotal: float,
     *               gst_included: float, shipping: float, total: float, item_count: int,
     *               coupon_code: ?string, coupon_error: ?string}
     */
    public static function totals(
        array $items,
        ?string $couponCode = null,
        ?DateTimeImmutable $today = null
    ): array {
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

        $discount = 0.0;
        $appliedCode = null;
        $couponError = null;
        if ($couponCode !== null && CouponService::normalizeCode($couponCode) !== '') {
            $result = CouponService::validate($couponCode, $subtotal, $today);
            if ($result['ok'] && $result['coupon'] !== null) {
                $appliedCode = $result['code'];
                $discount = CouponService::discountFor($result['coupon'], $subtotal);
                if (CouponService::waivesShipping($result['coupon'])) {
                    $shipping = 0.0;
                }
            } else {
                // e.g. cart shrank below the coupon's minimum after applying
                $couponError = $result['error'];
            }
        }

        $discounted = round($subtotal - $discount, 2);
        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discounted_subtotal' => $discounted,
            'gst_included' => round($discounted - ($discounted / (1 + self::GST_RATE)), 2),
            'shipping' => $shipping,
            'total' => round($discounted + $shipping, 2),
            'item_count' => $count,
            'coupon_code' => $appliedCode,
            'coupon_error' => $couponError,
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
