  <style>
    .product-split-card {
      margin-top: 130px;
      margin-bottom: 50px;
      max-width: 1150px;
      margin-left: auto;
      margin-right: auto;
      padding: 35px;
      display: grid !important;
      grid-template-columns: minmax(300px, 45%) 1fr;
      gap: 40px;
      align-items: start;
      border-radius: 16px;
    }
    .product-split-card:hover .card_image {
      transform: scale(1.03);
    }
    @media (max-width: 850px) {
      .product-split-card {
        grid-template-columns: 1fr;
        padding: 20px;
        gap: 25px;
      }
    }
  </style>
  <div class="product_details_section container">
    <div class="card product-split-card">
     <div class="product-gallery" style="display: flex; flex-direction: column; gap: 15px; position: sticky; top: 100px;">
       <div class="box_img main-image-container" style="height: 400px; background: #fff; padding: 10px; border-radius: 12px; border: 1px solid #eee; display: flex; align-items: center; justify-content: center; position: relative;">
           <?php if($has_coupon_discount): ?>
           <div style="position: absolute; top: 20px; right: 20px; background: #ef4444; color: #fff; padding: 8px 15px; border-radius: 8px; font-weight: bold; font-size: 16px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);"><?= lang('discount_text') ?> <?php echo $discount_pct_badge; ?>%</div>
           <?php endif; ?>
           <img id="mainProductImage" src="<?= htmlspecialchars(Product::getImageUrl($product['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($product['title']) ?>" class="card_image" style="max-height: 100%; max-width: 100%; object-fit: contain; transition: 0.3s;" />
       </div>
       <div class="thumbnails-container" style="display: flex; gap: 10px; justify-content: center;">
           <?php 
           $gallery = array_filter([$product['image_url'],$product['image_2'] ?? '', $product['image_3'] ?? '',$product['image_4'] ?? '']);
           foreach($gallery as $index =>$imgBase64): 
               if(!empty($imgBase64)):
                   $thumbnail = htmlspecialchars(Product::getImageUrl($imgBase64), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
           ?>
               <button type="button" class="thumb-box" data-image-src="<?= $thumbnail ?>" style="width: 80px; height: 80px; border: 2px solid <?= $index === 0 ? 'var(--main-color)' : '#eee' ?>; border-radius: 8px; cursor: pointer; padding: 5px; background: #fff; overflow: hidden;">
    <img alt="" src="<?= $thumbnail ?>" style="width: 100%; height: 100%; object-fit: cover;" />
</button>
           <?php 
               endif;
           endforeach; 
           ?>
       </div>
       <script>
           document.querySelectorAll('.thumb-box').forEach(box => {
               box.addEventListener('click', function() {
                   document.getElementById('mainProductImage').src = this.dataset.imageSrc;
                   document.querySelectorAll('.thumb-box').forEach(b => b.style.borderColor = '#eee');
                   this.style.borderColor = 'var(--main-color)';
               });
           });
       </script>
     </div>
      <div class="card_details" style="text-align: start; margin-top: 0; padding: 5px 0;">
        <div style="margin-bottom: 15px;">
            <h2 class="product_details_title card_title" style="font-size: 24px; color: var(--main-color); margin: 0;"><?php echo htmlspecialchars(langField($product, 'title')); ?></h2>
        </div>

        <?php if ($productCategory && (int)$productCategory['is_active'] === 1): ?>
          <a class="product-category-link" href="/products?category=<?= rawurlencode($productCategory['slug']) ?>"><?= htmlspecialchars(Category::getLocalizedName($productCategory)) ?></a>
        <?php endif; ?>
        <?php if (($product['brand'] ?? '') !== ''): ?>
          <a class="product-brand" href="/products?brands%5B%5D=<?= rawurlencode($product['brand']) ?>"><bdi><?= htmlspecialchars($product['brand']) ?></bdi></a>
        <?php endif; ?>

        <?php if ($reviewsEnabled): ?>
          <div class="rating" style="margin-bottom: 15px; font-size: 18px;"><?= $starsHtml ?></div>
        <?php endif; ?>

        <?php $stockQty = max(0, (int)($product['quantity'] ?? 0)); ?>
        <p class="product_details_price card_price" style="font-size: 28px; font-weight: bold; margin-bottom: 8px; display: inline-flex; align-items: center; gap: 12px;">
            <span data-variant-price><?= !empty($pricing['variant_range']) ? htmlspecialchars(lang('variant_from')) . ' ' : '' ?><?php echo Money::formatNumber($final_price); ?> <?= htmlspecialchars(Setting::getCurrency()) ?></span>
            <?php if($has_coupon_discount || $variants): ?>
                <del data-variant-original <?= $has_coupon_discount ? '' : 'hidden' ?> style="color: #94a3b8; font-size: 0.7em; font-weight: normal;"><?php echo Money::formatNumber($original_price); ?> <?= htmlspecialchars(Setting::getCurrency()) ?></del>
            <?php endif; ?>
        </p>

        <?php if ($variants): ?>
          <?php
          $groups = [];
          $variantRows = [];
          $visibleBranches = $availabilityBranches ?: [$defaultVariantBranch => true];
          foreach ($variants as $variantId => $variant) {
              $options = [];
              foreach ($variant['options'] as $code => $option) {
                  $groups[$code][$option['id']] = $option;
                  $options[$code] = (string)$option['id'];
              }
              $byBranch = array_intersect_key($variantStocks[$variantId] ?? [], $visibleBranches);
              $variantRows[] = [
                  'id' => $variantId, 'options' => $options, 'stock' => array_sum($byBranch), 'branches' => $byBranch,
                  'label' => $variant['label_' . Setting::locale()],
                  'price' => $variantPrices[$variantId]['effective_price'],
                  'original' => $variantPrices[$variantId]['original_price'],
              ];
          }
          $escapeVariant = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
          ?>
          <div class="product-variant-picker" data-variant-picker data-currency="<?= $escapeVariant(Setting::getCurrency()) ?>"
            data-select="<?= $escapeVariant(lang('variant_select')) ?>" data-add="<?= $escapeVariant(lang('add_to_cart')) ?>"
            data-out="<?= $escapeVariant(lang('stock_out_of_stock')) ?>" data-stock-label="<?= $escapeVariant(lang('stock_in_stock')) ?>">
            <script type="application/json"><?= json_encode($variantRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
            <?php foreach ($groups as $code => $values): ?>
              <?php $attribute = reset($values); ?>
              <fieldset>
                <legend><?= $escapeVariant($attribute['name_' . Setting::locale()]) ?></legend>
                <?php if (($attribute['display_type'] ?? '') === 'dropdown'): ?>
                  <select class="variant-option" data-variant-select="<?= $escapeVariant($code) ?>" aria-label="<?= $escapeVariant($attribute['name_' . Setting::locale()]) ?>">
                    <option value=""><?= lang('variant_select') ?></option>
                    <?php foreach ($values as $valueId => $option): ?>
                      <option value="<?= (int)$valueId ?>" data-variant-option="<?= (int)$valueId ?>" data-variant-group="<?= $escapeVariant($code) ?>"><?= $escapeVariant($option['value_' . Setting::locale()]) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                <div class="variant-options">
                  <?php foreach ($values as $valueId => $option): ?>
                    <?php $label = $option['value_' . Setting::locale()]; ?>
                    <button type="button" class="variant-option<?= $option['color_hex'] ? ' variant-color-option' : '' ?>" data-variant-option="<?= $valueId ?>" data-variant-group="<?= $escapeVariant($code) ?>"
                      aria-pressed="false" aria-label="<?= $escapeVariant($label) ?>" title="<?= $escapeVariant($label) ?>">
                      <?php if ($option['color_hex']): ?><span class="variant-swatch" style="--variant-color:<?= $escapeVariant($option['color_hex']) ?>" aria-hidden="true"></span>
                      <?php else: ?><?= $escapeVariant($label) ?><?php endif; ?>
                    </button>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              </fieldset>
            <?php endforeach; ?>
            <p class="stock-availability" aria-live="polite"><span class="stock-badge" data-variant-stock><?= lang('variant_select') ?></span></p>
          </div>
        <?php else: ?>
          <?php require APP_DIR . '/Views/partials/stock_badge.php'; ?>
        <?php endif; ?>
        <?php if ($availabilityBranches): ?>
          <div class="branch-availability" style="display:flex;flex-wrap:wrap;gap:8px;margin-block:8px 16px;" aria-label="<?= htmlspecialchars(lang('branch_availability')) ?>">
            <?php foreach ($availabilityBranches as $branch): ?>
              <?php $available = (int)($availabilityStocks[$branch['id']] ?? 0); ?>
              <span <?= $variants ? 'data-variant-branch="' . (int)$branch['id'] . '" hidden' : '' ?> class="stock-badge <?= $available > 0 ? 'stock-badge-in' : 'stock-badge-out' ?>">
                <bdi><?= htmlspecialchars(Branch::label($branch)) ?></bdi>
                <span><?= htmlspecialchars($available > 0 ? sprintf(lang('stock_in_stock'), $available) : lang('stock_out_of_stock')) ?></span>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($product['description'])): ?>
        <div style="text-align: right; background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 25px; line-height: 1.8; color: #555; border: 1px solid #eee;">
            <h3 style="margin-top:0; color:#2c3e50; border-bottom: 2px solid var(--main-color); display: inline-block; padding-bottom: 5px; font-size: 18px;"><i class="fa-solid fa-circle-info"></i> <?= lang('product_specs') ?></h3>
            <div style="margin-top: 15px; font-size: 15px;">
                <?php echo nl2br(strip_tags(langField($product, 'description'))); ?>
            </div>
        </div>
        <?php endif; ?>
        <div style="display: flex; justify-content: center; align-items: center; gap: 15px; width: 100%; margin-top: 15px;">
            <button class="card_btn" data-id="<?php echo $product['id']; ?>" data-stock="<?= $variants ? 0 : $stockQty ?>" <?= $variants || $stockQty <= 0 ? 'disabled' : '' ?> style="flex: 1; margin: 0; padding: 12px 15px; font-size: 16px; position: relative; left: 0; transform: none;"><?= lang($variants ? 'variant_select' : ($stockQty <= 0 ? 'stock_out_of_stock' : 'add_to_cart')) ?></button>
            <?php 
            $favoriteIds = [];
            if (Session::isLoggedIn()) {
                $favoriteModel = new Favorite();
                $favoriteIds = $favoriteModel->getUserFavoriteIds(Session::get('user_id'));
            }
            $isFavorited = in_array($product['id'], $favoriteIds);
            ?>
            <button class="heart-action-btn" data-product-id="<?php echo $product['id']; ?>" style="font-size: 26px; color: #e74c3c; cursor: pointer; transition: 0.3s; padding: 10px 15px; border: 1px solid #eee; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #fff;" title="<?= lang('add_to_favorites') ?>">
                <i class="<?php echo $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i>
            </button>
        </div>
      </div>
    </div>
  </div>

<?php if ($reviewsEnabled): ?>
  <div id="comments-section" class="container" style="margin-bottom: 60px;">
    <div class="card" style="max-width: 1150px; margin: 0 auto; padding: 35px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-radius: 16px;">
        <h2 style="color: #2c3e50; margin-top:0; border-bottom: 2px solid #eee; padding-bottom: 15px;"><?= lang('customer_reviews') ?> <i class="fa-solid fa-comments" style="color: var(--main-color);"></i></h2>

        <div class="comments-list grid_content" style="margin-top: 25px; margin-bottom: 40px;">
            <?php if (!empty($comments)): ?>
                <?php foreach ($comments as $c): ?>
                    <div class="testimonial_box" style="padding: 30px 20px; position: relative;">
                        <i class="fa-solid fa-quote-left quote_icon"></i>
                        <div style="cursor: pointer;" onclick='openCommentModal(<?php echo htmlspecialchars(json_encode($c['customer_name']), ENT_QUOTES, "UTF-8"); ?>, <?php echo htmlspecialchars(json_encode($c['comment_text']), ENT_QUOTES, "UTF-8"); ?>)'>
    <p style="min-height: 50px; font-size: 14px; line-height: 1.8; color: #555; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; margin-bottom: 5px;" title="<?= lang('click_to_read_full') ?>"><?php echo nl2br(htmlspecialchars($c['comment_text'])); ?></p>
    <span style="color: var(--main-color); font-size: 12px; font-weight: bold;"><?= lang('read_more') ?></span>
</div>
                        <div class="rating" style="margin-bottom: 15px; font-size: 14px;">
                            <?php 
                            $u_rating = isset($c['user_rating']) ? (int)$c['user_rating'] : 5;
                            for($i=1; $i<=5; $i++) echo $i <= $u_rating ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>';
                            ?>
                        </div>
                        
                        <div style="width: 50px; height: 50px; background: var(--main-color); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: bold; margin: 0 auto 10px;">
                            <?php echo mb_substr(htmlspecialchars($c['customer_name']), 0, 1, 'UTF-8'); ?>
                        </div>
                        
                        <h3 style="margin-bottom: 5px; font-size: 16px;"><?php echo htmlspecialchars($c['customer_name']); ?></h3>
                        <span style="font-size:12px; color:#94a3b8;"><i class="fa-regular fa-clock"></i> <?php echo date('Y-m-d', strtotime($c['created_at'])); ?></span>
                        
                        <?php if (!empty($c['admin_reply'])): ?>
                            <div style="margin-top: 20px; padding: 12px; background: #f8fafc; border-radius: 8px; border-top: 3px solid #38bdf8; text-align: right;">
                                <strong style="color: #0ea5e9; display:block; margin-bottom: 5px; font-size: 13px;"><i class="fa-solid fa-headset"></i> <?= lang('store_reply') ?></strong>
                                <p style="margin: 0; color: #475569; line-height: 1.6; font-size: 13px;"><?php echo nl2br(htmlspecialchars($c['admin_reply'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="grid-column: 1 / -1; text-align:center; padding: 40px; background: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                    <i class="fa-regular fa-comment-dots" style="font-size: 40px; color: #cbd5e1; margin-bottom: 15px;"></i>
                    <p style="color:#64748b; margin: 0; font-size: 16px; font-weight: bold;"><?= lang('no_comments_yet') ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div style="background: #fff; padding: 25px; border-radius: 8px; border: 1px solid #eee;">
            <h3 style="margin-top:0; margin-bottom: 20px; color:#333;"><i class="fa-solid fa-pen"></i> <?= lang('add_your_review') ?></h3>
            <?php if (!Session::isLoggedIn()): ?>
                <div style="text-align: center; padding: 20px; background: #f8fafc; border-radius: 8px; border: 1px dashed #cbd5e1;">
                    <i class="fa-solid fa-lock" style="font-size: 30px; color: #94a3b8; margin-bottom: 10px;"></i>
                    <p style="color: #475569; font-size: 16px; margin: 0;"><?= lang('login_to_review') ?></p>
                </div>
            <?php elseif (!isset($hasPurchased) || !$hasPurchased): ?>
                <div style="text-align: center; padding: 20px; background: #fef2f2; border-radius: 8px; border: 1px dashed #fca5a5;">
                    <i class="fa-solid fa-cart-circle-xmark" style="font-size: 30px; color: #f87171; margin-bottom: 10px;"></i>
                    <p style="color: #991b1b; font-size: 16px; margin: 0;"><?= lang('purchase_to_review') ?></p>
                </div>
            
            <?php else: ?>
                <style>
                    .star-rating-input { display: flex; flex-direction: row-reverse; justify-content: flex-end; gap: 5px; margin-bottom: 15px; }
                    .star-rating-input input { display: none; }
                    .star-rating-input label { cursor: pointer; font-size: 28px; color: #e2e8f0; transition: color 0.2s; }
                    .star-rating-input input:checked ~ label, .star-rating-input label:hover, .star-rating-input label:hover ~ label { color: #f1c40f; }
                </style>
                <form method="POST" action="/product?id=<?= (int)$product['id'] ?>#comments-section">
                    <?= CSRF::getField() ?>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; margin-bottom:5px; color:#555; font-weight:bold;"><?= lang('your_rating') ?></label>
                        <div class="star-rating-input">
                            <input type="radio" id="star5" name="user_rating" value="5" checked><label for="star5"><i class="fa-solid fa-star"></i></label>
                            <input type="radio" id="star4" name="user_rating" value="4"><label for="star4"><i class="fa-solid fa-star"></i></label>
                            <input type="radio" id="star3" name="user_rating" value="3"><label for="star3"><i class="fa-solid fa-star"></i></label>
                            <input type="radio" id="star2" name="user_rating" value="2"><label for="star2"><i class="fa-solid fa-star"></i></label>
                            <input type="radio" id="star1" name="user_rating" value="1"><label for="star1"><i class="fa-solid fa-star"></i></label>
                        </div>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; margin-bottom:5px; color:#555; font-weight:bold;"><?= lang('reviewer_name') ?></label>
                        <input type="text" name="customer_name" required value="<?= htmlspecialchars(explode(' ', Session::get('user_name'))[0]) ?>" style="width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 5px; font-family: inherit; font-size: 15px; box-sizing: border-box;">
                    </div>
                    <div style="margin-bottom: 20px;">
                        <label style="display:block; margin-bottom:5px; color:#555; font-weight:bold;"><?= lang('review_text') ?></label>
                        <textarea name="comment_text" required placeholder="<?= lang('review_placeholder') ?>" rows="5" style="width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 5px; font-family: inherit; font-size: 15px; resize: vertical; box-sizing: border-box;"></textarea>
                    </div>
                    <button type="submit" name="submit_comment" style="background: var(--main-color); color: white; border: none; padding: 12px 30px; border-radius: 5px; cursor: pointer; font-size: 16px; font-family: inherit; font-weight: bold; transition: 0.3s; width: 100%;"><i class="fa-solid fa-paper-plane"></i> <?= lang('submit_review') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
  </div>

<div id="commentModalOverlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.6); z-index:1500; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
    <div style="background:#fff; width:90%; max-width:500px; border-radius:15px; padding:25px; position:relative; box-shadow:0 10px 25px rgba(0,0,0,0.1); animation: fadeIn 0.3s;">
        <i class="fa-solid fa-xmark" onclick="document.getElementById('commentModalOverlay').style.display='none'" style="position:absolute; top:15px; right:15px; font-size:22px; color:#94a3b8; cursor:pointer; transition:0.2s;"></i>
        
        <div style="display:flex; align-items:center; gap:12px; margin-bottom:15px; border-bottom:1px solid #f1f5f9; padding-bottom:15px;">
            <div id="modalAvatar" style="width: 45px; height: 45px; background: var(--main-color); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: bold;"></div>
            <h3 id="modalName" style="margin:0; font-size:18px; color:#1e293b;"></h3>
        </div>
        
        <p id="modalText" style="font-size:15px; line-height:1.8; color:#475569; max-height:60vh; overflow-y:auto; margin:0; padding-right:5px; white-space: pre-wrap;"></p>
    </div>
</div>

<script>
function openCommentModal(name, text) {
    document.getElementById('modalName').innerText = name;
    document.getElementById('modalAvatar').innerText = name.charAt(0);
    document.getElementById('modalText').innerText = text;
    document.getElementById('commentModalOverlay').style.display = 'flex';
}

document.getElementById('commentModalOverlay').addEventListener('click', function(e) {
    if(e.target === this) this.style.display = 'none';
});
</script>

<?php endif; ?>
