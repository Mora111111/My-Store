<?php

class AiUsage {
    private static bool $tableChecked = false;
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->ensureTableExists();
    }

    private function ensureTableExists(): void {
        if (self::$tableChecked) {
            return;
        }

        self::$tableChecked = true;
        try {
            Schema::table($this->db, 'ai_usage', "CREATE TABLE IF NOT EXISTS ai_usage (
                id INT AUTO_INCREMENT PRIMARY KEY,
                scope VARCHAR(32) NOT NULL,
                period_key VARCHAR(16) NOT NULL,
                usage_count INT NOT NULL DEFAULT 0,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_ai_usage_scope_period (scope, period_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (Throwable $e) {
            error_log('AI usage table initialization failed');
        }
    }

    public function canConsume(string $scope, int $limit): bool {
        return $this->getCount($scope) < $this->limit($scope, $limit);
    }

    public function consume(string $scope, int $limit): bool {
        $period = $this->periodKey($scope);
        $threshold = $this->limit($scope, $limit);
        $stmt = $this->db->prepare('INSERT INTO ai_usage (scope, period_key, usage_count) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE usage_count = IF(usage_count < ?, usage_count + 1, usage_count)');
        if (!$stmt->execute([$scope, $period, $threshold])) {
            return false;
        }
        return $stmt->rowCount() > 0;
    }

    private function limit(string $scope, int $configured): int {
        return $configured > 0 ? $configured : ($scope === 'admin' ? 500 : 2000);
    }

    public function getCount(string $scope): int {
        $stmt = $this->db->prepare('SELECT usage_count FROM ai_usage WHERE scope = ? AND period_key = ?');
        $stmt->execute([$scope, $this->periodKey($scope)]);
        return (int)$stmt->fetchColumn();
    }

    private function periodKey(string $scope): string {
        return match ($scope) {
            'admin' => date('Y-m'),
            'chat' => date('Y-m-d'),
            default => throw new InvalidArgumentException('Invalid AI usage scope'),
        };
    }
}
