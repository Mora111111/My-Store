<?php $aiToolsAvailable = Setting::isFeatureEnabled('ai_tools'); ?>
<div class="card">
  <div style="display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center;">
    <h2 style="margin-bottom:0;"><i class="fa-solid fa-plus-circle"></i> <?= lang('title_add_new_product') ?></h2>
    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
      <?php if (Plan::hasFeature('bulk_import')): ?>
        <a class="btn-update" href="/admin/products/import"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> <?= $adminEscape(lang('import_csv')) ?></a>
      <?php elseif ($fullAdmin): ?>
        <a class="plan-lock-badge" href="<?= Plan::upgradePath('bulk_import') ?>"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?= $adminEscape(lang('import_csv')) ?></a>
      <?php endif; ?>
      <?php if ($planQuota['reached']): ?>
        <span class="badge badge-warning"><?= $adminEscape(lang('plan_quota_full')) ?></span>
        <?php if ($fullAdmin): ?>
          <a class="plan-lock-badge" href="<?= Plan::upgradePath() ?>"><?= $adminEscape(lang('plan_upgrade_action')) ?></a>
        <?php endif; ?>
      <?php else: ?>
        <button onclick="openAddModal()" class="btn-submit" style="text-decoration:none; border:none; cursor:pointer;"><i class="fa-solid fa-plus"></i> <?= lang('btn_add_product') ?></button>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <h2><i class="fa-solid fa-list"></i> <?= lang('title_current_products') ?></h2>
  <?php
  $exportUrl = '/admin/export/products' . ($categoryFilter === '' ? '' : '?category=' . rawurlencode($categoryFilter));
  require APP_DIR . '/Views/admin/export_link.php';
  ?>
  <?php if ($toast_msg !== ''): ?>
    <p role="status" class="badge <?= $toast_type === 'success' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($toast_msg) ?></p>
  <?php endif; ?>
  <form method="GET" action="/admin/products" class="form-group" style="max-width:400px;">
    <label for="admin-product-category"><?= lang('lbl_category') ?></label>
    <select id="admin-product-category" name="category" onchange="this.form.submit()">
      <option value=""><?= lang('all_filter') ?></option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= htmlspecialchars($category['slug']) ?>" <?= ($filterCategory['id'] ?? null) === $category['id'] ? 'selected' : '' ?>><?= htmlspecialchars(Category::getLocalizedName($category)) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn-update"><?= lang('category_apply_filter') ?></button></noscript>
  </form>
  <div style="margin-bottom:15px;"><input type="text" id="searchInput" placeholder="<?= lang('ph_search_product') ?>" style="padding:12px; width:100%; max-width:400px; border:1px solid var(--admin-border-strong); border-radius:8px; outline:none; font-family:inherit;"></div>
  <div class="table-responsive" tabindex="0">
    <table>
      <tr>
        <th><?= lang('col_image') ?></th>
        <th><?= lang('col_product_name') ?></th>
        <th><?= lang('col_category') ?></th>
        <th><?= lang('col_price') ?></th>
        <th><?= lang('col_actions') ?></th>
      </tr>
      <?php if (!empty($products)): ?>
        <?php foreach ($products as $row): ?>
        <tr>
          <td><img src="<?= htmlspecialchars(Product::getImageUrl($row['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" width="60" height="60" style="border-radius:12px; object-fit:cover; box-shadow: var(--admin-shadow);"></td>
          <td class="table-text" style="font-weight:500;"><?= htmlspecialchars($row['title']); ?></td>
          <td><span class="badge"><?= htmlspecialchars(Category::translateValue($row['category_class'])); ?></span></td>
          <td style="font-weight:700; color:var(--admin-text);"><?= Money::formatNumber($row['price']); ?> <?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></td>
          <td>
            <div class="actions-flex">
              <a href="/admin/products/edit?id=<?= $row['id']; ?>" class="action-btn btn-edit"><i class="fa-solid fa-pen"></i> <?= lang('btn_edit') ?></a>
              <?php if (AdminAccess::branchId(requireMultiBranch: false) === null): ?>
              <form method="POST" action="/admin/products/delete" style="display:inline-block;" onsubmit="return confirm('<?= lang('confirm_delete_product') ?>');">
                <?= CSRF::getField() ?>
                <input type="hidden" name="id" value="<?= $row['id']; ?>">
                <button type="submit" class="action-btn btn-delete" style="cursor:pointer;"><i class="fa-solid fa-trash"></i> <?= lang('btn_delete') ?></button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr><td colspan="5" style="text-align:center; padding:40px; color:var(--admin-text-muted); font-size:16px;"><i class="fa-solid fa-box-open" style="font-size:40px; margin-bottom:15px; opacity:0.5;"></i><br><?= lang('no_products_added') ?></td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<div class="modal-overlay" id="addProductModal">
  <div class="modal-content" style="max-width: 900px; width: 95%; max-height: 90vh; overflow-y: auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
      <h2 style="margin:0; color:var(--admin-text);"><i class="fa-solid fa-plus-circle" style="color:var(--admin-primary-ink); margin-inline-end:8px;"></i><?= lang('title_add_new_product') ?></h2>
      <?php if ($aiToolsAvailable): ?>
      <button type="button" class="ai-magic-btn" id="openAiModal">
        <i class="fa-solid fa-wand-magic-sparkles"></i> <?= lang('plan_feature_ai_tools') ?>
      </button>
      <?php else: ?>
        <?php require APP_DIR . '/Views/admin/ai_lock.php'; ?>
      <?php endif; ?>
    </div>

    <form action="/admin/products/store" method="POST" enctype="multipart/form-data">
      <?= CSRF::getField() ?>
      
      <div class="admin-form-grid" style="margin-bottom:15px;">
      <div class="form-group">
        <label><?= lang('lbl_product_name') ?></label>
        <input type="text" name="title" required placeholder="<?= lang('ph_product_name') ?>">
      </div>

      <div class="form-group">
        <label><?= lang('lbl_product_name_en') ?></label>
        <input type="text" name="title_en" dir="ltr" placeholder="<?= lang('ph_product_name_en') ?>">
      </div>

      <?php require APP_DIR . '/Views/admin/products/category_select.php'; ?>
      <?php require APP_DIR . '/Views/admin/products/brand_field.php'; ?>

      <div class="form-group">
        <label><?= lang('lbl_price_egp') ?></label>
        <input type="number" name="price" step="0.01" min="0" required placeholder="<?= lang('ph_price') ?>">
      </div>
      <?php require APP_DIR . '/Views/admin/products/cost_field.php'; ?>
      <div class="form-group">
        <label><?= lang('lbl_old_price') ?></label>
        <input type="number" name="old_price" step="0.01" min="0" value="0" placeholder="<?= lang('ph_old_price') ?>">
      </div>
      <?php require APP_DIR . '/Views/admin/products/stock_fields.php'; ?>
      </div>

      <div class="form-group">
        <label><?= lang('lbl_description') ?></label>
        <textarea name="description" rows="6" required placeholder="<?= lang('ph_description') ?>"></textarea>
      </div>

      <div class="form-group">
        <label><?= lang('lbl_description_en') ?></label>
        <textarea name="description_en" rows="6" dir="ltr" placeholder="<?= lang('ph_description_en') ?>"></textarea>
      </div>

      <div class="form-group">
        <label><?= lang('lbl_product_image') ?></label>
        <input type="file" name="image" accept="image/png, image/jpeg, image/gif, image/webp" required style="padding: 5px;">
      </div>
      <div class="form-group">
        <label><?= lang('lbl_additional_images') ?></label>
        <input type="file" name="image_2" accept="image/png, image/jpeg, image/gif, image/webp" style="padding: 5px; margin-bottom: 5px;">
        <input type="file" name="image_3" accept="image/png, image/jpeg, image/gif, image/webp" style="padding: 5px; margin-bottom: 5px;">
        <input type="file" name="image_4" accept="image/png, image/jpeg, image/gif, image/webp" style="padding: 5px;">
      </div>

      <div style="display:flex; gap:10px; margin-top:25px;">
        <button type="submit" class="btn-submit" style="flex:2;"><i class="fa-solid fa-plus" style="margin-inline-end: 8px;"></i> <?= lang('btn_save_product') ?></button>
        <button type="button" class="btn-cancel" style="flex:1;" onclick="closeAddModal()"><?= lang('cancel_btn') ?></button>
      </div>
    </form>
  </div>
</div>

<?php if ($aiToolsAvailable): ?>
<div class="ai-modal-overlay" id="aiModal">
  <div class="ai-modal-content">
    <h3 style="margin-top:0;"><i class="fa-solid fa-robot" style="color:var(--admin-primary-ink);"></i> <?= lang('ai_assistant_title') ?></h3>
    <p style="font-size: 0.9rem; color: var(--admin-text-muted); margin-bottom: 5px;"><?= lang('ai_assistant_desc') ?></p>
    <input type="text" id="aiPrompt" placeholder="<?= lang('ph_ai_prompt') ?>" style="width:100%; padding:12px; margin:15px 0; border:1px solid var(--admin-border-strong); border-radius:8px; box-sizing:border-box;">
    <div style="display:flex; gap:10px;">
      <button type="button" id="generateAiData" class="btn-primary" style="flex:1;"><?= lang('btn_generate_data') ?></button>
      <button type="button" onclick="closeAiModal()" class="btn-cancel" style="flex:1;"><?= lang('btn_go_back') ?></button>
    </div>
  </div>
</div>
<script>
document.getElementById('openAiModal')?.addEventListener('click', () => {
    document.getElementById('aiModal').style.display = 'flex';
});
function closeAiModal() { document.getElementById('aiModal').style.display = 'none'; }

document.getElementById('generateAiData').addEventListener('click', async () => {
    const prompt = document.getElementById('aiPrompt').value.trim();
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
            if(data.price) document.querySelector('input[name="price"]').value = data.price;
            if(data.description) {
                let cleanText = data.description.replace(/<br\s*[\/]?>/gi, "\n").replace(/<\/p>/gi, "\n\n").replace(/<[^>]+>/ig, "");
                document.querySelector('textarea[name="description"]').value = cleanText.trim();
            }
            if(data.description_en) {
                let cleanTextEn = data.description_en.replace(/<br\s*[\/]?>/gi, "\n").replace(/<\/p>/gi, "\n\n").replace(/<[^>]+>/ig, "");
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
function openAddModal() { document.getElementById('addProductModal').style.display = 'flex'; }
function closeAddModal() { document.getElementById('addProductModal').style.display = 'none'; }

const searchInput = document.getElementById('searchInput');
if(searchInput) {
    searchInput.addEventListener('keyup', function() {
        let filter = this.value.toLowerCase();
        let rows = document.querySelectorAll('table tr:not(:first-child)');
        rows.forEach(row => {
            let titleCell = row.querySelector('td:nth-child(2)');
            if(titleCell) {
                let text = titleCell.textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            }
        });
    });
}
</script>
