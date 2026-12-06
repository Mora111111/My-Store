<?php
$editingCategory = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$editing = array_column($categories, null, 'id')[$editingCategory] ?? null;
$selected = $editing ?? ['name_ar' => '', 'name_en' => '', 'icon' => '', 'sort_order' => 0, 'is_active' => 1];
?>
<div class="card">
  <h2><i class="fa-solid fa-tags"></i> <?= lang($editing ? 'category_edit' : 'category_add') ?></h2>
  <?php if ($toast_msg !== ''): ?>
    <p role="status" class="badge <?= $toast_type === 'success' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($toast_msg) ?></p>
  <?php endif; ?>
  <?php if (!$editing && $planQuota['reached']): ?>
    <span class="badge badge-warning"><?= $adminEscape(lang('plan_quota_full')) ?></span>
    <?php if ($fullAdmin): ?>
      <a class="plan-lock-badge" href="<?= Plan::upgradePath() ?>"><?= $adminEscape(lang('plan_upgrade_action')) ?></a>
    <?php endif; ?>
  <?php else: ?>
  <form action="/admin/categories/<?= $editing ? 'update' : 'store' ?>" method="POST" style="margin-top:18px;">
    <?= CSRF::getField() ?>
    <?php if ($editing): ?>
      <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
    <?php endif; ?>
    <?php foreach (['name_ar' => 'rtl', 'name_en' => 'ltr'] as $field => $direction): ?>
      <div class="form_row">
        <label for="category-<?= $field ?>"><?= lang('category_' . $field) ?></label>
        <input id="category-<?= $field ?>" name="<?= $field ?>" dir="<?= $direction ?>" value="<?= htmlspecialchars($selected[$field]) ?>" maxlength="50" required>
      </div>
    <?php endforeach; ?>
    <?php require __DIR__ . '/_icon_picker.php'; ?>
    <div class="form_row">
      <label for="category-sort-order"><?= lang('category_sort_order') ?></label>
      <input id="category-sort-order" type="number" name="sort_order" value="<?= (int)$selected['sort_order'] ?>" min="-2147483648" max="2147483647" step="1">
    </div>
    <div class="form_row" style="display:flex; align-items:center; gap:10px;">
      <input id="category-active" type="checkbox" name="is_active" value="1" <?= (int)$selected['is_active'] === 1 ? 'checked' : '' ?> style="width:auto;">
      <label for="category-active" style="margin:0;"><?= lang('category_active') ?></label>
    </div>
    <button type="submit" class="btn-submit"><?= lang($editing ? 'btn_save_settings' : 'category_add') ?></button>
    <?php if ($editing): ?>
      <a href="/admin/categories" class="action-btn btn-edit"><?= lang('category_cancel_edit') ?></a>
    <?php endif; ?>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2><i class="fa-solid fa-list"></i> <?= lang('menu_categories') ?></h2>
  <?php if (!$categories): ?>
    <p><?= lang('category_empty') ?></p>
  <?php else: ?>
    <div class="table-responsive" tabindex="0">
      <table>
        <thead>
          <tr>
            <th><?= lang('category_name_ar') ?></th>
            <th><?= lang('category_name_en') ?></th>
            <th><?= lang('category_sort_order') ?></th>
            <th><?= lang('category_product_count') ?></th>
            <th><?= lang('col_actions') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($categories as $category): ?>
            <?php
            $id = (int)$category['id'];
            $count = (int)($productCounts[$id] ?? 0);
            $active = (int)$category['is_active'] === 1;
            ?>
            <tr>
              <td class="table-text"><i class="<?= htmlspecialchars($category['icon'] ?: Category::DEFAULT_ICON) ?>" aria-hidden="true"></i> <bdi><?= htmlspecialchars($category['name_ar']) ?></bdi></td>
              <td class="table-text"><bdi><?= htmlspecialchars($category['name_en']) ?></bdi></td>
              <td><?= (int)$category['sort_order'] ?></td>
              <td>
                <?php if ($count): ?>
                  <a href="/admin/products?category=<?= rawurlencode($category['slug']) ?>"><?= $count ?></a>
                <?php else: ?>
                  0
                <?php endif; ?>
              </td>
              <td>
                <div class="actions-flex">
                  <span class="badge <?= $active ? 'badge-success' : 'badge-warning' ?>"><?= lang($active ? 'category_active' : 'category_inactive') ?></span>
                  <a href="/admin/categories?edit=<?= $id ?>" class="action-btn btn-edit"><?= lang('btn_edit') ?></a>
                  <form action="/admin/categories/delete" method="POST">
                    <?= CSRF::getField() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="action-btn btn-delete" <?= $count ? 'disabled' : '' ?>><?= lang('btn_delete') ?></button>
                  </form>
                </div>
                <?php if ($count): ?>
                  <small style="display:block;"><?= htmlspecialchars(str_replace(':count', (string)$count, lang('category_delete_blocked'))) ?></small>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script defer src="<?= Asset::url('/Js/icon-picker.js') ?>"></script>
