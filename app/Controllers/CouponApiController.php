<?php

class CouponApiController {
    public function validate(): void {
        $this->price(true);
    }

    public function quote(): void {
        $this->price(false);
    }

    private function price(bool $validateCoupon): void {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        $couponsEnabled = Setting::isFeatureEnabled('coupons');
        if ($validateCoupon && !$couponsEnabled) {
            $this->respond(403, 'plan_feature_unavailable');
            return;
        }
        $raw = file_get_contents('php://input', false, null, 0, 8193);
        $data = is_string($raw) && strlen($raw) <= 8192 ? json_decode($raw, true, 12) : null;
        $rows = $data['items'] ?? null;
        if ($rows === null && is_array($data['cart_ids'] ?? null)) {
            $rows = array_map(static fn(mixed $id): array => ['id' => $id, 'quantity' => 1], $data['cart_ids']);
        }
        $cart = OrderPricing::cartItems($rows);
        $method = $data['payment_method'] ?? 'cod';
        $code = $validateCoupon ? ($data['code'] ?? null) : null;
        if ($cart === null || !is_string($method)) {
            $this->respond(422, 'checkout_invalid_fields');
            return;
        }

        try {
            if ($code !== null && $code !== '' && !SecurityBudget::consume('coupon-probe', RequestContext::clientIp(), 35, 300)) {
                $this->respond(429, 'checkout_retry');
                return;
            }
            $db = Database::getInstance()->getConnection();
            $shipping = OrderPricing::shippingRules($db, $method, (new Setting())->getSettings(), $data['shipping_zone_id'] ?? null);
            $userId = (int)Session::get('user_id');
            $reservations = $userId > 0 ? (new Order())->pendingPaymentReservations($userId) : [];
            $branchId = (new Branch($db))->checkoutId($data['branch_id'] ?? null);
            $quote = OrderPricing::quote($db, $couponsEnabled ? new Coupon() : null, $cart, $code, $shipping, $branchId, false, $reservations);
            $quote['currency'] = $method === 'cod' ? Setting::getCurrency() : Payment::CURRENCY;
            $quote['payment_method'] = $method;
            $quote['branch_id'] = $branchId;
            $reason = $quote['reason'];
            $this->respond($reason === null ? 200 : 422, OrderPricing::COUPON_ERRORS[$reason] ?? ($quote['coupon'] ? 'coupon_applied' : null), $quote);
        } catch (DomainException $error) {
            $this->respond(422, $error->getMessage());
        } catch (Throwable $error) {
            error_log('Cart pricing failed: ' . $error->getMessage());
            $this->respond(503, 'checkout_unavailable');
        }
    }

    private function respond(int $status, ?string $message, ?array $quote = null): void {
        http_response_code($status);
        echo json_encode([
            'success' => $status === 200,
            'reason' => $quote['reason'] ?? (in_array($message, ['branch_invalid', 'checkout_branch_stock_unavailable', 'shipping_zone_invalid'], true) ? $message : null),
            'message' => $message === null ? null : lang($message),
            'coupon' => $quote['coupon'] ?? null,
            'quote' => $quote,
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
