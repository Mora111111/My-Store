<?php $request = $receipt['request']; ?>
<header class="pos-receipt-heading">
  <h1><?= $adminEscape(Setting::getStoreName()) ?></h1>
  <h2><?= lang('return_receipt') ?></h2>
  <p><bdi><?= $adminEscape($request['return_code']) ?></bdi></p>
</header>
<dl class="pos-figures">
  <div><dt><?= lang('pos_order') ?></dt><dd><bdi><?= $adminEscape(Order::formatOrderNumber((int)$request['order_id'])) ?></bdi></dd></div>
  <div><dt><?= lang('pos_branch') ?></dt><dd><?= $adminEscape($receipt['branch'] ? Branch::label($receipt['branch']) : (string)$request['branch_id']) ?></dd></div>
  <div><dt><?= lang('return_processed_at') ?></dt><dd><bdi><?= $adminEscape($request['processed_at']) ?></bdi></dd></div>
  <div><dt><?= lang('return_method') ?></dt><dd><?= lang('return_method_' . $request['refund_method']) ?></dd></div>
  <?php if ($request['provider_refund_reference'] !== null): ?>
    <div><dt><?= $adminEscape(lang('refund_reference')) ?></dt><dd><bdi><?= $adminEscape($request['provider_refund_reference']) ?></bdi></dd></div>
  <?php endif; ?>
</dl>
<?php
$currency = Setting::orderCurrency($receipt['order'] ?: []);
$items = array_map(static fn(array $item): array => $item + ['line_total' => $item['line_refund']], $receipt['items']);
$receipt = true;
require __DIR__ . '/items.php';
?>
<dl class="pos-figures">
  <div><dt><?= lang('return_total_refunds') ?></dt><dd><bdi><?= Money::formatNumber($request['refund_total']) ?> <?= $adminEscape($currency) ?></bdi></dd></div>
</dl>
