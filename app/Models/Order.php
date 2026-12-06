<?php
class Order {
    public const HIGH_VALUE_THRESHOLD = 10000.0;
    public const PAYMENT_RESERVATION_SECONDS = 1800;
    public const AWAITING_PAYMENT = 'بانتظار الدفع';
    public const REVIEW = 'قيد المراجعة';
    public const SHIPPED = 'تم الشحن';
    public const COMPLETED = 'مكتمل';
    public const CANCELED = 'ملغي';
    public const ONLINE_METHODS = ['online', 'online_card', 'online_wallet'];
    public const COMPLETION_DATE_SQL = 'COALESCE(completed_at, delivery_verified_at, created_at)';

    private const ADMIN_TRANSITIONS = [
        self::REVIEW => [self::REVIEW, self::SHIPPED, self::COMPLETED, self::CANCELED],
        self::SHIPPED => [self::REVIEW, self::SHIPPED, self::COMPLETED, self::CANCELED],
        self::COMPLETED => [self::COMPLETED],
    ];
    private const DELIVERY_CODE_INDEX = 'orders_delivery_code_unique';
    private const ADMIN_VISIBLE = " FROM orders WHERE admin_hidden = 0 AND status != 'بانتظار الدفع'";
    private const ADMIN_PAGE_SIZE = 25;
    private static bool $deliveryCodeColumnChecked = false;
    private static bool $deliveryCodeSchemaReady = false;
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public static function formatOrderNumber(int $id): string {
        return '#' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    }

    public static function renderOrderBadge(int $id): string {
        return '<span class="order-ref-code" dir="ltr" style="display:inline-block; unicode-bidi:isolate; font-family:monospace; font-weight:800; letter-spacing:0.5px;">'
            . htmlspecialchars(self::formatOrderNumber($id), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    public static function statusKey(string $status): string {
        return match ($status) {
            self::AWAITING_PAYMENT => 'status_awaiting_payment',
            self::REVIEW => 'status_pending',
            self::SHIPPED => 'status_shipped',
            self::COMPLETED => 'status_completed',
            self::CANCELED => 'status_cancelled',
            default => 'lbl_status',
        };
    }

    public static function refundReference(mixed $raw): string {
        $reference = Setting::optionalText($raw, 128, 'refund_reference_required');
        if ($reference === null || preg_match('/[^\p{Z}\s]/u', $reference) !== 1) {
            throw new DomainException('refund_reference_required');
        }
        return $reference;
    }

    public static function generateDeliveryCode(): string {
        return (string)random_int(100000, 999999);
    }

    public static function getVisibleDeliveryCode(array $order): string {
        if (!self::requiresDeliveryCode($order) || in_array($order['status'] ?? '', [self::CANCELED, self::AWAITING_PAYMENT, self::COMPLETED], true)
            || ($order['delivery_verified_at'] ?? null) !== null
            || (int)($order['delivery_code_expires_at'] ?? PHP_INT_MAX) <= time()) {
            return '';
        }
        return (string)($order['delivery_code'] ?? '');
    }

    public static function renderDeliveryCodeBadge(string $code, ?string $id = null): string {
        $idAttribute = $id === null ? '' : ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"';
        return '<span' . $idAttribute . ' dir="ltr" style="display:inline-block; unicode-bidi:isolate; font-family:monospace; font-weight:800; letter-spacing:0.08em; padding:3px 8px; border-radius:6px; background:#0f172a; color:#fff;">'
            . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    public function ensureDeliveryCodeColumnExists(): void {
        if (self::$deliveryCodeColumnChecked) {
            return;
        }

        Schema::columns($this->db, 'orders', [
            'delivery_code' => 'VARCHAR(16) DEFAULT NULL',
            'settlement_currency' => 'CHAR(3) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
            'delivery_verified_at' => 'DATETIME DEFAULT NULL',
            'delivery_verified_by' => 'INT DEFAULT NULL',
            'delivery_code_attempts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'delivery_locked_until' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'delivery_code_expires_at' => 'BIGINT UNSIGNED DEFAULT NULL',
        ] + Schema::orderCouponColumns());
        $index = self::DELIVERY_CODE_INDEX;
        if (!$this->db->query("SHOW INDEX FROM orders WHERE Key_name = '$index'")->fetchColumn()) {
            Schema::add($this->db, "ALTER TABLE orders ADD UNIQUE INDEX $index (delivery_code)", 1061);
        }
        self::$deliveryCodeSchemaReady = true;
        self::$deliveryCodeColumnChecked = true;
    }

    public function create(array $data): int|false {
        $this->ensureDeliveryCodeColumnExists();
        if (!self::$deliveryCodeSchemaReady) {
            return false;
        }
        $sql = "INSERT INTO orders (user_id, branch_id, full_name, phone, address_line1, address_line2, city, governorate, zip_code, status, total_price, subtotal, shipping_fee, discount_amount, coupon_code, applied_coupon_ids, products, payment_method, payment_status, transaction_id, settlement_currency, channel, shift_id, cashier_id, pos_idempotency_key, completed_at, tracking_token, guest_email, delivery_code, delivery_code_expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, IF(?, CURRENT_TIMESTAMP, NULL), ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        $values = [
            $data['user_id'] ?? null,
            $data['branch_id'] ?? (new Branch($this->db))->defaultId(true),
            $data['full_name'],
            $data['phone'],
            $data['address_line1'],
            $data['address_line2'] ?? null,
            $data['city'],
            $data['governorate'],
            $data['zip_code'] ?? null,
            $data['status'] ?? 'قيد المراجعة',
            $data['total_price'],
            $data['subtotal'] ?? $data['total_price'],
            $data['shipping_fee'] ?? 0,
            $data['discount_amount'] ?? 0,
            $data['coupon_code'] ?? null,
            $data['applied_coupon_ids'] ?? null,
            $data['products'],
            $data['payment_method'] ?? 'cod',
            $data['payment_status'] ?? 'pending',
            $data['transaction_id'] ?? null,
            $data['settlement_currency'] ?? null,
            $data['channel'] ?? 'online',
            $data['shift_id'] ?? null,
            $data['cashier_id'] ?? null,
            $data['pos_idempotency_key'] ?? null,
            (int)(($data['status'] ?? self::REVIEW) === self::COMPLETED),
            bin2hex(random_bytes(32)),
            $data['guest_email'] ?? null,
        ];
        $deliveryCode = $data['delivery_code'] ?? null;
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            try {
                $success = $stmt->execute([...$values, $deliveryCode, $deliveryCode !== null ? time() + 2592000 : null]);
                return $success ? (int)$this->db->lastInsertId() : false;
            } catch (PDOException $e) {
                if ($deliveryCode === null || (int)($e->errorInfo[1] ?? 0) !== 1062
                    || !str_contains($e->errorInfo[2] ?? '', self::DELIVERY_CODE_INDEX)) {
                    throw $e;
                }
                $deliveryCode = self::generateDeliveryCode();
            }
        }
        return false;
    }
    

    public static function trackingPath(mixed $token): ?string {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1 ? '/order/track/' . $token : null;
    }

    public function findByTrackingToken(string $token): array|false {
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE tracking_token = ?');
        $stmt->execute([$token]);
        return $stmt->fetch();
    }

    public function setCourierReference(int $id, ?string $reference, ?int $branch): bool {
        return $this->branchQuery("UPDATE orders SET courier_reference = ? WHERE id = ? AND channel = 'online'
            AND admin_hidden = 0 AND status != ?", $branch, [$reference, $id, self::AWAITING_PAYMENT])->rowCount() === 1;
    }

    public static function internationalPhone(string $phone): ?string {
        $phone = strtr(trim($phone), array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
        if (!preg_match('/^\+?[0-9() .-]+$/D', $phone)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif ($phone[0] !== '+' && preg_match('/^0[1-9][0-9]{7,9}$/D', $digits)) {
            $digits = '20' . substr($digits, 1);
        }
        return preg_match('/^[1-9][0-9]{7,14}$/D', $digits) ? $digits : null;
    }

    public function findPosSale(string $shift, string $key): array|false {
        $stmt = $this->db->prepare('SELECT id, total_price FROM orders WHERE shift_id = ? AND pos_idempotency_key = ? FOR UPDATE');
        $stmt->execute([$shift, $key]);
        return $stmt->fetch();
    }

    public function countAll(?int $branch = null): int {
        return (int)$this->branchQuery('SELECT COUNT(*)' . self::ADMIN_VISIBLE, $branch)->fetchColumn();
    }

    public function countPending(?int $branch = null): int {
        return (int)$this->branchQuery("SELECT COUNT(*) FROM orders WHERE status = 'قيد المراجعة' AND admin_hidden = 0", $branch)->fetchColumn();
    }

    public function getAll(?int $branch = null): array {
        $this->ensureDeliveryCodeColumnExists();
        return $this->branchQuery('SELECT *' . self::ADMIN_VISIBLE, $branch, [], ' ORDER BY created_at DESC')->fetchAll();
    }

    public function adminPage(?int $branch, mixed $requested): array {
        $this->ensureDeliveryCodeColumnExists();
        $pages = max(1, (int)ceil($this->countAll($branch) / self::ADMIN_PAGE_SIZE));
        $number = is_string($requested) && ctype_digit($requested) ? (int)$requested : 1;
        $page = max(1, min($pages, $number));
        $offset = ($page - 1) * self::ADMIN_PAGE_SIZE;
        $rows = $this->branchQuery('SELECT *' . self::ADMIN_VISIBLE, $branch, [],
            ' ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?', [self::ADMIN_PAGE_SIZE, $offset])->fetchAll();
        return ['rows' => $rows, 'page' => $page, 'pages' => $pages];
    }

    private function branchQuery(string $sql, ?int $branch, array $params = [], string $suffix = '', array $suffixParams = []): PDOStatement {
        if ($branch !== null) {
            $sql .= ' AND branch_id = ?';
            $params[] = $branch;
        }
        $stmt = $this->db->prepare($sql . $suffix);
        foreach ([...$params, ...$suffixParams] as $index => $value) {
            $stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt;
    }

    public function findById(int $id) {
        $this->ensureDeliveryCodeColumnExists();
        $stmt = $this->db->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function adminStatusOptions(string $status): array {
        return self::ADMIN_TRANSITIONS[$status] ?? [];
    }

    public function lockById(int $id, ?int $userId = null): array|false {
        $sql = 'SELECT *, UNIX_TIMESTAMP(created_at) AS created_epoch, UNIX_TIMESTAMP(' . self::COMPLETION_DATE_SQL . ') AS completion_epoch FROM orders WHERE id = ?';
        $args = [$id];
        if ($userId !== null) {
            $sql .= " AND user_id = ?";
            $args[] = $userId;
        }
        $stmt = $this->db->prepare($sql . " FOR UPDATE");
        $stmt->execute($args);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function requiresDeliveryCode(array $order): bool {
        return (float)($order['total_price'] ?? 0) >= self::HIGH_VALUE_THRESHOLD;
    }

    public static function needsNewDeliveryCode(array $order): bool {
        return self::requiresDeliveryCode($order) && (empty($order['delivery_code'])
            || (int)($order['delivery_code_expires_at'] ?? PHP_INT_MAX) <= time());
    }

    public function renewDeliveryCode(int $orderId): bool {
        $this->ensureDeliveryCodeColumnExists();
        $this->db->beginTransaction();
        try {
            $order = $this->lockById($orderId);
            if (!$order || !in_array($order['status'], [self::REVIEW, self::SHIPPED], true)
                || $order['admin_hidden'] || !self::needsNewDeliveryCode($order)) {
                $this->db->rollBack();
                return false;
            }
            $stmt = $this->db->prepare('UPDATE orders SET delivery_code = ?, delivery_code_expires_at = ?, delivery_code_attempts = 0, delivery_locked_until = 0 WHERE id = ?');
            for ($attempt = 0; $attempt < 10; $attempt++) {
                try {
                    $stmt->execute([self::generateDeliveryCode(), time() + 2592000, $orderId]);
                    $this->db->commit();
                    return true;
                } catch (PDOException $error) {
                    if ((int)($error->errorInfo[1] ?? 0) !== 1062) {
                        throw $error;
                    }
                }
            }
            $this->db->rollBack();
            return false;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function verifyDelivery(array $order, mixed $code, int $actor): bool {
        $now = time();
        if ($actor <= 0 || self::needsNewDeliveryCode($order) || (int)$order['delivery_locked_until'] > $now) {
            return false;
        }
        if (!is_string($code) || !preg_match('/^[0-9]{6}$/D', $code) || !hash_equals($order['delivery_code'], $code)) {
            $failures = (int)$order['delivery_locked_until'] === 0 ? (int)$order['delivery_code_attempts'] + 1 : 1;
            $stmt = $this->db->prepare('UPDATE orders SET delivery_code_attempts = ?, delivery_locked_until = ? WHERE id = ?');
            $stmt->execute([$failures, $failures >= 5 ? $now + 900 : 0, $order['id']]);
            return false;
        }
        $stmt = $this->db->prepare('UPDATE orders SET delivery_verified_at = CURRENT_TIMESTAMP, delivery_verified_by = ?, delivery_code_attempts = 0, delivery_locked_until = 0 WHERE id = ?');
        $stmt->execute([$actor, $order['id']]);
        return true;
    }

    public function updateStatus(int $id, string $status, string $adminMessage, mixed $deliveryCode = null, int $actor = 0, mixed $refundReference = null): array|false {
        $this->ensureDeliveryCodeColumnExists();
        $this->db->beginTransaction();
        try {
            $order = $this->lockById($id);
            if (!$order || (bool)$order['admin_hidden'] || !in_array($status, self::adminStatusOptions($order['status']), true)) {
                $this->db->rollBack();
                return false;
            }

            $paymentStatus = $order['payment_status'];
            $providerRefund = $order['provider_refund_reference'];
            if ($order['payment_method'] === 'cod') {
                if ($status === self::COMPLETED) {
                    $paymentStatus = 'paid';
                }
            } elseif (!in_array($order['payment_method'], self::ONLINE_METHODS, true) || $paymentStatus !== 'paid') {
                $this->db->rollBack();
                return false;
            } elseif ($status === self::CANCELED) {
                $providerRefund = self::refundReference($refundReference);
                $paymentStatus = 'refunded';
            }

            if ($status === self::COMPLETED && $order['status'] !== self::COMPLETED && self::requiresDeliveryCode($order)
                && !$this->verifyDelivery($order, $deliveryCode, $actor)) {
                $this->db->commit();
                return false;
            }

            $stmt = $this->db->prepare('UPDATE orders SET status = ?, admin_message = ?, payment_status = ?, provider_refund_reference = ?,
                completed_at = IF(?, CURRENT_TIMESTAMP, completed_at) WHERE id = ?');
            $stmt->execute([$status, $adminMessage, $paymentStatus, $providerRefund,
                (int)($status === self::COMPLETED && $order['status'] !== self::COMPLETED), $id]);
            if ($status === self::CANCELED) {
                $this->restoreReservation($order);
            }
            if ($order['status'] !== $status) {
                $event = match ($status) {
                    self::SHIPPED => 'order_shipped',
                    self::COMPLETED => 'order_completed',
                    self::CANCELED => 'order_cancelled',
                    default => null,
                };
                if ($event !== null) {
                    OrderEmailOutbox::enqueue($this->db, $id, $event);
                }
            }
            $this->db->commit();
            return $order;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $id): bool {
        $stmt = $this->db->prepare("UPDATE orders SET admin_hidden = 1 WHERE id = ? AND status = ? AND admin_hidden = 0");
        $stmt->execute([$id, self::CANCELED]);
        return $stmt->rowCount() === 1;
    }

    public function cancelUserOrder(int $id, int $userId): string {
        $this->db->beginTransaction();
        try {
            $order = $this->lockById($id, $userId);
            if (!$order || $order['status'] !== self::REVIEW) {
                $this->db->rollBack();
                return 'invalid_status';
            }
            if ($order['payment_method'] !== 'cod' || $order['payment_status'] === 'paid') {
                $this->db->rollBack();
                return 'online_paid_restriction';
            }

            $stmt = $this->db->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([self::CANCELED, $id]);
            $this->restoreReservation($order);
            OrderEmailOutbox::enqueue($this->db, $id, 'order_cancelled');
            $this->db->commit();
            return 'cancelled';
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return 'failed';
        }
    }

    public function hideUserOrder(int $id, int $userId): bool {
        $stmt = $this->db->prepare("UPDATE orders SET user_hidden = 1 WHERE id = ? AND user_id = ?");
        return $stmt->execute([$id, $userId]);
    }

    public static function isPaymentReservation(array $order): bool {
        return $order['status'] === self::AWAITING_PAYMENT && $order['payment_status'] === 'pending'
            && in_array($order['payment_method'], self::ONLINE_METHODS, true);
    }

    public static function paymentExpiresAt(array $order): int {
        return (int)$order['created_epoch'] + self::PAYMENT_RESERVATION_SECONDS;
    }

    public function cancelPaymentReservation(array $order): void {
        if (!$this->db->inTransaction() || !self::isPaymentReservation($order)) {
            throw new LogicException('Expected an active locked payment reservation');
        }
        $stmt = $this->db->prepare("UPDATE orders SET status = ?, payment_status = 'failed', user_hidden = 1, admin_hidden = 1 WHERE id = ? AND status = ? AND payment_status = 'pending'");
        $stmt->execute([self::CANCELED, $order['id'], self::AWAITING_PAYMENT]);
        if ($stmt->rowCount() === 1) {
            $this->restoreReservation($order);
        }
    }

    public function cancelPendingPaymentOrdersForUser(int $userId): void {
        foreach ($this->pendingPaymentReservations($userId, true) as $order) {
            $this->cancelPaymentReservation($order);
        }
    }

    public function pendingPaymentReservations(int $userId, bool $lock = false): array {
        $sql = "SELECT id, branch_id, status, payment_status, payment_method, products, applied_coupon_ids, coupon_usage_restored FROM orders WHERE user_id = ? AND status = ? AND payment_status = 'pending' ORDER BY id";
        $stmt = $this->db->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$userId, self::AWAITING_PAYMENT]);
        return array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), [self::class, 'isPaymentReservation']);
    }

    public static function reservedCouponIds(array $order): array {
        $ids = json_decode($order['applied_coupon_ids'] ?? 'null', true);
        return empty($order['coupon_usage_restored']) && is_array($ids) && array_is_list($ids)
            ? array_unique(array_filter($ids, static fn(mixed $id): bool => is_int($id) && $id > 0)) : [];
    }

    private function restoreReservation(array $order): void {
        $ids = self::reservedCouponIds($order);
        if ($ids) {
            $stmt = $this->db->prepare('UPDATE orders SET coupon_usage_restored = 1 WHERE id = ? AND coupon_usage_restored = 0');
            $stmt->execute([$order['id']]);
            if ($stmt->rowCount() === 1) {
                (new Coupon())->restoreUsage($ids);
            }
        }
        $branches = new Branch($this->db);
        $this->changeItemStock((int)($order['branch_id'] ?? $branches->defaultId(true)), self::productItems($order), false);
    }

    public static function productItems(array $order): array {
        $products = json_decode($order['products'] ?? 'null', true);
        return is_array($products) ? array_filter($products, 'is_array') : [];
    }

    public static function variantLabel(array $item, ?string $locale = null): string {
        return (string)($item['variant_label_' . ($locale ?? Setting::locale())] ?? '');
    }

    public static function reservedProducts(array $order): array {
        $quantities = [];
        foreach (self::itemQuantities(self::productItems($order)) as $id => $variants) {
            foreach ($variants as $variant => $quantity) {
                $quantities[OrderPricing::lineKey($id, $variant ?: null)] = $quantity;
            }
        }
        return $quantities;
    }

    private static function itemQuantities(array $items): array {
        $quantities = [];
        foreach ($items as $product) {
            $id = (int)($product['id'] ?? 0);
            $quantity = (int)($product['quantity'] ?? $product['number'] ?? 1);
            if ($id <= 0 || $quantity <= 0) {
                continue;
            }
            $allocations = $product['stock_variants'] ?? [['id' => (int)($product['variant_id'] ?? 0), 'quantity' => $quantity]];
            foreach ($allocations as $allocation) {
                $variant = (int)$allocation['id'];
                $quantities[$id][$variant] = ($quantities[$id][$variant] ?? 0) + (int)$allocation['quantity'];
            }
        }

        ksort($quantities, SORT_NUMERIC);
        return $quantities;
    }

    public function changeItemStock(int $branch, array $items, bool $reserve): void {
        $branches = new Branch($this->db);
        $branches->active(true);
        $variants = new ProductVariant($this->db);
        $products = new Product();
        foreach (self::itemQuantities($items) as $id => $quantities) {
            if (!$reserve && !$products->findById($id, true)) {
                continue;
            }
            if (isset($quantities[0])) {
                $branches->changeStock($branch, [$id => $quantities[0]], $reserve);
                unset($quantities[0]);
            }
            if ($quantities) {
                $variants->changeStock($branch, $id, $quantities, $reserve);
            }
        }
    }

    public function getByUserId(int $userId): array {
        $this->ensureDeliveryCodeColumnExists();
        $stmt = $this->db->prepare("SELECT * FROM orders WHERE user_id = ? AND user_hidden = 0 AND status != 'بانتظار الدفع' ORDER BY created_at DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function hasPurchasedProduct(int $userId, int $productId, string $productTitle): bool {
        $stmt = $this->db->prepare('SELECT products FROM orders WHERE user_id = ? AND status = ?');
        $stmt->execute([$userId, self::COMPLETED]);
        $title = self::reviewTitle($productTitle);
        while (($json = $stmt->fetchColumn()) !== false) {
            $items = json_decode($json, true);
            if (!is_array($items)) {
                continue;
            }

            $hasIds = false;
            $legacyMatch = false;
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $keys = array_intersect(['id', 'product_id', 'productId'], array_keys($item));
                if ($keys) {
                    $hasIds = true;
                    foreach ($keys as $key) {
                        if (Money::positiveInteger($item[$key], 2147483647) === $productId) {
                            return true;
                        }
                    }
                } elseif ($title !== '' && is_string($item['title'] ?? null) && self::reviewTitle($item['title']) === $title) {
                    $legacyMatch = true;
                }
            }
            if (!$hasIds && $legacyMatch) {
                return true;
            }
        }
        return false;
    }

    private static function reviewTitle(string $title): string {
        $normalized = preg_replace('/\s+/u', ' ', $title);
        return $normalized === null ? '' : mb_convert_case(trim($normalized), MB_CASE_FOLD, 'UTF-8');
    }

    public function getLastUserOrder(int $userId) {
        $stmt = $this->db->prepare("SELECT full_name, phone, address_line1, address_line2, city, governorate, zip_code FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByIdAndUser(int $id, int $userId): array|false {
        $this->ensureDeliveryCodeColumnExists();
        $stmt = $this->db->prepare("SELECT *, UNIX_TIMESTAMP(created_at) AS created_epoch FROM orders WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getRevenueSummary(string $start, string $end, ?int $branch = null): array {
        $stmt = $this->branchQuery("SELECT COUNT(*) AS orders_count, COALESCE(SUM(subtotal), 0) AS gross, COALESCE(SUM(discount_amount), 0) AS discounts, COALESCE(SUM(shipping_fee), 0) AS shipping, COALESCE(SUM(total_price), 0) AS net FROM orders WHERE created_at BETWEEN ? AND ? AND admin_hidden = 0 AND ((payment_status = 'paid' AND status != 'ملغي') OR (payment_method = 'cod' AND status = 'مكتمل'))", $branch, [$start, $end]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $row = [];
        }
        $orders = (int)($row['orders_count'] ?? 0);
        $net = (float)($row['net'] ?? 0);
        return [
            'gross' => (float)($row['gross'] ?? 0),
            'discounts' => (float)($row['discounts'] ?? 0),
            'shipping' => (float)($row['shipping'] ?? 0),
            'net' => $net,
            'orders' => $orders,
            'aov' => $orders > 0 ? $net / $orders : 0
        ];
    }

    public function getDailyRevenue(string $start, string $end, ?int $branch = null): array {
        $stmt = $this->branchQuery("SELECT DATE(created_at) AS day, COUNT(*) AS orders_count, COALESCE(SUM(total_price), 0) AS net FROM orders WHERE created_at BETWEEN ? AND ? AND admin_hidden = 0 AND ((payment_status = 'paid' AND status != 'ملغي') OR (payment_method = 'cod' AND status = 'مكتمل'))", $branch, [$start, $end], ' GROUP BY DATE(created_at) ORDER BY day ASC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getStatusBreakdown(string $start, string $end, ?int $branch = null): array {
        $stmt = $this->branchQuery("SELECT status, COUNT(*) AS orders_count, COALESCE(SUM(total_price), 0) AS net FROM orders WHERE created_at BETWEEN ? AND ? AND admin_hidden = 0 AND status != 'بانتظار الدفع'", $branch, [$start, $end], ' GROUP BY status ORDER BY orders_count DESC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function reclaimAbandonedOrders(int $timeoutMinutes = 30): int {
        $cutoff = time() - max(1, $timeoutMinutes) * 60;
        $stmt = $this->db->prepare("SELECT id FROM orders WHERE status = ? AND payment_status = 'pending' AND created_at <= FROM_UNIXTIME(?) AND admin_hidden = 0");
        $stmt->execute([self::AWAITING_PAYMENT, $cutoff]);
        $reclaimed = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->db->beginTransaction();
            try {
                $order = $this->lockById((int)$id);
                if (!$order || !self::isPaymentReservation($order) || (int)$order['created_epoch'] > $cutoff) {
                    $this->db->rollBack();
                    continue;
                }

                $this->cancelPaymentReservation($order);
                $this->db->commit();
                $reclaimed++;
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                error_log('Payment reservation cleanup failed');
            }
        }
        return $reclaimed;
    }
}

if (!class_exists('App\Models\Order', false)) {
    class_alias('Order', 'App\Models\Order');
}
