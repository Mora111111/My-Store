<?php

final class Schema {
    private static array $tables = [];

    public static function allowsDdl(): bool {
        return !defined('DB_RUNTIME_DDL') || DB_RUNTIME_DDL || PHP_SAPI === 'cli' && defined('STORE_MIGRATION');
    }

    public static function table(PDO $db, string $name, string $definition): void {
        if (isset(self::$tables[$name])) {
            return;
        }

        $query = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $query->execute([$name]);
        if ($query->fetchColumn() === false) {
            if (!self::allowsDdl() || $db->inTransaction()) {
                throw new RuntimeException('Store schema migration is required');
            }
            $db->exec($definition);
        }
        self::$tables[$name] = true;
    }

    public static function columns(PDO $db, string $table, array $definitions): void {
        $existing = $db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($definitions as $column => $definition) {
            if (!in_array($column, $existing, true)) {
                self::add($db, "ALTER TABLE `$table` ADD COLUMN `$column` $definition", 1060);
            }
        }
    }

    public static function ensureSubscriptionNotices(PDO $db): void {
        self::table($db, 'subscription_notices', "CREATE TABLE IF NOT EXISTS subscription_notices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cycle_key VARCHAR(40) NOT NULL,
    notice_type VARCHAR(32) NOT NULL,
    recipient_email VARCHAR(255) NOT NULL,
    locale VARCHAR(5) NOT NULL DEFAULT 'ar',
    subject VARCHAR(255) NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    body_text TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL DEFAULT NULL,
    scheduled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_sub_notice_dedupe (cycle_key, notice_type, recipient_email),
    KEY idx_sub_notice_queue (status, scheduled_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    public static function userSecurityColumns(): array {
        return [
            'session_version' => 'BIGINT UNSIGNED NOT NULL DEFAULT 1',
            'google_subject' => 'VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
            'email_verified_at' => 'DATETIME DEFAULT NULL',
            'admin_permissions' => 'TEXT NULL DEFAULT NULL',
        ];
    }

    public static function orderCouponColumns(): array {
        return [
            'applied_coupon_ids' => 'JSON DEFAULT NULL',
            'coupon_usage_restored' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
    }

    public static function ensureProductCatalogSchema(PDO $db): void {
        self::columns($db, 'products', ['brand' => 'VARCHAR(100) NULL DEFAULT NULL']);
        if (!$db->query("SHOW INDEX FROM products WHERE Key_name = 'idx_products_brand'")->fetchColumn()) {
            self::add($db, 'ALTER TABLE products ADD INDEX idx_products_brand (brand)', 1061);
        }
    }

    public static function backfillBranches(PDO $db): void {
        $db->beginTransaction();
        try {
            $db->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn();
            $db->exec("INSERT INTO branches (name_ar, name_en, is_default)
                SELECT 'الفرع الرئيسي', 'Main Branch', 1 WHERE NOT EXISTS (SELECT 1 FROM branches WHERE is_default = 1)");
            $branch = (new Branch($db))->defaultId(true);
            $db->prepare('INSERT IGNORE INTO branch_product_stock (branch_id, product_id, stock)
                SELECT ?, id, stock FROM products')->execute([$branch]);
            $db->prepare('UPDATE orders SET branch_id = ? WHERE branch_id IS NULL')->execute([$branch]);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function backfillOrderItems(PDO $db): void {
        (new Branch($db))->transaction(static function () use ($db): void {
            $db->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn();
            $last = 0;
            $batch = $db->prepare('SELECT o.* FROM orders o WHERE o.id > ? AND o.channel = ?
                AND NOT EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id) ORDER BY o.id LIMIT 200');
            do {
                $batch->execute([$last, 'online']);
                $orders = $batch->fetchAll();
                foreach ($orders as $order) {
                    $last = (int)$order['id'];
                    SalesLedger::recordOrderItems($db, $last, $order + ['historical' => true], Order::productItems($order));
                }
            } while (count($orders) === 200);
        });
    }

    public static function marketingColumns(): array {
        return [
            'meta_pixel_id' => 'VARCHAR(32) NULL DEFAULT NULL',
            'tiktok_pixel_id' => 'VARCHAR(40) NULL DEFAULT NULL',
            'ga_measurement_id' => 'VARCHAR(32) NULL DEFAULT NULL',
            'whatsapp_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'whatsapp_number' => 'VARCHAR(20) NULL DEFAULT NULL',
            'whatsapp_message_ar' => 'VARCHAR(200) NULL DEFAULT NULL',
            'whatsapp_message_en' => 'VARCHAR(200) NULL DEFAULT NULL',
        ];
    }

    public static function ensureSettingsContentColumns(PDO $db): void {
        $definitions = Setting::featureColumns() + Setting::returnColumns() + Setting::promoColumns() + self::marketingColumns();
        $definitions += [
            'store_type' => "VARCHAR(32) NOT NULL DEFAULT 'general'",
            'variants_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        $definitions['free_shipping_threshold'] = 'DECIMAL(12,2) NULL DEFAULT NULL';
        self::table($db, 'order_email_outbox', "CREATE TABLE IF NOT EXISTS order_email_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    user_id INT NOT NULL,
    recipient_email VARCHAR(255) NOT NULL,
    locale VARCHAR(5) NOT NULL DEFAULT 'ar',
    event_key VARCHAR(40) NOT NULL,
    dedupe_key VARCHAR(80) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    body_text TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL DEFAULT NULL,
    scheduled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_order_email_dedupe (dedupe_key),
    KEY idx_order_email_queue (status, scheduled_at, id),
    KEY idx_order_email_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        self::table($db, 'shipping_zones', "CREATE TABLE IF NOT EXISTS shipping_zones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    free_shipping_threshold DECIMAL(12,2) NULL DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_shipping_zones_active_order (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        self::table($db, 'admin_audit_logs', "CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT NULL,
    actor_name VARCHAR(150) NOT NULL,
    actor_email VARCHAR(255) NOT NULL DEFAULT '',
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id INT NULL,
    branch_id INT NULL,
    details JSON NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_created (created_at),
    KEY idx_audit_actor (actor_id, created_at),
    KEY idx_audit_entity (entity_type, created_at),
    KEY idx_audit_branch (branch_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        foreach (Setting::heroColumns() + Setting::pageColumns() as $column => [, $maxLength, $multiline]) {
            $definitions[$column] = $multiline ? 'TEXT NULL' : "VARCHAR($maxLength) NULL";
        }
        self::columns($db, 'settings', $definitions);
        if (PHP_SAPI === 'cli' && defined('STORE_MIGRATION')) {
            self::columns($db, 'cashier_shifts', ['cash_refunds_total' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER cash_out_total']);
        }
        self::table($db, 'brand_logos', "CREATE TABLE IF NOT EXISTS brand_logos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL DEFAULT '',
            image_url VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        self::table($db, 'store_services', "CREATE TABLE IF NOT EXISTS store_services (
            id INT AUTO_INCREMENT PRIMARY KEY,
            icon VARCHAR(64) NOT NULL DEFAULT 'fa-star',
            title_ar VARCHAR(160) NOT NULL,
            title_en VARCHAR(160) NOT NULL,
            description_ar VARCHAR(500) NOT NULL DEFAULT '',
            description_en VARCHAR(500) NOT NULL DEFAULT '',
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    public static function add(PDO $db, string $statement, int $duplicate): void {
        if (!self::allowsDdl() || $db->inTransaction()) {
            throw new RuntimeException('Store schema migration is required');
        }
        try {
            $db->exec($statement);
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) !== $duplicate) {
                throw $error;
            }
        }
    }
}
