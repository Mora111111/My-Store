<?php
class CheckoutController {
    public function index(): void {
        $userId = (int)Session::get('user_id');
        $guestCheckout = $userId <= 0;
        $settingModel = new Setting();
        $site_settings = $settingModel->getSettings();
        $acceptGuestEmail = $guestCheckout && self::guestEmailAvailable($site_settings);
        $onlineMethods = Setting::isFeatureEnabled('online_payment', $site_settings)
            ? array_filter(['online_card', 'online_wallet'], PaymentController::isMethodConfigured(...))
            : [];
        $canSignInForOnlinePayment = $onlineMethods !== [];
        
        $orderModel = new Order();
        $orderModel->reclaimAbandonedOrders(30);
        $lastOrder = $guestCheckout ? null : $orderModel->getLastUserOrder($userId);
        $checkoutBranches = (new Branch())->checkoutOptions();
        $checkoutZones = Plan::hasFeature('shipping_zones') ? (new ShippingZone())->active() : [];
        header('Cache-Control: private, no-store');

        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/payment.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function track(string $token = ''): void {
        $path = Order::trackingPath($token);
        $order = $path === null ? false : (new Order())->findByTrackingToken($token);
        if (!$order) {
            Router::notFound();
            return;
        }

        $placed = ($_GET['placed'] ?? null) === '1';
        $storeSettings = (new Setting())->getSettings();
        $ownsOrder = $order['user_id'] === null
            ? in_array((int)$order['id'], Session::get('guest_checkout_orders') ?? [], true)
            : (int)$order['user_id'] === (int)Session::get('user_id');
        $deliveryCode = $ownsOrder ? Order::getVisibleDeliveryCode($order) : '';
        $trackingUrl = Seo::url($path);
        require APP_DIR . '/Views/pages/order_tracking.php';
    }

    public function process(): void {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        $userId = (int)Session::get('user_id') ?: null;
        if (time() - (int)Session::get('last_checkout_time') < 5) {
            $this->fail('checkout_retry', 429);
            return;
        }

        $cart = self::parseCart($_POST['products'] ?? null);
        $shippingAddress = self::parseShipping($_POST, $userId === null);
        $guestEmail = $userId === null && self::guestEmailAvailable() ? ($_POST['guest_email'] ?? '') : '';
        $couponsEnabled = Setting::isFeatureEnabled('coupons');
        $rawCode = $couponsEnabled ? ($_POST['applied_promo_code'] ?? '') : null;
        $method = $_POST['payment_method'] ?? 'cod';
        if ($cart === null || $shippingAddress === null || !in_array($method, ['cod', 'online_card', 'online_wallet'], true)
            || !is_string($guestEmail) || strlen($guestEmail) > 255
            || (trim($guestEmail) !== '' && !filter_var(trim($guestEmail), FILTER_VALIDATE_EMAIL))) {
            $this->fail('checkout_invalid_fields');
            return;
        }

        $online = in_array($method, ['online_card', 'online_wallet'], true);
        if ($online && $userId === null) {
            $this->fail('checkout_guest_cod', 403);
            return;
        }
        if ($online && !Plan::hasFeature('online_payment')) {
            $this->fail('paymob_not_configured', 403);
            return;
        }
        $db = null;
        Session::set('last_checkout_time', time());
        try {
            if ($userId === null && !SecurityBudget::consume('guest-checkout-ip', RequestContext::clientIp(), 12, 900)) {
                $this->fail('checkout_retry', 429);
                return;
            }
            $settings = (new Setting())->getSettings();

            $orders = new Order();
            $orders->ensureDeliveryCodeColumnExists();
            $coupons = $couponsEnabled ? new Coupon() : null;
            $db = Database::getInstance()->getConnection();
            $branches = new Branch($db);
            $db->beginTransaction();
            if ($userId !== null) {
                $orders->cancelPendingPaymentOrdersForUser($userId);
            }
            $branchId = $branches->checkoutId($_POST['branch_id'] ?? null, true);
            $shipping = OrderPricing::shippingRules($db, $method, $settings, $_POST['shipping_zone_id'] ?? null, true);
            if ($shipping['zone'] !== null) {
                if ($userId === null && empty($_POST['shipping_zone_id'])) {
                    throw new DomainException('shipping_zone_invalid');
                }
                $shippingAddress['governorate'] = mb_substr(ShippingZone::label($shipping['zone']), 0, 50);
            }
            if ($shippingAddress['governorate'] === '') {
                throw new DomainException('checkout_invalid_fields');
            }
            $quote = OrderPricing::quote($db, $coupons, $cart, $rawCode, $shipping, $branchId, true);
            if ($quote['reason'] !== null) {
                throw new DomainException(OrderPricing::COUPON_ERRORS[$quote['reason']]);
            }
            $total = Money::minor($quote['total']);
            if ($online && $total === 0) {
                throw new DomainException('checkout_invalid_total');
            }
            if (array_key_exists('quoted_total', $_POST) && Money::minor($_POST['quoted_total']) !== $total) {
                throw new DomainException('checkout_quote_changed');
            }

            $couponCode = $quote['coupon']['code'] ?? null;
            if ($userId === null && $couponCode !== null && $coupons->hasGuestRedemption($shippingAddress['phone'], $couponCode)) {
                throw new DomainException('checkout_guest_coupon_used');
            }

            foreach ($quote['applied_coupon_ids'] as $couponId) {
                if (!$coupons->redeem($couponId)) {
                    throw new DomainException('checkout_coupon_unavailable');
                }
            }
            $orders->changeItemStock($branchId, $quote['items'], true);

            $orderId = $orders->create($shippingAddress + [
                'user_id' => $userId,
                'guest_email' => trim($guestEmail) ?: null,
                'branch_id' => $branchId,
                'total_price' => $quote['total'],
                'subtotal' => $quote['subtotal'],
                'shipping_fee' => $quote['shipping'],
                'discount_amount' => $quote['discount'],
                'coupon_code' => $couponCode,
                'applied_coupon_ids' => $quote['applied_coupon_ids'] ? json_encode($quote['applied_coupon_ids'], JSON_THROW_ON_ERROR) : null,
                'products' => json_encode($quote['items'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'payment_method' => $method,
                'payment_status' => 'pending',
                'status' => $online ? Order::AWAITING_PAYMENT : Order::REVIEW,
                'transaction_id' => $online ? null : 'COD-' . strtoupper(bin2hex(random_bytes(6))),
                'delivery_code' => $total >= Order::HIGH_VALUE_THRESHOLD * 100 ? Order::generateDeliveryCode() : null,
                'settlement_currency' => $online ? Payment::CURRENCY : null,
            ]);
            if (!$orderId) {
                throw new RuntimeException('Order insert did not return an ID');
            }
            SalesLedger::recordOrderItems($db, $orderId, ['branch_id' => $branchId, 'payment_method' => $method], $quote['items']);
            if (!$online) {
                OrderEmailOutbox::enqueue($db, $orderId, 'order_confirmed');
            }
            $trackingPath = $online ? null : Order::trackingPath($orders->findById($orderId)['tracking_token'] ?? null);
            if (!$online && $trackingPath === null) {
                throw new RuntimeException('Order is missing its tracking token');
            }
            $db->commit();
            if ($userId === null) {
                $previous = Session::get('guest_checkout_orders') ?? [];
                Session::set('guest_checkout_orders', array_slice([...$previous, $orderId], -20));
            }
            echo json_encode([
                'success' => true,
                'redirect' => $online ? '/payment/pay?order_id=' . $orderId : $trackingPath . '?placed=1',
                'payment_order_id' => $online ? $orderId : null,
            ]);
        } catch (Throwable $error) {
            if ($db?->inTransaction()) {
                $db->rollBack();
            }
            if ($error instanceof DomainException && in_array($error->getMessage(), [
                'checkout_coupon_unavailable', 'checkout_stock_unavailable', 'checkout_invalid_total', 'checkout_quote_changed',
                'checkout_branch_stock_unavailable', 'checkout_variant_required', 'branch_invalid',
                'shipping_zone_invalid', 'checkout_invalid_fields', 'checkout_guest_coupon_used',
                'paymob_not_configured', ...array_values(OrderPricing::COUPON_ERRORS),
            ], true)) {
                $this->fail($error->getMessage());
                return;
            }
            $reference = bin2hex(random_bytes(8));
            error_log('Checkout incident ' . $reference . ': ' . $error);
            $this->fail('checkout_unavailable', 503, $reference);
        }
    }

    private static function guestEmailAvailable(?array $settings = null): bool {
        return !DemoGuard::isEnabled() && Mailer::isConfigured() && Setting::isFeatureEnabled('order_emails', $settings);
    }

    private function fail(string $message, int $status = 422, ?string $reference = null): void {
        if ($status !== 429) {
            Session::remove('last_checkout_time');
        }
        http_response_code($status);
        echo json_encode([
            'success' => false,
            'error' => lang($message),
            'reason' => array_search($message, OrderPricing::COUPON_ERRORS, true) ?: $message,
            'reference' => $reference,
        ]);
    }

    public static function parseCart(mixed $raw): ?array {
        if (!is_string($raw) || strlen($raw) > 65536) {
            return null;
        }
        return OrderPricing::cartItems(json_decode($raw, true, 12));
    }

    private static function parseShipping(array $input, bool $guest): ?array {
        $limits = ['full_name' => 100, 'phone' => 20, 'address_line1' => 500, 'address_line2' => 500,
            'city' => 50, 'governorate' => 50, 'zip_code' => 10];
        $result = [];
        $optional = $guest ? ['address_line2', 'zip_code', 'city', 'governorate'] : ['address_line2', 'zip_code'];
        foreach ($limits as $field => $limit) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || strlen($value) > $limit * 4 || !preg_match('/^[^\p{Cc}]*$/uD', $value)) {
                return null;
            }
            $value = trim($value);
            if (mb_strlen($value) > $limit || ($value === '' && !in_array($field, $optional, true))) {
                return null;
            }
            $result[$field] = $value;
        }
        if ($guest) {
            $result['phone'] = Order::internationalPhone($result['phone']);
            if ($result['phone'] === null) {
                return null;
            }
        }
        return $result;
    }
}
