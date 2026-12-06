<?php
class PaymentController {
    private const TEST_WALLET_PHONE = '01010101010';
    private const PAYMENT_HOSTS = ['accept.paymob.com', 'accept.paymobsolutions.com'];

    public static function isMethodConfigured(string $method): bool {
        if (!Plan::hasFeature('online_payment') || PAYMOB_API_KEY === '' || PAYMOB_HMAC_SECRET === '') {
            return false;
        }

        return match ($method) {
            'online_wallet' => PAYMOB_WALLET_INTEGRATION_ID > 0,
            'online', 'online_card' => PAYMOB_CARD_INTEGRATION_ID > 0 && PAYMOB_IFRAME_ID > 0,
            default => false,
        };
    }

    public function showPay(): void {
        $this->requireOnlinePlan();
        $order = $this->ownedReservation($_GET['order_id'] ?? null);
        header('Cache-Control: no-store');
        $orderId = (int)$order['id'];
        $heading = htmlspecialchars(lang('checkout'), ENT_QUOTES, 'UTF-8');
        $button = htmlspecialchars(lang('payment_continue'), ENT_QUOTES, 'UTF-8');
        $totalLabel = htmlspecialchars(lang('order_total_title'), ENT_QUOTES, 'UTF-8');
        $amount = htmlspecialchars(Money::formatNumber($order['total_price']) . ' ' . Setting::orderCurrency($order), ENT_QUOTES, 'UTF-8');
        self::renderPaymentHead();
        echo '<main class="container"><h1>' . $heading . '</h1><p>' . $totalLabel . ' <strong>' . $amount . '</strong></p><form method="POST" action="/payment/pay">'
            . CSRF::getField() . '<input type="hidden" name="order_id" value="' . $orderId . '">'
            . '<button class="home_btn" type="submit">' . $button . '</button></form></main>';
    }

    public function pay(): void {
        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || $token === '' || !CSRF::validate($token)) {
            http_response_code(403);
            return;
        }

        $this->requireOnlinePlan();
        $order = $this->ownedReservation($_POST['order_id'] ?? null);
        $orderId = (int)$order['id'];
        $userId = (int)$order['user_id'];
        $settings = (new Setting())->getSettings();
        $method = $order['payment_method'];
        if (!Setting::isFeatureEnabled('online_payment', $settings) || !self::isMethodConfigured($method)) {
            $this->failPayment('paymob_not_configured', 503);
        }

        $wallet = $method === 'online_wallet';
        $phone = $this->resolveBillingPhone((string)$order['phone'], $wallet);
        if ($phone === null) {
            $this->failPayment('paymob_invalid_phone', 422);
        }

        $integration = $wallet ? PAYMOB_WALLET_INTEGRATION_ID : PAYMOB_CARD_INTEGRATION_ID;
        $redirect = null;
        try {
            $payments = new Payment();
            if (!$payments->acquireInitiationLock($orderId)) {
                $this->failPayment('payment_result_pending', 409);
            }
            try {
                $prepared = $payments->prepareAttempt($orderId, $userId, $integration, PAYMOB_TEST_MODE);
                if ($prepared) {
                    $redirect = $this->startOrResume($payments, $prepared['order'], $prepared['attempt'], $wallet, $phone, $settings);
                }
            } finally {
                $payments->releaseInitiationLock($orderId);
            }
        } catch (Throwable $e) {
            error_log('Paymob initiation failed for order ' . $orderId);
        }

        if ($redirect === null) {
            $this->failPayment($wallet ? 'paymob_wallet_failed' : 'payment_provider_unavailable', 502);
        }
        $this->ownedReservation($orderId);
        Session::set('payment_checkout_order', $orderId);
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . $redirect, true, 303);
        exit;
    }

    private function ownedReservation(mixed $rawId): array {
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            header('Location: /login', true, 303);
            exit;
        }
        $orderId = self::positiveInteger($rawId);
        $order = $orderId !== null ? (new Order())->getByIdAndUser($orderId, $userId) : false;
        if (!$order || !Order::isPaymentReservation($order) || Order::paymentExpiresAt($order) <= time()) {
            header('Location: /my-orders', true, 303);
            exit;
        }
        return $order;
    }

    private function startOrResume(Payment $payments, array $order, array $attempt, bool $wallet, string $phone, array $settings): ?string {
        if ($this->validRedirect($attempt['redirect_url'] ?? null)) {
            return $attempt['redirect_url'];
        }
        if ($wallet && (bool)$attempt['wallet_started']) {
            return null;
        }

        $token = $this->requestAuthToken();
        if ($token === null) {
            return null;
        }
        $orderId = (int)$order['id'];
        $providerOrderId = self::positiveInteger($attempt['provider_order_id']);
        if ($providerOrderId === null) {
            $providerOrder = $this->request('https://accept.paymob.com/api/ecommerce/orders', [
                'auth_token' => $token,
                'delivery_needed' => 'false',
                'amount_cents' => (int)$attempt['amount_cents'],
                'currency' => $attempt['currency'],
                'merchant_order_id' => $attempt['merchant_reference'],
            ]);
            $providerOrderId = self::positiveInteger($providerOrder['id'] ?? null);
            if ($providerOrderId === null || !$payments->bindProviderOrder($orderId, $providerOrderId)) {
                return null;
            }
        }

        $customer = (new User())->findById((int)$order['user_id']);
        $email = $this->resolveBillingEmail($customer['email'] ?? '', $settings['email'] ?? '');
        $paymentToken = $this->requestPaymentToken($token, $providerOrderId, $order, $attempt, $phone, $email);
        if ($paymentToken === null) {
            return null;
        }

        if (!$wallet) {
            $redirect = 'https://accept.paymob.com/api/acceptance/iframes/' . PAYMOB_IFRAME_ID
                . '?payment_token=' . rawurlencode($paymentToken);
        } else {
            if (!$payments->beginWalletRequest($orderId)) {
                return null;
            }
            $walletResponse = $this->startWallet($phone, $paymentToken);
            $redirect = $this->walletRedirect($walletResponse);
            if ($redirect === null && PAYMOB_TEST_MODE && $phone !== self::TEST_WALLET_PHONE
                && self::providerBoolean($walletResponse['pending'] ?? null) === false
                && self::providerBoolean($walletResponse['success'] ?? null) === false) {
                $retryToken = $this->requestPaymentToken($token, $providerOrderId, $order, $attempt, self::TEST_WALLET_PHONE, $email);
                if ($retryToken !== null) {
                    $redirect = $this->walletRedirect($this->startWallet(self::TEST_WALLET_PHONE, $retryToken));
                }
            }
        }

        if ($redirect !== null) {
            $payments->rememberRedirect($orderId, $redirect);
        }
        return $redirect;
    }

    private function resolveBillingPhone(string $phone, bool $isWallet): ?string {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($digits, '00201') && strlen($digits) === 14) {
            $digits = substr($digits, 3);
        } elseif (str_starts_with($digits, '201') && strlen($digits) === 12) {
            $digits = substr($digits, 1);
        }

        if (preg_match('/^01[0125][0-9]{8}$/D', $digits)) {
            return $digits;
        }
        return $isWallet && PAYMOB_TEST_MODE === true ? self::TEST_WALLET_PHONE : null;
    }

    private function resolveBillingEmail(string $customerEmail, string $storeEmail): string {
        foreach ([$customerEmail, $storeEmail] as $email) {
            $email = trim($email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }
        return 'customer@store.local';
    }

    private function requireOnlinePlan(): void {
        if (!Plan::hasFeature('online_payment')) {
            $this->failPayment('paymob_not_configured', 403);
        }
    }

    private function failPayment(string $key, int $status): never {
        http_response_code($status);
        echo htmlspecialchars(lang($key), ENT_QUOTES, 'UTF-8');
        exit;
    }

    private function requestPaymentToken(string $token, int $providerOrderId, array $order, array $attempt, string $phone, string $email): ?string {
        $remaining = (int)$attempt['expires_at'] - time();
        if ($remaining < 1) {
            return null;
        }
        $name = preg_split('/\s+/', trim($order['full_name']), 2, PREG_SPLIT_NO_EMPTY) ?: [];
        $response = $this->request('https://accept.paymob.com/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => (int)$attempt['amount_cents'],
            'expiration' => $remaining,
            'order_id' => $providerOrderId,
            'billing_data' => [
                'apartment' => 'NA',
                'email' => $email,
                'floor' => 'NA',
                'first_name' => $name[0] ?? 'Customer',
                'street' => $order['address_line1'] ?: 'NA',
                'building' => 'NA',
                'phone_number' => $phone,
                'shipping_method' => 'NA',
                'postal_code' => $order['zip_code'] ?: 'NA',
                'city' => $order['city'] ?: 'NA',
                'country' => 'EG',
                'last_name' => $name[1] ?? 'User',
                'state' => $order['governorate'] ?: 'NA',
            ],
            'currency' => $attempt['currency'],
            'integration_id' => (int)$attempt['integration_id'],
            'lock_order_when_paid' => true,
        ]);
        $paymentToken = $response['token'] ?? null;
        return is_string($paymentToken) && $paymentToken !== '' ? $paymentToken : null;
    }

    private function startWallet(string $phone, string $paymentToken): ?array {
        return $this->request('https://accept.paymob.com/api/acceptance/payments/pay', [
            'source' => ['identifier' => $phone, 'subtype' => 'WALLET'],
            'payment_token' => $paymentToken,
        ]);
    }

    private function walletRedirect(?array $response): ?string {
        $url = ($response['redirect_url'] ?? '') ?: ($response['iframe_redirection_url'] ?? null);
        $pending = self::providerBoolean($response['pending'] ?? null);
        $success = self::providerBoolean($response['success'] ?? null);
        if (!$this->validRedirect($url) || str_contains($url, 'success=false')
            || ($pending === false && $success !== true)) {
            return null;
        }
        return $url;
    }

    private function validRedirect(mixed $value): bool {
        if (!is_string($value) || strlen($value) > 8192 || !filter_var($value, FILTER_VALIDATE_URL)
            || str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value)) {
            return false;
        }
        $parts = parse_url($value);
        return $parts !== false && strtolower($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), self::PAYMENT_HOSTS, true)
            && (!isset($parts['port']) || $parts['port'] === 443)
            && !isset($parts['user']) && !isset($parts['pass']);
    }

    public function callback(): void {
        $body = file_get_contents('php://input', false, null, 0, 262145);
        if (!is_string($body) || strlen($body) > 262144) {
            http_response_code(400);
            return;
        }

        $payload = json_decode($body, true, 32, JSON_BIGINT_AS_STRING);
        if (!is_array($payload) || !is_array($payload['obj'] ?? null)
            || (isset($payload['type']) && $payload['type'] !== 'TRANSACTION')) {
            http_response_code(400);
            return;
        }
        $event = $this->verifyEvent($payload['obj'], $_GET['hmac'] ?? null);
        if ($event === null) {
            http_response_code(401);
            return;
        }
        if ($event['outcome'] === 'pending') {
            http_response_code(200);
            return;
        }

        try {
            $payment = new Payment();
            if ($payment->hasRecordedOutcome($event)) {
                http_response_code(200);
                return;
            }
            $authoritative = $this->inspectTransaction($event);
            if ($authoritative === null) {
                header('Retry-After: 30');
                http_response_code(503);
                return;
            }
            if ($authoritative === false || !$payment->recordEvent($authoritative)) {
                http_response_code(422);
                return;
            }
            http_response_code(200);
        } catch (Throwable $e) {
            error_log('Paymob settlement unavailable for transaction ' . $event['provider_transaction_id']);
            header('Retry-After: 30');
            http_response_code(503);
        }
    }

    public function response(): void {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $userId = (int)Session::get('user_id');
        $event = $this->verifyEvent($_GET, $_GET['hmac'] ?? null);
        $result = null;
        try {
            if ($event !== null && $userId > 0) {
                $result = (new Payment())->getCustomerResult($event, $userId);
            }
        } catch (Throwable $e) {
            error_log('Paymob return status unavailable');
        }
        $status = $result['status'] ?? 'pending';
        $clearCart = $status === 'paid' && Session::get('payment_checkout_order') === $result['order_id'];
        if ($clearCart) {
            Session::remove('payment_checkout_order');
        }

        $heading = htmlspecialchars(lang('payment_result_' . $status), ENT_QUOTES, 'UTF-8');
        $link = $status === 'failed' ? '/checkout' : '/my-orders';
        $label = htmlspecialchars(lang($status === 'failed' ? 'checkout' : 'my_orders'), ENT_QUOTES, 'UTF-8');
        self::renderPaymentHead();
        echo '<main class="container" style="text-align:center;padding:50px"><h1>' . $heading
            . '</h1><a class="home_btn" href="' . $link . '">' . $label . '</a></main>';
        if ($clearCart) {
            echo "<script>['cards','total_Price','activeCoupon'].forEach(key => localStorage.removeItem(key));</script>";
        }
    }

    private static function renderPaymentHead(): void {
        echo '<!doctype html><meta charset="utf-8">'
            . '<link rel="icon" href="' . htmlspecialchars(Setting::getFaviconUrl(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . '<link rel="stylesheet" href="' . Asset::url('/css/cairo.css') . '">'
            . '<link rel="stylesheet" href="' . Asset::url('/style.css') . '">';
    }

    private function verifyEvent(array $data, mixed $hmac): ?array {
        if (PAYMOB_HMAC_SECRET === '' || !is_string($hmac) || !preg_match('/^[0-9a-f]{128}$/Di', $hmac)) {
            return null;
        }
        $values = $this->eventFields($data);
        if ($values === null || !hash_equals(hash_hmac('sha512', implode('', $values), PAYMOB_HMAC_SECRET), strtolower($hmac))) {
            return null;
        }
        $event = $this->eventFromFields($values);
        $integrations = array_filter([PAYMOB_CARD_INTEGRATION_ID, PAYMOB_WALLET_INTEGRATION_ID]);
        return in_array($event['integration_id'], $integrations, true) ? $event : null;
    }

    private function eventFields(array $data): ?array {
        $order = $data['order'] ?? $data['order_id'] ?? null;
        if (is_array($order)) {
            $order = $order['id'] ?? null;
        }
        if (isset($data['order_id']) && self::positiveInteger($data['order_id']) !== self::positiveInteger($order)) {
            return null;
        }
        $source = is_array($data['source_data'] ?? null) ? $data['source_data'] : [];
        $values = [
            'amount_cents' => $data['amount_cents'] ?? null,
            'created_at' => $data['created_at'] ?? null,
            'currency' => $data['currency'] ?? null,
            'error_occured' => self::signedBoolean($data['error_occured'] ?? false),
            'has_parent_transaction' => self::signedBoolean($data['has_parent_transaction'] ?? null),
            'id' => $data['id'] ?? null,
            'integration_id' => $data['integration_id'] ?? null,
            'is_3d_secure' => self::signedBoolean($data['is_3d_secure'] ?? null),
            'is_auth' => self::signedBoolean($data['is_auth'] ?? null),
            'is_capture' => self::signedBoolean($data['is_capture'] ?? null),
            'is_refunded' => self::signedBoolean($data['is_refunded'] ?? null),
            'is_standalone_payment' => self::signedBoolean($data['is_standalone_payment'] ?? null),
            'is_voided' => self::signedBoolean($data['is_voided'] ?? null),
            'order' => $order,
            'owner' => $data['owner'] ?? null,
            'pending' => self::signedBoolean($data['pending'] ?? null),
            'source_data_pan' => $source['pan'] ?? $data['source_data_pan'] ?? '',
            'source_data_sub_type' => $source['sub_type'] ?? $data['source_data_sub_type'] ?? '',
            'source_data_type' => $source['type'] ?? $data['source_data_type'] ?? '',
            'success' => self::signedBoolean($data['success'] ?? null),
        ];

        foreach ($values as $value) {
            if (!is_string($value) && !is_int($value)) {
                return null;
            }
        }
        foreach (['amount_cents', 'id', 'integration_id', 'order', 'owner'] as $field) {
            if (self::positiveInteger($values[$field]) === null) {
                return null;
            }
        }
        if ($values['currency'] !== Payment::CURRENCY || $values['created_at'] === '') {
            return null;
        }
        return $values;
    }

    private function eventFromFields(array $fields): array {
        $result = match (true) {
            $fields['pending'] === 'true' => 'pending',
            $fields['is_voided'] === 'true' || $fields['is_refunded'] === 'true' => 'reversal',
            $fields['success'] !== 'true' || $fields['error_occured'] === 'true' => 'failed',
            $fields['is_auth'] === 'true' => 'pending',
            $fields['is_capture'] === 'true' => 'captured',
            $fields['has_parent_transaction'] === 'true' => 'reversal',
            $fields['is_standalone_payment'] === 'true' => 'captured',
            default => 'pending',
        };
        return [
            'provider_order_id' => (int)$fields['order'],
            'provider_transaction_id' => (int)$fields['id'],
            'amount_cents' => (int)$fields['amount_cents'],
            'currency' => $fields['currency'],
            'integration_id' => (int)$fields['integration_id'],
            'owner' => (int)$fields['owner'],
            'outcome' => $result,
        ];
    }

    private function inspectTransaction(array $event): array|false|null {
        $token = $this->requestAuthToken();
        if ($token === null) {
            return null;
        }
        $result = $this->request('https://accept.paymob.com/api/acceptance/transactions/' . $event['provider_transaction_id'], null, $token);
        $live = self::providerBoolean($result['is_live'] ?? null);
        if ($live === null) {
            return null;
        }
        if ($live !== !PAYMOB_TEST_MODE) {
            return false;
        }
        $fields = $result !== null ? $this->eventFields($result) : null;
        if ($fields === null || $fields['pending'] === 'true') {
            return null;
        }

        $verified = $this->eventFromFields($fields);
        foreach (['provider_order_id', 'provider_transaction_id', 'amount_cents', 'currency', 'integration_id', 'owner'] as $field) {
            if ($event[$field] !== $verified[$field]) {
                return false;
            }
        }
        if ($event['outcome'] === 'reversal' && $verified['outcome'] !== 'reversal') {
            return null;
        }
        if ($verified['outcome'] === 'pending') {
            return $event['outcome'] === 'captured' ? null : $verified;
        }
        if ($event['outcome'] === 'captured' && $verified['outcome'] === 'failed') {
            return null;
        }
        $verified['test_mode'] = PAYMOB_TEST_MODE;
        return $verified;
    }

    private static function providerBoolean(mixed $value): ?bool {
        return match ($value) {
            true, 'true', 1, '1' => true,
            false, 'false', 0, '0' => false,
            default => null,
        };
    }

    private static function signedBoolean(mixed $value): ?string {
        return match (self::providerBoolean($value)) {
            true => 'true',
            false => 'false',
            null => null,
        };
    }

    private static function positiveInteger(mixed $value): ?int {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,18}$/D', (string)$value)) {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $number === false ? null : $number;
    }

    private function requestAuthToken(): ?string {
        if (PAYMOB_API_KEY === '') {
            return null;
        }
        $result = $this->request('https://accept.paymob.com/api/auth/tokens', ['api_key' => PAYMOB_API_KEY]);
        $token = $result['token'] ?? null;
        return is_string($token) && preg_match('/^[A-Za-z0-9._~+\/=-]+$/D', $token) ? $token : null;
    }

    private function request(string $url, ?array $data, ?string $bearer = null): ?array {
        $handle = curl_init($url);
        if ($handle === false) {
            return null;
        }
        $headers = ['Accept: application/json'];
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        if ($data !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($data, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 12,
        ]);
        try {
            $response = curl_exec($handle);
            $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
            if (!is_string($response) || $status < 200 || $status >= 300) {
                return null;
            }
            $result = json_decode($response, true, 64, JSON_BIGINT_AS_STRING);
            return is_array($result) ? $result : null;
        } finally {
            curl_close($handle);
        }
    }
}
