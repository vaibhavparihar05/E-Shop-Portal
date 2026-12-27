<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Pure coupon logic (no DB/session access) so it is unit-testable.
 *
 * Coupons are config-defined in CATALOG for now — no schema change, and
 * the demo store can advertise its codes openly. Trade-off (documented
 * in README): no per-user redemption tracking or usage limits; a
 * DB-backed coupon table is the roadmap upgrade.
 *
 * Pricing order (documented choice): the discount is applied to the
 * GST-inclusive subtotal BEFORE the GST component is reported, because
 * a discount reduces the taxable value of the supply — so the reported
 * "GST included" is recomputed on the discounted amount. The
 * free-shipping threshold is evaluated on the pre-coupon subtotal, so
 * applying a coupon never takes free shipping away.
 */
final class CouponService
{
    /**
     * code => definition
     * type: 'percent' (value = % off, capped at max_discount) or
     *       'free_shipping' (waives the shipping fee)
     * min_subtotal: pre-coupon subtotal required (INR)
     * expires: last valid day, inclusive (Y-m-d)
     *
     * @var array<string, array{type: string, value: float, max_discount: float, min_subtotal: float, expires: string, description: string}>
     */
    public const CATALOG = [
        'WELCOME10' => [
            'type' => 'percent',
            'value' => 10.0,
            'max_discount' => 500.0,
            'min_subtotal' => 499.0,
            'expires' => '2027-12-31',
            'description' => '10% off up to ₹500 on orders of ₹499 or more',
        ],
        'FREESHIP' => [
            'type' => 'free_shipping',
            'value' => 0.0,
            'max_discount' => 0.0,
            'min_subtotal' => 299.0,
            'expires' => '2027-12-31',
            'description' => 'Free shipping on orders of ₹299 or more',
        ],
    ];

    /** Uppercase, trim, and drop spaces/hyphens so "welcome-10" works. */
    public static function normalizeCode(string $code): string
    {
        return strtoupper(str_replace([' ', '-'], '', trim($code)));
    }

    /**
     * Validate a code against a pre-coupon subtotal.
     *
     * @param array<string, array<string, mixed>>|null $catalog injectable for tests
     * @return array{ok: bool, code: ?string, coupon: ?array, error: ?string}
     */
    public static function validate(
        string $code,
        float $subtotal,
        ?DateTimeImmutable $today = null,
        ?array $catalog = null
    ): array {
        $catalog ??= self::CATALOG;
        $normalized = self::normalizeCode($code);
        if ($normalized === '') {
            return ['ok' => false, 'code' => null, 'coupon' => null, 'error' => 'Enter a coupon code.'];
        }
        $coupon = $catalog[$normalized] ?? null;
        if ($coupon === null) {
            return ['ok' => false, 'code' => null, 'coupon' => null, 'error' => 'That coupon code is not valid.'];
        }
        $today ??= new DateTimeImmutable('today');
        if ($today->format('Y-m-d') > (string) $coupon['expires']) {
            return ['ok' => false, 'code' => null, 'coupon' => null, 'error' => 'That coupon has expired.'];
        }
        if ($subtotal < (float) $coupon['min_subtotal']) {
            return [
                'ok' => false,
                'code' => null,
                'coupon' => null,
                'error' => 'This coupon needs a subtotal of at least ₹'
                    . number_format((float) $coupon['min_subtotal'], 2, '.', ',') . '.',
            ];
        }
        return ['ok' => true, 'code' => $normalized, 'coupon' => $coupon, 'error' => null];
    }

    /**
     * Discount amount for a validated coupon. Never exceeds the subtotal.
     *
     * @param array<string, mixed> $coupon
     */
    public static function discountFor(array $coupon, float $subtotal): float
    {
        if (($coupon['type'] ?? '') !== 'percent' || $subtotal <= 0.0) {
            return 0.0;
        }
        $discount = $subtotal * ((float) $coupon['value'] / 100.0);
        $cap = (float) ($coupon['max_discount'] ?? 0.0);
        if ($cap > 0.0) {
            $discount = min($discount, $cap);
        }
        return round(min($discount, $subtotal), 2);
    }

    /** @param array<string, mixed> $coupon */
    public static function waivesShipping(array $coupon): bool
    {
        return ($coupon['type'] ?? '') === 'free_shipping';
    }
}
