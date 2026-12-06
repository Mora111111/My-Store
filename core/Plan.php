<?php

final class Plan {
    private const TIERS = [
        'starter' => [
            'features' => [],
            'limits' => ['products' => 50, 'categories' => 10, 'admins' => 1, 'branches' => 1],
        ],
        'growth' => [
            'features' => ['custom_branding', 'promo_banner', 'brands', 'services', 'about', 'coupons', 'finance', 'comments', 'staff_permissions', 'ai_tools', 'marketing_tools', 'shipping_zones', 'shipping_labels', 'data_export', 'product_variants', 'order_emails', 'bulk_import'],
            'limits' => ['products' => 250, 'categories' => 25, 'admins' => 3, 'branches' => 1],
        ],
        'pro' => [
            'features' => ['online_payment', 'online_visitors', 'multi_branch', 'white_label', 'audit_log', 'pos_accounting', 'returns_refunds'],
            'limits' => ['products' => null, 'categories' => null, 'admins' => null, 'branches' => null],
        ],
    ];

    private const ADMIN_FEATURES = [
        '/admin/returns' => 'returns_refunds',
        '/admin/pos' => 'pos_accounting',
        '/admin/shifts' => 'pos_accounting',
        '/admin/sales-ledger' => 'pos_accounting',
        '/admin/export/sales-ledger' => 'pos_accounting',
        '/admin/customization' => 'product_variants',
        '/admin/products/import' => 'bulk_import',
        '/admin/products/variants' => 'product_variants',
        '/admin/audit-logs' => 'audit_log',
        '/admin/settings/shipping-zones' => 'shipping_zones',
        '/admin/orders/invoice' => 'shipping_labels',
        '/admin/orders/shipping-label' => 'shipping_labels',
        '/admin/branches' => 'multi_branch',
        '/admin/coupons' => 'coupons',
        '/admin/finance' => 'finance',
        '/admin/comments' => 'comments',
        '/admin/online-visitors' => 'online_visitors',
        '/admin/settings/brands' => 'brands',
        '/admin/settings/services' => 'services',
        '/ai/comment' => 'comments',
    ];

    private const QUOTA_PAGES = [
        'branches' => '/admin/branches',
        'products' => '/admin/products',
        'categories' => '/admin/categories',
        'admins' => '/admin/users',
    ];

    private const SHOWCASE_GROUPS = [
        'catalog' => [
            'custom_branding' => 'branding', 'brands' => 'branding', 'services' => 'branding',
            'about' => 'branding', 'product_variants' => 'variants', 'bulk_import' => 'import_export',
            'white_label' => 'branding',
        ],
        'sales' => [
            'promo_banner' => 'marketing', 'coupons' => 'coupons', 'comments' => 'marketing',
            'ai_tools' => 'marketing', 'marketing_tools' => 'marketing', 'online_visitors' => 'finance',
        ],
        'fulfillment' => [
            'shipping_zones' => 'shipping', 'shipping_labels' => 'shipping', 'order_emails' => 'shipping',
            'online_payment' => 'paymob', 'returns_refunds' => 'returns',
        ],
        'retail' => [
            'finance' => 'finance', 'staff_permissions' => 'staff', 'data_export' => 'import_export',
            'multi_branch' => 'branches', 'audit_log' => 'audit', 'pos_accounting' => 'pos',
        ],
    ];

    private const DEMO_TIER = 'demo_plan_tier';
    private const DEMO_EXPIRY = 'demo_plan_expiry';

    public const DEMO_PATH = '/admin/demo-plan';

    public static function isDemoSimulatorEnabled(): bool {
        return self::env('DEMO_MODE') === 'true';
    }

    public static function canUseDemoSimulator(): bool {
        return self::isDemoSimulatorEnabled() && Session::isLoggedIn() && AdminAccess::isFullAdmin();
    }

    public static function demoExpiry(): string {
        if (!self::canUseDemoSimulator()) {
            return '';
        }
        $mode = Session::get(self::DEMO_EXPIRY);
        return in_array($mode, ['warning', 'expired'], true) ? $mode : '';
    }

    public static function switchDemo(mixed $choice): bool {
        if (!self::canUseDemoSimulator() || !is_string($choice)) {
            return false;
        }
        if (isset(self::TIERS[$choice])) {
            Session::set(self::DEMO_TIER, $choice);
        } elseif ($choice === 'expired' || ($choice === 'warning' && self::demoExpiry() !== 'warning')) {
            Session::set(self::DEMO_EXPIRY, $choice);
        } elseif ($choice === 'reset-expiry' || $choice === 'warning') {
            Session::remove(self::DEMO_EXPIRY);
        } else {
            return false;
        }
        return true;
    }

    public static function current(): string {
        $simulated = self::canUseDemoSimulator() ? Session::get(self::DEMO_TIER) : null;
        if (is_string($simulated) && isset(self::TIERS[$simulated])) {
            return $simulated;
        }
        $tier = strtolower(self::env('STORE_PLAN'));
        return isset(self::TIERS[$tier]) ? $tier : 'pro';
    }

    public static function storeTimezone(PDO $db): string {
        $timezone = $db->query('SELECT timezone FROM settings WHERE id = 1')->fetchColumn();
        try {
            return (new DateTimeZone($timezone ?: 'Africa/Cairo'))->getName();
        } catch (Exception) {
            return 'Africa/Cairo';
        }
    }

    public static function subscriptionInfo(): array {
        $expiry = self::env('PLAN_EXPIRES_AT');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expiry)) {
            $expiry .= ' 23:59:59';
        }
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiry);
        if (!$time || $time->format('Y-m-d H:i:s') !== $expiry || str_starts_with($expiry, '0000-')) {
            $time = null;
        }
        $demoExpiry = self::demoExpiry();
        if ($demoExpiry !== '') {
            $today = new DateTimeImmutable('today');
            $time = $demoExpiry === 'warning' ? $today->modify('+3 days') : $today->modify('-32 days');
        }
        $configuredGrace = self::env('PLAN_GRACE_DAYS');
        $graceDays = preg_match('/^[+-]?\d+$/D', $configuredGrace) ? max(0, min(30, (int)$configuredGrace)) : 3;
        $grace = $time?->modify('+' . $graceDays . ' days');
        $now = time();
        $remaining = $time === null ? null : max(0, (int)ceil(($time->getTimestamp() - $now) / 86400));
        $state = match (true) {
            $time === null, $remaining > 7 => 'active',
            $now <= $time->getTimestamp() => 'expiring_soon',
            $now <= $grace->getTimestamp() => 'grace',
            default => 'expired',
        };

        return [
            'has_expiry' => $time !== null,
            'expires_at' => $time?->format('Y-m-d H:i:s'),
            'grace_until' => $grace?->format('Y-m-d H:i:s'),
            'grace_days' => $graceDays,
            'days_remaining' => $remaining,
            'grace_days_remaining' => $grace === null ? null : max(0, (int)ceil(($grace->getTimestamp() - $now) / 86400)),
            'renewal_contact' => self::env('PLAN_RENEWAL_CONTACT'),
            'suspend_storefront' => $demoExpiry === '' && filter_var(self::env('PLAN_SUSPEND_STOREFRONT'), FILTER_VALIDATE_BOOLEAN),
            'state' => $state,
        ];
    }

    public static function renewalLink(string $contact): string {
        if (str_starts_with(strtolower($contact), 'mailto:')) {
            $email = substr($contact, 7);
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:' . str_replace('%40', '@', rawurlencode($email)) : '';
        }
        if (str_starts_with(strtolower($contact), 'tel:')) {
            $phone = self::phone(substr($contact, 4));
            return $phone === '' ? '' : 'tel:' . $phone;
        }
        return self::webUrl($contact);
    }

    public static function hasFeature(string $feature): bool {
        $feature = self::featureKey($feature);
        return self::requiredTier($feature) !== ''
            && !in_array($feature, self::envFeatures('PLAN_DENY'), true)
            && (in_array($feature, self::envFeatures('PLAN_ALLOW'), true)
                || in_array($feature, self::allTiers()[self::current()]['features'], true));
    }

    public static function featureKey(string $feature): string {
        $feature = strtolower(trim($feature));
        return $feature === 'about_partners' ? 'about' : $feature;
    }

    public static function requiredTier(string $feature): string {
        $feature = self::featureKey($feature);
        foreach (self::TIERS as $tier => $definition) {
            if (in_array($feature, $definition['features'], true)) {
                return $tier;
            }
        }
        return '';
    }

    public static function limit(string $resource): ?int {
        $limits = self::TIERS[self::current()]['limits'];
        if (!array_key_exists($resource, $limits)) {
            return null;
        }
        $override = strtolower(self::env('PLAN_MAX_' . strtoupper($resource)));
        if (in_array($override, ['0', '-1', 'unlimited'], true)) {
            return null;
        }

        $number = filter_var(ltrim($override, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return ctype_digit($override) && $number !== false ? $number : $limits[$resource];
    }

    public static function canCreate(string $resource, int $currentCount): bool {
        $limit = self::limit($resource);
        return $limit === null || $currentCount < $limit;
    }

    public static function usageSummary(array $counts): array {
        $summary = [];
        foreach (self::TIERS[self::current()]['limits'] as $resource => $_) {
            $limit = self::limit($resource);
            $count = max(0, (int)($counts[$resource] ?? 0));
            $summary[$resource] = [
                'count' => $count,
                'limit' => $limit,
                'reached' => !self::canCreate($resource, $count),
            ];
        }
        return $summary;
    }

    public static function upgradeContact(): array {
        $email = self::env('PLATFORM_UPGRADE_EMAIL');
        $whatsapp = self::env('PLATFORM_UPGRADE_WHATSAPP');
        $whatsappNumber = self::phone($whatsapp);
        $whatsappUrl = self::webUrl($whatsapp, ['wa.me', 'api.whatsapp.com']);
        $phone = self::phone(self::env('PLATFORM_UPGRADE_PHONE'));

        return [
            'name' => self::env('PLATFORM_NAME'),
            'url' => self::webUrl(self::env('PLATFORM_UPGRADE_URL')),
            'whatsapp' => $whatsappNumber !== '' ? 'https://wa.me/' . ltrim($whatsappNumber, '+') : $whatsappUrl,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:' . str_replace('%40', '@', rawurlencode($email)) : '',
            'phone' => $phone !== '' ? 'tel:' . $phone : '',
        ];
    }

    public static function whatsappUpgradeLink(string $url, string $message): string {
        $parts = parse_url($url);
        if (!$parts || !isset($parts['host'])) {
            return '#plan-upgrade';
        }
        parse_str($parts['query'] ?? '', $query);
        $query['text'] = $message;
        return 'https://' . $parts['host'] . ($parts['path'] ?? '/') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function pricing(string $tier): array {
        return [self::env('PLAN_PRICE_' . strtoupper($tier)), self::env('PLAN_PRICE_CYCLE')];
    }

    public static function showcaseGroups(): array {
        return self::SHOWCASE_GROUPS;
    }

    public static function spotlight(string $feature): ?array {
        $tier = self::requiredTier($feature);
        foreach (self::SHOWCASE_GROUPS as $features) {
            if (isset($features[$feature])) {
                return [
                    'tier' => $tier,
                    'preview' => $features[$feature],
                    'headline' => lang('plan_headline_' . $feature),
                    'benefits' => explode('|', lang('plan_benefits_' . $feature)),
                ];
            }
        }
        return null;
    }

    public static function allTiers(): array {
        $tiers = [];
        $features = [];
        foreach (self::TIERS as $tier => $definition) {
            $features = [...$features, ...$definition['features']];
            $tiers[$tier] = ['features' => $features, 'limits' => $definition['limits']];
        }
        return $tiers;
    }

    public static function adminFeature(string $path): ?string {
        foreach (self::ADMIN_FEATURES as $prefix => $feature) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $feature;
            }
        }
        return null;
    }

    public static function upgradePath(?string $feature = null): string {
        return '/admin/plan' . ($feature === null ? '' : '?feature=' . rawurlencode(self::featureKey($feature)));
    }

    public static function requireCapacity(string $resource, int $count): void {
        if (!self::canCreate($resource, $count)) {
            throw new DomainException('plan_quota_reached');
        }
    }

    public static function withQuotaLock(PDO $db, string $resource, callable $action): mixed {
        if (self::limit($resource) === null) {
            return $action();
        }
        $key = 'plan:' . $resource . ':' . substr(hash('sha256', DB_NAME), 0, 40);
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$key]);
        if ((int)$lock->fetchColumn() !== 1) {
            throw new DomainException('plan_quota_busy');
        }
        try {
            return $action();
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
        }
    }

    public static function quotaNotice(string $resource, DomainException $error): bool {
        if (!in_array($error->getMessage(), ['plan_quota_reached', 'plan_quota_busy'], true)) {
            return false;
        }
        Session::set('plan_quota_notice', ['path' => self::QUOTA_PAGES[$resource], 'key' => $error->getMessage()]);
        return true;
    }

    private static function env(string $key): string {
        $value = getenv($key);
        return trim($value !== false ? $value : ($_ENV[$key] ?? ''));
    }

    private static function envFeatures(string $key): array {
        return array_map(self::featureKey(...), explode(',', self::env($key)));
    }

    private static function webUrl(string $url, array $hosts = []): string {
        if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
            return '';
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        return !$hosts || ($scheme === 'https' && in_array($host, $hosts, true) && (!isset($parts['port']) || $parts['port'] === 443))
            ? $url : '';
    }

    private static function phone(string $value): string {
        $value = str_replace([' ', '-', '(', ')', '.'], '', $value);
        return preg_match('/^\+?[0-9]{6,15}$/D', $value) ? $value : '';
    }
}
