<?php

final class AuditLog {
    public const ENTITIES = ['product', 'category', 'order', 'coupon', 'user', 'branch', 'settings', 'shipping_zone', 'shift'];

    public static function record(string $action, string $entityType, ?int $entityId = null, array $details = [], ?int $branchId = null): void {
        try {
            $actor = (int)Session::get('user_id');
            if ($actor <= 0 || Session::get('user_role') !== 'admin' || (!Plan::hasFeature('audit_log')
                    && !self::isPosAction($action)
                    && !self::isReturnAction($action)
                    && !(Plan::hasFeature('bulk_import') && $action === 'product.bulk_import')
                    && !(Plan::hasFeature('product_variants') && str_starts_with($action, 'variant.')))
                || !in_array($entityType, self::ENTITIES, true)
                || !preg_match('/^[a-z_]+\.[a-z_]+$/D', $action) || strlen($action) > 80) {
                return;
            }
            $details = self::allowedDetails($details);
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare('INSERT INTO admin_audit_logs
                (actor_id, actor_name, actor_email, action, entity_type, entity_id, branch_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                $actor, mb_substr((string)Session::get('user_name'), 0, 150), mb_substr((string)Session::get('user_email'), 0, 255),
                $action, $entityType, $entityId, $branchId ?? AdminAccess::branchId(),
                $details ? json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, RequestContext::clientIp(),
            ]);
        } catch (Throwable $error) {
            if ($action === 'product.bulk_import' || self::isPosAction($action) || self::isReturnAction($action)) {
                throw $error;
            }
            error_log('Admin audit entry could not be saved.');
        }
    }

    private static function isPosAction(string $action): bool {
        return Plan::hasFeature('pos_accounting') && ($action === 'pos.sale' || str_starts_with($action, 'shift.'));
    }

    private static function isReturnAction(string $action): bool {
        return Plan::hasFeature('returns_refunds') && in_array($action, ['return.reject', 'return.complete', 'return.direct'], true);
    }

    public static function list(array $filters, int $page, int $perPage = 25): array {
        $where = [];
        $params = [];
        foreach (self::normalizeFilters($filters) as $column => $value) {
            $where[] = $column . ' = ?';
            $params[] = $value;
        }
        $where = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $db = Database::getInstance()->getConnection();
        $count = $db->prepare('SELECT COUNT(*) FROM admin_audit_logs' . $where);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $stmt = $db->prepare('SELECT * FROM admin_audit_logs' . $where . ' ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
        foreach ([...$params, $perPage, ($page - 1) * $perPage] as $index => $value) {
            $stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return ['rows' => $stmt->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    public static function normalizeFilters(array $input): array {
        $filters = [
            'actor_id' => Money::positiveInteger($input['actor_id'] ?? null, 2147483647),
            'branch_id' => Money::positiveInteger($input['branch_id'] ?? null, 2147483647),
            'entity_type' => in_array($input['entity_type'] ?? null, self::ENTITIES, true) ? $input['entity_type'] : null,
        ];
        return array_filter($filters, static fn($value): bool => $value !== null);
    }

    private static function allowedDetails(array $details): array {
        return array_filter($details, static fn(mixed $value, string|int $key): bool => match ($key) {
            'status' => in_array($value, [Order::REVIEW, Order::SHIPPED, Order::COMPLETED, Order::CANCELED], true),
            'role' => in_array($value, ['admin', 'user'], true),
            'active', 'banned', 'scoped' => is_bool($value),
            'product_count' => is_int($value) && $value >= 1 && $value <= ProductImport::MAX_ROWS,
            'return_code' => is_string($value) && preg_match('/^RET-[0-9A-F]{20}$/D', $value) === 1,
            'field_count' => is_int($value) && $value >= 0 && $value <= 100,
            default => false,
        }, ARRAY_FILTER_USE_BOTH);
    }
}
