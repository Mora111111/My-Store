<?php $readOnlyStock = $usesVariantStock ?? false; ?>
<?php if ($stockBranches): ?>
  <fieldset class="branch-stock-fields">
    <legend><?= $adminEscape(lang('branch_stock')) ?></legend>
    <div class="branch-fields">
      <?php foreach ($stockBranches as $branch): ?>
        <label>
          <span><bdi><?= $adminEscape(Branch::label($branch)) ?></bdi></span>
          <?php if ($readOnlyStock): ?>
            <bdi><?= (int)($branchStocks[$branch['id']] ?? 0) ?></bdi>
          <?php else: ?>
            <input type="number" name="branch_stock[<?= (int)$branch['id'] ?>]" min="0" max="2147483647"
              value="<?= (int)($branchStocks[$branch['id']] ?? 0) ?>" required>
          <?php endif; ?>
        </label>
      <?php endforeach; ?>
    </div>
  </fieldset>
<?php elseif (AdminAccess::branchId(requireMultiBranch: false) === null): ?>
  <?php if ($readOnlyStock): ?>
    <p><?= $adminEscape(lang('lbl_quantity')) ?> <bdi><?= $singleStock ?></bdi></p>
  <?php else: ?>
    <label class="form-group">
      <span><?= $adminEscape(lang('lbl_quantity')) ?></span>
      <input type="number" name="quantity" min="0" max="2147483647" value="<?= $singleStock ?? 10 ?>" required>
    </label>
  <?php endif; ?>
<?php else: ?>
  <p class="badge badge-warning"><?= $adminEscape(lang('branch_invalid')) ?></p>
<?php endif; ?>
