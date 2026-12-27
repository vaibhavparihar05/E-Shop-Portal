<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ProductRepository
{
    private const SORTS = [
        'featured' => 'p.is_featured DESC, p.id DESC',
        'price_asc' => 'p.price ASC',
        'price_desc' => 'p.price DESC',
        'name_asc' => 'p.name ASC',
    ];

    public function __construct(private PDO $pdo) {}

    /** Review aggregate columns + join, shared by listing/detail queries. */
    private const REVIEW_SELECT = ', COALESCE(r.review_count, 0) AS review_count,
        COALESCE(r.review_average, 0) AS review_average';
    private const REVIEW_JOIN = ' LEFT JOIN (
            SELECT product_id, COUNT(*) AS review_count, AVG(rating) AS review_average
            FROM product_reviews GROUP BY product_id
        ) r ON r.product_id = p.id';

    public function categories(): array
    {
        return $this->pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll();
    }

    /** Categories with product counts, for the JSON API. */
    public function categoriesWithCounts(): array
    {
        return $this->pdo->query(
            'SELECT c.*, COUNT(p.id) AS product_count
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id
             GROUP BY c.id, c.name, c.slug
             ORDER BY c.name'
        )->fetchAll();
    }

    public function featured(int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.name AS category_name' . self::REVIEW_SELECT . ' FROM products p
             JOIN categories c ON c.id = p.category_id' . self::REVIEW_JOIN . '
             WHERE p.is_featured = 1 ORDER BY p.id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array{items: array, total: int} */
    public function search(?int $categoryId, string $query, string $sort, int $page, int $perPage = 9): array
    {
        $where = ['1=1'];
        $params = [];
        if ($categoryId !== null && $categoryId > 0) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = $categoryId;
        }
        if ($query !== '') {
            $where[] = '(p.name LIKE :q1 OR p.description LIKE :q2 OR p.brand LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $query . '%';
        }
        $whereSql = implode(' AND ', $where);
        $order = self::SORTS[$sort] ?? self::SORTS['featured'];

        $count = $this->pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name" . self::REVIEW_SELECT . " FROM products p
             JOIN categories c ON c.id = p.category_id" . self::REVIEW_JOIN . "
             WHERE $whereSql ORDER BY $order LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', max(0, ($page - 1) * $perPage), PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /**
     * Candidate set for relevance search: every product in the optional
     * category, capped. Ranking/typo tolerance happens in SearchService
     * (PHP) over this set — honest at demo-catalog scale, and the cap is
     * the documented limit before a real search index is needed.
     */
    public function candidates(?int $categoryId, int $limit = 1000): array
    {
        $where = '';
        $params = [];
        if ($categoryId !== null && $categoryId > 0) {
            $where = ' WHERE p.category_id = :category_id';
            $params['category_id'] = $categoryId;
        }
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.name AS category_name' . self::REVIEW_SELECT . ' FROM products p
             JOIN categories c ON c.id = p.category_id' . self::REVIEW_JOIN . $where . '
             ORDER BY p.is_featured DESC, p.id DESC LIMIT :limit'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.name AS category_name' . self::REVIEW_SELECT . ' FROM products p
             JOIN categories c ON c.id = p.category_id' . self::REVIEW_JOIN . ' WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param int[] $ids */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT p.*' . self::REVIEW_SELECT . ' FROM products p' . self::REVIEW_JOIN
            . " WHERE p.id IN ($placeholders)"
        );
        $stmt->execute(array_values($ids));
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (category_id, name, brand, description, price, stock, is_featured)
             VALUES (:category_id, :name, :brand, :description, :price, :stock, :is_featured)'
        );
        $stmt->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $data['id'] = $id;
        $stmt = $this->pdo->prepare(
            'UPDATE products SET category_id = :category_id, name = :name, brand = :brand,
             description = :description, price = :price, stock = :stock, is_featured = :is_featured
             WHERE id = :id'
        );
        $stmt->execute($data);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    }
}
