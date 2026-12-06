<?php
class UserProfileController {
    public function __construct() {
        if (!Session::get('user_id')) {
            header('Location: /login');
            exit;
        }
    }
    public function index(): void {
        $userModel = new User();
        $user = $userModel->findById(Session::get('user_id'));
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/profile.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }
    public function update(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userModel = new User();
            $data = [
                'name' => trim($_POST['name'] ?? '')
            ];
            // منعنا استقبال الإيميل من الفورم
            $userModel->updateProfile(Session::get('user_id'), $data);
            Session::set('user_name', $data['name']);
            header('Location: /profile?success=profile');
            exit;
        }
    }

    public function updatePassword(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userModel = new User();
            $userId = Session::get('user_id');
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $user = $userModel->findById($userId);

            // 1. التحقق من صحة كلمة المرور الحالية
            if (!password_verify($currentPassword, $user['password'])) {
                header('Location: /profile?error=wrong_current_password');
                exit;
            }

            // 2. التحقق من طول الكلمة الجديدة وتطابقها
            if (strlen($newPassword) < 8) {
                header('Location: /profile?error=short_password');
                exit;
            }
            if ($newPassword !== $confirmPassword) {
                header('Location: /profile?error=mismatch_password');
                exit;
            }

            // 3. التشفير والحفظ
            $sessionVersion = (int)Session::get('user_session_version');
            if (!$userModel->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT), $sessionVersion)) {
                header('Location: /login', true, 303);
                exit;
            }
            $user['session_version'] = $sessionVersion + 1;
            Session::authenticate($user);
            header('Location: /profile?success=password');
            exit;
        }
    }
    public function verifyEmail(): void {
        if (!CSRF::validate($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            return;
        }

        $notice = 'password_recovery_support';
        try {
            $users = new User();
            $id = (int)Session::get('user_id');
            $user = $users->findById($id);
            if ($user && $user['role'] === 'user' && !$user['is_banned'] && !DemoGuard::isEnabled()) {
                if (!empty($user['email_verified_at']) || !empty($user['google_subject'])) {
                    $notice = 'recovery_email_verified';
                } elseif (array_key_exists('code', $_POST)) {
                    $notice = $this->confirmEmailCode($users, $user, $_POST['code']);
                } elseif (Mailer::canSend() && SecurityBudget::consume('verify-email-send', (string)$id, 3, 1800)
                    && SecurityBudget::consume('verify-email-ip', RequestContext::clientIp(), 10, 1800)) {
                    $code = (string)random_int(10000000, 99999999);
                    if (Mailer::sendMail($user['email'], lang('recovery_verify_title'), sprintf(lang('recovery_verify_mail'), $code))) {
                        Session::set('recovery_email_challenge', [
                            'hash' => hash('sha256', $code), 'id' => $id, 'version' => (int)$user['session_version'],
                            'email' => $user['email'], 'expires' => time() + 1200,
                        ]);
                        $notice = 'recovery_email_sent';
                    }
                }
            }
        } catch (Throwable) {
            error_log('Unable to verify a recovery email address.');
        }
        Session::set('recovery_email_notice', $notice);
        header('Location: /profile#recovery-email', true, 303);
    }

    private function confirmEmailCode(User $users, array $user, mixed $value): string {
        $challenge = Session::get('recovery_email_challenge');
        if (!SecurityBudget::consume('verify-email-code', (string)$user['id'], 5, 1200)) {
            return 'password_recovery_retry';
        }
        $valid = is_array($challenge) && $challenge['expires'] > time()
            && $challenge['id'] === (int)$user['id'] && $challenge['version'] === (int)$user['session_version']
            && $challenge['email'] === $user['email'] && is_string($value) && preg_match('/^[0-9]{8}$/D', $value)
            && hash_equals($challenge['hash'], hash('sha256', $value));
        if ($valid && $users->verifyEmail((int)$user['id'], $user['email'], (int)$user['session_version'])) {
            Session::remove('recovery_email_challenge');
            return 'recovery_email_verified';
        }
        return 'recovery_email_invalid';
    }

    public function orders(): void {
        $orderModel = new Order();
        $orders = $orderModel->getByUserId(Session::get('user_id'));
        $settings = (new Setting())->getSettings();
        $orderReturns = Setting::isFeatureEnabled('returns_refunds', $settings)
            ? (new ReturnRequest())->customerOrders((int)Session::get('user_id'), $orders, $settings) : [];
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/my_orders.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function requestReturn(): void {
        $json = AdminAccess::expectsJson();
        DemoGuard::blockIfDemo($json, '/my-orders');
        try {
            $id = (new ReturnRequest())->createCustomerRequest((int)Session::get('user_id'), $_POST);
            if ($json) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(201);
                echo json_encode(['success' => true, 'return_id' => $id]);
                return;
            }
            Session::set('order_flash_success', lang('return_pending'));
            header('Location: /my-orders', true, 303);
        } catch (DomainException|InvalidArgumentException $error) {
            $status = $error->getCode() === 403 ? 403 : 422;
            $this->returnError(lang($error->getMessage()), $status, $json);
        } catch (Throwable $error) {
            error_log('Customer return could not be submitted: ' . $error->getMessage());
            $this->returnError(lang('return_save_failed'), 500, $json);
        }
    }

    private function returnError(string $message, int $status, bool $json): void {
        if ($json) {
            header('Content-Type: application/json; charset=UTF-8');
            http_response_code($status);
            echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
            return;
        }
        http_response_code($status);
        Session::set('order_flash_error', $message);
        $this->orders();
    }

    public function cancelOrder(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!CSRF::validate($_POST['csrf_token'] ?? '')) {
                header('Location: /my-orders?cancel_error=Invalid CSRF Token');
                exit;
            }
            $orderId = (int)($_POST['order_id'] ?? 0);
            $userId = Session::get('user_id');
            if ($orderId && $userId) {
                $orderModel = new Order();
                $result = $orderModel->cancelUserOrder($orderId, (int)$userId);
                if ($result === 'online_paid_restriction') {
                    $_SESSION['order_flash_error'] = lang('cancel_online_error_msg');
                } else if ($result === 'cancelled') {
                    $_SESSION['order_flash_success'] = lang('cancel_success_msg');
                } else {
                    $_SESSION['order_flash_error'] = lang('msg_cant_cancel');
                }
            }
            header('Location: /my-orders');
            exit;
        }
    }

    public function hideOrder(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!CSRF::validate($_POST['csrf_token'] ?? '')) {
                header('Location: /my-orders?cancel_error=Invalid CSRF Token');
                exit;
            }
            $orderId = (int)($_POST['order_id'] ?? 0);
            $userId = Session::get('user_id');
            if ($orderId && $userId) {
                $orderModel = new Order();
                $orderModel->hideUserOrder($orderId, $userId);
            }
            header('Location: /my-orders');
            exit;
        }
    }
    public function messages(): void {
        $messageModel = new Message();
        $messages = $messageModel->getByUserId(Session::get('user_id'));
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/my_messages.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }
    public function sendMessage(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $messageModel = new Message();
            $data = [
                'user_id' => Session::get('user_id'),
                'subject' => $_POST['subject'] ?? 'بدون عنوان',
                'message' => $_POST['message'] ?? ''
            ];
            $messageModel->create($data);
            header('Location: /my-messages?success=1');
            exit;
        }
    }

    public function toggleFavorite(): void {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            exit;
        }
        
        $userId = Session::get('user_id');
        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $productId = $input['product_id'] ?? null;
        $csrfToken = $input['csrf_token'] ?? '';

        if (!CSRF::validate($csrfToken)) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid CSRF token']);
            exit;
        }

        if (!$productId) {
            http_response_code(400);
            echo json_encode(['error' => 'Product ID required']);
            exit;
        }

        $favoriteModel = new Favorite();
        $status = $favoriteModel->toggleFavorite((int)$userId, (int)$productId);
        
        echo json_encode(['success' => true, 'status' => $status]);
        exit;
    }

    public function invoice(): void {
        $orderId = (int)($_GET['id'] ?? 0);
        if (!$orderId) {
            header('Location: /my-orders');
            exit;
        }

        $orderModel = new Order();
        $order = $orderModel->getByIdAndUser($orderId, (int)Session::get('user_id'));

        if (!$order || ($order['status'] ?? '') === 'بانتظار الدفع' || ($order['payment_status'] ?? '') === 'failed') {
            header('Location: /my-orders');
            exit;
        }

        $settingModel = new Setting();
        $settings = $settingModel->getSettings();
        $products = json_decode($order['products'] ?? '[]', true) ?: [];

        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/order_invoice.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

}
