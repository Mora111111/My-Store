<?php
$token = $adminEscape(CSRF::generate());
$attributeForm = static function (?array $attribute = null) use ($adminEscape, $token): void { ?>
  <form method="post" action="/admin/customization/attributes/store" class="variant-admin-form">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <?php if ($attribute): ?><input type="hidden" name="id" value="<?= (int)$attribute['id'] ?>"><?php endif; ?>
    <?php foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction): ?>
      <label><?= lang('variant_name_' . $locale) ?><input name="name_<?= $locale ?>" dir="<?= $direction ?>" value="<?= $adminEscape($attribute['name_' . $locale] ?? '') ?>" maxlength="100" required></label>
    <?php endforeach; ?>
    <label><?= lang('variant_display') ?><select name="display_type">
      <?php foreach (ProductVariant::DISPLAY_TYPES as $type): ?><option value="<?= $type ?>" <?= ($attribute['display_type'] ?? '') === $type ? 'selected' : '' ?>><?= lang('variant_' . $type) ?></option><?php endforeach; ?>
    </select></label>
    <label><?= lang('variant_order') ?><input type="number" name="sort_order" min="0" max="2147483647" value="<?= $attribute ? (int)$attribute['sort_order'] : '' ?>" placeholder="0"></label>
    <button class="btn btn-primary"><?= lang($attribute ? 'variant_save' : 'variant_add_attribute') ?></button>
  </form>
<?php };
$valueForm = static function (array $attribute, ?array $value = null) use ($adminEscape, $token): void { ?>
  <form method="post" action="/admin/customization/values/store" class="variant-admin-form customization-value-form">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <input type="hidden" name="attribute_id" value="<?= (int)$attribute['id'] ?>">
    <?php if ($value): ?><input type="hidden" name="id" value="<?= (int)$value['id'] ?>"><?php endif; ?>
    <?php foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction): ?>
      <label><?= lang('variant_value_' . $locale) ?><input name="value_<?= $locale ?>" dir="<?= $direction ?>" value="<?= $adminEscape($value['value_' . $locale] ?? '') ?>" maxlength="100" required></label>
    <?php endforeach; ?>
    <?php if ($attribute['display_type'] === 'color'): ?>
      <label><?= lang('variant_hex') ?><input name="color_hex" type="color" value="<?= $adminEscape($value['color_hex'] ?? '#111827') ?>" required></label>
    <?php endif; ?>
    <label><?= lang('variant_order') ?><input type="number" name="sort_order" min="0" max="2147483647" value="<?= (int)($value['sort_order'] ?? 0) ?>" required></label>
    <button class="btn btn-primary"><?= lang($value ? 'variant_save' : 'variant_add_value') ?></button>
    <?php if ($value): ?><button class="btn btn-danger" formaction="/admin/customization/values/delete" formnovalidate><?= lang('variant_delete') ?></button><?php endif; ?>
  </form>
<?php }; ?>
<?php if ($message): ?><p class="badge <?= $message[1] ? 'badge-success' : 'badge-warning' ?>" role="status"><?= $adminEscape(lang($message[0])) ?></p><?php endif; ?>
<section class="card variant-admin-card variant-admin-guide">
  <h2><?= lang('variant_guide_title') ?></h2>
  <p><?= lang('variant_guide') ?></p>
</section>
<section class="card variant-admin-card">
  <h2><?= lang('variant_store_type') ?></h2>
  <form method="post" action="/admin/customization/store-type" class="variant-admin-form customization-store-form">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <label class="customization-store-type"><?= lang('variant_store_type') ?><select name="store_type" aria-describedby="store-type-help">
      <?php foreach (ProductVariant::STORE_TYPES as $type): ?>
        <option value="<?= $type ?>" <?= ($settings['store_type'] ?? 'general') === $type ? 'selected' : '' ?>><?= lang('variant_type_' . $type) ?></option>
      <?php endforeach; ?>
    </select><small class="customization-help" id="store-type-help"><?= lang('variant_store_type_help') ?></small></label>
    <div>
      <label class="variant-check"><input type="checkbox" name="apply_preset" value="1" aria-describedby="preset-help"> <?= lang('variant_seed') ?></label>
      <small class="customization-help" id="preset-help"><?= lang('variant_seed_help') ?></small>
    </div>
    <div>
      <label class="variant-check"><input type="checkbox" name="variants_enabled" value="1" aria-describedby="enable-options-help" <?= (int)$settings['variants_enabled'] === 1 ? 'checked' : '' ?>> <?= lang('variant_enabled') ?></label>
      <small class="customization-help" id="enable-options-help"><?= lang('variant_enabled_help') ?></small>
    </div>
    <button class="btn btn-primary"><?= lang('variant_save') ?></button>
  </form>
</section>
<section class="card variant-admin-card">
  <h2><?= lang('variant_attributes') ?></h2>
  <?php $attributeForm(); ?>
  <?php foreach ($attributes as $attribute): ?>
    <details class="variant-admin-item">
      <summary><bdi><?= $adminEscape($attribute['name_' . $currentLang]) ?></bdi> <span class="badge <?= $attribute['is_active'] ? 'badge-success' : 'badge-warning' ?>"><?= lang($attribute['is_active'] ? 'variant_active' : 'variant_inactive') ?></span></summary>
      <?php $attributeForm($attribute); ?>
      <form method="post" action="/admin/customization/attributes/toggle" class="variant-admin-form">
        <input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="id" value="<?= (int)$attribute['id'] ?>">
        <button class="btn"><?= lang('variant_toggle') ?></button>
        <button class="btn btn-danger" formaction="/admin/customization/attributes/delete"><?= lang('variant_delete') ?></button>
      </form>
      <h3><?= lang('variant_values') ?></h3>
      <?php foreach ($attribute['values'] ?? [] as $value) $valueForm($attribute, $value); ?>
      <?php $valueForm($attribute); ?>
    </details>
  <?php endforeach; ?>
</section>
