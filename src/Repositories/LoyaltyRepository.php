<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\LoyaltyService;
use PDO;

/**
 * Read side of the loyalty ledger. Writes happen inside
 * OrderRepository transactions (checkout redemption, delivery credit,
 * cancellation reversal/refund) so points can never move without the
 * order change that caused them.
 */
final class LoyaltyRepository
{
    public function __construct(private PDO $pdo) {}

    /** All ledger entries for a user, oldest first (summary input). */
    public function entriesForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM loyalty_transactions
             WHERE user_id = :user_id ORDER BY created_at ASC, id ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** Balance/expiry/lifetime figures computed from the ledger lots. */
    public function summaryForUser(int $userId): array
    {
        return LoyaltyService::summarize($this->entriesForUser($userId));
    }

    public function balanceForUser(int $userId): int
    {
        return $this->summaryForUser($userId)['balance'];
    }

    /** Recent history for display, newest first. */
    public function historyForUser(int $userId, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT * FROM loyalty_transactions
             WHERE user_id = :user_id ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** Points promised on in-flight orders, credited on delivery. */
    public function pendingPointsForUser(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(loyalty_points_earned), 0) FROM orders
             WHERE user_id = :user_id AND loyalty_state = 'pending'"
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
