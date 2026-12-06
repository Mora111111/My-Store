<?php
$scope = AdminAccess::branchId(requireMultiBranch: false);
$editableBranches = $stockBranches;
$stockByVariant = $variantEditor->stocks(array_keys($productVariants), $scope);
$variantAttributes = $scope === null ? $variantEditor->attributes(true) : [];
$variantToken = $adminEscape(CSRF::generate());
$stockInputs = static function (array $stock, bool $existing = false) use ($editableBranches, $branches, $scope, $adminEscape): void {
    if ($editableBranches): ?>
      <?php foreach ($editableBranches as $branch): ?>
        <label><?= $adminEscape(Branch::label($branch)) ?><input name="branch_stock[<?= (int)$branch['id'] ?>]" type="number" min="0" max="2147483647" value="<?= (int)($stock[$branch['id']] ?? 0) ?>" required></label>
      <?php endforeach; ?>
    <?php elseif ($scope === null): ?>
      <label><?= lang('lbl_quantity') ?><input name="quantity" type="number" min="0" max="2147483647" value="<?= $existing ? (int)($stock[$branches->defaultId()] ?? 0) : 0 ?>" required></label>
    <?php endif;
};
?>
<section class="variant-admin-card variant-product-card" id="product-variants">
  <h2><?= lang('variant_title') ?></h2>
  <?php foreach ($productVariants as $variant): ?>
    <article class="variant-admin-item">
      <h3>
        <?php foreach ($variant['options'] as $option): ?>
          <?php if ($option['color_hex']): ?><span class="variant-admin-swatch" style="--variant-color:<?= $adminEscape($option['color_hex']) ?>" aria-hidden="true"></span><?php endif; ?>
        <?php endforeach; ?>
        <bdi><?= $adminEscape($variant['label_' . $currentLang]) ?></bdi>
        <small><bdi><?= $adminEscape($variant['label_' . ($currentLang === 'ar' ? 'en' : 'ar')]) ?></bdi></small>
      </h3>
      <form method="post" action="/admin/products/variants/update" class="variant-admin-form">
        <input type="hidden" name="csrf_token" value="<?= $variantToken ?>"><input type="hidden" name="product_id" value="<?= $id ?>"><input type="hidden" name="variant_id" value="<?= (int)$variant['id'] ?>">
        <?php if ($scope === null): ?>
          <label><?= lang('variant_sku') ?><input name="sku" maxlength="80" value="<?= $adminEscape($variant['sku'] ?? '') ?>"></label>
          <label><?= lang('variant_price') ?><input name="price" type="number" min="0" max="99999999.99" step="0.01" value="<?= Money::formatNumber($variant['price']) ?>" placeholder="<?= $adminEscape(lang('variant_inherit')) ?>"></label>
          <?php $costPrice = $variant['cost_price'] ?? null; require APP_DIR . '/Views/admin/products/cost_field.php'; ?>
          <label><?= lang('variant_toggle') ?><select name="is_active"><option value="1" <?= $variant['is_active'] ? 'selected' : '' ?>><?= lang('variant_active') ?></option><option value="0" <?= !$variant['is_active'] ? 'selected' : '' ?>><?= lang('variant_inactive') ?></option></select></label>
        <?php else: ?>
          <p><?= $variant['price'] === null ? $adminEscape(lang('variant_inherit')) : Money::formatNumber($variant['price']) ?> <bdi><?= $adminEscape($variant['sku'] ?? '') ?></bdi></p>
        <?php endif; ?>
        <?php $stockInputs($stockByVariant[$variant['id']] ?? [], true); ?>
        <?php if ($scope === null || $editableBranches): ?><button class="btn btn-primary"><?= lang($scope === null ? 'variant_save' : 'variant_save_stock') ?></button><?php endif; ?>
        <?php if ($scope === null): ?><button class="btn btn-danger" formaction="/admin/products/variants/delete" formnovalidate><?= lang('variant_delete') ?></button><?php endif; ?>
      </form>
    </article>
  <?php endforeach; ?>
  <?php if ($scope === null): ?>
    <?php $variantAttributes = array_filter($variantAttributes, static fn(array $attribute): bool => !empty($attribute['values'])); ?>
    <?php if (!$variantAttributes): ?><p><?= lang('variant_no_attributes') ?></p><?php endif; ?>
    <?php foreach ($variantAttributes ? ['single' => 'variant_add', 'generate' => 'variant_generate'] : [] as $mode => $key): ?>
      <details class="variant-admin-item" <?= $mode === 'single' ? 'open' : '' ?>>
        <summary><?= lang($key) ?></summary>
        <form method="post" action="/admin/products/variants/store" class="variant-admin-form">
          <input type="hidden" name="csrf_token" value="<?= $variantToken ?>"><input type="hidden" name="product_id" value="<?= $id ?>"><input type="hidden" name="variant_mode" value="<?= $mode ?>">
          <?php foreach ($variantAttributes as $attribute): ?>
            <fieldset class="variant-admin-choices"><legend><?= $adminEscape($attribute['name_' . $currentLang]) ?></legend>
              <?php if ($mode === 'single'): ?>
                <select name="options[<?= (int)$attribute['id'] ?>][]" aria-label="<?= $adminEscape($attribute['name_' . $currentLang]) ?>">
                  <option value=""><?= lang('variant_select') ?></option>
                  <?php foreach ($attribute['values'] as $value): ?><option value="<?= (int)$value['id'] ?>"><?= $adminEscape($value['value_' . $currentLang]) ?></option><?php endforeach; ?>
                </select>
              <?php else: ?>
                <?php foreach ($attribute['values'] as $value): ?>
                  <label class="variant-check"><input name="options[<?= (int)$attribute['id'] ?>][]" type="checkbox" value="<?= (int)$value['id'] ?>"> <?= $adminEscape($value['value_' . $currentLang]) ?></label>
                <?php endforeach; ?>
              <?php endif; ?>
            </fieldset>
          <?php endforeach; ?>
          <?php if ($mode === 'single'): ?><label><?= lang('variant_sku') ?><input name="sku" maxlength="80"></label><?php endif; ?>
          <label><?= lang('variant_price') ?><input name="price" type="number" min="0" max="99999999.99" step="0.01" placeholder="<?= $adminEscape(lang('variant_inherit')) ?>"></label>
          <?php $costPrice = null; require APP_DIR . '/Views/admin/products/cost_field.php'; ?>
          <?php $stockInputs([]); ?>
          <button class="btn btn-primary"><?= lang($key) ?></button>
        </form>
      </details>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
