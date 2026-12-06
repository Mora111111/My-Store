<?php

final class Maintenance {
    public static function enforce(string $uri): void {
        $path = rtrim((string)parse_url($uri, PHP_URL_PATH), '/') ?: '/';
        if (self::exempt($path) || empty((new Setting())->getSettings()['maintenance_mode'])) {
            return;
        }

        http_response_code(503);
        header('Retry-After: 300');
        header('Cache-Control: no-store');
        $ajax = strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0
            || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        if ($ajax || str_starts_with($path, '/api/') || str_starts_with($path, '/ai/') || $path === '/checkout/process') {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => lang('maintenance_title')], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=UTF-8');
            require APP_DIR . '/Views/pages/maintenance.php';
        }
        exit;
    }

    private static function exempt(string $path): bool {
        return Session::get('user_role') === 'admin' || $path === '/admin'
            || str_starts_with($path, '/admin/') || str_starts_with($path, '/auth/google/')
            || in_array($path, ['/login', '/logout', '/switch-lang', '/forgot-password', '/reset-password',
                '/api/payment-callback', '/payment/response'], true);
    }
}
