<?php
class Router {
    private array $routes = [];
    public function add(string $method, string $uri, string $action): void {
        $this->routes[] = [
            'method' => $method,
            'uri' => $uri,
            'parameterPrefix' => str_ends_with($uri, '/{token}') ? substr($uri, 0, -7) : null,
            'action' => $action
        ];
    }
    public function dispatch(string $uri, string $method): void {
        $parsedUri = self::path($uri);
        if ($this->subscriptionGate($parsedUri, $method)) {
            return;
        }
        $knownPath = false;
        foreach ($this->routes as $route) {
            $prefix = $route['parameterPrefix'];
            if ($route['uri'] !== $parsedUri && ($prefix === null || !str_starts_with($parsedUri, $prefix))) {
                continue;
            }
            $knownPath = true;
            $matches = $route['method'] === $method;
            if ($matches && str_starts_with($route['action'], 'AiController@') && !Setting::isFeatureEnabled('ai_tools')) {
                $this->forbidFeature('ai_tools', $parsedUri);
                return;
            }
            $feature = Plan::adminFeature($parsedUri);
            $locked = $feature !== null && !Plan::hasFeature($feature);
            if (!$matches && !($locked && $parsedUri === '/admin/finance/data' && $method === 'POST')) {
                continue;
            }
            $isAdmin = Session::get('user_role') === 'admin';
            $expectJson = AdminAccess::expectsJson($parsedUri);
            if ($isAdmin && ($permission = AdminAccess::routePermission($parsedUri)) !== null) {
                AdminAccess::require($permission, $expectJson);
                if ($locked && !AdminAccess::isFullAdmin() && ($feature !== 'pos_accounting' || $method !== 'GET' || $expectJson)) {
                    AdminAccess::forbid($expectJson, 'plan_feature_unavailable');
                }
            }
            $this->validateCsrf($parsedUri, $method);
            if ($locked && $isAdmin) {
                if ($matches && $method === 'GET' && $parsedUri !== '/admin/finance/data'
                    && ($feature !== 'returns_refunds' || $parsedUri === '/admin/returns')) {
                    if (AdminAccess::isFullAdmin() && !$expectJson) {
                        header('Cache-Control: private, no-store');
                        header('Location: ' . Plan::upgradePath($feature), true, 303);
                    } else {
                        (new AdminPlanController())->index($feature);
                    }
                } else {
                    $this->forbidFeature($feature, $parsedUri);
                }
                return;
            }
            if (!$matches) {
                continue;
            }
            [$controller, $methodName] = explode('@', $route['action']);
            require_once APP_DIR . '/Controllers/' . $controller . '.php';
            $controllerInstance = new $controller();
            if ($prefix === null) {
                $controllerInstance->$methodName();
            } else {
                $controllerInstance->$methodName(substr($parsedUri, strlen($prefix)));
            }
            return;
        }
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (!$knownPath && $method === 'GET' && ($accept === '' || $accept === '*/*' || str_contains($accept, 'text/html'))
            && !preg_match('~^/(?:api|ai|admin)(?:/|$)|\.(?:css|js|map|json|png|jpe?g|svg|webp|woff2?|ico)$~i', $parsedUri)) {
            self::notFound(true);
            return;
        }
        self::notFound();
    }

    private static function path(string $uri): string {
        $path = (string)parse_url($uri, PHP_URL_PATH);
        return $path === '/' ? $path : rtrim($path, '/');
    }

    public function enforceSubscription(string $uri, string $method): bool {
        return $this->subscriptionGate(self::path($uri), $method);
    }

    public static function rejectDisabledDemoSwitch(string $uri, string $method): bool {
        if ($method !== 'POST' || self::path($uri) !== Plan::DEMO_PATH || Plan::isDemoSimulatorEnabled()) {
            return false;
        }
        header('Cache-Control: no-store');
        self::notFound();
        return true;
    }

    private function subscriptionGate(string $path, string $method): bool {
        if ($path === Plan::DEMO_PATH && $method === 'POST') {
            return self::rejectDisabledDemoSwitch($path, $method);
        }
        $subscription = Plan::subscriptionInfo();
        $expired = $subscription['state'] === 'expired';
        if ($path === '/admin/subscription-expired' && in_array($method, ['GET', 'HEAD'], true)) {
            if (!$expired) {
                header('Location: /admin', true, 303);
                return true;
            }
            $this->subscriptionResponse($subscription, $path, false);
            return true;
        }
        if (!$expired || in_array($path, ['/admin/login', '/admin/logout', '/switch-lang', '/api/payment-callback'], true)) {
            return false;
        }
        if ($path === '/admin' || str_starts_with($path, '/admin/')
            || (str_starts_with($path, '/ai/') && AdminAccess::routePermission($path) !== null)) {
            $this->subscriptionResponse($subscription, $path, false);
            return true;
        }
        if ($subscription['suspend_storefront']) {
            $this->subscriptionResponse($subscription, $path, true);
            return true;
        }
        if (in_array($path, ['/checkout', '/checkout/process', '/api/cart-quote', '/api/validate-coupon', '/payment/pay'], true)) {
            $this->subscriptionResponse($subscription, $path, false, ordersPaused: true);
            return true;
        }
        return false;
    }

    private function subscriptionResponse(array $subscription, string $path, bool $storefrontSuspended, bool $ordersPaused = false): void {
        http_response_code($storefrontSuspended || $ordersPaused ? 503 : 402);
        header('Cache-Control: no-store');
        if ($storefrontSuspended) {
            header('Retry-After: 300');
        }
        $titleKey = $ordersPaused ? 'subscription_orders_paused' : ($storefrontSuspended ? 'subscription_store_unavailable' : 'subscription_expired');
        if (AdminAccess::expectsJson($path) || (($storefrontSuspended || $ordersPaused) && str_starts_with($path, '/api/'))
            || $path === '/checkout/process') {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'error' => lang($titleKey)], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/html; charset=UTF-8');
        require APP_DIR . '/Views/admin/subscription_expired.php';
    }

    private function validateCsrf(string $uri, string $method): void {
        if ($method === 'POST' && !in_array($uri, [
            '/api/payment-callback',
            '/api/notifications/mark-read',
            '/api/notifications/mark-all-read',
        ], true)) {
            $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!CSRF::validate($token)) {
                http_response_code(403);
                die('CSRF Token Validation Failed');
            }
        }
    }

    private function forbidFeature(string $feature, string $path): void {
        http_response_code(403);
        header('Cache-Control: no-store');
        $message = lang('plan_feature_unavailable');
        $upgrade = Plan::upgradePath($feature);
        if (AdminAccess::expectsJson($path)) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'reason' => 'plan_feature_unavailable', 'message' => $message, 'error' => $message, 'upgrade_url' => $upgrade]);
            return;
        }
        echo htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' <a href="'
            . htmlspecialchars($upgrade, ENT_QUOTES, 'UTF-8') . '">' . lang('plan_upgrade_unlock') . '</a>';
    }

    public static function notFound(bool $storefront = false): void {
        http_response_code(404);
        if ($storefront) {
            require APP_DIR . '/Views/pages/404.php';
            return;
        }
        echo "404 Not Found";
    }

    public static function serverError(int $requestBuffer): void {
        while (ob_get_level() >= $requestBuffer && ob_end_clean()) {
        }
        if (headers_sent()) {
            return;
        }
        http_response_code(500);
        header_remove('Location');
        header_remove('Content-Length');
        header('Cache-Control: no-store');
        $locale = Setting::locale();
        $copy = require APP_DIR . '/Language/' . $locale . '.php';
        $path = self::path((string)($_SERVER['REQUEST_URI'] ?? '/'));
        if (str_starts_with($path, '/api/') || AdminAccess::expectsJson($path)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $copy['server_error_title']], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        require APP_DIR . '/Views/pages/500.php';
    }
}
