<?php

final class Turnstile {
    public const SIGNUP_ACTION = 'signup';

    public static function configured(): bool {
        return self::hasKeys() && self::hostname() !== '';
    }

    private static function hasKeys(): bool {
        return trim(TURNSTILE_SITE_KEY) !== '' && trim(TURNSTILE_SECRET_KEY) !== '';
    }

    public static function signupError(mixed $token): ?string {
        if (!self::hasKeys()) {
            if (TURNSTILE_REQUIRED) {
                error_log('Signup Turnstile skipped because a key is missing');
            }
            return null;
        }
        if (!self::configured()) {
            return 'turnstile_not_configured';
        }
        if (!is_string($token) || $token === '' || strlen($token) > 2048 || preg_match('/[\x00-\x20\x7f]/', $token)) {
            return 'turnstile_check_failed';
        }
        $curl = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        if ($curl === false) {
            return 'turnstile_check_failed';
        }
        $fields = ['secret' => TURNSTILE_SECRET_KEY, 'response' => $token];
        $ip = RequestContext::clientIp();
        if ($ip !== '') {
            $fields['remoteip'] = $ip;
        }
        try {
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10,
                CURLOPT_POSTFIELDS => http_build_query($fields),
            ]);
            $body = curl_exec($curl);
            $response = is_string($body) && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 ? json_decode($body, true) : null;
            return self::validResponse($response) ? null : 'turnstile_check_failed';
        } finally {
            curl_close($curl);
        }
    }

    public static function validResponse(mixed $response): bool {
        $host = self::hostname();
        return $host !== '' && is_array($response) && ($response['success'] ?? null) === true
            && is_string($response['hostname'] ?? null) && strcasecmp($response['hostname'], $host) === 0
            && (!array_key_exists('action', $response) || $response['action'] === self::SIGNUP_ACTION);
    }

    private static function hostname(): string {
        return (string)parse_url(BASE_URL, PHP_URL_HOST);
    }
}
