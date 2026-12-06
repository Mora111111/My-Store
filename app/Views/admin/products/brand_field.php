<label class="form-group">
  <span><?= $adminEscape(lang('product_brand')) ?></span>
  <input type="text" name="brand" value="<?= $adminEscape($product['brand'] ?? '') ?>" maxlength="100" dir="auto" list="product-brand-values">
</label>
<datalist id="product-brand-values">
  <?php foreach ($productBrands as $brand): ?>
    <option value="<?= $adminEscape($brand) ?>"></option>
  <?php endforeach; ?>
</datalist>
