<?php

final class AdminAccess {
    private const MODULES = [
        'products' => 'plan_resource_products',
        'categories' => 'plan_resource_categories',
        'orders' => 'purchase_orders',
        'coupons' => 'plan_feature_coupons',
        'finance' => 'plan_feature_finance',
        'pos' => 'pos_register',
        'messages' => 'visitor_messages',
        'comments' => 'plan_feature_comments',
        'online_visitors' => 'plan_feature_online_visitors',
        'settings' => 'menu_settings',
    ];
    private const FULL_ONLY = ['users', 'plan', 'branches', 'audit_logs'];
    private const PRESETS = [
        'orders_clerk' => ['orders', 'messages'],
        'catalog_manager' => ['products', 'categories'],
        'support_agent' => ['messages', 'comments', 'orders'],
        'cashier' => ['pos'],
        'store_manager' => ['products', 'categories', 'orders', 'coupons', 'messages', 'comments', 'online_visitors', 'pos'],
    ];
    private const SPECIAL_ROUTES = [
        '/admin/returns/resolve' => 'orders',
        '/admin/shifts/note' => 'finance',
        '/admin/shifts/open' => 'pos',
        '/admin/shifts/movement' => 'pos',
        '/admin/shifts/close' => 'pos',
        '/admin/sales-ledger' => 'finance',
        '/admin/export/sales-ledger' => 'finance',
        '/admin/onboarding/dismiss' => 'dashboard',
        '/admin/export/orders' => 'orders',
        '/admin/export/products' => 'products',
        '/admin/export/finance' => 'finance',
        '/admin/out-of-stock' => 'products',
        '/ai/generate-product' => 'products',
        '/ai/message-reply' => 'messages',
        '/ai/comment' => 'comments',
    ];
    private const NOTIFICATION_MODULES = [
        'order' => 'orders',
        'stock' => 'products',
        'out_of_stock' => 'products',
        'product' => 'products',
        'message' => 'messages',
        'comment' => 'comments',
        'review' => 'comments',
    ];

    public static function modules(): array {
        return array_keys(self::MODULES);
    }

    public static function moduleLabel(string $permission): string {
        return lang(self::MODULES[$permission]);
    }

    public static function presets(): array {
        return self::PRESETS;
    }

    public static function isOwnerEmail(mixed $email): bool {
        return is_string($email) && OWNER_EMAIL !== '' && strtolower(trim($email)) === OWNER_EMAIL;
    }

    public static function isFullAdmin(?array $user = null): bool {
        return self::permissions($user) === null;
    }

    public static function permissions(?array $user = null): ?array {
        $user ??= self::currentUser();
        if (($user['role'] ?? null) !== 'admin' || !empty($user['is_banned']) || !array_key_exists('admin_permissions', $user)) {
            return [];
        }
        $stored = $user['admin_permissions'];
        if ($stored === null) {
            return null;
        }
        return is_string($stored) ? self::sanitizePermissions(json_decode($stored, false, 4)) : [];
    }

    public static function sanitizePermissions(mixed $input): array {
        if (!is_array($input)) {
            return [];
        }
        return array_values(array_filter(self::modules(), static fn(string $key): bool => in_array($key, $input, true)));
    }

    public static function can(string $permission, ?array $user = null): bool {
        $user ??= self::currentUser();
        if (($user['role'] ?? null) !== 'admin' || !empty($user['is_banned'])) {
            return false;
        }
        if ($permission === 'dashboard') {
            return true;
        }
        $permissions = self::permissions($user);
        return $permissions === null
            ? (isset(self::MODULES[$permission]) || in_array($permission, self::FULL_ONLY, true))
            : in_array($permission, $permissions, true);
    }

    public static function modulePlanLocked(string $permission): bool {
        $permission = $permission === 'pos' ? 'pos_accounting' : $permission;
        return Plan::requiredTier($permission) !== '' && !Plan::hasFeature($permission);
    }

    public static function branchId(?array $user = null, bool $requireMultiBranch = true): ?int {
        $user ??= self::currentUser();
        if (($user['role'] ?? null) !== 'admin' || self::isFullAdmin($user) || ($requireMultiBranch && !Plan::hasFeature('multi_branch'))) {
            return null;
        }
        return Money::positiveInteger($user['branch_id'] ?? null, 2147483647);
    }

    public static function canAccessBranch(?int $targetBranchId, ?array $user = null, bool $requireMultiBranch = true): bool {
        $assigned = self::branchId($user, $requireMultiBranch);
        return $assigned === null || $assigned === $targetBranchId;
    }

    public static function requireBranchAccess(?int $targetBranchId, bool $expectJson = false, bool $requireMultiBranch = true): void {
        if (!self::canAccessBranch($targetBranchId, requireMultiBranch: $requireMultiBranch)) {
            self::forbid($expectJson);
        }
    }

    public static function canAccessModule(string $permission, ?array $user = null): bool {
        return self::can($permission, $user) && !self::modulePlanLocked($permission);
    }

    public static function routePermission(string $path): ?string {
        if (isset(self::SPECIAL_ROUTES[$path])) {
            return self::SPECIAL_ROUTES[$path];
        }
        if ($path === '/admin/returns' || str_starts_with($path, '/admin/returns/')) {
            return self::can('orders') ? 'orders' : 'pos';
        }
        if (in_array($path, ['/admin/shifts', '/admin/shifts/report'], true)) {
            return self::can('pos') ? 'pos' : 'finance';
        }
        if ($path === '/admin') {
            return 'dashboard';
        }
        if (!str_starts_with($path, '/admin/')) {
            return null;
        }
        $module = str_replace('-', '_', explode('/', $path, 4)[2]);
        if ($module === 'customization') {
            return 'settings';
        }
        return isset(self::MODULES[$module]) || in_array($module, self::FULL_ONLY, true) ? $module : 'users';
    }

    public static function showsRoute(string $path): bool {
        $permission = self::routePermission($path);
        if ($permission === null || self::isFullAdmin()) {
            return $permission !== null;
        }
        return Plan::adminFeature($path) === 'pos_accounting'
            ? Plan::hasFeature('pos_accounting') && self::can($permission)
            : self::canAccessModule($permission);
    }

    public static function expectsJson(string $path = ''): bool {
        return $path === '/admin/returns/order-lookup' || $path === '/admin/pos/checkout' || $path === '/admin/finance/data' || $path === '/admin/users/request-otp' || str_starts_with($path, '/ai/')
            || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
            || str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')
            || strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
    }

    public static function require(string $permission, bool $expectJson = false): void {
        if (!self::can($permission)) {
            self::forbid($expectJson);
        }
    }

    public static function requireFullAdmin(bool $expectJson = false): void {
        if (!self::isFullAdmin()) {
            self::forbid($expectJson);
        }
    }

    public static function forbid(bool $expectJson = false, string $messageKey = 'staff_forbidden_message'): never {
        http_response_code(403);
        header('Cache-Control: private, no-store');
        $message = lang($messageKey);
        if ($expectJson || self::expectsJson()) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        } elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && Session::get('user_role') === 'admin') {
            $pageTitle = lang('staff_forbidden_title');
            $pageIcon = 'fa-lock';
            $adminPageTitleOnly = true;
            require APP_DIR . '/Views/admin/layout_start.php';
            require APP_DIR . '/Views/admin/forbidden.php';
            require APP_DIR . '/Views/admin/layout_end.php';
        } else {
            header('Content-Type: text/plain; charset=UTF-8');
            echo $message;
        }
        exit;
    }

    public static function notificationTypes(): ?array {
        if (Session::get('user_role') !== 'admin' || self::isFullAdmin()) {
            return null;
        }
        return array_keys(array_filter(self::NOTIFICATION_MODULES, self::canAccessModule(...)));
    }

    private static function currentUser(): array {
        return [
            'role' => Session::get('user_role'),
            'admin_permissions' => array_key_exists('admin_permissions', $_SESSION ?? []) ? $_SESSION['admin_permissions'] : false,
            'branch_id' => Session::get('branch_id'),
        ];
    }
}
