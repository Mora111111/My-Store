<?php if ($error !== null): ?>
  <section class="card pos-card">
    <p role="alert"><?= $adminEscape($error) ?></p>
    <a class="btn-update" href="/admin/returns<?= $returnsPosContext ? '?context=pos' : '' ?>"><?= lang('pos_back') ?></a>
  </section>
<?php else: ?>
  <?php
  $renderOptions = static function (bool $direct) use ($adminEscape): void {
      ?>
      <div class="pos-fields">
        <label><?= lang('return_method') ?>
          <select name="refund_method">
            <option value=""><?= lang('return_choose_method') ?></option>
            <?php foreach (ReturnRequest::METHODS as $method): ?>
              <option value="<?= $adminEscape($method) ?>"><?= lang('return_method_' . $method) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label><?= $adminEscape(lang('refund_reference_online_only')) ?>
          <input name="provider_refund_reference" type="text" maxlength="128" dir="ltr">
        </label>
        <label><?= lang('return_stock') ?>
          <select name="restock_items">
            <option value="1"><?= lang('return_sellable') ?></option>
            <option value="0"><?= lang('return_damaged') ?></option>
          </select>
        </label>
        <?php if (!$direct): ?>
          <label><?= lang('return_admin_note') ?><textarea name="admin_note" maxlength="500" rows="2"></textarea></label>
        <?php endif; ?>
      </div>
      <?php
  };
  $filters = $returns['filters'];
  $branchLabels = array_map(Branch::label(...), $branches);
  ?>
  <section class="card pos-card">
    <h2><?= lang('return_direct') ?></h2>
    <p class="admin-helper-text return-lookup-hint" id="return-lookup-hint"><?= lang('return_lookup_hint') ?></p>
    <form action="/admin/returns/order-lookup" method="get" class="pos-fields" data-return-lookup>
      <label><?= lang('return_lookup') ?><input name="order_id" type="text" dir="ltr" maxlength="11" pattern="#?[0-9]+" aria-describedby="return-lookup-hint" required></label>
      <button class="btn-update" type="submit"><?= lang('return_find') ?></button>
    </form>
    <p role="status" data-return-feedback data-empty="<?= $adminEscape(lang('return_no_items')) ?>" data-error="<?= $adminEscape(lang('return_save_failed')) ?>"></p>
    <form action="/admin/returns/direct" method="post" class="pos-stack" data-return-form data-return-direct hidden
        data-quantity-error="<?= $adminEscape(lang('return_invalid_quantity')) ?>">
      <?= CSRF::getField() ?>
      <input type="hidden" name="order_id">
      <div class="pos-stack" data-return-items></div>
      <template data-return-line>
        <label class="pos-cart-row">
          <span data-return-label></span>
          <input type="number" min="0" value="0" step="1" inputmode="numeric" data-return-quantity>
        </label>
      </template>
      <div class="pos-fields">
        <label><?= lang('return_type') ?>
          <select name="request_type">
            <?php foreach (ReturnRequest::TYPES as $type): ?><option value="<?= $type ?>"><?= lang('return_type_' . $type) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label><?= lang('return_reason') ?><textarea name="reason" maxlength="500" rows="2" required></textarea></label>
      </div>
      <?php $renderOptions(true); ?>
      <div><button class="btn-update" type="submit"><?= lang('return_complete') ?></button></div>
    </form>
  </section>
  <section class="card pos-card return-results">
    <form method="get" class="pos-fields return-filters">
      <?php if ($returnsPosContext): ?><input type="hidden" name="context" value="pos"><?php endif; ?>
      <?php foreach (['status' => ReturnRequest::STATUSES, 'source_channel' => ReturnRequest::CHANNELS] as $field => $choices): ?>
        <label><?= lang($field === 'status' ? 'lbl_status' : 'pos_channel') ?>
          <select name="<?= $field ?>">
            <option value=""><?= lang('pos_all') ?></option>
            <?php foreach ($choices as $choice): ?>
              <option value="<?= $choice ?>"<?= ($filters[$field] ?? '') === $choice ? ' selected' : '' ?>><?= lang(($field === 'status' ? 'return_status_' : 'pos_method_') . $choice) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endforeach; ?>
      <?php if ($branches): ?>
        <label><?= lang('pos_branch') ?>
          <select name="branch_id">
            <option value=""><?= lang('pos_all') ?></option>
            <?php foreach ($branches as $id => $branch): ?>
              <option value="<?= (int)$id ?>"<?= ($filters['branch_id'] ?? null) === (int)$id ? ' selected' : '' ?>><?= $adminEscape($branchLabels[$id]) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
      <button class="btn-update" type="submit"><?= lang('pos_filter') ?></button>
    </form>
    <?php if (!$returns['rows']): ?>
      <?php $emptyMessage = 'pos_no_results'; require APP_DIR . '/Views/admin/empty_state.php'; ?>
    <?php endif; ?>
    <?php foreach ($returns['rows'] as $request): ?>
      <article class="pos-stack pos-card">
        <h2><bdi><?= $adminEscape($request['return_code']) ?></bdi> <span class="badge <?= match ($request['status']) {
            'completed' => 'badge-success', 'pending' => 'badge-warning', default => 'status-cancelled',
        } ?>"><?= lang('return_status_' . $request['status']) ?></span></h2>
        <div class="pos-nav">
          <bdi><?= $adminEscape(Order::formatOrderNumber((int)$request['order_id'])) ?></bdi>
          <span><?= lang('pos_method_' . $request['source_channel']) ?></span>
          <span><?= lang('return_type_' . $request['request_type']) ?></span>
          <?php if (isset($branchLabels[$request['branch_id']])): ?><span><?= $adminEscape($branchLabels[$request['branch_id']]) ?></span><?php endif; ?>
          <bdi><?= $adminEscape($request['created_at']) ?></bdi>
        </div>
        <p><?= $adminEscape($request['reason']) ?></p>
        <?php if ($request['admin_note'] !== null): ?><p><?= lang('return_admin_note') ?> · <?= $adminEscape($request['admin_note']) ?></p><?php endif; ?>
        <ul class="pos-records">
          <?php foreach ($returns['items'][$request['id']] ?? [] as $item): ?>
            <li><?= $adminEscape(ReturnRequest::itemLabel($item)) ?> × <bdi><?= (int)$item['quantity'] ?></bdi></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($request['status'] === 'pending' && AdminAccess::can('orders')): ?>
          <form action="/admin/returns/resolve" method="post">
            <?= CSRF::getField() ?>
            <input type="hidden" name="return_id" value="<?= $adminEscape((string)$request['id']) ?>">
            <?php $renderOptions(false); ?>
            <div class="pos-nav">
              <button class="btn-update" type="submit" name="decision" value="complete"><?= lang('return_complete') ?></button>
              <button class="btn-update" type="submit" name="decision" value="reject"><?= lang('return_reject') ?></button>
            </div>
          </form>
        <?php elseif ($request['status'] === 'completed'): ?>
          <div class="pos-nav">
            <span><?= lang('return_total_refunds') ?> <bdi><?= Money::formatNumber($request['refund_total']) ?></bdi></span>
            <?php if ($request['provider_refund_reference'] !== null): ?>
              <span><?= $adminEscape(lang('refund_reference')) ?> <bdi><?= $adminEscape($request['provider_refund_reference']) ?></bdi></span>
            <?php endif; ?>
            <a class="btn-update" href="/admin/returns/receipt?id=<?= $adminEscape((string)$request['id']) ?>"><?= lang('return_receipt') ?></a>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php $pagination = $returns; $pageFilters = $filters + ($returnsPosContext ? ['context' => 'pos'] : []); require __DIR__ . '/../pos/pagination.php'; ?>
  </section>
  <script defer src="<?= Asset::url('/Js/returns.js') ?>"></script>
<?php endif; ?>
