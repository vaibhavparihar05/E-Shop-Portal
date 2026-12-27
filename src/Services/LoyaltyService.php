<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Pure loyalty-points logic (no DB/session access) so it is unit-testable.
 *
 * Programme rules (demo store, stated in the UI/README):
 * - Earn 5 points per ₹100 of the final order total (5%, rounded down
 *   to whole points). Points are pending while an order is in flight
 *   and credited when it is delivered; cancelling reverses them.
 * - 1 point = ₹1 off. Redemption needs at least 10 points and is
 *   capped at 20% of the after-coupon subtotal, so points can never
 *   pay for a whole order (or for shipping).
 * - Credited points expire 365 days after credit. Redemption and
 *   reversals consume the earliest-expiring lots first (FIFO), so the
 *   balance/expiry figures below are computed from the ledger lots,
 *   not from a stored counter that could drift.
 * - Expiry is computed, not cron-driven: an expired lot simply stops
 *   counting towards the balance. No "expire" ledger rows are written
 *   and no notification is sent (roadmap).
 * - A reversal/refund cycle can take the balance negative (e.g. points
 *   refunded on cancellation were spent, then an admin resurrects the
 *   order and redemption is re-applied). The deficit is carried
 *   honestly and future earnings pay it off first.
 */
final class LoyaltyService
{
    /** Points earned per rupee of order total (0.05 = 5 per ₹100). */
    public const EARN_RATE = 0.05;
    public const POINT_VALUE_INR = 1.0;
    public const MAX_REDEEM_FRACTION = 0.20;
    public const MIN_REDEEM_POINTS = 10;
    public const EXPIRY_DAYS = 365;
    public const EXPIRING_SOON_DAYS = 30;

    public const LABELS = [
        'earn' => 'Points earned',
        'redeem' => 'Points redeemed',
        'redeem_refund' => 'Redemption refunded',
        'earn_reversal' => 'Earned points reversed',
    ];

    /** Whole points earned on a final order total (rounded down). */
    public static function earnForOrderTotal(float $total): int
    {
        if ($total <= 0.0) {
            return 0;
        }
        // Tiny epsilon so ₹1,000.00 * 0.05 is 50, not 49.999… floored.
        return (int) floor($total * self::EARN_RATE + 1e-9);
    }

    /**
     * Most points redeemable against an after-coupon subtotal: the 20%
     * cap, limited by balance, and 0 when that is below the minimum.
     */
    public static function maxRedeemablePoints(float $afterCouponSubtotal, int $balance): int
    {
        if ($afterCouponSubtotal <= 0.0 || $balance < self::MIN_REDEEM_POINTS) {
            return 0;
        }
        $cap = (int) floor(
            ($afterCouponSubtotal * self::MAX_REDEEM_FRACTION) / self::POINT_VALUE_INR + 1e-9
        );
        $max = min($balance, $cap);
        return $max >= self::MIN_REDEEM_POINTS ? $max : 0;
    }

    /**
     * Resolve a redemption request. Requests above the cap/balance are
     * clamped (and flagged) rather than rejected, matching how cart
     * quantities clamp to stock; requests that cannot redeem at all
     * surface an error so checkout never silently changes the price.
     *
     * @return array{points: int, discount: float, capped: bool, error: ?string}
     */
    public static function redemption(int $requested, float $afterCouponSubtotal, int $balance): array
    {
        if ($requested <= 0) {
            return ['points' => 0, 'discount' => 0.0, 'capped' => false, 'error' => null];
        }
        $max = self::maxRedeemablePoints($afterCouponSubtotal, $balance);
        if ($max === 0) {
            $error = $balance < self::MIN_REDEEM_POINTS
                ? 'You need at least ' . self::MIN_REDEEM_POINTS . ' points to redeem.'
                : 'Points can cover at most 20% of this order, which is below the '
                    . self::MIN_REDEEM_POINTS . '-point minimum here.';
            return ['points' => 0, 'discount' => 0.0, 'capped' => false, 'error' => $error];
        }
        $points = min($requested, $max);
        if ($points < self::MIN_REDEEM_POINTS) {
            return [
                'points' => 0,
                'discount' => 0.0,
                'capped' => false,
                'error' => 'Redeem at least ' . self::MIN_REDEEM_POINTS . ' points at a time.',
            ];
        }
        return [
            'points' => $points,
            'discount' => round($points * self::POINT_VALUE_INR, 2),
            'capped' => $points < $requested,
            'error' => null,
        ];
    }

    /** When points credited at $creditedAt stop counting (Y-m-d H:i:s). */
    public static function expiryFor(DateTimeImmutable $creditedAt): string
    {
        return $creditedAt->modify('+' . self::EXPIRY_DAYS . ' days')->format('Y-m-d H:i:s');
    }

    public static function labelFor(string $type): string
    {
        return self::LABELS[$type] ?? 'Points adjustment';
    }

    /**
     * Balance and lifetime figures from ledger entries, FIFO by expiry.
     *
     * Entries carry signed points: earn/redeem_refund are positive lots
     * (with expires_at), redeem/earn_reversal are negative consumptions.
     * A consumption only draws on lots that were unexpired at that
     * moment; any excess becomes a deficit future lots pay off first.
     *
     * @param array<int, array{type?: string, points?: int|string,
     *        created_at?: ?string, expires_at?: ?string, id?: int|string}> $entries
     * @return array{balance: int, expired_points: int, expiring_soon_points: int,
     *        next_expiry: ?string, lifetime_earned: int, lifetime_redeemed: int,
     *        lifetime_refunded: int, lifetime_reversed: int, deficit: int}
     */
    public static function summarize(array $entries, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $rows = array_values($entries);
        usort($rows, static fn(array $a, array $b): int =>
            [(string) ($a['created_at'] ?? ''), (int) ($a['id'] ?? 0)]
            <=> [(string) ($b['created_at'] ?? ''), (int) ($b['id'] ?? 0)]);

        $lots = []; // list of ['remaining' => int, 'expires_at' => string]
        $deficit = 0;
        $earned = $redeemed = $refunded = $reversed = 0;

        foreach ($rows as $row) {
            $type = (string) ($row['type'] ?? '');
            $points = (int) ($row['points'] ?? 0);
            $at = self::parseTime($row['created_at'] ?? null) ?? $now;
            if ($points > 0 && in_array($type, ['earn', 'redeem_refund'], true)) {
                if ($type === 'earn') {
                    $earned += $points;
                } else {
                    $refunded += $points;
                }
                $remaining = $points;
                if ($deficit > 0) {
                    $paid = min($deficit, $remaining);
                    $deficit -= $paid;
                    $remaining -= $paid;
                }
                if ($remaining > 0) {
                    $expiry = self::parseTime($row['expires_at'] ?? null);
                    $lots[] = [
                        'remaining' => $remaining,
                        'expires_at' => $expiry !== null
                            ? $expiry->format('Y-m-d H:i:s')
                            : self::expiryFor($at),
                    ];
                }
            } elseif ($points < 0 && in_array($type, ['redeem', 'earn_reversal'], true)) {
                if ($type === 'redeem') {
                    $redeemed += -$points;
                } else {
                    $reversed += -$points;
                }
                $need = -$points;
                // Earliest-expiring unexpired lots first.
                $order = array_keys($lots);
                usort($order, static fn(int $a, int $b): int =>
                    $lots[$a]['expires_at'] <=> $lots[$b]['expires_at']);
                foreach ($order as $i) {
                    if ($need === 0) {
                        break;
                    }
                    if ($lots[$i]['remaining'] === 0
                        || $lots[$i]['expires_at'] <= $at->format('Y-m-d H:i:s')) {
                        continue; // already expired at consumption time
                    }
                    $take = min($need, $lots[$i]['remaining']);
                    $lots[$i]['remaining'] -= $take;
                    $need -= $take;
                }
                $deficit += $need;
            }
            // Unknown types / zero rows are ignored, never guessed at.
        }

        $balance = -$deficit;
        $expired = 0;
        $soon = 0;
        $nextExpiry = null;
        $soonCutoff = $now->modify('+' . self::EXPIRING_SOON_DAYS . ' days')->format('Y-m-d H:i:s');
        foreach ($lots as $lot) {
            if ($lot['remaining'] === 0) {
                continue;
            }
            if ($lot['expires_at'] <= $now->format('Y-m-d H:i:s')) {
                $expired += $lot['remaining'];
                continue;
            }
            $balance += $lot['remaining'];
            if ($lot['expires_at'] <= $soonCutoff) {
                $soon += $lot['remaining'];
            }
            if ($nextExpiry === null || $lot['expires_at'] < $nextExpiry) {
                $nextExpiry = $lot['expires_at'];
            }
        }

        return [
            'balance' => $balance,
            'expired_points' => $expired,
            'expiring_soon_points' => $soon,
            'next_expiry' => $nextExpiry,
            'lifetime_earned' => $earned,
            'lifetime_redeemed' => $redeemed,
            'lifetime_refunded' => $refunded,
            'lifetime_reversed' => $reversed,
            'deficit' => $deficit,
        ];
    }

    private static function parseTime(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
