<?php

final class GoogleAuthenticator {
    public static function checkCode(string $secret, string $code): bool {
        return self::matchingStep($secret, $code) !== null;
    }

    public static function consume(string $secret, mixed $code, int $actor): bool {
        if ($actor <= 0 || !SecurityBudget::consume('admin-totp', (string)$actor, 5, 300)) {
            return false;
        }

        $step = is_string($code) ? self::matchingStep($secret, $code) : null;
        $binary = self::decodeSecret($secret);
        if ($step === null || $binary === null) {
            return false;
        }

        $db = Database::getInstance()->getConnection();
        Schema::table($db, 'admin_totp_steps', "CREATE TABLE IF NOT EXISTS admin_totp_steps (
    secret_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    last_step BIGINT UNSIGNED NOT NULL,
    admin_id INT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        $stmt = $db->prepare('INSERT INTO admin_totp_steps (secret_key, last_step, admin_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE admin_id = IF(last_step < VALUES(last_step), VALUES(admin_id), admin_id),
            last_step = GREATEST(last_step, VALUES(last_step))');
        $stmt->execute([hash('sha256', $binary), $step, $actor]);
        return $stmt->rowCount() > 0;
    }

    private static function matchingStep(string $secret, string $code): ?int {
        $binary = self::decodeSecret($secret);
        if ($binary === null || !preg_match('/^[0-9]{6}$/D', $code)) {
            return null;
        }

        $step = intdiv(time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if (hash_equals(self::calculate($binary, $candidate), $code)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function decodeSecret(string $secret): ?string {
        $secret = strtoupper($secret);
        if (!preg_match('/^[A-Z2-7]{16,128}={0,6}$/D', $secret)) {
            return null;
        }
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $value = 0;
        $bits = 0;
        $binary = '';
        foreach (str_split(rtrim($secret, '=')) as $letter) {
            $value = ($value << 5) | strpos($alphabet, $letter);
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $binary .= chr($value >> $bits);
                $value &= (1 << $bits) - 1;
            }
        }
        return $value === 0 ? $binary : null;
    }

    private static function getCode(string $secret, int $step): string {
        return self::calculate(self::decodeSecret($secret) ?? '', $step);
    }

    private static function calculate(string $binary, int $step): string {
        $digest = hash_hmac('sha1', pack('J', $step), $binary, true);
        $offset = ord($digest[19]) & 15;
        $value = unpack('N', substr($digest, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
