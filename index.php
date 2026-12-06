<?php
ob_start();
$requestBuffer = ob_get_level();
ini_set('display_errors', '0');

define('ROOT_DIR', __DIR__);
define('APP_DIR', __DIR__ . '/app');
define('CORE_DIR', __DIR__ . '/core');

require_once CORE_DIR . '/Language.php';

spl_autoload_register(function ($class) {
    $className = basename(str_replace('\\', '/', $class));
    $directories = [
        __DIR__ . '/core',
        __DIR__ . '/app/Models',
        __DIR__ . '/app/Controllers'
    ];

    foreach ($directories as $dir) {
        $file = $dir . '/' . $className . '.php';
        if (file_exists($file)) {
            require_once $file;
            if ($class !== $className && !class_exists($class, false)) {
                class_alias($className, $class);
            }
            return;
        }
    }
});

set_exception_handler(static function (Throwable $error) use ($requestBuffer): void {
    error_log((string)$error);
    Router::serverError($requestBuffer);
});
register_shutdown_function(static function () use ($requestBuffer): void {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        Router::serverError($requestBuffer);
    }
});

require_once __DIR__ . '/config.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/healthz') {
    $healthy = Database::isHealthy();
    http_response_code($healthy ? 200 : 503);
    header('Cache-Control: no-store');
    header('Content-Type: application/json');
    echo $healthy ? '{"status":"ok"}' : '{"status":"degraded"}';
    exit;
}
if (($_SERVER['REDIRECT_STATUS'] ?? '') === '500') {
    Session::start();
    Router::serverError($requestBuffer);
    exit;
}
if (Router::rejectDisabledDemoSwitch($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'])) {
    exit;
}
Session::start();

$dbConnection = Database::getInstance()->getConnection();
try {
    date_default_timezone_set(Plan::storeTimezone($dbConnection));
    
    $offset = date('P');
    $dbConnection->exec("SET time_zone = '{$offset}'");
} catch (Exception $e) {
    date_default_timezone_set('Africa/Cairo');
}

Language::load();

$router = new Router();
$path = rtrim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$trackingRequest = $path === '/order/track' || str_starts_with($path, '/order/track/');
if ($trackingRequest) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
}
if (!Session::verifyIdentity()) {
    if ($router->enforceSubscription($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'])) {
        exit;
    }
    if ($path !== '/admin/login' && !$trackingRequest) {
        header('Location: /login', true, 303);
        exit;
    }
}

Maintenance::enforce($_SERVER['REQUEST_URI']);

if (!$trackingRequest && Setting::isFeatureEnabled('online_visitors')
    && !in_array($path, ['/api/visitor-geo', '/product-image'], true)) {
    Session::trackOnline();
}

$reaperFile = sys_get_temp_dir() . '/mystore_reaper.ts';
if (!file_exists($reaperFile) || (time() - @filemtime($reaperFile)) >= 60) {
    @touch($reaperFile);
    try {
        (new Order())->reclaimAbandonedOrders(30);
    } catch (Throwable $e) {
    }
}


$router->add('GET', '/', 'HomeController@landing');
$router->add('GET', '/store', 'HomeController@store');
$router->add('GET', '/sitemap.xml', 'PageController@sitemap');
$router->add('GET', '/robots.txt', 'PageController@robots');
$router->add('HEAD', '/robots.txt', 'PageController@robots');
$router->add('POST', '/switch-lang', 'LanguageController@switch');
$router->add('GET', '/products', 'ProductController@index');
$router->add('GET', '/api/products/suggest', 'ProductController@suggest');
$router->add('GET', '/about', 'PageController@about');
$router->add('GET', '/contact', 'PageController@contact');
$router->add('GET', '/privacy', 'PageController@privacy');
$router->add('GET', '/terms', 'PageController@terms');
$router->add('GET', '/checkout', 'CheckoutController@index');
$router->add('POST', '/checkout/process', 'CheckoutController@process');
$router->add('GET', '/order/track', 'CheckoutController@track');
$router->add('GET', '/order/track/{token}', 'CheckoutController@track');
$router->add('GET', '/profile', 'UserProfileController@index');
$router->add('POST', '/profile/update', 'UserProfileController@update');
$router->add('POST', '/profile/update-password', 'UserProfileController@updatePassword');
$router->add('POST', '/profile/verify-email', 'UserProfileController@verifyEmail');
$router->add('GET', '/my-orders', 'UserProfileController@orders');
$router->add('POST', '/my-orders/return', 'UserProfileController@requestReturn');
$router->add('POST', '/my-orders/cancel', 'UserProfileController@cancelOrder');
$router->add('POST', '/my-orders/hide', 'UserProfileController@hideOrder');
$router->add('GET', '/my-orders/invoice', 'UserProfileController@invoice');
$router->add('GET', '/my-messages', 'UserProfileController@messages');
$router->add('POST', '/my-messages/send', 'UserProfileController@sendMessage');
$router->add('POST', '/toggle-favorite', 'UserProfileController@toggleFavorite');
$router->add('GET', '/login', 'AuthController@showLogin');
$router->add('POST', '/login', 'AuthController@login');
$router->add('GET', '/forgot-password', 'AuthController@showForgotPassword');
$router->add('POST', '/forgot-password', 'AuthController@requestPasswordReset');
$router->add('GET', '/reset-password', 'AuthController@showResetPassword');
$router->add('POST', '/reset-password', 'AuthController@resetPassword');
$router->add('GET', '/auth/google/login', 'AuthController@googleLogin');
$router->add('POST', '/auth/google/link', 'AuthController@googleLink');
$router->add('GET', '/auth/google/callback', 'AuthController@googleCallback');
$router->add('GET', '/signup', 'AuthController@showSignup');
$router->add('POST', '/signup', 'AuthController@register');
$router->add('POST', '/logout', 'AuthController@logout');
$router->add('GET', '/admin/login', 'AuthController@showAdminLogin');
$router->add('POST', '/admin/login', 'AuthController@adminLogin');
$router->add('POST', '/admin/logout', 'AuthController@adminLogout');
$router->add('GET', '/admin', 'AdminController@index');
$router->add('POST', '/admin/onboarding/dismiss', 'AdminController@dismissOnboarding');
$router->add('GET', '/admin/plan', 'AdminPlanController@index');
$router->add('POST', Plan::DEMO_PATH, 'AdminPlanController@switchDemo');
$router->add('GET', '/admin/customization', 'AdminCustomizationController@index');
$router->add('POST', '/admin/customization/store-type', 'AdminCustomizationController@storeType');
$router->add('POST', '/admin/customization/attributes/store', 'AdminCustomizationController@storeAttribute');
$router->add('POST', '/admin/customization/attributes/toggle', 'AdminCustomizationController@toggleAttribute');
$router->add('POST', '/admin/customization/attributes/delete', 'AdminCustomizationController@deleteAttribute');
$router->add('POST', '/admin/customization/values/store', 'AdminCustomizationController@storeValue');
$router->add('POST', '/admin/customization/values/delete', 'AdminCustomizationController@deleteValue');
$router->add('POST', '/admin/products/variants/store', 'AdminProductController@storeVariant');
$router->add('POST', '/admin/products/variants/update', 'AdminProductController@updateVariant');
$router->add('POST', '/admin/products/variants/delete', 'AdminProductController@deleteVariant');
$router->add('GET', '/admin/branches', 'AdminBranchController@index');
$router->add('POST', '/admin/branches/store', 'AdminBranchController@store');
$router->add('POST', '/admin/branches/update', 'AdminBranchController@update');
$router->add('POST', '/admin/branches/toggle', 'AdminBranchController@toggle');
$router->add('POST', '/admin/branches/set-default', 'AdminBranchController@setDefault');
$router->add('POST', '/admin/branches/delete', 'AdminBranchController@delete');
$router->add('GET', '/admin/pos', 'AdminPosController@register');
$router->add('POST', '/admin/pos/checkout', 'AdminPosController@checkout');
$router->add('GET', '/admin/pos/receipt', 'AdminPosController@receipt');
$router->add('GET', '/admin/shifts', 'AdminPosController@shifts');
$router->add('POST', '/admin/shifts/open', 'AdminPosController@open');
$router->add('POST', '/admin/shifts/movement', 'AdminPosController@movement');
$router->add('POST', '/admin/shifts/close', 'AdminPosController@close');
$router->add('POST', '/admin/shifts/note', 'AdminPosController@note');
$router->add('GET', '/admin/shifts/report', 'AdminPosController@report');
$router->add('GET', '/admin/sales-ledger', 'AdminPosController@ledger');
$router->add('GET', '/admin/export/sales-ledger', 'AdminExportController@salesLedger');
$router->add('GET', '/admin/finance', 'AdminFinanceController@index');
$router->add('GET', '/admin/finance/data', 'AdminFinanceController@data');
$router->add('GET', '/admin/products/import', 'AdminProductController@import');
$router->add('GET', '/admin/products/import/template', 'AdminProductController@importTemplate');
$router->add('POST', '/admin/products/import/preview', 'AdminProductController@importPreview');
$router->add('POST', '/admin/products/import/commit', 'AdminProductController@importCommit');
$router->add('GET', '/admin/products', 'AdminProductController@index');
$router->add('POST', '/admin/products/store', 'AdminProductController@store');
$router->add('GET', '/admin/products/edit', 'AdminProductController@edit');
$router->add('POST', '/admin/products/update', 'AdminProductController@update');
$router->add('POST', '/admin/products/delete', 'AdminProductController@delete');
$router->add('GET', '/admin/orders', 'AdminOrderController@index');
$router->add('GET', '/admin/returns', 'AdminReturnController@index');
$router->add('GET', '/admin/returns/order-lookup', 'AdminReturnController@lookup');
$router->add('GET', '/admin/returns/receipt', 'AdminReturnController@receipt');
$router->add('POST', '/admin/returns/direct', 'AdminReturnController@direct');
$router->add('POST', '/admin/returns/resolve', 'AdminReturnController@resolve');
$router->add('GET', '/admin/orders/invoice', 'AdminOrderController@invoice');
$router->add('GET', '/admin/orders/shipping-label', 'AdminOrderController@shippingLabel');
$router->add('POST', '/admin/orders/update', 'AdminOrderController@update');
$router->add('POST', '/admin/orders/courier-reference', 'AdminOrderController@courierReference');
$router->add('POST', '/admin/orders/renew-delivery-code', 'AdminOrderController@renewDeliveryCode');
$router->add('POST', '/admin/orders/delete', 'AdminOrderController@delete');
$router->add('GET', '/admin/users', 'AdminUserController@index');
$router->add('POST', '/admin/users/add', 'AdminUserController@add');
$router->add('POST', '/admin/users/update-permissions', 'AdminUserController@updatePermissions');
$router->add('POST', '/admin/users/update-role', 'AdminUserController@updateRole');
$router->add('POST', '/admin/users/ban', 'AdminUserController@ban');
$router->add('POST', '/admin/users/delete', 'AdminUserController@delete');
$router->add('POST', '/admin/users/request-otp', 'AdminUserController@requestOtp');
$router->add('POST', '/admin/users/verify-role-otp', 'AdminUserController@verifyRoleOtp');
$router->add('GET', '/admin/settings', 'AdminSettingController@index');
$router->add('POST', '/admin/settings/update', 'AdminSettingController@update');
$router->add('POST', '/admin/settings/shipping-zones/add', 'AdminSettingController@addShippingZone');
$router->add('POST', '/admin/settings/shipping-zones/toggle', 'AdminSettingController@toggleShippingZone');
$router->add('POST', '/admin/settings/shipping-zones/delete', 'AdminSettingController@deleteShippingZone');
$router->add('GET', '/admin/export/orders', 'AdminExportController@orders');
$router->add('GET', '/admin/export/products', 'AdminExportController@products');
$router->add('GET', '/admin/export/finance', 'AdminExportController@finance');
$router->add('GET', '/admin/audit-logs', 'AdminAuditController@index');
$router->add('POST', '/admin/settings/brands/add', 'AdminSettingController@addBrandLogo');
$router->add('POST', '/admin/settings/brands/delete', 'AdminSettingController@deleteBrandLogo');
$router->add('POST', '/admin/settings/services/add', 'AdminSettingController@addService');
$router->add('POST', '/admin/settings/services/delete', 'AdminSettingController@deleteService');

$router->add('GET', '/admin/categories', 'AdminCategoryController@index');
$router->add('POST', '/admin/categories/store', 'AdminCategoryController@store');
$router->add('POST', '/admin/categories/update', 'AdminCategoryController@update');
$router->add('POST', '/admin/categories/delete', 'AdminCategoryController@delete');

$router->add('GET', '/admin/coupons', 'AdminCouponController@index');
$router->add('POST', '/admin/coupons/store', 'AdminCouponController@store');
$router->add('POST', '/admin/coupons/delete', 'AdminCouponController@delete');
$router->add('POST', '/admin/coupons/toggle', 'AdminCouponController@toggle');

$router->add('POST', '/api/validate-coupon', 'CouponApiController@validate');
$router->add('POST', '/api/cart-quote', 'CouponApiController@quote');
$router->add('POST', '/api/notifications/mark-read', 'NotificationController@markRead');
$router->add('POST', '/api/notifications/mark-reference', 'NotificationController@markReference');
$router->add('POST', '/api/notifications/mark-all-read', 'NotificationController@markAllRead');
$router->add('POST', '/api/visitor-geo', 'VisitorGeoApiController@store');
$router->add('GET', '/admin/messages', 'AdminMessageController@index');
$router->add('POST', '/admin/messages/reply', 'AdminMessageController@reply');
$router->add('POST', '/admin/messages/delete', 'AdminMessageController@delete');$router->add('GET', '/admin/comments', 'AdminCommentController@index');
$router->add('POST', '/admin/comments/reply', 'AdminCommentController@reply');
$router->add('POST', '/admin/comments/delete', 'AdminCommentController@delete');
$router->add('GET', '/admin/online-visitors', 'AdminController@onlineVisitors');
$router->add('GET', '/admin/out-of-stock', 'AdminController@outOfStock');
$router->add('GET', '/product', 'ProductController@show');
$router->add('GET', '/product-image', 'ProductController@image');
$router->add('HEAD', '/product-image', 'ProductController@image');
$router->add('POST', '/product', 'ProductController@show');
$router->add('POST', '/contact', 'PageController@sendMessage');
$router->add('GET', '/services', 'ServiceController@index');
$router->add('GET', '/services.html', 'ServiceController@legacy');
$router->add('POST', '/ai/comment', 'AiController@handleComment');
$router->add('POST', '/ai/chatbot', 'AiController@handleChatbot');
$router->add('POST', '/ai/generate-product', 'AiController@generateProduct');
$router->add('POST', '/ai/message-reply', 'AiController@generateMessageReply');
$router->add('GET', '/payment/pay', 'PaymentController@showPay');
$router->add('POST', '/payment/pay', 'PaymentController@pay');
$router->add('POST', '/api/payment-callback', 'PaymentController@callback');
$router->add('GET', '/payment/response', 'PaymentController@response');
$router->dispatch($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
