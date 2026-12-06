<?php

final class SecurityBudget {
    public static function consume(string $scope, string $actor, int $limit, int $window): bool {
        $db = Database::getInstance()->getConnection();
        Schema::table($db, 'security_budgets', "CREATE TABLE IF NOT EXISTS security_budgets (
    scope VARCHAR(32) NOT NULL,
    actor CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    period BIGINT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 1,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (scope, actor, period),
    KEY idx_security_budget_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        $period = intdiv(time(), $window);
        if (random_int(1, 100) === 1) {
            $db->prepare('DELETE FROM security_budgets WHERE expires_at <= ? LIMIT 200')->execute([time()]);
        }
        $stmt = $db->prepare('INSERT INTO security_budgets (scope, actor, period, hits, expires_at) VALUES (?, ?, ?, 1, ?)
            ON DUPLICATE KEY UPDATE hits = IF(hits < ?, hits + 1, hits)');
        $stmt->execute([$scope, hash('sha256', $actor), $period, ($period + 1) * $window, $limit]);
        return $stmt->rowCount() > 0;
    }
}
