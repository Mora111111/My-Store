<?php

$readEnvironment = static function (string $key): ?string {
    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    $value = $_ENV[$key] ?? null;
    return is_string($value) ? $value : null;
};

$envFile = __DIR__ . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        if (!preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/D', $line, $parts)) {
            continue;
        }

        [, $key, $value] = $parts;
        if ($readEnvironment($key) !== null) {
            continue;
        }

        $value = trim($value);
        if (str_starts_with($value, '"')) {
            if (!preg_match('~^"((?:[^"\\\\]|\\\\.)*)"\s*(?:#.*)?$~D', $value, $quoted)) {
                continue;
            }
            $value = strtr($quoted[1], ['\"' => '"', '\\\\' => '\\']);
        } elseif (str_starts_with($value, "'")) {
            if (!preg_match("~^'([^']*)'\s*(?:#.*)?$~D", $value, $quoted)) {
                continue;
            }
            $value = $quoted[1];
        } else {
            $value = rtrim(preg_replace('/(?:^|\s+)#.*$/', '', $value));
        }

        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}

$envString = static fn(string $key, string $default = ''): string => $readEnvironment($key) ?? $default;
$envBool = static fn(string $key): bool => filter_var($envString($key), FILTER_VALIDATE_BOOLEAN);
$envInt = static function (string $key, int $default = 0) use ($envString): int {
    $value = filter_var($envString($key), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 2147483647],
    ]);
    return $value === false ? $default : $value;
};

define('DB_HOST', $envString('DB_HOST', 'localhost'));
define('DB_PORT', $envString('DB_PORT', '3306'));
define('DB_USER', $envString('DB_USER'));
define('DB_PASS', $envString('DB_PASS'));
define('DB_NAME', $envString('DB_NAME'));
define('DB_SSL_MODE', $envString('DB_SSL_MODE', 'auto'));
define('DB_SSL_CA', $envString('DB_SSL_CA'));
define('BACKUP_ALLOWED_ROOTS', $envString('BACKUP_ALLOWED_ROOTS'));
define('DB_RUNTIME_DDL', $envString('DB_RUNTIME_DDL', 'true') === 'true');
define('TRUSTED_PROXY_IPS', array_filter(array_map('trim', explode(',', $envString('TRUSTED_PROXY_IPS')))));
define('SESSION_COOKIE_SECURE', $envBool('SESSION_COOKIE_SECURE'));
define('ANALYTICS_KEY', $envString('ANALYTICS_KEY'));

$baseUrl = trim($envString('BASE_URL'));
$baseParts = parse_url($baseUrl);
$validBaseUrl = filter_var($baseUrl, FILTER_VALIDATE_URL)
    && in_array(strtolower($baseParts['scheme'] ?? ''), ['http', 'https'], true)
    && !isset($baseParts['user']) && !isset($baseParts['pass'])
    && !isset($baseParts['query']) && !isset($baseParts['fragment'])
    && !strpbrk($baseUrl, "'\"\\<>");
define('BASE_URL', $validBaseUrl ? rtrim($baseUrl, '/') . '/' : '/');

define('OWNER_EMAIL', strtolower(trim($envString('OWNER_EMAIL'))));
define('ADMIN_OTP_SECRET', trim($envString('ADMIN_OTP_SECRET')));
define('TURNSTILE_REQUIRED', !in_array(strtolower(trim($envString('TURNSTILE_REQUIRED', 'true'))), ['0', 'false', 'off', 'no'], true));
define('TURNSTILE_SITE_KEY', trim($envString('TURNSTILE_SITE_KEY')));
define('TURNSTILE_SECRET_KEY', trim($envString('TURNSTILE_SECRET_KEY')));
define('PAYMOB_TEST_MODE', $envBool('PAYMOB_TEST_MODE'));
$paymobPrefix = PAYMOB_TEST_MODE ? 'PAYMOB_TEST_' : 'PAYMOB_';
$paymobApiKey = trim($envString($paymobPrefix . 'API_KEY'));
$paymobHmac = trim($envString($paymobPrefix . 'HMAC_SECRET'));
$paymobCard = $envInt($paymobPrefix . 'CARD_INTEGRATION_ID');
$paymobWallet = $envInt($paymobPrefix . 'WALLET_INTEGRATION_ID');
$paymobIframe = $envInt($paymobPrefix . 'IFRAME_ID');
$liveIntegrations = array_filter([$envInt('PAYMOB_CARD_INTEGRATION_ID'), $envInt('PAYMOB_WALLET_INTEGRATION_ID')]);
$testSettingsSafe = $envBool('PAYMOB_SANDBOX_ALLOWED')
    && $paymobApiKey !== trim($envString('PAYMOB_API_KEY'))
    && $paymobHmac !== trim($envString('PAYMOB_HMAC_SECRET'))
    && !array_intersect($liveIntegrations, array_filter([$paymobCard, $paymobWallet]))
    && ($paymobIframe === 0 || $paymobIframe !== $envInt('PAYMOB_IFRAME_ID'));
define('PAYMOB_API_KEY', !PAYMOB_TEST_MODE || $testSettingsSafe ? $paymobApiKey : '');
define('PAYMOB_HMAC_SECRET', !PAYMOB_TEST_MODE || $testSettingsSafe ? $paymobHmac : '');
define('PAYMOB_CARD_INTEGRATION_ID', $paymobCard);
define('PAYMOB_WALLET_INTEGRATION_ID', $paymobWallet);
define('PAYMOB_IFRAME_ID', $paymobIframe);
define('SMTP_HOST', trim($envString('SMTP_HOST')));
define('SMTP_PORT', $envInt('SMTP_PORT', 465));
define('SMTP_USER', trim($envString('SMTP_USER')));
define('SMTP_PASS', $envString('SMTP_PASS'));
define('SMTP_FROM_EMAIL', trim($envString('SMTP_FROM_EMAIL')));
define('GOOGLE_CLIENT_ID', trim($envString('GOOGLE_CLIENT_ID')));
define('GOOGLE_CLIENT_SECRET', trim($envString('GOOGLE_CLIENT_SECRET')));
define('IMGBB_API_KEY', trim($envString('IMGBB_API_KEY')));
define('IMAGE_ALLOWED_HOSTS', array_filter(array_map('trim', explode(',', strtolower($envString('IMAGE_ALLOWED_HOSTS'))))));
define('GEMINI_API_KEY', trim($envString('GEMINI_API_KEY')));
define('AI_MONTHLY_ADMIN_LIMIT', $envInt('AI_MONTHLY_ADMIN_LIMIT'));
define('AI_DAILY_CHAT_LIMIT', $envInt('AI_DAILY_CHAT_LIMIT'));
define('DEMO_MODE', $envBool('DEMO_MODE'));
