<?php

final class RequestContext {
    public static function trustedProxy(string $peer): bool {
        if (filter_var($peer, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $address = inet_pton($peer);
        foreach (TRUSTED_PROXY_IPS as $rule) {
            $parts = explode('/', $rule, 2);
            if (filter_var($parts[0], FILTER_VALIDATE_IP) === false) {
                continue;
            }
            $network = inet_pton($parts[0]);
            if (strlen($network) !== strlen($address)) {
                continue;
            }
            if (count($parts) === 1) {
                if ($address === $network) {
                    return true;
                }
                continue;
            }
            if (!ctype_digit($parts[1]) || (int)$parts[1] > strlen($network) * 8) {
                continue;
            }

            $prefix = (int)$parts[1];
            $bytes = intdiv($prefix, 8);
            $bits = $prefix % 8;
            if (substr($address, 0, $bytes) === substr($network, 0, $bytes)
                && ($bits === 0 || (ord($address[$bytes]) ^ ord($network[$bytes])) >> (8 - $bits) === 0)) {
                return true;
            }
        }
        return false;
    }

    public static function clientIp(): string {
        $peer = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if (!filter_var($peer, FILTER_VALIDATE_IP)) {
            return '';
        }
        $forwarded = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if (!self::trustedProxy($peer) || $forwarded === '' || strlen($forwarded) > 1024) {
            return $peer;
        }

        foreach (array_reverse(explode(',', $forwarded)) as $hop) {
            $address = trim($hop);
            if (!filter_var($address, FILTER_VALIDATE_IP)) {
                return $peer;
            }
            if (!self::trustedProxy($address)) {
                return $address;
            }
        }
        return $peer;
    }

    public static function isHttps(): bool {
        $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
        return in_array($https, ['on', '1'], true)
            || (self::trustedProxy((string)($_SERVER['REMOTE_ADDR'] ?? ''))
                && strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https');
    }

    public static function localPath(mixed $path): string {
        if (!is_string($path) || strlen($path) > 2048 || !str_starts_with($path, '/')
            || preg_match('/[\x00-\x20\x7f\\\\]|%(?![0-9a-f]{2})/i', $path)) {
            return '/';
        }

        $route = substr($path, 0, strcspn($path, '?#'));
        do {
            if (str_starts_with($route, '//') || preg_match('~%2f|%5c|(?:^|/)\.\.?(?:/|$)~i', $route)
                || preg_match('/[\x00-\x1f\x7f\\\\]/', $route)) {
                return '/';
            }
            $previous = $route;
            $route = rawurldecode($route);
        } while ($previous !== $route);

        $decoded = $path;
        do {
            $previous = $decoded;
            $decoded = rawurldecode($decoded);
            if (preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded)) {
                return '/';
            }
        } while ($previous !== $decoded);

        return $path;
    }

    public static function formText(mixed $value, int $max, bool $multiline = false): ?string {
        if (!is_string($value) || strlen($value) > 4 * $max || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        $value = trim($value, " \t\r\n");
        $controls = $multiline ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/' : '/\p{Cc}/u';
        return $value !== '' && mb_strlen($value, 'UTF-8') <= $max && !preg_match($controls, $value) ? $value : null;
    }
}
