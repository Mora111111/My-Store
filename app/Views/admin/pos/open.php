<section class="card pos-card">
  <h2><?= lang('pos_open_shift') ?></h2>
  <?php if ($openBranches): ?>
    <form method="post" action="/admin/shifts/open" class="pos-fields">
      <?= CSRF::getField() ?>
      <input type="hidden" name="return_to" value="<?= $returnTo ?>">
      <label><?= lang('pos_branch') ?>
        <select name="branch_id" required>
          <?php foreach ($openBranches as $branch): ?>
            <option value="<?= (int)$branch['id'] ?>"><?= $adminEscape(Branch::label($branch)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= lang('pos_opening_cash') ?>
        <input type="number" name="opening_cash" min="0" max="9999999999.99" step="0.01" value="0" required>
      </label>
      <button type="submit" class="btn-update"><?= lang('pos_open_shift') ?></button>
    </form>
  <?php else: ?>
    <p><?= lang('pos_no_branches') ?></p>
  <?php endif; ?>
</section>
