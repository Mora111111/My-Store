<?php

final class PasswordRecovery {
    private PDO $db;
    private const ELIGIBLE = "u.role = 'user' AND u.is_banned = 0 AND u.email <> ?
        AND (u.email_verified_at IS NOT NULL OR u.google_subject IS NOT NULL)";
    public const FULL_ADMIN = "u.role = 'admin' AND u.is_banned = 0 AND u.admin_permissions IS NULL";

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        User::ensureSecuritySchema($this->db);
        self::ensureSchema($this->db);
    }

    public static function ensureSchema(PDO $db): void {
        Schema::table($db, 'password_reset_tokens', "CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_version BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_password_reset_token (token_hash),
    KEY idx_password_reset_user_expiry (user_id, expires_at),
    KEY idx_password_reset_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        Schema::columns($db, 'password_reset_tokens', ['purpose' => "VARCHAR(20) NOT NULL DEFAULT 'recovery'"]);
        Schema::table($db, 'password_reset_requests', "CREATE TABLE IF NOT EXISTS password_reset_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    session_version BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    public static function available(): bool {
        return Mailer::canSend() && str_starts_with(strtolower(BASE_URL), 'https://');
    }

    public static function token(mixed $value): ?string {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) ? $value : null;
    }

    public function queue(string $email): void {
        $eligible = self::ELIGIBLE;
        $stmt = $this->db->prepare("INSERT INTO password_reset_requests (user_id, session_version)
            SELECT u.id, u.session_version FROM (SELECT ? AS email) AS request
            LEFT JOIN elogin AS u ON u.email = request.email AND $eligible");
        $stmt->execute([$email, OWNER_EMAIL]);
    }

    public function next(): ?array {
        $this->db->beginTransaction();
        try {
            $request = $this->db->query("SELECT id, user_id, session_version,
                created_at > NOW() - INTERVAL 30 MINUTE AS current_request
                FROM password_reset_requests ORDER BY id LIMIT 1 FOR UPDATE")->fetch();
            if (!$request) {
                $this->db->commit();
                return null;
            }
            $this->db->prepare('DELETE FROM password_reset_requests WHERE id = ?')->execute([$request['id']]);
            $this->db->commit();
            return $request;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function issue(array $request): ?array {
        if (empty($request['user_id']) || empty($request['current_request'])) {
            return null;
        }

        $eligible = self::ELIGIBLE;
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT u.id, u.email, u.preferred_lang, u.session_version FROM elogin AS u
                WHERE u.id = ? AND u.session_version = ? AND $eligible FOR UPDATE");
            $stmt->execute([$request['user_id'], $request['session_version'], OWNER_EMAIL]);
            $user = $stmt->fetch();
            if (!$user) {
                $this->db->rollBack();
                return null;
            }
            $delivery = $this->issueToken($user, false);
            $this->db->commit();
            return $user + $delivery;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function issueAdminSetup(int $userId, string $version, string $email): ?array {
        $eligible = self::FULL_ADMIN;
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT u.id, u.session_version FROM elogin AS u
                WHERE u.id = ? AND u.session_version = ? AND u.email = ? AND $eligible FOR UPDATE");
            $stmt->execute([$userId, $version, $email]);
            $user = $stmt->fetch();
            $delivery = $user ? $this->issueToken($user, true) : null;
            $this->db->commit();
            return $delivery;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function issueToken(array $user, bool $adminSetup): array {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->db->prepare('INSERT INTO password_reset_tokens (user_id, session_version, token_hash, expires_at, purpose)
            VALUES (?, ?, ?, TIMESTAMPADD(MINUTE, ?, UTC_TIMESTAMP()), ?)');
        $stmt->execute([
            $user['id'], $user['session_version'], hash('sha256', $token),
            $adminSetup ? 1440 : 30, $adminSetup ? 'admin_setup' : 'recovery',
        ]);
        return ['token' => $token, 'reset_id' => (int)$this->db->lastInsertId()];
    }

    public function discard(int $id): void {
        $this->db->prepare('DELETE FROM password_reset_tokens WHERE id = ? AND used_at IS NULL')->execute([$id]);
    }

    public function prune(): void {
        $this->db->exec('DELETE FROM password_reset_tokens WHERE expires_at <= UTC_TIMESTAMP() LIMIT 500');
    }

    public function consume(string $token, string $password, bool $adminSetup = false): bool {
        $hash = hash('sha256', $token);
        $purpose = $adminSetup ? 'admin_setup' : 'recovery';
        $lookup = $this->db->prepare('SELECT user_id FROM password_reset_tokens
            WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()');
        $lookup->execute([$hash, $purpose]);
        $userId = $lookup->fetchColumn();
        if ($userId === false) {
            return false;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $users = new User();
        $this->db->beginTransaction();
        try {
            $eligible = $adminSetup ? self::FULL_ADMIN : self::ELIGIBLE;
            $user = $this->db->prepare("SELECT u.session_version FROM elogin AS u WHERE u.id = ? AND $eligible FOR UPDATE");
            $user->execute($adminSetup ? [$userId] : [$userId, OWNER_EMAIL]);
            $version = $user->fetchColumn();
            if ($version === false) {
                $this->db->rollBack();
                return false;
            }

            $claim = $this->db->prepare('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP()
                WHERE token_hash = ? AND user_id = ? AND session_version = ? AND purpose = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()');
            $claim->execute([$hash, $userId, $version, $purpose]);
            if ($claim->rowCount() !== 1 || !$users->updatePassword((int)$userId, $passwordHash, (int)$version)) {
                $this->db->rollBack();
                return false;
            }
            $this->db->prepare('UPDATE elogin SET failed_attempts = 0, lockout_until = NULL WHERE id = ?')->execute([$userId]);
            $this->db->prepare('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}
