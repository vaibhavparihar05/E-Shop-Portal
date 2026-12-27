-- Migration: loyalty points (2026-12-27)
-- Apply once to an EXISTING database:
--   mysql -u root -p eshopdb < database/migrations/2026-12-27_loyalty_points.sql
-- Fresh installs already get these from database/schema.sql.
-- Note: unlike the CREATE TABLE below, the ALTER TABLE statements are
-- NOT safe to re-run (duplicate-column errors); run this file once.
--
-- Honesty: existing orders keep loyalty_state = 'none' and earn no
-- points retroactively — there is no recorded basis for backfilling
-- balances. Points start accruing from the first order placed after
-- this migration.
ALTER TABLE orders
    ADD COLUMN loyalty_points_earned INT NOT NULL DEFAULT 0,
    ADD COLUMN loyalty_points_redeemed INT NOT NULL DEFAULT 0,
    ADD COLUMN loyalty_discount DECIMAL(12,2) NOT NULL DEFAULT 0,
    ADD COLUMN loyalty_state ENUM('none', 'pending', 'earned', 'cancelled')
        NOT NULL DEFAULT 'none';

CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    type ENUM('earn', 'redeem', 'redeem_refund', 'earn_reversal') NOT NULL,
    points INT NOT NULL,
    description VARCHAR(190) NOT NULL DEFAULT '',
    expires_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_loyalty_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_loyalty_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    INDEX idx_loyalty_user_created (user_id, created_at, id),
    INDEX idx_loyalty_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
