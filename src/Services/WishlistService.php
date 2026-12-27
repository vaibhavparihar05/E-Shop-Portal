<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure wishlist logic (no DB/session access) so it is unit-testable.
 * A wishlist is an ordered list of unique positive product ids, stored
 * in the session by WishlistController — no schema change needed, and
 * guests can save items before registering. Trade-off (documented in
 * README): it does not persist across devices/logins.
 */
final class WishlistService
{
    public const MAX_ITEMS = 50;

    /**
     * Coerce arbitrary session data into a clean id list:
     * positive ints only, duplicates removed, order preserved, capped.
     *
     * @param array<int, mixed> $ids
     * @return int[]
     */
    public static function normalize(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0 && !in_array($id, $clean, true)) {
                $clean[] = $id;
            }
            if (count($clean) >= self::MAX_ITEMS) {
                break;
            }
        }
        return $clean;
    }

    /** @param int[] $ids */
    public static function contains(array $ids, int $productId): bool
    {
        return in_array($productId, self::normalize($ids), true);
    }

    /**
     * Add an id (newest last). Already-saved or invalid ids and a full
     * wishlist leave the list unchanged.
     *
     * @param int[] $ids
     * @return int[]
     */
    public static function add(array $ids, int $productId): array
    {
        $ids = self::normalize($ids);
        if ($productId <= 0 || in_array($productId, $ids, true) || count($ids) >= self::MAX_ITEMS) {
            return $ids;
        }
        $ids[] = $productId;
        return $ids;
    }

    /**
     * @param int[] $ids
     * @return int[]
     */
    public static function remove(array $ids, int $productId): array
    {
        return array_values(array_filter(
            self::normalize($ids),
            static fn(int $id): bool => $id !== $productId
        ));
    }

    /**
     * Toggle membership.
     *
     * @param int[] $ids
     * @return array{ids: int[], saved: bool} saved = state after the toggle
     */
    public static function toggle(array $ids, int $productId): array
    {
        if (self::contains($ids, $productId)) {
            return ['ids' => self::remove($ids, $productId), 'saved' => false];
        }
        $next = self::add($ids, $productId);
        return ['ids' => $next, 'saved' => in_array($productId, $next, true)];
    }

    /** @param int[] $ids */
    public static function count(array $ids): int
    {
        return count(self::normalize($ids));
    }
}
