<div class="catalog-backdrop" hidden></div>
<aside class="catalog-sidebar" id="catalog-sidebar" aria-labelledby="catalog-filter-title">
  <div class="catalog-filter-heading">
    <h2 id="catalog-filter-title"><?= lang('catalog_filters') ?></h2>
    <button class="catalog-drawer-close" type="button" aria-label="<?= $escapeCatalog(lang('catalog_close_filters')) ?>">×</button>
  </div>
  <form id="catalog-filters" method="get" action="/products">
    <?php if ($filters['search'] !== ''): ?><input type="hidden" name="search" value="<?= $escapeCatalog($filters['search']) ?>"><?php endif; ?>
    <?php foreach (['categories' => 'catalog_categories', 'brands' => 'catalog_brands'] as $group => $legend): ?>
      <?php if (!$facets[$group]) continue; ?>
      <fieldset>
        <legend><?= lang($legend) ?></legend>
        <div class="catalog-facet-options">
          <?php foreach ($facets[$group] as $key => $count): ?>
            <?php
            $key = (string)$key;
            $label = $group === 'categories' ? Category::getLocalizedName($catalog['categories'][$key]) : $key;
            ?>
            <label class="catalog-option">
              <input type="checkbox" name="<?= $group ?>[]" value="<?= $escapeCatalog($key) ?>"<?= in_array($key, $filters[$group], true) ? ' checked' : '' ?>>
              <bdi><?= $escapeCatalog($label) ?></bdi>
              <span class="catalog-facet-count"><?= $count ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
    <?php foreach ($catalog['variant_attributes'] as $code => $attribute): ?>
      <?php $counts = $facets['attrs'][$code] ?? []; $selected = $filters['attrs'][$code] ?? []; ?>
      <?php if (!$counts && !$selected) continue; ?>
      <fieldset>
        <legend><?= $escapeCatalog($attribute['name_' . Setting::locale()]) ?></legend>
        <div class="variant-options">
          <?php foreach ($attribute['values'] ?? [] as $id => $value): ?>
            <?php if (!isset($counts[$id]) && !in_array($id, $selected, true)) continue; ?>
            <label class="variant-option variant-facet-option">
              <input type="checkbox" name="attrs[<?= $escapeCatalog($code) ?>][]" value="<?= (int)$id ?>" <?= in_array($id, $selected, true) ? 'checked' : '' ?>>
              <span>
                <?php if ($value['color_hex']): ?><i class="variant-swatch" style="--variant-color:<?= $escapeCatalog($value['color_hex']) ?>" aria-hidden="true"></i><?php endif; ?>
                <?= $escapeCatalog($value['value_' . Setting::locale()]) ?> <small><?= (int)($counts[$id] ?? 0) ?></small>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
    <fieldset>
      <legend><?= lang('catalog_price') ?></legend>
      <?php if ($facets['min'] !== null): ?>
        <p class="catalog-price-context"><?= $escapeCatalog($displayMoney($facets['min'])) ?> – <?= $escapeCatalog($displayMoney($facets['max'])) ?></p>
      <?php endif; ?>
      <div class="catalog-price-fields">
        <?php foreach (['min_price', 'max_price'] as $field): ?>
          <label><?= lang('catalog_' . $field) ?><input name="<?= $field ?>" type="number" min="0" max="99999999.99" step="0.01" dir="ltr"
            value="<?= $filters[$field] === null ? '' : Money::formatCents($filters[$field]) ?>"></label>
        <?php endforeach; ?>
      </div>
      <?php if ($catalog['price_presets']): ?>
        <div class="catalog-presets">
          <?php foreach ($catalog['price_presets'] as [$low, $high]): ?>
            <button type="button" data-price-min="<?= $low === null ? '' : Money::formatCents($low) ?>" data-price-max="<?= $high === null ? '' : Money::formatCents($high) ?>">
              <?= $escapeCatalog($low === null ? sprintf(lang('catalog_price_under'), $displayMoney($high + 1))
                  : ($high === null ? sprintf(lang('catalog_price_over'), $displayMoney($low))
                      : sprintf(lang('catalog_price_between'), $displayMoney($low), $displayMoney($high + 1)))) ?>
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </fieldset>
    <fieldset>
      <legend><?= lang('catalog_availability') ?></legend>
      <?php foreach (['in_stock', 'on_sale'] as $field): ?>
        <label class="catalog-option">
          <input type="checkbox" name="<?= $field ?>" value="1"<?= $filters[$field] ? ' checked' : '' ?>>
          <span><?= lang('catalog_' . $field) ?></span><span class="catalog-facet-count"><?= $facets[$field] ?></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <?php if ($facets['rating']): ?>
    <label class="catalog-select-label"><?= lang('catalog_rating') ?>
      <select name="min_rating">
        <option value=""><?= lang('all_filter') ?></option>
        <?php foreach ([5, 4, 3] as $rating): ?>
          <option value="<?= $rating ?>"<?= $filters['min_rating'] === $rating ? ' selected' : '' ?>><?= $escapeCatalog(sprintf(lang('catalog_rating_option'), $rating)) ?> (<?= $facets['rating'][$rating] ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <?php if ($catalog['branches']): ?>
      <label class="catalog-select-label"><?= lang('branch_label') ?>
        <select name="branch_id">
          <option value=""><?= lang('branch_all') ?></option>
          <?php foreach ($catalog['branches'] as $branch): ?>
            <option value="<?= (int)$branch['id'] ?>"<?= $filters['branch_id'] === (int)$branch['id'] ? ' selected' : '' ?>><?= $escapeCatalog(Branch::label($branch)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <button type="submit" class="catalog-apply"><?= lang('catalog_apply_filters') ?></button>
  </form>
</aside>
