SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS elogin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255) NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'user',
    is_banned TINYINT(1) NOT NULL DEFAULT 0,
    failed_attempts INT NOT NULL DEFAULT 0,
    lockout_until DATETIME NULL,
    preferred_lang VARCHAR(5) NOT NULL DEFAULT 'ar',
    session_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    google_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    email_verified_at DATETIME DEFAULT NULL,
    admin_permissions TEXT NULL DEFAULT NULL,
    branch_id INT NULL DEFAULT NULL,
    UNIQUE KEY uniq_elogin_email (email),
    UNIQUE KEY uniq_elogin_google_subject (google_subject),
    KEY idx_elogin_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS branches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(160) NOT NULL,
    name_en VARCHAR(160) NOT NULL,
    address_ar VARCHAR(255) NOT NULL DEFAULT '',
    address_en VARCHAR(255) NOT NULL DEFAULT '',
    phone VARCHAR(40) NOT NULL DEFAULT '',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_version BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    purpose VARCHAR(20) NOT NULL DEFAULT 'recovery',
    UNIQUE KEY uniq_password_reset_token (token_hash),
    KEY idx_password_reset_user_expiry (user_id, expires_at),
    KEY idx_password_reset_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    session_version BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS security_budgets (
    scope VARCHAR(32) NOT NULL,
    actor CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    period BIGINT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 1,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (scope, actor, period),
    KEY idx_security_budget_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS admin_totp_steps (
    secret_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    last_step BIGINT UNSIGNED NOT NULL,
    admin_id INT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    title_en VARCHAR(255) NULL,
    description TEXT NULL,
    description_en TEXT NULL,
    price DECIMAL(10,2) NOT NULL,
    old_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    category_class VARCHAR(50) NOT NULL,
    image_url VARCHAR(255) NOT NULL,
    image_2 VARCHAR(255) NULL,
    image_3 VARCHAR(255) NULL,
    image_4 VARCHAR(255) NULL,
    quantity INT NOT NULL DEFAULT 0,
    rating DECIMAL(3,1) NOT NULL DEFAULT 5.0,
    stock INT GENERATED ALWAYS AS (quantity) VIRTUAL,
    brand VARCHAR(100) NULL DEFAULT NULL,
    cost_price DECIMAL(10,2) NULL DEFAULT NULL,
    KEY idx_products_category (category_class, id),
    KEY idx_products_quantity (quantity, id),
    KEY idx_products_rating (rating, id),
    KEY idx_products_brand (brand)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS branch_product_stock (
    branch_id INT NOT NULL,
    product_id INT NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (branch_id, product_id),
    INDEX idx_branch_stock_product (product_id),
    CONSTRAINT chk_branch_stock_nonnegative CHECK (stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS variant_attributes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name_ar VARCHAR(100) NOT NULL,
    name_en VARCHAR(100) NOT NULL,
    display_type VARCHAR(20) NOT NULL DEFAULT 'button',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS variant_attribute_values (
    id INT AUTO_INCREMENT PRIMARY KEY,
    attribute_id INT NOT NULL,
    value_ar VARCHAR(100) NOT NULL,
    value_en VARCHAR(100) NOT NULL,
    color_hex VARCHAR(7) NULL DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_vav_attr (attribute_id, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS product_variants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    sku VARCHAR(80) NULL DEFAULT NULL,
    label_ar VARCHAR(255) NOT NULL,
    label_en VARCHAR(255) NOT NULL,
    option_signature VARCHAR(255) NOT NULL,
    options_json JSON NOT NULL,
    price DECIMAL(10,2) NULL DEFAULT NULL,
    stock INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    cost_price DECIMAL(10,2) NULL DEFAULT NULL,
    UNIQUE KEY uniq_product_variant_sig (product_id, option_signature),
    KEY idx_product_variants_product (product_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS branch_variant_stock (
    branch_id INT NOT NULL,
    variant_id INT NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (branch_id, variant_id),
    KEY idx_bvs_variant (variant_id),
    CONSTRAINT chk_bvs_nonnegative CHECK (stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    address_line1 TEXT NOT NULL,
    address_line2 TEXT NULL,
    city VARCHAR(50) NOT NULL,
    governorate VARCHAR(50) NOT NULL,
    zip_code VARCHAR(10) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'قيد المراجعة',
    total_price DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    coupon_code VARCHAR(100) NULL,
    products LONGTEXT NOT NULL,
    payment_method VARCHAR(20) NOT NULL DEFAULT 'cod',
    payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    transaction_id VARCHAR(255) NULL,
    settlement_currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    delivery_verified_at DATETIME DEFAULT NULL,
    delivery_verified_by INT DEFAULT NULL,
    delivery_code_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    delivery_locked_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
    delivery_code_expires_at BIGINT UNSIGNED DEFAULT NULL,
    delivery_code VARCHAR(16) NULL,
    admin_message TEXT NULL,
    user_hidden TINYINT(1) NOT NULL DEFAULT 0,
    admin_hidden TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    applied_coupon_ids JSON DEFAULT NULL,
    coupon_usage_restored TINYINT(1) NOT NULL DEFAULT 0,
    branch_id INT NULL DEFAULT NULL,
    channel VARCHAR(16) NOT NULL DEFAULT 'online',
    shift_id BIGINT UNSIGNED NULL DEFAULT NULL,
    cashier_id INT NULL DEFAULT NULL,
    pos_idempotency_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    provider_refund_reference VARCHAR(128) DEFAULT NULL,
    tracking_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    courier_reference VARCHAR(120) DEFAULT NULL,
    guest_email VARCHAR(255) DEFAULT NULL,
    UNIQUE KEY orders_delivery_code_unique (delivery_code),
    KEY idx_orders_user_visible (user_id, user_hidden, created_at),
    KEY idx_orders_user_pending (user_id, status, payment_status),
    KEY idx_orders_admin_created (admin_hidden, created_at),
    KEY idx_orders_reclaim (status, payment_status, admin_hidden, created_at),
    KEY idx_orders_branch_created (branch_id, created_at),
    UNIQUE KEY idx_orders_pos_request (shift_id, pos_idempotency_key),
    KEY idx_orders_channel_created (channel, created_at),
    KEY idx_orders_shift (shift_id),
    UNIQUE KEY uniq_orders_tracking_token (tracking_token),
    KEY idx_orders_guest_coupon (user_id, phone, coupon_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

UPDATE orders SET tracking_token = LOWER(HEX(RANDOM_BYTES(32))) WHERE tracking_token IS NULL OR tracking_token = '';

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    branch_id INT NULL DEFAULT NULL,
    shift_id BIGINT UNSIGNED NULL DEFAULT NULL,
    cashier_id INT NULL DEFAULT NULL,
    channel VARCHAR(16) NOT NULL DEFAULT 'online',
    payment_method VARCHAR(24) NOT NULL DEFAULT 'cod',
    product_id INT NULL DEFAULT NULL,
    variant_id INT NULL DEFAULT NULL,
    sku VARCHAR(80) NULL DEFAULT NULL,
    title_ar VARCHAR(255) NOT NULL,
    title_en VARCHAR(255) NOT NULL DEFAULT '',
    variant_label_ar VARCHAR(255) NULL DEFAULT NULL,
    variant_label_en VARCHAR(255) NULL DEFAULT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,2) NULL DEFAULT NULL,
    line_total DECIMAL(12,2) NOT NULL,
    line_profit DECIMAL(12,2) NULL DEFAULT NULL,
    sold_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_sold (sold_at, id),
    KEY idx_order_items_branch_sold (branch_id, sold_at),
    KEY idx_order_items_shift (shift_id, sold_at),
    KEY idx_order_items_product (product_id, sold_at),
    KEY idx_order_items_cashier (cashier_id, sold_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cashier_shifts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    user_id INT NOT NULL,
    user_name VARCHAR(150) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    close_mode VARCHAR(16) NOT NULL DEFAULT 'blind',
    opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_sales_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    card_sales_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    wallet_sales_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_in_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_out_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cash_refunds_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    expected_cash DECIMAL(12,2) NULL DEFAULT NULL,
    actual_cash DECIMAL(12,2) NULL DEFAULT NULL,
    variance DECIMAL(12,2) NULL DEFAULT NULL,
    sales_count INT UNSIGNED NOT NULL DEFAULT 0,
    items_sold_count INT UNSIGNED NOT NULL DEFAULT 0,
    opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL DEFAULT NULL,
    close_note VARCHAR(500) NULL DEFAULT NULL,
    KEY idx_shifts_branch_status (branch_id, status, opened_at),
    KEY idx_shifts_user_status (user_id, status, opened_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS shift_cash_movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shift_id BIGINT UNSIGNED NOT NULL,
    branch_id INT NOT NULL,
    user_id INT NOT NULL,
    movement_type VARCHAR(16) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_shift_movements_shift (shift_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS shift_audit_notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shift_id BIGINT UNSIGNED NOT NULL,
    author_id INT NOT NULL,
    author_name VARCHAR(150) NOT NULL,
    note VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_shift_notes_shift (shift_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payment_attempts (
    order_id INT NOT NULL PRIMARY KEY,
    provider_order_id BIGINT UNSIGNED DEFAULT NULL,
    merchant_reference VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    integration_id BIGINT UNSIGNED NOT NULL,
    test_mode TINYINT(1) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    wallet_started TINYINT(1) NOT NULL DEFAULT 0,
    redirect_url TEXT DEFAULT NULL,
    UNIQUE KEY uniq_payment_provider_order (provider_order_id),
    UNIQUE KEY uniq_payment_merchant_reference (merchant_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payment_events (
    provider_transaction_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    provider_order_id BIGINT UNSIGNED NOT NULL,
    order_id INT DEFAULT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    integration_id BIGINT UNSIGNED NOT NULL,
    outcome VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reconciliation_reason VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_event_review (reconciliation_reason, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS return_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_code VARCHAR(32) NOT NULL UNIQUE,
    order_id INT NOT NULL,
    branch_id INT NOT NULL,
    user_id INT NULL DEFAULT NULL,
    source_channel VARCHAR(16) NOT NULL DEFAULT 'online',
    request_type VARCHAR(16) NOT NULL DEFAULT 'refund',
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    reason VARCHAR(500) NOT NULL,
    admin_note VARCHAR(500) NULL DEFAULT NULL,
    restock_items TINYINT(1) NOT NULL DEFAULT 1,
    refund_method VARCHAR(24) NULL DEFAULT NULL,
    refund_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cost_recovered DECIMAL(12,2) NULL DEFAULT NULL,
    shift_id BIGINT UNSIGNED NULL DEFAULT NULL,
    processed_by INT NULL DEFAULT NULL,
    processed_by_name VARCHAR(150) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL DEFAULT NULL,
    provider_refund_reference VARCHAR(128) DEFAULT NULL,
    KEY idx_returns_order (order_id, status),
    KEY idx_returns_branch_status (branch_id, status, created_at),
    KEY idx_returns_shift (shift_id, status),
    KEY idx_returns_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS return_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    product_id INT NULL DEFAULT NULL,
    variant_id INT NULL DEFAULT NULL,
    sku VARCHAR(80) NULL DEFAULT NULL,
    title_ar VARCHAR(255) NOT NULL,
    title_en VARCHAR(255) NOT NULL DEFAULT '',
    variant_label_ar VARCHAR(255) NULL DEFAULT NULL,
    variant_label_en VARCHAR(255) NULL DEFAULT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,2) NULL DEFAULT NULL,
    line_refund DECIMAL(12,2) NOT NULL,
    line_cost DECIMAL(12,2) NULL DEFAULT NULL,
    restocked TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_return_items_return (return_id),
    KEY idx_return_items_order_item (order_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    about_text TEXT NOT NULL,
    phone1 VARCHAR(20) NOT NULL DEFAULT '',
    phone2 VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(100) NOT NULL DEFAULT '',
    address VARCHAR(255) NOT NULL DEFAULT '',
    address_en VARCHAR(255) NULL,
    facebook_link VARCHAR(255) NOT NULL DEFAULT '',
    shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    global_discount DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
    enable_online_payment TINYINT(1) NOT NULL DEFAULT 0,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Africa/Cairo',
    slider_mode VARCHAR(20) NOT NULL DEFAULT 'featured',
    store_name_ar VARCHAR(150) DEFAULT 'MY Store',
    store_name_en VARCHAR(150) DEFAULT 'MY Store',
    store_logo VARCHAR(255) DEFAULT 'images/logos/logo.png',
    store_favicon VARCHAR(255) DEFAULT 'images/icons/shopping-cart_head.png',
    primary_color VARCHAR(20) DEFAULT '#1a8fb8',
    currency_ar VARCHAR(20) DEFAULT 'ج.م',
    currency_en VARCHAR(20) DEFAULT 'EGP',
    seed_legacy_categories TINYINT(1) NOT NULL DEFAULT 0,
    hero_landing_eyebrow_ar VARCHAR(100) NULL,
    hero_landing_eyebrow_en VARCHAR(100) NULL,
    hero_landing_title_start_ar VARCHAR(150) NULL,
    hero_landing_title_start_en VARCHAR(150) NULL,
    hero_landing_title_highlight_ar VARCHAR(120) NULL,
    hero_landing_title_highlight_en VARCHAR(120) NULL,
    hero_landing_title_end_ar VARCHAR(150) NULL,
    hero_landing_title_end_en VARCHAR(150) NULL,
    hero_landing_description_ar TEXT NULL,
    hero_landing_description_en TEXT NULL,
    hero_store_title_ar VARCHAR(150) NULL,
    hero_store_title_en VARCHAR(150) NULL,
    hero_store_subtitle_ar VARCHAR(150) NULL,
    hero_store_subtitle_en VARCHAR(150) NULL,
    hero_store_description_ar VARCHAR(400) NULL,
    hero_store_description_en VARCHAR(400) NULL,
    hero_store_tagline_ar VARCHAR(300) NULL,
    hero_store_tagline_en VARCHAR(300) NULL,
    promo_banner_enabled TINYINT(1) NOT NULL DEFAULT 1,
    promo_banner_category VARCHAR(120) NULL,
    promo_banner_badge_ar VARCHAR(100) NULL,
    promo_banner_badge_en VARCHAR(100) NULL,
    promo_banner_title_ar VARCHAR(200) NULL,
    promo_banner_title_en VARCHAR(200) NULL,
    promo_banner_text_ar VARCHAR(400) NULL,
    promo_banner_text_en VARCHAR(400) NULL,
    promo_banner_cta_ar VARCHAR(100) NULL,
    promo_banner_cta_en VARCHAR(100) NULL,
    brands_enabled TINYINT(1) NOT NULL DEFAULT 1,
    services_enabled TINYINT(1) NOT NULL DEFAULT 1,
    about_enabled TINYINT(1) NOT NULL DEFAULT 1,
    about_partners_enabled TINYINT(1) NOT NULL DEFAULT 1,
    services_title_ar VARCHAR(160) NULL,
    services_title_en VARCHAR(160) NULL,
    services_intro_ar TEXT NULL,
    services_intro_en TEXT NULL,
    services_cta_ar VARCHAR(100) NULL,
    services_cta_en VARCHAR(100) NULL,
    about_title_ar VARCHAR(160) NULL,
    about_title_en VARCHAR(160) NULL,
    about_brand_ar VARCHAR(150) NULL,
    about_brand_en VARCHAR(150) NULL,
    about_story_1_ar TEXT NULL,
    about_story_1_en TEXT NULL,
    about_story_2_ar TEXT NULL,
    about_story_2_en TEXT NULL,
    about_story_3_ar TEXT NULL,
    about_story_3_en TEXT NULL,
    about_story_4_ar TEXT NULL,
    about_story_4_en TEXT NULL,
    about_partners_title_ar VARCHAR(160) NULL,
    about_partners_title_en VARCHAR(160) NULL,
    about_partners_1_name_ar VARCHAR(120) NULL,
    about_partners_1_name_en VARCHAR(120) NULL,
    about_partners_1_role_ar VARCHAR(160) NULL,
    about_partners_1_role_en VARCHAR(160) NULL,
    about_partners_1_description_ar TEXT NULL,
    about_partners_1_description_en TEXT NULL,
    about_partners_2_name_ar VARCHAR(120) NULL,
    about_partners_2_name_en VARCHAR(120) NULL,
    about_partners_2_role_ar VARCHAR(160) NULL,
    about_partners_2_role_en VARCHAR(160) NULL,
    about_partners_2_description_ar TEXT NULL,
    about_partners_2_description_en TEXT NULL,
    about_partners_3_name_ar VARCHAR(120) NULL,
    about_partners_3_name_en VARCHAR(120) NULL,
    about_partners_3_role_ar VARCHAR(160) NULL,
    about_partners_3_role_en VARCHAR(160) NULL,
    about_partners_3_description_ar TEXT NULL,
    about_partners_3_description_en TEXT NULL,
    about_partners_4_name_ar VARCHAR(120) NULL,
    about_partners_4_name_en VARCHAR(120) NULL,
    about_partners_4_role_ar VARCHAR(160) NULL,
    about_partners_4_role_en VARCHAR(160) NULL,
    about_partners_4_description_ar TEXT NULL,
    about_partners_4_description_en TEXT NULL,
    meta_pixel_id VARCHAR(32) NULL DEFAULT NULL,
    tiktok_pixel_id VARCHAR(40) NULL DEFAULT NULL,
    ga_measurement_id VARCHAR(32) NULL DEFAULT NULL,
    whatsapp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    whatsapp_number VARCHAR(20) NULL DEFAULT NULL,
    whatsapp_message_ar VARCHAR(200) NULL DEFAULT NULL,
    whatsapp_message_en VARCHAR(200) NULL DEFAULT NULL,
    free_shipping_threshold DECIMAL(12,2) NULL DEFAULT NULL,
    store_type VARCHAR(32) NOT NULL DEFAULT 'general',
    variants_enabled TINYINT(1) NOT NULL DEFAULT 0,
    order_emails_enabled TINYINT(1) NOT NULL DEFAULT 1,
    shift_close_mode VARCHAR(16) NOT NULL DEFAULT 'blind',
    returns_enabled TINYINT(1) NOT NULL DEFAULT 1,
    return_window_days SMALLINT UNSIGNED NOT NULL DEFAULT 14
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS order_email_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    user_id INT DEFAULT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS subscription_notices (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS shipping_zones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name_ar VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    free_shipping_threshold DECIMAL(12,2) NULL DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_shipping_zones_active_order (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS admin_audit_logs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS brand_logos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL DEFAULT '',
    image_url VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS store_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    icon VARCHAR(64) NOT NULL DEFAULT 'fa-star',
    title_ar VARCHAR(160) NOT NULL,
    title_en VARCHAR(160) NOT NULL,
    description_ar VARCHAR(500) NOT NULL DEFAULT '',
    description_en VARCHAR(500) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(120) NOT NULL UNIQUE,
    name_ar VARCHAR(150) NOT NULL,
    name_en VARCHAR(150) NOT NULL,
    icon VARCHAR(100) DEFAULT 'fa-solid fa-tag',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_categories_active_sort (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS coupons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(100) NOT NULL,
    discount_type VARCHAR(20) NOT NULL DEFAULT 'percentage',
    discount_value DECIMAL(10,2) NOT NULL,
    target_type VARCHAR(20) NOT NULL DEFAULT 'all',
    target_product_id INT NULL,
    show_strikethrough TINYINT(1) NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    expires_at BIGINT UNSIGNED DEFAULT NULL,
    max_uses INT UNSIGNED DEFAULT NULL,
    used_count INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_coupons_code (code),
    KEY idx_coupons_active_offer (status, show_strikethrough, discount_value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_favorites_user_product (user_id, product_id),
    KEY idx_favorites_user_created (user_id, created_at),
    KEY idx_favorites_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL DEFAULT 'order',
    reference_id INT NULL,
    title_ar VARCHAR(255) NOT NULL,
    title_en VARCHAR(255) NOT NULL,
    message_ar TEXT NULL,
    message_en TEXT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_read (user_id, is_read, created_at),
    KEY idx_notif_user_recent (user_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    subject VARCHAR(255) DEFAULT 'استفسار عام',
    message TEXT NOT NULL,
    reply TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_messages_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    phone VARCHAR(20) NULL,
    email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    reply TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS product_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    customer_name VARCHAR(100) NOT NULL,
    comment_text TEXT NOT NULL,
    admin_reply TEXT NULL,
    user_rating TINYINT NOT NULL DEFAULT 5,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_product_comments_product (product_id, id),
    KEY idx_product_comments_created (created_at),
    KEY idx_product_comments_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS ai_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(32) NOT NULL,
    period_key VARCHAR(16) NOT NULL,
    usage_count INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ai_usage_scope_period (scope, period_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS uploaded_files (
    file_path VARCHAR(255) NOT NULL PRIMARY KEY,
    mime_type VARCHAR(50) NOT NULL,
    file_data LONGBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS online_users (
    session_id VARCHAR(255) NOT NULL PRIMARY KEY,
    user_id INT NULL,
    user_name VARCHAR(255) NULL,
    last_activity INT NOT NULL,
    ip_address VARCHAR(64) NULL,
    country VARCHAR(120) NULL,
    country_code VARCHAR(10) NULL,
    region VARCHAR(120) NULL,
    city VARCHAR(120) NULL,
    current_page VARCHAR(255) NULL,
    device_type VARCHAR(30) NULL,
    CONSTRAINT chk_online_session_key CHECK (session_id REGEXP '^h1:[0-9a-f]{64}$'),
    KEY idx_online_activity (last_activity),
    KEY idx_online_user (user_id),
    KEY idx_online_ip_device (ip_address, device_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

START TRANSACTION;

INSERT IGNORE INTO settings (id, about_text, phone1, phone2, email, address, store_name_ar, store_name_en, store_logo)
VALUES (1, '', '', '', '', '', '', '', 'images/icons/shopping-cart_head.png');

INSERT INTO branches (name_ar, name_en, is_default)
SELECT 'الفرع الرئيسي', 'Main Branch', 1 WHERE NOT EXISTS (SELECT 1 FROM branches WHERE is_default = 1);

COMMIT;
