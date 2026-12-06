<?php

final class ReturnRequest {
    public const TYPES = ['refund', 'exchange'];
    public const METHODS = ['cash_drawer', 'card', 'wallet', 'bank_transfer', 'original_online', 'exchange'];
    public const STATUSES = ['pending', 'completed', 'rejected'];
    public const CHANNELS = ['online', 'pos'];
    private const PAGE_SIZE = 25;
    private PDO $db;
    private Branch $branches;
    private Order $orders;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->branches = new Branch($this->db);
        $this->orders = new Order();
    }

    public static function orderId(mixed $raw): int {
        $value = is_string($raw) || is_int($raw) ? trim((string)$raw) : '';
        if (!preg_match('/^#?[0-9]+$/D', $value)) {
            throw new DomainException('return_invalid');
        }
        return Money::positiveInteger(ltrim($value, '#0'), 2147483647) ?? throw new DomainException('return_invalid');
    }

    public static function returnId(mixed $raw): string {
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string)$raw)
            || (strlen((string)$raw) === 20 && strcmp((string)$raw, '18446744073709551615') > 0)) {
            throw new DomainException('return_invalid');
        }
        return (string)$raw;
    }

    public static function itemLabel(array $item): string {
        $title = $item['title_' . Setting::locale()] ?: $item['title_ar'];
        $variant = Order::variantLabel($item) ?: Order::variantLabel($item, 'ar');
        return $variant === '' ? $title : $title . ' / ' . $variant;
    }

    public function customerOrders(int $userId, array $orders, array $settings): array {
        $result = [];
        if (!$orders) {
            return $result;
        }
        $ids = array_column($orders, 'id');
        $slots = implode(', ', array_fill(0, count($ids), '?'));
        foreach ($this->query("SELECT * FROM return_requests WHERE user_id = ? AND order_id IN ($slots) ORDER BY id DESC", [$userId, ...$ids]) as $request) {
            $result[$request['order_id']]['requests'][] = $request;
        }
        $eligible = $this->query("SELECT id FROM orders WHERE user_id = ? AND id IN ($slots) AND channel = ? AND status = ?
            AND UNIX_TIMESTAMP(" . Order::COMPLETION_DATE_SQL . ') >= ?', [$userId, ...$ids, 'online', Order::COMPLETED, self::customerCutoff($settings)])
            ->fetchAll(PDO::FETCH_COLUMN);
        if ($eligible) {
            foreach ($this->remainingItems($eligible) as $item) {
                $result[$item['order_id']]['items'][] = $item;
            }
        }
        return $result;
    }

    public function lookup(int $orderId): array {
        $this->eligibleOrder($this->orders->findById($orderId));
        return ['order_id' => $orderId, 'order_code' => Order::formatOrderNumber($orderId), 'items' => $this->remainingItems([$orderId])];
    }

    public function page(array $input, ?int $branch, int $page): array {
        $filters = [];
        if ($branch !== null) {
            $filters['branch_id'] = $branch;
        }
        foreach (['status' => self::STATUSES, 'source_channel' => self::CHANNELS] as $column => $allowed) {
            if (in_array($input[$column] ?? null, $allowed, true)) {
                $filters[$column] = $input[$column];
            }
        }
        $from = ' FROM return_requests';
        if ($filters) {
            $from .= ' WHERE ' . implode(' AND ', array_map(static fn(string $column): string => "$column = ?", array_keys($filters)));
        }
        $params = array_values($filters);
        $count = (int)$this->query('SELECT COUNT(*)' . $from, $params)->fetchColumn();
        $pages = max(1, (int)ceil($count / self::PAGE_SIZE));
        $page = max(1, min($page, $pages));
        $rows = $this->query('SELECT *' . $from . ' ORDER BY created_at DESC, id DESC LIMIT ' . self::PAGE_SIZE
            . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE), $params)->fetchAll();
        $items = [];
        if ($rows) {
            $slots = implode(', ', array_fill(0, count($rows), '?'));
            foreach ($this->query("SELECT * FROM return_items WHERE return_id IN ($slots) ORDER BY id", array_column($rows, 'id')) as $item) {
                $items[$item['return_id']][] = $item;
            }
        }
        return compact('rows', 'items', 'filters', 'page', 'pages');
    }

    public function pendingCount(): int {
        $branch = AdminAccess::branchId(requireMultiBranch: false);
        return (int)$this->query("SELECT COUNT(*) FROM return_requests WHERE status = 'pending'" . ($branch === null ? '' : ' AND branch_id = ?'),
            $branch === null ? [] : [$branch])->fetchColumn();
    }

    public function receipt(string $id): array {
        $request = $this->find($id);
        self::checkBranch((int)$request['branch_id']);
        if ($request['status'] !== 'completed') {
            throw new DomainException('return_missing', 404);
        }
        return ['request' => $request, 'items' => $this->items($id), 'branch' => $this->branches->findById((int)$request['branch_id']),
            'order' => $this->orders->findById((int)$request['order_id'])];
    }

    public function createCustomerRequest(int $userId, array $input): string {
        if (!Setting::isFeatureEnabled('returns_refunds')) {
            throw new DomainException('plan_feature_unavailable', 403);
        }
        return $this->create($input, $userId);
    }

    public function createAndCompleteDirect(array $input): string {
        if (!Plan::hasFeature('returns_refunds') || !(AdminAccess::can('orders') || AdminAccess::can('pos'))) {
            throw new DomainException('staff_forbidden_message', 403);
        }
        return $this->create($input, null);
    }

    private function create(array $input, ?int $customer): string {
        $orderId = self::orderId($input['order_id'] ?? null);
        $type = $input['request_type'] ?? null;
        $reason = Setting::optionalText($input['reason'] ?? '', 500, 'return_invalid', true);
        $quantities = self::quantities($input['quantities'] ?? null);
        if (!in_array($type, self::TYPES, true) || $reason === null) {
            throw new DomainException('return_invalid');
        }
        return $this->branches->transaction(function () use ($orderId, $customer, $type, $reason, $quantities, $input): string {
            $order = $this->eligibleOrder($this->orders->lockById($orderId, $customer), $customer);
            $items = $this->pricedItems($order, $quantities, true);
            $code = 'RET-' . strtoupper(bin2hex(random_bytes(10)));
            $estimate = $type === 'exchange' ? 0 : array_sum(array_column($items, 'refund_minor'));
            $this->query('INSERT INTO return_requests (return_code, order_id, branch_id, user_id, source_channel, request_type, reason, refund_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$code, $orderId, $order['branch_id'], $order['user_id'], $order['channel'], $type, $reason, Money::decimal($estimate)]);
            $id = $this->db->lastInsertId();
            foreach ($items as $item) {
                $this->query('INSERT INTO return_items (return_id, order_item_id, product_id, variant_id, sku, title_ar, title_en,
                    variant_label_ar, variant_label_en, quantity, unit_price, unit_cost, line_refund, line_cost)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                    $id, $item['id'], $item['product_id'], $item['variant_id'], $item['sku'], $item['title_ar'], $item['title_en'],
                    $item['variant_label_ar'], $item['variant_label_en'], $item['selected_qty'], $item['unit_price'], $item['unit_cost'],
                    Money::decimal($type === 'exchange' ? 0 : $item['refund_minor']), $item['line_cost'],
                ]);
            }
            if ($customer === null) {
                $this->complete($this->find($id, true), $order, $quantities, $input, 'return.direct');
            } else {
                $this->notify($this->find($id), 'pending');
            }
            return $id;
        });
    }

    public function resolveRequest(string $id, array $input): void {
        if (!Plan::hasFeature('returns_refunds') || !AdminAccess::can('orders')) {
            throw new DomainException('staff_forbidden_message', 403);
        }
        $prior = $this->find($id);
        self::checkBranch((int)$prior['branch_id']);
        $this->branches->transaction(function () use ($id, $prior, $input): void {
            $order = $this->eligibleOrder($this->orders->lockById((int)$prior['order_id']));
            $request = $this->find($id, true);
            self::checkBranch((int)$request['branch_id']);
            if ($request['status'] !== 'pending') {
                throw new DomainException('return_already_resolved');
            }
            $action = $input['decision'] ?? null;
            if ($action === 'reject') {
                $this->finish($request, 'rejected', $input);
                $this->record($request, 'return.reject', 'rejected');
                return;
            }
            if ($action !== 'complete') {
                throw new DomainException('return_invalid');
            }
            $quantities = array_column($this->items($id), 'quantity', 'order_item_id');
            $this->complete($request, $order, $quantities, $input, 'return.complete');
        });
    }

    private function eligibleOrder(array|false $order, ?int $customer = null): array {
        if (!$order) {
            throw new DomainException($customer === null ? 'return_missing' : 'staff_forbidden_message', $customer === null ? 404 : 403);
        }
        if ($customer === null) {
            self::checkBranch(isset($order['branch_id']) ? (int)$order['branch_id'] : null);
        } elseif ($order['channel'] !== 'online' || (int)$order['user_id'] !== $customer || !empty($order['user_hidden'])) {
            throw new DomainException('staff_forbidden_message', 403);
        } elseif ((int)$order['completion_epoch'] < self::customerCutoff((new Setting())->getSettings())) {
            throw new DomainException('return_ineligible');
        }
        if ($order['status'] !== Order::COMPLETED || !in_array($order['channel'], self::CHANNELS, true) || empty($order['branch_id'])) {
            throw new DomainException('return_ineligible');
        }
        return $order;
    }

    private static function customerCutoff(array $settings): int {
        return time() - Setting::returnWindowDays($settings) * 86400;
    }

    private static function checkBranch(?int $branch): void {
        if (!AdminAccess::canAccessBranch($branch, requireMultiBranch: false)) {
            throw new DomainException('staff_forbidden_message', 403);
        }
    }

    private static function quantities(mixed $input): array {
        if (!is_array($input)) {
            throw new DomainException('return_invalid_quantity');
        }
        $result = [];
        foreach ($input as $id => $raw) {
            $quantity = Money::positiveInteger($raw, 2147483647) ?? throw new DomainException('return_invalid_quantity');
            $result[self::returnId($id)] = $quantity;
        }
        return $result ?: throw new DomainException('return_invalid_quantity');
    }

    private function remainingItems(array $orders): array {
        $slots = implode(', ', array_fill(0, count($orders), '?'));
        return $this->query("SELECT i.id, i.order_id, i.title_ar, i.title_en, i.variant_label_ar, i.variant_label_en,
            i.quantity - COALESCE((SELECT SUM(ri.quantity) FROM return_items ri JOIN return_requests r ON r.id = ri.return_id
            WHERE ri.order_item_id = i.id AND r.status IN ('pending', 'completed')), 0) AS remaining_qty
            FROM order_items i WHERE i.order_id IN ($slots) HAVING remaining_qty > 0 ORDER BY i.id", $orders)->fetchAll();
    }

    private function pricedItems(array $order, array $quantities, bool $reserve): array {
        $orderId = (int)$order['id'];
        $items = $this->query('SELECT * FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE', [$orderId])->fetchAll();
        $used = [];
        $states = $reserve ? "('pending', 'completed')" : "('completed')";
        foreach ($this->query("SELECT ri.order_item_id, ri.quantity FROM return_requests r JOIN return_items ri ON ri.return_id = r.id
            WHERE r.order_id = ? AND r.status IN $states FOR UPDATE", [$orderId]) as $row) {
            $id = $row['order_item_id'];
            $used[$id] = ($used[$id] ?? 0) + (int)$row['quantity'];
        }
        $weights = array_map(static fn(array $item): int => self::minor($item['line_total']), $items);
        $weight = array_sum($weights);
        $paid = min($weight, max(0, self::minor($order['total_price']) - self::minor($order['shipping_fee'])));
        $subtotal = self::minor($order['subtotal']);
        if ($subtotal > 0) {
            $paid = min($paid, max(0, $subtotal - self::minor($order['discount_amount'])));
        }
        $running = $allocated = 0;
        $selected = [];
        foreach ($items as $index => $item) {
            $running += $weights[$index];
            $next = Money::proportional($paid, $running, $weight);
            $line = $next - $allocated;
            $allocated = $next;
            $id = $item['id'];
            if (!isset($quantities[$id])) {
                continue;
            }
            $before = $used[$id] ?? 0;
            $quantity = (int)$quantities[$id];
            $sold = (int)$item['quantity'];
            if ($quantity <= 0 || $quantity > $sold - $before) {
                throw new DomainException('return_invalid_quantity');
            }
            $cost = $item['unit_cost'] === null ? null : self::minor($item['unit_cost']) * $quantity;
            if ($cost !== null && ($cost > Money::ORDER_MAX || !is_int($cost))) {
                throw new DomainException('return_invalid');
            }
            $selected[$id] = $item + [
                'selected_qty' => $quantity,
                'refund_minor' => Money::proportional($line, $before + $quantity, $sold) - Money::proportional($line, $before, $sold),
                'line_cost' => $cost === null ? null : Money::decimal($cost),
            ];
        }
        if (count($selected) !== count($quantities)) {
            throw new DomainException('return_invalid_quantity');
        }
        return $selected;
    }

    private function complete(array $request, array $order, array $quantities, array $input, string $action): void {
        $method = $input['refund_method'] ?? '';
        if ($method === '' && $request['request_type'] === 'exchange') {
            $method = 'exchange';
        }
        if (!in_array($method, self::METHODS, true) || ($method === 'exchange' && $request['request_type'] !== 'exchange')) {
            throw new DomainException('return_invalid_method');
        }
        $providerRefund = null;
        if ($method === 'original_online') {
            if (!in_array($order['payment_method'], Order::ONLINE_METHODS, true) || $order['payment_status'] !== 'paid') {
                throw new DomainException('return_invalid_method');
            }
            $providerRefund = Order::refundReference($input['provider_refund_reference'] ?? '');
        }
        $restock = $input['restock_items'] ?? '1';
        if (!in_array($restock, ['0', '1', 0, 1], true)) {
            throw new DomainException('return_invalid');
        }
        $items = $this->pricedItems($order, $quantities, false);
        $refund = $method === 'exchange' ? 0 : array_sum(array_column($items, 'refund_minor'));
        $branch = (int)$request['branch_id'];
        $shift = $method === 'cash_drawer' && $refund > 0 ? (new CashierShift($this->db))->lockOpenForBranch($branch) : null;
        $restocked = (int)$restock === 1 ? $this->restock($branch, $items) : [];
        $cost = 0;
        foreach ($items as $id => $item) {
            $restored = isset($restocked[$id]);
            if ($restored && $cost !== null) {
                $cost = $item['line_cost'] === null ? null : $cost + self::minor($item['line_cost']);
            }
            $this->query('UPDATE return_items SET line_refund = ?, restocked = ? WHERE return_id = ? AND order_item_id = ?',
                [Money::decimal($method === 'exchange' ? 0 : $item['refund_minor']), (int)$restored, $request['id'], $id]);
        }
        if ($cost !== null && $cost > Money::ORDER_MAX) {
            throw new DomainException('return_invalid');
        }
        $this->finish($request, 'completed', $input, $method, $refund, $cost, $shift, (int)$restock, $providerRefund);
        $this->record($request, $action, 'completed');
    }

    private function restock(int $branch, array $items): array {
        $activeBranches = $this->branches->active(true);
        if (!isset($activeBranches[$branch])) {
            throw new DomainException('branch_invalid');
        }
        $variants = new ProductVariant($this->db);
        $products = new Product();
        $groups = [];
        foreach ($items as $id => $item) {
            if ($item['product_id'] === null) {
                throw new DomainException('return_restock_unavailable');
            }
            $groups[$item['product_id']][$id] = $item;
        }
        ksort($groups, SORT_NUMERIC);
        $restocked = [];
        foreach ($groups as $productId => $lines) {
            if (!$products->findById((int)$productId, true)) {
                throw new DomainException('return_restock_unavailable');
            }
            $active = $variants->grouped([(int)$productId], true, true)[$productId] ?? [];
            $sellable = [];
            foreach ($lines as $id => $item) {
                $variant = $item['variant_id'];
                if ($variant === null ? (bool)$active : !isset($active[$variant])) {
                    throw new DomainException('return_restock_unavailable');
                }
                $sellable[] = ['id' => $productId, 'variant_id' => $variant, 'quantity' => $item['selected_qty']];
                $restocked[$id] = true;
            }
            $this->orders->changeItemStock($branch, $sellable, false);
        }
        return $restocked;
    }

    private function finish(array $request, string $status, array $input, ?string $method = null, int $refund = 0,
        ?int $cost = null, ?string $shift = null, int $restock = 0, ?string $providerRefund = null): void {
        $note = Setting::optionalText($input['admin_note'] ?? '', 500, 'return_invalid', true);
        $this->query('UPDATE return_requests SET status = ?, admin_note = ?, restock_items = ?, refund_method = ?, refund_total = ?,
            provider_refund_reference = ?, cost_recovered = ?, shift_id = ?, processed_by = ?, processed_by_name = ?, processed_at = CURRENT_TIMESTAMP WHERE id = ?', [
            $status, $note, $restock, $method, Money::decimal($refund), $providerRefund, $cost === null ? null : Money::decimal($cost), $shift,
            (int)Session::get('user_id'), mb_substr((string)Session::get('user_name'), 0, 150), $request['id'],
        ]);
    }

    private function record(array $request, string $action, string $status): void {
        AuditLog::record($action, 'order', (int)$request['order_id'], ['return_code' => $request['return_code']], (int)$request['branch_id']);
        if ($request['source_channel'] === 'online' && $request['user_id'] !== null) {
            OrderEmailOutbox::enqueue($this->db, (int)$request['order_id'], 'return_' . $status, (string)$request['id']);
            $this->notify($request, $status);
        }
    }

    private function notify(array $request, string $status): void {
        if (!Plan::hasFeature('returns_refunds')) {
            return;
        }
        $pending = $status === 'pending';
        $recipients = $pending ? $this->query("SELECT id, role, is_banned, admin_permissions, branch_id FROM elogin WHERE role = ? AND is_banned = 0
            AND (branch_id = ? OR branch_id IS NULL OR admin_permissions IS NULL)", ['admin', $request['branch_id']])->fetchAll() : [['id' => $request['user_id']]];
        $ar = require APP_DIR . '/Language/ar.php';
        $en = require APP_DIR . '/Language/en.php';
        $key = 'return_' . $status;
        $notification = new Notification();
        foreach ($recipients as $recipient) {
            if ($pending && (!AdminAccess::can('orders', $recipient)
                || !AdminAccess::canAccessBranch((int)$request['branch_id'], $recipient, false))) {
                continue;
            }
            $notification->create((int)$recipient['id'], 'order', (int)$request['order_id'], $ar[$key], $en[$key],
                $request['return_code'], $request['return_code'], $pending ? '/admin/returns?status=pending' : '/my-orders');
        }
    }

    private function find(string $id, bool $lock = false): array {
        return $this->query('SELECT * FROM return_requests WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch()
            ?: throw new DomainException('return_missing', 404);
    }

    private function items(string $id): array {
        return $this->query('SELECT * FROM return_items WHERE return_id = ? ORDER BY id', [$id])->fetchAll();
    }

    private function query(string $sql, array $params): PDOStatement {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private static function minor(mixed $value): int {
        return Money::minor($value) ?? throw new DomainException('return_invalid');
    }
}
