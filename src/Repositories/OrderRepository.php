<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class OrderRepository
{
    public const STATUSES = ['placed', 'confirmed', 'shipped', 'delivered', 'cancelled'];

    public function __construct(private PDO $pdo) {}

    /**
     * Create an order + items in one transaction and decrement stock.
     * @param array<int, array{product_id:int, name:string, price:float, quantity:int}> $items
     */
    public function create(int $userId, array $items, array $totals, string $address, string $pincode, string $paymentMethod): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (user_id, subtotal, shipping, total, address, pincode, payment_method, status)
                 VALUES (:user_id, :subtotal, :shipping, :total, :address, :pincode, :payment_method, :status)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'subtotal' => $totals['subtotal'],
                'shipping' => $totals['shipping'],
                'total' => $totals['total'],
                'address' => $address,
                'pincode' => $pincode,
                'payment_method' => $paymentMethod,
                'status' => 'placed',
            ]);
            $orderId = (int) $this->pdo->lastInsertId();

            $itemStmt = $this->pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity)
                 VALUES (:order_id, :product_id, :product_name, :unit_price, :quantity)'
            );
            $stockStmt = $this->pdo->prepare(
                'UPDATE products SET stock = stock - :qty WHERE id = :id AND stock >= :qty_min'
            );
            foreach ($items as $item) {
                $itemStmt->execute([
                    'order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['name'],
                    'unit_price' => $item['price'],
                    'quantity' => $item['quantity'],
                ]);
                $stockStmt->execute(['qty' => $item['quantity'], 'qty_min' => $item['quantity'], 'id' => $item['product_id']]);
            }
            $this->pdo->commit();
            return $orderId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function forUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE user_id = :user_id ORDER BY id DESC');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function itemsFor(int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM order_items WHERE order_id = :order_id');
        $stmt->execute(['order_id' => $orderId]);
        return $stmt->fetchAll();
    }

    public function allWithCustomer(): array
    {
        return $this->pdo->query(
            'SELECT o.*, u.name AS customer_name, u.email AS customer_email
             FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC'
        )->fetchAll();
    }

    public function updateStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            return;
        }
        $stmt = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function stats(): array
    {
        $row = $this->pdo->query(
            "SELECT COUNT(*) AS orders_count,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total ELSE 0 END), 0) AS revenue
             FROM orders"
        )->fetch();
        return ['orders_count' => (int) $row['orders_count'], 'revenue' => (float) $row['revenue']];
    }
}
