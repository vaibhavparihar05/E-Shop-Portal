<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\LoyaltyService;
use DateTimeImmutable;
use DomainException;
use PDO;

final class OrderRepository
{
    public const STATUSES = ['placed', 'confirmed', 'shipped', 'delivered', 'cancelled'];

    public function __construct(private PDO $pdo) {}

    /**
     * Create an order + items in one transaction and decrement stock.
     * Loyalty redemption is deducted in the same transaction after a
     * locked balance re-check, so two simultaneous checkouts cannot
     * spend the same points twice. Earned points stay 'pending' on
     * the order until delivery credits them (see updateStatus).
     *
     * @param array<int, array{product_id:int, name:string, price:float, quantity:int}> $items
     * @throws DomainException when the points balance no longer covers
     *         the redemption priced into $totals
     */
    public function create(int $userId, array $items, array $totals, string $address, string $pincode, string $paymentMethod): int
    {
        $pointsRedeemed = (int) ($totals['loyalty_points_redeemed'] ?? 0);
        $pointsToEarn = (int) ($totals['loyalty_points_to_earn'] ?? 0);
        $this->pdo->beginTransaction();
        try {
            if ($pointsRedeemed > 0) {
                $lock = $this->pdo->prepare(
                    'SELECT * FROM loyalty_transactions
                     WHERE user_id = :user_id ORDER BY created_at ASC, id ASC
                     FOR UPDATE'
                );
                $lock->execute(['user_id' => $userId]);
                $balance = LoyaltyService::summarize($lock->fetchAll())['balance'];
                $afterCoupon = round(
                    (float) $totals['subtotal'] - (float) ($totals['coupon_discount'] ?? 0),
                    2
                );
                $check = LoyaltyService::redemption($pointsRedeemed, $afterCoupon, $balance);
                if ($check['error'] !== null || $check['points'] !== $pointsRedeemed) {
                    throw new DomainException(
                        'Your loyalty points balance changed — please review your cart.'
                    );
                }
            }
            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (user_id, subtotal, shipping, total, address, pincode, payment_method, status,
                                     loyalty_points_earned, loyalty_points_redeemed, loyalty_discount, loyalty_state)
                 VALUES (:user_id, :subtotal, :shipping, :total, :address, :pincode, :payment_method, :status,
                         :loyalty_earned, :loyalty_redeemed, :loyalty_discount, :loyalty_state)'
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
                'loyalty_earned' => $pointsToEarn,
                'loyalty_redeemed' => $pointsRedeemed,
                'loyalty_discount' => (float) ($totals['loyalty_discount'] ?? 0),
                'loyalty_state' => ($pointsToEarn > 0 || $pointsRedeemed > 0) ? 'pending' : 'none',
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            $this->recordStatus($orderId, 'placed');
            if ($pointsRedeemed > 0) {
                $this->recordLoyalty(
                    $userId,
                    $orderId,
                    'redeem',
                    -$pointsRedeemed,
                    'Redeemed at checkout',
                    null
                );
            }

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

    /** One order with customer details, or null. Caller enforces ownership. */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.*, u.name AS customer_name, u.email AS customer_email
             FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Status-history rows for one order, oldest first. */
    public function historyFor(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, created_at FROM order_status_history
             WHERE order_id = :order_id ORDER BY created_at ASC, id ASC'
        );
        $stmt->execute(['order_id' => $orderId]);
        return $stmt->fetchAll();
    }

    /**
     * Status history for many orders in one query, grouped by order id.
     * @param int[] $orderIds
     * @return array<int, array<int, array{status: string, created_at: string}>>
     */
    public function historyForOrders(array $orderIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT order_id, status, created_at FROM order_status_history
             WHERE order_id IN ($placeholders) ORDER BY created_at ASC, id ASC"
        );
        $stmt->execute($ids);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['order_id']][] = [
                'status' => $row['status'],
                'created_at' => $row['created_at'],
            ];
        }
        return $grouped;
    }

    public function allWithCustomer(): array
    {
        return $this->pdo->query(
            'SELECT o.*, u.name AS customer_name, u.email AS customer_email
             FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC'
        )->fetchAll();
    }

    /**
     * Update an order's status and record the change in
     * order_status_history (same transaction). Re-setting the current
     * status records nothing, so the timeline never gains duplicates.
     *
     * Loyalty follows the same transaction via loyalty_state:
     * pending -> delivered credits the earned points (365-day expiry);
     * pending/earned -> cancelled refunds any redemption and reverses
     * credited points; earned -> back in flight reverses the credit
     * until delivery again; cancelled -> resurrected re-applies the
     * redemption (and re-credits on delivery). Legacy orders in state
     * 'none' never gain retroactive points.
     */
    public function updateStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            return;
        }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $order = $stmt->fetch();
            if ($order !== false && $order['status'] !== $status) {
                $update = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
                $update->execute(['status' => $status, 'id' => $id]);
                $this->recordStatus($id, $status);
                $this->applyLoyaltyTransition($order, $status);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Loyalty ledger moves for a status change; caller holds the transaction. */
    private function applyLoyaltyTransition(array $order, string $newStatus): void
    {
        $state = (string) ($order['loyalty_state'] ?? 'none');
        if ($state === 'none') {
            return;
        }
        $userId = (int) $order['user_id'];
        $orderId = (int) $order['id'];
        $earned = (int) $order['loyalty_points_earned'];
        $redeemed = (int) $order['loyalty_points_redeemed'];
        $now = new DateTimeImmutable('now');
        $newState = $state;

        if ($state === 'pending' && $newStatus === 'delivered') {
            if ($earned > 0) {
                $this->recordLoyalty($userId, $orderId, 'earn', $earned,
                    'Earned on delivered order', LoyaltyService::expiryFor($now));
            }
            $newState = 'earned';
        } elseif ($state === 'pending' && $newStatus === 'cancelled') {
            if ($redeemed > 0) {
                $this->recordLoyalty($userId, $orderId, 'redeem_refund', $redeemed,
                    'Redemption refunded — order cancelled', LoyaltyService::expiryFor($now));
            }
            $newState = 'cancelled';
        } elseif ($state === 'earned' && $newStatus === 'cancelled') {
            if ($earned > 0) {
                $this->recordLoyalty($userId, $orderId, 'earn_reversal', -$earned,
                    'Earned points reversed — order cancelled', null);
            }
            if ($redeemed > 0) {
                $this->recordLoyalty($userId, $orderId, 'redeem_refund', $redeemed,
                    'Redemption refunded — order cancelled', LoyaltyService::expiryFor($now));
            }
            $newState = 'cancelled';
        } elseif ($state === 'earned') {
            // Delivered -> back in flight: un-credit until delivered again.
            if ($earned > 0) {
                $this->recordLoyalty($userId, $orderId, 'earn_reversal', -$earned,
                    'Earned points reversed — order no longer delivered', null);
            }
            $newState = 'pending';
        } elseif ($state === 'cancelled' && $newStatus !== 'cancelled') {
            // Resurrected order: the discount is live again, so the
            // redemption is re-applied (balance may go negative if the
            // refund was already spent — carried honestly, see
            // LoyaltyService). Delivery re-credits the earned points.
            if ($redeemed > 0) {
                $this->recordLoyalty($userId, $orderId, 'redeem', -$redeemed,
                    'Redemption re-applied — order restored', null);
            }
            if ($newStatus === 'delivered') {
                if ($earned > 0) {
                    $this->recordLoyalty($userId, $orderId, 'earn', $earned,
                        'Earned on delivered order', LoyaltyService::expiryFor($now));
                }
                $newState = 'earned';
            } else {
                $newState = 'pending';
            }
        }

        if ($newState !== $state) {
            $stmt = $this->pdo->prepare(
                'UPDATE orders SET loyalty_state = :state WHERE id = :id'
            );
            $stmt->execute(['state' => $newState, 'id' => $orderId]);
        }
    }

    private function recordLoyalty(
        int $userId,
        int $orderId,
        string $type,
        int $points,
        string $description,
        ?string $expiresAt
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO loyalty_transactions
                (user_id, order_id, type, points, description, expires_at)
             VALUES (:user_id, :order_id, :type, :points, :description, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'order_id' => $orderId,
            'type' => $type,
            'points' => $points,
            'description' => $description,
            'expires_at' => $expiresAt,
        ]);
    }

    private function recordStatus(int $orderId, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO order_status_history (order_id, status) VALUES (:order_id, :status)'
        );
        $stmt->execute(['order_id' => $orderId, 'status' => $status]);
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
