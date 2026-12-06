<?php
class AdminOrderController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public function index(): void {
        $branches = new Branch();
        $branchFilter = $branches->adminFilter($_GET['branch_id'] ?? null, requireMultiBranch: false);
        $orderBranches = Plan::hasFeature('multi_branch') ? $branches->all() : [];
        $orderBranchLabels = array_combine(array_column($orderBranches, 'id'), array_map(Branch::label(...), $orderBranches));
        $branchFilterOptions = AdminAccess::branchId(requireMultiBranch: false) === null && count($orderBranches) > 1 ? $orderBranches : [];
        $orderModel = new Order();
        $orderPage = $orderModel->adminPage($branchFilter, $_GET['page'] ?? null);
        $orders = $orderPage['rows'];
        $orderEmailStatuses = Setting::isFeatureEnabled('order_emails')
            ? OrderEmailOutbox::latestStatuses(array_column($orders, 'id')) : [];
        $canPrintOrders = Plan::hasFeature('shipping_labels');
        $showPrintUpgrade = !$canPrintOrders && AdminAccess::isFullAdmin();
        $paymentExceptions = (new Payment())->getReconciliationEvents($branchFilter);
        $showSearch = true;
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type']);
        $pageIcon = 'fa-cart-shopping';
        $pageTitle = 'طلبات الشراء';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/orders/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function invoice(): void {
        $this->printDocument(false);
    }

    public function shippingLabel(): void {
        $this->printDocument(true);
    }

    private function printDocument(bool $isLabel): void {
        header('Cache-Control: private, no-store');
        AdminAccess::require('orders');
        if (!Plan::hasFeature('shipping_labels')) {
            if (AdminAccess::isFullAdmin()) {
                (new AdminPlanController())->index('shipping_labels');
                return;
            }
            AdminAccess::forbid();
        }

        $id = Money::positiveInteger($_GET['id'] ?? null, 2147483647);
        $order = $id === null ? false : (new Order())->findById($id);
        if (!$order) {
            Router::notFound();
            return;
        }
        $branchId = isset($order['branch_id']) ? (int)$order['branch_id'] : null;
        AdminAccess::requireBranchAccess($branchId, requireMultiBranch: false);
        if (!empty($order['admin_hidden']) || $order['status'] === Order::AWAITING_PAYMENT) {
            Router::notFound();
            return;
        }

        $branches = new Branch();
        $branch = $branches->findById($branchId ?? $branches->defaultId());
        $branchName = $branch === null ? '—' : Branch::label($branch);
        $siteSettings = (new Setting())->getSettings();
        require APP_DIR . '/Views/admin/orders/document.php';
    }

    public function update(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/orders', true, 303);
            exit;
        }

        DemoGuard::blockIfDemo(false, '/admin/orders');
        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || $token === '' || !CSRF::validate($token)) {
            http_response_code(403);
            return;
        }

        $id = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $this->requireOrderAccess($id);
        $newStatus = $_POST['new_status'] ?? null;
        $adminMessage = $_POST['admin_message'] ?? '';
        $oldOrder = false;
        $errorKey = 'admin_order_transition_denied';

        try {
            if ($id !== false && is_string($newStatus) && is_string($adminMessage)) {
                $oldOrder = (new Order())->updateStatus($id, $newStatus, trim($adminMessage), $_POST['delivery_code'] ?? null,
                    (int)Session::get('user_id'), $_POST['provider_refund_reference'] ?? '');
            }
        } catch (DomainException|InvalidArgumentException $error) {
            $errorKey = $error->getMessage();
        } catch (Throwable $e) {
            error_log('Admin order status update failed');
        }

        if ($oldOrder) {
            AuditLog::record('order.status_update', 'order', $id, ['status' => $newStatus], isset($oldOrder['branch_id']) ? (int)$oldOrder['branch_id'] : null);
            if (!empty($oldOrder['user_id'])) {
                $this->notifyOrderUpdate((int)$oldOrder['user_id'], $id, $newStatus, trim($adminMessage));
            }
        }
        Session::set('toast_msg', lang($oldOrder ? 'admin_order_update_success' : $errorKey));
        Session::set('toast_type', $oldOrder ? 'success' : 'error');
        header('Location: /admin/orders', true, 303);
        exit;
    }

    public function courierReference(): void {
        AdminAccess::require('orders');
        DemoGuard::blockIfDemo(false, '/admin/orders');
        $id = Money::positiveInteger($_POST['order_id'] ?? null, 2147483647);
        $model = new Order();
        $order = $id === null ? false : $model->findById($id);
        if (!$order || $order['channel'] !== 'online' || $order['admin_hidden'] || $order['status'] === Order::AWAITING_PAYMENT) {
            Router::notFound();
            return;
        }
        $branch = isset($order['branch_id']) ? (int)$order['branch_id'] : null;
        AdminAccess::requireBranchAccess($branch, requireMultiBranch: false);
        $saved = false;
        try {
            $reference = Setting::optionalText($_POST['courier_reference'] ?? null, 120, 'courier_reference_invalid');
            $changed = $order['courier_reference'] !== $reference;
            $saved = !$changed || $model->setCourierReference($id, $reference, AdminAccess::branchId(requireMultiBranch: false));
            if ($saved && $changed) {
                AuditLog::record('order.courier_reference', 'order', $id, [], $branch);
            }
        } catch (InvalidArgumentException) {
            $saved = false;
        }
        Session::set('toast_msg', lang($saved ? 'courier_reference_saved' : 'courier_reference_invalid'));
        Session::set('toast_type', $saved ? 'success' : 'error');
        header('Location: /admin/orders', true, 303);
    }

    public function renewDeliveryCode(): void {
        DemoGuard::blockIfDemo(false, '/admin/orders');
        $id = Money::positiveInteger($_POST['order_id'] ?? null, 2147483647);
        $branchId = $this->requireOrderAccess($id, true);
        $saved = false;
        try {
            $saved = $id !== null && (new Order())->renewDeliveryCode($id);
            if ($saved) {
                AuditLog::record('order.renew_delivery_code', 'order', $id, [], $branchId);
                error_log(sprintf('Delivery code renewed: actor=%d order=%d', Session::get('user_id'), $id));
            }
        } catch (Throwable $error) {
            error_log('Delivery-code renewal failed: ' . $error);
        }
        Session::set('toast_msg', lang($saved ? 'delivery_code_renewed' : 'admin_order_transition_denied'));
        Session::set('toast_type', $saved ? 'success' : 'error');
        header('Location: /admin/orders', true, 303);
        exit;
    }

    private function notifyOrderUpdate(int $userId, int $id, string $status, string $adminMessage): void {
        $orderCode = Order::formatOrderNumber($id);
        $statusTranslations = [
            'قيد المراجعة' => 'Pending Review',
            'تم الشحن' => 'Shipped',
            'مكتمل' => 'Completed',
            'ملغي' => 'Cancelled',
        ];
        $statusEn = $statusTranslations[$status] ?? $status;
        $messageSuffix = $adminMessage !== '' ? "\n" . $adminMessage : '';

        try {
            (new Notification())->create(
                $userId,
                'order',
                $id,
                "تحديث الطلب {$orderCode}",
                "Order Update {$orderCode}",
                'الحالة: ' . $status . $messageSuffix,
                'Status: ' . $statusEn . $messageSuffix,
                '/my-orders/invoice?id=' . $id
            );
        } catch (Throwable $e) {
            error_log('Order update notification failed: ' . $e->getMessage());
        }
    }

    public function delete(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/orders');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/orders');
                exit;
            }
            
            $orderModel = new Order();
            $id = intval($_POST['id'] ?? 0);
            $branchId = $this->requireOrderAccess($id, true);
            
            $hidden = $id > 0 && $orderModel->delete($id);
            if ($hidden) {
                AuditLog::record('order.delete', 'order', $id, [], $branchId);
            }
            Session::set('toast_msg', lang($hidden ? 'admin_order_hide_success' : 'admin_order_transition_denied'));
            Session::set('toast_type', $hidden ? 'success' : 'error');
        }
        header('Location: /admin/orders');
        exit;
    }

    private function requireOrderAccess(int|false|null $id, bool $readBranch = false): ?int {
        if ((AdminAccess::branchId(requireMultiBranch: false) !== null || $readBranch) && $id > 0) {
            $order = (new Order())->findById($id);
            $branch = isset($order['branch_id']) ? (int)$order['branch_id'] : null;
            AdminAccess::requireBranchAccess($branch, requireMultiBranch: false);
            return $branch;
        }
        return null;
    }
}
