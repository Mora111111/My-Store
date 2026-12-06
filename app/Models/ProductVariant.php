<?php

final class ProductVariant {
    public const STORE_TYPES = ['general', 'clothing', 'footwear', 'electronics', 'perfumes', 'custom'];
    public const DISPLAY_TYPES = ['button', 'color', 'dropdown'];
    private const COLORS = [
        'Black' => ['أسود', '#111827'], 'White' => ['أبيض', '#F9FAFB'], 'Navy' => ['كحلي', '#1E3A8A'],
        'Beige' => ['بيج', '#D6C7B2'], 'Red' => ['أحمر', '#DC2626'], 'Olive' => ['زيتوني', '#4D7C0F'],
        'Brown' => ['بني', '#78350F'], 'Silver' => ['فضي', '#CBD5E1'], 'Gold' => ['ذهبي', '#D4AF37'], 'Blue' => ['أزرق', '#2563EB'],
    ];
    private const PRESETS = [
        'clothing' => ['size' => ['المقاس', 'Size', ['S', 'M', 'L', 'XL', 'XXL']], 'color' => ['اللون', 'Color', ['Black', 'White', 'Navy', 'Beige', 'Red', 'Olive']]],
        'footwear' => ['shoe_size' => ['مقاس الحذاء', 'Shoe size', ['38', '39', '40', '41', '42', '43', '44', '45']], 'color' => ['اللون', 'Color', ['Black', 'White', 'Brown', 'Navy']]],
        'electronics' => ['storage' => ['التخزين', 'Storage', ['64GB', '128GB', '256GB', '512GB', '1TB']], 'ram' => ['الذاكرة', 'RAM', ['4GB', '8GB', '12GB', '16GB']], 'color' => ['اللون', 'Color', ['Black', 'Silver', 'Gold', 'Blue']]],
        'perfumes' => ['volume' => ['الحجم', 'Volume', ['30ml', '50ml', '100ml', '200ml']]],
    ];
    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? Database::getInstance()->getConnection();
    }

    private function query(string $sql, array $params = []): PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function configure(callable $mutation): mixed {
        return (new Branch($this->db))->transaction(function () use ($mutation) {
            $this->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchColumn();
            return $mutation();
        });
    }

    public function storeType(mixed $type, bool $enabled, bool $seed): void {
        if (!in_array($type, self::STORE_TYPES, true)) {
            throw new DomainException('variant_invalid');
        }
        $this->configure(function () use ($type, $enabled, $seed): void {
            $this->query('UPDATE settings SET store_type = ?, variants_enabled = ? WHERE id = 1', [$type, (int)$enabled]);
            if (!$seed) {
                return;
            }
            $attributes = array_column($this->attributes(), null, 'code');
            foreach (self::PRESETS[$type] ?? [] as $code => [$ar, $en, $values]) {
                $display = $code === 'color' ? 'color' : 'button';
                $attribute = $attributes[$code] ?? null;
                $id = $attribute['id'] ?? $this->saveAttribute(null, ['code' => $code, 'name_ar' => $ar, 'name_en' => $en, 'display_type' => $display]);
                $known = array_map('mb_strtolower', array_column($attribute['values'] ?? [], 'value_en'));
                foreach ($values as $order => $value) {
                    if (!in_array(mb_strtolower($value), $known, true)) {
                        [$valueAr, $hex] = self::COLORS[$value] ?? [$value, null];
                        $this->saveValue(null, (int)$id, ['value_ar' => $valueAr, 'value_en' => $value, 'color_hex' => $hex, 'sort_order' => $order]);
                    }
                }
            }
        });
    }

    public function attributes(bool $active = false): array {
        $where = $active ? ' WHERE is_active = 1' : '';
        $attributes = array_column($this->query('SELECT * FROM variant_attributes' . $where . ' ORDER BY sort_order, id')->fetchAll(), null, 'id');
        foreach ($this->query('SELECT * FROM variant_attribute_values' . $where . ' ORDER BY sort_order, id') as $value) {
            if (isset($attributes[$value['attribute_id']])) {
                $attributes[$value['attribute_id']]['values'][$value['id']] = $value;
            }
        }
        return $attributes;
    }

    public static function id(mixed $value): int {
        return Money::positiveInteger($value, 2147483647) ?? throw new DomainException('variant_invalid');
    }

    private static function text(mixed $value, int $length): string {
        return self::optionalText($value, $length) ?? throw new DomainException('variant_invalid');
    }

    private static function optionalText(mixed $value, int $length): ?string {
        try {
            return Setting::optionalText($value ?? '', $length, 'variant_invalid');
        } catch (InvalidArgumentException $error) {
            throw new DomainException($error->getMessage(), 0, $error);
        }
    }

    private static function sortOrder(mixed $raw): int {
        $order = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        return $order === false ? throw new DomainException('variant_invalid') : $order;
    }

    public function saveAttribute(?int $id, array $input): int {
        $code = $input['code'] ?? '';
        $type = $input['display_type'] ?? 'button';
        if (!is_string($code) || !in_array($type, self::DISPLAY_TYPES, true)) {
            throw new DomainException('variant_invalid');
        }
        $code = trim($code);
        if ($code !== '' && !preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $code)) {
            throw new DomainException('variant_invalid');
        }
        $nameEn = self::text($input['name_en'] ?? null, 100);
        $order = $input['sort_order'] ?? '';
        $fields = [self::text($input['name_ar'] ?? null, 100), $nameEn, $type, self::sortOrder($order === '' ? 0 : $order)];
        return $this->configure(function () use ($id, $code, $nameEn, $fields, $type): int {
            $attributes = $this->attributes();
            if ($id === null) {
                $codes = array_fill_keys(array_map('strtolower', array_column($attributes, 'code')), true);
                if ($code === '') {
                    $code = self::generateAttributeCode($nameEn, $codes);
                } elseif (isset($codes[$code])) {
                    throw new DomainException('variant_invalid');
                }
                $this->query('INSERT INTO variant_attributes (code, name_ar, name_en, display_type, sort_order) VALUES (?, ?, ?, ?, ?)', [$code, ...$fields]);
                return (int)$this->db->lastInsertId();
            }
            $old = $attributes[$id] ?? throw new DomainException('variant_invalid');
            if (($code !== '' && $old['code'] !== $code) || ($old['display_type'] !== $type && !empty($old['values']))) {
                throw new DomainException('variant_invalid');
            }
            $this->query('UPDATE variant_attributes SET name_ar = ?, name_en = ?, display_type = ?, sort_order = ? WHERE id = ?', [...$fields, $id]);
            return $id;
        });
    }

    private static function generateAttributeCode(string $name, array $existing): string {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        if ($base === '') {
            $base = 'attr_' . substr(hash('sha256', $name), 0, 12);
        } elseif (!ctype_alpha($base[0])) {
            $base = 'attr_' . $base;
        }
        $code = rtrim(substr($base, 0, 50), '-');
        for ($index = 2; isset($existing[$code]); $index++) {
            $suffix = '-' . $index;
            $code = rtrim(substr($base, 0, 50 - strlen($suffix)), '-') . $suffix;
        }
        return $code;
    }

    public function saveValue(?int $id, int $attributeId, array $input): int {
        return $this->configure(function () use ($id, $attributeId, $input): int {
            $attribute = $this->attributes()[$attributeId] ?? throw new DomainException('variant_invalid');
            $hex = $input['color_hex'] ?? null;
            if ($attribute['display_type'] === 'color') {
                if (!is_string($hex) || !preg_match('/^#[0-9A-Fa-f]{6}$/D', $hex)) {
                    throw new DomainException('variant_invalid');
                }
                $hex = strtoupper($hex);
            } else {
                $hex = null;
            }
            $fields = [self::text($input['value_ar'] ?? null, 100), self::text($input['value_en'] ?? null, 100), $hex, self::sortOrder($input['sort_order'] ?? 0)];
            $values = $attribute['values'] ?? [];
            if (($id !== null && !isset($values[$id])) || array_filter($values, static fn(array $value): bool => mb_strtolower($value['value_en']) === mb_strtolower($fields[1]) && (int)$value['id'] !== $id)) {
                throw new DomainException('variant_invalid');
            }
            if ($id === null) {
                $this->query('INSERT INTO variant_attribute_values (value_ar, value_en, color_hex, sort_order, attribute_id) VALUES (?, ?, ?, ?, ?)', [...$fields, $attributeId]);
                return (int)$this->db->lastInsertId();
            }
            $this->query('UPDATE variant_attribute_values SET value_ar = ?, value_en = ?, color_hex = ?, sort_order = ? WHERE id = ?', [...$fields, $id]);
            return $id;
        });
    }

    public function changeAttribute(int $id, bool $delete): void {
        $this->configure(function () use ($id, $delete): void {
            if (!isset($this->attributes()[$id])) {
                throw new DomainException('variant_invalid');
            }
            if ($delete) {
                $this->query('DELETE FROM variant_attribute_values WHERE attribute_id = ?', [$id]);
                $this->query('DELETE FROM variant_attributes WHERE id = ?', [$id]);
            } else {
                $this->query('UPDATE variant_attributes SET is_active = NOT is_active WHERE id = ?', [$id]);
            }
        });
    }

    public function deleteValue(int $id): void {
        $this->configure(function () use ($id): void {
            if ($this->query('DELETE FROM variant_attribute_values WHERE id = ?', [$id])->rowCount() !== 1) {
                throw new DomainException('variant_invalid');
            }
        });
    }

    public function grouped(?array $productIds = null, bool $active = true, bool $lock = false): array {
        if ($productIds === []) {
            return [];
        }
        $sql = 'SELECT * FROM product_variants WHERE ' . ($active ? 'is_active = 1' : '1 = 1');
        if ($productIds !== null) {
            $sql .= ' AND product_id IN (' . implode(', ', array_fill(0, count($productIds), '?')) . ')';
        }
        $grouped = [];
        foreach ($this->query($sql . ' ORDER BY product_id, id' . ($lock ? ' FOR UPDATE' : ''), $productIds ?? []) as $row) {
            $row['options'] = json_decode($row['options_json'], true, 12, JSON_THROW_ON_ERROR);
            $grouped[$row['product_id']][$row['id']] = $row;
        }
        return $grouped;
    }

    public function hasActive(int $productId): bool {
        return (bool)$this->query('SELECT 1 FROM product_variants WHERE product_id = ? AND is_active = 1 LIMIT 1', [$productId])->fetchColumn();
    }

    public function stocks(array $variantIds, ?int $branch = null, bool $lock = false): array {
        if (!$variantIds) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($variantIds), '?'));
        $where = $branch === null ? '' : ' AND branch_id = ?';
        $result = [];
        foreach ($this->query("SELECT variant_id, branch_id, stock FROM branch_variant_stock WHERE variant_id IN ($slots)$where ORDER BY variant_id, branch_id"
            . ($lock ? ' FOR UPDATE' : ''), $branch === null ? $variantIds : [...$variantIds, $branch]) as $row) {
            $result[$row['variant_id']][$row['branch_id']] = (int)$row['stock'];
        }
        return $result;
    }

    private function forProduct(int $productId, callable $mutation): mixed {
        $branches = new Branch($this->db);
        return $branches->transaction(function () use ($branches, $productId, $mutation) {
            $active = $branches->active(true);
            if (!$this->query('SELECT id FROM products WHERE id = ? FOR UPDATE', [$productId])->fetchColumn()) {
                throw new DomainException('checkout_stock_unavailable');
            }
            return $mutation($active);
        });
    }

    private function combinations(mixed $input): array {
        if (!is_array($input)) {
            throw new DomainException('variant_invalid');
        }
        $attributes = $this->attributes(true);
        if (array_diff_key($input, $attributes)) {
            throw new DomainException('variant_invalid');
        }
        $combinations = [[]];
        foreach ($attributes as $attribute) {
            $choices = $input[$attribute['id']] ?? [];
            if (!is_array($choices)) {
                throw new DomainException('variant_invalid');
            }
            $next = [];
            $choices = array_filter($choices, static fn(mixed $value): bool => $value !== '');
            foreach (array_unique(array_map(self::id(...), $choices)) as $id) {
                $value = $attribute['values'][$id] ?? throw new DomainException('variant_invalid');
                $option = array_intersect_key($value, array_flip(['id', 'value_ar', 'value_en', 'color_hex'])) + array_intersect_key($attribute, array_flip(['code', 'name_ar', 'name_en', 'display_type']));
                foreach ($combinations as $variant) {
                    $next[] = $variant + [$attribute['code'] => $option];
                    if (count($next) > 100) {
                        throw new DomainException('variant_limit');
                    }
                }
            }
            $combinations = $next ?: $combinations;
        }
        foreach ($combinations as &$options) {
            if (!$options) {
                throw new DomainException('variant_invalid');
            }
            ksort($options, SORT_STRING);
        }
        return $combinations;
    }

    private static function price(mixed $raw): ?string {
        return Money::optionalCatalog($raw, 'variant_invalid');
    }

    public function createVariants(int $productId, array $input): int {
        return $this->forProduct($productId, function (array $branches) use ($productId, $input): int {
            $this->query('SELECT id FROM settings WHERE id = 1 LOCK IN SHARE MODE')->fetchColumn();
            $combinations = $this->combinations($input['options'] ?? null);
            $this->requireNoSimpleReservations($productId);
            $sku = self::optionalText($input['sku'] ?? null, 80);
            $price = self::price($input['price'] ?? null);
            $cost = self::price($input['cost_price'] ?? null);
            $stocks = (new Branch($this->db))->adminStockMap($input['branch_stock'] ?? null, $input['quantity'] ?? '0');
            $created = 0;
            foreach ($combinations as $options) {
                $signature = implode(':', array_column($options, 'id'));
                $signature = strlen($signature) <= 255 ? $signature : hash('sha256', $signature);
                $labels = array_map(static fn(string $locale): string => mb_substr(implode(' / ', array_column($options, 'value_' . $locale)), 0, 255), ['ar', 'en']);
                $insert = $this->query('INSERT INTO product_variants (product_id, sku, label_ar, label_en, option_signature, options_json, price, cost_price)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                    [$productId, count($combinations) === 1 ? $sku : null, ...$labels, $signature, json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $price, $cost]);
                if ($insert->rowCount() === 1) {
                    $id = (int)$this->db->lastInsertId();
                    $this->query('INSERT INTO branch_variant_stock (branch_id, variant_id, stock) SELECT id, ?, 0 FROM branches', [$id]);
                    $this->setStocks($id, $stocks, $branches);
                    $created++;
                }
            }
            if ($created) {
                $this->sync($productId, $branches);
            }
            return $created;
        });
    }

    private function requireNoSimpleReservations(int $productId): void {
        if ($this->hasActive($productId)) {
            return;
        }
        foreach ($this->query('SELECT products FROM orders WHERE status NOT IN (?, ?)
            AND (JSON_CONTAINS(products, JSON_OBJECT(\'id\', CAST(? AS UNSIGNED))) OR JSON_CONTAINS(products, JSON_OBJECT(\'id\', ?)))',
            [Order::CANCELED, Order::COMPLETED, $productId, (string)$productId]) as $order) {
            foreach (Order::productItems($order) as $item) {
                if ((int)($item['id'] ?? 0) === $productId && empty($item['variant_id']) && empty($item['stock_variants'])) {
                    throw new DomainException('variant_legacy_open');
                }
            }
        }
    }

    public function updateVariant(int $productId, int $id, array $input): void {
        $this->forProduct($productId, function (array $branches) use ($productId, $id, $input): void {
            $variant = $this->requireVariant($productId, $id);
            if (array_key_exists('is_active', $input) || array_key_exists('price', $input) || array_key_exists('cost_price', $input) || array_key_exists('sku', $input)) {
                $active = $input['is_active'] ?? (string)$variant['is_active'];
                if (!in_array($active, ['0', '1'], true)) {
                    throw new DomainException('variant_invalid');
                }
                if ($active === '1' && !$variant['is_active']) {
                    $this->requireNoSimpleReservations($productId);
                }
                $sku = array_key_exists('sku', $input) ? self::optionalText($input['sku'], 80) : $variant['sku'];
                $price = array_key_exists('price', $input) ? self::price($input['price']) : $variant['price'];
                $cost = array_key_exists('cost_price', $input) ? self::price($input['cost_price']) : $variant['cost_price'];
                $this->query('UPDATE product_variants SET sku = ?, price = ?, cost_price = ?, is_active = ? WHERE id = ?', [$sku, $price, $cost, $active, $id]);
            }
            if (isset($input['branch_stock']) || isset($input['quantity'])) {
                $this->setStocks($id, (new Branch($this->db))->adminStockMap($input['branch_stock'] ?? null, $input['quantity'] ?? '0'), $branches);
            }
            $this->sync($productId, $branches, (bool)$variant['is_active']);
        });
    }

    public function deleteVariant(int $productId, int $id): void {
        $this->forProduct($productId, function (array $branches) use ($productId, $id): void {
            $variant = $this->requireVariant($productId, $id);
            if ($this->query("SELECT id FROM orders WHERE status NOT IN (?, ?)
                AND (JSON_CONTAINS(products, JSON_OBJECT('variant_id', CAST(? AS UNSIGNED))) OR JSON_SEARCH(products, 'one', ?, NULL, '\$[*].stock_variants[*].id') IS NOT NULL) LIMIT 1",
                [Order::CANCELED, Order::COMPLETED, $id, (string)$id])->fetchColumn()) {
                throw new DomainException('variant_in_use');
            }
            $this->query('DELETE FROM branch_variant_stock WHERE variant_id = ?', [$id]);
            $this->query('DELETE FROM product_variants WHERE id = ?', [$id]);
            $this->sync($productId, $branches, (bool)$variant['is_active']);
        });
    }

    private function requireVariant(int $productId, int $id): array {
        return $this->query('SELECT * FROM product_variants WHERE id = ? AND product_id = ? FOR UPDATE', [$id, $productId])->fetch()
            ?: throw new DomainException('variant_invalid');
    }

    private function setStocks(int $id, array $stocks, array $branches): void {
        foreach ($stocks as $branch => $stock) {
            if (!isset($branches[$branch])) {
                throw new DomainException('branch_invalid');
            }
            $this->query('INSERT INTO branch_variant_stock (branch_id, variant_id, stock) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE stock = VALUES(stock)', [$branch, $id, $stock]);
        }
    }

    public function sync(int $productId, array $activeBranches, bool $resetSimple = false): void {
        $variants = $this->grouped([$productId], false, true)[$productId] ?? [];
        $stocks = $this->stocks(array_keys($variants), null, true);
        $managesStock = false;
        $sums = [];
        foreach ($variants as $id => $variant) {
            $byBranch = $stocks[$id] ?? [];
            $total = array_sum(array_intersect_key($byBranch, $activeBranches));
            if ($total > 2147483647) {
                throw new DomainException('invalid_product_price_or_stock');
            }
            $this->query('UPDATE product_variants SET stock = ? WHERE id = ?', [$total, $id]);
            if ($variant['is_active']) {
                $managesStock = true;
                foreach ($byBranch as $branch => $stock) {
                    $sums[$branch] = ($sums[$branch] ?? 0) + $stock;
                }
            }
        }
        if ($managesStock || $resetSimple) {
            $this->query('UPDATE branch_product_stock SET stock = 0 WHERE product_id = ?', [$productId]);
            foreach ($sums as $branch => $stock) {
                if ($stock > 2147483647) {
                    throw new DomainException('invalid_product_price_or_stock');
                }
                $this->query('INSERT INTO branch_product_stock (branch_id, product_id, stock) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE stock = VALUES(stock)', [$branch, $productId, $stock]);
            }
        }
        Branch::syncProductTotalStock($productId, $this->db);
    }

    public function seedBranch(int $branch): void {
        $this->query('INSERT IGNORE INTO branch_variant_stock (branch_id, variant_id, stock) SELECT ?, id, 0 FROM product_variants', [$branch]);
    }

    public function removeBranch(int $branch): void {
        $this->query('DELETE FROM branch_variant_stock WHERE branch_id = ?', [$branch]);
    }

    public function branchProducts(int $branch): array {
        return $this->query('SELECT DISTINCT v.product_id FROM product_variants v JOIN branch_variant_stock s ON s.variant_id = v.id
            WHERE s.branch_id = ? AND s.stock <> 0 ORDER BY v.product_id', [$branch])->fetchAll(PDO::FETCH_COLUMN);
    }

    public function removeProduct(int $productId): void {
        $this->query('DELETE s FROM branch_variant_stock s JOIN product_variants v ON v.id = s.variant_id WHERE v.product_id = ?', [$productId]);
        $this->query('DELETE FROM product_variants WHERE product_id = ?', [$productId]);
    }

    public function changeStock(int $branch, int $productId, array $quantities, bool $reserve): void {
        $this->forProduct($productId, function (array $branches) use ($branch, $productId, $quantities, $reserve): void {
            foreach ($quantities as $id => $quantity) {
                $variant = $this->requireVariant($productId, $id);
                if ($reserve) {
                    $updated = $this->query('UPDATE branch_variant_stock SET stock = stock - ? WHERE branch_id = ? AND variant_id = ? AND stock >= ?', [$quantity, $branch, $id, $quantity]);
                    if (!$variant['is_active'] || $updated->rowCount() !== 1) {
                        throw new DomainException('checkout_branch_stock_unavailable');
                    }
                } else {
                    $this->query('INSERT INTO branch_variant_stock (branch_id, variant_id, stock) VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE stock = stock + VALUES(stock)', [$branch, $id, $quantity]);
                }
            }
            $this->sync($productId, $branches);
        });
    }

    public static function displayPrices(array $product, array $variants, array $offers): array {
        $prices = array_map(static function (array $variant) use ($product, $offers): array {
            if ($variant['price'] !== null) {
                $product['price'] = $variant['price'];
                $product['old_price'] = null;
            }
            return Product::catalogPrice($product, $offers);
        }, $variants);
        return $prices;
    }

    public static function cardPricing(array $product, array $variants, array $offers): array {
        if (!$variants) {
            return Product::catalogPrice($product, $offers);
        }
        $prices = self::displayPrices($product, $variants, $offers);
        uasort($prices, static fn(array $a, array $b): int => $a['effective_price'] <=> $b['effective_price']);
        $lowest = reset($prices);
        return $lowest + ['variant_choice' => true, 'variant_range' => $lowest['effective_price'] !== end($prices)['effective_price']];
    }
}
