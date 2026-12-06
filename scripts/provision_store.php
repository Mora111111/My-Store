<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function provisioningOptions(array $args): array {
    $flags = ['apply-schema', 'seed-default-categories', 'schema-only', 'send-welcome', 'send-now'];
    $fields = [
        'store-name-ar', 'store-name-en', 'currency-ar', 'currency-en', 'primary-color',
        'contact-email', 'contact-phone', 'admin-name', 'admin-email', 'admin-lang',
    ];
    $options = [];
    $passwordStdin = false;
    foreach ($args as $arg) {
        if ($arg === '--admin-password' || str_starts_with($arg, '--admin-password=')) {
            throw new InvalidArgumentException('Password arguments are disabled. Use PROVISION_ADMIN_PASSWORD or --admin-password-stdin.');
        }
        if ($arg === '--admin-password-stdin' && !$passwordStdin) {
            $passwordStdin = true;
            continue;
        }
        if (!preg_match('/^--([a-z-]+)(?:=(.*))?$/sD', $arg, $parts)) {
            throw new InvalidArgumentException('Use --help for the supported options.');
        }
        [, $name] = $parts;
        if (!in_array($name, [...$flags, ...$fields], true) || array_key_exists($name, $options)) {
            throw new InvalidArgumentException('Unknown or repeated provisioning option --' . $name . '.');
        }
        if (!array_key_exists(2, $parts) && !in_array($name, $flags, true)) {
            throw new InvalidArgumentException('Pass a value with --' . $name . '=VALUE.');
        }
        $options[$name] = $parts[2] ?? 'true';
    }

    foreach ([...$flags, ...$fields, 'admin-password'] as $name) {
        $key = 'PROVISION_' . strtoupper(str_replace('-', '_', $name));
        $value = getenv($key);
        if ($value === false) {
            $value = $_ENV[$key] ?? '';
        }
        if (is_string($value) && $value !== '' && !array_key_exists($name, $options)) {
            $options[$name] = $value;
        }
    }

    if ($passwordStdin) {
        $line = fgets(STDIN, 76);
        if ($line === false) {
            throw new InvalidArgumentException('Pass the admin password on standard input.');
        }
        $options['admin-password'] = rtrim($line, "\r\n");
    }

    return $options;
}

function provisioningFlag(array $options, string $name, bool $default): bool {
    if (!array_key_exists($name, $options)) {
        return $default;
    }
    $result = filter_var($options[$name], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($options[$name] === '' || $result === null) {
        throw new InvalidArgumentException('Use true or false for --' . $name . '.');
    }
    return $result;
}

function provisioningText(string $value, string $name, int $limit, bool $allowEmpty = false): string {
    $value = trim($value);
    if ($allowEmpty && $value === '') {
        return '';
    }
    if (preg_match('/^[^\p{Cc}]{1,' . $limit . '}$/uD', $value) !== 1) {
        throw new InvalidArgumentException('Enter a value of 1 to ' . $limit . ' characters for --' . $name . '.');
    }
    return $value;
}

function provisioningSettings(array $options): array {
    $fields = [
        'store-name-ar' => ['store_name_ar', 150],
        'store-name-en' => ['store_name_en', 150],
        'currency-ar' => ['currency_ar', 20],
        'currency-en' => ['currency_en', 20],
        'primary-color' => ['primary_color', 7],
        'contact-email' => ['email', 100, true],
        'contact-phone' => ['phone1', 20, true],
    ];
    $settings = [];
    foreach ($fields as $name => [$column, $limit]) {
        if (array_key_exists($name, $options)) {
            $settings[$column] = provisioningText($options[$name], $name, $limit, $fields[$name][2] ?? false);
        }
    }
    if (isset($settings['primary_color']) && preg_match('/^#[0-9a-fA-F]{6}$/D', $settings['primary_color']) !== 1) {
        throw new InvalidArgumentException('Use a six-digit hex value for --primary-color.');
    }
    if (($settings['email'] ?? '') !== '' && !filter_var($settings['email'], FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid address for --contact-email.');
    }
    return $settings;
}

function provisioningAdmin(array $options, bool $welcome): ?array {
    $fields = ['admin-name', 'admin-email', 'admin-password'];
    $provided = array_intersect_key($options, array_flip($fields));
    $locale = $options['admin-lang'] ?? null;
    if (!$provided && !$welcome && $locale === null) {
        return null;
    }
    if ($locale !== null && !in_array($locale, ['ar', 'en'], true)) {
        throw new InvalidArgumentException('Use ar or en for --admin-lang.');
    }
    if (!isset($provided['admin-name'], $provided['admin-email'])) {
        throw new InvalidArgumentException('Provide --admin-name and --admin-email.');
    }
    $password = $provided['admin-password'] ?? null;
    if ($password === null && !$welcome) {
        throw new InvalidArgumentException('Provide the admin password via PROVISION_ADMIN_PASSWORD or --admin-password-stdin.');
    }

    $name = provisioningText($provided['admin-name'], 'admin-name', 100);
    $email = strtolower(provisioningText($provided['admin-email'], 'admin-email', 255));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid address for --admin-email.');
    }
    if ($password !== null && (strlen($password) > 72 || strpbrk($password, "\0\r\n") !== false || preg_match('/^.{8,}$/usD', $password) !== 1)) {
        throw new InvalidArgumentException('Use an admin password with at least 8 characters and at most 72 bytes.');
    }

    return [$name, $email, $password, $locale];
}

function applyProvisioningSchema(PDO $db, string $path, bool $schemaOnly): void {
    $schema = is_readable($path) ? file_get_contents($path) : false;
    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('Schema file unavailable');
    }
    foreach (preg_split('/;\h*(?:\R|$)/', $schema) as $statement) {
        $statement = trim($statement);
        if ($statement !== '' && (!$schemaOnly || !preg_match('/^INSERT\s/i', $statement))) {
            $db->exec($statement);
        }
    }
}

function upgradeLegacyCatalogSchema(PDO $db): void {
    Schema::columns($db, 'elogin', ['branch_id' => 'INT NULL DEFAULT NULL']);
    Schema::columns($db, 'products', [
        'cost_price' => 'DECIMAL(10,2) NULL DEFAULT NULL',
        'stock' => 'INT GENERATED ALWAYS AS (quantity) VIRTUAL',
    ]);
    Schema::columns($db, 'product_variants', ['cost_price' => 'DECIMAL(10,2) NULL DEFAULT NULL']);
    Schema::columns($db, 'settings', ['shift_close_mode' => "VARCHAR(16) NOT NULL DEFAULT 'blind'"]);
    Schema::columns($db, 'orders', [
        'branch_id' => 'INT NULL DEFAULT NULL',
        'channel' => "VARCHAR(16) NOT NULL DEFAULT 'online'",
        'shift_id' => 'BIGINT UNSIGNED NULL DEFAULT NULL',
        'cashier_id' => 'INT NULL DEFAULT NULL',
        'pos_idempotency_key' => 'CHAR(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
        'completed_at' => 'TIMESTAMP NULL DEFAULT NULL',
        'provider_refund_reference' => 'VARCHAR(128) DEFAULT NULL',
        'tracking_token' => 'VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
        'courier_reference' => 'VARCHAR(120) DEFAULT NULL',
        'guest_email' => 'VARCHAR(255) DEFAULT NULL',
    ]);

    $indexes = [
        'elogin' => [
            'idx_elogin_branch' => 'INDEX idx_elogin_branch (branch_id)',
        ],
        'orders' => [
            'idx_orders_branch_created' => 'INDEX idx_orders_branch_created (branch_id, created_at)',
            'idx_orders_pos_request' => 'UNIQUE INDEX idx_orders_pos_request (shift_id, pos_idempotency_key)',
            'idx_orders_channel_created' => 'INDEX idx_orders_channel_created (channel, created_at)',
            'idx_orders_shift' => 'INDEX idx_orders_shift (shift_id)',
            'uniq_orders_tracking_token' => 'UNIQUE INDEX uniq_orders_tracking_token (tracking_token)',
            'idx_orders_guest_coupon' => 'INDEX idx_orders_guest_coupon (user_id, phone, coupon_code)',
        ],
    ];
    $lookup = $db->prepare('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    foreach ($indexes as $table => $definitions) {
        $lookup->execute([$table]);
        $existing = $lookup->fetchAll(PDO::FETCH_COLUMN);
        foreach ($definitions as $index => $definition) {
            if (!in_array($index, $existing, true)) {
                Schema::add($db, "ALTER TABLE $table ADD $definition", 1061);
            }
        }
    }
}

function upsertProvisioningAdmin(PDO $db, array $admin): array {
    [$name, $email, $password, $locale] = $admin;
    $lookup = $db->prepare('SELECT id, password, role, is_banned, admin_permissions FROM elogin WHERE email = ? LIMIT 2 FOR UPDATE');
    $lookup->execute([$email]);
    $matches = $lookup->fetchAll();
    if (count($matches) > 1) {
        throw new InvalidArgumentException('More than one account matches the admin email. Resolve duplicates before provisioning.');
    }

    $existing = $matches[0] ?? null;
    $previousHash = $existing['password'] ?? '';
    $reuse = $previousHash !== '' && ($password === null
        || (password_verify($password, $previousHash) && !password_needs_rehash($previousHash, PASSWORD_DEFAULT)));
    $hash = $reuse ? $previousHash : password_hash($password ?? bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    if ($existing !== null) {
        $revoke = $hash !== $previousHash || $existing['role'] !== 'admin' || (bool)$existing['is_banned'] || $existing['admin_permissions'] !== null;
        $stmt = $db->prepare("UPDATE elogin SET name = ?, full_name = ?, password = ?, role = 'admin',
            is_banned = 0, admin_permissions = NULL, branch_id = NULL, failed_attempts = 0, lockout_until = NULL,
            preferred_lang = COALESCE(?, preferred_lang), session_version = session_version + ? WHERE id = ?");
        $stmt->execute([$name, $name, $hash, $locale, (int)$revoke, $existing['id']]);
        $id = $existing['id'];
    } else {
        $stmt = $db->prepare("INSERT INTO elogin (name, full_name, email, password, role, preferred_lang) VALUES (?, ?, ?, ?, 'admin', ?)");
        $stmt->execute([$name, $name, $email, $hash, $locale ?? 'ar']);
        $id = $db->lastInsertId();
    }
    $stmt = $db->prepare('SELECT id, email, preferred_lang, session_version FROM elogin WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}

if (array_slice($argv, 1) === ['--help']) {
    echo <<<'USAGE'
Usage: php scripts/provision_store.php [options]

  --apply-schema[=true|false]  Apply e-website.sql (default true)
  --schema-only               Apply schema changes without seeding or rewriting rows
  --store-name-ar=NAME        Arabic store name
  --store-name-en=NAME        English store name
  --currency-ar=LABEL         Arabic currency label
  --currency-en=LABEL         English currency label
  --primary-color=#RRGGBB     Store accent color
  --contact-email=EMAIL       Public store email
  --contact-phone=PHONE       Public store phone
  --admin-name=NAME           Initial admin name
  --admin-email=EMAIL         Initial admin email
  --admin-lang=ar|en         Admin and welcome email language
  --send-welcome             Queue a localized welcome email and password setup link
  --send-now                 Attempt welcome delivery immediately through configured SMTP
  --admin-password-stdin      Read the initial admin password from standard input
  --seed-default-categories[=true|false]
                             Add default categories only to an empty catalog
  --help                     Show this help

Options take precedence over matching PROVISION_* environment variables.
Use PROVISION_ADMIN_PASSWORD or --admin-password-stdin to supply a password.
With --send-welcome, a new admin without a supplied password gets an internal random password.

USAGE;
    exit;
}

$root = dirname(__DIR__);
$db = null;
$stage = 'configuration';
try {
    define('STORE_MIGRATION', true);
    define('APP_DIR', $root . '/app');
    require $root . '/config.php';
    spl_autoload_register(static function (string $class) use ($root): void {
        foreach (['core', 'app/Models'] as $directory) {
            $file = $root . '/' . $directory . '/' . $class . '.php';
            if (is_file($file)) {
                require_once $file;
                return;
            }
        }
    });
    $options = provisioningOptions(array_slice($argv, 1));
    $applySchema = provisioningFlag($options, 'apply-schema', true);
    $schemaOnly = provisioningFlag($options, 'schema-only', false);
    $seedCategories = provisioningFlag($options, 'seed-default-categories', false);
    $welcome = provisioningFlag($options, 'send-welcome', false);
    $sendNow = provisioningFlag($options, 'send-now', false);
    $settings = provisioningSettings($options);
    $admin = provisioningAdmin($options, $welcome);
    if ($schemaOnly && (!$applySchema || $settings || $admin !== null || $seedCategories || $welcome || $sendNow)) {
        throw new InvalidArgumentException('Use --schema-only with --apply-schema and no data provisioning options.');
    }
    if ($sendNow && (!$welcome || !Mailer::isConfigured())) {
        throw new InvalidArgumentException('Use --send-now with --send-welcome and configured SMTP.');
    }
    if ($welcome && (DemoGuard::isEnabled() || !str_starts_with(strtolower(BASE_URL), 'https://'))) {
        throw new InvalidArgumentException('Welcome provisioning requires an HTTPS BASE_URL and demo mode disabled.');
    }
    if (DB_NAME === '') {
        throw new InvalidArgumentException('Set DB_NAME to the database to provision.');
    }

    $stage = 'database connection';
    require $root . '/core/Database.php';
    $db = Database::getInstance()->getConnection();
    if ($applySchema) {
        $stage = 'schema import';
        $checkSupport = $db->query("SHOW GLOBAL VARIABLES LIKE 'tidb_enable_check_constraint'")->fetch(PDO::FETCH_NUM);
        if ($checkSupport !== false && strcasecmp((string)$checkSupport[1], 'ON') !== 0) {
            throw new InvalidArgumentException('Enable tidb_enable_check_constraint on TiDB before applying the store schema.');
        }
        applyProvisioningSchema($db, $root . '/e-website.sql', $schemaOnly);
        upgradeLegacyCatalogSchema($db);
        Schema::ensureSettingsContentColumns($db);
        Schema::ensureProductCatalogSchema($db);
        User::ensureSecuritySchema($db);
        PasswordRecovery::ensureSchema($db);
        Schema::ensureSubscriptionNotices($db);
        Comment::ensureSchema($db);
        (new Order())->ensureDeliveryCodeColumnExists();
        (new Setting())->getSettings();
        new Coupon();
        Session::ensureOnlineSchema();
        Schema::backfillBranches($db);
        Schema::backfillOrderItems($db);
        if (!$schemaOnly) {
            $db->exec("DELETE FROM online_users WHERE session_id NOT REGEXP '^h1:[0-9a-f]{64}$'");
            $checkConstraint = $db->query("SELECT 1 FROM information_schema.CHECK_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_online_session_key'");
            $hasCheckConstraint = $checkConstraint->fetchColumn() !== false;
            $checkConstraint->closeCursor();
            if (!$hasCheckConstraint) {
                $db->exec("ALTER TABLE online_users ADD CONSTRAINT chk_online_session_key CHECK (session_id REGEXP '^h1:[0-9a-f]{64}$')");
            }
            $db->exec('UPDATE orders SET delivery_code_expires_at = UNIX_TIMESTAMP() + 2592000
                WHERE delivery_code IS NOT NULL AND delivery_code_expires_at IS NULL AND delivery_verified_at IS NULL');
        }
    }

    $insertedCategories = 0;
    $welcomeId = null;
    if ($settings || $admin !== null || $seedCategories) {
        $stage = 'schema readiness check';
        $settingModel = null;
        $categoryModel = null;
        if ($settings) {
            $settingModel = new Setting();
            $settingModel->getSettings();
        }
        if ($seedCategories) {
            $categoryModel = new Category(false);
        }

        if ($admin !== null) {
            User::ensureSecuritySchema($db);
        }

        if ($welcome) {
            Schema::ensureSubscriptionNotices($db);
            PasswordRecovery::ensureSchema($db);
            date_default_timezone_set(Plan::storeTimezone($db));
        }

        $db->beginTransaction();
        if ($db->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn() === false) {
            throw new InvalidArgumentException('The singleton settings row is missing. Apply the schema first.');
        }
        if ($settingModel !== null) {
            $stage = 'settings update';
            if (!$settingModel->update($settings)) {
                throw new RuntimeException('Settings update failed');
            }
        }
        if ($admin !== null) {
            $stage = 'admin provisioning';
            $account = upsertProvisioningAdmin($db, $admin);
            if ($welcome) {
                $stage = 'welcome queue';
                $welcomeId = SubscriptionNotice::queueWelcome($db, $account);
                if ($welcomeId === 0) {
                    throw new RuntimeException('Welcome email could not be queued.');
                }
            }
        }
        if ($categoryModel !== null) {
            $stage = 'category seeding';
            $insertedCategories = $categoryModel->seedDefaultCategories();
        }
        $db->commit();
    }

    echo $applySchema ? "Schema applied.\n" : "Schema import skipped.\n";
    if ($settings) {
        echo 'Settings updated (' . count($settings) . " fields).\n";
    }
    if ($admin !== null) {
        echo "Admin account ready.\n";
    }
    if ($seedCategories) {
        echo 'Default categories added (' . $insertedCategories . ").\n";
    }
    if ($welcomeId !== null) {
        if (!$sendNow) {
            echo "Welcome email queued.\n";
        } else {
            $stage = 'welcome delivery';
            SubscriptionNotice::processBatch($welcomeId);
            $status = $db->prepare('SELECT status FROM subscription_notices WHERE id = ?');
            $status->execute([$welcomeId]);
            if ($status->fetchColumn() !== 'sent') {
                throw new InvalidArgumentException('Welcome delivery did not complete. Check SMTP and the notice status before retrying.');
            }
            echo "Welcome email sent.\n";
        }
    }
    exit(0);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    $message = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Provisioning failed during ' . $stage . '. Check database access and schema.';
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
