<?php

class Payment {
    public const CURRENCY = 'EGP';
    private static bool $schemaReady = false;
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        if (!self::$schemaReady) {
            Schema::table($this->db, 'payment_attempts', "CREATE TABLE IF NOT EXISTS payment_attempts (
    order_id INT NOT NULL PRIMARY KEY,
    provider_order_id BIGINT UNSIGNED DEFAULT NULL,
    merchant_reference VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    integration_id BIGINT UNSIGNED NOT NULL,
    test_mode TINYINT(1) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    wallet_started TINYINT(1) NOT NULL DEFAULT 0,
    redirect_url TEXT DEFAULT NULL,
    UNIQUE KEY uniq_payment_provider_order (provider_order_id),
    UNIQUE KEY uniq_payment_merchant_reference (merchant_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            Schema::table($this->db, 'payment_events', "CREATE TABLE IF NOT EXISTS payment_events (
    provider_transaction_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    provider_order_id BIGINT UNSIGNED NOT NULL,
    order_id INT DEFAULT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    integration_id BIGINT UNSIGNED NOT NULL,
    outcome VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reconciliation_reason VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_event_review (reconciliation_reason, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            self::$schemaReady = true;
        }
    }

    public static function minorAmount(mixed $amount): ?int {
        $cents = Money::minor($amount);
        return $cents !== null && $cents > 0 ? $cents : null;
    }

    private static function initiationLockKey(int $orderId): string {
        return 'store-payment-' . substr(hash('sha256', DB_NAME . ':' . $orderId), 0, 40);
    }

    public function acquireInitiationLock(int $orderId): bool {
        $stmt = $this->db->prepare("SELECT GET_LOCK(?, 0)");
        $stmt->execute([self::initiationLockKey($orderId)]);
        return (int)$stmt->fetchColumn() === 1;
    }

    public function releaseInitiationLock(int $orderId): void {
        $stmt = $this->db->prepare("SELECT RELEASE_LOCK(?)");
        $stmt->execute([self::initiationLockKey($orderId)]);
    }

    public function prepareAttempt(int $orderId, int $userId, int $integrationId, bool $testMode): array|false {
        $orders = new Order();
        $this->db->beginTransaction();
        try {
            $order = $orders->lockById($orderId, $userId);
            $amount = $order ? self::minorAmount($order['total_price']) : null;
            if (!$order || !Order::isPaymentReservation($order) || Order::paymentExpiresAt($order) <= time()
                || $amount === null || Setting::orderCurrency($order) !== self::CURRENCY) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare("SELECT * FROM payment_attempts WHERE order_id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $attempt = $stmt->fetch();
            if (!$attempt) {
                $values = [$orderId, 'store-' . bin2hex(random_bytes(16)), $amount, self::CURRENCY,
                    $integrationId, (int)$testMode, Order::paymentExpiresAt($order)];
                $insert = $this->db->prepare("INSERT INTO payment_attempts (order_id, merchant_reference, amount_cents, currency, integration_id, test_mode, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $insert->execute($values);
                $stmt->execute([$orderId]);
                $attempt = $stmt->fetch();
            }

            if ((int)$attempt['amount_cents'] !== $amount || $attempt['currency'] !== self::CURRENCY
                || (int)$attempt['integration_id'] !== $integrationId || (bool)$attempt['test_mode'] !== $testMode
                || (int)$attempt['expires_at'] <= time()) {
                $this->db->rollBack();
                return false;
            }
            $this->db->commit();
            return ['order' => $order, 'attempt' => $attempt];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function bindProviderOrder(int $orderId, int $providerOrderId): bool {
        $stmt = $this->db->prepare("UPDATE payment_attempts SET provider_order_id = ? WHERE order_id = ? AND provider_order_id IS NULL");
        $stmt->execute([$providerOrderId, $orderId]);
        return $stmt->rowCount() === 1;
    }

    public function beginWalletRequest(int $orderId): bool {
        $this->db->beginTransaction();
        try {
            $order = (new Order())->lockById($orderId);
            if (!$order || !Order::isPaymentReservation($order) || Order::paymentExpiresAt($order) <= time()) {
                $this->db->rollBack();
                return false;
            }
            $stmt = $this->db->prepare("UPDATE payment_attempts SET wallet_started = 1 WHERE order_id = ? AND wallet_started = 0 AND expires_at > UNIX_TIMESTAMP()");
            $stmt->execute([$orderId]);
            $started = $stmt->rowCount() === 1;
            $this->db->commit();
            return $started;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function rememberRedirect(int $orderId, string $url): void {
        $stmt = $this->db->prepare("UPDATE payment_attempts SET redirect_url = ? WHERE order_id = ? AND expires_at > UNIX_TIMESTAMP()");
        $stmt->execute([$url, $orderId]);
    }

    private function findAttempt(int $providerOrderId): array|false {
        $stmt = $this->db->prepare("SELECT * FROM payment_attempts WHERE provider_order_id = ?");
        $stmt->execute([$providerOrderId]);
        return $stmt->fetch();
    }

    private static function matchesAttempt(array $event, array $attempt): bool {
        $expected = (int)$attempt['amount_cents'];
        $amountMatches = $event['outcome'] === 'reversal'
            ? $event['amount_cents'] > 0 && $event['amount_cents'] <= $expected
            : $event['amount_cents'] === $expected;
        return $amountMatches && $event['currency'] === self::CURRENCY && $event['currency'] === $attempt['currency']
            && $event['integration_id'] === (int)$attempt['integration_id']
            && ($event['test_mode'] ?? PAYMOB_TEST_MODE) === (bool)$attempt['test_mode'];
    }

    private static function matchesReceipt(array $receipt, array $event): bool {
        return (int)$receipt['provider_order_id'] === $event['provider_order_id']
            && (int)$receipt['amount_cents'] === $event['amount_cents']
            && $receipt['currency'] === $event['currency']
            && (int)$receipt['integration_id'] === $event['integration_id'];
    }

    public function hasRecordedOutcome(array $event): bool {
        $stmt = $this->db->prepare("SELECT * FROM payment_events WHERE provider_transaction_id = ?");
        $stmt->execute([$event['provider_transaction_id']]);
        $receipt = $stmt->fetch();
        if (!$receipt || !self::matchesReceipt($receipt, $event)) {
            return false;
        }

        return match ($event['outcome']) {
            'captured' => $receipt['outcome'] === 'captured' || $receipt['reconciliation_reason'] !== null,
            'failed' => in_array($receipt['outcome'], ['failed', 'captured'], true) || $receipt['reconciliation_reason'] !== null,
            'reversal' => $receipt['reconciliation_reason'] !== null,
            default => false,
        };
    }

    public function recordEvent(array $event): bool {
        $attempt = $this->findAttempt($event['provider_order_id']);
        if ($attempt && !self::matchesAttempt($event, $attempt)) {
            return false;
        }

        $orderId = $attempt ? (int)$attempt['order_id'] : null;
        $orders = new Order();
        $this->db->beginTransaction();
        try {
            $order = $orderId !== null ? $orders->lockById($orderId) : false;
            if ($order && (self::minorAmount($order['total_price']) !== (int)$attempt['amount_cents']
                || !in_array($order['payment_method'], Order::ONLINE_METHODS, true)
                || Setting::orderCurrency($order) !== $attempt['currency'])) {
                $this->db->rollBack();
                return false;
            }

            $transactionId = $event['provider_transaction_id'];
            $stmt = $this->db->prepare("INSERT INTO payment_events (provider_transaction_id, provider_order_id, order_id, amount_cents, currency, integration_id, outcome) VALUES (?, ?, ?, ?, ?, ?, 'pending') ON DUPLICATE KEY UPDATE provider_transaction_id = provider_transaction_id");
            $stmt->execute([$transactionId, $event['provider_order_id'], $orderId, $event['amount_cents'], $event['currency'], $event['integration_id']]);

            $stmt = $this->db->prepare("SELECT * FROM payment_events WHERE provider_transaction_id = ? FOR UPDATE");
            $stmt->execute([$transactionId]);
            $receipt = $stmt->fetch();
            if (!self::matchesReceipt($receipt, $event)
                || ($receipt['order_id'] !== null && (int)$receipt['order_id'] !== $orderId)) {
                $this->db->rollBack();
                return false;
            }

            $outcome = $receipt['outcome'];
            $reason = $receipt['reconciliation_reason'];
            if ($event['outcome'] === 'reversal') {
                $reason ??= 'reversal';
            } elseif ($event['outcome'] === 'failed' && $outcome === 'pending') {
                $outcome = 'failed';
            } elseif ($event['outcome'] === 'captured' && $reason === null && $outcome !== 'captured') {
                if (!$order) {
                    $reason = $attempt ? 'missing_order' : 'unmapped_order';
                } elseif (!Order::isPaymentReservation($order)) {
                    $reason = $order['payment_status'] === 'paid' ? 'extra_capture' : 'late_capture';
                } elseif (min(Order::paymentExpiresAt($order), (int)$attempt['expires_at']) <= time()) {
                    $orders->cancelPaymentReservation($order);
                    $reason = 'late_capture';
                } else {
                    $stmt = $this->db->prepare("UPDATE orders SET payment_status = 'paid', status = ?, user_hidden = 0, admin_hidden = 0, transaction_id = ? WHERE id = ?");
                    $stmt->execute([Order::REVIEW, (string)$transactionId, $orderId]);
                    OrderEmailOutbox::enqueue($this->db, $orderId, 'order_confirmed');
                    $outcome = 'captured';
                }
                if ($orderId !== null) {
                    $stmt = $this->db->prepare("UPDATE payment_attempts SET redirect_url = NULL WHERE order_id = ?");
                    $stmt->execute([$orderId]);
                }
            }

            $stmt = $this->db->prepare("UPDATE payment_events SET outcome = ?, reconciliation_reason = ?, order_id = ? WHERE provider_transaction_id = ?");
            $stmt->execute([$outcome, $reason, $orderId, $transactionId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function getCustomerResult(array $event, int $userId): array|null {
        $attempt = $this->findAttempt($event['provider_order_id']);
        if (!$attempt || !self::matchesAttempt($event, $attempt)) {
            return null;
        }

        $stmt = $this->db->prepare("SELECT orders.id, orders.payment_status, orders.status, payment_events.outcome, payment_events.reconciliation_reason FROM orders LEFT JOIN payment_events ON payment_events.order_id = orders.id AND payment_events.provider_order_id = ? AND payment_events.provider_transaction_id = ? WHERE orders.id = ? AND orders.user_id = ?");
        $stmt->execute([$event['provider_order_id'], $event['provider_transaction_id'], $attempt['order_id'], $userId]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }

        $status = match (true) {
            $order['reconciliation_reason'] !== null => 'reconciliation',
            $order['outcome'] === 'captured' && $order['payment_status'] === 'paid' => 'paid',
            $order['outcome'] === 'failed' || $order['status'] === Order::CANCELED => 'failed',
            default => 'pending',
        };
        return ['order_id' => (int)$order['id'], 'status' => $status];
    }

    public function getReconciliationEvents(?int $branch = null): array {
        $scope = $branch === null ? '' : ' AND EXISTS (SELECT 1 FROM orders WHERE id = payment_events.order_id AND branch_id = ?)';
        $stmt = $this->db->prepare('SELECT provider_transaction_id, provider_order_id, order_id, amount_cents, currency, reconciliation_reason, updated_at
            FROM payment_events WHERE reconciliation_reason IS NOT NULL' . $scope . ' ORDER BY updated_at DESC LIMIT 100');
        $stmt->execute($branch === null ? [] : [$branch]);
        return $stmt->fetchAll();
    }
}
