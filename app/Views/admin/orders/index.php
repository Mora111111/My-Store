<?php require __DIR__ . '/nav.php'; ?>
<?php if (!empty($paymentExceptions)): ?>
<div class="card" style="margin-bottom:20px;">
  <h2><?= htmlspecialchars(lang(Plan::hasFeature('online_payment') ? 'payment_reconciliation_heading' : 'payment_reconciliation_history')) ?></h2>
  <p><?= htmlspecialchars(lang('payment_reconciliation_note')) ?></p>
  <div class="table-responsive" tabindex="0">
    <table>
      <thead>
        <tr>
          <th><?= htmlspecialchars(lang('col_order_id')) ?></th>
          <th><?= htmlspecialchars(lang('payment_reference')) ?></th>
          <th><?= htmlspecialchars(lang('lbl_trx_id')) ?></th>
          <th><?= htmlspecialchars(lang('col_total')) ?></th>
          <th><?= htmlspecialchars(lang('lbl_status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($paymentExceptions as $exception): ?>
        <tr>
          <td><?= $exception['order_id'] === null ? '—' : Order::renderOrderBadge((int)$exception['order_id']) ?></td>
          <td><?= htmlspecialchars((string)$exception['provider_order_id']) ?></td>
          <td><?= htmlspecialchars((string)$exception['provider_transaction_id']) ?></td>
          <td><?= Money::formatCents((int)$exception['amount_cents']) ?> <?= htmlspecialchars($exception['currency']) ?></td>
          <td><?= htmlspecialchars(lang('payment_review_' . $exception['reconciliation_reason'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<div class="card">
    <h2 style="margin-top:0;"><i class="fa-solid fa-list"></i> <?= lang('orders_log_heading') ?></h2>
    <?php require APP_DIR . '/Views/admin/branch_filter.php'; ?>
    <?php
    $exportUrl = '/admin/export/orders' . ($branchFilter === null ? '' : '?branch_id=' . $branchFilter);
    require APP_DIR . '/Views/admin/export_link.php';
    ?>
    <div class="table-responsive" tabindex="0">
      <table>
        <tr>
          <th><?= lang('col_order_id') ?></th>
          <th><?= lang('col_customer') ?></th>
          <th><?= lang('col_phone') ?></th>
          <th><?= lang('col_total') ?></th>
          <th><?= lang('col_payment') ?></th>
          <th><?= lang('col_current_status') ?></th>
          <th><?= lang('col_change_status') ?></th>
          <th><?= lang('col_actions') ?></th>
        </tr>
        <?php
        $status_map = [
          'قيد المراجعة' => 'status-pending',
          'تم الشحن' => 'status-shipped',
          'مكتمل' => 'status-completed',
          'ملغي' => 'status-cancelled'
        ];
        $status_lang_map = [
          'قيد المراجعة' => lang('status_pending'),
          'تم الشحن' => lang('status_shipped'),
          'مكتمل' => lang('status_completed'),
          'ملغي' => lang('status_cancelled')
        ];
        ?>
        <?php if (!empty($orders)): ?>
          <?php foreach ($orders as $row):$status = $row['status'];$status_class = $status_map[$status] ?? 'status-pending';
            $display_status = htmlspecialchars($status_lang_map[$status] ?? $status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $allowedStatuses = Order::adminStatusOptions($status);
            $orderCode = htmlspecialchars(Order::formatOrderNumber((int)$row['id']), ENT_QUOTES, 'UTF-8');
            $guestOrder = $row['channel'] === 'online' && $row['user_id'] === null;
            $trackPath = $row['channel'] === 'online' ? Order::trackingPath($row['tracking_token'] ?? null) : null;
            $trackUrl = $trackPath === null ? null : Seo::url($trackPath);
            $courierReference = (string)($row['courier_reference'] ?? '');
            $whatsAppPhone = $trackUrl === null ? null : Order::internationalPhone($row['phone']);
            $whatsAppMessage = $trackUrl === null ? '' : implode("\n", array_filter([
                sprintf(lang('order_tracking_whatsapp_message'), Setting::getStoreName(), Order::formatOrderNumber((int)$row['id'])),
                lang('lbl_status') . ' ' . lang(Order::statusKey($status)),
                $courierReference === '' ? '' : lang('courier_reference') . ' · ' . $courierReference,
                $trackUrl,
            ]));
            $escapedStatus = htmlspecialchars((string)$status, ENT_QUOTES, 'UTF-8');
            $products_items = json_decode((string)($row['products'] ?? ''), true);
            if (is_array($products_items)) {
              foreach ($products_items as &$cart_item) {
                if (is_array($cart_item) && is_string($cart_item['src'] ?? null)) {
                  $cart_item['src'] = Product::getImageUrl($cart_item['src']);
                }
              }
              unset($cart_item);
            }
            $products_json = htmlspecialchars(json_encode($products_items ?: [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8');

            $pay_method = in_array($row['payment_method'] ?? 'cod', ['online', 'online_card', 'online_wallet']) ? '<span class="badge"><i class="fa-regular fa-credit-card"></i> ' . lang('pay_online_badge') . '</span>' : '<span class="badge badge-success"><i class="fa-solid fa-money-bill"></i> ' . lang('pay_cod_badge') . '</span>';
            $paymentStatus = $row['payment_status'] ?? 'pending';
            $paymentLabel = lang(match ($paymentStatus) {
                'paid' => 'pay_status_paid',
                'refunded' => 'pay_status_refunded',
                'failed' => 'pay_status_failed',
                default => 'pay_status_pending',
            });
          ?>
          <tr>
            <td><?= Order::renderOrderBadge((int)$row['id']); ?>
              <?php if (count($orderBranchLabels) > 1 && isset($orderBranchLabels[$row['branch_id']])): ?>
                <span class="badge branch-order-badge"><bdi><?= $adminEscape($orderBranchLabels[$row['branch_id']]) ?></bdi></span>
              <?php endif; ?>
            </td>
            <td class="table-text" style="font-weight:500;"><?= htmlspecialchars($row['full_name']); ?>
              <?php if ($guestOrder): ?><span class="badge order-guest-badge"><?= $adminEscape(lang('order_guest')) ?></span><?php endif; ?>
            </td>
            <td><a dir="ltr" href="tel:<?= htmlspecialchars($row['phone']); ?>" style="color:var(--admin-primary-ink); text-decoration:none;"><?= htmlspecialchars($row['phone']); ?></a></td>
            <td style="font-weight:700; color:var(--admin-text);"><?= Money::formatNumber($row['total_price']); ?> <?= htmlspecialchars(Setting::orderCurrency($row), ENT_QUOTES, 'UTF-8') ?></td>
            <td>
              <div style="display:flex; flex-direction:column; gap:5px;">
                  <?= $pay_method; ?>
                  <span class="badge <?= in_array($paymentStatus, ['paid', 'refunded'], true) ? 'badge-success' : 'badge-warning' ?>"><?= $adminEscape($paymentLabel) ?></span>
                  <?php if ($row['provider_refund_reference'] !== null): ?>
                    <small><?= $adminEscape(lang('refund_reference')) ?> <bdi><?= $adminEscape($row['provider_refund_reference']) ?></bdi></small>
                  <?php endif; ?>
              </div>
            </td>
            <td>
              <span class="status-badge <?= $status_class; ?>"><?= $display_status; ?></span>
              <?php if (isset($orderEmailStatuses[$row['id']])): ?>
                <?php $emailStatus = $orderEmailStatuses[$row['id']]; ?>
                <span class="badge <?= $emailStatus === 'sent' ? 'badge-success' : 'badge-warning' ?>" title="<?= $adminEscape(lang('plan_feature_order_emails')) ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i> <?= $adminEscape(lang('order_email_status_' . $emailStatus)) ?></span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($status === 'ملغي'): ?>
                  <span style="color:var(--admin-danger); font-weight:bold; font-size:14px;"><i class="fa-solid fa-ban"></i> <?= lang('permanently_cancelled') ?></span>
              <?php elseif ($allowedStatuses): ?>
                <div class="actions-flex">
                  <button type="button" class="btn-update order-status-button"
                    data-id="<?= (int)$row['id'] ?>" data-order-code="<?= $orderCode ?>" data-status="<?= $escapedStatus ?>"
                    data-refund-required="<?= $paymentStatus === 'paid' && in_array($row['payment_method'], Order::ONLINE_METHODS, true) ? '1' : '0' ?>"
                    data-allowed="<?= htmlspecialchars(json_encode($allowedStatuses), ENT_QUOTES, 'UTF-8') ?>"
                    data-delivery-required="<?= $status !== Order::COMPLETED && Order::requiresDeliveryCode($row) ? '1' : '0' ?>">
                      <i class="fa-solid fa-pen"></i> <?= lang('btn_change_status') ?>
                  </button>
                  <?php if (Order::needsNewDeliveryCode($row) && $status !== Order::COMPLETED): ?>
                      <?= CSRF::action('/admin/orders/renew-delivery-code', htmlspecialchars(lang('delivery_code_renew')), 'btn-update', ['order_id' => (string)$row['id']]) ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <div class="actions-flex">
                  <button class="btn-view details-btn"
                    data-id="<?= $row['id']; ?>"
                    data-order-code="<?= $orderCode; ?>"
                    data-currency="<?= htmlspecialchars(Setting::orderCurrency($row), ENT_QUOTES, 'UTF-8') ?>"
                    data-delivery-verified="<?= !empty($row['delivery_verified_at']) ? '1' : '0' ?>"
                    data-status="<?= $escapedStatus; ?>"
                    data-customer="<?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-total="<?= htmlspecialchars($row['total_price'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-products="<?= $products_json; ?>"
                    data-address1="<?= htmlspecialchars($row['address_line1'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-address2="<?= htmlspecialchars($row['address_line2'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-city="<?= htmlspecialchars($row['city'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-gov="<?= htmlspecialchars($row['governorate'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-zip="<?= htmlspecialchars($row['zip_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-phone="<?= htmlspecialchars($row['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-date="<?= isset($row['created_at']) ? date('Y-m-d h:i A', strtotime($row['created_at'])) : ''; ?>"
                    data-pay-method="<?= htmlspecialchars($row['payment_method'] ?? 'cod', ENT_QUOTES, 'UTF-8'); ?>"
                    data-pay-status="<?= $adminEscape($paymentLabel) ?>"
                    data-trx-id="<?= htmlspecialchars($row['transaction_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    >
                    <i class="fa-solid fa-eye"></i> <?= lang('btn_view') ?>
                  </button>
                  <?php if ($trackUrl !== null): ?>
                    <button type="button" class="btn-view" data-order-copy="<?= $adminEscape($trackUrl) ?>"
                      data-copied="<?= $adminEscape(lang('order_tracking_copied')) ?>"><?= $adminEscape(lang('order_tracking_admin_copy')) ?></button>
                    <?php if ($whatsAppPhone !== null): ?>
                      <a class="btn-view" target="_blank" rel="noopener noreferrer"
                        href="<?= $adminEscape('https://wa.me/' . $whatsAppPhone . '?text=' . rawurlencode($whatsAppMessage)) ?>"><?= $adminEscape(lang('order_tracking_admin_whatsapp')) ?></a>
                    <?php endif; ?>
                    <details class="order-courier">
                      <summary><?= $adminEscape(lang('courier_reference')) ?><?php if ($courierReference !== ''): ?> <bdi><?= $adminEscape($courierReference) ?></bdi><?php endif; ?></summary>
                      <form method="post" action="/admin/orders/courier-reference">
                        <?= CSRF::getField() ?>
                        <input type="hidden" name="order_id" value="<?= (int)$row['id'] ?>">
                        <input type="text" name="courier_reference" maxlength="120" dir="auto" class="form_input"
                          value="<?= $adminEscape($courierReference) ?>" aria-label="<?= $adminEscape(lang('courier_reference')) ?>">
                        <button type="submit" class="btn-update"><?= $adminEscape(lang('confirm_btn')) ?></button>
                      </form>
                    </details>
                  <?php endif; ?>
                  <?php if ($canPrintOrders): ?>
                    <a class="btn-view order-print-action" href="/admin/orders/invoice?id=<?= (int)$row['id'] ?>">
                      <i class="fa-solid fa-file-invoice" aria-hidden="true"></i> <?= $adminEscape(lang('merchant_invoice')) ?>
                    </a>
                    <a class="btn-view order-print-action" href="/admin/orders/shipping-label?id=<?= (int)$row['id'] ?>">
                      <i class="fa-solid fa-tag" aria-hidden="true"></i> <?= $adminEscape(lang('merchant_shipping_label')) ?>
                    </a>
                  <?php elseif ($showPrintUpgrade): ?>
                    <a class="btn-view order-print-action" href="<?= $adminEscape(Plan::upgradePath('shipping_labels')) ?>">
                      <i class="fa-solid fa-lock" aria-hidden="true"></i> <?= $adminEscape(lang('plan_feature_shipping_labels')) ?>
                    </a>
                  <?php endif; ?>
                  <?php if ($status === 'ملغي'): ?>
                    <form method="POST" action="/admin/orders/delete" style="display:inline-block; margin:0;" onsubmit="return confirm('<?= lang('confirm_delete_order') ?>');">
                      <?= CSRF::getField() ?>
                      <input type="hidden" name="id" value="<?= $row['id']; ?>">
                      <button type="submit" class="btn-delete" style="border:none; cursor:pointer; font-family:inherit;"><i class="fa-solid fa-trash"></i></button>
                    </form>
                  <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="8" style="text-align:center; padding:40px; color:var(--admin-text-muted); font-size:16px;"><i class="fa-solid fa-cart-shopping" style="font-size:40px; margin-bottom:15px; opacity:0.5;"></i><br><?= lang('no_orders_yet') ?></td></tr>
        <?php endif; ?>
      </table>
    </div>
    <?php if ($orderPage['pages'] > 1): ?>
      <?php
      $page = $orderPage['page'];
      $pages = $orderPage['pages'];
      $pageUrl = static fn(int $number): string => '/admin/orders?' . http_build_query(['page' => $number] + $_GET, '', '&', PHP_QUERY_RFC3986);
      ?>
      <nav class="orders-pagination" aria-label="<?= $adminEscape(lang('orders_pagination')) ?>">
        <?php if ($page > 1): ?>
          <a class="btn-update" rel="prev" href="<?= $adminEscape($pageUrl($page - 1)) ?>"><?= $adminEscape(lang('catalog_previous')) ?></a>
        <?php endif; ?>
        <span aria-current="page"><bdi><?= $page ?> / <?= $pages ?></bdi></span>
        <?php if ($page < $pages): ?>
          <a class="btn-update" rel="next" href="<?= $adminEscape($pageUrl($page + 1)) ?>"><?= $adminEscape(lang('catalog_next')) ?></a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
</div>

<div id="adminOrderModal" class="modal-overlay">
  <div class="modal-content-modern" style="width: 850px; max-width: 95%; padding: 0;">

    <div class="modal-header-modern">
      <h3 class="modal-title-modern">
        <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
        <?= lang('modal_order_details_title') ?> <span id="modalOrderId" dir="ltr" style="display:inline-block; unicode-bidi:isolate; font-family:monospace; color:var(--admin-primary-ink); font-weight:800;"></span>
      </h3>
      <i class="fa-solid fa-xmark close-btn-modern" id="closeAdminModalBtn"></i>
    </div>

    <div class="modal-body-modern admin-order-details">

      <div class="admin-order-grid">

        <div style="background: var(--admin-surface); padding: 20px; border-radius: 12px; border: 1px solid var(--admin-border); box-shadow: var(--admin-shadow);">
          <h4 style="margin: 0 0 15px 0; color: var(--admin-text-muted); font-size: 15px; display: flex; align-items: center; gap: 8px; border-bottom: 2px solid var(--admin-surface-hover); padding-bottom: 10px;">
            <div style="background: var(--admin-primary-soft); color: var(--admin-primary-ink); width: 30px; height: 30px; border-radius: 8px; display: flex; justify-content: center; align-items: center;"><i class="fa-solid fa-user"></i></div> <?= lang('customer_details') ?>
          </h4>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_name') ?></strong> <span id="modalCustomer"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_phone') ?></strong> <span id="modalPhone" style="color: var(--admin-primary-ink); font-weight: bold; direction: ltr; display: inline-block;"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_date') ?></strong> <span id="modalDate"></span></p>
        </div>

        <div style="background: var(--admin-surface); padding: 20px; border-radius: 12px; border: 1px solid var(--admin-border); box-shadow: var(--admin-shadow);">
          <h4 style="margin: 0 0 15px 0; color: var(--admin-text-muted); font-size: 15px; display: flex; align-items: center; gap: 8px; border-bottom: 2px solid var(--admin-surface-hover); padding-bottom: 10px;">
            <div style="background: var(--admin-primary-soft); color: var(--admin-primary-ink); width: 30px; height: 30px; border-radius: 8px; display: flex; justify-content: center; align-items: center;"><i class="fa-solid fa-truck-fast"></i></div> <?= lang('shipping_details') ?>
          </h4>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_region') ?></strong> <span id="modalCityGov"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_address1') ?></strong> <span id="modalAddr1"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_address2') ?></strong> <span id="modalAddr2"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_zip') ?></strong> <span id="modalZip"></span></p>
          <div id="modalDeliveryCodeRow" hidden style="margin-top:12px;padding:10px;border-radius:8px;background:var(--admin-surface-hover);">
            <?= htmlspecialchars(lang('delivery_verified')) ?>
          </div>
        </div>

        <div style="background: var(--admin-surface); padding: 20px; border-radius: 12px; border: 1px solid var(--admin-border); box-shadow: var(--admin-shadow);">
          <h4 style="margin: 0 0 15px 0; color: var(--admin-text-muted); font-size: 15px; display: flex; align-items: center; gap: 8px; border-bottom: 2px solid var(--admin-surface-hover); padding-bottom: 10px;">
            <div style="background: var(--admin-warning-soft); color: var(--admin-warning); width: 30px; height: 30px; border-radius: 8px; display: flex; justify-content: center; align-items: center;"><i class="fa-solid fa-wallet"></i></div> <?= lang('payment_details') ?>
          </h4>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_method') ?></strong> <span id="modalPayMethod" style="font-weight:bold;"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_status') ?></strong> <span id="modalPayStatus"></span></p>
          <p style="margin: 8px 0; font-size: 14px; color: var(--admin-text-secondary);"><strong><?= lang('lbl_trx_id') ?></strong> <span id="modalTrxId" style="font-family: monospace; color: var(--admin-text-muted);"></span></p>
        </div>

      </div>

      <div style="background: var(--admin-surface); border-radius: 12px; border: 1px solid var(--admin-border); overflow: hidden; box-shadow: var(--admin-shadow);">
        <h4 style="margin: 0; padding: 15px 20px; background: var(--admin-surface-hover); color: var(--admin-text-secondary); font-size: 16px; border-bottom: 1px solid var(--admin-border); display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-boxes-stacked" style="color: var(--admin-text-muted);"></i> <?= lang('ordered_products') ?>
        </h4>
        <div id="modalProductsList" style="padding: 10px 20px; display: flex; flex-direction: column; gap: 10px;"></div>

        <div style="background: var(--admin-surface-subtle); padding: 20px; border-top: 2px dashed var(--admin-border); display: flex; justify-content: space-between; align-items: center;">
          <span style="font-size: 18px; font-weight: 700; color: var(--admin-text-muted);"><?= lang('grand_total') ?></span>
          <span id="modalGrandTotal" style="font-size: 24px; font-weight: 900; color: var(--admin-success);"></span>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="<?= Asset::url('/Js/product-media.js') ?>"></script>
<script>
const orderImageFallback = <?= json_encode(Setting::getLogoUrl(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

document.querySelectorAll('.details-btn').forEach(btn => {
  btn.addEventListener('click', function() {
    const orderCurrency = this.dataset.currency;
    const productsJson = this.getAttribute('data-products');

    document.getElementById('modalOrderId').textContent = this.getAttribute('data-order-code');
    document.getElementById('modalDeliveryCodeRow').hidden = this.dataset.deliveryVerified !== '1';
    document.getElementById('modalCustomer').innerText = this.getAttribute('data-customer');
    document.getElementById('modalDate').innerText = this.getAttribute('data-date');
    document.getElementById('modalAddr1').innerText = this.getAttribute('data-address1');
    document.getElementById('modalAddr2').innerText = this.getAttribute('data-address2') || '<?= lang('none_provided') ?>';
    document.getElementById('modalCityGov').innerText = this.getAttribute('data-gov') + ' - ' + this.getAttribute('data-city');
    document.getElementById('modalPhone').innerText = this.getAttribute('data-phone');
    document.getElementById('modalZip').innerText = this.getAttribute('data-zip') || '<?= lang('none_provided') ?>';
    document.getElementById('modalGrandTotal').innerText = window.formatMoneyNumber(this.dataset.total) + ' ' + orderCurrency;

    const methodVal = this.getAttribute('data-pay-method');
    const payMethod = (methodVal === 'online_card' || methodVal === 'online_wallet' || methodVal === 'online') ? '<span style="color:var(--admin-primary-ink);"><?= lang('pay_method_online_long') ?></span>' : '<span style="color:var(--admin-success);"><?= lang('pay_method_cod_long') ?></span>';
    const trxId = this.getAttribute('data-trx-id') || '---';

    document.getElementById('modalPayMethod').innerHTML = payMethod;
    document.getElementById('modalPayStatus').textContent = this.dataset.payStatus;
    document.getElementById('modalTrxId').innerText = trxId;

    const productsList = document.getElementById('modalProductsList');
    productsList.innerHTML = '';

    try {
      const products = JSON.parse(productsJson);
      if(products.length === 0) {
        productsList.innerHTML = '<div style="text-align:center; padding:20px; color:var(--admin-text-muted);"><?= lang('no_product_details') ?></div>';
      } else {
        products.forEach(product => {
          const imgUrl = safeProductImageUrl(product.src, orderImageFallback);
          const title = product.title || <?= json_encode(lang('unknown_product'), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
          const price = product.price || '0';
          const qty = positiveProductInteger(product.number || product.quantity || product.qty || product.quantty, 1);
          const numericPrice = parseFloat(String(price).replace(/[^\d.]/g, '')) || 0;
          const subtotal = window.formatMoneyNumber(product.line_total ?? numericPrice * qty);

          productsList.insertAdjacentHTML('beforeend', `
            <div style="display: flex; align-items: center; justify-content: space-between; padding: 15px 0; border-bottom: 1px solid var(--admin-surface-hover);">
                <div style="display: flex; align-items: center; gap: 15px; flex: 1;">
                    <img style="width: 60px; height: 60px; object-fit: contain; border-radius: 8px; border: 1px solid var(--admin-border); padding: 4px; background: var(--admin-surface);">
                    <div>
                        <h5 class="order-item-title" style="margin: 0 0 5px 0; color: var(--admin-text); font-size: 15px; font-weight: 700;"></h5>
                        <small class="order-item-variant" hidden></small>
                        <div style="display: flex; gap: 15px; font-size: 13px; color: var(--admin-text-muted);">
                            <span><?= htmlspecialchars(lang('lbl_qty')) ?> <strong class="order-item-quantity" style="color: var(--admin-text-secondary);"></strong></span>
                            <span><?= lang('lbl_unit_price') ?> <strong style="color: var(--admin-text-secondary);">${window.formatMoneyNumber(numericPrice)} <span class="order-item-currency"></span></strong></span>
                        </div>
                    </div>
                </div>
                <div style="text-align:end; min-width:100px;">
                    <div style="font-weight: 800; color: var(--admin-warning); font-size: 16px;">${subtotal} <span class="order-item-currency"></span></div>
                </div>
            </div>
          `);
          const row = productsList.lastElementChild;
          row.querySelector('img').src = imgUrl;
          row.querySelector('.order-item-title').textContent = String(title);
          const variantLabel = product['variant_label_' + document.documentElement.lang];
          const variant = row.querySelector('.order-item-variant');
          variant.textContent = variantLabel ?? '';
          variant.hidden = !variantLabel;
          row.querySelector('.order-item-quantity').textContent = qty;
          row.querySelectorAll('.order-item-currency').forEach(element => {
            element.textContent = orderCurrency;
          });
        });

        if(productsList.lastElementChild) {
            productsList.lastElementChild.style.borderBottom = 'none';
        }
      }
    } catch (e) {
      productsList.innerHTML = '<div style="text-align:center; padding:20px; color:var(--admin-danger);"><?= lang('error_processing_products') ?></div>';
    }

    document.getElementById('adminOrderModal').style.display = 'flex';
  });
});

document.getElementById('closeAdminModalBtn').addEventListener('click', () => {
  document.getElementById('adminOrderModal').style.display = 'none';
});
window.onclick = function(event) {
  const modal = document.getElementById('adminOrderModal');
  if (event.target == modal) modal.style.display = 'none';
  const statusModal = document.getElementById('statusModal');
  if (event.target == statusModal) statusModal.style.display = 'none';
}
</script>
<script defer src="<?= Asset::url('/Js/order-tracking.js') ?>"></script>

<div id="statusModal" class="modal-overlay">
  <div class="modal-content-modern" style="width: 450px;">
    <div class="modal-header-modern">
      <h3 class="modal-title-modern"><i class="fa-solid fa-pen-to-square" style="color:var(--admin-primary-ink);"></i> <?= lang('update_order_status_title') ?> <span id="statusModalOrderIdTxt" dir="ltr" style="display:inline-block; unicode-bidi:isolate; font-family:monospace;"></span></h3>
      <i class="fa-solid fa-xmark close-btn-modern" onclick="closeStatusModal()"></i>
    </div>
    <div class="modal-body-modern">
      <form method="POST" action="/admin/orders/update">
        <?= CSRF::getField() ?>
        <input type="hidden" name="order_id" id="statusModalOrderId">

        <div class="form-group" style="margin-bottom:15px;">
            <label style="display:block; font-weight:bold; margin-bottom:6px;"><?= lang('lbl_new_status') ?></label>
            <select name="new_status" id="statusModalSelect" class="form_input" required style="width:100%; padding:10px; border-radius:8px; border:1px solid var(--admin-border-strong);">
                <option value="قيد المراجعة"><?= lang('status_pending') ?></option>
                <option value="تم الشحن"><?= lang('status_shipped') ?></option>
                <option value="مكتمل"><?= lang('status_completed') ?></option>
                <option value="ملغي"><?= lang('status_cancelled') ?></option>
            </select>
        </div>

        <div id="order-delivery-code-field" class="form-group" hidden>
            <label for="order-delivery-code"><?= htmlspecialchars(lang('delivery_code_admin_hint')) ?></label>
            <input id="order-delivery-code" name="delivery_code" class="form_input" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="off" disabled>
        </div>
        <div id="order-refund-field" class="form-group" hidden>
            <label for="order-refund-reference"><?= $adminEscape(lang('refund_reference')) ?></label>
            <input id="order-refund-reference" name="provider_refund_reference" class="form_input" maxlength="128" dir="ltr" disabled>
            <p class="admin-helper-text"><?= $adminEscape(lang('refund_reference_required')) ?></p>
        </div>
        <div class="form-group" style="margin-bottom:15px;">
            <label style="display:block; font-weight:bold; margin-bottom:6px;"><?= lang('lbl_customer_msg') ?></label>
            <textarea name="admin_message" class="textarea-modern" style="min-height: 100px;" placeholder="<?= lang('ph_customer_msg') ?>"></textarea>
        </div>

        <div class="modal-footer-modern">
          <button type="button" class="btn-cancel-modern" onclick="closeStatusModal()"><?= lang('cancel_btn') ?></button>
          <button type="submit" class="btn-save-modern"><i class="fa-solid fa-check"></i> <?= lang('btn_save_update') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.order-status-button').forEach(button => {
  button.addEventListener('click', () => {
    const { id, status, orderCode, allowed } = button.dataset;
    const statusSelect = document.getElementById('statusModalSelect');
    const permitted = JSON.parse(allowed);
    document.getElementById('statusModalOrderIdTxt').textContent = orderCode;
    document.getElementById('statusModalOrderId').value = id;
    Array.from(statusSelect.options).forEach(option => {
      option.disabled = !permitted.includes(option.value);
      option.hidden = option.disabled;
    });
    statusSelect.value = status;
    const field = document.getElementById('order-delivery-code-field');
    const code = document.getElementById('order-delivery-code');
    const refundField = document.getElementById('order-refund-field');
    const refundReference = document.getElementById('order-refund-reference');
    code.value = '';
    refundReference.value = '';
    const updateFields = () => {
      const required = button.dataset.deliveryRequired === '1' && statusSelect.value === <?= json_encode(Order::COMPLETED, JSON_HEX_TAG) ?>;
      field.hidden = !required;
      code.disabled = !required;
      code.required = required;
      const refundRequired = button.dataset.refundRequired === '1' && statusSelect.value === <?= json_encode(Order::CANCELED, JSON_HEX_TAG) ?>;
      refundField.hidden = !refundRequired;
      refundReference.disabled = !refundRequired;
      refundReference.required = refundRequired;
    };
    statusSelect.onchange = updateFields;
    updateFields();
    document.getElementById('statusModal').style.display = 'flex';
  });
});
function closeStatusModal() {
    document.getElementById('statusModal').style.display = 'none';
}
</script>
