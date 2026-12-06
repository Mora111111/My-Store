<?php

class AuthController
{
    public function showAdminLogin(): void
    {
        if (($_GET['setup'] ?? null) === '1') {
            $locale = $_GET['locale'] ?? null;
            if (in_array($locale, ['ar', 'en'], true)) {
                Session::set('lang', $locale);
                Language::load();
            }
            $this->renderRecovery('reset_password', adminSetup: true);
            return;
        }
        $this->showLogin(true);
    }

    public function adminLogin(): void
    {
        if (($_GET['setup'] ?? null) === '1') {
            $this->resetPassword(true);
            return;
        }
        $this->login(true);
    }

    public function showLogin(bool $adminLogin = false): void
    {
        if (array_key_exists('return_to', $_GET)) {
            Session::set('login_return_to', self::checkoutReturn($_GET['return_to']));
        }
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/login.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function login(bool $adminLogin = false): void
    {
        $value = $_POST['email'] ?? null;
        $email = is_string($value) && strlen($value) <= 255 ? trim($value) : '';
        $value = $_POST['password'] ?? null;
        $password = is_string($value) && strlen($value) <= 4096 ? $value : '';
        $user = null;

        try {
            if (SecurityBudget::consume('password-source', RequestContext::clientIp(), 40, 300)) {
                $user = $this->verifyPassword($email, $password);
            }
        } catch (Throwable $error) {
            error_log('Password login verification failed: ' . $error);
        }

        if (!$user || ($adminLogin && $user['role'] !== 'admin')) {
            Session::set('login_error', lang('auth_bad_credentials'));
            header('Location: ' . ($adminLogin ? '/admin/login' : '/login'), true, 303);
            exit;
        }
        $this->finishLogin($user, $adminLogin ? null : Session::get('login_return_to'), $user['role'] === 'admin' ? '/admin' : '/');
    }

    private static function checkoutReturn(mixed $target): ?string
    {
        return RequestContext::localPath($target) === '/checkout' ? '/checkout' : null;
    }

    private function finishLogin(array $user, mixed $target, string $fallback): never
    {
        Session::remove('login_return_to');
        Session::authenticate($user);
        header('Location: ' . (self::checkoutReturn($target) ?? $fallback), true, 303);
        exit;
    }

    private function verifyPassword(string $email, string $password): ?array
    {
        $users = new User();
        $found = $email === '' ? false : $users->findByEmail($email);
        $dummy = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!$found) {
            password_verify($password, $dummy);
            return null;
        }

        $db = Database::getInstance()->getConnection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT *, lockout_until > CURRENT_TIMESTAMP AS locked_now FROM elogin WHERE id = ? FOR UPDATE');
            $stmt->execute([$found['id']]);
            $user = $stmt->fetch();
            $hash = $user['password'] ?? null;
            $hasPassword = is_string($hash) && $hash !== '';
            $valid = password_verify($password, $hasPassword ? $hash : $dummy) && $hasPassword;
            if (!$user || $user['is_banned'] || $user['locked_now'] || !in_array($user['role'], ['user', 'admin'], true)) {
                $db->commit();
                return null;
            }

            if ($valid) {
                $db->prepare('UPDATE elogin SET failed_attempts = 0, lockout_until = NULL WHERE id = ?')->execute([$user['id']]);
            } else {
                $attempts = $user['lockout_until'] === null ? (int)$user['failed_attempts'] + 1 : 1;
                $sql = 'UPDATE elogin SET failed_attempts = ?, lockout_until = CASE WHEN ? >= 5 THEN DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE) ELSE NULL END WHERE id = ?';
                $db->prepare($sql)->execute([$attempts, $attempts, $user['id']]);
            }
            $db->commit();
            return $valid ? $user : null;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public function showSignup(?string $error = null): void
    {
        $error ??= is_string($_GET['error'] ?? null) ? $_GET['error'] : '';
        $success = "";
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/signup.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function register(): void
    {
        $error = 'public_form_invalid';
        try {
            if (!SecurityBudget::consume('signup-source', RequestContext::clientIp(), 5, 900)) {
                header('Retry-After: 900');
                http_response_code(429);
                $this->showSignup(lang('public_form_rate_limited'));
                return;
            }

            $username = RequestContext::formText($_POST['username'] ?? null, 100);
            $email = RequestContext::formText($_POST['email'] ?? null, 255);
            $password = $_POST['password'] ?? null;
            if ($username !== null && mb_strlen(htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'UTF-8') <= 100
                && $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL)
                && is_string($password) && strlen($password) >= 8 && strlen($password) <= 72
                && !str_contains($password, "\0") && mb_check_encoding($password, 'UTF-8')
                && $password === ($_POST['confirm_password'] ?? null) && ($_POST['accept'] ?? null) === 'yes') {
                $error = Turnstile::signupError($_POST['cf-turnstile-response'] ?? null);
                if ($error === null) {
                    $users = new User();
                    if ($users->findByEmail($email)) {
                        $error = 'msg_email_exists';
                    } elseif ($users->create(['name' => $username, 'email' => $email, 'password' => $password, 'role' => 'user'])) {
                        header('Location: /login?registered=1', true, 303);
                        return;
                    } else {
                        $error = 'public_form_unavailable';
                    }
                }
            }
        } catch (Throwable $failure) {
            if ($failure instanceof PDOException && (int)($failure->errorInfo[1] ?? 0) === 1062) {
                $error = 'msg_email_exists';
            } else {
                error_log('Unable to process storefront signup.');
                $error = 'public_form_unavailable';
            }
        }

        http_response_code(match ($error) {
            'public_form_unavailable', 'turnstile_not_configured' => 503,
            default => 422,
        });
        $this->showSignup(lang($error));
    }

    public function showForgotPassword(): void
    {
        $notice = Session::get('password_recovery_notice');
        Session::remove('password_recovery_notice');
        $this->renderRecovery('forgot_password', $notice);
    }

    public function requestPasswordReset(): void
    {
        if (!$this->validRecoveryPost()) {
            return;
        }
        $notice = PasswordRecovery::available() && !DemoGuard::isEnabled()
            ? 'password_recovery_requested' : 'password_recovery_support';
        if ($notice === 'password_recovery_requested') {
            $value = $_POST['email'] ?? null;
            $email = is_string($value) && strlen($value) <= 255 ? strtolower(trim($value)) : '';
            try {
                if (SecurityBudget::consume('recovery-ip', RequestContext::clientIp(), 8, 900)
                    && filter_var($email, FILTER_VALIDATE_EMAIL)
                    && SecurityBudget::consume('recovery-email', $email, 3, 1800)) {
                    (new PasswordRecovery())->queue($email);
                }
            } catch (Throwable) {
                error_log('Unable to queue a password recovery request.');
            }
        }
        Session::set('password_recovery_notice', $notice);
        header('Cache-Control: no-store');
        header('Location: /forgot-password', true, 303);
    }

    public function showResetPassword(): void
    {
        $this->renderRecovery('reset_password');
    }

    public function resetPassword(bool $adminSetup = false): void
    {
        if (!$this->validRecoveryPost()) {
            return;
        }
        if (DemoGuard::isEnabled()) {
            Session::set('password_recovery_notice', 'password_recovery_support');
        }
        DemoGuard::blockIfDemo(false, '/forgot-password');

        $token = PasswordRecovery::token($_POST['token'] ?? null);
        $password = $_POST['password'] ?? null;
        $confirm = $_POST['confirm_password'] ?? null;
        try {
            if (!SecurityBudget::consume('reset-ip', RequestContext::clientIp(), 15, 900)
                || !SecurityBudget::consume('reset-session', (string)Session::analyticsKey(), 8, 900)) {
                $this->renderRecovery('reset_password', 'password_recovery_retry', $token, 429, $adminSetup);
                return;
            }
            if ($token === null) {
                $this->renderRecovery('reset_password', 'password_recovery_invalid', null, 422, $adminSetup);
                return;
            }
            if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
                || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12) {
                $this->renderRecovery('reset_password', 'password_recovery_strength', $token, 422, $adminSetup);
                return;
            }
            if ($password !== $confirm) {
                $this->renderRecovery('reset_password', 'password_recovery_mismatch', $token, 422, $adminSetup);
                return;
            }
            if (!(new PasswordRecovery())->consume($token, $password, $adminSetup)) {
                $this->renderRecovery('reset_password', 'password_recovery_invalid', null, 422, $adminSetup);
                return;
            }
        } catch (Throwable) {
            error_log('Unable to complete password recovery.');
            $this->renderRecovery('reset_password', 'password_recovery_support', null, 503, $adminSetup);
            return;
        }

        $_SESSION = ['lang' => Session::get('lang') ?? 'ar'];
        if (!session_regenerate_id(true)) {
            Session::destroy();
        }
        Session::set('password_recovery_success', true);
        header('Cache-Control: no-store');
        header('Location: ' . ($adminSetup ? '/admin/login' : '/login'), true, 303);
    }

    private function validRecoveryPost(): bool
    {
        if (!CSRF::validate($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            return false;
        }
        return true;
    }

    private function renderRecovery(string $view, ?string $notice = null, ?string $token = null, int $status = 200, bool $adminSetup = false): void
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        require APP_DIR . '/Views/layouts/header.php';
        require APP_DIR . '/Views/pages/' . $view . '.php';
        require APP_DIR . '/Views/layouts/footer.php';
    }

    public function adminLogout(): void
    {
        $this->logout(true);
    }

    public function logout(bool $adminLogout = false): void
    {
        Session::destroy();
        header('Location: ' . ($adminLogout ? '/admin/login' : '/'));
        exit;
    }

    private function getGoogleRedirectUri(): string {
        return rtrim(BASE_URL, '/') . '/auth/google/callback';
    }

    private function isGoogleConfigured(): bool {
        return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '' && BASE_URL !== '/';
    }

    public function googleLogin(): void
    {
        if (!$this->isGoogleConfigured()) {
            $this->googleError('google_not_configured');
        }
        $this->beginGoogleFlow();
    }

    public function googleLink(): void
    {
        if (!Session::isLoggedIn()) {
            header('Location: /login', true, 303);
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || $token === '' || !CSRF::validate($token)) {
            http_response_code(403);
            return;
        }

        if (!$this->isGoogleConfigured()) {
            $this->googleError('google_not_configured', true);
        }
        $user = (new User())->findById((int)Session::get('user_id'));
        $password = $_POST['current_password'] ?? null;
        if (!$user || !is_string($password) || !password_verify($password, (string)$user['password'])) {
            $this->googleError('wrong_current_password', true);
        }

        $this->beginGoogleFlow((int)$user['id'], (int)Session::get('user_session_version'));
    }

    private function beginGoogleFlow(?int $linkUserId = null, ?int $linkVersion = null): never
    {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        Session::set('google_oauth', [
            'state' => $state,
            'verifier' => $verifier,
            'expires_at' => time() + 600,
            'user_id' => $linkUserId,
            'version' => $linkVersion,
            'return_to' => $linkUserId === null ? self::checkoutReturn(Session::get('login_return_to')) : null,
        ]);

        $query = http_build_query([
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => $this->getGoogleRedirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'prompt' => 'select_account',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
        header('Cache-Control: no-store');
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $query, true, 303);
        exit;
    }

    public function googleCallback(): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');

        $flow = Session::get('google_oauth');
        $state = $_GET['state'] ?? null;
        $code = $_GET['code'] ?? null;
        if (!is_array($flow) || !is_string($state) || !hash_equals($flow['state'], $state)) {
            $this->googleError('google_auth_failed');
        }
        Session::remove('google_oauth');
        $linking = $flow['user_id'] !== null;

        if (!$this->isGoogleConfigured() || $flow['expires_at'] <= time() || !is_string($code)
            || $code === '' || strlen($code) > 4096) {
            $this->googleError('google_auth_failed', $linking);
        }
        if ($linking && ($flow['user_id'] !== Session::get('user_id')
            || $flow['version'] !== Session::get('user_session_version'))) {
            $this->googleError('google_auth_failed');
        }

        $token = $this->googleRequest('https://oauth2.googleapis.com/token', [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'client_id' => GOOGLE_CLIENT_ID,
                'client_secret' => GOOGLE_CLIENT_SECRET,
                'redirect_uri' => $this->getGoogleRedirectUri(),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'code_verifier' => $flow['verifier'],
            ]),
        ]);
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || !preg_match('/^[A-Za-z0-9._~+\/=-]+$/D', $accessToken)) {
            $this->googleError('google_auth_failed', $linking);
        }

        $identity = $this->googleRequest('https://openidconnect.googleapis.com/v1/userinfo', [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
        ]);
        $subject = $identity['sub'] ?? null;
        $email = $identity['email'] ?? null;
        if (!is_string($subject) || !preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($identity['email_verified'] ?? false) !== true) {
            $this->googleError('google_auth_failed', $linking);
        }

        $users = new User();
        try {
            if ($linking) {
                $user = $users->findById($flow['user_id']);
                if (!$user || strcasecmp($email, $user['email']) !== 0
                    || !$users->linkGoogle((int)$user['id'], $subject, $flow['version'])) {
                    $this->googleError('google_link_failed', true);
                }
                Session::set('google_link_message', 'google_link_success');
                header('Location: /profile', true, 303);
                exit;
            }

            $user = $users->findByGoogleSubject($subject);
            if (!$user) {
                if ($users->findByEmail($email)) {
                    $this->googleError('google_link_required');
                }
                $name = is_string($identity['name'] ?? null) ? mb_substr(trim($identity['name']), 0, 100, 'UTF-8') : '';
                if ($name === '' || mb_strlen(htmlspecialchars($name), 'UTF-8') > 100) {
                    $name = lang('google_user_name');
                }
                $id = $users->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => bin2hex(random_bytes(32)),
                    'role' => 'user',
                    'google_subject' => $subject,
                ]);
                $user = $id ? $users->findById($id) : false;
            }
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $this->googleError($linking ? 'google_link_failed' : 'google_link_required', $linking);
        }

        if (!$user || !in_array($user['role'], ['user', 'admin'], true)) {
            $this->googleError('google_auth_failed');
        }
        if ($user['is_banned']) {
            $this->googleError('account_banned_msg');
        }

        $this->finishLogin($user, $flow['return_to'] ?? null, '/');
    }

    private function googleRequest(string $url, array $options): ?array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        try {
            curl_setopt_array($ch, $options + [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
            ]);
            $body = curl_exec($ch);
            if (!is_string($body) || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
                return null;
            }
            $result = json_decode($body, true);
            return is_array($result) ? $result : null;
        } finally {
            curl_close($ch);
        }
    }

    private function googleError(string $key, bool $linking = false): never
    {
        if ($linking && Session::isLoggedIn()) {
            Session::set('google_link_message', $key);
            header('Location: /profile', true, 303);
        } else {
            Session::set('login_error', lang($key));
            header('Location: /login', true, 303);
        }
        exit;
    }
}
