<?php

class Coupon {
    private const ELIGIBLE = 'status = 1 AND (expires_at IS NULL OR expires_at > ?) AND (max_uses IS NULL OR used_count < max_uses)';
    private PDO $db;
    private static bool $schemaReady = false;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        if (!self::$schemaReady) {
            Schema::columns($this->db, 'coupons', [
                'expires_at' => 'BIGINT UNSIGNED DEFAULT NULL',
                'max_uses' => 'INT UNSIGNED DEFAULT NULL',
                'used_count' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            ]);
            self::$schemaReady = true;
        }
    }

    public static function code(mixed $value): ?string {
        $value = is_string($value) ? trim($value) : '';
        return $value !== '' && strlen($value) <= 100 && !preg_match('/[\x00-\x20\x7f]/', $value) ? strtoupper($value) : null;
    }

    public function getAll(): array {
        return $this->db->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
    }

    public function create(array $data): bool {
        $code = self::code($data['code'] ?? null);
        $type = $data['discount_type'] ?? null;
        $value = Money::minor($data['discount_value'] ?? null, Money::CATALOG_MAX);
        $target = $data['target_type'] ?? null;
        $product = $target === 'specific_product' ? Money::positiveInteger($data['target_product_id'] ?? null, 2147483647) : null;
        $max = $data['max_uses'] ?? null;
        $limit = $max === null || $max === '' ? null : Money::positiveInteger($max, 1000000);
        $expiry = self::parseExpiry($data);
        $mode = $data['show_strikethrough'] ?? '0';
        if ($code === null || !in_array($type, ['percentage', 'fixed'], true) || $value === null || $value === 0
            || ($type === 'percentage' && $value > 10000) || !in_array($target, ['all', 'specific_product'], true)
            || ($target === 'specific_product' && ($product === null || !(new Product())->findById($product)))
            || ($max !== null && $max !== '' && $limit === null) || $expiry === false
            || ($expiry !== null && $expiry <= time()) || !in_array($mode, ['0', '1', 0, 1], true)) {
            return false;
        }
        $stmt = $this->db->prepare('INSERT INTO coupons (code, discount_type, discount_value, target_type, target_product_id, show_strikethrough, status, expires_at, max_uses) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)');
        return $stmt->execute([$code, $type, Money::decimal($value), $target, $product, (int)$mode, $expiry, $limit]);
    }

    private static function parseExpiry(array $data): int|false|null {
        if (array_key_exists('expires_date', $data) || array_key_exists('expires_time', $data)) {
            $day = $data['expires_date'] ?? '';
            $clock = $data['expires_time'] ?? '';
            if (!is_string($day) || !is_string($clock)) {
                return false;
            }
            if ($day === '') {
                return $clock === '' ? null : false;
            }
            $value = $day . 'T' . ($clock === '' ? '23:59' : $clock);
            $timezone = date_default_timezone_get();
        } else {
            $value = $data['expires_at'] ?? '';
            $timezone = 'UTC';
            if ($value === '') {
                return null;
            }
        }

        $format = 'Y-m-d\TH:i';
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone($timezone));
        return $date && $date->format($format) === $value ? $date->getTimestamp() : false;
    }

    public function delete(int $id): bool {
        $stmt = $this->db->prepare('DELETE FROM coupons WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    public function toggleStatus(int $id, int $currentStatus): bool {
        $stmt = $this->db->prepare('UPDATE coupons SET status = ? WHERE id = ? AND status = ?');
        $stmt->execute([$currentStatus ? 0 : 1, $id, $currentStatus ? 1 : 0]);
        return $stmt->rowCount() === 1;
    }

    public static function runtimeState(array $coupon, ?int $now = null): string {
        if ($coupon['expires_at'] !== null && (int)$coupon['expires_at'] <= ($now ?? time())) {
            return 'expired';
        }
        if ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
            return 'exhausted';
        }
        return (int)$coupon['status'] === 1 ? 'active' : 'disabled';
    }

    public static function matchesProduct(array $coupon, int $productId): bool {
        return $coupon['target_type'] === 'all'
            || ($coupon['target_type'] === 'specific_product' && (int)$coupon['target_product_id'] === $productId);
    }

    public function getActiveStrikethroughCoupons(): array {
        return Setting::isFeatureEnabled('coupons') ? $this->pricingOffers(null, false) : [];
    }

    public function countRuntimeActive(): int {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM coupons WHERE ' . self::ELIGIBLE);
        $stmt->execute([time()]);
        return (int)$stmt->fetchColumn();
    }

    public function pricingOffers(?string $code, bool $lock, array $restoring = []): array {
        if ($lock && !$this->db->inTransaction()) {
            throw new LogicException('Coupon eligibility requires a checkout transaction');
        }
        $sql = 'SELECT * FROM coupons WHERE (show_strikethrough = 1 AND ' . self::ELIGIBLE
            . ') OR (show_strikethrough = 0 AND code = ?)';
        if ($restoring) {
            $sql .= ' OR (show_strikethrough = 1 AND id IN (' . implode(', ', array_fill(0, count($restoring), '?')) . '))';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY id' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([time(), $code, ...$restoring]);
        $offers = $stmt->fetchAll();
        usort($offers, static fn(array $a, array $b): int =>
            (($a['discount_type'] === 'fixed') <=> ($b['discount_type'] === 'fixed'))
            ?: ($b['discount_value'] <=> $a['discount_value']) ?: ($a['id'] <=> $b['id']));
        return $offers;
    }

    public static function applyToPrice(array $coupon, int $price): int {
        $amount = Money::minor($coupon['discount_value'], Money::CATALOG_MAX);
        if ($amount === null || $amount === 0) {
            return $price;
        }
        if ($coupon['discount_type'] === 'percentage' && $amount <= 10000) {
            return intdiv($price * (10000 - $amount) + 5000, 10000);
        }
        return $coupon['discount_type'] === 'fixed' ? max(0, $price - $amount) : $price;
    }

    public function redeem(int $id): bool {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Coupon redemption requires a checkout transaction');
        }
        $stmt = $this->db->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ? AND ' . self::ELIGIBLE);
        $stmt->execute([$id, time()]);
        return $stmt->rowCount() === 1;
    }

    public function hasGuestRedemption(string $phone, string $code): bool {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Guest redemption requires a checkout transaction');
        }
        $stmt = $this->db->prepare("SELECT id FROM orders WHERE user_id IS NULL AND phone = ? AND coupon_code = ?
            AND coupon_usage_restored = 0 AND channel = 'online' LIMIT 1 FOR UPDATE");
        $stmt->execute([$phone, $code]);
        return $stmt->fetchColumn() !== false;
    }

    public function restoreUsage(array $ids): void {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Coupon restoration requires an order transaction');
        }
        $stmt = $this->db->prepare('UPDATE coupons SET used_count = GREATEST(CAST(used_count AS SIGNED) - 1, 0) WHERE id = ?');
        sort($ids, SORT_NUMERIC);
        foreach (array_unique($ids) as $id) {
            $stmt->execute([$id]);
        }
    }
}
