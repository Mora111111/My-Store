<?php

final class AdminPlanController {
    public function index(?string $feature = null): void {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
        header('Cache-Control: private, no-store');
        $requestedFeature = $feature ?? $_GET['feature'] ?? null;
        $feature = is_string($requestedFeature) ? Plan::featureKey($requestedFeature) : '';
        $spotlight = $feature === '' ? null : Plan::spotlight($feature);
        $lockedFeature = $spotlight !== null && !Plan::hasFeature($feature) ? $feature : null;
        $activeTier = Plan::current();
        $tiers = Plan::allTiers();
        $disabledForStore = $lockedFeature !== null && in_array($lockedFeature, $tiers[$activeTier]['features'], true);
        $usage = Plan::usageSummary([
            'products' => (new Product())->countAll(),
            'categories' => count((new Category(false))->getAll()),
            'admins' => (new User())->countEnabledAdmins(),
            'branches' => count((new Branch())->all()),
        ]);
        $contact = Plan::upgradeContact();
        $pageTitle = lang('plan_title');
        $pageIcon = $lockedFeature === null ? 'fa-layer-group' : 'fa-lock';
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/plan/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    public function switchDemo(): void {
        if (!Plan::canUseDemoSimulator()) {
            AdminAccess::forbid();
        }
        header('Cache-Control: private, no-store');
        $choice = $_POST['choice'] ?? null;
        if (!Plan::switchDemo($choice)) {
            http_response_code(400);
            return;
        }
        $target = RequestContext::localPath($_POST['return_to'] ?? null);
        $path = rtrim((string)parse_url($target, PHP_URL_PATH), '/');
        if ($choice === 'reset-expiry' || !($path === '/admin' || str_starts_with($path, '/admin/'))
            || in_array($path, [Plan::DEMO_PATH, '/admin/subscription-expired', '/admin/login', '/admin/logout'], true)) {
            $target = '/admin';
        }
        header('Location: ' . $target, true, 303);
    }
}
