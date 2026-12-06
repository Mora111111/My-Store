<?php
class AdminController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public function index(): void {
        $branchId = AdminAccess::branchId();
        $productsCount = AdminAccess::canAccessModule('products') ? (new Product())->countAll() : null;
        $categoriesCount = AdminAccess::canAccessModule('categories') ? count((new Category())->getActive()) : null;
        $commentsCount = AdminAccess::canAccessModule('comments') ? (new Comment())->countAll() : null;
        $messagesCount = AdminAccess::canAccessModule('messages') ? (new Message())->countAll() : null;
        $onlineUsersCount = AdminAccess::canAccessModule('online_visitors') ? Session::getOnlineCount() : null;
        $usersCount = AdminAccess::canAccessModule('users') ? (new User())->countAll() : null;
        $activeCouponsCount = AdminAccess::canAccessModule('coupons') ? (new Coupon())->countRuntimeActive() : null;
        $onboardingDismissed = Session::get('onboarding_dismissed');
        $onboardingSteps = AdminAccess::isFullAdmin() && $onboardingDismissed !== true
            ? $this->onboardingSteps($categoriesCount ?? 0, $productsCount ?? 0) : [];

        $ordersCount = $pendingOrdersCount = $totalRevenue = null;
        if (AdminAccess::canAccessModule('orders')) {
            $orderModel = new Order();
            $orderBranch = AdminAccess::branchId(requireMultiBranch: false);
            $ordersCount = $orderModel->countAll($orderBranch);
            $pendingOrdersCount = $orderModel->countPending($orderBranch);
            $orderModel->reclaimAbandonedOrders(30);
        }
        if (AdminAccess::canAccessModule('finance')) {
            $revenueSummary = (new Order())->getRevenueSummary('2000-01-01 00:00:00', date('Y-m-d H:i:s'), $branchId);
            $totalRevenue = (float)($revenueSummary['net'] ?? 0);
        }
        
        $showSearch = false;
        $pageIcon = 'fa-house';
        $pageTitle = 'لوحة التحكم';
        
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/dashboard.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function dismissOnboarding(): never {
        AdminAccess::requireFullAdmin();
        Session::set('onboarding_dismissed', ($_POST['restore'] ?? null) !== '1');
        header('Location: /admin', true, 303);
        exit;
    }

    private function onboardingSteps(int $categories, int $products): array {
        $branding = Setting::getBranding();
        $settings = (new Setting())->getSettings();
        $customized = Setting::hasConfiguredStoreName($settings)
            || ManagedImage::path($branding['store_logo']) !== null || ManagedImage::path($branding['store_logo'], true) !== null;
        $shipping = (float)($settings['shipping_cost'] ?? 0) > 0 || (bool)(new ShippingZone())->active();
        return [
            ['onboarding_branding', '/admin/settings#store_name_ar', $customized],
            ['onboarding_category', '/admin/categories', $categories > 0],
            ['onboarding_product', '/admin/products', $products > 0],
            ['onboarding_shipping', '/admin/settings#checkout-shipping-settings', $shipping],
        ];
    }

    public function onlineVisitors() {
        $db = Database::getInstance()->getConnection();
        $cutoff = time() - 300;

        $delStmt = $db->prepare("DELETE FROM online_users WHERE last_activity < ?");
        $delStmt->execute([$cutoff]);

        $stmt = $db->prepare("SELECT * FROM online_users WHERE last_activity >= ? ORDER BY last_activity DESC");
        $stmt->execute([$cutoff]);
        $onlineUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ((int)($_SESSION['geo_force_failures'] ?? 0) < 3) {
            foreach ($onlineUsers as &$healRow) {
                $rowRegion = trim((string)($healRow['region'] ?? ''));
                $rowIp = trim((string)($healRow['ip_address'] ?? ''));
                if ($rowRegion !== '' && $rowRegion !== 'غير محدد') {
                    continue;
                }
                if ($rowIp === '') {
                    continue;
                }
                $forced = Session::forceResolveIp($rowIp, $healRow['user_id'] ?? null);
                if (is_array($forced)) {
                    $healRow['country'] = $forced['country'];
                    $healRow['country_code'] = $forced['country_code'];
                    $healRow['region'] = $forced['region'];
                    $healRow['city'] = $forced['city'];
                }
            }
            unset($healRow);
        }

        foreach ($onlineUsers as &$visitor) {
            $normalized = Session::normalizeLocation(
                (string)($visitor['country'] ?? ''),
                (string)($visitor['country_code'] ?? ''),
                (string)($visitor['region'] ?? ''),
                (string)($visitor['city'] ?? '')
            );
            $visitor['country'] = $normalized['country'];
            $visitor['country_code'] = $normalized['country_code'];
            $visitor['region'] = $normalized['region'];
            $visitor['city'] = $normalized['city'];
        }
        unset($visitor);

        $unknownLabel = lang('undefined_location');
        $totalOnline = count($onlineUsers);
        $egyptCount = 0;
        $governorateBreakdown = [];
        $countryBreakdown = [];

        foreach ($onlineUsers as $visitor) {
            $code = strtoupper(trim((string)($visitor['country_code'] ?? '')));
            $country = trim((string)($visitor['country'] ?? ''));
            if ($country === '' || $country === 'غير محدد') {
                $country = $unknownLabel;
            }
            $isEgypt = ($code === 'EG') || ($country === 'مصر');
            if ($isEgypt) {
                $egyptCount++;
                $governorate = trim((string)($visitor['region'] ?? ''));
                if ($governorate === '' || $governorate === 'غير محدد') {
                    $governorate = $unknownLabel;
                }
                if (!isset($governorateBreakdown[$governorate])) {
                    $governorateBreakdown[$governorate] = 0;
                }
                $governorateBreakdown[$governorate]++;
            } else {
                if (!isset($countryBreakdown[$country])) {
                    $countryBreakdown[$country] = 0;
                }
                $countryBreakdown[$country]++;
            }
        }

        $foreignCount = $totalOnline - $egyptCount;
        arsort($governorateBreakdown);
        arsort($countryBreakdown);

        $showSearch = false;
        $pageTitle = 'الزوار المتصلين';
        $pageIcon = 'fa-globe';

        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/online_visitors.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function outOfStock(): void {
        $productModel = new Product();
        $outOfStockCount = $productModel->countOutOfStock();
        $outOfStockProducts = $productModel->getOutOfStockProducts(100);

        $showSearch = false;
        $pageIcon = 'fa-triangle-exclamation';
        $pageTitle = lang('out_of_stock_title');

        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/out_of_stock.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }
}
