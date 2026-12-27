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
 *
 * Loyalty points (see LoyaltyService) redeem after the coupon, capped
 * at 20% of the after-coupon subtotal; the combined discount reduces
 * taxable value the same way. Points are earned on the final total
 * (after every discount, including shipping), credited on delivery.
 */
final class CartService
{
    public const GST_RATE = 0.18;
    public const FREE_SHIPPING_THRESHOLD = 999.0;
    public const SHIPPING_FEE = 79.0;

    /**
     * @param array<int, array{price: float|int|string, quantity: int}> $items
     * @return array{subtotal: float, discount: float, coupon_discount: float,
     *               loyalty_discount: float, loyalty_points_redeemed: int,
     *               loyalty_points_to_earn: int, loyalty_balance: int,
     *               loyalty_max_redeemable: int, loyalty_error: ?string,
     *               discounted_subtotal: float, gst_included: float, shipping: float,
     *               total: float, item_count: int,
     *               coupon_code: ?string, coupon_error: ?string}
     */
    public static function totals(
        array $items,
        ?string $couponCode = null,
        ?DateTimeImmutable $today = null,
        int $loyaltyPointsRequested = 0,
        int $loyaltyBalance = 0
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

        $afterCoupon = round($subtotal - $discount, 2);
        $redemption = LoyaltyService::redemption(
            $loyaltyPointsRequested,
            $afterCoupon,
            $loyaltyBalance
        );
        $discounted = round($afterCoupon - $redemption['discount'], 2);
        $total = round($discounted + $shipping, 2);
        return [
            'subtotal' => $subtotal,
            // Combined discount kept for existing callers/invoice maths.
            'discount' => round($discount + $redemption['discount'], 2),
            'coupon_discount' => $discount,
            'loyalty_discount' => $redemption['discount'],
            'loyalty_points_redeemed' => $redemption['points'],
            'loyalty_points_to_earn' => LoyaltyService::earnForOrderTotal($total),
            'loyalty_balance' => $loyaltyBalance,
            'loyalty_max_redeemable' => LoyaltyService::maxRedeemablePoints(
                $afterCoupon,
                $loyaltyBalance
            ),
            'loyalty_error' => $redemption['error'],
            'discounted_subtotal' => $discounted,
            'gst_included' => round($discounted - ($discounted / (1 + self::GST_RATE)), 2),
            'shipping' => $shipping,
            'total' => $total,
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
