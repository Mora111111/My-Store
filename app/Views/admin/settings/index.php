<?php
$localeGridStyle = 'display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap:16px;';
$localeFieldsetStyle = 'min-width:0; border:1px solid var(--admin-border); border-radius:12px; padding:12px;';
$localeLegendStyle = 'padding-inline:6px; color:var(--admin-text-secondary); font-weight:700;';
$settingsCardStyle = 'max-width:800px; margin:24px auto 0;';
$renderSettingsNotice = static function (string $section) use ($toast_section, $toast_msg, $toast_type): void {
    if ($toast_section === $section && $toast_msg !== '') {
        ?>
        <p role="status" class="badge <?= $toast_type === 'success' ? 'badge-success' : 'badge-warning' ?>" style="margin-bottom:16px;"><?= htmlspecialchars($toast_msg) ?></p>
        <?php
    }
};
$renderPlanLock = static function (string $feature) use ($adminEscape, $fullAdmin): void {
    if (!Plan::hasFeature($feature)) {
        ?>
        <?php $tierLabel = lang('plan_tier_' . Plan::requiredTier($feature)); ?>
        <?php if ($fullAdmin): ?>
          <a class="plan-lock-badge plan-tier-badge plan-settings-link" aria-label="<?= $adminEscape(lang('plan_upgrade_unlock') . ' · ' . $tierLabel) ?>" href="<?= $adminEscape(Plan::upgradePath($feature)) ?>">
            <i class="fa-solid fa-lock" aria-hidden="true"></i><?= $adminEscape($tierLabel) ?>
          </a>
        <?php else: ?>
          <span class="plan-lock-badge plan-tier-badge"><i class="fa-solid fa-lock" role="img" aria-label="<?= $adminEscape(lang('plan_locked')) ?>"></i><?= $adminEscape($tierLabel) ?></span>
        <?php endif; ?>
        <?php
    }
};
$renderFeatureToggle = static function (string $feature, string $label, ?string $field = null, ?string $form = null) use ($site_settings, $adminEscape): void {
    $field ??= $feature . '_enabled';
    $association = $form === null ? '' : ' form="' . $adminEscape($form) . '"';
    ?>
    <div class="form_row">
      <input type="hidden" name="<?= $field ?>" value="0"<?= $association ?>>
      <label for="<?= $field ?>" style="display:flex; align-items:center; gap:10px;">
        <input id="<?= $field ?>" name="<?= $field ?>" type="checkbox" value="1" style="width:auto;" <?= (int)($site_settings[$field] ?? 1) === 1 ? 'checked' : '' ?><?= $association ?>>
        <?= lang($label) ?>
      </label>
    </div>
    <?php
};
?>
<div id="site-settings">
  <form id="store-settings-form" action="/admin/settings/update" method="POST" enctype="multipart/form-data">
    <section class="card" style="max-width:800px; margin:auto;">
    <h2 style="text-align:center;"><i class="fa-solid fa-gear" style="color:var(--admin-primary-ink);"></i> <?= lang('title_site_settings') ?></h2>
    <?php $renderSettingsNotice('site-settings'); ?>

    <?php $branding = Setting::getBranding(); ?>
      <?= CSRF::getField() ?>
      <h3 style="color:var(--admin-text); margin-bottom:15px;"><i class="fa-solid fa-store" style="color:var(--admin-primary-ink);"></i> <?= lang('store_branding_title') ?></h3>
      <p style="color:var(--admin-text-muted); margin-bottom:15px;"><?= lang('store_identity_all_plans') ?></p>

      <?php foreach (['store_name_ar' => 150, 'store_name_en' => 150, 'currency_ar' => 20, 'currency_en' => 20] as $field => $maxLength): ?>
        <div class="form_row">
          <label for="<?= $field ?>"><?= lang($field) ?></label>
          <input type="text" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $maxLength ?>" dir="auto" value="<?= htmlspecialchars($site_settings[$field] ?? $branding[$field], ENT_QUOTES, 'UTF-8') ?>">
        </div>
      <?php endforeach; ?>
      <?php $imageTypes = '.png,.jpg,.jpeg,.webp,.gif'; ?>
      <?php foreach (['store_logo_file' => Setting::getLogoUrl(), 'store_favicon_file' => Setting::getFaviconUrl()] as $field => $previewUrl): ?>
        <div class="form_row">
          <label for="<?= $field ?>"><?= lang($field) ?></label>
          <div style="display:flex; align-items:center; gap:12px;">
            <img src="<?= htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" width="48" height="48" style="object-fit:contain; border:1px solid var(--admin-border); border-radius:8px; background:var(--admin-surface);">
            <input type="file" id="<?= $field ?>" name="<?= $field ?>" accept="<?= $imageTypes . ($field === 'store_favicon_file' ? ',.ico' : '') ?>" style="min-width:0;">
          </div>
        </div>
      <?php endforeach; ?>
      <div class="form_row">
        <label><?= lang('lbl_phone1') ?></label>
        <input type="text" name="phone1" value="<?php echo htmlspecialchars($site_settings['phone1'] ?? ''); ?>">
      </div>
      <div class="form_row">
        <label><?= lang('lbl_phone2') ?></label>
        <input type="text" name="phone2" value="<?php echo htmlspecialchars($site_settings['phone2'] ?? ''); ?>">
      </div>
      <div class="form_row">
        <label><?= lang('lbl_contact_email') ?></label>
        <input type="email" name="email" value="<?php echo htmlspecialchars($site_settings['email'] ?? ''); ?>">
      </div>
      <div class="form_row">
        <label><?= lang('lbl_store_address') ?></label>
        <input type="text" name="address" value="<?php echo htmlspecialchars($site_settings['address'] ?? ''); ?>">
      </div>
      <div class="form_row">
        <label><?= lang('lbl_timezone') ?></label>
        <select name="timezone" class="form_input">
            <option value="Africa/Cairo" <?php echo ($site_settings['timezone'] ?? '') == 'Africa/Cairo' ? 'selected' : ''; ?>><?= lang('tz_egypt') ?></option>
            <option value="Asia/Riyadh" <?php echo ($site_settings['timezone'] ?? '') == 'Asia/Riyadh' ? 'selected' : ''; ?>><?= lang('tz_ksa') ?></option>
            <option value="Asia/Dubai" <?php echo ($site_settings['timezone'] ?? '') == 'Asia/Dubai' ? 'selected' : ''; ?>><?= lang('tz_uae') ?></option>
            <option value="UTC" <?php echo ($site_settings['timezone'] ?? '') == 'UTC' ? 'selected' : ''; ?>><?= lang('tz_utc') ?></option>
        </select>
      </div>
      <h3 id="checkout-shipping-settings" style="color:var(--admin-text); margin-bottom: 15px;"><i class="fa-solid fa-truck-fast" style="color:var(--admin-primary-ink);"></i> <?= lang('title_shipping_settings') ?></h3>
      <div class="form_row">
        <label><?= lang('lbl_shipping_cost') ?></label>
        <input type="number" name="shipping_cost" step="0.01" min="0" value="<?php echo Money::formatNumber($site_settings['shipping_cost'] ?? 0); ?>">
      </div>
      <h3 style="color:var(--admin-text); margin-bottom: 15px;"><i class="fa-solid fa-link" style="color:var(--admin-primary-ink);"></i> <?= lang('title_social_links') ?></h3>
      <div class="form_row">
        <label><?= lang('lbl_facebook_link') ?></label>
        <input type="url" name="facebook_link" value="<?php echo htmlspecialchars($site_settings['facebook_link'] ?? ''); ?>" placeholder="https://facebook.com/...">
      </div>

      <h3 style="color:var(--admin-text); margin-bottom: 15px;"><i class="fa-solid fa-power-off" style="color:var(--admin-danger);"></i> <?= lang('title_store_status') ?></h3>
      <div class="form_row" style="display: flex; align-items: center; gap: 10px; background: var(--admin-danger-soft); padding: 15px; border-radius: 12px; border: 1px solid var(--admin-danger-border);">
        <input type="checkbox" name="maintenance_mode" id="maintenance_mode" value="1" <?php echo (!empty($site_settings['maintenance_mode'])) ? 'checked' : ''; ?> style="width: 20px; height: 20px; cursor: pointer;">
        <label for="maintenance_mode" style="margin: 0; color: var(--admin-danger); cursor: pointer; font-weight: bold;"><?= lang('lbl_maintenance_mode') ?></label>
      </div>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><?= lang('plan_feature_custom_branding') ?></h3>
        <?php $renderPlanLock('custom_branding'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('custom_branding') ? '' : ' disabled' ?>>
      <div class="form_row">
        <label for="primary_color"><?= lang('primary_color') ?></label>
        <div style="display:flex; align-items:center; gap:12px;">
          <input type="color" id="primary_color_picker" aria-label="<?= lang('primary_color_picker') ?>" value="<?= htmlspecialchars($branding['primary_color'], ENT_QUOTES, 'UTF-8') ?>" style="width:50px; height:40px; padding:4px;">
          <input type="text" id="primary_color" name="primary_color" pattern="#[0-9a-fA-F]{6}" maxlength="7" required dir="ltr" value="<?= htmlspecialchars($branding['primary_color'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
      </div>

      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-images" aria-hidden="true"></i> <?= lang('title_slider_settings') ?></h3>
        <?php $renderPlanLock('custom_branding'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('custom_branding') ? '' : ' disabled' ?>>
      <div class="form_row">
        <label><?= lang('lbl_slider_mode') ?></label>
        <select name="slider_mode" class="form_input">
            <option value="featured" <?php echo ($site_settings['slider_mode'] ?? 'featured') == 'featured' ? 'selected' : ''; ?>><?= lang('slider_mode_featured') ?></option>
            <option value="latest" <?php echo ($site_settings['slider_mode'] ?? 'featured') == 'latest' ? 'selected' : ''; ?>><?= lang('slider_mode_latest') ?></option>
            <option value="discounted" <?php echo ($site_settings['slider_mode'] ?? 'featured') == 'discounted' ? 'selected' : ''; ?>><?= lang('slider_mode_discounted') ?></option>
            <option value="all" <?php echo ($site_settings['slider_mode'] ?? 'featured') == 'all' ? 'selected' : ''; ?>><?= lang('slider_mode_all') ?></option>
        </select>
      </div>
      </fieldset>
    </section>
      <?php
      $heroDefaults = [];
      foreach (array_keys(Setting::HERO_LOCALES) as $locale) {
          $heroDefaults[$locale] = require APP_DIR . '/Language/' . $locale . '.php';
      }
      $contentFields = Setting::HERO_FIELDS;
      foreach (Setting::PROMO_TEXT_FIELDS as $slot => $length) {
          $contentFields['promo'][$slot] = ['promo_banner_default_' . $slot, $length, false];
      }
      $pageFields = Setting::pageFields();
      $contentFields += $pageFields;
      ?>
      <?php foreach ($contentFields as $page => $fields): ?>
        <?php $feature = $page === 'promo' ? 'promo_banner' : (isset($pageFields[$page]) ? $page : 'custom_branding'); ?>
        <section aria-labelledby="hero-<?= $page ?>-heading" class="card" style="<?= $settingsCardStyle ?>">
          <div class="plan-settings-heading">
            <h3 id="hero-<?= $page ?>-heading"><?= lang('hero_text_section_' . $page) ?></h3>
            <?php $renderPlanLock($feature); ?>
          </div>
          <?php if ($page === array_key_first($contentFields)): ?>
            <p id="hero-text-defaults" style="margin-bottom:16px; color:var(--admin-text-muted);"><?= lang('hero_text_default_hint') ?></p>
          <?php endif; ?>
          <fieldset class="plan-settings-fields"<?= Plan::hasFeature($feature) ? '' : ' disabled' ?>>
          <?php if (isset($pageFields[$page])): ?>
            <?php $renderFeatureToggle($page, $page . '_enabled'); ?>
          <?php elseif ($page === 'promo'): ?>
            <?php $renderFeatureToggle('promo_banner', 'promo_banner_enabled'); ?>
            <div class="form_row">
              <label for="promo_banner_category"><?= lang('promo_banner_category') ?></label>
              <select id="promo_banner_category" name="promo_banner_category">
                <option value=""><?= lang('all_products_target') ?></option>
                <?php foreach ((new Category(false))->getActive() as $category): ?>
                  <option value="<?= htmlspecialchars($category['slug'], ENT_QUOTES, 'UTF-8') ?>" <?= $category['slug'] === ($site_settings['promo_banner_category'] ?? '') ? 'selected' : '' ?>><?= htmlspecialchars(Category::getLocalizedName($category), ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <?php if ($page === 'about_partners'): ?>
            <details>
              <summary style="cursor:pointer; margin-bottom:12px;"><?= lang('about_partner_edit') ?></summary>
          <?php endif; ?>
          <div style="<?= $localeGridStyle ?>">
            <?php foreach (Setting::HERO_LOCALES as $locale => $direction): ?>
              <fieldset style="<?= $localeFieldsetStyle ?>">
                <legend style="<?= $localeLegendStyle ?>"><?= lang('hero_text_locale_' . $locale) ?></legend>
                <?php foreach ($fields as $slot => [$fallback, $maxLength, $multiline]): ?>
                  <?php
                  $column = match (true) {
                      $page === 'promo' => Setting::promoTextColumn($slot, $locale),
                      isset($pageFields[$page]) => "{$page}_{$slot}_{$locale}",
                      default => Setting::heroColumn($page, $slot, $locale),
                  };
                  $value = htmlspecialchars($site_settings[$column] ?? '', ENT_QUOTES, 'UTF-8');
                  $default = $fallback === null ? '' : $heroDefaults[$locale][$fallback];
                  $placeholder = htmlspecialchars(str_replace(':store', $branding['store_name_' . $locale], $default), ENT_QUOTES, 'UTF-8');
                  if ($page === 'about_partners' && $slot !== 'title') {
                      [$number, $partnerField] = explode('_', $slot, 2);
                      $label = sprintf(lang('about_partner_entry_field'), (int)$number, lang('about_partner_field_' . $partnerField));
                  } else {
                      $label = lang(($page === 'promo' ? 'promo_banner_field_' : 'hero_text_field_') . $slot);
                  }
                  ?>
                  <div class="form_row">
                    <label for="<?= $column ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></label>
                    <?php if ($multiline): ?>
                      <textarea id="<?= $column ?>" name="<?= $column ?>" lang="<?= $locale ?>" dir="<?= $direction ?>" rows="3" maxlength="<?= $maxLength ?>" placeholder="<?= $placeholder ?>" aria-describedby="hero-text-defaults"><?= $value ?></textarea>
                    <?php else: ?>
                      <input type="text" id="<?= $column ?>" name="<?= $column ?>" lang="<?= $locale ?>" dir="<?= $direction ?>" maxlength="<?= $maxLength ?>" placeholder="<?= $placeholder ?>" value="<?= $value ?>" aria-describedby="hero-text-defaults">
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </fieldset>
            <?php endforeach; ?>
          </div>
          <?php if ($page === 'about_partners'): ?>
            </details>
          <?php endif; ?>
          </fieldset>
        </section>
      <?php endforeach; ?>
    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><label for="settings-about-text"><?= lang('lbl_about_text') ?></label></h3>
        <?php $renderPlanLock('about'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('about') ? '' : ' disabled' ?>>
        <div class="form_row">
          <textarea id="settings-about-text" name="about_text" rows="4"><?= htmlspecialchars($site_settings['about_text'] ?? '') ?></textarea>
        </div>
      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-envelope" aria-hidden="true"></i> <?= $adminEscape(lang('plan_feature_order_emails')) ?></h3>
        <?php $renderPlanLock('order_emails'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('order_emails') ? '' : ' disabled' ?>>
        <?php $renderFeatureToggle('order_emails', 'order_email_enable'); ?>
      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> <?= $adminEscape(lang('marketing_title')) ?></h3>
        <?php $renderPlanLock('marketing_tools'); ?>
      </div>
      <fieldset class="plan-settings-fields" id="marketing-settings"<?= Setting::isFeatureEnabled('marketing_tools') ? '' : ' disabled' ?>>
        <div class="admin-form-grid">
          <?php foreach (Setting::MARKETING_PATTERNS as $field => $pattern): ?>
            <label class="form-group">
              <span><?= $adminEscape(lang('marketing_' . $field)) ?></span>
              <input type="<?= $field === 'whatsapp_number' ? 'tel' : 'text' ?>" name="<?= $field ?>" dir="ltr"
                <?= $field === 'whatsapp_number' ? 'maxlength="40"' : 'pattern="' . $adminEscape($pattern) . '" maxlength="32"' ?>
                value="<?= $adminEscape((string)($site_settings[$field] ?? '')) ?>">
            </label>
          <?php endforeach; ?>
          <?php foreach (array_keys(Setting::HERO_LOCALES) as $locale): ?>
            <?php $field = 'whatsapp_message_' . $locale; ?>
            <label class="form-group">
              <span><?= $adminEscape(lang('marketing_' . $field)) ?></span>
              <input type="text" name="<?= $field ?>" maxlength="200" dir="<?= Setting::HERO_LOCALES[$locale] ?>"
                value="<?= $adminEscape((string)($site_settings[$field] ?? '')) ?>">
            </label>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="whatsapp_enabled" value="0">
        <label class="staff-toggle">
          <input type="checkbox" name="whatsapp_enabled" value="1"<?= (int)($site_settings['whatsapp_enabled'] ?? 0) === 1 ? ' checked' : '' ?>>
          <span><?= $adminEscape(lang('marketing_whatsapp_enabled')) ?></span>
        </label>
      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><?= lang('brand_logos_title') ?></h3>
        <?php $renderPlanLock('brands'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('brands') ? '' : ' disabled' ?>>
        <?php $renderFeatureToggle('brands', 'brand_logos_enabled'); ?>
      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><label for="default-shipping-threshold"><?= $adminEscape(lang('shipping_threshold')) ?></label></h3>
        <?php $renderPlanLock('shipping_zones'); ?>
      </div>
        <input id="default-shipping-threshold" type="number" name="free_shipping_threshold" step="0.01" min="0" max="9999999999.99"
          value="<?= Money::formatNumber($site_settings['free_shipping_threshold'] ?? null) ?>"<?= Plan::hasFeature('shipping_zones') ? '' : ' disabled' ?>>
    </section>
  </form>
  <?php require APP_DIR . '/Views/admin/settings/shipping_zones.php'; ?>
  <?php $brandLogoCount = count($brandLogos); ?>
  <section id="brand-logos" class="card" aria-labelledby="brand-logos-title" style="<?= $settingsCardStyle ?>">
    <div class="plan-settings-heading">
      <h2 id="brand-logos-title"><i class="fa-solid fa-images" aria-hidden="true"></i> <?= lang('brand_logos_title') ?></h2>
      <?php $renderPlanLock('brands'); ?>
    </div>
    <p style="color:var(--admin-text-muted); margin-bottom:16px;"><?= lang('brand_logos_hint') ?></p>
    <?php $renderSettingsNotice('brand-logos'); ?>
<?php if (Plan::hasFeature('brands')): ?>
      <p style="color:var(--admin-text-muted); margin-bottom:16px;"><?= $brandLogoCount ?> / <?= BrandLogo::LIMIT ?></p>
    <?php endif; ?>
    <?php if ($brandLogoCount < BrandLogo::LIMIT): ?>
      <form action="/admin/settings/brands/add" method="post" enctype="multipart/form-data">
        <?= CSRF::getField() ?>
        <fieldset class="plan-settings-fields"<?= Plan::hasFeature('brands') ? '' : ' disabled' ?>>
        <div class="form_row">
          <label for="brand_name"><?= lang('brand_logos_name') ?></label>
          <input id="brand_name" name="brand_name" type="text" maxlength="<?= BrandLogo::NAME_LENGTH ?>" dir="auto">
        </div>
        <div class="form_row">
          <label for="brand_image"><?= lang('brand_logos_image') ?></label>
          <input id="brand_image" name="brand_image" type="file" accept=".<?= implode(',.', ManagedImage::BRAND_EXTENSIONS) ?>" required>
        </div>
        <button type="submit" class="btn-submit"><i class="fa-solid fa-upload" aria-hidden="true"></i> <?= lang('brand_logos_add') ?></button>
        </fieldset>
      </form>
    <?php endif; ?>
    <?php if ($brandLogos): ?>
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 140px), 1fr)); gap:12px; margin-top:20px;">
        <?php foreach ($brandLogos as $logo): ?>
          <div style="min-width:0; display:grid; justify-items:center; align-content:space-between; gap:8px; padding:12px; border:1px solid var(--admin-border); border-radius:12px; text-align:center; overflow-wrap:anywhere;">
            <img src="/<?= htmlspecialchars($logo['image_url']) ?>" alt="" width="88" height="56" style="max-width:100%; object-fit:contain;">
            <?php if ($logo['name'] !== ''): ?>
              <span dir="auto"><?= htmlspecialchars($logo['name']) ?></span>
            <?php endif; ?>
            <?= CSRF::action('/admin/settings/brands/delete', lang('btn_delete'), 'btn-delete', ['brand_id' => $logo['id']]) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php $serviceCount = count($storeServices); ?>
  <section id="store-services" class="card" aria-labelledby="store-services-title" style="<?= $settingsCardStyle ?>">
    <div class="plan-settings-heading">
      <h2 id="store-services-title"><i class="fa-solid fa-handshake" aria-hidden="true"></i> <?= lang('service_items_title') ?></h2>
      <?php $renderPlanLock('services'); ?>
    </div>
    <p style="color:var(--admin-text-muted); margin-bottom:16px;"><?= lang('service_items_hint') ?></p>
    <?php $renderSettingsNotice('store-services'); ?>
    <?php if (Plan::hasFeature('services')): ?>
      <p style="color:var(--admin-text-muted); margin-bottom:16px;"><?= $serviceCount ?> / <?= StoreService::LIMIT ?></p>
    <?php endif; ?>
    <?php if ($serviceCount < StoreService::LIMIT): ?>
      <form action="/admin/settings/services/add" method="post">
        <?= CSRF::getField() ?>
        <fieldset class="plan-settings-fields"<?= Plan::hasFeature('services') ? '' : ' disabled' ?>>
        <div class="form_row">
          <label for="service_icon"><?= lang('service_items_icon') ?></label>
          <select id="service_icon" name="icon">
            <?php foreach (StoreService::ICONS as $icon => $label): ?>
              <option value="<?= $icon ?>"><?= lang($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="<?= $localeGridStyle ?>">
          <?php foreach (Setting::HERO_LOCALES as $locale => $direction): ?>
            <fieldset style="<?= $localeFieldsetStyle ?>">
              <legend style="<?= $localeLegendStyle ?>"><?= lang('hero_text_locale_' . $locale) ?></legend>
              <div class="form_row">
                <label for="service_title_<?= $locale ?>"><?= lang('hero_text_field_title') ?></label>
                <input id="service_title_<?= $locale ?>" name="title_<?= $locale ?>" lang="<?= $locale ?>" dir="<?= $direction ?>" maxlength="<?= StoreService::TITLE_LENGTH ?>" required>
              </div>
              <div class="form_row">
                <label for="service_description_<?= $locale ?>"><?= lang('hero_text_field_description') ?></label>
                <textarea id="service_description_<?= $locale ?>" name="description_<?= $locale ?>" lang="<?= $locale ?>" dir="<?= $direction ?>" rows="3" maxlength="<?= StoreService::DESCRIPTION_LENGTH ?>"></textarea>
              </div>
            </fieldset>
          <?php endforeach; ?>
        </div>
        <button type="submit" class="btn-submit" style="margin-top:16px;"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?= lang('service_items_add') ?></button>
        </fieldset>
      </form>
    <?php endif; ?>
    <?php if ($storeServices): ?>
      <div style="<?= $localeGridStyle ?> margin-top:20px;">
        <?php foreach ($storeServices as $service): ?>
          <div style="<?= $localeFieldsetStyle ?> display:grid; gap:8px; align-content:start; overflow-wrap:anywhere;">
            <i class="fa-solid <?= htmlspecialchars($service['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true" style="color:var(--admin-primary-ink);"></i>
            <?php foreach (Setting::HERO_LOCALES as $locale => $direction): ?>
              <div lang="<?= $locale ?>" dir="<?= $direction ?>">
                <strong><?= htmlspecialchars($service['title_' . $locale], ENT_QUOTES, 'UTF-8') ?></strong>
                <p><?= nl2br(htmlspecialchars($service['description_' . $locale], ENT_QUOTES, 'UTF-8'), false) ?></p>
              </div>
            <?php endforeach; ?>
            <?= CSRF::action('/admin/settings/services/delete', lang('btn_delete'), 'btn-delete', ['service_id' => $service['id']]) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-credit-card" aria-hidden="true"></i> <?= lang('title_payment_gateway') ?></h3>
        <?php $renderPlanLock('online_payment'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('online_payment') ? '' : ' disabled' ?>>
        <div class="form_row" style="display: flex; align-items: center; gap: 10px; background: var(--admin-success-soft); padding: 15px; border-radius: 12px; border: 1px solid var(--admin-success-border); margin-bottom: 15px;">
          <input type="checkbox" name="enable_online_payment" form="store-settings-form" id="enable_online_payment" value="1" <?php echo (!empty($site_settings['enable_online_payment'])) ? 'checked' : ''; ?> style="width: 20px; height: 20px; cursor: pointer;">
          <label for="enable_online_payment" style="margin: 0; color: var(--admin-success); cursor: pointer; font-weight: bold;"><?= lang('lbl_enable_online_payment') ?></label>
        </div>
      </fieldset>
      <p style="margin-bottom:15px; color:var(--admin-text-muted);"><?= lang('integration_env_managed') ?></p>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-cash-register" aria-hidden="true"></i> <?= lang('plan_feature_pos_accounting') ?></h3>
        <?php $renderPlanLock('pos_accounting'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('pos_accounting') ? '' : ' disabled' ?>>
        <label class="form-group">
          <span><?= lang('pos_close_mode') ?></span>
          <select name="shift_close_mode" form="store-settings-form">
            <?php foreach (['blind', 'open'] as $mode): ?>
              <option value="<?= $mode ?>"<?= ($site_settings['shift_close_mode'] ?? 'blind') === $mode ? ' selected' : '' ?>><?= lang('pos_mode_' . $mode) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </fieldset>
    </section>

    <section class="card" style="<?= $settingsCardStyle ?>">
      <div class="plan-settings-heading">
        <h3><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?= $adminEscape(lang('plan_feature_returns_refunds')) ?></h3>
        <?php $renderPlanLock('returns_refunds'); ?>
      </div>
      <fieldset class="plan-settings-fields"<?= Plan::hasFeature('returns_refunds') ? '' : ' disabled' ?>>
        <?php $renderFeatureToggle('returns_refunds', 'return_enabled', 'returns_enabled', 'store-settings-form'); ?>
        <label class="form-group">
          <span><?= lang('return_window_days') ?></span>
          <input type="number" name="return_window_days" form="store-settings-form" min="1" max="90" required value="<?= Setting::returnWindowDays($site_settings) ?>">
        </label>
      </fieldset>
    </section>
  <div style="<?= $settingsCardStyle ?>">
      <button type="submit" form="store-settings-form" class="btn-submit"><i class="fa-solid fa-floppy-disk"></i> <?= lang('btn_save_settings') ?></button>
  </div>
</div>
  <script>
    const primaryColor = document.getElementById('primary_color');
    const primaryColorPicker = document.getElementById('primary_color_picker');

    primaryColorPicker.addEventListener('input', () => {
      primaryColor.value = primaryColorPicker.value;
    });

    primaryColor.addEventListener('input', () => {
      if (primaryColor.validity.valid) {
        primaryColorPicker.value = primaryColor.value;
      }
    });
  </script>
