<?php

final class SalesLedger {
    public const PAYMENT_METHODS = ['cod', ...Order::ONLINE_METHODS, 'pos_cash', 'pos_card', 'pos_wallet'];
    public const FILTERS = ['date_from', 'date_to', 'branch_id', 'cashier_id', 'shift_id', 'channel', 'payment_method', 'status', 'q'];

    public static function recordOrderItems(PDO $db, int $orderId, array $orderMeta, array $quotedItems): void {
        if (!$db->inTransaction()) {
            throw new LogicException('Order items require a transaction');
        }
        $historical = !empty($orderMeta['historical']);
        $cost = $db->prepare('SELECT COALESCE(v.cost_price, p.cost_price) FROM products p
            LEFT JOIN product_variants v ON v.id = ? AND v.product_id = p.id WHERE p.id = ? LOCK IN SHARE MODE');
        $insert = $db->prepare('INSERT INTO order_items (order_id, branch_id, shift_id, cashier_id, channel, payment_method,
            product_id, variant_id, sku, title_ar, title_en, variant_label_ar, variant_label_en, quantity, unit_price, unit_cost,
            line_total, line_profit, sold_at) SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, created_at FROM orders WHERE id = ?');

        foreach ($quotedItems as $item) {
            $quantity = Money::positiveInteger($item['quantity'] ?? $item['number'] ?? 1, 2147483647);
            $rawPrice = $item['price'] ?? $item['unit_price'] ?? null;
            $price = Money::minor(is_float($rawPrice) ? (string)$rawPrice : $rawPrice, Money::CATALOG_MAX);
            $rawTotal = $item['line_total'] ?? null;
            $total = $rawTotal === null || $quantity === null || $price === null
                ? ($price ?? 0) * ($quantity ?? 0)
                : Money::minor(is_float($rawTotal) ? (string)$rawTotal : $rawTotal);
            if ($quantity === null || $price === null || $total === null || $total > Money::ORDER_MAX) {
                if ($historical) {
                    continue;
                }
                throw new DomainException('checkout_invalid_total');
            }
            $productId = Money::positiveInteger($item['id'] ?? $item['product_id'] ?? null, 2147483647);
            $variantId = Money::positiveInteger($item['variant_id'] ?? null, 2147483647);
            $unitCost = null;
            if (!$historical && $productId !== null) {
                $cost->execute([$variantId, $productId]);
                $unitCost = Money::minor($cost->fetchColumn(), Money::CATALOG_MAX);
            }
            $profit = $unitCost === null ? null : $total - $unitCost * $quantity;
            if ($profit !== null && abs($profit) > Money::ORDER_MAX) {
                throw new DomainException('checkout_invalid_total');
            }
            $insert->execute([
                $orderId, $orderMeta['branch_id'] ?? null, $orderMeta['shift_id'] ?? null, $orderMeta['cashier_id'] ?? null,
                $orderMeta['channel'] ?? 'online', $orderMeta['payment_method'] ?? 'cod', $productId, $variantId,
                self::text($item['sku'] ?? null, 80), self::text($item['title'] ?? $item['title_ar'] ?? $item['name'] ?? '', 255) ?? '',
                self::text($item['title_en'] ?? '', 255) ?? '', self::text($item['variant_label_ar'] ?? null, 255),
                self::text($item['variant_label_en'] ?? null, 255), $quantity, Money::decimal($price),
                $unitCost === null ? null : Money::decimal($unitCost), Money::decimal($total),
                $profit === null ? null : Money::decimal($profit), $orderId,
            ]);
        }
    }

    public static function query(array $filters, int $page = 1, int $perPage = 30): array {
        $db = Database::getInstance()->getConnection();
        [$where, $params] = self::conditions($filters);
        $summary = self::statement($db, 'SELECT COUNT(*) AS row_count, COUNT(DISTINCT i.order_id) AS orders_count,
            COALESCE(SUM(i.quantity), 0) AS total_units, COALESCE(SUM(i.line_total), 0) AS total_sales,
            SUM(i.unit_cost * i.quantity) AS total_cost, SUM(i.line_profit) AS total_profit,
            COALESCE(SUM(r.refund_total), 0.00) AS total_refunds, COALESCE(SUM(r.refunded_units), 0) AS refunded_units,
            COALESCE(SUM(i.line_total - COALESCE(r.refund_total, 0.00)), 0.00) AS net_sales,
            SUM(i.line_profit - COALESCE(r.profit_impact, 0.00)) AS net_profit,
            COALESCE(SUM(CASE WHEN i.line_profit IS NOT NULL THEN r.profit_impact END), 0.00) AS refunded_profit_impact'
            . $where, $params)->fetch();
        $perPage = max(1, min(500, $perPage));
        $pages = max(1, (int)ceil($summary['row_count'] / $perPage));
        $page = max(1, min($pages, $page));
        $rows = self::statement($db, 'SELECT ' . self::returnColumns() . ', o.status, b.name_ar AS branch_ar, b.name_en AS branch_en, s.user_name AS cashier_name'
            . $where . ' ORDER BY i.sold_at DESC, i.id DESC LIMIT ? OFFSET ?', [...$params, $perPage, ($page - 1) * $perPage])->fetchAll();
        return compact('rows', 'summary', 'page', 'pages');
    }

    public static function export(array $filters): iterable {
        $db = Database::getInstance()->getConnection();
        [$where, $params] = self::conditions($filters);
        $last = '0';
        $max = $db->query('SELECT COALESCE(MAX(id), 0) FROM order_items')->fetchColumn();
        do {
            $rows = self::statement($db, 'SELECT ' . self::returnColumns() . $where . ' AND i.id > ? AND i.id <= ? ORDER BY i.id LIMIT 500',
                [...$params, $last, $max])->fetchAll();
            foreach ($rows as $row) {
                $last = $row['id'];
                yield $row;
            }
        } while (count($rows) === 500);
    }

    public static function scopedFilters(array $input): array {
        $filters = array_filter(array_intersect_key($input, array_flip(self::FILTERS)), 'is_string');
        $branch = AdminAccess::branchId(requireMultiBranch: false);
        if ($branch !== null) {
            $filters['branch_id'] = (string)$branch;
        }
        return $filters;
    }

    private static function returnColumns(): string {
        return 'i.*, COALESCE(r.refunded_units, 0) AS refunded_units, COALESCE(r.refund_total, 0.00) AS total_refunds,
            i.line_total - COALESCE(r.refund_total, 0.00) AS net_sales,
            i.line_profit - COALESCE(r.profit_impact, 0.00) AS net_profit';
    }

    private static function conditions(array $filters): array {
        $from = ' FROM order_items i JOIN orders o ON o.id = i.order_id LEFT JOIN branches b ON b.id = i.branch_id
            LEFT JOIN cashier_shifts s ON s.id = i.shift_id
            LEFT JOIN (
                SELECT ri.order_item_id, SUM(ri.quantity) AS refunded_units, SUM(ri.line_refund) AS refund_total,
                    SUM(ri.line_refund - CASE WHEN ri.restocked = 1 THEN COALESCE(ri.line_cost, 0.00) ELSE 0.00 END) AS profit_impact
                FROM return_items ri JOIN return_requests req ON req.id = ri.return_id
                WHERE req.status = \'completed\' GROUP BY ri.order_item_id
            ) r ON r.order_item_id = i.id';
        $status = $filters['status'] ?? '';
        $params = [];
        if (in_array($status, [Order::REVIEW, Order::SHIPPED, Order::COMPLETED, Order::CANCELED, Order::AWAITING_PAYMENT], true)) {
            $where = ['o.status = ?'];
            $params[] = $status;
        } else {
            $where = ['o.status NOT IN (?, ?)'];
            $params = [Order::CANCELED, Order::AWAITING_PAYMENT];
        }
        foreach (['branch_id', 'cashier_id', 'shift_id'] as $column) {
            $value = $filters[$column] ?? '';
            if ($value !== '') {
                $where[] = 'i.' . $column . ' = ?';
                $params[] = preg_match('/^[1-9][0-9]{0,19}$/D', (string)$value) ? $value : '0';
            }
        }
        foreach (['channel' => ['online', 'pos'], 'payment_method' => self::PAYMENT_METHODS] as $column => $options) {
            if (in_array($filters[$column] ?? null, $options, true)) {
                $where[] = 'i.' . $column . ' = ?';
                $params[] = $filters[$column];
            }
        }
        foreach (['date_from' => '>=', 'date_to' => '<'] as $filter => $operator) {
            $value = $filters[$filter] ?? '';
            if (is_string($value) && $value !== '') {
                $time = self::bound($value, $filter === 'date_to');
                if ($time === null) {
                    $where[] = '1 = 0';
                } else {
                    $where[] = 'i.sold_at ' . $operator . ' ?';
                    $params[] = $time;
                }
            }
        }
        $search = trim(is_string($filters['q'] ?? null) ? $filters['q'] : '');
        if ($search !== '') {
            $like = '%' . strtr(mb_substr($search, 0, 255), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where[] = "(i.title_ar LIKE ? ESCAPE '!' OR i.title_en LIKE ? ESCAPE '!' OR i.sku LIKE ? ESCAPE '!'
                OR i.variant_label_ar LIKE ? ESCAPE '!' OR i.variant_label_en LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like, $like);
        }
        return [$from . ' WHERE ' . implode(' AND ', $where), $params];
    }

    private static function bound(string $value, bool $end): ?string {
        $value = str_replace('T', ' ', trim($value));
        $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($date === false || $date->format($format) !== $value) {
            return null;
        }
        return ($end ? $date->modify($format === 'Y-m-d' ? '+1 day' : '+1 minute') : $date)->format('Y-m-d H:i:s');
    }

    private static function statement(PDO $db, string $sql, array $params): PDOStatement {
        $stmt = $db->prepare($sql);
        foreach ($params as $index => $value) {
            $stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt;
    }

    private static function text(mixed $value, int $length): ?string {
        return is_string($value) ? mb_substr($value, 0, $length) : null;
    }
}
