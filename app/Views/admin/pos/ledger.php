<section class="card pos-card">
  <dl class="pos-figures pos-summary">
    <?php foreach (['orders_count' => 'pos_orders', 'total_units' => 'pos_units', 'total_sales' => 'pos_sales', 'total_cost' => 'pos_cost',
        'total_profit' => 'pos_profit', 'total_refunds' => 'return_total_refunds', 'refunded_units' => 'return_refunded_units',
        'net_sales' => 'return_net_sales', 'net_profit' => 'return_net_profit'] as $field => $label): ?>
      <div><dt><?= lang($label) ?></dt><dd><bdi><?= isset($ledger['summary'][$field]) ? Money::formatNumber($ledger['summary'][$field]) : '—' ?></bdi></dd></div>
    <?php endforeach; ?>
  </dl>
  <form method="get" class="pos-fields">
    <?php foreach (['date_from' => 'pos_date_from', 'date_to' => 'pos_date_to'] as $field => $label): ?>
      <?php $date = str_replace(' ', 'T', $filters[$field] ?? ''); ?>
      <label><?= lang($label) ?> <input name="<?= $field ?>" type="datetime-local" value="<?= $adminEscape(strlen($date) === 10 ? $date . 'T' . ($field === 'date_from' ? '00:00' : '23:59') : $date) ?>"></label>
    <?php endforeach; ?>
    <?php if (AdminAccess::branchId(requireMultiBranch: false) === null): ?>
      <label><?= lang('pos_branch') ?>
        <select name="branch_id">
          <option value=""><?= lang('pos_all') ?></option>
          <?php foreach ($branches as $branch): ?>
            <option value="<?= (int)$branch['id'] ?>"<?= ($filters['branch_id'] ?? '') === (string)$branch['id'] ? ' selected' : '' ?>><?= $adminEscape(Branch::label($branch)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <?php foreach (['cashier_id' => 'pos_cashier_id', 'shift_id' => 'pos_shift_number'] as $field => $label): ?>
      <label><?= lang($label) ?><input name="<?= $field ?>" inputmode="numeric" pattern="[0-9]+" value="<?= $adminEscape($filters[$field] ?? '') ?>"></label>
    <?php endforeach; ?>
    <?php foreach (['channel' => ['online', 'pos'], 'payment_method' => SalesLedger::PAYMENT_METHODS, 'status' => [Order::REVIEW, Order::SHIPPED, Order::COMPLETED, Order::CANCELED, Order::AWAITING_PAYMENT]] as $field => $choices): ?>
      <label><?= lang('pos_' . $field) ?>
        <select name="<?= $field ?>">
          <option value=""><?= lang($field === 'status' ? 'pos_default_status' : 'pos_all') ?></option>
          <?php foreach ($choices as $choice): ?>
            <option value="<?= $adminEscape($choice) ?>"<?= ($filters[$field] ?? '') === $choice ? ' selected' : '' ?>><?= $adminEscape($field === 'status' ? lang(match ($choice) {
                Order::REVIEW => 'status_pending', Order::SHIPPED => 'status_shipped', Order::COMPLETED => 'status_completed',
                Order::CANCELED => 'status_cancelled', default => 'pos_awaiting_payment',
            }) : lang('pos_method_' . $choice)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endforeach; ?>
    <label><?= lang('pos_product_search') ?><input type="search" name="q" maxlength="255" value="<?= $adminEscape($filters['q'] ?? '') ?>"></label>
    <button type="submit" class="btn-update"><?= lang('pos_filter') ?></button>
  </form>
  <?php if (Plan::hasFeature('data_export')): ?>
    <a class="btn-update pos-export" href="/admin/export/sales-ledger?<?= $adminEscape(http_build_query($filters)) ?>"><?= lang('export_csv') ?></a>
  <?php endif; ?>
  <div class="table-responsive pos-table" tabindex="0">
    <table>
      <thead><tr>
        <?php foreach (['pos_sold_at', 'pos_order', 'pos_branch', 'pos_cashier', 'pos_shift_number', 'pos_channel', 'pos_payment', 'pos_product', 'pos_units', 'pos_unit_price', 'pos_cost_price', 'pos_total', 'pos_profit'] as $label): ?>
          <th scope="col"><?= lang($label) ?></th>
        <?php endforeach; ?>
      </tr></thead>
      <tbody>
        <?php foreach ($ledger['rows'] as $row): ?>
          <?php $product = $row['title_' . $currentLang] ?: $row['title_ar']; $label = Order::variantLabel($row); ?>
          <tr>
            <td><bdi><?= $adminEscape($row['sold_at']) ?></bdi></td>
            <td><bdi><?= $adminEscape(Order::formatOrderNumber((int)$row['order_id'])) ?></bdi></td>
            <td><?= $adminEscape((string)($row['branch_' . $currentLang] ?? $row['branch_id'] ?? '—')) ?></td>
            <td><?= $adminEscape((string)($row['cashier_name'] ?? $row['cashier_id'] ?? '—')) ?></td>
            <td><bdi><?= $adminEscape((string)($row['shift_id'] ?? '—')) ?></bdi></td>
            <td><?= $adminEscape(lang('pos_method_' . $row['channel'])) ?></td>
            <td><?= $adminEscape(lang('pos_method_' . $row['payment_method'])) ?></td>
            <td class="table-text"><?= $adminEscape($product . ($label !== '' ? ' / ' . $label : '')) ?><?= $row['sku'] ? ' · ' . $adminEscape($row['sku']) : '' ?></td>
            <?php foreach (['quantity', 'unit_price', 'unit_cost', 'line_total', 'line_profit'] as $field): ?>
              <td>
                <bdi><?= isset($row[$field]) ? Money::formatNumber($row[$field]) : '—' ?></bdi>
                <?php if ((int)$row['refunded_units'] > 0): ?>
                  <?php $impact = match ($field) {
                      'quantity' => ['return_refunded_units', $row['refunded_units']],
                      'line_total' => ['return_net_sales', $row['net_sales']],
                      'line_profit' => ['return_net_profit', $row['net_profit']],
                      default => null,
                  }; ?>
                  <?php if ($impact !== null): ?>
                    <small class="badge badge-warning"><?= lang($impact[0]) ?> <bdi><?= isset($impact[1]) ? Money::formatNumber($impact[1]) : '—' ?></bdi></small>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ledger['rows']): ?><tr><td colspan="13"><?= lang('pos_no_results') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php $pagination = $ledger; $pageFilters = $filters; require __DIR__ . '/pagination.php'; ?>
</section>
