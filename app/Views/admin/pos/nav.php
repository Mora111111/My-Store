<?php
$posTabs = [
    '/admin/pos' => ['pos_register', AdminAccess::can('pos')],
    '/admin/shifts' => ['pos_shifts', AdminAccess::can('pos') || AdminAccess::can('finance')],
    '/admin/sales-ledger' => ['pos_ledger', AdminAccess::can('finance')],
    '/admin/returns' => ['return_tab', Plan::hasFeature('returns_refunds') && (AdminAccess::can('orders') || AdminAccess::can('pos'))],
];
?>
<nav class="pos-nav" aria-label="<?= $adminEscape(lang('pos_menu')) ?>">
  <?php foreach ($posTabs as $url => [$label, $allowed]): ?>
    <?php if ($allowed): ?>
      <a class="btn-update" href="<?= $url === '/admin/returns' ? $url . '?context=pos' : $url ?>"<?= $currentUri === $url ? ' aria-current="page"' : '' ?>><?= $adminEscape(lang($label)) ?></a>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
