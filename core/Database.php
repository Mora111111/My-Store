<?php

class Database {
    private const HEALTH_TIMEOUT_SECONDS = 3;
    private static ?Database $instance = null;
    private PDO $connection;

    private function __construct() {
        try {
            [$dsn, $options] = self::connectionSettings();
        } catch (RuntimeException $error) {
            error_log($error->getMessage());
            throw $error;
        }

        $requiresTls = isset($options[PDO::MYSQL_ATTR_SSL_CA]);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $connection = self::connect($dsn, $options);
                if (stripos((string)$connection->getAttribute(PDO::ATTR_SERVER_VERSION), 'tidb') !== false) {
                    $connection->exec('SET SESSION tidb_enable_shared_lock_promotion = ON');
                }
                $this->connection = $connection;
                return;
            } catch (PDOException) {
                if (!$requiresTls && $attempt < 5) {
                    sleep(2);
                    continue;
                }
                $message = $requiresTls ? 'Verified database TLS connection failed.' : 'Database connection failed.';
                error_log($message);
                throw new RuntimeException($message);
            } catch (RuntimeException $error) {
                error_log($error->getMessage());
                throw $error;
            }
        }
    }

    public static function isHealthy(): bool {
        $previousTimeout = ini_set('mysqlnd.net_read_timeout', (string)self::HEALTH_TIMEOUT_SECONDS);
        if ($previousTimeout === false) {
            error_log('[healthz] Cannot set mysqlnd.net_read_timeout');
            return false;
        }

        try {
            [$dsn, $options] = self::connectionSettings();
            $options[PDO::ATTR_TIMEOUT] = self::HEALTH_TIMEOUT_SECONDS;
            if ((int)self::connect($dsn, $options)->query('SELECT 1')->fetchColumn() !== 1) {
                throw new RuntimeException('Database health query did not return 1.');
            }
            return true;
        } catch (Throwable $error) {
            $message = $error->getMessage();
            if (DB_PASS !== '') {
                $message = str_replace(DB_PASS, '[redacted]', $message);
            }
            error_log('[healthz] ' . str_replace(["\r", "\n"], ' ', $message));
            return false;
        } finally {
            ini_set('mysqlnd.net_read_timeout', $previousTimeout);
        }
    }

    private static function connect(string $dsn, array $options): PDO {
        $connection = @new PDO($dsn, DB_USER, DB_PASS, $options);
        if (isset($options[PDO::MYSQL_ATTR_SSL_CA]) && !self::hasTls($connection)) {
            throw new RuntimeException('Database connection did not negotiate TLS.');
        }
        return $connection;
    }

    private static function connectionSettings(): array {
        $host = strtolower(trim(DB_HOST));
        $port = filter_var(trim(DB_PORT) ?: '3306', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ((!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
            || $port === false || preg_match('/[;\x00-\x1f\x7f]/', DB_NAME)) {
            throw new RuntimeException('Invalid database host, port or database name.');
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ];
        $mode = strtolower(trim(DB_SSL_MODE)) ?: 'auto';
        $explicitCa = trim(DB_SSL_CA);
        if (!in_array($mode, ['auto', 'required', 'disabled'], true) || ($mode === 'disabled' && $explicitCa !== '')) {
            throw new RuntimeException('Invalid database TLS configuration.');
        }

        $local = in_array($host, ['localhost', '127.0.0.1', '::1', 'db'], true);
        if ($mode === 'required' || ($mode === 'auto' && (!$local || $explicitCa !== ''))) {
            if (!extension_loaded('openssl') || !defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                throw new RuntimeException('The PHP database driver cannot enforce verified TLS.');
            }
            $options[PDO::MYSQL_ATTR_SSL_CA] = self::certificateAuthority($explicitCa);
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        $dsnHost = str_contains($host, ':') ? '[' . $host . ']' : $host;
        return ["mysql:host=$dsnHost;port=$port;dbname=" . DB_NAME . ";charset=utf8mb4", $options];
    }

    private static function certificateAuthority(string $explicit): string {
        if ($explicit !== '') {
            if (!self::isCaBundle($explicit)) {
                throw new RuntimeException('DB_SSL_CA must be a readable PEM certificate bundle.');
            }
            return $explicit;
        }

        $locations = openssl_get_cert_locations();
        foreach ([$locations['ini_cafile'], $locations['default_cert_file'], '/etc/ssl/certs/ca-certificates.crt'] as $candidate) {
            if (self::isCaBundle($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('A readable CA bundle is required for database TLS.');
    }

    private static function isCaBundle(string $path): bool {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return false;
        }
        $pem = @file_get_contents($path, false, null, 0, 4194305);
        return is_string($pem) && strlen($pem) <= 4194304
            && preg_match('/-----BEGIN CERTIFICATE-----[\s\S]+?-----END CERTIFICATE-----/', $pem, $certificate)
            && @openssl_x509_read($certificate[0]) !== false;
    }

    private static function hasTls(PDO $db): bool {
        $cipher = $db->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
        return is_string($cipher[1] ?? null) && $cipher[1] !== '';
    }

    public static function getInstance(): Database {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getConnection(): PDO {
        return $this->connection;
    }
}
