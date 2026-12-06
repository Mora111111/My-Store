<?php

final class ShippingZone {
    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? Database::getInstance()->getConnection();
    }

    public function all(): array {
        return $this->rows();
    }

    public function active(): array {
        return $this->rows(' WHERE is_active = 1');
    }

    public function findActiveById(int $id, bool $lock = false): ?array {
        $stmt = $this->db->prepare('SELECT * FROM shipping_zones WHERE id = ? AND is_active = 1' . ($lock ? ' LOCK IN SHARE MODE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function resolve(mixed $raw, bool $lock = false): ?array {
        if ($raw === null || $raw === '') {
            return $this->rows(' WHERE is_active = 1', ' LIMIT 1' . ($lock ? ' LOCK IN SHARE MODE' : ''))[0] ?? null;
        }
        $id = Money::positiveInteger($raw, 2147483647);
        return ($id === null ? null : $this->findActiveById($id, $lock)) ?? throw new DomainException('shipping_zone_invalid');
    }

    public function create(array $input): int {
        $this->db->prepare('INSERT INTO shipping_zones (name_ar, name_en, shipping_cost, free_shipping_threshold, sort_order) VALUES (?, ?, ?, ?, ?)')
            ->execute(self::values($input));
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $input): bool {
        return $this->change('UPDATE shipping_zones SET name_ar = ?, name_en = ?, shipping_cost = ?, free_shipping_threshold = ?, sort_order = ? WHERE id = ?',
            [...self::values($input), $id]);
    }

    public function toggle(int $id): bool {
        return $this->change('UPDATE shipping_zones SET is_active = NOT is_active WHERE id = ?', [$id]);
    }

    public function delete(int $id): bool {
        return $this->change('DELETE FROM shipping_zones WHERE id = ?', [$id]);
    }

    public static function threshold(mixed $value): ?string {
        if ($value === null || $value === '') {
            return null;
        }
        $amount = Money::minor($value) ?? throw new InvalidArgumentException('shipping_threshold_invalid');
        return Money::decimal($amount);
    }

    public static function label(array $zone, ?string $locale = null): string {
        return $zone['name_' . ($locale ?? Setting::locale())];
    }

    private function rows(string $where = '', string $suffix = ''): array {
        return $this->db->query('SELECT * FROM shipping_zones' . $where . ' ORDER BY sort_order, id' . $suffix)->fetchAll();
    }

    private function change(string $sql, array $params): bool {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() === 1;
    }

    private static function values(array $input): array {
        $names = [];
        foreach (['ar', 'en'] as $locale) {
            $name = RequestContext::formText($input['name_' . $locale] ?? null, 120);
            if ($name === null || strpbrk($name, '<>') !== false) {
                throw new InvalidArgumentException('shipping_zone_invalid');
            }
            $names[] = $name;
        }
        $cost = Money::minor($input['shipping_cost'] ?? null, Money::CATALOG_MAX);
        $sort = filter_var($input['sort_order'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($cost === null || $sort === false) {
            throw new InvalidArgumentException('shipping_zone_invalid');
        }
        return [...$names, Money::decimal($cost), self::threshold($input['free_shipping_threshold'] ?? null), $sort];
    }
}
