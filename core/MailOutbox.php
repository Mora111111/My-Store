<?php

final class MailOutbox {
    private const MAX_ATTEMPTS = 3;
    private const TABLES = ['order_email_outbox', 'subscription_notices'];

    public static function process(PDO $db, string $table, string $lockPrefix, callable $deliver, ?int $noticeId = null): array {
        if (!in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException('Unknown email outbox.');
        }
        $counts = ['sent' => 0, 'retried' => 0, 'failed' => 0, 'cancelled' => 0];
        $key = $lockPrefix . ':' . substr(hash('sha256', DB_NAME), 0, 40);
        $lock = $db->prepare('SELECT GET_LOCK(?, ?)');
        $lock->execute([$key, $noticeId === null ? 0 : 30]);
        if ((int)$lock->fetchColumn() !== 1) {
            return $counts;
        }

        try {
            $filter = $noticeId === null ? '' : ' AND id = ?';
            $queue = $db->prepare("SELECT * FROM $table WHERE status = 'pending'
                AND scheduled_at <= UTC_TIMESTAMP()$filter ORDER BY scheduled_at, id LIMIT 10");
            $queue->execute($noticeId === null ? [] : [$noticeId]);
            $rows = $queue->fetchAll();
            $finish = $db->prepare("UPDATE $table SET status = ?, attempts = ?, last_error = NULL,
                sent_at = CASE WHEN ? = 'sent' THEN UTC_TIMESTAMP() ELSE NULL END WHERE id = ?");
            $retry = $db->prepare("UPDATE $table SET status = ?, attempts = ?, last_error = ?,
                scheduled_at = TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()) WHERE id = ?");
            foreach ($rows as $row) {
                $attempts = (int)$row['attempts'] + 1;
                try {
                    $delivered = $deliver($row);
                } catch (Throwable) {
                    $delivered = false;
                }
                if ($delivered !== false) {
                    $status = $delivered === true ? 'sent' : 'cancelled';
                    $finish->execute([$status, $attempts, $status, $row['id']]);
                    $counts[$status]++;
                    continue;
                }
                $status = $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending';
                $retry->execute([$status, $attempts, 'SMTP delivery failed', 60 * (2 ** ($attempts - 1)), $row['id']]);
                $counts[$status === 'failed' ? 'failed' : 'retried']++;
            }
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
        }
        return $counts;
    }
}
