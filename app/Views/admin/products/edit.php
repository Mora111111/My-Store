<?php $aiToolsAvailable = Setting::isFeatureEnabled('ai_tools'); ?>
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center;">
      <h2 style="margin-bottom:0;"><i class="fa-solid fa-pen-to-square" style="color:var(--admin-primary-ink); margin-inline-end:8px;"></i><?= lang('title_edit_product') ?></h2>
      <?php if ($aiToolsAvailable): ?>
      <button type="button" class="ai-magic-btn" id="openAiModal">
        <i class="fa-solid fa-wand-magic-sparkles"></i> <?= lang('plan_feature_ai_tools') ?>
      </button>
      <?php else: ?>
        <?php require APP_DIR . '/Views/admin/ai_lock.php'; ?>
      <?php endif; ?>
    </div>

    <?php if ($toast_msg !== ''): ?>
      <p role="status" class="badge <?= $toast_type === 'success' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($toast_msg) ?></p>
    <?php endif; ?>

    <?php if (!empty($product)): ?>
    <form action="/admin/products/update" method="POST" enctype="multipart/form-data">
      <?= CSRF::getField() ?>
      <input type="hidden" name="id" value="<?= $product['id']; ?>">

      <div class="form-group">
        <label><?= lang('lbl_product_name') ?></label>
        <input type="text" name="title" value="<?= htmlspecialchars($product['title']); ?>" required>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_product_name_en') ?></label>
        <input type="text" name="title_en" value="<?= htmlspecialchars($product['title_en'] ?? ''); ?>" dir="ltr">
      </div>

      <?php require APP_DIR . '/Views/admin/products/category_select.php'; ?>
      <?php require APP_DIR . '/Views/admin/products/brand_field.php'; ?>

      <div class="form-group">
        <label><?= lang('lbl_price_egp') ?></label>
        <input type="number" name="price" step="0.01" min="0" value="<?= Money::formatNumber($product['price']); ?>" required>
      </div>
      <?php $costPrice = $product['cost_price'] ?? null; require APP_DIR . '/Views/admin/products/cost_field.php'; ?>
      <div class="form-group">
        <label><?= lang('lbl_old_price') ?></label>
        <input type="number" name="old_price" step="0.01" min="0" value="<?= Money::formatNumber($product['old_price'] ?? 0); ?>">
      </div>
      <?php if ($usesVariantStock): ?>
        <p><?= $adminEscape(lang($variantStockLocked ? 'variant_stock_plan_locked' : 'variant_stock_managed')) ?>
          <?php if ($variantStockLocked): ?>
            <a href="<?= Plan::upgradePath('product_variants') ?>"><?= $adminEscape(lang('plan_upgrade_unlock')) ?></a>
          <?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if (!$usesVariantStock || $variantEditor === null): ?>
        <?php require APP_DIR . '/Views/admin/products/stock_fields.php'; ?>
      <?php endif; ?>
      <div class="form-group">
        <label><?= lang('lbl_description') ?></label>
        <textarea name="description" rows="8" required><?= htmlspecialchars($product['description'] ?? ''); ?></textarea>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_description_en') ?></label>
        <textarea name="description_en" rows="8" dir="ltr"><?= htmlspecialchars($product['description_en'] ?? ''); ?></textarea>
      </div>

     <div class="form-group" style="margin-top: 20px;">
        <label><?= lang('lbl_manage_images') ?></label>
        <div class="admin-form-grid" style="margin-top:10px;">
           <?php 
           $imgFields = [
               ['name' => 'image', 'db' => 'image_url', 'label' => lang('img_main')],
               ['name' => 'image_2', 'db' => 'image_2', 'label' => lang('img_2')],
               ['name' => 'image_3', 'db' => 'image_3', 'label' => lang('img_3')],
               ['name' => 'image_4', 'db' => 'image_4', 'label' => lang('img_4')]
           ];
            foreach($imgFields as $f):$currentImg = $product[$f['db']] ?? '';
            $isMainImage = ($f['name'] === 'image');
            ?>
            <div style="border: 1px solid var(--admin-border); padding: 10px; border-radius: 8px; text-align: center; background: var(--admin-surface-subtle);">
               <p style="margin: 0 0 10px 0; font-size: 14px; font-weight: bold; color: var(--admin-text-muted);"><?= $f['label']; ?></p>
               <div style="height: 100px; display: flex; align-items: center; justify-content: center; margin-bottom: 10px; background: var(--admin-surface); border-radius: 4px; overflow: hidden;">
                   <?php if ($isMainImage || !empty($currentImg)): ?>
                       <?php $displaySrc = Product::getImageUrl((string)($currentImg ?? '')); ?>
                       <img<?= $isMainImage ? ' id="edit_image_preview"' : '' ?> src="<?= htmlspecialchars($displaySrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="" onerror="this.onerror=null;this.src='/<?= Setting::DEFAULT_STORE_IMAGE ?>';" style="max-height: 100%; max-width: 100%; object-fit: contain;">
                   <?php else: ?>
                       <span style="color: var(--admin-border-strong); font-size: 12px;"><?= lang('no_image') ?></span>
                   <?php endif; ?>
               </div>
               <input type="file" name="<?= $f['name']; ?>"<?= $isMainImage ? ' id="edit_product_image"' : '' ?> accept="image/png, image/jpeg, image/webp" style="width: 100%; font-size: 12px;">
            </div>
            <?php endforeach; ?>
        </div>
     </div>

      <button type="submit" class="btn-submit" style="width:100%; display:block; margin-top:10px;"><i class="fa-solid fa-floppy-disk" style="margin-inline-end:8px;"></i> <?= lang('btn_save_changes') ?></button>
      <a href="/admin/products" class="cancel-btn"><i class="fa-solid fa-arrow-right" style="margin-inline-end:5px;"></i> <?= lang('btn_cancel_return') ?></a>
    </form>
    <?php if ($variantEditor !== null) require APP_DIR . '/Views/admin/products/variants.php'; ?>
    <?php endif; ?>
  </div>

  <?php if ($aiToolsAvailable): ?>
  <div class="ai-modal-overlay" id="aiModal">
    <div class="ai-modal-content">
      <h3 style="margin-top:0;"><i class="fa-solid fa-robot" style="color:var(--admin-primary-ink);"></i> <?= lang('ai_assistant_title') ?></h3>
      <p style="font-size: 0.9rem; color:var(--admin-text-muted); margin-bottom: 5px;"><?= lang('ai_assistant_desc') ?></p>
      <input type="text" id="aiPrompt" value="<?= htmlspecialchars($product['title'] ?? ''); ?>" style="width:100%; padding:12px; margin:15px 0; border:1px solid var(--admin-border-strong); border-radius:8px; box-sizing:border-box;">
      <div style="display:flex; gap:10px;">
        <button type="button" id="generateAiData" class="btn-primary" style="flex:1;"><?= lang('btn_generate_data') ?></button>
        <button type="button" onclick="closeAiModal()" class="btn-cancel" style="flex:1;"><?= lang('btn_go_back') ?></button>
      </div>
    </div>
  </div>
<script>
function openAiModal() { document.getElementById('aiModal').style.display = 'flex'; }
function closeAiModal() { document.getElementById('aiModal').style.display = 'none'; }

document.getElementById('openAiModal')?.addEventListener('click', function() {
    document.getElementById('aiModal').style.display = 'flex';
});

document.getElementById('aiModal').addEventListener('click', function(e) {
    if (e.target === this) closeAiModal();
});

document.getElementById('generateAiData').addEventListener('click', async function() {
    const promptInput = document.getElementById('aiPrompt');
    const prompt = promptInput.value.trim();
    const btn = document.getElementById('generateAiData');
    
    const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';
    
    if(!prompt) return;
    
    btn.textContent = '<?= lang('btn_generating') ?>';
    btn.disabled = true;
    
    try {
        const formData = new FormData();
        formData.append('prompt', prompt);
        formData.append('csrf_token', csrfToken);

        const response = await fetch('/ai/generate-product', {
            method: 'POST',
            body: formData 
        });
        
        const data = await response.json();
        
        if(data && !data.error) {
            const catVal = data.category_class || data.category;
            if(data.title) document.querySelector('input[name="title"]').value = data.title;
            if(data.title_en) document.querySelector('input[name="title_en"]').value = data.title_en;
            if(catVal) document.querySelector('select[name="category_class"]').value = catVal;
            const priceInput = document.querySelector('input[name="price"]');
            if(data.price && priceInput) {
                const currentPrice = parseFloat(priceInput.value);
                if (!currentPrice || currentPrice <= 0) {
                    priceInput.value = data.price;
                }
            }
            if(data.description) {
                const cleanText = data.description.replace(/<br\s*[\/]?>/gi, "\n").replace(/<\/p>/gi, "\n\n").replace(/<[^>]+>/ig, "");
                document.querySelector('textarea[name="description"]').value = cleanText.trim();
            }
            if(data.description_en) {
                const cleanTextEn = data.description_en.replace(/<br\s*[\/]?>/gi, "\n").replace(/<\/p>/gi, "\n\n").replace(/<[^>]+>/ig, "");
                document.querySelector('textarea[name="description_en"]').value = cleanTextEn.trim();
            }
            
            closeAiModal();
        } else {
            alert('<?= lang('alert_generation_failed') ?>' + (data.error || '<?= lang('alert_unknown_error') ?>'));
        }
    } catch (error) {
        alert('<?= lang('alert_server_error') ?>');
    } finally {
        btn.textContent = '<?= lang('btn_generate_data') ?>';
        btn.disabled = false;
    }
});
</script>
<?php endif; ?>
<script>
(function () {
    var mainImageInput = document.getElementById('edit_product_image');
    var mainImagePreview = document.getElementById('edit_image_preview');
    if (!mainImageInput || !mainImagePreview) return;
    mainImageInput.addEventListener('change', function () {
        if (!this.files || !this.files[0]) return;
        if (typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
            mainImagePreview.src = URL.createObjectURL(this.files[0]);
        }
    });
})();
</script>
</div>
