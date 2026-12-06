<?php

final class OrderPricing {
    public const COUPON_ERRORS = [
        'expired' => 'cart_coupon_expired',
        'exhausted' => 'cart_coupon_exhausted',
        'target_mismatch' => 'cart_coupon_target_mismatch',
        'invalid' => 'cart_coupon_invalid',
    ];

    public static function cartItems(mixed $rows): ?array {
        if (!is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > 50) {
            return null;
        }
        $cart = [];
        $count = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                return null;
            }
            $id = Money::positiveInteger($row['id'] ?? null, 2147483647);
            $quantity = Money::positiveInteger($row['number'] ?? $row['quantity'] ?? null, 99);
            $rawVariant = $row['variant_id'] ?? null;
            $variant = $rawVariant === null ? null : Money::positiveInteger($rawVariant, 2147483647);
            if ($id === null || $quantity === null || ($rawVariant !== null && $variant === null)) {
                return null;
            }
            $key = self::lineKey($id, $variant);
            $cart[$key] ??= ['id' => $id, 'variant_id' => $variant, 'quantity' => 0];
            $cart[$key]['quantity'] += $quantity;
            $count += $quantity;
            if ($cart[$key]['quantity'] > 99 || $count > 300) {
                return null;
            }
        }
        ksort($cart, SORT_NATURAL);
        return $cart;
    }

    public static function lineKey(int $id, ?int $variant): string {
        return $id . ':' . ($variant ?? 0);
    }

    public static function shipping(string $method, array $settings): int {
        if ($method !== 'cod' && (!in_array($method, ['online_card', 'online_wallet'], true)
            || !Setting::isFeatureEnabled('online_payment', $settings) || !PaymentController::isMethodConfigured($method))) {
            throw new DomainException('paymob_not_configured');
        }
        return Money::minor($settings['shipping_cost'] ?? '0', Money::CATALOG_MAX)
            ?? throw new RuntimeException('Invalid configured shipping cost');
    }

    public static function shippingRules(PDO $db, string $method, array $settings, mixed $zoneId, bool $lock = false): array {
        $fee = self::shipping($method, $settings);
        $zone = null;
        $threshold = 0;
        if (Plan::hasFeature('shipping_zones')) {
            $zone = (new ShippingZone($db))->resolve($zoneId, $lock);
            if ($zone !== null) {
                $fee = Money::minor($zone['shipping_cost'], Money::CATALOG_MAX)
                    ?? throw new RuntimeException('Invalid configured zone fee');
            }
            $threshold = Money::minor($zone['free_shipping_threshold'] ?? $settings['free_shipping_threshold'] ?? '0')
                ?? throw new RuntimeException('Invalid configured shipping threshold');
        }
        return ['fee' => $fee, 'threshold' => $threshold, 'zone' => $zone];
    }

    public static function quote(PDO $db, ?Coupon $coupons, array $cart, mixed $rawCode, array $shippingRules, int $branchId, bool $lock = false, array $reservations = []): array {
        $coupons = Setting::isFeatureEnabled('coupons') ? $coupons : null;
        $rawCode = $coupons === null ? null : $rawCode;
        $code = Coupon::code($rawCode);
        $reason = $rawCode === null || (is_string($rawCode) && trim($rawCode) === '') ? null : 'invalid';
        $manual = null;
        $automatic = [];
        $branches = new Branch($db);
        $defaultBranch = null;
        $restoredStock = [];
        $restoredOffers = [];
        foreach ($reservations as $order) {
            if ((int)($order['branch_id'] ?? ($defaultBranch ??= $branches->defaultId())) === $branchId) {
                foreach (Order::reservedProducts($order) as $id => $quantity) {
                    $restoredStock[$id] = ($restoredStock[$id] ?? 0) + $quantity;
                }
            }
            foreach (Order::reservedCouponIds($order) as $id) {
                $restoredOffers[$id] = ($restoredOffers[$id] ?? 0) + 1;
            }
        }
        $candidates = $coupons?->pricingOffers($code, $lock, array_keys($restoredOffers)) ?? [];
        $now = time();
        foreach ($candidates as $offer) {
            $offer['used_count'] = max(0, (int)$offer['used_count'] - ($restoredOffers[(int)$offer['id']] ?? 0));
            $state = Coupon::runtimeState($offer, $now);
            if ((bool)$offer['show_strikethrough']) {
                if ($state === 'active') {
                    $automatic[] = $offer;
                }
            } elseif ($state === 'active') {
                $manual = $offer;
                $reason = 'target_mismatch';
            } elseif (isset(self::COUPON_ERRORS[$state])) {
                $reason = $state;
            }
        }

        $ids = array_values(array_unique(array_column($cart, 'id')));
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT id, title, title_en, image_url, price FROM products WHERE id IN ($placeholders) ORDER BY id"
            . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute($ids);
        $products = array_column($stmt->fetchAll(), null, 'id');
        if (count($products) !== count($ids)) {
            throw new DomainException('checkout_stock_unavailable');
        }
        $stocks = $branches->stockForBranch($branchId, $ids, $lock);
        $variants = new ProductVariant($db);
        $active = $variants->grouped($ids, true, $lock);
        $variantIds = [];
        foreach ($active as $rows) {
            $variantIds = [...$variantIds, ...array_keys($rows)];
        }
        $variantStocks = $variants->stocks($variantIds, $branchId, $lock);

        $offers = $manual === null ? $automatic : [$manual, ...$automatic];
        $items = [];
        $used = [];
        $remaining = [];
        $subtotal = 0;
        $discount = 0;
        foreach ($cart as $key => $line) {
            ['id' => $id, 'variant_id' => $variantId, 'quantity' => $quantity] = $line;
            $product = $products[$id];
            $options = $active[$id] ?? [];
            $variant = $variantId === null ? null : ($options[$variantId] ?? null);
            if (($variantId !== null && $variant === null) || ($options && $variant === null)) {
                throw new DomainException('checkout_variant_required');
            }
            $available = ($variant === null ? ($stocks[$id] ?? 0) : ($variantStocks[$variantId][$branchId] ?? 0)) + ($restoredStock[$key] ?? 0);
            if ($available < $quantity) {
                throw new DomainException('checkout_branch_stock_unavailable');
            }
            $price = Money::minor($variant['price'] ?? $product['price'], Money::CATALOG_MAX)
                ?? throw new RuntimeException('Invalid product price');
            $gross = $price * $quantity;
            $lineDiscount = 0;
            foreach ($offers as $offer) {
                if (!Coupon::matchesProduct($offer, $id)) {
                    continue;
                }
                $couponId = (int)$offer['id'];
                if ($offer['discount_type'] === 'fixed') {
                    $remaining[$couponId] ??= Money::minor($offer['discount_value'], Money::CATALOG_MAX) ?? 0;
                    $lineDiscount = min($gross, $remaining[$couponId]);
                    $remaining[$couponId] -= $lineDiscount;
                } else {
                    $lineDiscount = ($price - Coupon::applyToPrice($offer, $price)) * $quantity;
                }
                if ($lineDiscount > 0) {
                    $used[$couponId] = true;
                    if ($manual !== null && $couponId === (int)$manual['id']) {
                        $reason = null;
                    }
                }
                break;
            }
            $subtotal += $gross;
            $discount += $lineDiscount;
            $items[] = [
                'id' => $id,
                'src' => $product['image_url'],
                'title' => $product['title'],
                'title_en' => $product['title_en'],
                'price' => Money::decimal($price),
                'quantity' => $quantity,
                'number' => $quantity,
                'line_total' => Money::decimal($gross - $lineDiscount),
            ] + ($variant === null ? [] : [
                'variant_id' => $variantId,
                'variant_label_ar' => $variant['label_ar'],
                'variant_label_en' => $variant['label_en'],
                'sku' => $variant['sku'],
            ]);
        }

        $freeShippingApplied = $shippingRules['threshold'] > 0 && $subtotal - $discount >= $shippingRules['threshold'];
        $shipping = $freeShippingApplied ? 0 : $shippingRules['fee'];
        $total = $subtotal - $discount + $shipping;
        if ($total > Money::ORDER_MAX || $subtotal > Money::ORDER_MAX) {
            throw new DomainException('checkout_invalid_total');
        }
        return [
            'items' => $items,
            'subtotal' => Money::decimal($subtotal),
            'discount' => Money::decimal($discount),
            'shipping' => Money::decimal($shipping),
            'shipping_zone_id' => isset($shippingRules['zone']['id']) ? (int)$shippingRules['zone']['id'] : null,
            'free_shipping_applied' => $freeShippingApplied,
            'total' => Money::decimal($total),
            'applied_coupon_ids' => array_keys($used),
            'coupon' => $manual !== null && $reason === null ? array_intersect_key($manual, array_flip([
                'code', 'discount_type', 'discount_value', 'target_type', 'target_product_id',
            ])) : null,
            'reason' => $reason,
        ];
    }
}
