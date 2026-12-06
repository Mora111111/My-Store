<?php 
$favoriteIds = [];
if (Session::isLoggedIn()) {
    $favoriteModel = new Favorite();
    $favoriteIds = $favoriteModel->getUserFavoriteIds(Session::get('user_id'));
}
$filters = $catalog['filters'];
$pageParams = $catalog['params'];
$facets = $catalog['facets'];
$catalogCurrency = Setting::getCurrency();
$escapeCatalog = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$catalogUrl = static fn(array $params): string => '/products' . ($params ? '?' . htmlspecialchars(http_build_query($params), ENT_QUOTES, 'UTF-8') : '');
$displayMoney = static fn(int $cents): string => Money::formatCents($cents) . ' ' . $catalogCurrency;
$chips = [];
foreach (['categories', 'brands'] as $group) {
    $param = $group === 'categories' && isset($pageParams['category']) ? 'category' : $group;
    foreach ($filters[$group] as $value) {
        $remaining = $pageParams;
        unset($remaining[$param]);
        $others = array_values(array_diff($filters[$group], [$value]));
        if ($others) {
            $remaining[$group] = $others;
        }
        $label = $group === 'categories' && isset($catalog['categories'][$value]) ? Category::getLocalizedName($catalog['categories'][$value]) : $value;
        $chips[] = [$label, $remaining];
    }
}
foreach ($filters['attrs'] as $code => $values) {
    foreach ($values as $id) {
        $remaining = $pageParams;
        $remaining['attrs'][$code] = array_values(array_diff($values, [$id]));
        $chips[] = [$catalog['variant_attributes'][$code]['values'][$id]['value_' . Setting::locale()], $remaining];
    }
}
$chipsFor = [
    'search' => $filters['search'] === '' ? null : sprintf(lang('catalog_search_chip'), $filters['search']),
    'in_stock' => $filters['in_stock'] ? lang('catalog_in_stock') : null,
    'on_sale' => $filters['on_sale'] ? lang('catalog_on_sale') : null,
    'min_rating' => $filters['min_rating'] === null ? null : sprintf(lang('catalog_rating_option'), $filters['min_rating']),
    'branch_id' => $filters['branch_id'] === null ? null : Branch::label($catalog['branches'][$filters['branch_id']]),
];
foreach ($chipsFor as $key => $label) {
    if ($label !== null) {
        $chips[] = [$label, array_diff_key($pageParams, [$key => true])];
    }
}
if ($filters['min_price'] !== null || $filters['max_price'] !== null) {
    $chips[] = [sprintf(lang('catalog_price_chip'),
        $filters['min_price'] === null ? '—' : $displayMoney($filters['min_price']),
        $filters['max_price'] === null ? '—' : $displayMoney($filters['max_price'])),
        array_diff_key($pageParams, ['min_price' => true, 'max_price' => true])];
}
?>
  <div class="all_products container catalog-page">
    <h1 class="all_products_title"><?= lang('our_products') ?></h1>
    <div class="catalog-toolbar">
      <p class="catalog-results"><?= htmlspecialchars($catalog['total'] ? strtr(lang('catalog_results'), [
          ':first' => $catalog['first'], ':last' => $catalog['last'], ':total' => $catalog['total'],
      ]) : lang('catalog_no_results')) ?></p>
      <div class="catalog-sort">
        <label for="catalog-sort"><?= lang('catalog_sort') ?></label>
        <select name="sort" id="catalog-sort" form="catalog-filters">
          <?php foreach ($catalog['sorts'] as $sort): ?>
            <option value="<?= $sort ?>"<?= $sort === $filters['sort'] ? ' selected' : '' ?>><?= lang('catalog_sort_' . $sort) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button type="submit" form="catalog-filters"><?= lang('promo_apply') ?></button></noscript>
      </div>
      <button type="button" class="catalog-drawer-toggle" aria-expanded="false" aria-controls="catalog-sidebar">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i> <?= lang('catalog_filters') ?> <span><?= count($chips) ?></span>
      </button>
      <?php if ($chips): ?>
        <nav class="catalog-chips" aria-label="<?= $escapeCatalog(lang('catalog_filters')) ?>">
          <?php foreach ($chips as [$label, $remaining]): ?>
            <a href="<?= $catalogUrl($remaining) ?>" aria-label="<?= $escapeCatalog(sprintf(lang('catalog_remove_filter'), $label)) ?>"><bdi><?= $escapeCatalog($label) ?></bdi> <span aria-hidden="true">×</span></a>
          <?php endforeach; ?>
          <a class="catalog-clear" href="<?= $catalogUrl(array_intersect_key($pageParams, ['sort' => true])) ?>"><?= lang('catalog_clear') ?></a>
        </nav>
      <?php endif; ?>
    </div>
    <div class="catalog-layout">
      <?php require APP_DIR . '/Views/partials/catalog_filters.php'; ?>
      <section class="catalog-main" aria-label="<?= $escapeCatalog(lang('our_products')) ?>">
        <?php if ($catalog['bad_branch']): ?><p role="status"><?= lang('branch_invalid') ?></p><?php endif; ?>
    <div class="cards grid_content">
      <?php if ($catalog['items']):
          foreach ($catalog['items'] as $row):
             $stockQty = max(0, (int)($row['quantity'] ?? 0));
             $final_price = $row['effective_price'] / 100;
             $originalPrice = ($row['original_price'] ?? 0) / 100;
             $has_coupon_discount = $row['original_price'] !== null;
             $discount_pct_badge = $row['discount_percentage'];
      ?>
        <div class="card" data-product-card="<?= (int)$row['id'] ?>" style="position: relative;">
          <?php if($has_coupon_discount): ?>
          <div style="position: absolute; top: 15px; right: 15px; background: #ef4444; color: #fff; padding: 5px 10px; border-radius: 8px; font-weight: bold; font-size: 13px; z-index: 10; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
              <?= lang('discount_text') ?> <?php echo Money::formatNumber($discount_pct_badge); ?>%
          </div>
          <?php endif; ?>
          <div class="box_img">
            <img src="<?= htmlspecialchars(Product::getImageUrl($row['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="" class="card_image" />
          </div>
          <div class="card_details">
            <div class="card_title_wrapper" style="margin-bottom:10px;">
              <a href="/product?id=<?php echo $row['id']; ?>" class="card_title" style="margin:0; position:relative; z-index:2;"><?php echo htmlspecialchars(langField($row, 'title')); ?></a>
            </div>
            <?php if (($row['brand'] ?? '') !== ''): ?><span class="product-brand"><bdi><?= $escapeCatalog($row['brand']) ?></bdi></span><?php endif; ?>
            <?php if ($catalog['reviews_enabled']): ?>
              <div class="rating" style="margin-bottom: 10px;"><?= Product::ratingStars((float)($row['rating'] ?? 5)) ?></div>
            <?php endif; ?>
            <p class="card_price" style="display: inline-flex; align-items: center; gap: 8px;">
                <span style="font-weight: 700; color: #0f172a;"><?= !empty($row['variant_range']) ? $escapeCatalog(lang('variant_from')) . ' ' : '' ?><?php echo Money::formatNumber($final_price); ?> <?= $escapeCatalog($catalogCurrency) ?></span>
                <?php if($has_coupon_discount): ?>
                    <del style="color: #ef4444; font-size: 0.85em; font-weight: normal;"><?= Money::formatNumber($originalPrice) ?> <?= $escapeCatalog($catalogCurrency) ?></del>
                <?php endif; ?>
            </p>
            <?php require APP_DIR . '/Views/partials/stock_badge.php'; ?>
            <div style="display: flex; justify-content: center; align-items: center; gap: 15px; width: 100%; margin-top: 15px;">
                <?php if (!empty($row['variant_choice'])): ?>
                  <a class="variant-card-link" href="/product?id=<?= (int)$row['id'] ?>"><?= lang('variant_select') ?></a>
                <?php else: ?>
                <button class="card_btn" id="add_to_card" data-id="<?php echo $row['id']; ?>" data-stock="<?= $stockQty ?>" <?= $stockQty <= 0 ? 'disabled' : '' ?> style="flex: 1; margin: 0; padding: 10px 15px;"><?= lang($stockQty <= 0 ? 'stock_out_of_stock' : 'add_to_cart') ?></button>
                <?php endif; ?>
                <?php $isFavorited = in_array($row['id'], $favoriteIds); ?>
                <button class="heart-action-btn" data-product-id="<?php echo $row['id']; ?>" style="background:transparent; border:1px solid #eee; border-radius:5px; cursor:pointer; font-size:18px; color:#ff4757; transition: transform 0.2s; padding: 8px 12px; display:flex; align-items:center; justify-content:center;">
                    <i class="<?php echo $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i>
                </button>
            </div>
          </div>
        </div>
      <?php
          endforeach;
      else:
      ?>
        <div class="catalog-empty"><h2><?= lang('category_no_matching_products') ?></h2><a href="/products"><?= lang('catalog_clear') ?></a></div>
      <?php endif; ?>
    </div>
    <?php if ($catalog['pages'] > 1): ?>
      <?php
      $page = $catalog['page'];
      $firstPage = max(1, min($page - 2, $catalog['pages'] - 4));
      $lastPage = min($catalog['pages'], $firstPage + 4);
      ?>
      <nav class="catalog-pagination" aria-label="<?= htmlspecialchars(lang('catalog_pages')) ?>">
        <?php if ($page > 1): ?>
          <a rel="prev" href="<?= $catalogUrl($pageParams + ['page' => $page - 1]) ?>"><?= lang('catalog_previous') ?></a>
        <?php endif; ?>
        <?php for ($number = $firstPage; $number <= $lastPage; $number++): ?>
          <?php if ($number === $page): ?>
            <span aria-current="page"><?= $number ?></span>
          <?php else: ?>
            <a href="<?= $catalogUrl($pageParams + ['page' => $number]) ?>"><?= $number ?></a>
          <?php endif; ?>
        <?php endfor; ?>
        <?php if ($page < $catalog['pages']): ?>
          <a rel="next" href="<?= $catalogUrl($pageParams + ['page' => $page + 1]) ?>"><?= lang('catalog_next') ?></a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
      </section>
    </div>
  </div>
