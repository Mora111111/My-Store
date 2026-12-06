<?php
$locale = Setting::locale();
$direction = $locale === 'en' ? 'ltr' : 'rtl';
$title = lang($isLabel ? 'merchant_shipping_label' : 'merchant_invoice');
$orderNumber = Order::formatOrderNumber((int)$order['id']);
$escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$store = Setting::getStoreName($locale);
$isCod = $order['payment_method'] === 'cod';
$paymentMethod = match ($order['payment_method']) {
    'cod' => 'invoice_payment_cod',
    'online_card' => 'online_card_title',
    'online_wallet' => 'online_wallet_title',
    default => 'invoice_payment_online',
};
$paid = $order['payment_status'] === 'paid';
$cancelled = $order['status'] === Order::CANCELED;
$items = Order::productItems($order);
$quantity = static fn(array $item): int => max(0, (int)($item['quantity'] ?? $item['number'] ?? 1));
$total = Money::minor($order['total_price']) ?? 0;
$discount = Money::minor($order['discount_amount'] ?? null) ?? 0;
$shipping = Money::minor($order['shipping_fee'] ?? null) ?? 0;
$subtotal = Money::minor($order['subtotal'] ?? null) ?: max(0, $total + $discount - $shipping);
$currency = Setting::orderCurrency($order);
$amount = static fn(int $minor): string => Money::formatCents($minor) . ' ' . $currency;
$address = array_filter(array_map(static fn(string $key): string => trim((string)($order[$key] ?? '')),
    ['address_line1', 'address_line2', 'city', 'governorate', 'zip_code']), static fn(string $value): bool => $value !== '');
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="<?= $direction ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $escape($title . ' · ' . $orderNumber) ?></title>
  <link rel="icon" href="<?= $escape(Setting::getFaviconUrl()) ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/admin.css') ?>">
</head>
<body class="merchant-print<?= $isLabel ? ' merchant-dispatch' : '' ?>">
  <main class="merchant-document">
    <div class="document-toolbar">
      <a class="btn-update" href="/admin/orders"><?= $escape(lang('menu_orders')) ?></a>
      <button type="button" class="btn-update" onclick="window.print()"><?= $escape(lang('merchant_print')) ?></button>
    </div>
    <header class="document-heading">
      <div>
        <?php if (!$isLabel): ?><img src="<?= $escape(Setting::getLogoUrl()) ?>" width="48" height="48" alt=""><?php endif; ?>
        <h2 dir="auto"><?= $escape($store) ?></h2>
        <bdi><?= $escape(($siteSettings['phone1'] ?? '') ?: ($siteSettings['phone2'] ?? '')) ?></bdi>
        <?php if (!$isLabel && !empty($siteSettings['email'])): ?><bdi><?= $escape($siteSettings['email']) ?></bdi><?php endif; ?>
      </div>
      <div>
        <h1><?= $escape($title) ?></h1>
        <p><bdi><?= $escape($orderNumber) ?></bdi></p>
        <?php if (!$isLabel): ?><p><bdi><?= $escape($order['created_at']) ?></bdi></p><?php endif; ?>
        <p><?= $escape(lang('branch_label')) ?> <bdi><?= $escape($branchName) ?></bdi></p>
      </div>
    </header>
    <section class="document-recipient">
      <h2><?= $escape(lang('invoice_shipping_address')) ?></h2>
      <p dir="auto"><strong><?= $escape($order['full_name']) ?></strong></p>
      <p><bdi><?= $escape($order['phone']) ?></bdi></p>
      <address dir="auto"><?= $escape(implode(' · ', $address)) ?></address>
    </section>
    <?php if ($isLabel): ?>
      <p><?= $escape(lang('merchant_item_count')) ?> <bdi><?= array_sum(array_map($quantity, $items)) ?></bdi></p>
      <div class="document-collection">
        <?php if ($cancelled): ?>
          <strong><?= $escape(lang('status_cancelled')) ?></strong>
        <?php elseif ($paid): ?>
          <strong><?= $escape(lang($isCod ? 'invoice_status_paid' : 'merchant_paid_online')) ?></strong>
        <?php elseif ($isCod): ?>
          <strong><?= $escape(lang('merchant_cod_collect')) ?></strong>
          <bdi><?= $escape($amount($total)) ?></bdi>
        <?php else: ?>
          <strong><?= $escape(lang('invoice_status_pending')) ?></strong>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <p><?= $escape(lang($paymentMethod)) ?>
         · <?= $escape(lang($paid ? 'invoice_status_paid' : 'invoice_status_pending')) ?></p>
      <div class="table-responsive" tabindex="0">
        <table aria-label="<?= $escape(lang('order_products_title')) ?>">
          <thead><tr>
            <th scope="col"><?= $escape(lang('invoice_product_col')) ?></th>
            <th scope="col"><?= $escape(lang('invoice_unit_price_col')) ?></th>
            <th scope="col"><?= $escape(lang('invoice_quantity_col')) ?></th>
            <th scope="col"><?= $escape(lang('invoice_subtotal_col')) ?></th>
          </tr></thead>
          <tbody>
            <?php foreach ($items as $item):
                $qty = $quantity($item);
                $price = Money::minor(str_replace([',', ' '], '', (string)($item['price'] ?? '0'))) ?? 0;
                $line = Money::minor($item['line_total'] ?? null) ?? $price * $qty;
                $variant = Order::variantLabel($item);
            ?>
              <tr>
                <td class="table-text"><bdi><?= $escape(langField($item, 'title')) ?></bdi>
                  <?php if ($variant !== ''): ?><small><bdi><?= $escape($variant) ?></bdi></small><?php endif; ?>
                  <?php if (!empty($item['sku'])): ?><small>SKU <bdi><?= $escape($item['sku']) ?></bdi></small><?php endif; ?>
                </td>
                <td><bdi><?= $escape($amount($price)) ?></bdi></td>
                <td><bdi><?= $qty ?></bdi></td>
                <td><bdi><?= $escape($amount($line)) ?></bdi></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <dl class="document-totals">
        <dt><?= $escape(lang('invoice_subtotal_col')) ?></dt><dd><bdi><?= $escape($amount($subtotal)) ?></bdi></dd>
        <dt><?= $escape(lang('merchant_discount')) ?> <?php if (!empty($order['coupon_code'])): ?><bdi>(<?= $escape($order['coupon_code']) ?>)</bdi><?php endif; ?></dt>
        <dd><bdi><?= $escape($amount($discount)) ?></bdi></dd>
        <dt><?= $escape(lang('shipping_costs_title')) ?></dt><dd><bdi><?= $escape($amount($shipping)) ?></bdi></dd>
        <dt><strong><?= $escape(lang('col_total')) ?></strong></dt><dd><strong><bdi><?= $escape($amount($total)) ?></bdi></strong></dd>
      </dl>
    <?php endif; ?>
  </main>
</body>
</html>
