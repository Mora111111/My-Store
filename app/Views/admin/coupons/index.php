<div class="card">
  <div style="display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center;">
    <h2 style="margin-bottom:0;"><i class="fa-solid fa-tags"></i> <?= lang('manage_coupons') ?></h2>
    <button onclick="document.getElementById('addCouponModal').style.display='flex';" class="btn-submit" style="text-decoration:none; border:none; cursor:pointer;"><i class="fa-solid fa-plus"></i> <?= lang('add_new_code') ?></button>
  </div>
</div>

<?php
$couponTimezone = date_default_timezone_get();
$couponNow = time();
$couponColumns = array_map('lang', [
    'code' => 'coupon_code',
    'discount' => 'discount_value',
    'target' => 'coupon_target',
    'mode' => 'coupon_offer_mode',
    'usage' => 'coupon_expiry_usage',
    'status' => 'coupon_status',
    'actions' => 'col_actions',
]);
$couponStatuses = ['active' => 'status_active', 'disabled' => 'status_disabled', 'expired' => 'coupon_expired', 'exhausted' => 'coupon_exhausted'];
?>
<div class="card">
  <div class="table-responsive" tabindex="0">
    <table class="coupon-table">
      <thead>
      <tr>
        <?php foreach ($couponColumns as $columnLabel): ?>
          <th scope="col"><?= htmlspecialchars($columnLabel, ENT_QUOTES, 'UTF-8') ?></th>
        <?php endforeach; ?>
      </tr>
      </thead>
      <tbody>
      <?php if (!empty($coupons)): ?>
        <?php foreach ($coupons as $row): ?>
        <?php $state = Coupon::runtimeState($row, $couponNow); ?>
        <tr>
          <td><bdi dir="ltr" class="coupon-table-code"><?= htmlspecialchars($row['code'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
          <td style="font-weight:600;"><?= Money::formatNumber($row['discount_value']) ?><?= $row['discount_type'] === 'percentage' ? '%' : ' ' . htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></td>
          <td>
            <?php if($row['target_type'] === 'all'): ?>
              <span class="badge badge-success"><i class="fa-solid fa-store"></i> <?= lang('entire_store') ?></span>
            <?php else: ?>
              <span class="badge"><i class="fa-solid fa-box-open"></i> <?= lang('specific_product') ?></span>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge"><?= lang((int)$row['show_strikethrough'] === 1 ? 'coupon_mode_automatic_badge' : 'coupon_mode_manual_badge') ?></span>
          </td>
          <td>
            <div class="coupon-usage">
              <?php if ($row['expires_at'] === null): ?>
                <span><?= lang('coupon_no_expiry') ?></span>
              <?php else: ?>
                <time dir="ltr" datetime="<?= date(DATE_ATOM, (int)$row['expires_at']) ?>"><?= date('Y-m-d H:i', (int)$row['expires_at']) ?></time>
                <small dir="ltr"><?= htmlspecialchars($couponTimezone, ENT_QUOTES, 'UTF-8') ?></small>
              <?php endif; ?>
              <bdi dir="ltr"><?= (int)$row['used_count'] ?> / <?= $row['max_uses'] === null ? '∞' : (int)$row['max_uses'] ?></bdi>
            </div>
          </td>
          <td>
            <?php if ($state === 'active' || $state === 'disabled'): ?>
              <form method="POST" action="/admin/coupons/toggle" style="margin:0;">
                  <?= CSRF::getField() ?>
                  <input type="hidden" name="id" value="<?= $row['id'] ?>">
                  <input type="hidden" name="current_status" value="<?= $row['status'] ?>">
                  <button type="submit" style="background:none; border:none; cursor:pointer; font-family:inherit;">
                      <span class="coupon-state coupon-state-<?= $state ?>"><i class="fa-solid fa-toggle-<?= $state === 'active' ? 'on' : 'off' ?>" aria-hidden="true"></i> <?= lang($couponStatuses[$state]) ?></span>
                  </button>
              </form>
            <?php else: ?>
              <span class="coupon-state coupon-state-<?= $state ?>"><?= lang($couponStatuses[$state]) ?></span>
            <?php endif; ?>
          </td>
          <td>
            <form method="POST" action="/admin/coupons/delete" style="display:inline-block;" onsubmit="return confirm('<?= lang('confirm_delete_coupon') ?>');">
              <?= CSRF::getField() ?>
              <input type="hidden" name="id" value="<?= $row['id'] ?>">
              <button type="submit" class="action-btn btn-delete" style="cursor:pointer;"><i class="fa-solid fa-trash"></i> <?= lang('btn_delete') ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
            <td colspan="7" style="text-align:center; padding:60px 20px; color:var(--admin-text-muted);">
                <div style="background: var(--admin-surface-subtle); display: inline-flex; justify-content: center; align-items: center; width: 100px; height: 100px; border-radius: 50%; margin-bottom: 20px; border: 1px dashed var(--admin-border-strong);">
                   <i class="fa-solid fa-tags" style="font-size:40px; color:var(--admin-border-strong);"></i>
                </div>
                <br><span style="font-size: 18px; font-weight: 700; color: var(--admin-text-muted);"><?= lang('no_coupons_yet') ?></span>
                <p style="margin-top: 8px; font-size: 14px;"><?= lang('add_coupons_desc') ?></p>
            </td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-overlay" id="addCouponModal" role="dialog" aria-modal="true" aria-labelledby="addCouponTitle">
  <div class="modal-content">
    <h2 id="addCouponTitle" style="margin-bottom:16px;"><i class="fa-solid fa-tag" style="color:var(--admin-primary-ink); margin-inline-end:8px;"></i><?= lang('add_coupon_title') ?></h2>
    <form class="coupon-form" action="/admin/coupons/store" method="POST">
      <?= CSRF::getField() ?>
      <div class="coupon-fields">
        <div class="form-group">
          <label><?= lang('coupon_code_label') ?></label>
          <input type="text" name="code" required placeholder="<?= lang('enter_english_code') ?>" style="text-transform: uppercase;">
        </div>

        <div class="coupon-field-row">
          <div class="form-group">
            <label><?= lang('discount_type_label') ?></label>
            <select name="discount_type" required>
              <option value="percentage"><?= lang('percentage_type') ?></option>
              <option value="fixed"><?= lang('fixed_amount_type') ?> (<?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?>)</option>
            </select>
          </div>
          <div class="form-group">
            <label><?= lang('discount_value_label') ?></label>
            <input type="number" name="discount_value" step="0.01" min="0.01" required placeholder="<?= lang('value_example') ?>">
          </div>
        </div>

        <div class="form-group">
          <label><?= lang('target_type_label') ?></label>
          <select name="target_type" id="targetTypeSelect" required onchange="toggleProductSelect()">
            <option value="all"><?= lang('all_products_target') ?></option>
            <option value="specific_product"><?= lang('specific_product_target') ?></option>
          </select>
        </div>

        <fieldset class="coupon-expiry" data-timezone="<?= htmlspecialchars($couponTimezone, ENT_QUOTES, 'UTF-8') ?>">
          <legend><?= lang('coupon_expiry_local') ?> <bdi dir="ltr"><?= htmlspecialchars($couponTimezone, ENT_QUOTES, 'UTF-8') ?></bdi></legend>
          <div class="coupon-presets">
            <?php foreach (['24' => 'coupon_preset_24h', '72' => 'coupon_preset_3d', '168' => 'coupon_preset_7d', '720' => 'coupon_preset_30d', '' => 'coupon_no_expiry'] as $hours => $label): ?>
              <button type="button" data-hours="<?= $hours ?>" aria-pressed="<?= $hours === '' ? 'true' : 'false' ?>"><?= lang($label) ?></button>
            <?php endforeach; ?>
          </div>
          <div class="coupon-field-row">
            <div class="form-group">
              <label for="coupon-expires-date"><?= lang('coupon_expiry_date') ?></label>
              <input id="coupon-expires-date" type="date" name="expires_date" dir="ltr">
            </div>
            <div class="form-group">
              <label for="coupon-expires-time"><?= lang('coupon_expiry_time') ?></label>
              <input id="coupon-expires-time" type="time" name="expires_time" dir="ltr">
            </div>
          </div>
        </fieldset>
        <div class="form-group">
          <label for="coupon-max-uses"><?= htmlspecialchars(lang('coupon_max_uses'), ENT_QUOTES, 'UTF-8') ?></label>
          <input id="coupon-max-uses" type="number" name="max_uses" min="1" max="1000000">
        </div>

        <div class="form-group" id="productSelectWrapper" style="display:none;">
          <label><?= lang('choose_target_product') ?></label>
          <input type="hidden" name="target_product_id" id="hidden_target_product_id">
          <input type="text" id="product_search_input" placeholder="<?= lang('search_product_placeholder') ?>" autocomplete="off" style="width:100%;">
          <div id="product_dropdown_list" hidden>
            <?php if(!empty($products)): foreach($products as $p): ?>
              <div class="product-option" data-id="<?= $p['id'] ?>" data-title="<?= htmlspecialchars(langField($p, 'title')) ?>" style="padding:10px 15px; cursor:pointer; border-bottom:1px solid var(--admin-surface-hover); display:flex; align-items:center; gap:12px; transition:0.2s;">
                <img src="<?= htmlspecialchars(Product::getImageUrl($p['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" style="width:40px; height:40px; border-radius:8px; object-fit:contain; border:1px solid var(--admin-surface-hover);">
                <div style="flex:1; min-width:0; overflow-wrap:anywhere; display:flex; flex-direction:column;">
                  <span style="font-weight:700; font-size:14px; color:var(--admin-text);"><?= htmlspecialchars(langField($p, 'title')) ?></span>
                  <span style="color:var(--admin-danger); font-weight:bold; font-size:13px; direction:ltr; text-align:left;"><?= Money::formatNumber($p['price']) ?> <?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </div>

        <fieldset class="coupon-modes form-group">
          <legend><?= lang('coupon_mode_heading') ?></legend>
          <?php foreach (['manual', 'automatic'] as $modeValue => $mode): ?>
            <label class="coupon-mode-card">
              <input type="radio" name="show_strikethrough" value="<?= $modeValue ?>" <?= $modeValue === 0 ? 'checked' : '' ?> required>
              <span>
                <strong><?= lang('coupon_mode_' . $mode . '_title') ?></strong>
                <small><?= lang('coupon_mode_' . $mode . '_help') ?></small>
              </span>
            </label>
          <?php endforeach; ?>
        </fieldset>
      </div>

      <div class="coupon-actions">
        <button type="submit" class="btn-submit" style="flex:2;"><?= lang('save_code_btn') ?></button>
        <button type="button" class="btn-cancel" style="flex:1;" onclick="document.getElementById('addCouponModal').style.display='none';"><?= lang('cancel_btn') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
const searchInput = document.getElementById('product_search_input');
const dropdownList = document.getElementById('product_dropdown_list');
const hiddenInput = document.getElementById('hidden_target_product_id');
const productWrapper = document.getElementById('productSelectWrapper');
const options = document.querySelectorAll('.product-option');
const expiry = document.querySelector('.coupon-expiry');
const expiryDate = document.getElementById('coupon-expires-date');
const expiryTime = document.getElementById('coupon-expires-time');
const presets = expiry.querySelectorAll('[data-hours]');
const expiryFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: expiry.dataset.timezone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

function updateExpiryState(selected) {
    expiryDate.required = expiryTime.value !== '';
    presets.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.hours === selected)));
}

presets.forEach(button => button.addEventListener('click', () => {
    const hours = button.dataset.hours;
    if (hours === '') {
        expiryDate.value = '';
        expiryTime.value = '';
    } else {
        const target = new Date(Date.now() + Number(hours) * 3600000);
        const parts = Object.fromEntries(expiryFormatter.formatToParts(target).map(part => [part.type, part.value]));
        expiryDate.value = parts.year + '-' + parts.month + '-' + parts.day;
        expiryTime.value = parts.hour + ':' + parts.minute;
    }
    updateExpiryState(hours);
}));

[expiryDate, expiryTime].forEach(input => input.addEventListener('input', () => {
    updateExpiryState(expiryDate.value === '' && expiryTime.value === '' ? '' : null);
}));

function setProductDropdownOpen(open) {
    const wasHidden = dropdownList.hidden;
    dropdownList.hidden = !open;
    if (open && wasHidden) {
        dropdownList.scrollIntoView({ block: 'nearest' });
    }
}

searchInput.addEventListener('focus', () => {
    setProductDropdownOpen(true);
    searchInput.style.borderColor = 'var(--admin-primary-ink)';
    searchInput.style.background = 'var(--admin-surface)';
});

document.addEventListener('click', (e) => {
    if (!productWrapper.contains(e.target)) {
        setProductDropdownOpen(false);
        searchInput.style.borderColor = 'var(--admin-border)';
        searchInput.style.background = 'var(--admin-surface-subtle)';
    }
});

searchInput.addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    let hasVisible = false;
    options.forEach(option => {
        const title = option.getAttribute('data-title').toLowerCase();
        if (title.includes(filter)) {
            option.style.display = 'flex';
            hasVisible = true;
        } else {
            option.style.display = 'none';
        }
    });
    setProductDropdownOpen(hasVisible);
});

options.forEach(option => {
    option.addEventListener('click', function() {
        const id = this.getAttribute('data-id');
        const title = this.getAttribute('data-title');
        
        hiddenInput.value = id;
        searchInput.value = title; 
        setProductDropdownOpen(false);
    });
    
    option.addEventListener('mouseover', () => option.style.backgroundColor = 'var(--admin-surface-subtle)');
    option.addEventListener('mouseout', () => option.style.backgroundColor = 'transparent');
});

function toggleProductSelect() {
    const type = document.getElementById('targetTypeSelect').value;
    if (type === 'specific_product') {
        productWrapper.style.display = 'block';
        hiddenInput.required = true;
        searchInput.required = true;
    } else {
        setProductDropdownOpen(false);
        productWrapper.style.display = 'none';
        hiddenInput.required = false;
        searchInput.required = false;
        hiddenInput.value = '';
        searchInput.value = '';
    }
}
</script>
