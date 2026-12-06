<?php
class AdminUserController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
        AdminAccess::requireFullAdmin(AdminAccess::expectsJson((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)));
    }

    public function index(): void {
        $userModel = new User();
        $searchQuery = trim($_GET['search'] ?? '');
        
        if (!empty($searchQuery)) {
            $users = $userModel->searchByNameOrEmail($searchQuery);
        } else {
            $users = $userModel->getAll();
        }
        $totalUsers = count($users);
        $staffBranchesEnabled = Plan::hasFeature('multi_branch');
        $staffBranches = $staffBranchesEnabled ? (new Branch())->all() : [];
        $staffBranchLabels = array_combine(array_column($staffBranches, 'id'), array_map(Branch::label(...), $staffBranches));
        if (Plan::limit('admins') !== null) {
            $planQuota = Plan::usageSummary(['admins' => $userModel->countEnabledAdmins()])['admins'];
        }
        $totalAdmins = count(array_filter($users, function($u) { return ($u['role'] ?? '') === 'admin'; }));
        $showSearch = true;
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type']);
        $pageIcon = 'fa-users';
        $pageTitle = 'إدارة المستخدمين';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/users/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function add(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/users');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }

            $userModel = new User();
            $fname = trim($_POST['fname'] ?? '');
            $lname = trim($_POST['lname'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'user';
            $branch = $this->submittedBranch();
            $permissions = $this->submittedPermissions();
            if ($permissions !== null && $role !== 'admin') {
                $this->rejectPrivilegeChange('admin_invalid_role');
            }
            if (!in_array($role, ['user', 'admin'], true)) {
                $this->rejectPrivilegeChange('admin_invalid_role');
            }
            if ($role === 'admin') {
                $this->requireAdminCapacity($userModel);
                $this->requireAdminOtp($_POST['otp_code'] ?? null);
            }

            if (!empty($fname) && !empty($lname) && !empty($email) && !empty($password)) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $_SESSION['toast_msg'] = 'صيغة البريد الإلكتروني غير صحيحة.';
                    $_SESSION['toast_type'] = 'error';
                } elseif (strlen($password) < 8) {
                    $_SESSION['toast_msg'] = 'كلمة المرور يجب أن تكون 8 أحرف على الأقل.';
                    $_SESSION['toast_type'] = 'error';
                } else {
                    $fname = htmlspecialchars($fname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $lname = htmlspecialchars($lname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $existing = $userModel->findByEmail($email);
                    if ($existing) {
                        $_SESSION['toast_msg'] = 'البريد الإلكتروني مستخدم بالفعل.';
                        $_SESSION['toast_type'] = 'error';
                    } else {
                        try {
                            $created = $userModel->create([
                                'name' => $fname . ' ' . $lname,
                                'email' => $email,
                                'password' => $password,
                                'role' => $role,
                                'admin_permissions' => $permissions,
                                'branch_id' => $permissions === null ? null : $branch,
                            ]);
                        } catch (DomainException $error) {
                            $this->rejectQuota($error);
                        }
                        if ($created) {
                            AuditLog::record('user.create', 'user', $created, ['role' => $role], $permissions === null ? null : $branch);
                        }
                        if ($created && $role === 'admin') {
                            error_log(sprintf('Admin account created: actor=%d target=%d', Session::get('user_id'), $created));
                        }
                        $_SESSION['toast_msg'] = 'تم إضافة المستخدم بنجاح.';
                        $_SESSION['toast_type'] = 'success';
                    }
                }
            } else {
                $_SESSION['toast_msg'] = 'يرجى ملء جميع الحقول المطلوبة.';
                $_SESSION['toast_type'] = 'error';
            }
        }
        header('Location: /admin/users');
        exit;
    }

    private function rejectPrivilegeChange(string $key): never {
        Session::set('toast_msg', lang($key));
        Session::set('toast_type', 'error');
        header('Location: /admin/users', true, 303);
        exit;
    }

    private function requireAdminCapacity(User $users, ?array $target = null): void {
        if (Plan::limit('admins') === null || ($target !== null
            && ($target['role'] === 'admin' || (int)$target['is_banned'] !== 0))) {
            return;
        }
        try {
            Plan::requireCapacity('admins', $users->countEnabledAdmins());
        } catch (DomainException $error) {
            $this->rejectQuota($error);
        }
    }

    private function rejectQuota(DomainException $error): never {
        if (!$this->reportQuotaError($error)) {
            $this->rejectPrivilegeChange($error->getMessage());
        }
        header('Location: /admin/users', true, 303);
        exit;
    }

    private function reportQuotaError(DomainException $error): bool {
        if ($error->getMessage() === 'staff_forbidden_message') {
            AdminAccess::forbid();
        }
        return Plan::quotaNotice('admins', $error);
    }

    private function requireAdminOtp(mixed $code): void {
        if (ADMIN_OTP_SECRET === '') {
            Session::remove('admin_otp_challenge');
            $this->rejectPrivilegeChange('admin_otp_not_configured');
        }
        try {
            $accepted = GoogleAuthenticator::consume(ADMIN_OTP_SECRET, $code, (int)Session::get('user_id'));
        } catch (Throwable $error) {
            error_log('Administrator OTP verification failed: ' . $error);
            $accepted = false;
        }
        if (!$accepted) {
            $this->rejectPrivilegeChange('admin_otp_invalid');
        }
    }

    public function updatePermissions(): void {
        DemoGuard::blockIfDemo(false, '/admin/users');
        $branch = $this->submittedBranch();
        $permissions = $this->submittedPermissions(true);
        $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->rejectPrivilegeChange('admin_invalid_role');
        }
        if ($permissions === null) {
            $this->requireAdminOtp($_POST['otp_code'] ?? null);
        }

        $preserveBranch = !array_key_exists('branch_id', $_POST);
        $this->applyUserChange(fn(): bool => (new User())->updatePermissions($id, $permissions, $branch, $preserveBranch),
            'staff_permissions_saved', 'permissions_update', $id, ['scoped' => $permissions !== null], $branch);
        header('Location: /admin/users', true, 303);
    }

    private function submittedBranch(): ?int {
        try {
            return (new Branch())->assignment($_POST['branch_id'] ?? null);
        } catch (DomainException $error) {
            if ($error->getMessage() === 'plan_feature_unavailable') {
                AdminAccess::forbid(false, 'plan_feature_unavailable');
            }
            $this->rejectPrivilegeChange($error->getMessage());
        }
    }

    private function submittedPermissions(bool $editing = false): ?array {
        if (!$editing && !array_key_exists('admin_access', $_POST) && !array_key_exists('admin_permissions', $_POST)) {
            return null;
        }
        if (!Plan::hasFeature('staff_permissions')) {
            AdminAccess::forbid(false, 'staff_feature_locked');
        }
        $mode = $_POST['admin_access'] ?? 'scoped';
        if (!in_array($mode, ['full', 'scoped'], true)) {
            $this->rejectPrivilegeChange('admin_invalid_role');
        }
        return $mode === 'full' ? null : AdminAccess::sanitizePermissions($_POST['admin_permissions'] ?? []);
    }

    private function isSuperAdminUser(int $userId): bool {
        if (OWNER_EMAIL === '') {
            return false;
        }

        $user = (new User())->findById($userId);
        return $user && AdminAccess::isOwnerEmail($user['email']);
    }

    public function updateRole(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        DemoGuard::blockIfDemo(false, '/admin/users');
        if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
            $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
            $_SESSION['toast_type'] = 'error';
            header('Location: /admin/users');
            exit;
        }
        $userModel = new User();
        $id = intval($_POST['user_id'] ?? 0);
        $new_role = $_POST['new_role'] ?? 'user';
        
        if ($id > 0 && $this->isSuperAdminUser($id)) {
            $_SESSION['toast_msg'] = 'لا يمكن تعديل أو حذف حساب المالك الأساسي للنظام.';
            $_SESSION['toast_type'] = 'error';
            header('Location: /admin/users');
            exit;
        }
        
        if ($new_role === 'admin') {
            $target = $userModel->findById($id);
            if ($target) {
                $this->requireAdminCapacity($userModel, $target);
            }
            $_SESSION['toast_msg'] = 'الترقية لمدير تتطلب التحقق من الرمز.';
            $_SESSION['toast_type'] = 'error';
            header('Location: /admin/users');
            exit;
        }
        
        if ($new_role !== 'user') {
            $this->rejectPrivilegeChange('admin_invalid_role');
        }
        if ($id > 0 && $id !== (int)Session::get('user_id')) {
            $this->applyUserChange(fn(): bool => $userModel->updateRole($id, $new_role),
                'admin_user_role_updated', 'role_update', $id, ['role' => $new_role]);
        }
    }
    header('Location: /admin/users');
    exit;
}
    public function requestOtp(): void {
    DemoGuard::blockIfDemo(true);
    header('Content-Type: application/json; charset=UTF-8');
    $token = $_POST['csrf_token'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !CSRF::validate($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => lang('category_csrf_failed')]);
        exit;
    }
    if (ADMIN_OTP_SECRET === '') {
        Session::remove('admin_otp_challenge');
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => lang('admin_otp_not_configured')]);
        exit;
    }
    $id = intval($_POST['user_id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false]); exit; }
    if ($this->isSuperAdminUser($id)) { echo json_encode(['success' => false]); exit; }
    
    Session::set('admin_otp_challenge', [
        'actor' => (int)Session::get('user_id'),
        'target' => $id,
        'expires_at' => time() + 300,
    ]);
    echo json_encode(['success' => true, 'message' => 'افتح تطبيق Google Authenticator على هاتفك للحصول على الكود']);
    exit;
}

    public function verifyRoleOtp(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/users');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }

            $challenge = Session::get('admin_otp_challenge');
            if (!is_array($challenge) || $challenge['actor'] !== (int)Session::get('user_id')
                || $challenge['expires_at'] <= time()) {
                Session::remove('admin_otp_challenge');
                $this->rejectPrivilegeChange('admin_otp_invalid');
            }
            $userId = $challenge['target'];
            $userModel = new User();
            $target = $userModel->findById($userId);
            if ($target) {
                $this->requireAdminCapacity($userModel, $target);
            }
            $this->requireAdminOtp($_POST['otp_code'] ?? null);

            if ($userId > 0) {
                if ($this->isSuperAdminUser((int)$userId)) {
                    Session::remove('admin_otp_challenge');
                    $_SESSION['toast_msg'] = 'لا يمكن تعديل أو حذف حساب المالك الأساسي للنظام.';
                    $_SESSION['toast_type'] = 'error';
                    header('Location: /admin/users');
                    exit;
                }
                try {
                    if (!$target || !$userModel->updateRole($userId, 'admin')) {
                        $this->rejectPrivilegeChange('admin_invalid_role');
                    }
                } catch (DomainException $error) {
                    Session::remove('admin_otp_challenge');
                    $this->rejectQuota($error);
                }
                Session::remove('admin_otp_challenge');
                AuditLog::record('user.role_update', 'user', $userId, ['role' => 'admin']);
                error_log(sprintf('Admin role granted: actor=%d target=%d', Session::get('user_id'), $userId));
                $_SESSION['toast_msg'] = 'تم منح صلاحيات المدير بنجاح.';
                $_SESSION['toast_type'] = 'success';
            } else {
                $_SESSION['toast_msg'] = 'طلب غير صالح.';
                $_SESSION['toast_type'] = 'error';
            }
        }
        header('Location: /admin/users');
        exit;
    }

    public function ban(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/users');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }

            $userModel = new User();
            $id = intval($_POST['user_id'] ?? 0);
            $current_status = intval($_POST['current_status'] ?? 0);
            if ($id > 0 && $this->isSuperAdminUser($id)) {
                $_SESSION['toast_msg'] = 'لا يمكن تعديل أو حذف حساب المالك الأساسي للنظام.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }
            if ($id > 0 && $id !== (int)Session::get('user_id')) {
                $new_status = $current_status ? 0 : 1;
                $this->applyUserChange(fn(): bool => $userModel->toggleBan($id, $new_status),
                    $new_status ? 'admin_user_banned' : 'admin_user_unbanned', 'ban_toggle', $id, ['banned' => (bool)$new_status]);
            }
        }
        header('Location: /admin/users');
        exit;
    }

    public function delete(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/users');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }
            $userModel = new User();
            $id = intval($_POST['id'] ?? 0);
            if ($id > 0 && $this->isSuperAdminUser($id)) {
                $_SESSION['toast_msg'] = 'لا يمكن تعديل أو حذف حساب المالك الأساسي للنظام.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/users');
                exit;
            }
            if ($id > 0 && $id !== (int)Session::get('user_id')) {
                $this->applyUserChange(fn(): bool => $userModel->delete($id), 'admin_user_deleted', 'delete', $id);
            }
        }
        header('Location: /admin/users');
        exit;
    }

    private function applyUserChange(callable $change, string $success, string $action, int $id, array $details = [], ?int $branchId = null): void {
        try {
            $saved = $change();
            if ($saved) {
                AuditLog::record('user.' . $action, 'user', $id, $details, $branchId);
            }
            $_SESSION['toast_msg'] = lang($saved ? $success : 'admin_invalid_role');
            $_SESSION['toast_type'] = $saved ? 'success' : 'error';
        } catch (DomainException $error) {
            if ($this->reportQuotaError($error)) {
                return;
            }
            $_SESSION['toast_msg'] = lang($error->getMessage());
            $_SESSION['toast_type'] = 'error';
        }
    }
}
