<?php

final class OrderEmailOutbox {
    public static function enqueue(PDO $db, int $orderId, string $event, ?string $returnId = null): void {
        if (($returnId === null && !Mailer::isConfigured()) || !Setting::isFeatureEnabled('order_emails') || DemoGuard::isEnabled()) {
            return;
        }
        $stmt = $db->prepare('SELECT o.*, COALESCE(u.email, o.guest_email) AS recipient, u.preferred_lang,
            b.name_ar AS branch_ar, b.name_en AS branch_en
            FROM orders o LEFT JOIN elogin u ON u.id = o.user_id LEFT JOIN branches b ON b.id = o.branch_id WHERE o.id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order || !filter_var($order['recipient'], FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $locale = $order['user_id'] === null ? Setting::locale() : ($order['preferred_lang'] === 'en' ? 'en' : 'ar');
        $return = null;
        if ($returnId !== null) {
            $details = $db->prepare('SELECT return_code, admin_note, refund_total FROM return_requests WHERE id = ? AND order_id = ?');
            $details->execute([$returnId, $orderId]);
            $return = $details->fetch() ?: throw new LogicException('Return email requires a return record');
            $items = $db->prepare('SELECT *, title_ar AS title, line_refund AS line_total FROM return_items WHERE return_id = ? ORDER BY id');
            $items->execute([$returnId]);
            $return['items'] = $items->fetchAll();
        }
        [$subject, $html, $plain] = self::message($order, $event, $locale, $return);
        $stmt = $db->prepare('INSERT IGNORE INTO order_email_outbox
            (order_id, user_id, recipient_email, locale, event_key, dedupe_key, subject, body_html, body_text, scheduled_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
        $dedupe = $orderId . ':' . $event . ($returnId === null ? '' : ':' . $returnId);
        $stmt->execute([$orderId, $order['user_id'], $order['recipient'], $locale, $event, $dedupe, $subject, $html, $plain]);
    }

    private static function message(array $order, string $event, string $locale, ?array $return): array {
        $translations = require APP_DIR . '/Language/' . $locale . '.php';
        $store = Setting::getStoreName($locale);
        $accent = Setting::getPrimaryColor();
        $number = Order::formatOrderNumber((int)$order['id']);
        $status = $translations[$event];
        $subject = $status . ' · ' . $number;
        $guest = $order['user_id'] === null;
        $invoice = $guest ? Seo::url(Order::trackingPath($order['tracking_token']))
            : BASE_URL . ($return === null ? 'my-orders/invoice?id=' . (int)$order['id'] : 'my-orders');
        $direction = Setting::HERO_LOCALES[$locale];
        $currency = Setting::orderCurrency($order, $locale);
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $money = static fn(mixed $value): string => Money::formatNumber($value) . ' ' . $currency;

        $details = [rtrim($translations['order_number'], ':') => $number];
        if (Plan::hasFeature('multi_branch') && ($order['branch_' . $locale] ?? '') !== '') {
            $details[$translations['branch_label']] = $order['branch_' . $locale];
        }
        $totals = [];
        if ($return === null) {
            foreach (['subtotal', 'discount_amount', 'shipping_fee', 'total_price'] as $field) {
                $totals[$translations['order_email_' . $field]] = $money($order[$field] ?? 0);
            }
            $code = Order::getVisibleDeliveryCode($order);
            if ($code !== '') {
                $totals[rtrim($translations['delivery_code_label'], ':')] = $code;
            }
        } else {
            $details[$translations['return_receipt']] = $return['return_code'];
            if ($return['admin_note'] !== null) {
                $details[$translations['return_admin_note']] = $return['admin_note'];
            }
            $totals[$translations['return_total_refunds']] = $money($return['refund_total']);
        }

        $plain = [$store, $status, ''];
        $html = '<!doctype html><html lang="' . $locale . '" dir="' . $direction . '"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<body style="margin:0;background:#f4f6f8;color:#17212b;font-family:Arial,sans-serif;padding:12px">'
            . '<main style="max-width:600px;margin:auto;background:#fff;padding:20px;border-radius:12px;border-top:5px solid ' . $escape($accent) . '">'
            . '<h1 style="font-size:22px;overflow-wrap:anywhere">' . $escape($store) . '</h1>'
            . '<p><strong style="background:#eef2f6;border-inline-start:4px solid ' . $escape($accent)
            . ';border-radius:6px;padding:6px 10px">' . $escape($status) . '</strong></p>';
        foreach ($details as $label => $value) {
            $plain[] = $label . ': ' . $value;
            $html .= '<p>' . $escape($label) . ': <bdi>' . $escape($value) . '</bdi></p>';
        }

        $html .= '<ul style="padding-inline-start:20px;overflow-wrap:anywhere">';
        foreach ($return['items'] ?? Order::productItems($order) as $item) {
            $title = (string)(($locale === 'en' ? $item['title_en'] ?? '' : '') ?: ($item['title'] ?? ''));
            $variant = Order::variantLabel($item, $locale) ?: Order::variantLabel($item, 'ar');
            $quantity = (int)($item['quantity'] ?? $item['number'] ?? 1);
            $total = $money($item['line_total'] ?? ((float)($item['price'] ?? 0) * $quantity));
            $label = $title . ($variant === '' ? '' : ' (' . $variant . ')');
            $amount = ' × ' . $quantity . ' — ' . $total;
            $plainLabel = strlen($label . $amount) <= 1200 ? $label : mb_strcut($label, 0, 1197 - strlen($amount), 'UTF-8') . '…';
            $plain[] = $plainLabel . $amount;
            $html .= '<li style="padding-block:5px"><bdi>' . $escape($label . $amount) . '</bdi></li>';
        }
        $html .= '</ul><hr style="border:0;border-top:1px solid #dce2e8">';
        $plain[] = '';
        foreach ($totals as $label => $value) {
            $plain[] = $label . ': ' . $value;
            $html .= '<p><strong>' . $escape($label) . ':</strong> <bdi>' . $escape($value) . '</bdi></p>';
        }
        $label = $translations[$guest ? 'order_tracking_title' : ($return === null ? 'merchant_invoice' : 'return_my_orders')];
        $html .= '<p><a href="' . $escape($invoice) . '">' . $escape($label) . '</a></p></main></body></html>';
        $plain[] = $label . ': ' . $invoice;
        return [$subject, $html, implode("\n", $plain)];
    }

    public static function latestStatuses(array $orderIds): array {
        if (!$orderIds) {
            return [];
        }
        $db = Database::getInstance()->getConnection();
        $slots = implode(', ', array_fill(0, count($orderIds), '?'));
        $stmt = $db->prepare("SELECT q.order_id, q.status FROM order_email_outbox q
            JOIN (SELECT MAX(id) AS id FROM order_email_outbox WHERE order_id IN ($slots) GROUP BY order_id) latest ON latest.id = q.id");
        $stmt->execute($orderIds);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function processBatch(): void {
        if (!Mailer::isConfigured() || DemoGuard::isEnabled()) {
            return;
        }
        $db = Database::getInstance()->getConnection();
        $settings = $db->query('SELECT order_emails_enabled, email FROM settings WHERE id = 1')->fetch();
        if (!$settings || !Setting::isFeatureEnabled('order_emails', $settings)) {
            return;
        }
        $replyTo = trim((string)$settings['email']);
        MailOutbox::process($db, 'order_email_outbox', 'order-email', static fn(array $row): bool =>
            Mailer::sendMail($row['recipient_email'], $row['subject'], $row['body_text'], $row['body_html'], $replyTo));
    }
}
