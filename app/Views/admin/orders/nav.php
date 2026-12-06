<?php
$returnsUnlocked = Plan::hasFeature('returns_refunds');
$returnsVisible = AdminAccess::isFullAdmin() || ($returnsUnlocked && (AdminAccess::can('orders') || AdminAccess::can('pos')));
$pendingReturns = $returnsVisible && $returnsUnlocked && AdminAccess::can('orders') ? (new ReturnRequest())->pendingCount() : 0;
?>
<nav class="pos-nav" aria-label="<?= $adminEscape(lang('purchase_orders')) ?>">
  <?php if (AdminAccess::can('orders')): ?>
    <a class="btn-update" href="/admin/orders"<?= $currentUri === '/admin/orders' ? ' aria-current="page"' : '' ?>><?= lang('return_orders_tab') ?></a>
  <?php endif; ?>
  <?php if ($returnsVisible): ?>
    <a class="btn-update" href="/admin/returns"<?= $currentUri === '/admin/returns' ? ' aria-current="page"' : '' ?>>
      <?php if (!$returnsUnlocked): ?><i class="fa-solid fa-lock" aria-label="<?= $adminEscape(lang('plan_locked')) ?>"></i><?php endif; ?>
      <?= lang('plan_feature_returns_refunds') ?>
      <?php if ($pendingReturns > 0): ?>
        <span class="badge badge-warning" aria-label="<?= $adminEscape(lang('return_pending')) ?>"><?= $pendingReturns ?></span>
      <?php endif; ?>
    </a>
  <?php endif; ?>
</nav>
