<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * All review SQL. Prepared statements only, mirroring the other
 * repositories. The product_reviews table comes from database/schema.sql
 * (fresh installs) or database/migrations/2026-12-27_product_reviews.sql
 * (existing databases).
 */
final class ReviewRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Insert a review, or update the user's existing one for this product
     * (UNIQUE(product_id, user_id) — one review per customer per product).
     *
     * @return bool true when a new review was created, false when updated
     */
    public function upsert(int $productId, int $userId, int $rating, string $title, string $body): bool
    {
        $existing = $this->findByUserAndProduct($productId, $userId);
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_reviews (product_id, user_id, rating, title, body)
             VALUES (:product_id, :user_id, :rating, :title, :body)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), title = VALUES(title),
                 body = VALUES(body), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            'product_id' => $productId,
            'user_id' => $userId,
            'rating' => $rating,
            'title' => $title,
            'body' => $body,
        ]);
        return $existing === null;
    }

    public function findByUserAndProduct(int $productId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM product_reviews WHERE product_id = :product_id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['product_id' => $productId, 'user_id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array{items: array, total: int} newest first, with reviewer name */
    public function listForProduct(int $productId, int $page, int $perPage): array
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM product_reviews WHERE product_id = :product_id');
        $count->execute(['product_id' => $productId]);
        $total = (int) $count->fetchColumn();

        $stmt = $this->pdo->prepare(
            'SELECT r.*, u.name AS reviewer_name FROM product_reviews r
             JOIN users u ON u.id = r.user_id
             WHERE r.product_id = :product_id
             ORDER BY r.created_at DESC, r.id DESC LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue('product_id', $productId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', max(0, ($page - 1) * $perPage), PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array{count: int, average: float} */
    public function summaryForProduct(int $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS review_count, COALESCE(AVG(rating), 0) AS review_average
             FROM product_reviews WHERE product_id = :product_id'
        );
        $stmt->execute(['product_id' => $productId]);
        $row = $stmt->fetch() ?: ['review_count' => 0, 'review_average' => 0];
        return [
            'count' => (int) $row['review_count'],
            'average' => round((float) $row['review_average'], 1),
        ];
    }

    /**
     * Delete only when the review belongs to this user — the user_id in
     * the WHERE clause is the ownership check, so a forged id deletes
     * nothing. Returns the product id for redirecting, or null.
     */
    public function deleteOwn(int $reviewId, int $userId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT product_id FROM product_reviews WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['id' => $reviewId, 'user_id' => $userId]);
        $productId = $stmt->fetchColumn();
        if ($productId === false) {
            return null;
        }
        $delete = $this->pdo->prepare('DELETE FROM product_reviews WHERE id = :id AND user_id = :user_id');
        $delete->execute(['id' => $reviewId, 'user_id' => $userId]);
        return $delete->rowCount() > 0 ? (int) $productId : null;
    }
}
