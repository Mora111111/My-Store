<?php
class AdminCouponController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') { header('Location: /'); exit; }
    }
    public function index(): void {
        $couponModel = new Coupon();
        $productModel = new Product();$coupons = $couponModel->getAll();$products = $productModel->getAll();$showSearch = false;
        $toast_msg =$_SESSION['toast_msg'] ?? '';
        $toast_type =$_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'],$_SESSION['toast_type']);
        $pageIcon = 'fa-tags';$pageTitle = 'العروض وكوبونات الخصم';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/coupons/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }
    public function store(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/coupons');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق الأمني.'; $_SESSION['toast_type'] = 'error';
                header('Location: /admin/coupons'); exit;
            }
            try {
                $saved = (new Coupon())->create($_POST);
                if ($saved) {
                    AuditLog::record('coupon.create', 'coupon', (int)Database::getInstance()->getConnection()->lastInsertId());
                }
                Session::set('toast_msg', lang($saved ? 'coupon_saved' : 'checkout_coupon_unavailable'));
                Session::set('toast_type', $saved ? 'success' : 'error');
            } catch (PDOException $error) {
                error_log('Coupon creation failed: ' . $error);
                Session::set('toast_msg', lang('checkout_coupon_unavailable'));
                Session::set('toast_type', 'error');
            }
        }
        header('Location: /admin/coupons'); exit;
    }
    public function delete(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/coupons');
            if (isset($_POST['csrf_token']) && CSRF::validate($_POST['csrf_token'])) {
                $id = intval($_POST['id'] ?? 0);
                if ((new Coupon())->delete($id)) {
                    AuditLog::record('coupon.delete', 'coupon', $id);
                }
                $_SESSION['toast_msg'] = 'تم حذف الكود بنجاح.'; $_SESSION['toast_type'] = 'success';
            }
        }
        header('Location: /admin/coupons'); exit;
    }
    public function toggle(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/coupons');
            if (isset($_POST['csrf_token']) && CSRF::validate($_POST['csrf_token'])) {
                $id = intval($_POST['id'] ?? 0);
                $status = intval($_POST['current_status'] ?? 0);
                if ((new Coupon())->toggleStatus($id, $status)) {
                    AuditLog::record('coupon.toggle', 'coupon', $id, ['active' => !$status]);
                }
                $_SESSION['toast_msg'] = 'تم تحديث حالة الكود.'; $_SESSION['toast_type'] = 'success';
            }
        }
        header('Location: /admin/coupons'); exit;
    }
}
?>
