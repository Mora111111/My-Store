<h1><?= lang($report['closed'] ? 'pos_report' : 'pos_active_shift') ?> <bdi>#<?= $adminEscape((string)$report['id']) ?></bdi></h1>
<dl class="pos-figures">
  <div><dt><?= lang('pos_branch') ?></dt><dd><?= $adminEscape($report['branch'] ? Branch::label($report['branch']) : '—') ?></dd></div>
  <div><dt><?= lang('pos_cashier') ?></dt><dd><?= $adminEscape($report['user_name']) ?></dd></div>
  <div><dt><?= lang('pos_opened_at') ?></dt><dd><bdi><?= $adminEscape($report['opened_at']) ?></bdi></dd></div>
  <?php if ($report['closed']): ?>
    <div><dt><?= lang('pos_closed_at') ?></dt><dd><bdi><?= $adminEscape($report['closed_at']) ?></bdi></dd></div>
  <?php endif; ?>
  <div><dt><?= lang('pos_close_mode') ?></dt><dd><?= lang('pos_mode_' . $report['mode']) ?></dd></div>
  <div><dt><?= lang('pos_opening_cash') ?></dt><dd><bdi><?= Money::formatNumber($report['opening_cash']) ?></bdi></dd></div>
  <?php foreach (['cash_sales_total' => 'pos_cash_sales', 'card_sales_total' => 'pos_card_sales', 'wallet_sales_total' => 'pos_wallet_sales',
      'cash_in_total' => 'pos_cash_in', 'cash_out_total' => 'pos_cash_out', 'cash_refunds_total' => 'return_cash_refunds',
      'expected_cash' => 'pos_expected_cash', 'actual_cash' => 'pos_actual_cash',
      'variance' => 'pos_variance', 'sales_count' => 'pos_orders', 'items_sold_count' => 'pos_units'] as $key => $label): ?>
    <?php if (isset($report['totals'][$key])): ?>
      <div><dt><?= lang($label) ?></dt><dd><bdi><?= Money::formatNumber($report['totals'][$key]) ?></bdi></dd></div>
    <?php endif; ?>
  <?php endforeach; ?>
</dl>
<?php if ($report['close_note'] !== null): ?>
  <p><strong><?= lang('pos_close_note') ?></strong> <?= $adminEscape($report['close_note']) ?></p>
<?php endif; ?>
<h2><?= lang('pos_movements') ?></h2>
<?php if ($report['movements']): ?>
  <ul class="pos-records">
    <?php foreach ($report['movements'] as $movement): ?>
      <li><bdi><?= $adminEscape($movement['created_at']) ?></bdi> · <?= lang('pos_' . $movement['movement_type']) ?> <bdi><?= Money::formatNumber($movement['amount']) ?></bdi> · <?= $adminEscape($movement['reason']) ?></li>
    <?php endforeach; ?>
  </ul>
<?php else: ?>
  <p><?= lang('pos_no_results') ?></p>
<?php endif; ?>
<?php if ($report['items']): ?>
  <h2><?= lang('pos_items_sold') ?></h2>
  <?php $receipt = false; $items = $report['items']; require __DIR__ . '/items.php'; ?>
<?php endif; ?>
<?php if ($report['returns']): ?>
  <h2><?= lang('return_cash_refunds') ?></h2>
  <ul class="pos-records">
    <?php foreach ($report['returns'] as $item): ?>
      <li><bdi><?= $adminEscape($item['return_code']) ?></bdi> · <bdi><?= $adminEscape(Order::formatOrderNumber((int)$item['order_id'])) ?></bdi> ·
        <?= $adminEscape(ReturnRequest::itemLabel($item)) ?> × <bdi><?= (int)$item['quantity'] ?></bdi> · <bdi><?= Money::formatNumber($item['line_refund']) ?></bdi></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<?php if ($report['closed']): ?>
  <h2><?= lang('pos_notes') ?></h2>
  <?php if ($report['notes']): ?>
    <ul class="pos-records">
      <?php foreach ($report['notes'] as $note): ?>
        <li><bdi><?= $adminEscape($note['created_at']) ?></bdi> · <?= $adminEscape($note['author_name']) ?> · <?= $adminEscape($note['note']) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p><?= lang('pos_no_results') ?></p>
  <?php endif; ?>
  <?php if (AdminAccess::can('finance')): ?>
    <form method="post" action="/admin/shifts/note" class="pos-fields pos-print-controls">
      <?= CSRF::getField() ?>
      <input type="hidden" name="shift_id" value="<?= $adminEscape((string)$report['id']) ?>">
      <label><?= lang('pos_note') ?><textarea name="note" maxlength="500" required></textarea></label>
      <button class="btn-update" type="submit"><?= lang('pos_add_note') ?></button>
    </form>
  <?php endif; ?>
<?php elseif ($report['own'] && AdminAccess::can('pos')): ?>
  <div class="pos-print-controls pos-stack">
    <form method="post" action="/admin/shifts/movement" class="pos-fields">
      <?= CSRF::getField() ?>
      <input type="hidden" name="shift_id" value="<?= $adminEscape((string)$report['id']) ?>">
      <label><?= lang('pos_movements') ?>
        <select name="movement_type">
          <option value="cash_in"><?= lang('pos_cash_in') ?></option>
          <option value="cash_out"><?= lang('pos_cash_out') ?></option>
        </select>
      </label>
      <label><?= lang('pos_amount') ?><input name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" required></label>
      <label><?= lang('pos_reason') ?><input name="reason" maxlength="255" required></label>
      <button class="btn-update" type="submit"><?= lang('pos_add_movement') ?></button>
    </form>
    <form method="post" action="/admin/shifts/close" class="pos-fields">
      <?= CSRF::getField() ?>
      <input type="hidden" name="shift_id" value="<?= $adminEscape((string)$report['id']) ?>">
      <label><?= lang('pos_actual_cash') ?><input name="actual_cash" type="number" min="0" max="9999999999.99" step="0.01" required></label>
      <label><?= lang('pos_close_note') ?><input name="close_note" maxlength="500"></label>
      <button class="btn-update" type="submit"><?= lang('pos_close_shift') ?></button>
    </form>
  </div>
<?php endif; ?>
