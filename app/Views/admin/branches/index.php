<?php
$renderBranchForm = static function (?array $branch) use ($adminEscape): void {
    $editing = $branch !== null;
    ?>
    <form method="post" action="/admin/branches/<?= $editing ? 'update' : 'store' ?>">
      <?= CSRF::getField() ?>
      <?php if ($editing): ?><input type="hidden" name="branch_id" value="<?= (int)$branch['id'] ?>"><?php endif; ?>
      <div class="branch-fields">
        <?php foreach (Branch::DETAIL_FIELDS as $field => $length): ?>
          <label>
            <span><?= $adminEscape(lang('branch_' . $field)) ?></span>
            <input type="<?= $field === 'phone' ? 'tel' : 'text' ?>" dir="<?= $field === 'phone' ? 'ltr' : 'auto' ?>"
              name="<?= $field ?>" maxlength="<?= $length ?>" value="<?= $adminEscape($branch[$field] ?? '') ?>"<?= str_starts_with($field, 'name_') ? ' required' : '' ?>>
          </label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="btn-submit"><?= $adminEscape(lang($editing ? 'branch_save' : 'branch_add')) ?></button>
    </form>
    <?php
};
?>
<?php if (is_array($message)): ?>
  <p role="status" class="badge <?= $message[1] ? 'badge-success' : 'badge-warning' ?>"><?= $adminEscape(lang($message[0])) ?></p>
<?php endif; ?>
<section class="card">
  <details class="branch-form">
    <summary><?= $adminEscape(lang('branch_add')) ?></summary>
    <?php $renderBranchForm(null); ?>
  </details>
</section>
<div class="branch-cards">
  <?php foreach ($branches as $branch): ?>
    <section class="card branch-card">
      <h2><bdi><?= $adminEscape(Branch::label($branch)) ?></bdi></h2>
      <p><bdi><?= $adminEscape($branch['name_' . ($currentLang === 'en' ? 'ar' : 'en')]) ?></bdi></p>
      <p><bdi><?= $adminEscape($branch['address_' . $currentLang]) ?></bdi> <bdi dir="ltr"><?= $adminEscape($branch['phone']) ?></bdi></p>
      <div class="branch-actions">
        <?php if ($branch['is_default']): ?><span class="badge"><?= $adminEscape(lang('branch_default')) ?></span><?php endif; ?>
        <span class="badge <?= $branch['is_active'] ? 'badge-success' : 'badge-warning' ?>"><?= $adminEscape(lang($branch['is_active'] ? 'branch_active' : 'branch_inactive')) ?></span>
        <span class="badge"><?= $adminEscape(sprintf(lang('branch_staff_count'), $branch['staff_count'])) ?></span>
        <span class="badge"><?= $adminEscape(sprintf(lang('branch_order_count'), $branch['order_count'])) ?></span>
      </div>
      <details class="branch-form">
        <summary><?= $adminEscape(lang('branch_edit')) ?></summary>
        <?php $renderBranchForm($branch); ?>
      </details>
      <?php if (!$branch['is_default']): ?>
        <div class="branch-actions">
          <?php $target = ['branch_id' => (string)$branch['id']]; ?>
          <?php if ($branch['is_active']): ?>
            <?= CSRF::action('/admin/branches/set-default', $adminEscape(lang('branch_set_default')), 'btn-update', $target) ?>
          <?php endif; ?>
          <?= CSRF::action('/admin/branches/toggle', $adminEscape(lang($branch['is_active'] ? 'branch_deactivate' : 'branch_activate')), 'btn-update', $target) ?>
          <?php if (!$branch['order_count'] && !$branch['staff_count']): ?>
            <?= CSRF::action('/admin/branches/delete', $adminEscape(lang('btn_delete')), 'btn-danger', $target) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>
