<?php

final class ProductImport {
    public const MAX_ROWS = 500;
    private const MAX_BYTES = 2097152;
    private const COLUMNS = ['title_ar', 'title_en', 'category', 'brand', 'price', 'old_price', 'description_ar', 'description_en', 'image_url'];
    private PDO $db;
    private Product $products;
    private Category $categories;
    private Branch $branches;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->products = new Product();
        $this->categories = new Category(false);
        $this->branches = new Branch($this->db);
    }

    private function stockColumns(bool $lock = false): array {
        $active = $this->branches->active($lock);
        $assigned = AdminAccess::branchId(requireMultiBranch: false);
        if ($assigned !== null && !isset($active[$assigned])) {
            throw new DomainException('import_branch_scope');
        }
        if (Plan::hasFeature('multi_branch') && count($active) > 1) {
            $ids = $assigned === null ? array_keys($active) : [$assigned];
            return array_combine(array_map(static fn(int $id): string => 'stock_branch_' . $id, $ids), $ids);
        }
        return ['stock' => $assigned ?? $this->branches->defaultId($lock)];
    }

    public function template($stream): void {
        $stock = $this->stockColumns();
        $categories = $this->categories->getAll();
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, [...self::COLUMNS, ...array_keys($stock)], ',', '"', '');
        foreach ([['دفتر', 'Notebook', '25.00', '30.00'], ['حقيبة', 'Bag', '85.00', '']] as $index => [$ar, $en, $price, $oldPrice]) {
            $category = $categories[$index]['slug'] ?? $categories[0]['slug'] ?? 'category-slug';
            fputcsv($stream, [$ar, $en, $category, '', $price, $oldPrice, '', '', '', ...array_fill(0, count($stock), 5 - $index)], ',', '"', '');
        }
    }

    public function preview(mixed $upload): array {
        if (!is_array($upload) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($upload['name'] ?? null) || strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'csv'
            || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
            throw new DomainException('import_file_invalid');
        }
        $data = file_get_contents($upload['tmp_name'], false, null, 0, self::MAX_BYTES + 1);
        if ($data === false || $data === '' || strlen($data) > self::MAX_BYTES || !mb_check_encoding($data, 'UTF-8') || str_contains($data, "\0")) {
            throw new DomainException('import_file_invalid');
        }
        if (str_starts_with($data, "\xEF\xBB\xBF")) {
            $data = substr($data, 3);
        }
        return $this->parse(str_replace(["\r\n", "\r"], "\n", $data));
    }

    private function parse(string $data): array {
        $stockColumns = $this->stockColumns();
        $stream = fopen('php://memory', 'w+');
        try {
            fwrite($stream, $data);
            $headers = [];
            foreach ([',', ';'] as $delimiter) {
                rewind($stream);
                $header = fgetcsv($stream, 0, $delimiter, '"', '');
                $headers = array_map(static fn($value): string => trim((string)$value), $header ?: []);
                if (!array_diff(self::COLUMNS, $headers)) {
                    break;
                }
            }
            if (array_diff(self::COLUMNS, $headers) || count(array_unique($headers)) !== count($headers)
                || !$this->validRecord(substr($data, 0, ftell($stream)), $delimiter)) {
                throw new DomainException('import_header_invalid');
            }
            $stockHeaders = array_diff($headers, self::COLUMNS);
            if (array_diff($stockHeaders, array_keys($stockColumns))) {
                throw new DomainException('import_branch_scope');
            }
            if (!$stockHeaders) {
                throw new DomainException('import_header_invalid');
            }

            $valid = $results = [];
            $offset = ftell($stream);
            $line = 1 + substr_count($data, "\n", 0, $offset);
            while (($values = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                $startLine = $line;
                $end = ftell($stream);
                $raw = substr($data, $offset, $end - $offset);
                $line += substr_count($raw, "\n");
                $offset = $end;
                if (trim($raw) === '') {
                    continue;
                }
                if (count($results) >= self::MAX_ROWS) {
                    throw new DomainException('import_too_many_rows');
                }
                if (count($values) !== count($headers) || !$this->validRecord($raw, $delimiter)) {
                    $results[] = ['line' => $startLine, 'title' => '', 'errors' => ['import_columns_invalid']];
                    continue;
                }
                $fields = array_map('trim', array_combine($headers, $values));
                [$product, $errors] = $this->validate($fields, $stockColumns);
                $results[] = ['line' => $startLine, 'title' => mb_substr($fields['title_ar'], 0, 255), 'errors' => $errors];
                if (!$errors) {
                    $valid[] = $product;
                }
            }
            if (!$results) {
                throw new DomainException('import_empty');
            }
            return [$valid, $results, $this->remaining()];
        } finally {
            fclose($stream);
        }
    }

    private function validRecord(string $record, string $delimiter): bool {
        $field = '(?:"(?:[^"]++|"")*+"|[^"' . $delimiter . '\\n]*+)';
        return preg_match('~\\A' . $field . '(?:' . $delimiter . $field . ')*\\n?\\z~D', $record) === 1;
    }

    private function validate(array $fields, array $stockColumns): array {
        $errors = [];
        $texts = [];
        foreach (['title_ar' => 255, 'title_en' => 255, 'brand' => 100, 'description_ar' => 65535, 'description_en' => 65535] as $field => $limit) {
            $value = $fields[$field];
            $multiline = str_starts_with($field, 'description_');
            $texts[$field] = RequestContext::formText($value, $limit, $multiline);
            if (($field === 'title_ar' || $value !== '') && ($texts[$field] === null || ($multiline && strlen($value) > $limit))) {
                $errors[] = 'import_invalid_' . $field;
            }
        }

        $category = strlen($fields['category']) <= 4 * Category::VALUE_LIMIT
            ? $this->categories->findByIdentifier($fields['category']) : null;
        if ($category === null) {
            $errors[] = 'product_category_invalid';
        }
        $price = Money::minor($fields['price'], Money::CATALOG_MAX);
        $oldPrice = Money::minor($fields['old_price'] === '' ? '0' : $fields['old_price'], Money::CATALOG_MAX);
        if ($price === null) {
            $errors[] = 'import_invalid_price';
        }
        if ($oldPrice === null) {
            $errors[] = 'import_invalid_old_price';
        }

        $stocks = [];
        foreach ($stockColumns as $column => $branchId) {
            if (!array_key_exists($column, $fields)) {
                continue;
            }
            $value = ltrim($fields[$column], '0');
            $stock = $value === '' ? 0 : Money::positiveInteger($value, 2147483647);
            if ($stock === null) {
                $errors[$column] = 'import_invalid_stock';
            } else {
                $stocks[$branchId] = $stock;
            }
        }
        if (array_sum($stocks) > 2147483647) {
            $errors[] = 'import_invalid_stock';
        }
        if ($errors) {
            return [null, $errors];
        }

        $image = $fields['image_url'];
        $image = strlen($image) <= 255 && $image !== ''
            ? Product::externalImageUrl($image) ?? Product::getLocalImagePath($image) : null;
        return [[
            'category_id' => (int)$category['id'],
            'title' => $texts['title_ar'],
            'title_en' => $texts['title_en'],
            'brand' => $texts['brand'],
            'price' => Money::decimal($price),
            'old_price' => Money::decimal($oldPrice),
            'description' => $texts['description_ar'] ?? '',
            'description_en' => $texts['description_en'],
            'image_url' => $image ?? Setting::DEFAULT_STORE_IMAGE,
            'branch_stocks' => $stocks,
        ], []];
    }

    private function remaining(): ?int {
        $limit = Plan::limit('products');
        return $limit === null ? null : max(0, $limit - $this->products->countAll());
    }

    public function commit(callable $consumePreview): int {
        return Plan::withQuotaLock($this->db, 'products', function () use ($consumePreview): int {
            $rows = $consumePreview();
            if (!$rows) {
                throw new DomainException('import_preview_expired');
            }
            $count = count($rows);
            $remaining = $this->remaining();
            if ($remaining !== null && $count > $remaining) {
                throw new DomainException('plan_quota_reached');
            }
            $byCategory = [];
            foreach ($rows as $row) {
                $byCategory[$row['category_id']][] = $row;
            }
            ksort($byCategory, SORT_NUMERIC);
            return $this->branches->transaction(function () use ($byCategory, $count): int {
                foreach ($byCategory as $category => $products) {
                    $saved = $this->categories->withProductCategory($category, function (string $name) use ($products): bool {
                        $allowed = array_flip(array_values($this->stockColumns(true)));
                        foreach ($products as $data) {
                            if (array_diff_key($data['branch_stocks'], $allowed)) {
                                throw new DomainException('import_branch_scope');
                            }
                            if (!$this->products->create($data + ['category_class' => $name])) {
                                throw new RuntimeException('Product import insert failed');
                            }
                        }
                        return true;
                    });
                    if (!$saved) {
                        throw new DomainException('product_category_invalid');
                    }
                }
                AuditLog::record('product.bulk_import', 'product', null, ['product_count' => $count]);
                return $count;
            });
        });
    }
}
