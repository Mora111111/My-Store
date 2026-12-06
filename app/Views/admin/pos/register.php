<?php if (!$shift): ?>
  <?php $openBranches = $branches; $returnTo = 'pos'; require __DIR__ . '/open.php'; ?>
<?php elseif (!isset($branches[$shift['branch_id']])): ?>
  <section class="card pos-card">
    <p><?= lang('branch_invalid') ?></p>
    <a class="btn-update" href="/admin/shifts/report?id=<?= $adminEscape((string)$shift['id']) ?>"><?= lang('pos_report') ?></a>
  </section>
<?php else: ?>
  <div class="pos-register" data-pos-register data-shift="<?= $adminEscape((string)$shift['id']) ?>">
    <section class="card pos-card pos-catalog-panel">
      <div class="pos-fields">
        <label><?= lang('pos_product_search') ?><input type="search" id="pos-search" autocomplete="off"></label>
        <label><?= lang('pos_category') ?>
          <select id="pos-category">
            <option value=""><?= lang('pos_all') ?></option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= $adminEscape($category['slug']) ?>"><?= $adminEscape(($category['name_' . $currentLang])) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <div class="pos-pane-scroll">
        <div class="pos-catalog" id="pos-catalog"></div>
        <button class="btn-update" type="button" id="pos-more" hidden><?= lang('pos_more') ?></button>
      </div>
    </section>
    <section class="card pos-card pos-cart-panel">
      <header class="pos-shift-strip">
        <h2><?= lang('pos_cart') ?></h2>
        <a class="badge badge-success" href="/admin/shifts/report?id=<?= $adminEscape((string)$shift['id']) ?>">
          <?= lang('pos_active_shift') ?> <bdi>#<?= $adminEscape((string)$shift['id']) ?></bdi>
        </a>
        <bdi class="pos-branch-name"><?= $adminEscape(Branch::label($branches[$shift['branch_id']])) ?></bdi>
      </header>
      <div id="pos-cart" class="pos-pane-scroll"></div>
      <form id="pos-checkout" class="pos-stack">
        <div class="pos-fields">
          <label><?= lang('pos_customer') ?><input name="customer_name" maxlength="100" autocomplete="off" placeholder="<?= $adminEscape(lang('pos_walk_in')) ?>"></label>
          <label><?= lang('pos_phone') ?><input name="customer_phone" type="tel" maxlength="20" autocomplete="off"></label>
          <label><?= lang('pos_payment') ?>
            <select name="payment_method">
              <?php foreach ($methods as $method): ?>
                <option value="<?= $method ?>"><?= lang($method) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label><?= lang('pos_discount') ?><input name="discount" type="number" min="0" step="0.01" placeholder="0"></label>
          <label id="pos-tender-field"><?= lang('pos_tender') ?><input name="tender" type="number" min="0" step="0.01" placeholder="0"></label>
        </div>
        <dl class="pos-figures">
          <div><dt><?= lang('pos_subtotal') ?></dt><dd><output id="pos-subtotal">0</output></dd></div>
          <div id="pos-change-field"><dt><?= lang('pos_change') ?></dt><dd><output id="pos-change">0</output></dd></div>
          <div class="pos-total"><dt><?= lang('pos_total') ?></dt><dd><output id="pos-total">0</output></dd></div>
        </dl>
        <button class="btn btn-primary" type="submit" disabled><?= lang('pos_complete_sale') ?></button>
        <p id="pos-message" role="status" hidden></p>
        <a class="btn-update" id="pos-receipt" target="_blank" rel="noopener" hidden><?= lang('pos_receipt') ?></a>
      </form>
    </section>
  </div>
  <script type="application/json" id="pos-data"><?= json_encode([
      'catalog' => $catalog,
      'labels' => array_combine(
          ['stock', 'out', 'empty', 'none', 'remove', 'minus', 'plus', 'failed', 'sold', 'currency'],
          array_map('lang', ['pos_stock', 'pos_out', 'pos_empty', 'pos_no_products', 'pos_remove', 'pos_decrease', 'pos_increase', 'pos_save_failed', 'pos_sale_saved', 'currency_egp'])
      ),
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
  <script defer src="<?= Asset::url('/Js/pos.js') ?>"></script>
<?php endif; ?>
