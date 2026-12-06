<?php

final class Branch {
    public const DETAIL_FIELDS = ['name_ar' => 160, 'name_en' => 160, 'address_ar' => 255, 'address_en' => 255, 'phone' => 40];
    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? Database::getInstance()->getConnection();
    }

    public function all(): array {
        return $this->db->query('SELECT b.*,
            (SELECT COUNT(*) FROM orders WHERE branch_id = b.id) AS order_count,
            (SELECT COUNT(*) FROM elogin WHERE branch_id = b.id AND role = "admin" AND is_banned = 0) AS staff_count
            FROM branches b ORDER BY b.is_default DESC, b.id')->fetchAll();
    }

    public function active(bool $lock = false): array {
        $rows = $this->rows($lock ? ' LOCK IN SHARE MODE' : '');
        return array_filter($rows, static fn(array $row): bool => (bool)$row['is_active']);
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM branches WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private function rows(string $lock = ''): array {
        return array_column($this->db->query('SELECT * FROM branches ORDER BY id' . $lock)->fetchAll(), null, 'id');
    }

    private static function defaultFrom(array $rows): int {
        foreach ($rows as $row) {
            if ($row['is_default'] && $row['is_active']) {
                return (int)$row['id'];
            }
        }
        throw new RuntimeException('Active default branch is missing');
    }

    public function defaultId(bool $lock = false): int {
        return self::defaultFrom($this->active($lock));
    }

    public function sellableStockBranch(?int $branch = null, bool $aggregate = false): ?int {
        return $branch ?? ($aggregate && Plan::hasFeature('multi_branch') ? null : $this->defaultId());
    }

    public function adminStockBranch(?int $branch = null, bool $aggregate = false): ?int {
        return $this->sellableStockBranch(AdminAccess::branchId(requireMultiBranch: false) ?? $branch, $aggregate);
    }

    public function checkoutOptions(): array {
        $active = Plan::hasFeature('multi_branch') ? $this->active() : [];
        return count($active) > 1 ? $active : [];
    }

    public function checkoutId(mixed $raw, bool $lock = false): int {
        $active = $this->active($lock);
        $default = self::defaultFrom($active);
        if ($raw === null || $raw === '') {
            return $default;
        }
        $id = Money::positiveInteger($raw, 2147483647);
        if ($id === null || !isset($active[$id]) || ($id !== $default && !Plan::hasFeature('multi_branch'))) {
            throw new DomainException('branch_invalid');
        }
        return $id;
    }

    public function assignment(mixed $raw, bool $lock = false): ?int {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!Plan::hasFeature('multi_branch')) {
            throw new DomainException('plan_feature_unavailable');
        }
        $id = Money::positiveInteger($raw, 2147483647);
        if ($id === null || !isset($this->active($lock)[$id])) {
            throw new DomainException('branch_invalid');
        }
        return $id;
    }

    public function adminFilter(mixed $raw, bool $requireMultiBranch = true): ?int {
        $assigned = AdminAccess::branchId(requireMultiBranch: $requireMultiBranch);
        if ($assigned !== null || !Plan::hasFeature('multi_branch')) {
            return $assigned;
        }
        $id = Money::positiveInteger($raw, 2147483647);
        return $id !== null && $this->findById($id) !== null ? $id : null;
    }

    public function stockEditorOptions(): array {
        $rows = $this->active();
        $assigned = AdminAccess::branchId(requireMultiBranch: false);
        if ($assigned !== null) {
            return array_intersect_key($rows, [$assigned => true]);
        }
        return Plan::hasFeature('multi_branch') && count($rows) > 1 ? $rows : [];
    }

    public function adminStockMap(mixed $raw, mixed $quantity): array {
        $active = $this->active();
        $assigned = AdminAccess::branchId(requireMultiBranch: false);
        $restrictedBranch = !Plan::hasFeature('multi_branch') ? ($assigned ?? self::defaultFrom($active)) : $assigned;
        if ($raw === null) {
            $raw = [($assigned ?? self::defaultFrom($active)) => $quantity];
        }
        if (!is_array($raw) || !$raw) {
            throw new DomainException('invalid_product_price_or_stock');
        }
        $result = [];
        foreach ($raw as $id => $stock) {
            $id = Money::positiveInteger($id, 2147483647);
            if ($restrictedBranch !== null && $restrictedBranch !== $id) {
                AdminAccess::forbid();
            }
            $result[$id ?? 0] = self::stockValue($stock);
        }
        return $result;
    }

    private static function stockValue(mixed $stock): int {
        $value = $stock === 0 || $stock === '0' ? 0 : Money::positiveInteger($stock, 2147483647);
        return $value ?? throw new DomainException('invalid_product_price_or_stock');
    }

    public function getProductBranchStocks(int $productId): array {
        $stmt = $this->db->prepare('SELECT branch_id, stock FROM branch_product_stock WHERE product_id = ?');
        $stmt->execute([$productId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function catalogStock(?int $branchId): array {
        $stmt = $this->db->prepare('SELECT product_id, branch_id, stock FROM branch_product_stock'
            . ($branchId === null ? '' : ' WHERE branch_id = ?'));
        $stmt->execute($branchId === null ? [] : [$branchId]);
        $stocks = [];
        while ($row = $stmt->fetch()) {
            $stocks[$row['product_id']][$row['branch_id']] = (int)$row['stock'];
        }
        return $stocks;
    }

    public function stockForBranch(int $branchId, array $productIds, bool $lock = false): array {
        if (!$productIds) {
            return [];
        }
        $slots = implode(', ', array_fill(0, count($productIds), '?'));
        $stmt = $this->db->prepare("SELECT product_id, stock FROM branch_product_stock WHERE branch_id = ?
            AND product_id IN ($slots) ORDER BY product_id" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$branchId, ...$productIds]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function setProductBranchStocks(int $productId, array $branchStockMap): void {
        $this->transaction(function () use ($productId, $branchStockMap): void {
            $active = $this->active(true);
            if (!$this->lockProduct($productId)) {
                throw new DomainException('checkout_stock_unavailable');
            }
            if ((new ProductVariant($this->db))->hasActive($productId)) {
                throw new DomainException('variant_stock_managed');
            }
            $stmt = $this->db->prepare('INSERT INTO branch_product_stock (branch_id, product_id, stock) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
            ksort($branchStockMap, SORT_NUMERIC);
            foreach ($branchStockMap as $id => $value) {
                if (!isset($active[$id])) {
                    throw new DomainException('branch_invalid');
                }
                $stmt->execute([$id, $productId, self::stockValue($value)]);
            }
            self::syncProductTotalStock($productId, $this->db);
        });
    }

    private function lockProduct(int $id): bool {
        $stmt = $this->db->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetchColumn() !== false;
    }

    public static function syncProductTotalStock(int $productId, PDO $pdo): int {
        $active = (new self($pdo))->active(true);
        $stmt = $pdo->prepare('SELECT branch_id, stock FROM branch_product_stock WHERE product_id = ? FOR UPDATE');
        $stmt->execute([$productId]);
        $total = (int)array_sum(array_intersect_key($stmt->fetchAll(PDO::FETCH_KEY_PAIR), $active));
        if ($total > 2147483647) {
            throw new DomainException('invalid_product_price_or_stock');
        }
        $pdo->prepare('UPDATE products SET quantity = ? WHERE id = ?')->execute([$total, $productId]);
        return $total;
    }

    public static function seedNewBranchZeroStock(int $branchId, PDO $pdo): void {
        $pdo->prepare('INSERT IGNORE INTO branch_product_stock (branch_id, product_id, stock)
            SELECT ?, id, 0 FROM products')->execute([$branchId]);
    }

    public static function ensureProductDefaultStock(int $productId, int $stock, PDO $pdo): void {
        $branches = new self($pdo);
        $rows = $branches->rows(' LOCK IN SHARE MODE');
        $default = self::defaultFrom($rows);
        $stmt = $pdo->prepare('INSERT IGNORE INTO branch_product_stock (branch_id, product_id, stock) VALUES (?, ?, ?)');
        foreach ($rows as $id => $row) {
            $stmt->execute([$id, $productId, (int)$id === $default ? $stock : 0]);
        }
    }

    public function changeStock(int $branchId, array $quantities, bool $reserve): void {
        $this->rows(' LOCK IN SHARE MODE');
        ksort($quantities, SORT_NUMERIC);
        foreach ($quantities as $id => $quantity) {
            if (!$this->lockProduct($id)) {
                if ($reserve) {
                    throw new DomainException('checkout_branch_stock_unavailable');
                }
                continue;
            }
            if ($reserve) {
                $stmt = $this->db->prepare('UPDATE branch_product_stock SET stock = stock - ?
                    WHERE branch_id = ? AND product_id = ? AND stock >= ?');
                $stmt->execute([$quantity, $branchId, $id, $quantity]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('checkout_branch_stock_unavailable');
                }
            } else {
                $stmt = $this->db->prepare('INSERT INTO branch_product_stock (branch_id, product_id, stock) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE stock = stock + VALUES(stock)');
                $stmt->execute([$branchId, $id, $quantity]);
            }
            self::syncProductTotalStock($id, $this->db);
        }
    }

    public function create(array $fields): int {
        return $this->manage(function (array $rows) use ($fields): int {
            Plan::requireCapacity('branches', count($rows));
            $this->db->prepare('INSERT INTO branches (name_ar, name_en, address_ar, address_en, phone) VALUES (?, ?, ?, ?, ?)')
                ->execute($fields);
            $id = (int)$this->db->lastInsertId();
            self::seedNewBranchZeroStock($id, $this->db);
            (new ProductVariant($this->db))->seedBranch($id);
            return $id;
        });
    }

    public function update(int $id, array $fields): void {
        $this->manage(function (array $rows) use ($id, $fields): void {
            $this->requireRow($id, $rows);
            $this->db->prepare('UPDATE branches SET name_ar = ?, name_en = ?, address_ar = ?, address_en = ?, phone = ? WHERE id = ?')
                ->execute([...$fields, $id]);
        });
    }

    public function setDefault(int $id): void {
        $this->manage(function (array $rows) use ($id): void {
            if (!$this->requireRow($id, $rows)['is_active']) {
                throw new DomainException('branch_invalid');
            }
            $this->db->prepare('UPDATE branches SET is_default = (id = ?) WHERE is_default = 1 OR id = ?')->execute([$id, $id]);
        });
    }

    public function toggle(int $id): void {
        $this->manage(function (array $rows) use ($id): void {
            $branch = $this->requireRow($id, $rows);
            if ($branch['is_default'] || ($branch['is_active'] && count(array_filter($rows, static fn(array $row): bool => (bool)$row['is_active'])) <= 1)) {
                throw new DomainException('branch_default_protected');
            }
            $this->db->prepare('UPDATE branches SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
            $this->syncBranchProducts($id);
        });
    }

    public function delete(int $id): void {
        $this->manage(function (array $rows) use ($id): void {
            if ($this->requireRow($id, $rows)['is_default']) {
                throw new DomainException('branch_default_protected');
            }
            $stock = $this->db->prepare('SELECT EXISTS(SELECT 1 FROM branch_product_stock WHERE branch_id = ? AND stock > 0)
                OR EXISTS(SELECT 1 FROM branch_variant_stock WHERE branch_id = ? AND stock > 0)');
            $stock->execute([$id, $id]);
            if ($stock->fetchColumn()) {
                throw new DomainException('branch_stock_on_hand');
            }
            $stmt = $this->db->prepare("SELECT EXISTS(SELECT 1 FROM orders WHERE branch_id = ?)
                OR EXISTS(SELECT 1 FROM cashier_shifts WHERE branch_id = ?)
                OR EXISTS(SELECT 1 FROM elogin WHERE branch_id = ? AND role = 'admin' AND is_banned = 0)");
            $stmt->execute([$id, $id, $id]);
            if ($stmt->fetchColumn()) {
                throw new DomainException('branch_in_use');
            }
            $this->db->prepare('DELETE FROM branches WHERE id = ?')->execute([$id]);
            $variantProducts = (new ProductVariant($this->db))->branchProducts($id);
            (new ProductVariant($this->db))->removeBranch($id);
            $this->syncBranchProducts($id, $variantProducts);
            $this->db->prepare('DELETE FROM branch_product_stock WHERE branch_id = ?')->execute([$id]);
        });
    }

    private function syncBranchProducts(int $id, array $variantProducts = []): void {
        $stmt = $this->db->prepare('SELECT product_id FROM branch_product_stock WHERE branch_id = ? AND stock <> 0 ORDER BY product_id');
        $stmt->execute([$id]);
        $variants = new ProductVariant($this->db);
        $active = $this->active(true);
        $ids = array_unique([...$stmt->fetchAll(PDO::FETCH_COLUMN), ...$variantProducts, ...$variants->branchProducts($id)]);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $productId) {
            $this->lockProduct((int)$productId);
            $variants->sync((int)$productId, $active);
        }
    }

    private function requireRow(int $id, array $rows): array {
        return $rows[$id] ?? throw new DomainException('branch_invalid');
    }

    private function manage(callable $action): mixed {
        if (!Plan::hasFeature('multi_branch')) {
            throw new DomainException('plan_feature_unavailable');
        }
        return $this->transaction(fn() => $action($this->rows(' FOR UPDATE')));
    }

    public function transaction(callable $action): mixed {
        if ($this->db->inTransaction()) {
            return $action();
        }
        $this->db->beginTransaction();
        try {
            $result = $action();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public static function label(array $row): string {
        return $row['name_' . Setting::locale()];
    }
}
