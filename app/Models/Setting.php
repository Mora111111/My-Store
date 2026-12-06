<?php

class Setting {
    public const IMAGE_FIELDS = ['store_logo' => false, 'store_favicon' => true];
    public const HERO_LOCALES = ['ar' => 'rtl', 'en' => 'ltr'];
    public const PROMO_TEXT_FIELDS = ['badge' => 100, 'title' => 200, 'text' => 400, 'cta' => 100];
    private const FEATURE_ERRORS = [
        'order_emails' => 'store_feature_invalid_toggle',
        'promo_banner' => 'promo_banner_invalid_text',
        'brands' => 'brand_logos_invalid_toggle',
        'services' => 'store_feature_invalid_toggle',
        'about' => 'store_feature_invalid_toggle',
        'about_partners' => 'store_feature_invalid_toggle',
    ];
    public const MARKETING_PATTERNS = [
        'meta_pixel_id' => '[0-9]{5,20}',
        'tiktok_pixel_id' => '[A-Za-z0-9]{5,32}',
        'ga_measurement_id' => 'G-[A-Z0-9]{4,20}',
        'whatsapp_number' => '[0-9]{8,15}',
    ];
    public const ABOUT_PARTNERS = [
        1 => ['fa-laptop-code', 'it'],
        2 => ['fa-cart-shopping', 'sales'],
        3 => ['fa-bullhorn', 'marketing'],
        4 => ['fa-users-gear', 'hr'],
    ];
    private const PAGE_FIELDS = [
        'services' => [
            'title' => ['services', 160, false],
            'intro' => [null, 600, true],
            'cta' => [null, 100, false],
        ],
        'about' => [
            'title' => ['title_about', 160, false],
            'brand' => ['about_brand_default', 150, false],
            'story_1' => ['about_p1', 1000, true],
            'story_2' => ['about_p2', 1000, true],
            'story_3' => ['about_p3', 1000, true],
            'story_4' => ['about_p4', 1000, true],
        ],
        'about_partners' => [
            'title' => ['title_section_products', 160, false],
        ],
    ];
    private const PROMO_CATEGORY_LENGTH = 120;
    public const HERO_FIELDS = [
        'landing' => [
            'eyebrow' => ['lp_hero_eyebrow', 100, false],
            'title_start' => ['lp_hero_title_a', 150, false],
            'title_highlight' => ['lp_hero_title_em', 120, false],
            'title_end' => ['lp_hero_title_b', 150, false],
            'description' => ['lp_hero_text', 600, true],
        ],
        'store' => [
            'title' => ['title_home_main', 150, false],
            'subtitle' => ['subtitle_home_main', 150, false],
            'description' => ['desc_home_experience', 400, false],
            'tagline' => ['btn_home_start', 300, false],
        ],
    ];
    private PDO $db;
    protected string $table = 'settings';
    private static bool $brandingColumnsChecked = false;
    private static ?array $cachedSettings = null;
    public const DEFAULT_STORE_IMAGE = 'images/icons/shopping-cart_head.png';
    private const DEFAULT_STORE_NAMES = ['ar' => 'المتجر', 'en' => 'Online Store'];
    private const BRANDING_COLUMNS = [
        'store_name_ar' => [150, ''],
        'store_name_en' => [150, ''],
        'store_logo' => [255, self::DEFAULT_STORE_IMAGE],
        'store_favicon' => [255, self::DEFAULT_STORE_IMAGE],
        'primary_color' => [20, '#1a8fb8'],
        'currency_ar' => [20, 'ج.م'],
        'currency_en' => [20, 'EGP'],
    ];

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    private function ensureBrandingColumnsExists(): void {
        if (self::$brandingColumnsChecked) {
            return;
        }

        self::$brandingColumnsChecked = true;

        try {
            $columns = $this->db->query("SHOW COLUMNS FROM {$this->table}")->fetchAll(PDO::FETCH_COLUMN);
            foreach (self::BRANDING_COLUMNS as $column => [$length, $default]) {
                if (in_array($column, $columns, true)) {
                    continue;
                }

                $quotedDefault = $this->db->quote($default);
                try {
                    Schema::add($this->db, "ALTER TABLE {$this->table} ADD COLUMN {$column} VARCHAR({$length}) DEFAULT {$quotedDefault}", 1060);
                } catch (PDOException $e) {
                    if ((int)($e->errorInfo[1] ?? 0) !== 1060) {
                        throw $e;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Unable to initialize store branding columns: ' . $e->getMessage());
        }
    }

    public function getSettings(bool $lock = false) {
        $this->ensureBrandingColumnsExists();

        if ($lock) {
            return $this->db->query("SELECT * FROM {$this->table} WHERE id = 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC) ?: [];
        }
        if (self::$cachedSettings === null) {
            $stmt = $this->db->query("SELECT * FROM {$this->table} WHERE id = 1 LIMIT 1");
            self::$cachedSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }

        return self::$cachedSettings;
    }

    public function update(array $data): bool {
        if (!Plan::hasFeature('returns_refunds')) {
            $data = array_diff_key($data, self::returnColumns());
        }
        if (array_key_exists('returns_enabled', $data) && !in_array($data['returns_enabled'], ['0', '1', 0, 1], true)) {
            throw new InvalidArgumentException('store_feature_invalid_toggle');
        }
        if (array_key_exists('return_window_days', $data)) {
            $value = $data['return_window_days'];
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^-?[0-9]+$/D', (string)$value)) {
                throw new InvalidArgumentException('return_invalid');
            }
            $data['return_window_days'] = self::returnWindowDays($data);
        }
        if (array_key_exists('shift_close_mode', $data)) {
            if (!Plan::hasFeature('pos_accounting')) {
                unset($data['shift_close_mode']);
            } elseif (!in_array($data['shift_close_mode'], ['blind', 'open'], true)) {
                throw new InvalidArgumentException('pos_invalid_close_mode');
            }
        }
        if (array_key_exists('free_shipping_threshold', $data)) {
            if (Plan::hasFeature('shipping_zones')) {
                $data['free_shipping_threshold'] = ShippingZone::threshold($data['free_shipping_threshold']);
            } else {
                unset($data['free_shipping_threshold']);
            }
        }
        $marketing = Schema::marketingColumns();
        if (self::isFeatureEnabled('marketing_tools')) {
            foreach (array_intersect_key($data, $marketing) as $field => $value) {
                $data[$field] = self::marketingValue($field, $value);
            }
        } else {
            $data = array_diff_key($data, $marketing);
        }
        if (!$data) {
            return true;
        }
        foreach (array_intersect_key(self::heroColumns(), $data) as $column => [, $maxLength, $multiline]) {
            $data[$column] = self::optionalText($data[$column], $maxLength, 'hero_text_invalid', $multiline);
        }
        foreach (array_intersect_key(self::pageColumns(), $data) as $column => [, $maxLength, $multiline]) {
            $data[$column] = self::optionalText($data[$column], $maxLength, 'store_page_invalid_text', $multiline);
        }
        foreach (self::PROMO_TEXT_FIELDS as $slot => $length) {
            foreach (array_keys(self::HERO_LOCALES) as $locale) {
                $column = self::promoTextColumn($slot, $locale);
                if (array_key_exists($column, $data)) {
                    $data[$column] = self::optionalText($data[$column], $length, 'promo_banner_invalid_text');
                }
            }
        }
        foreach (self::FEATURE_ERRORS as $feature => $error) {
            $field = $feature . '_enabled';
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (!in_array($data[$field], ['0', '1', 0, 1], true)) {
                throw new InvalidArgumentException($error);
            }
            $data[$field] = (int)$data[$field];
        }
        if (array_key_exists('promo_banner_category', $data)) {
            $slug = self::optionalText($data['promo_banner_category'], self::PROMO_CATEGORY_LENGTH, 'promo_banner_invalid_category');
            if ($slug !== null && !in_array($slug, array_column((new Category(false))->getActive(), 'slug'), true)) {
                throw new InvalidArgumentException('promo_banner_invalid_category');
            }
            $data['promo_banner_category'] = $slug;
        }
        $this->ensureBrandingColumnsExists();
        $fields = '';
        foreach ($data as $key => $value) {
            $fields .= "{$key} = :{$key}, ";
        }
        $fields = rtrim($fields, ', ');

        $stmt = $this->db->prepare("UPDATE {$this->table} SET {$fields} WHERE id = 1");
        $success = $stmt->execute($data);
        self::$cachedSettings = null;
        return $success;
    }

    public static function optionalText(mixed $value, int $length, string $error, bool $multiline = false): ?string {
        if (!is_string($value)) {
            throw new InvalidArgumentException($error);
        }
        if ($multiline) {
            $value = str_replace("\r\n", "\n", $value);
        }
        $controlCheck = $multiline ? str_replace("\n", '', $value) : $value;
        if (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $controlCheck) !== 0) {
            throw new InvalidArgumentException($error);
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $length) {
            throw new InvalidArgumentException($error);
        }
        return $value === '' ? null : $value;
    }

    private static function marketingValue(string $field, mixed $value): int|string|null {
        if ($field === 'whatsapp_enabled') {
            if (!in_array($value, [0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('marketing_invalid_whatsapp_enabled');
            }
            return (int)$value;
        }
        $error = 'marketing_invalid_' . (str_starts_with($field, 'whatsapp_message_') ? 'whatsapp_message' : $field);
        if (isset(self::MARKETING_PATTERNS[$field])) {
            if ($value === null || $value === '') {
                return null;
            }
            if ($field === 'whatsapp_number' && is_string($value)) {
                $value = str_replace([' ', '-', '+'], '', $value);
            }
            if (is_string($value) && preg_match('/^' . self::MARKETING_PATTERNS[$field] . '$/D', $value)) {
                return $value;
            }
            throw new InvalidArgumentException($error);
        }
        $value = self::optionalText($value ?? '', 200, $error);
        if ($value !== null && strpbrk($value, '<>') !== false) {
            throw new InvalidArgumentException($error);
        }
        return $value;
    }

    public static function marketingSettings(): array {
        if (!self::isFeatureEnabled('marketing_tools')) {
            return [];
        }
        $settings = self::readCachedSettings();
        $result = [];
        foreach (array_intersect_key($settings, Schema::marketingColumns()) as $field => $value) {
            try {
                $result[$field] = self::marketingValue($field, $value);
            } catch (InvalidArgumentException) {
            }
        }
        return $result;
    }

    public static function promoTextColumn(string $slot, string $locale): string {
        return "promo_banner_{$slot}_{$locale}";
    }

    public static function promoColumns(): array {
        $columns = [
            'promo_banner_category' => 'VARCHAR(' . self::PROMO_CATEGORY_LENGTH . ') NULL',
        ];
        foreach (self::PROMO_TEXT_FIELDS as $slot => $length) {
            foreach (array_keys(self::HERO_LOCALES) as $locale) {
                $columns[self::promoTextColumn($slot, $locale)] = "VARCHAR($length) NULL";
            }
        }
        return $columns;
    }

    public static function getPromoBanner(array $activeCategories): ?array {
        $settings = self::readCachedSettings();
        if (!self::isFeatureEnabled('promo_banner', $settings)) {
            return null;
        }
        $banner = [];
        foreach (array_keys(self::PROMO_TEXT_FIELDS) as $slot) {
            $banner[$slot] = self::localizedText($settings, self::promoTextColumn($slot, self::locale()), 'promo_banner_default_' . $slot);
        }
        $slug = $settings['promo_banner_category'] ?? '';
        $banner['href'] = '/products' . (in_array($slug, array_column($activeCategories, 'slug'), true) ? '?category=' . rawurlencode($slug) : '');
        return $banner;
    }

    public function updateSettings(array $data): bool {
        return $this->update($data);
    }

    public static function heroColumn(string $page, string $slot, string $locale): string {
        return "hero_{$page}_{$slot}_{$locale}";
    }

    public static function heroColumns(): array {
        return self::localizedColumns(self::HERO_FIELDS, 'hero_');
    }

    public static function isFeatureEnabled(string $feature, ?array $settings = null): bool {
        $feature = strtolower(trim($feature));
        if (!Plan::hasFeature($feature)) {
            return false;
        }
        if ($feature === 'product_variants') {
            return (int)(($settings ?? self::readCachedSettings())['variants_enabled'] ?? 0) === 1;
        }
        if ($feature === 'online_payment') {
            return !empty(($settings ?? self::readCachedSettings())['enable_online_payment']);
        }
        if ($feature === 'returns_refunds') {
            return (int)(($settings ?? self::readCachedSettings())['returns_enabled'] ?? 1) === 1;
        }
        return !isset(self::FEATURE_ERRORS[$feature])
            || (int)(($settings ?? self::readCachedSettings())[$feature . '_enabled'] ?? 1) === 1;
    }

    public static function editablePlanFields(array $fields): array {
        return array_filter($fields, static function (string $field): bool {
            $feature = match (true) {
                isset(self::FEATURE_ERRORS[substr($field, 0, -8)]) && str_ends_with($field, '_enabled') => substr($field, 0, -8),
                $field === 'enable_online_payment' => 'online_payment',
                str_starts_with($field, 'hero_'), in_array($field, ['primary_color', 'slider_mode'], true) => 'custom_branding',
                str_starts_with($field, 'promo_banner_') => 'promo_banner',
                str_starts_with($field, 'services_') => 'services',
                str_starts_with($field, 'about_') => 'about',
                isset(Schema::marketingColumns()[$field]) => 'marketing_tools',
                $field === 'free_shipping_threshold' => 'shipping_zones',
                $field === 'shift_close_mode' => 'pos_accounting',
                isset(self::returnColumns()[$field]) => 'returns_refunds',
                default => null,
            };
            return $feature === null || Plan::hasFeature($feature);
        }, ARRAY_FILTER_USE_KEY);
    }

    public static function featureColumns(): array {
        $columns = array_map(static fn(string $feature): string => $feature . '_enabled', array_keys(self::FEATURE_ERRORS));
        return array_fill_keys($columns, 'TINYINT(1) NOT NULL DEFAULT 1');
    }

    public static function returnColumns(): array {
        return ['returns_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1', 'return_window_days' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 14'];
    }

    public static function returnWindowDays(array $settings): int {
        return max(1, min(90, (int)($settings['return_window_days'] ?? 14)));
    }

    public static function pageFields(): array {
        $fields = self::PAGE_FIELDS;
        foreach (self::ABOUT_PARTNERS as $number => [, $role]) {
            $fields['about_partners'][$number . '_name'] = [$number === 1 ? 'about_partner_default_name' : 'about_partner_default_placeholder', 120, false];
            $fields['about_partners'][$number . '_role'] = ['p_section_' . $role, 160, false];
            $fields['about_partners'][$number . '_description'] = ['p_section_' . $role . '_desc', 500, true];
        }
        return $fields;
    }

    public static function pageColumns(): array {
        return self::localizedColumns(self::pageFields());
    }

    private static function localizedColumns(array $sections, string $prefix = ''): array {
        $columns = [];
        foreach ($sections as $page => $fields) {
            foreach ($fields as $slot => $rules) {
                foreach (array_keys(self::HERO_LOCALES) as $locale) {
                    $columns["{$prefix}{$page}_{$slot}_{$locale}"] = $rules;
                }
            }
        }
        return $columns;
    }

    public static function getHeroText(string $page, string $slot): string {
        [$fallback] = self::HERO_FIELDS[$page][$slot];
        return self::isFeatureEnabled('custom_branding')
            ? self::localizedText(self::readCachedSettings(), self::heroColumn($page, $slot, self::locale()), $fallback)
            : lang($fallback);
    }

    public static function getPageText(string $page, string $slot): string {
        [$fallback] = self::pageFields()[$page][$slot];
        return self::localizedText(self::readCachedSettings(), "{$page}_{$slot}_" . self::locale(), $fallback);
    }

    public static function locale(): string {
        return ($_SESSION['lang'] ?? 'ar') === 'en' ? 'en' : 'ar';
    }

    private static function localizedText(array $settings, string $column, ?string $fallback): string {
        $value = $settings[$column] ?? null;
        return is_string($value) && trim($value) !== '' ? $value : ($fallback === null ? '' : lang($fallback));
    }

    private static function readCachedSettings(): array {
        if (self::$cachedSettings === null) {
            try {
                (new self())->getSettings();
            } catch (Throwable $e) {
                self::$cachedSettings = [];
            }
        }
        return self::$cachedSettings;
    }

    public static function hasConfiguredStoreName(array $settings): bool {
        return self::configuredStoreName($settings, 'ar') !== '' || self::configuredStoreName($settings, 'en') !== '';
    }

    private static function configuredStoreName(array $settings, string $locale): string {
        $name = trim((string)($settings['store_name_' . $locale] ?? ''));
        return in_array($name, ['MY Store', self::DEFAULT_STORE_NAMES[$locale]], true) ? '' : $name;
    }

    public static function getErrorBranding(): array {
        return self::getBranding(self::$cachedSettings ?? []);
    }

    public static function getBranding(?array $settings = null): array {
        $settings ??= self::readCachedSettings();
        $branding = [];
        foreach (self::BRANDING_COLUMNS as $key => [, $default]) {
            $branding[$key] = trim((string)($settings[$key] ?? ''));
            if ($branding[$key] === '' && !in_array($key, ['store_name_ar', 'store_name_en'], true)) {
                $branding[$key] = $default;
            }
        }

        $nameAr = self::configuredStoreName($settings, 'ar');
        $nameEn = self::configuredStoreName($settings, 'en');
        $branding['store_name_ar'] = $nameAr !== '' ? $nameAr : ($nameEn !== '' ? $nameEn : self::DEFAULT_STORE_NAMES['ar']);
        $branding['store_name_en'] = $nameEn !== '' ? $nameEn : ($nameAr !== '' ? $nameAr : self::DEFAULT_STORE_NAMES['en']);
        $legacyLogo = (defined('BASE_URL') ? BASE_URL : '/') . 'images/logos/logo.png';
        if (in_array($branding['store_logo'], ['images/logos/logo.png', '/images/logos/logo.png', $legacyLogo], true)) {
            $branding['store_logo'] = self::DEFAULT_STORE_IMAGE;
        }

        if (!preg_match('/^#[0-9a-fA-F]{6}$/D', $branding['primary_color'])) {
            $branding['primary_color'] = self::BRANDING_COLUMNS['primary_color'][1];
        }

        return $branding;
    }

    public static function getStoreName(?string $lang = null): string {
        return self::getBranding()[($lang ?? $_SESSION['lang'] ?? 'ar') === 'en' ? 'store_name_en' : 'store_name_ar'];
    }

    public static function getLogoUrl(): string {
        return self::resolveBrandingImage('store_logo');
    }

    public static function getFaviconUrl(): string {
        $branding = self::getBranding();
        $default = self::BRANDING_COLUMNS['store_favicon'][1];
        foreach ([...array_diff([$branding['store_favicon'], $branding['store_logo']], [$default, self::BRANDING_COLUMNS['store_logo'][1]]), $default] as $candidate) {
            $relative = Product::getLocalImagePath($candidate);
            if ($relative === null) {
                continue;
            }
            $path = realpath(ROOT_DIR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (realpath($path) === $path && ManagedImage::isRasterFile($path)) {
                return '/' . $relative;
            }
        }
        return '/' . self::BRANDING_COLUMNS['store_logo'][1];
    }

    public static function getPrimaryColor(): string {
        return self::isFeatureEnabled('custom_branding')
            ? self::getBranding()['primary_color']
            : self::BRANDING_COLUMNS['primary_color'][1];
    }

    public static function orderCurrency(array $order, ?string $locale = null): string {
        if (in_array($order['payment_method'] ?? '', Order::ONLINE_METHODS, true)) {
            return $order['settlement_currency'] ?? Payment::CURRENCY;
        }
        return self::getCurrency($locale);
    }

    public static function getCurrency(?string $lang = null): string {
        return self::getBranding()[($lang ?? $_SESSION['lang'] ?? 'ar') === 'en' ? 'currency_en' : 'currency_ar'];
    }

    private static function resolveBrandingImage(string $key): string {
        return Product::getImageUrl(self::getBranding()[$key], '/' . self::BRANDING_COLUMNS[$key][1]);
    }
}
