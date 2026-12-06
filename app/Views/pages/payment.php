<style>
    body { font-family: 'Tajawal', sans-serif; background-color: #f4f6f9; }

    .container_payment { padding-top: 120px !important; }
    .box_payment { max-width: 1200px; margin: 0 auto; padding: 0 25px; display: flex; align-items: center; justify-content: space-between; }
    
    .logo_payment { height: 60px !important; background-color: rgba(255, 255, 255, 0.95); padding: 5px 15px; border-radius: 10px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); transition: 0.3s; }
    .logo_payment:hover { transform: scale(1.05); }

    .back-link { background: rgba(255, 255, 255, 0.15); color: #ffffff; text-decoration: none; font-weight: 700; font-size: 18px; padding: 10px 20px; border-radius: 40px; display: inline-flex; align-items: center; gap: 10px; border: 1px solid rgba(255, 255, 255, 0.2); transition: 0.3s; }
    .back-link:hover { background: #38bdf8; color: #0f172a; border-color: #38bdf8; transform: translateX(-5px); }

    .item_payment { padding: 35px !important; border-radius: 20px !important; box-shadow: 0 10px 25px rgba(0,0,0,0.05) !important; background: #fff; border: none !important; margin-bottom: 25px; }
    .title_payment { font-size: 24px !important; font-weight: bold !important; margin-bottom: 25px !important; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; color: #0f172a; }

    .box_order_total span { font-size: 20px !important; }
    .order_total { font-size: 28px !important; color: #0f172a !important; font-weight: bold; }

    .order_btn { font-size: 22px !important; padding: 18px 20px !important; border-radius: 50px !important; background: linear-gradient(145deg, #f97316, #ea580c) !important; color: white !important; font-weight: bold !important; transition: 0.3s !important; box-shadow: 0 8px 15px rgba(249, 115, 22, 0.3) !important; border: none !important; width: 100%; cursor: pointer; }
    .order_btn:hover { transform: translateY(-3px) !important; background: linear-gradient(145deg, #ea580c, #c2410c) !important; }

    .form_input { font-size: 18px !important; padding: 16px !important; border-radius: 12px !important; border: 2px solid #e2e8f0 !important; width: 100%; margin-bottom: 15px; font-family: 'Tajawal', sans-serif; }
    .form_input:focus { border-color: #f97316 !important; outline: none !important; }
    .form_input[aria-invalid] { border-color: #ef4444 !important; }
    .box_address, .change_address { font-family: inherit; }

    .send_btn, .change_modal_btn { font-size: 20px !important; padding: 15px 30px !important; border-radius: 40px !important; font-weight: bold !important; border: none; cursor: pointer; transition: 0.3s; }
    .send_btn { background: #f97316; color: white; }
    .send_btn:hover { background: #ea580c; }
    .done_change_btn { background: #10b981; color: white; }
    
    .container_modal { 
        border-radius: 25px !important; 
        padding: 20px !important; 
        z-index: 1005 !important;
    }

    .item_payment.address:empty { 
        display: none !important; 
    }
    label[for="checkout-branch"] { display: block; }
    #checkout-branch-details { color: #475569; overflow-wrap: anywhere; }
    #checkout-branch-status { color: #b91c1c; overflow-wrap: anywhere; }

    .layer {
        z-index: 1004 !important;
        position: fixed !important; 
    }
</style>

<script type="application/json" id="checkout-saved-address"><?= json_encode($lastOrder ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<template id="checkout-address-empty">
  <h4 class="title_payment"><?= htmlspecialchars(lang('shipping_address_title')) ?></h4>
  <button type="button" class="box_address" data-edit-address style="width:100%;cursor:pointer;background:#f8fafc;padding:15px;border-radius:8px;border:2px dashed #cbd5e1;color:#3b82f6;font-weight:bold;">
    <i class="fa-solid fa-plus"></i> <?= htmlspecialchars(lang('add_shipping_address')) ?>
  </button>
</template>
<template id="checkout-address-filled">
  <div class="address_details" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
    <h4 class="title_payment"><?= htmlspecialchars(lang('shipping_address_title')) ?></h4>
    <button type="button" class="change_address" data-edit-address style="background:transparent;border:0;color:var(--main-color);cursor:pointer;font-weight:bold;">
      <i class="fa-solid fa-pen"></i> <?= htmlspecialchars(lang('edit_text')) ?>
    </button>
  </div>
  <div class="content_address" style="background:#f8fafc;padding:15px;border-radius:8px;line-height:1.8;border:1px solid #e2e8f0;">
    <h5 data-address="full_name" style="margin:0;font-size:16px;color:#0f172a;"></h5>
    <span data-address="phone" style="display:block;color:#64748b;"></span>
    <hr style="border:0;border-top:1px solid #e2e8f0;margin:10px 0;">
    <span data-address="address_line1"></span>، <span data-address="address_line2"></span><br>
    <span data-address="city"></span> - <span data-address="governorate"></span><br>
    <span style="color:#64748b;"><?= htmlspecialchars(lang('zip_code_label')) ?></span><span data-address="zip_code"></span>
  </div>
</template>

<div class="container_payment">
  <div class="content_payment">
    <?php if ($guestCheckout): ?>
      <section class="item_payment checkout-guest">
        <p class="checkout-guest-signin"><a href="/login?return_to=%2Fcheckout"><?= htmlspecialchars(lang('checkout_sign_in')) ?></a> <?= htmlspecialchars(lang($canSignInForOnlinePayment ? 'checkout_guest_online_hint' : 'checkout_guest_hint')) ?></p>
        <h4 class="title_payment"><?= htmlspecialchars(lang('shipping_address_title')) ?></h4>
        <form id="checkout-guest-address" class="checkout-guest-fields" method="post" action="/checkout/process">
          <?php
          $guestFields = [
              ['full_name', 'customer_name_ph', 'text', 'name', 100, true],
              ['phone', 'phone_number_ph', 'tel', 'tel', 20, true],
              ['address_line1', 'checkout_delivery_address', 'text', 'street-address', 500, true],
          ];
          if (!$checkoutZones) {
              $guestFields[] = ['governorate', 'governorate_ph', 'text', 'address-level1', 50, true];
          }
          if ($acceptGuestEmail) {
              $guestFields[] = ['guest_email', 'checkout_guest_email', 'email', 'email', 255, false];
          }
          foreach ($guestFields as [$name, $label, $type, $autocomplete, $limit, $required]):
          ?>
            <div>
              <label for="checkout-guest-<?= $name ?>"><?= htmlspecialchars(lang($label)) ?></label>
              <input id="checkout-guest-<?= $name ?>" class="form_input" name="<?= $name ?>" type="<?= $type ?>"
                autocomplete="shipping <?= $autocomplete ?>" maxlength="<?= $limit ?>"<?= $required ? ' required' : '' ?><?= $type === 'tel' ? ' dir="ltr"' : '' ?>>
            </div>
          <?php endforeach; ?>
        </form>
      </section>
    <?php else: ?>
    <div class="item_payment address"></div>
    <?php endif; ?>
    <?php if ($checkoutZones): ?>
      <section class="item_payment">
        <label for="checkout-shipping-zone" class="title_payment" style="display:block"><?= htmlspecialchars(lang('shipping_zone_label')) ?></label>
        <select id="checkout-shipping-zone" class="form_input" name="shipping_zone_id" aria-describedby="checkout-shipping-zone-status">
          <?php foreach ($checkoutZones as $zone): ?>
            <option value="<?= (int)$zone['id'] ?>" data-governorate-ar="<?= htmlspecialchars(mb_substr(ShippingZone::label($zone, 'ar'), 0, 50)) ?>"
              data-governorate-en="<?= htmlspecialchars(mb_substr(ShippingZone::label($zone, 'en'), 0, 50)) ?>"><?= htmlspecialchars(ShippingZone::label($zone)) ?></option>
          <?php endforeach; ?>
        </select>
        <p id="checkout-shipping-zone-status" role="status"></p>
      </section>
    <?php endif; ?>
    <?php if ($checkoutBranches): ?>
      <section class="item_payment">
        <label for="checkout-branch" class="title_payment"><?= htmlspecialchars(lang('branch_label')) ?></label>
        <select id="checkout-branch" class="form_input" name="branch_id" aria-describedby="checkout-branch-details checkout-branch-status">
          <?php foreach ($checkoutBranches as $branch): ?>
            <option value="<?= (int)$branch['id'] ?>" data-address="<?= htmlspecialchars($branch['address_' . Setting::locale()]) ?>"
              data-phone="<?= htmlspecialchars($branch['phone']) ?>"<?= $branch['is_default'] ? ' selected' : '' ?>><?= htmlspecialchars(Branch::label($branch)) ?></option>
          <?php endforeach; ?>
        </select>
        <p id="checkout-branch-details"></p>
        <p id="checkout-branch-status" role="status"></p>
      </section>
    <?php endif; ?>
    
    <div class="item_payment" id="order-review-section">
      <h4 class="title_payment"><?= lang('order_products_title') ?></h4>
      <div id="review-products-container" style="display: flex; flex-direction: column; gap: 15px;"></div>
    </div>

    <div class="item_payment">
      <h4 class="title_payment"><?= lang('payment_methods_title') ?></h4>
      <?php if ($guestCheckout): ?><p><?= htmlspecialchars(lang($canSignInForOnlinePayment ? 'checkout_guest_cod_online' : 'checkout_guest_cod')) ?></p><?php endif; ?>
      <p id="paymob-settlement-hint" hidden><?= htmlspecialchars(lang('paymob_settlement_egp')) ?></p>
      <div class="payment-methods-container" style="display: flex; flex-direction: column; gap: 15px;">
        
        <label style="display: flex; align-items: center; justify-content: space-between; padding: 15px; border: 2px solid var(--main-color); border-radius: 12px; cursor: pointer; background: #f8fafc; transition: 0.3s;" id="label_cod">
            <div style="display: flex; align-items: center; gap: 15px;">
                <input type="radio" name="payment_method" value="cod" checked style="width: 20px; height: 20px; accent-color: var(--main-color);">
                <div>
                    <h5 style="margin: 0; font-size: 16px; color: #0f172a;"><?= lang('cod_title') ?></h5>
                    <span style="font-size: 13px; color: #64748b;"><?= lang('cod_desc') ?></span>
                </div>
            </div>
            <i class="fa-solid fa-hand-holding-dollar" style="font-size: 24px; color: #64748b;"></i>
        </label>

        <?php if (!$guestCheckout && in_array('online_card', $onlineMethods, true)): ?>
        <label style="display: flex; align-items: center; justify-content: space-between; padding: 15px; border: 2px solid #e2e8f0; border-radius: 12px; cursor: pointer; background: #fff; transition: 0.3s;" id="label_online_card">
            <div style="display: flex; align-items: center; gap: 15px;">
                <input type="radio" name="payment_method" value="online_card" style="width: 20px; height: 20px; accent-color: var(--main-color);">
                <div>
                    <h5 style="margin: 0; font-size: 16px; color: #0f172a;"><?= lang('online_card_title') ?></h5>
                    <?php if (!$checkoutZones): ?><span style="font-size: 13px; color: #10b981; font-weight: bold;"><?= lang('free_shipping_badge') ?></span><?php endif; ?>
                </div>
            </div>
            <div style="display: flex; gap: 5px;">
                <img src="/images/payment/payment_1.png" style="height: 20px;">
                <img src="/images/payment/payment_2.png" style="height: 20px;">
            </div>
        </label>

        <?php endif; ?>
        <?php if (!$guestCheckout && in_array('online_wallet', $onlineMethods, true)): ?>
        <label style="display: flex; align-items: center; justify-content: space-between; padding: 15px; border: 2px solid #e2e8f0; border-radius: 12px; cursor: pointer; background: #fff; transition: 0.3s;" id="label_online_wallet">
            <div style="display: flex; align-items: center; gap: 15px;">
                <input type="radio" name="payment_method" value="online_wallet" style="width: 20px; height: 20px; accent-color: var(--main-color);">
                <div>
                    <h5 style="margin: 0; font-size: 16px; color: #0f172a;"><?= lang('online_wallet_title') ?></h5>
                    <?php if (!$checkoutZones): ?><span style="font-size: 13px; color: #10b981; font-weight: bold;"><?= lang('free_shipping_badge') ?></span><?php endif; ?>
                </div>
            </div>
            <div style="display: flex; gap: 5px;">
                <i class="fa-solid fa-wallet" style="font-size: 24px; color: #64748b;"></i>
            </div>
        </label>
        <?php endif; ?>

      </div>
    </div>
  </div>

  <div class="content_payment">
    <div class="item_payment" id="item-payment">
      <h4 class="title_payment"><?= lang('summary_title') ?></h4>
      <div class="boxs_order_total">
        <div class="box_order_total">
          <span><?= lang('order_total_title') ?></span>
          <span class="order_total cart-total-price"></span>
        </div>
        <div class="box_order_total">
          <span><?= lang('shipping_costs_title') ?></span>
          <span id="display-shipping-cost"><?php echo isset($site_settings['shipping_cost']) && $site_settings['shipping_cost'] > 0 ? Money::formatNumber($site_settings['shipping_cost']) . ' ' . htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') : lang('free_text'); ?></span>
        </div>
        <?php if (Plan::hasFeature('shipping_zones')): ?>
          <p id="checkout-free-shipping" role="status" hidden style="color:#146c47;font-weight:700"><?= htmlspecialchars(lang('shipping_free_applied')) ?></p>
        <?php endif; ?>
        <div class="box_order_total" id="discount-row" style="color: #10b981; font-weight: bold; display: none;">
          <span id="discount-title"><?= lang('discount_coupon_title') ?></span>
          <span id="display-discount-amount">- 0 <?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      </div>
      <div class="boxs_order_total">
        <div class="box_order_total">
          <span><?= lang('final_total_title') ?></span>
          <span class="order_total final-total-price"></span>
        </div>
        <button class="order_btn"<?= $guestCheckout ? ' type="submit" form="checkout-guest-address"' : ' type="button"' ?>
          disabled aria-busy="true" aria-describedby="checkout-quote-status"
          data-confirm-label="<?= htmlspecialchars(lang('confirm_order_btn')) ?>"><?= htmlspecialchars(lang('checkout_quote_loading')) ?></button>
        <p id="checkout-quote-status" role="status" data-retry-message="<?= htmlspecialchars(lang('checkout_quote_retry')) ?>"></p>
      </div>
    </div>
    <div class="item_payment item_payment_safety">
      <img src="<?= htmlspecialchars(Setting::getLogoUrl(), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(Setting::getStoreName(), ENT_QUOTES, 'UTF-8') ?>" />
      <p><?= htmlspecialchars(lang('secure_payment_msg'), ENT_QUOTES, 'UTF-8') ?></p>
      <img src="/images/payment/payment_5.png" alt="Safety" />
    </div>
  </div>

  <?php if (!$guestCheckout):
  $addressFields = [
      [
          ['full_name', 'input_user', 'customer_name_ph', 'name', true],
          ['phone', 'input_tel', 'phone_number_ph', 'tel', true],
      ],
      [
          ['address_line1', 'input_address_street', 'street_ph', 'street-address', true],
          ['address_line2', 'input_address_unit', 'unit_ph', 'address-line2', false],
          ['city', 'input_address_city', 'city_ph', 'address-level2', true],
          ['governorate', 'input_address_boycott', 'governorate_ph', 'address-level1', true],
          ['zip_code', 'input_address_postal', 'zip_code_ph', 'postal-code', false],
      ],
  ];
  foreach (['add', 'edit'] as $mode):
      $editing = $mode === 'edit';
      $modalId = 'modal-' . $mode . '-address';
  ?>
  <div class="container_modal checkout-address-modal<?= $editing ? ' modal_change' : '' ?>" id="<?= $modalId ?>" role="dialog" aria-modal="true" aria-labelledby="<?= $modalId ?>-title">
    <div class="modal_header">
      <h4 class="modal_title" id="<?= $modalId ?>-title"><?= htmlspecialchars(lang($editing ? 'edit_shipping_address' : 'add_shipping_address')) ?></h4>
    </div>
    <div class="modal_body">
      <div class="form_section">
        <div class="form_body">
          <?php foreach ($addressFields as $index => $fields): ?>
            <h5 class="checkout-address-heading"><?= htmlspecialchars(lang($index === 0 ? 'personal_details' : 'address_details')) ?></h5>
            <div class="checkout-address-fields">
              <?php foreach ($fields as [$name, $class, $label, $autocomplete, $required]): ?>
                <?php $id = $mode . '-' . $name; ?>
                <div class="checkout-address-field">
                  <label for="<?= $id ?>"><?= htmlspecialchars(lang($label)) ?></label>
                  <input id="<?= $id ?>" name="<?= $name ?>" type="<?= $name === 'phone' ? 'tel' : 'text' ?>"
                    <?= $name === 'phone' ? 'inputmode="tel" dir="ltr"' : '' ?>
                    autocomplete="section-<?= $mode ?> shipping <?= $autocomplete ?>"<?= $required ? ' required' : '' ?>
                    class="form_input <?= $class . ($editing ? '_change' : '') ?>" />
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
          <div class="checkout-address-actions">
            <?php if ($editing): ?>
              <button type="button" class="change_modal_btn done_change_btn" id="btn-update-address"><?= lang('confirm_btn') ?></button>
              <button type="button" class="change_modal_btn close_change_btn" id="btn-cancel-edit"><?= lang('cancel_btn') ?></button>
            <?php else: ?>
              <button type="button" class="send_btn" id="btn-save-address"><?= lang('add_shipping_address') ?></button>
              <button type="button" class="close_modal" aria-label="<?= htmlspecialchars(lang('cancel_btn')) ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; endif; ?>

  <div class="container_modal popup" id="modal-error">
    <div class="popup_content" style="display: flex; flex-direction: column; align-items: center; text-align: center; padding: 20px 10px;">
        <i class="fa-solid fa-box-open popup_icon" style="font-size:60px; color:#f59e0b; margin-bottom: 15px;"></i>
        <p class="popup_p" id="checkout-error-text" style="font-size:16px; font-weight:600; line-height:1.6; color:#334155; margin:0 0 20px 0;"></p>
    </div>
    <button class="popup_btn" id="btn-close-checkout-error" style="background:#f59e0b; width:100%; border-radius:30px; font-size: 16px; padding: 10px; color: white; border: none; cursor: pointer;"><?= lang('ok_btn') ?? 'حسناً' ?></button>
  </div>
</div>

<div class="layer"></div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const reviewContainer = document.getElementById('review-products-container');
        const shipping = document.getElementById('display-shipping-cost');
        const totals = document.querySelectorAll('.final-total-price');
        const subtotals = document.querySelectorAll('.cart-total-price');
        const discountRow = document.getElementById('discount-row');
        const discountTitle = document.getElementById('discount-title');
        const discountDisplay = document.getElementById('display-discount-amount');
        const defaultDiscountTitle = discountTitle.textContent;
        const storeLogo = <?= json_encode(Setting::getLogoUrl(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

        const freeShipping = document.getElementById('checkout-free-shipping');
        function renderSummary(quote) {
            const currency = quote?.currency ?? storeCurrency;
            const money = amount => amount == null ? '—' : window.formatMoneyNumber(amount) + ' ' + currency;
            shipping.textContent = quote?.shipping === '0.00' ? cartLabels.free_text : money(quote?.shipping);
            if (freeShipping) freeShipping.hidden = !quote?.free_shipping_applied;
            subtotals.forEach(element => { element.textContent = money(quote?.subtotal); });
            totals.forEach(element => { element.textContent = money(quote?.total); });
            discountRow.style.display = Number(quote?.discount) > 0 ? 'flex' : 'none';
            discountTitle.textContent = quote?.coupon ? defaultDiscountTitle + ' (' + quote.coupon.code + ')' : defaultDiscountTitle;
            discountDisplay.textContent = '- ' + money(quote?.discount);
            document.getElementById('paymob-settlement-hint').hidden = cartPaymentMethod() === 'cod';

            reviewContainer.replaceChildren();
            for (const item of quote?.items ?? []) {
                reviewContainer.insertAdjacentHTML('beforeend', `
                    <div class="checkout-item" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:15px;border-bottom:1px solid #f1f5f9;">
                        <a style="display:flex;align-items:center;gap:15px;text-decoration:none;">
                            <img alt="" width="65" height="65" style="object-fit:contain;border-radius:8px;border:1px solid #e2e8f0;padding:5px;">
                            <div>
                                <p class="checkout-item-title" style="font-weight:bold;color:#0f172a;"></p>
                                <p style="font-size:14px;color:#64748b;"><?= htmlspecialchars(lang('quantity_text')) ?><span class="checkout-item-quantity"></span></p>
                            </div>
                        </a>
                        <strong class="checkout-item-total" style="color:#f97316;"></strong>
                    </div>
                `);
                const row = reviewContainer.lastElementChild;
                row.querySelector('a').href = '/product?id=' + item.id;
                row.querySelector('img').src = safeProductImageUrl(item.src, storeLogo);
                row.querySelector('.checkout-item-title').textContent = document.documentElement.lang === 'en' && item.title_en
                    ? item.title_en : item.title;
                row.querySelector('.checkout-item-quantity').textContent = item.quantity;
                row.querySelector('.checkout-item-total').textContent = money(item.line_total);
            }
        }

        window.addEventListener('cartTotalsUpdated', event => renderSummary(event.detail));
        renderSummary(currentCartQuote);
        document.querySelectorAll('input[name="payment_method"]').forEach(radio => {
            radio.addEventListener('change', () => {
                document.querySelectorAll('.payment-methods-container label').forEach(label => {
                    const checked = label.querySelector('input').checked;
                    label.style.borderColor = checked ? 'var(--main-color)' : '#e2e8f0';
                    label.style.background = checked ? '#f8fafc' : '#fff';
                });
                updateTotalPrice();
            });
        });
    });
</script>
