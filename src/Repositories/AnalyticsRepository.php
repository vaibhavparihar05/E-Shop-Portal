<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * Bounded raw-row fetches for the admin dashboard. Aggregation lives
 * in AnalyticsService (pure, unit-tested); this class only runs
 * prepared queries. Windows are capped so the dashboard never scans
 * unbounded history at demo scale.
 */
final class AnalyticsRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Orders placed in the last $days days (including today), newest
     * first, capped. $today is injectable for determinism in tests of
     * the service layer; production passes the server date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ordersInWindow(int $days, string $today): array
    {
        $days = max(1, min(90, $days));
        // Window bounds computed in PHP: native prepares (emulation off)
        // do not accept placeholders inside INTERVAL expressions.
        // days-1 so a 7-day window is today + previous 6 days.
        $end = new \DateTimeImmutable($today);
        $start = $end->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $stmt = $this->pdo->prepare(
            'SELECT id, subtotal, shipping, total, loyalty_discount, status, created_at
             FROM orders
             WHERE created_at >= :start
               AND created_at < DATE_ADD(:today, INTERVAL 1 DAY)
             ORDER BY id DESC
             LIMIT 5000'
        );
        $stmt->bindValue('start', $start);
        $stmt->bindValue('today', $today);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * All orders (status + money columns) for all-time headline and
     * status counts, capped. Demo-scale assumption, stated in README.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allOrdersSummary(): array
    {
        return $this->pdo->query(
            'SELECT subtotal, shipping, total, loyalty_discount, status, created_at
             FROM orders ORDER BY id DESC LIMIT 5000'
        )->fetchAll();
    }

    /**
     * Order items with their order's status, for top-products ranking.
     *
     * @return array<int, array<string, mixed>>
     */
    public function itemsWithStatus(): array
    {
        return $this->pdo->query(
            'SELECT oi.product_name, oi.unit_price, oi.quantity, o.status
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             ORDER BY oi.id DESC
             LIMIT 10000'
        )->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function lowStockProducts(int $threshold): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, stock FROM products
             WHERE stock <= :threshold
             ORDER BY stock ASC, name ASC
             LIMIT 50'
        );
        $stmt->bindValue('threshold', $threshold, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return int[] raw review ratings */
    public function reviewRatings(): array
    {
        $rows = $this->pdo->query(
            'SELECT rating FROM product_reviews ORDER BY id DESC LIMIT 10000'
        )->fetchAll();
        return array_map(static fn(array $row): int => (int) $row['rating'], $rows);
    }
}
