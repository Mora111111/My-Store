<?php
class Product {
    public const IMAGE_FIELDS = ['image' => 'image_url', 'image_2' => 'image_2', 'image_3' => 'image_3', 'image_4' => 'image_4'];
    public const CATALOG_SORTS = [
        'newest', 'price_asc', 'price_desc', 'name_asc', 'rating_desc', 'discount_desc',
    ];
    private const CATALOG_PAGE_SIZE = 12;
    private PDO $db;
    private static bool $checked = false;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getAll(): array {
        $stmt = $this->db->query("SELECT * FROM products ORDER BY id DESC");
        return $stmt->fetchAll();
    }

    public function getAllWithStock(?int $branch = null, bool $aggregate = false): array {
        $branch = (new Branch($this->db))->sellableStockBranch($branch, $aggregate);
        [$stock, $join, $values] = self::stockQuery($branch);
        $stmt = $this->db->prepare("SELECT p.*, $stock AS quantity FROM products p$join ORDER BY p.id DESC");
        $stmt->execute($values);
        return $stmt->fetchAll();
    }

    public function ids(): iterable {
        $stmt = $this->db->query('SELECT id FROM products ORDER BY id');
        while (($id = $stmt->fetchColumn()) !== false) {
            yield (int)$id;
        }
    }

    public function search(string $keyword): array {
        [$conditions, $params] = self::searchTerms($keyword);
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $stmt = $this->db->prepare('SELECT * FROM products' . $where . ' ORDER BY id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function catalogPage(array $input): array {
        $reviewsEnabled = Setting::isFeatureEnabled('comments');
        $sorts = $reviewsEnabled ? self::CATALOG_SORTS : array_diff(self::CATALOG_SORTS, ['rating_desc']);
        $categories = new Category();
        $activeCategories = array_column($categories->getActive(), null, 'slug');
        $brands = $this->brands();
        $branchModel = new Branch($this->db);
        $branches = $branchModel->checkoutOptions();
        [$filters, $params, $badBranch] = $this->catalogFilters($input, $categories, $activeCategories, $brands, $branches, $sorts, $reviewsEnabled);
        $selectedBranch = $filters['branch_id'];
        $stockBranch = $branchModel->sellableStockBranch($selectedBranch, aggregate: true);
        $variantModel = new ProductVariant($this->db);
        $variants = $variantModel->grouped();
        $attributes = array_column($variantModel->attributes(true), null, 'code');
        $filters['attrs'] = self::selectedAttributes($input['attrs'] ?? null, $attributes, (bool)$variants);
        if ($filters['attrs']) {
            $params['attrs'] = $filters['attrs'];
        }
        $variantStocks = [];
        if ($variants && $stockBranch !== null && ($selectedBranch !== null || $filters['in_stock'])) {
            $variantStocks = $variantModel->stocks(array_merge(...array_map('array_keys', $variants)), $stockBranch);
        }
        $facets = [
            'categories' => array_fill_keys(array_keys($activeCategories), 0),
            'brands' => array_fill_keys($brands, 0),
            'attrs' => [],
            'in_stock' => 0, 'on_sale' => 0, 'rating' => $reviewsEnabled ? [3 => 0, 4 => 0, 5 => 0] : [], 'min' => null, 'max' => null,
        ];
        $matches = [];
        if (!$badBranch) {
            $offers = self::catalogOffers();
            $categoryCache = [];
            foreach ($this->catalogRows($filters['search'], $stockBranch, onlyInStock: $selectedBranch !== null) as $row) {
                $category = $categoryCache[$row['category_class']] ??= $categories->findByIdentifier($row['category_class'])['slug'] ?? '';
                $options = $variants[$row['id']] ?? [];
                $row += ProductVariant::cardPricing($row, $options, $offers);
                if ($selectedBranch !== null || $filters['in_stock']) {
                    $options = array_filter($options, static fn(array $variant): bool => (int)($stockBranch === null
                        ? $variant['stock'] : ($variantStocks[$variant['id']][$stockBranch] ?? 0)) > 0);
                }
                $excluded = self::catalogExclusions($row, $category, $filters);
                if (!$excluded) {
                    self::collectAttributeFacets($facets['attrs'], $options, $attributes, $filters['attrs']);
                }
                if ($filters['attrs'] && !array_filter($options, static fn(array $variant): bool => self::matchesAttributes($variant['options'], $filters['attrs']))) {
                    $excluded['attrs'] = true;
                }
                self::collectFacets($facets, $row, $category, $excluded);
                if (!$excluded) {
                    $matches[] = $row;
                }
            }
        }
        self::sortCatalog($matches, $filters['sort']);
        $total = count($matches);
        $pages = max(1, (int)ceil($total / self::CATALOG_PAGE_SIZE));
        $requested = Money::positiveInteger($input['page'] ?? null, 2147483647) ?? 1;
        $page = min($requested, $pages);
        $offset = ($page - 1) * self::CATALOG_PAGE_SIZE;
        $items = $this->catalogImages(array_slice($matches, $offset, self::CATALOG_PAGE_SIZE));
        return [
            'items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'first' => $items ? $offset + 1 : 0, 'last' => $items ? $offset + count($items) : 0,
            'filters' => $filters, 'params' => $params, 'bad_branch' => $badBranch, 'categories' => $activeCategories,
            'branches' => $branches, 'facets' => $facets, 'variant_attributes' => $attributes, 'price_presets' => self::pricePresets($facets['min'], $facets['max']),
            'sorts' => $sorts, 'reviews_enabled' => $reviewsEnabled,
        ];
    }

    private static function selectedAttributes(mixed $input, array $attributes, bool $enabled): array {
        $selected = [];
        if (!$enabled || !is_array($input)) {
            return $selected;
        }
        foreach ($attributes as $code => $attribute) {
            $values = self::filterValues($input[$code] ?? [], 10);
            foreach ($values as $value) {
                $id = Money::positiveInteger($value, 2147483647);
                if ($id !== null && isset($attribute['values'][$id])) {
                    $selected[$code][] = $id;
                }
            }
        }
        return $selected;
    }

    private static function matchesAttributes(array $options, array $selected): bool {
        foreach ($selected as $code => $values) {
            if (!in_array((int)($options[$code]['id'] ?? 0), $values, true)) {
                return false;
            }
        }
        return true;
    }

    private static function collectAttributeFacets(array &$facets, array $variants, array $attributes, array $selected): void {
        $seen = [];
        foreach ($variants as $variant) {
            foreach ($variant['options'] as $code => $option) {
                $id = $option['id'];
                if (!isset($seen[$code][$id])
                    && isset($attributes[$code]['values'][$id])
                    && self::matchesAttributes($variant['options'], array_diff_key($selected, [$code => true]))) {
                    $seen[$code][$id] = true;
                    $facets[$code][$id] = ($facets[$code][$id] ?? 0) + 1;
                }
            }
        }
    }

    public function brands(): array {
        return $this->db->query("SELECT DISTINCT BINARY brand AS name FROM products WHERE brand IS NOT NULL AND brand <> '' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    private function catalogFilters(array $input, Category $categories, array $active, array $brands, array $branches, array $sorts, bool $reviewsEnabled): array {
        $legacy = !array_key_exists('categories', $input) && isset($input['category']);
        $rawCategories = self::filterValues($legacy ? [$input['category']] : ($input['categories'] ?? []), 120);
        $selected = [];
        foreach ($rawCategories as $value) {
            $slug = $categories->findByIdentifier($value)['slug'] ?? $value;
            $selected[] = isset($active[$slug]) ? $slug : $value;
        }
        $selectedBrands = self::filterValues($input['brands'] ?? [], 100);
        $min = Money::minor($input['min_price'] ?? null, Money::CATALOG_MAX);
        $max = Money::minor($input['max_price'] ?? null, Money::CATALOG_MAX);
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        $branch = $branches ? Money::positiveInteger($input['branch_id'] ?? null, 2147483647) : null;
        $badBranch = $branches && isset($input['branch_id']) && $input['branch_id'] !== '' && ($branch === null || !isset($branches[$branch]));
        $rating = $reviewsEnabled && is_scalar($input['min_rating'] ?? null) ? (string)$input['min_rating'] : '';
        $filters = [
            'search' => self::catalogText($input['search'] ?? null, 120) ?? '',
            'categories' => array_values(array_unique($selected)),
            'brands' => $selectedBrands,
            'min_price' => $min, 'max_price' => $max,
            'in_stock' => in_array($input['in_stock'] ?? null, ['1', 1], true),
            'on_sale' => in_array($input['on_sale'] ?? null, ['1', 1], true),
            'min_rating' => in_array($rating, ['3', '4', '5'], true) ? (int)$rating : null,
            'branch_id' => $badBranch ? null : $branch,
            'sort' => in_array($input['sort'] ?? null, $sorts, true) ? $input['sort'] : 'newest',
            'known_categories' => array_intersect($selected, array_keys($active)),
            'known_brands' => array_intersect($selectedBrands, $brands),
        ];
        $params = array_filter(array_diff_key($filters, ['known_categories' => true, 'known_brands' => true]),
            static fn(mixed $value): bool => $value !== null && $value !== false && $value !== []);
        if ($filters['search'] === '') {
            unset($params['search']);
        }
        if ($filters['sort'] === 'newest') {
            unset($params['sort']);
        }
        foreach (['min_price', 'max_price'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = Money::decimal($params[$key]);
            }
        }
        if ($legacy && $selected) {
            unset($params['categories']);
            $params['category'] = $selected[0];
        }
        return [$filters, $params, $badBranch];
    }

    private static function filterValues(mixed $input, int $length): array {
        if (!is_array($input)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map(
            static fn(mixed $value): ?string => RequestContext::formText($value, $length), array_slice($input, 0, 40)
        ), static fn(?string $value): bool => $value !== null)));
    }

    public static function catalogText(mixed $input, int $length): ?string {
        if (!is_string($input) || strlen($input) > 4096 || !mb_check_encoding($input, 'UTF-8')) {
            return null;
        }
        return RequestContext::formText(mb_substr(trim($input), 0, $length), $length);
    }

    private static function stockQuery(?int $branch): array {
        return $branch === null
            ? ['p.quantity', '', []]
            : ['COALESCE(s.stock, 0)', ' LEFT JOIN branch_product_stock s ON s.product_id = p.id AND s.branch_id = ?', [$branch]];
    }

    private function catalogRows(string $search, ?int $branch, bool $suggest = false, bool $onlyInStock = false): PDOStatement {
        [$conditions, $params] = self::searchTerms($search);
        [$stock, $join, $values] = self::stockQuery($branch);
        if ($onlyInStock) {
            $conditions[] = "$stock > 0";
        }
        $columns = $suggest ? ', p.image_url' : '';
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $stmt = $this->db->prepare("SELECT p.id, p.title, p.title_en, p.brand, p.category_class, p.price, p.old_price, p.rating, $stock AS quantity$columns
            FROM products p$join$where" . ($suggest ? ' ORDER BY p.id DESC LIMIT 6' : ''));
        $stmt->execute([...$values, ...$params]);
        return $stmt;
    }

    private static function catalogExclusions(array $row, string $category, array $filters): array {
        return array_filter([
            'categories' => $filters['categories'] && !in_array($category, $filters['known_categories'], true),
            'brands' => $filters['brands'] && !in_array($row['brand'], $filters['known_brands'], true),
            'price' => ($filters['min_price'] !== null && $row['effective_price'] < $filters['min_price'])
                || ($filters['max_price'] !== null && $row['effective_price'] > $filters['max_price']),
            'in_stock' => $filters['in_stock'] && $row['quantity'] <= 0,
            'on_sale' => $filters['on_sale'] && !$row['on_sale'],
            'rating' => $filters['min_rating'] !== null && $row['rating'] < $filters['min_rating'],
        ]);
    }

    private static function collectFacets(array &$facets, array $row, string $category, array $excluded): void {
        $available = static fn(string $facet): bool => !$excluded || (count($excluded) === 1 && isset($excluded[$facet]));
        if ($available('categories') && isset($facets['categories'][$category])) {
            $facets['categories'][$category]++;
        }
        $brand = $row['brand'];
        if ($available('brands') && $brand !== null && isset($facets['brands'][$brand])) {
            $facets['brands'][$brand]++;
        }
        if ($available('price')) {
            $price = $row['effective_price'];
            $facets['min'] = min($facets['min'] ?? $price, $price);
            $facets['max'] = max($facets['max'] ?? $price, $price);
        }
        $facets['in_stock'] += (int)($available('in_stock') && $row['quantity'] > 0);
        $facets['on_sale'] += (int)($available('on_sale') && $row['on_sale']);
        if ($available('rating')) {
            foreach ($facets['rating'] as $threshold => &$count) {
                $count += (int)($row['rating'] >= $threshold);
            }
        }
    }

    private static function pricePresets(?int $min, ?int $max): array {
        if ($min === null || $max === null || $min === $max) {
            return [];
        }
        $first = $max <= 100000 ? 10000 : 100000;
        $second = $max <= 100000 ? 50000 : 1000000;
        return array_filter([[null, $first - 1], [$first, $second - 1], [$second, null]], static fn(array $range): bool =>
            ($range[0] === null || $max >= $range[0]) && ($range[1] === null || $min <= $range[1]));
    }

    private static function sortCatalog(array &$items, string $sort): void {
        usort($items, static function (array $a, array $b) use ($sort): int {
            $order = match ($sort) {
                'price_asc' => $a['effective_price'] <=> $b['effective_price'],
                'price_desc' => $b['effective_price'] <=> $a['effective_price'],
                'name_asc' => strnatcasecmp(langField($a, 'title'), langField($b, 'title')),
                'rating_desc' => $b['rating'] <=> $a['rating'],
                'discount_desc' => $b['discount_percentage'] <=> $a['discount_percentage'],
                default => 0,
            };
            return $order ?: ($b['id'] <=> $a['id']);
        });
    }

    private function catalogImages(array $items): array {
        if (!$items) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($items), '?'));
        $stmt = $this->db->prepare("SELECT id, image_url FROM products WHERE id IN ($slots)");
        $stmt->execute(array_column($items, 'id'));
        $images = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_map(static fn(array $item): array => $item + ['image_url' => $images[$item['id']] ?? ''], $items);
    }

    private static function catalogOffers(): array {
        return (new Coupon())->getActiveStrikethroughCoupons();
    }

    public static function catalogPrice(array $row, array $offers): array {
        $base = Money::minor($row['price'], Money::CATALOG_MAX) ?? 0;
        $original = max($base, Money::minor($row['old_price'], Money::CATALOG_MAX) ?? 0);
        $effective = $base;
        $covered = false;
        foreach ($offers as $offer) {
            if (Coupon::matchesProduct($offer, (int)$row['id'])) {
                $effective = Coupon::applyToPrice($offer, $base);
                $covered = true;
                break;
            }
        }
        return ['effective_price' => $effective, 'original_price' => $original > $effective ? $original : null,
            'discount_percentage' => $original > 0 ? 100 * ($original - $effective) / $original : 0,
            'on_sale' => $original > $base || $covered];
    }

    public function suggest(string $query): array {
        $offers = self::catalogOffers();
        $currency = Setting::getCurrency();
        $items = [];
        $branch = (new Branch($this->db))->sellableStockBranch(aggregate: true);
        foreach ($this->catalogRows($query, $branch, suggest: true) as $row) {
            $price = self::catalogPrice($row, $offers);
            $id = (int)$row['id'];
            $items[] = [
                'id' => $id, 'title' => langField($row, 'title'), 'brand' => $row['brand'],
                'image' => self::getImageUrl($row['image_url']), 'price' => Money::decimal($price['effective_price']),
                'original_price' => $price['original_price'] === null ? null : Money::decimal($price['original_price']),
                'currency' => $currency, 'in_stock' => $row['quantity'] > 0, 'url' => '/product?id=' . $id,
            ];
        }
        return $items;
    }

    private static function searchTerms(string $search): array {
        $conditions = [];
        $params = [];
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $columns = ['title', 'title_en', 'description', 'description_en', 'brand'];
            $conditions[] = '(' . implode(' OR ', array_map(static fn(string $column): string => "$column LIKE ? ESCAPE '!'", $columns)) . ')';
            $term = '%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            array_push($params, ...array_fill(0, count($columns), $term));
        }
        return [$conditions, $params];
    }

    public function countAll(): int {
        return (int)$this->db->query("SELECT COUNT(*) FROM products")->fetchColumn();
    }

    public function getFeatured(int $limit = 4): array {
        return $this->storefrontProducts('p.rating DESC', $limit);
    }

    public function getLatest(int $limit = 8): array {
        return $this->storefrontProducts('p.id DESC', $limit);
    }

    private function storefrontProducts(string $order, int $limit): array {
        $branch = (new Branch($this->db))->sellableStockBranch(aggregate: true);
        [$stock, $join, $values] = self::stockQuery($branch);
        $stmt = $this->db->prepare("SELECT p.*, $stock AS quantity FROM products p$join ORDER BY $order LIMIT ?");
        foreach ([...$values, $limit] as $index => $value) {
            $stmt->bindValue($index + 1, $value, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getDiscounted(int $limit = 8): array {
        $stmt = $this->db->prepare("SELECT *, (old_price - price) AS discount_amount FROM products WHERE old_price > price ORDER BY discount_amount DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getSliderProducts(string $mode = 'featured', array $activeCoupons = []): array {
        $allowedModes = ['featured', 'latest', 'discounted', 'all'];
        if (!in_array($mode, $allowedModes, true)) {
            $mode = 'featured';
        }
        $branch = (new Branch($this->db))->sellableStockBranch(aggregate: true);
        [$stock, $join, $values] = self::stockQuery($branch);
        $where = "$stock > 0";
        $ids = [];
        if ($mode === 'discounted' && !in_array('all', array_column($activeCoupons, 'target_type'), true)) {
            foreach ($activeCoupons as $coupon) {
                if (($coupon['target_type'] ?? null) === 'specific_product' && (int)($coupon['target_product_id'] ?? 0) > 0) {
                    $ids[(int)$coupon['target_product_id']] = (int)$coupon['target_product_id'];
                }
            }
            $where .= ' AND (p.old_price > p.price' . ($ids ? ' OR p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '') . ')';
        }
        $order = $mode === 'featured' ? 'p.rating DESC, p.id DESC' : 'p.id DESC';
        $limit = $mode === 'latest' ? 25 : 30;
        $stmt = $this->db->prepare("SELECT p.*, $stock AS quantity FROM products p$join WHERE $where ORDER BY $order LIMIT $limit");
        $stmt->execute([...$values, ...array_values($ids)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: $this->getLatest(30);
        shuffle($rows);
        return $rows;
    }

    public function getCategories(bool $exact = false): array {
        $value = $exact ? 'BINARY TRIM(category_class)' : 'TRIM(category_class)';
        $stmt = $this->db->query("SELECT DISTINCT $value AS category_class FROM products WHERE TRIM(category_class) <> '' ORDER BY category_class");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findById(int $id, bool $lock = false) {
        $stmt = $this->db->prepare('SELECT * FROM products WHERE id = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function findSellableById(int $id, ?int $branch = null, bool $aggregate = false): array|false {
        $branch = (new Branch($this->db))->sellableStockBranch($branch, $aggregate);
        [$stock, $join, $values] = self::stockQuery($branch);
        $stmt = $this->db->prepare("SELECT p.*, $stock AS quantity FROM products p$join WHERE p.id = ?");
        $stmt->execute([...$values, $id]);
        return $stmt->fetch();
    }

    public function create(array $data, ?int &$createdId = null): bool {
        $branches = new Branch($this->db);
        return $branches->transaction(function () use ($data, $branches, &$createdId): bool {
            $branches->active(true);
            if (!$this->insert($data)) {
                return false;
            }
            $id = (int)$this->db->lastInsertId();
            Branch::ensureProductDefaultStock($id, isset($data['branch_stocks']) ? 0 : (int)($data['quantity'] ?? 10), $this->db);
            if (isset($data['branch_stocks'])) {
                $branches->setProductBranchStocks($id, $data['branch_stocks']);
            }
            $createdId = $id;
            return true;
        });
    }

    private function insert(array $data): bool {
        $stmt = $this->db->prepare("INSERT INTO products (title, title_en, brand, price, cost_price, old_price, category_class, description, description_en, image_url, image_2, image_3, image_4, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        return $stmt->execute([
            $data['title'],
            $data['title_en'] ?? null,
            $data['brand'] ?? null,
            $data['price'],
            Money::optionalCatalog($data['cost_price'] ?? null, 'invalid_product_price_or_stock'),
            $data['old_price'] ?? 0,
            $data['category_class'],
            $data['description'] ?? '',
            $data['description_en'] ?? null,
            $data['image_url'] ?? '',
            $data['image_2'] ?? '',
            $data['image_3'] ?? '',
            $data['image_4'] ?? '',
            (int)($data['quantity'] ?? 10)
        ]);
    }

    public function update(int $id, array $data): bool {
        $branches = new Branch($this->db);
        return $branches->transaction(function () use ($id, $data, $branches): bool {
            $stock = $data['branch_stocks'] ?? (isset($data['quantity']) ? [$branches->defaultId(true) => $data['quantity']] : []);
            if ($stock) {
                $branches->setProductBranchStocks($id, $stock);
            }
            unset($data['quantity'], $data['branch_stocks']);
            return $data ? $this->updateFields($id, $data) : (bool)$stock;
        });
    }

    private function updateFields(int $id, array $data): bool {
        $fields = [];
        $values = [];
        $allowedFields = ['title', 'title_en', 'brand', 'price', 'cost_price', 'old_price', 'category_class', 'description', 'description_en', 'image_url', 'image_2', 'image_3', 'image_4'];
        
        foreach ($allowedFields as $col) {
            if (isset($data[$col]) || (in_array($col, ['brand', 'cost_price'], true) && array_key_exists($col, $data))) {
                $fields[] = "$col = ?";
                $values[] = $col === 'cost_price' ? Money::optionalCatalog($data[$col], 'invalid_product_price_or_stock') : $data[$col];
            }
        }
        
        if (empty($fields)) return false;
        
        $values[] = $id;
        $sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($values);
    }

    public function deductStock(int $id, int $amount): bool {
        try {
            return $this->adjustDefaultStock($id, $amount, true);
        } catch (DomainException $error) {
            if ($error->getMessage() !== 'checkout_branch_stock_unavailable') {
                throw $error;
            }
            return false;
        }
    }

    public function restock(int $id, int $amount): bool {
        return $this->adjustDefaultStock($id, $amount, false);
    }

    private function adjustDefaultStock(int $id, int $amount, bool $reserve): bool {
        $branches = new Branch($this->db);
        return $branches->transaction(function () use ($branches, $id, $amount, $reserve): bool {
            $branches->changeStock($branches->defaultId(true), [$id => $amount], $reserve);
            return true;
        });
    }

    public function countOutOfStock(?int $branch = null): int {
        $stmt = $this->outOfStockQuery($branch);
        return (int)$stmt->fetchColumn();
    }

    public function getOutOfStockProducts(int $limit = 5, ?int $branch = null): array {
        return $this->outOfStockQuery($branch, $limit)->fetchAll();
    }

    private function outOfStockQuery(?int $branch, ?int $limit = null): PDOStatement {
        $branch = (new Branch($this->db))->adminStockBranch($branch, aggregate: true);
        [$stock, $join, $values] = self::stockQuery($branch);
        $columns = $limit === null ? 'COUNT(*)' : "p.id, p.title, p.image_url, p.category_class, $stock AS quantity";
        $sql = "SELECT $columns FROM products p$join WHERE $stock <= 0";
        if ($limit !== null) {
            $sql .= ' ORDER BY p.id DESC LIMIT ?';
            $values[] = $limit;
        }
        $stmt = $this->db->prepare($sql);
        foreach ($values as $index => $value) {
            $stmt->bindValue($index + 1, $value, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function calculateDiscount(array $product, array $activeCoupons = []): array {
        $basePrice = floatval($product['price'] ?? 0);
        $finalPrice = $basePrice;
        $discountValue = 0;

        foreach ($activeCoupons as $c) {
            if ($c['target_type'] === 'all' || ($c['target_type'] === 'specific_product' && (int)$c['target_product_id'] === (int)$product['id'])) {
                if ($c['discount_type'] === 'percentage') {
                    $discountValue = $basePrice * ($c['discount_value'] / 100);
                    $finalPrice = $basePrice - $discountValue;
                } else {
                    $discountValue = floatval($c['discount_value']);
                    $finalPrice = $basePrice - $discountValue;
                }
                break;
            }
        }

        $finalPrice = max(0, $finalPrice);
        return [
            'final_price' => $finalPrice,
            'discount' => $discountValue
        ];
    }

    public static function ratingStars(float $rating): string {
        $stars = '';
        for ($star = 1; $star <= 5; $star++) {
            $icon = match (true) {
                $rating >= $star => 'fa-solid fa-star',
                $rating >= $star - 0.5 => 'fa-regular fa-star-half-stroke fa-flip-horizontal',
                default => 'fa-regular fa-star',
            };
            $stars .= '<i class="' . $icon . '"></i>';
        }
        return $stars;
    }

    public function delete(int $id): bool {
        (new ProductVariant($this->db))->removeProduct($id);
        $this->db->prepare('DELETE FROM branch_product_stock WHERE product_id = ?')->execute([$id]);
        $stmtComments = $this->db->prepare("DELETE FROM product_comments WHERE product_id = ?");
        $stmtComments->execute([$id]);

        $stmtFavorites = $this->db->prepare("DELETE FROM favorites WHERE product_id = ?");
        $stmtFavorites->execute([$id]);

        $stmt = $this->db->prepare("DELETE FROM products WHERE id = ?");
        return $stmt->execute([$id]);
    }
    public static function ensureUploadTableExists(): void {
        $db = Database::getInstance()->getConnection();
        Schema::table($db, 'uploaded_files', "CREATE TABLE IF NOT EXISTS uploaded_files (file_path VARCHAR(255) NOT NULL PRIMARY KEY, mime_type VARCHAR(50) NOT NULL, file_data LONGBLOB NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function handleSecureImageUpload(string $fileKey, string $uploadDir, bool $allowIco = false, bool $localOnly = false): ?string {
        $image = ManagedImage::readUpload($fileKey, $allowIco);
        if ($image === null) {
            return null;
        }

        $remote = $localOnly || $image['extension'] === 'ico' ? null : self::hostImage($image['bytes']);
        if ($remote !== null) {
            return $remote;
        }

        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755);
        }
        $relative = ManagedImage::store($image);
        if ($relative === null) {
            return null;
        }
        self::saveUploadedFileBackup($relative, $image['mime'], $image['bytes']);
        return $relative;
    }

    private static function hostImage(string $bytes): ?string {
        if (IMGBB_API_KEY === '') {
            return null;
        }
        $curl = curl_init('https://api.imgbb.com/1/upload');
        if ($curl === false) {
            return null;
        }
        try {
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 15, CURLOPT_POSTFIELDS => ['key' => IMGBB_API_KEY, 'image' => base64_encode($bytes)]]);
            $response = json_decode((string)curl_exec($curl), true);
            $url = $response['data']['url'] ?? null;
            return self::externalImageUrl($url);
        } finally {
            curl_close($curl);
        }
    }

    public static function saveUploadedFileBackup(string $relativePath, string $mimeType, string $binaryData): void {
        if (ManagedImage::path($relativePath) === null) {
            return;
        }
        try {
            self::ensureUploadTableExists();
            $db = Database::getInstance()->getConnection();
            ManagedImage::backUp($db, $relativePath, $mimeType, $binaryData);
        } catch (Throwable $error) {
            error_log('Could not back up managed image: ' . $error);
        }
    }

    public static function deleteManagedImage(mixed $relativePath): void {
        $relative = self::localImagePath($relativePath);
        if (ManagedImage::path($relative) === null) {
            return;
        }

        $db = null;
        $started = false;
        try {
            self::ensureUploadTableExists();
            $db = Database::getInstance()->getConnection();
            $db->beginTransaction();
            $started = true;
            $lock = $db->prepare('SELECT file_path FROM uploaded_files WHERE file_path = ? FOR UPDATE');
            $lock->execute([$relative]);
            $lock->closeCursor();
            $path = ManagedImage::path($relative);
            if ($path === null || self::imageReferenced($db, $relative)) {
                $db->rollBack();
                return;
            }
            ManagedImage::deleteBackup($db, $relative);
            if (is_file($path) && !@unlink($path)) {
                throw new RuntimeException('Could not unlink managed image.');
            }
            $db->commit();
        } catch (Throwable) {
            if ($started && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Could not remove unreferenced managed image.');
        }
    }

    private static function imageReferenced(PDO $db, string $relative): bool {
        $names = array_values(array_unique([$relative, '/' . $relative, BASE_URL . $relative]));
        foreach (['products' => array_values(self::IMAGE_FIELDS), 'settings' => array_keys(Setting::IMAGE_FIELDS)] as $table => $columns) {
            $placeholders = implode(', ', array_fill(0, count($names), '?'));
            $conditions = array_map(static fn(string $column): string => "$column IN ($placeholders)", $columns);
            $stmt = $db->prepare("SELECT 1 FROM $table WHERE " . implode(' OR ', $conditions) . ' LIMIT 1');
            $stmt->execute(array_merge(...array_fill(0, count($columns), $names)));
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    }

    public static function allowedImageHosts(): array {
        return array_values(array_unique(['i.ibb.co', ...array_filter(IMAGE_ALLOWED_HOSTS,
            static fn(string $host): bool => filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false)]));
    }

    public static function externalImageUrl(mixed $url): ?string {
        if (!is_string($url) || strlen($url) > 8192 || !filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/[\x00-\x20\x7f"<>\\\\]/', $url)) {
            return null;
        }
        $parts = parse_url($url);
        return strtolower($parts['scheme'] ?? '') === 'https' && ($parts['port'] ?? 443) === 443
            && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['host'] ?? ''), self::allowedImageHosts(), true) ? $url : null;
    }

    private static function localImagePath(mixed $path): string {
        if (!is_string($path) || str_starts_with($path, '//')) {
            return '';
        }
        if (BASE_URL !== '/' && str_starts_with($path, BASE_URL)) {
            $path = substr($path, strlen(BASE_URL));
            return str_starts_with($path, '/') ? '' : $path;
        }
        return ltrim($path, '/');
    }

    public static function getImageUrl(mixed $path, ?string $fallback = null): string {
        $fallback ??= BASE_URL . Setting::DEFAULT_STORE_IMAGE;
        if (!is_string($path) || $path === '' || strlen($path) > 7000000) {
            return $fallback;
        }
        if (($external = self::externalImageUrl($path)) !== null) {
            return $external;
        }

        $dataTypes = ['png' => IMAGETYPE_PNG, 'jpeg' => IMAGETYPE_JPEG, 'gif' => IMAGETYPE_GIF,
            'webp' => IMAGETYPE_WEBP, 'avif' => IMAGETYPE_AVIF];
        if (str_starts_with($path, 'data:image/') && preg_match('~^data:image/([a-z]+);base64,(.+)$~D', $path, $match)
            && isset($dataTypes[$match[1]])) {
            $bytes = base64_decode($match[2], true);
            if (is_string($bytes) && strlen($bytes) <= ManagedImage::MAX_BYTES
                && base64_encode($bytes) === $match[2] && (@getimagesizefromstring($bytes)[2] ?? null) === $dataTypes[$match[1]]) {
                return $path;
            }
        }

        $local = self::getLocalImagePath($path);
        return $local === null ? $fallback : BASE_URL . $local;
    }

    public static function getLocalImagePath(mixed $path, bool $brand = false): ?string {
        $relative = self::localImagePath($path);
        if (preg_match('~^images/(?:[a-z0-9_][a-z0-9_.-]*/)*[a-z0-9_][a-z0-9_.-]*\.(?:jpe?g|png|gif|webp|ico|svg|avif)$~iD', $relative)
            && is_file(ROOT_DIR . '/' . $relative)) {
            return $relative;
        }
        $managed = ManagedImage::path($relative, $brand, $brand);
        if ($managed === null) {
            return null;
        }
        return is_file($managed) || self::restoreManagedImage($relative, $managed, $brand) ? $relative : null;
    }

    private static function restoreManagedImage(string $relative, string $managed, bool $brand): bool {
        $db = null;
        $started = false;
        try {
            self::ensureUploadTableExists();
            $db = Database::getInstance()->getConnection();
            $db->beginTransaction();
            $started = true;
            $stmt = $db->prepare('SELECT file_data FROM uploaded_files WHERE file_path = ? AND OCTET_LENGTH(file_data) <= ? FOR UPDATE');
            $stmt->execute([$relative, ManagedImage::MAX_BYTES]);
            $bytes = $stmt->fetchColumn();
            $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            $image = is_string($bytes) ? ManagedImage::normalize($bytes, $extension, $extension === 'ico') : null;
            $available = is_file($managed) || ($image !== null && ManagedImage::write($relative, $image['bytes'], $brand));
            $db->commit();
            return $available;
        } catch (Throwable) {
            if ($started && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Could not restore managed image.');
            return false;
        }
    }
}
