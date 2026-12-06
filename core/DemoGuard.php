<?php

class DemoGuard {
    public static function isEnabled(): bool {
        return defined('DEMO_MODE') && DEMO_MODE === true;
    }

    public static function blockIfDemo(bool $jsonResponse = false, string $redirectUrl = ''): void {
        if (!self::isEnabled()) {
            return;
        }

        $message = lang('demo_action_blocked');
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $redirectUrl = RequestContext::localPath($redirectUrl);
        $_SESSION['demo_guard_error'] = $message;
        header('Location: ' . $redirectUrl, true, 303);
        exit;
    }
}
