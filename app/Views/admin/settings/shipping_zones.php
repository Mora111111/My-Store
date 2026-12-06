<section id="shipping-zones" class="card" aria-labelledby="shipping-zones-title" style="<?= $settingsCardStyle ?>">
  <div class="plan-settings-heading">
    <h2 id="shipping-zones-title"><i class="fa-solid fa-truck" aria-hidden="true"></i> <?= $adminEscape(lang('plan_feature_shipping_zones')) ?></h2>
    <?php $renderPlanLock('shipping_zones'); ?>
  </div>
  <?php $renderSettingsNotice('shipping-zones'); ?>
  <form method="post" action="/admin/settings/shipping-zones/add">
    <?= CSRF::getField() ?>
    <fieldset class="plan-settings-fields"<?= Plan::hasFeature('shipping_zones') ? '' : ' disabled' ?>>
      <div class="branch-fields">
        <?php foreach (['ar', 'en'] as $locale): ?>
          <label>
            <span><?= $adminEscape(lang('branch_name_' . $locale)) ?></span>
            <input name="name_<?= $locale ?>" dir="<?= Setting::HERO_LOCALES[$locale] ?>" maxlength="120" required>
          </label>
        <?php endforeach; ?>
        <label>
          <span><?= $adminEscape(lang('lbl_shipping_cost')) ?></span>
          <input type="number" name="shipping_cost" step="0.01" min="0" max="99999999.99" required>
        </label>
        <label>
          <span><?= $adminEscape(lang('shipping_threshold')) ?></span>
          <input type="number" name="free_shipping_threshold" step="0.01" min="0" max="9999999999.99">
        </label>
      </div>
      <button class="btn-submit" type="submit"><?= $adminEscape(lang('shipping_zone_add')) ?></button>
    </fieldset>
  </form>
  <?php if ($shippingZones): ?>
    <ul class="shipping-zone-list">
      <?php foreach ($shippingZones as $zone): ?>
        <li>
          <div>
            <strong><bdi><?= $adminEscape(ShippingZone::label($zone)) ?></bdi></strong>
            <div class="shipping-zone-prices">
              <span><?= $adminEscape(lang('lbl_shipping_cost')) ?> <bdi><?= Money::formatNumber($zone['shipping_cost']) ?></bdi></span>
              <?php if ($zone['free_shipping_threshold'] !== null): ?>
                <span><?= $adminEscape(lang('shipping_threshold')) ?> <bdi><?= Money::formatNumber($zone['free_shipping_threshold']) ?></bdi></span>
              <?php endif; ?>
            </div>
          </div>
          <div class="branch-actions">
            <span class="badge"><?= $adminEscape(lang($zone['is_active'] ? 'branch_active' : 'branch_inactive')) ?></span>
            <?php $zoneFields = ['zone_id' => (string)$zone['id']]; ?>
            <?= CSRF::action('/admin/settings/shipping-zones/toggle', $adminEscape(lang($zone['is_active'] ? 'branch_deactivate' : 'branch_activate')), 'btn-update', $zoneFields) ?>
            <?= CSRF::action('/admin/settings/shipping-zones/delete', $adminEscape(lang('btn_delete')), 'btn-delete', $zoneFields) ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
