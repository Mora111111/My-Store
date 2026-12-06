<?php if ($branchFilterOptions): ?>
  <form method="get" class="branch-filter">
    <?php if (isset($activeRange)): ?><input type="hidden" name="range" value="<?= $adminEscape($activeRange) ?>"><?php endif; ?>
    <label for="admin-branch-filter"><?= $adminEscape(lang('branch_label')) ?></label>
    <select id="admin-branch-filter" name="branch_id" onchange="this.form.submit()">
      <option value=""><?= $adminEscape(lang('branch_all')) ?></option>
      <?php foreach ($branchFilterOptions as $option): ?>
        <option value="<?= (int)$option['id'] ?>"<?= $branchFilter === (int)$option['id'] ? ' selected' : '' ?>><?= $adminEscape(Branch::label($option)) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn-update"><?= $adminEscape(lang('category_apply_filter')) ?></button></noscript>
  </form>
<?php endif; ?>
