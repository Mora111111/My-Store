ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS tracking_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS courier_reference VARCHAR(120) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS guest_email VARCHAR(255) DEFAULT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uniq_orders_tracking_token (tracking_token),
    ADD INDEX IF NOT EXISTS idx_orders_guest_coupon (user_id, phone, coupon_code);

UPDATE orders SET tracking_token = LOWER(HEX(RANDOM_BYTES(32))) WHERE tracking_token IS NULL OR tracking_token = '';

ALTER TABLE order_email_outbox MODIFY COLUMN user_id INT DEFAULT NULL;
