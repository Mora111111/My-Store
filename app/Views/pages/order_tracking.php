<?php
$locale = Setting::locale();
$direction = $locale === 'en' ? 'ltr' : 'rtl';
$escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$status = $order['status'];
$statusLabel = lang(Order::statusKey($status));
$placed = $placed && $status === Order::REVIEW;
$heading = lang($placed ? 'order_confirmed' : 'order_tracking_title');
$number = Order::formatOrderNumber((int)$order['id']);
$store = Setting::getStoreName($locale);
$payment = match ($order['payment_method']) {
    'cod' => 'invoice_payment_cod',
    'online_card', 'card' => 'online_card_title',
    'online_wallet' => 'online_wallet_title',
    'cash' => 'pos_cash',
    default => 'invoice_payment_online',
};
$step = match ($status) {
    Order::REVIEW => 0,
    Order::SHIPPED => 2,
    Order::COMPLETED => 3,
    default => null,
};
$steps = ['status_pending', 'order_tracking_processing', 'status_shipped', 'status_completed'];
$reference = (string)$order['courier_reference'];
$phone = preg_replace('/[^0-9]/', '', (string)$order['phone']);
$recipient = trim((string)$order['full_name']);
$maskedName = $recipient === '' ? '' : mb_substr($recipient, 0, 1) . '•••';
$maskedPhone = strlen($phone) >= 4 ? '•••• ' . substr($phone, -4) : '';
$storePhone = (string)($storeSettings['phone1'] ?? '');
$storeEmail = (string)($storeSettings['email'] ?? '');
$currency = Setting::orderCurrency($order);
$amount = static fn(int $minor): string => Money::formatCents($minor) . ' ' . $currency;
$total = Money::minor($order['total_price']) ?? 0;
$discount = Money::minor($order['discount_amount']) ?? 0;
$shipping = Money::minor($order['shipping_fee']) ?? 0;
$subtotal = Money::minor($order['subtotal']) ?: max(0, $total + $discount - $shipping);
$summary = ['order_email_subtotal' => $subtotal, 'order_email_discount_amount' => -$discount,
    'order_email_shipping_fee' => $shipping, 'order_email_total_price' => $total];
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="<?= $direction ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $escape($heading . ' · ' . $store) ?></title>
  <link rel="icon" href="<?= $escape(Setting::getFaviconUrl()) ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/storefront-extras.css') ?>">
  <script defer src="<?= Asset::url('/Js/order-tracking.js') ?>"></script>
</head>
<body class="order-tracking">
  <main class="tracking-shell">
    <div class="tracking-top">
      <a href="/store"><?= $escape($store) ?></a>
      <form method="post" action="/switch-lang">
        <?= CSRF::getField() ?>
        <input type="hidden" name="return_to" value="<?= $escape($path . ($placed ? '?placed=1' : '')) ?>">
        <button type="submit" class="tracking-button" name="lang" value="<?= $locale === 'en' ? 'ar' : 'en' ?>">
          <?= $locale === 'en' ? 'العربية' : 'English' ?>
        </button>
      </form>
    </div>
    <article class="tracking-card">
      <header>
        <p class="tracking-status<?= $status === Order::CANCELED ? ' tracking-status-cancelled' : '' ?>"><?= $escape($statusLabel) ?></p>
        <h1><?= $escape($heading) ?> <bdi><?= $escape($number) ?></bdi></h1>
        <p><time datetime="<?= $escape(date(DATE_ATOM, strtotime($order['created_at']))) ?>"><bdi><?= $escape(date('Y-m-d H:i', strtotime($order['created_at']))) ?></bdi></time> · <?= $escape(lang($payment)) ?></p>
      </header>
      <?php if ($step !== null): ?>
        <ol class="tracking-steps" aria-label="<?= $escape(lang('lbl_status')) ?>">
          <?php foreach ($steps as $position => $label): ?>
            <li class="<?= $position <= $step ? 'tracking-step-done' : '' ?>"<?= $position === $step ? ' aria-current="step"' : '' ?>>
              <?= $escape(lang($label)) ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
      <?php if ($reference !== ''): ?>
        <div class="tracking-highlight">
          <div><strong><?= $escape(lang('courier_reference')) ?></strong><br><bdi><?= $escape($reference) ?></bdi></div>
          <button type="button" class="tracking-button" data-order-copy="<?= $escape($reference) ?>"
            data-copied="<?= $escape(lang('order_tracking_copied')) ?>"><?= $escape(lang('order_tracking_copy')) ?></button>
        </div>
      <?php endif; ?>
      <?php if ($deliveryCode !== ''): ?>
        <div class="tracking-highlight"><strong><?= $escape(lang('delivery_code_label')) ?></strong><?= Order::renderDeliveryCodeBadge($deliveryCode) ?></div>
      <?php endif; ?>
      <section>
        <h2><?= $escape(lang('order_products_title')) ?></h2>
        <ul class="tracking-items">
          <?php foreach (Order::productItems($order) as $item):
              $title = ($item['title_' . $locale] ?? '') ?: ($item['title'] ?? '');
              $variant = Order::variantLabel($item, $locale);
              $quantity = max(0, (int)($item['quantity'] ?? $item['number'] ?? 1));
              $line = Money::minor($item['line_total'] ?? null) ?? (Money::minor($item['price'] ?? null) ?? 0) * $quantity;
          ?>
            <li><span><bdi><?= $escape($title) ?></bdi><?php if ($variant !== ''): ?> <bdi>(<?= $escape($variant) ?>)</bdi><?php endif; ?> <bdi>× <?= $quantity ?></bdi></span><bdi><?= $escape($amount($line)) ?></bdi></li>
          <?php endforeach; ?>
        </ul>
        <dl class="tracking-totals">
          <?php foreach ($summary as $label => $value): ?>
            <div><dt><?= $escape(lang($label)) ?></dt><dd><bdi><?= $escape($amount($value)) ?></bdi></dd></div>
          <?php endforeach; ?>
        </dl>
      </section>
      <section class="tracking-delivery">
        <h2><?= $escape(lang('order_tracking_delivery')) ?></h2>
        <?php if ($maskedName !== '' || $maskedPhone !== ''): ?>
          <p><bdi><?= $escape($maskedName) ?></bdi> <bdi dir="ltr"><?= $escape($maskedPhone) ?></bdi></p>
        <?php endif; ?>
        <p><?= $escape($store) ?>
          <?php if ($storePhone !== ''): ?> · <a href="tel:<?= $escape($storePhone) ?>"><bdi><?= $escape($storePhone) ?></bdi></a><?php endif; ?>
          <?php if (filter_var($storeEmail, FILTER_VALIDATE_EMAIL)): ?> · <a href="mailto:<?= $escape($storeEmail) ?>"><bdi><?= $escape($storeEmail) ?></bdi></a><?php endif; ?>
        </p>
      </section>
      <div class="tracking-actions">
        <button type="button" class="tracking-button" data-order-copy="<?= $escape($trackingUrl) ?>"
          data-copied="<?= $escape(lang('order_tracking_copied')) ?>"><?= $escape(lang('order_tracking_copy_link')) ?></button>
        <a class="tracking-button tracking-share" href="<?= $escape('https://wa.me/?text=' . rawurlencode($store . ' · ' . $number . "\n" . $trackingUrl)) ?>"
          target="_blank" rel="noopener noreferrer"><?= $escape(lang('order_tracking_whatsapp_share')) ?></a>
      </div>
    </article>
    <?php if (!Plan::hasFeature('white_label')): ?>
      <footer class="tracking-footer">
        <?php require APP_DIR . '/Views/partials/platform_credit.php'; ?>
      </footer>
    <?php endif; ?>
  </main>
</body>
</html>
