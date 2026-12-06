<?php
class Notification {
    private const RETURN_LINK_PATTERN = '^(/admin/returns|/my-orders/returns?)([/?#]|$)|^/my-orders([?]([^#]*&)?(return(_id)?=|tab=returns(&|#|$))|#returns?([/?]|$))';
    private const RETURN_CODE_PATTERN = '^RET-[0-9A-F]{20}$';
    private static bool $tableChecked = false;
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function ensureTableExists(): void {
        if (self::$tableChecked) {
            return;
        }

        Schema::table($this->db, 'notifications', "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(50) NOT NULL DEFAULT 'order',
            reference_id INT DEFAULT NULL,
            title_ar VARCHAR(255) NOT NULL,
            title_en VARCHAR(255) NOT NULL,
            message_ar TEXT DEFAULT NULL,
            message_en TEXT DEFAULT NULL,
            link VARCHAR(255) DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_notif_user_read (user_id, is_read, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        self::$tableChecked = true;
    }

    public function create(int $userId, string $type, ?int $referenceId, string $titleAr, string $titleEn, string $messageAr, string $messageEn, string $link): bool {
        $this->ensureTableExists();
        $stmt = $this->db->prepare("INSERT INTO notifications (user_id, type, reference_id, title_ar, title_en, message_ar, message_en, link) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        return $stmt->execute([$userId, $type, $referenceId, $titleAr, $titleEn, $messageAr, $messageEn, $link]);
    }

    public function getRecentForUser(int $userId, int $limit = 15): array {
        $this->ensureTableExists();
        [$filter, $values] = self::scope();
        $stmt = $this->db->prepare("SELECT * FROM notifications WHERE user_id = ?$filter ORDER BY created_at DESC, id DESC LIMIT ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        foreach ($values as $index => $value) {
            $stmt->bindValue($index + 2, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(count($values) + 2, max(0, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUnreadCount(int $userId): int {
        $this->ensureTableExists();
        [$filter, $values] = self::scope();
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0$filter");
        $stmt->execute([$userId, ...$values]);
        return (int)$stmt->fetchColumn();
    }

    public function markAsRead(int $notificationId, int $userId): bool {
        [$filter, $values] = self::scope();
        if ($filter !== '') {
            $this->ensureTableExists();
            $visible = $this->db->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND id = ?$filter");
            $visible->execute([$userId, $notificationId, ...$values]);
            if ($visible->fetchColumn() === false) {
                return false;
            }
        }
        return $this->markUnread($userId, ' AND id = ?', [$notificationId]);
    }

    public function markAllAsRead(int $userId): bool {
        return $this->markUnread($userId);
    }

    public function markByReferenceAsRead(int $userId, string $type, ?int $referenceId = null): bool {
        return $referenceId === null
            ? $this->markUnread($userId, ' AND type = ?', [$type])
            : $this->markUnread($userId, ' AND type = ? AND reference_id = ?', [$type, $referenceId]);
    }

    private function markUnread(int $userId, string $filter = '', array $parameters = []): bool {
        $this->ensureTableExists();
        [$scope, $values] = self::scope();
        $stmt = $this->db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0$filter$scope");
        return $stmt->execute([$userId, ...$parameters, ...$values]);
    }

    private static function scope(): array {
        $types = AdminAccess::notificationTypes();
        $values = $types ?? [];
        $filter = '';
        if ($types !== null) {
            $filter = $types ? ' AND type IN (' . implode(', ', array_fill(0, count($types), '?')) . ')' : ' AND 1 = 0';
            $branch = AdminAccess::branchId(requireMultiBranch: false);
            if ($branch !== null && in_array('order', $types, true)) {
                $filter .= " AND (type <> 'order' OR EXISTS (SELECT 1 FROM orders WHERE id = notifications.reference_id AND branch_id = ?))";
                $values[] = $branch;
            }
        }
        if (!Plan::hasFeature('returns_refunds')) {
            $filter .= " AND NOT (type IN ('return', 'return_request', 'refund') OR COALESCE(link, '') REGEXP ?
                OR (type = 'order' AND COALESCE(link, '') = '/my-orders' AND COALESCE(message_en, '') REGEXP ?))";
            array_push($values, self::RETURN_LINK_PATTERN, self::RETURN_CODE_PATTERN);
        }
        return [$filter, $values];
    }
}
