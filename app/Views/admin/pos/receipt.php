<header class="pos-receipt-heading">
  <img src="<?= $adminEscape(Setting::getLogoUrl()) ?>" width="48" height="48" alt="">
  <h1><?= $adminEscape(Setting::getStoreName($currentLang)) ?></h1>
  <?php if ($branch): ?><p><?= $adminEscape(Branch::label($branch)) ?> <bdi><?= $adminEscape($branch['phone'] ?? '') ?></bdi></p><?php endif; ?>
</header>
<dl class="pos-figures">
  <div><dt><?= lang('pos_receipt') ?></dt><dd><bdi><?= $adminEscape(Order::formatOrderNumber((int)$order['id'])) ?></bdi></dd></div>
  <div><dt><?= lang('pos_sold_at') ?></dt><dd><bdi><?= $adminEscape($order['created_at']) ?></bdi></dd></div>
  <div><dt><?= lang('pos_cashier') ?></dt><dd><?= $adminEscape($shift['user_name']) ?></dd></div>
  <div><dt><?= lang('pos_shift_number') ?></dt><dd><bdi>#<?= $adminEscape((string)$order['shift_id']) ?></bdi></dd></div>
</dl>
<?php
$receipt = true;
$items = array_map(static fn(array $line): array => $line + ['title_ar' => $line['title'] ?? '', 'unit_price' => $line['price']], Order::productItems($order));
require __DIR__ . '/items.php';
?>
<dl class="pos-figures">
  <div><dt><?= lang('pos_discount') ?></dt><dd><bdi><?= Money::formatNumber($order['discount_amount']) ?></bdi></dd></div>
  <div><dt><?= lang('pos_total') ?></dt><dd><strong><bdi><?= Money::formatNumber($order['total_price']) ?> <?= $adminEscape(Setting::orderCurrency($order)) ?></bdi></strong></dd></div>
  <div><dt><?= lang('pos_payment') ?></dt><dd><?= lang($order['payment_method']) ?></dd></div>
</dl>
