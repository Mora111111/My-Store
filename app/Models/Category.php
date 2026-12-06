<?php

class Category {
    public const VALUE_LIMIT = 50;
    public const DEFAULT_ICON = 'fa-solid fa-tag';

    private PDO $db;
    private static bool $tableChecked = false;
    private static ?array $cachedAll = null;
    private static ?array $cachedActive = null;

    private const LEGACY = [
        'phones' => ['هواتف', 'Phones', 'fa-solid fa-mobile-screen-button'],
        'tablets' => ['جهاز لوحي', 'Tablets', 'fa-solid fa-tablet-screen-button'],
        'laptops' => ['لابتوب', 'Laptops', 'fa-solid fa-laptop'],
        'smartwatches' => ['ساعات ذكية', 'Smart Watches', 'fa-solid fa-clock'],
        'flash-drives' => ['فلاشات', 'Flash Drives', 'fa-solid fa-hard-drive'],
        'cameras' => ['كاميرات', 'Cameras', 'fa-solid fa-camera'],
        'routers' => ['راوترات', 'Routers', 'fa-solid fa-wifi'],
        'accessories' => ['اكسسوارات', 'Accessories', 'fa-solid fa-headphones'],
        'used' => ['مستعمل', 'Used', 'fa-solid fa-rotate', 'Used Devices'],
    ];

    public function __construct(bool $seedLegacy = true) {
        $this->db = Database::getInstance()->getConnection();
        $this->ensureTableExists($seedLegacy);
    }

    private function ensureTableExists(bool $seedLegacy): void {
        if (self::$tableChecked) {
            return;
        }

        self::$tableChecked = true;
        try {
            $nextId = $this->db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories'")->fetchColumn();
            if ($nextId === false) {
                Schema::table($this->db, 'categories', "CREATE TABLE IF NOT EXISTS categories (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    slug VARCHAR(120) NOT NULL UNIQUE,
                    name_ar VARCHAR(150) NOT NULL,
                    name_en VARCHAR(150) NOT NULL,
                    icon VARCHAR(100) DEFAULT 'fa-solid fa-tag',
                    sort_order INT NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_categories_active_sort (is_active, sort_order, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            }

            if ($seedLegacy && ($nextId === false || (int)$nextId === 1)
                && (int)$this->db->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 0
                && $this->shouldSeedLegacyCategories()) {
                $this->seed((new Product())->getCategories());
            }
        } catch (Throwable $e) {
            error_log('Category initialization failed: ' . $e->getMessage());
        }
    }

    private function shouldSeedLegacyCategories(): bool {
        $hasFlag = $this->db->query("SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'seed_legacy_categories'")->fetchColumn();
        if ($hasFlag === false) {
            return true;
        }

        return (int)$this->db->query('SELECT seed_legacy_categories FROM settings WHERE id = 1')->fetchColumn() === 1;
    }

    public function seedDefaultCategories(): int {
        return $this->seed([]);
    }

    private function seed(array $storedValues): int {
        $rows = [];
        $seenSlugs = [];
        foreach ($storedValues ?: array_keys(self::LEGACY) as $value) {
            $value = trim($value);
            $legacySlug = self::toSlug($value);
            foreach (self::LEGACY as $slug => $legacy) {
                [$nameAr, $nameEn] = $legacy;
                $legacyAliases = array_slice($legacy, 3);
                if ($legacySlug === $slug || in_array($legacySlug, array_map([self::class, 'toSlug'], [$nameAr, $nameEn, ...$legacyAliases]), true)) {
                    $legacySlug = $slug;
                    break;
                }
            }

            if (isset(self::LEGACY[$legacySlug])) {
                if (isset($seenSlugs[$legacySlug])) {
                    continue;
                }
                $slug = $legacySlug;
                [$nameAr, $nameEn, $icon] = self::LEGACY[$slug];
            } else {
                $slug = self::uniqueSlug($value, $seenSlugs);
                $nameAr = $nameEn = $value;
                $icon = self::DEFAULT_ICON;
            }

            $seenSlugs[$slug] = true;
            array_push($rows, $slug, $nameAr, $nameEn, $icon, count($seenSlugs) - 1);
        }

        if (!$rows) {
            return 0;
        }

        $size = count($seenSlugs);
        $inserted = 0;
        try {
            $this->withCategoryCreation($size, function () use ($size, $rows, &$inserted): bool {
                $placeholders = implode(', ', array_fill(0, $size, '(?, ?, ?, ?, ?)'));
                $stmt = $this->db->prepare("INSERT INTO categories (slug, name_ar, name_en, icon, sort_order) VALUES $placeholders");
                if (!$stmt->execute($rows)) {
                    return false;
                }
                $inserted = $stmt->rowCount();
                return true;
            }, onlyIfEmpty: true);
        } catch (DomainException $error) {
            if ($error->getMessage() !== 'plan_quota_reached') {
                throw $error;
            }
        }
        if ($inserted > 0) {
            self::$cachedAll = self::$cachedActive = null;
        }
        return $inserted;
    }

    public function getAll(): array {
        return self::$cachedAll ??= $this->db->query('SELECT * FROM categories ORDER BY sort_order, id')->fetchAll();
    }

    public function getActive(): array {
        return self::$cachedActive ??= array_values(array_filter($this->getAll(), static fn(array $row): bool => (int)$row['is_active'] === 1));
    }

    public function findById(int $id): ?array {
        foreach ($this->getAll() as $category) {
            if ((int)$category['id'] === $id) {
                return $category;
            }
        }
        return null;
    }

    public function findByIdentifier(string $value): ?array {
        return self::resolveIdentifier($value, $this->getAll());
    }

    private static function resolveIdentifier(string $value, array $categories): ?array {
        $value = mb_strtolower(trim($value), 'UTF-8');
        if ($value === '') {
            return null;
        }

        $slug = self::toSlug($value);
        $slugMatch = null;
        foreach ($categories as $category) {
            foreach (self::identifiers($category) as $identifier) {
                if ($value === mb_strtolower($identifier, 'UTF-8')) {
                    return $category;
                }
            }
            if ($slug !== '' && $slug === $category['slug']) {
                $slugMatch = $category;
            }
        }
        return $slugMatch;
    }

    public function filterProducts(array $products, array $category): array {
        return array_values(array_filter($products, function (array $product) use ($category): bool {
            return ($this->findByIdentifier($product['category_class'])['id'] ?? null) === $category['id'];
        }));
    }

    public function getProductCounts(): array {
        $counts = array_fill_keys(array_column($this->getAll(), 'id'), 0);
        $rows = $this->db->query("SELECT category_class, COUNT(*) AS product_count FROM products WHERE TRIM(category_class) <> '' GROUP BY category_class")->fetchAll();
        foreach ($rows as $row) {
            $category = $this->findByIdentifier($row['category_class']);
            if ($category !== null) {
                $counts[$category['id']] += (int)$row['product_count'];
            }
        }
        return $counts;
    }

    public function create(array $data, ?int &$createdId = null): bool {
        return $this->withCategoryCreation(1, function (array $categories) use ($data, &$createdId): bool {
            $data = self::validate($data);
            $slugs = array_fill_keys(array_column($categories, 'slug'), true);
            $slug = $data['slug'] ?? self::uniqueSlug($data['name_en'], $slugs);
            $this->checkDuplicates($slug, $data, $categories);

            $stmt = $this->db->prepare('INSERT INTO categories (slug, name_ar, name_en, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)');
            if (!$stmt->execute([$slug, ...self::fieldValues($data)])) {
                return false;
            }
            $createdId = (int)$this->db->lastInsertId();
            return true;
        });
    }

    private function withCategoryCreation(int $size, callable $create, bool $onlyIfEmpty = false): bool {
        return Plan::withQuotaLock($this->db, 'categories', function () use ($size, $create, $onlyIfEmpty): bool {
            $save = function () use ($size, $create, $onlyIfEmpty): bool {
                $categories = $this->db->query('SELECT * FROM categories ORDER BY id FOR UPDATE')->fetchAll();
                if ($onlyIfEmpty && $categories) {
                    return true;
                }
                Plan::requireCapacity('categories', count($categories) + $size - 1);
                return $create($categories);
            };
            return $this->db->inTransaction() ? $save() : $this->write($save);
        });
    }

    public function update(int $id, array $data): bool {
        return $this->write(function () use ($id, $data): bool {
            $categories = $this->db->query('SELECT * FROM categories ORDER BY id FOR UPDATE')->fetchAll();
            $existing = array_column($categories, null, 'id')[$id] ?? null;
            if ($existing === null) {
                return false;
            }

            $slug = $existing['slug'];
            $data = self::validate(['slug' => $slug] + $data + $existing);
            $this->checkDuplicates($slug, $data, $categories, $id);
            $stmt = $this->db->prepare('UPDATE categories SET name_ar = ?, name_en = ?, icon = ?, sort_order = ?, is_active = ? WHERE id = ?');
            if (!$stmt->execute([...self::fieldValues($data), $id])) {
                return false;
            }

            if ($data['name_ar'] !== $existing['name_ar'] || $data['name_en'] !== $existing['name_en']) {
                $aliases = $this->getReferenceValues($existing, $categories);
                $placeholders = implode(', ', array_fill(0, count($aliases), '?'));
                $stmt = $this->db->prepare("UPDATE products SET category_class = ? WHERE TRIM(category_class) IN ($placeholders)");
                return $stmt->execute([$data['name_ar'], ...$aliases]);
            }

            return true;
        });
    }

    public function delete(int $id): bool {
        return $this->write(function () use ($id): bool {
            $categories = $this->db->query('SELECT * FROM categories ORDER BY id FOR UPDATE')->fetchAll();
            $category = array_column($categories, null, 'id')[$id] ?? null;
            if ($category === null) {
                return false;
            }

            $aliases = $this->getReferenceValues($category, $categories);
            $placeholders = implode(', ', array_fill(0, count($aliases), '?'));
            $stmt = $this->db->prepare("SELECT id FROM products WHERE TRIM(category_class) IN ($placeholders) LIMIT 1 FOR UPDATE");
            $stmt->execute($aliases);
            if ($stmt->fetchColumn() !== false) {
                return false;
            }

            $stmt = $this->db->prepare('DELETE FROM categories WHERE id = ?');
            return $stmt->execute([$id]);
        });
    }

    public function withProductCategory(int $id, callable $save): bool {
        $action = function () use ($id, $save): bool {
            $category = $this->lockCategory($id);
            return $category !== null && self::validName($category['name_ar']) && $save($category['name_ar']);
        };
        return $this->db->inTransaction() ? $action() : $this->write($action);
    }

    public static function getLocalizedName(array $category, ?string $lang = null): string {
        return $category[($lang ?? $_SESSION['lang'] ?? 'ar') === 'en' ? 'name_en' : 'name_ar'];
    }

    public static function translateValue(string $storedValue, ?string $lang = null): string {
        try {
            $category = (new self())->findByIdentifier($storedValue);
            return $category === null ? $storedValue : self::getLocalizedName($category, $lang);
        } catch (Throwable $e) {
            return $storedValue;
        }
    }

    public static function isValidIcon(string $icon): bool {
        return strlen($icon) <= 100 && preg_match('/^[a-zA-Z0-9\-\s]+$/D', $icon) === 1;
    }

    private static function validName(string $value): bool {
        return $value !== '' && mb_strlen($value, 'UTF-8') <= self::VALUE_LIMIT && preg_match('/^[^\p{Cc}]+$/uD', $value) === 1;
    }

    private static function validate(array $data): array {
        foreach (['name_ar', 'name_en'] as $field) {
            $data[$field] = is_string($data[$field] ?? null) ? trim($data[$field]) : '';
            if (!self::validName($data[$field])) {
                throw new InvalidArgumentException('category_invalid_name');
            }
        }

        if (isset($data['slug'])) {
            $data['slug'] = self::toSlug((string)$data['slug']);
            if (!self::validName($data['slug'])) {
                throw new InvalidArgumentException('category_invalid_slug');
            }
        }

        $data['icon'] = trim((string)($data['icon'] ?? '')) ?: self::DEFAULT_ICON;
        if (!self::isValidIcon($data['icon'])) {
            throw new InvalidArgumentException('category_invalid_icon');
        }
        $data['sort_order'] = max(-2147483648, min(2147483647, (int)($data['sort_order'] ?? 0)));
        $data['is_active'] = (int)($data['is_active'] ?? 1) === 1 ? 1 : 0;
        return $data;
    }

    private static function fieldValues(array $data): array {
        return [$data['name_ar'], $data['name_en'], $data['icon'], $data['sort_order'], $data['is_active']];
    }

    private function getReferenceValues(array $category, array $categories): array {
        $values = self::identifiers($category);
        foreach ((new Product())->getCategories() as $value) {
            if ((self::resolveIdentifier($value, $categories)['id'] ?? null) === $category['id']) {
                $values[] = $value;
            }
        }
        return array_values(array_unique($values));
    }

    private static function identifiers(array $category): array {
        $values = [$category['slug'], $category['name_ar'], $category['name_en']];
        if (isset(self::LEGACY[$category['slug']])) {
            $legacy = self::LEGACY[$category['slug']];
            [$nameAr, $nameEn] = $legacy;
            array_push($values, $nameAr, $nameEn, ...array_slice($legacy, 3));
        }
        return array_values(array_unique($values));
    }

    private static function toSlug(string $value): string {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower(trim($value), 'UTF-8')) ?? '', '-');
    }

    private static function uniqueSlug(string $name, array $existing): string {
        $base = self::toSlug($name) ?: 'category';
        $slug = mb_substr($base, 0, self::VALUE_LIMIT, 'UTF-8');
        for ($index = 2; isset($existing[$slug]); $index++) {
            $suffix = '-' . $index;
            $slug = mb_substr($base, 0, self::VALUE_LIMIT - strlen($suffix), 'UTF-8') . $suffix;
        }
        return $slug;
    }

    private function checkDuplicates(string $slug, array $data, array $categories, ?int $id = null): void {
        $values = self::identifiers(['slug' => $slug] + $data);
        $stmt = $this->db->prepare('SELECT id FROM categories WHERE id <> ? AND (slug IN (?, ?, ?) OR name_ar IN (?, ?, ?) OR name_en IN (?, ?, ?)) LIMIT 1');
        $names = [$slug, $data['name_ar'], $data['name_en']];
        $stmt->execute([$id ?? 0, ...$names, ...$names, ...$names]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('category_duplicate');
        }

        $normalized = static fn(array $items): array => array_map(static fn(string $item): string => mb_strtolower($item, 'UTF-8'), $items);
        $values = $normalized($values);
        foreach ($categories as $category) {
            if ((int)$category['id'] !== $id && array_intersect($values, $normalized(self::identifiers($category)))) {
                throw new DomainException('category_duplicate');
            }
        }
    }

    private function lockCategory(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM categories WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private function write(callable $action): bool {
        $this->db->beginTransaction();
        try {
            if (!$action()) {
                $this->db->rollBack();
                self::$cachedAll = self::$cachedActive = null;
                return false;
            }

            $this->db->commit();
            self::$cachedAll = self::$cachedActive = null;
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
