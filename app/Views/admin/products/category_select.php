<div class="form-group">
  <label for="product-category"><?= lang('lbl_category') ?></label>
  <select id="product-category" name="category_class" required>
    <option value=""><?= lang('select_category') ?></option>
    <?php foreach ($categories as $category): ?>
      <option value="<?= htmlspecialchars($category['slug']) ?>" <?= ($selectedProductCategory['id'] ?? null) === $category['id'] ? 'selected' : '' ?>><?= htmlspecialchars(Category::getLocalizedName($category)) ?></option>
    <?php endforeach; ?>
  </select>
</div>
