-- Migration: order status history (2026-12-27)
-- Apply once to an EXISTING database:
--   mysql -u root -p eshopdb < database/migrations/2026-12-27_order_status_history.sql
-- Fresh installs already get this table from database/schema.sql.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS and the backfill only
-- inserts a 'placed' row where none exists yet.
--
-- Backfill honesty: existing orders only ever recorded created_at, so
-- only their 'placed' step gets a timestamp. Later steps (confirmed/
-- shipped/delivered/cancelled) have no recorded time and none is
-- invented; the tracking timeline shows them without a timestamp
-- until a future status change is recorded here.
CREATE TABLE IF NOT EXISTS order_status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    status ENUM('placed', 'confirmed', 'shipped', 'delivered', 'cancelled') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_status_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_status_history_order (order_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO order_status_history (order_id, status, created_at)
SELECT o.id, 'placed', o.created_at
FROM orders o
WHERE NOT EXISTS (
    SELECT 1 FROM order_status_history h
    WHERE h.order_id = o.id AND h.status = 'placed'
);
