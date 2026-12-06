<?php if (AdminAccess::can('pos')): ?>
  <?php if ($shift): ?>
    <section class="card pos-card pos-shift-strip">
      <strong><?= lang('pos_active_shift') ?> <bdi>#<?= $adminEscape((string)$shift['id']) ?></bdi></strong>
      <a class="btn-update" href="/admin/shifts/report?id=<?= $adminEscape((string)$shift['id']) ?>"><?= lang('pos_manage_shift') ?></a>
    </section>
  <?php else: ?>
    <?php $returnTo = 'shifts'; require __DIR__ . '/open.php'; ?>
  <?php endif; ?>
<?php endif; ?>
<section class="card pos-card">
  <?php if (AdminAccess::branchId(requireMultiBranch: false) === null && count($branches) > 1): ?>
    <form class="pos-fields" method="get">
      <label><?= lang('pos_branch') ?>
        <select name="branch_id">
          <option value=""><?= lang('pos_all') ?></option>
          <?php foreach ($branches as $branch): ?>
            <option value="<?= (int)$branch['id'] ?>"<?= $selected === (int)$branch['id'] ? ' selected' : '' ?>><?= $adminEscape(Branch::label($branch)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button type="submit" class="btn-update"><?= lang('pos_filter') ?></button>
    </form>
  <?php endif; ?>
  <div class="table-responsive pos-table" tabindex="0">
    <table>
      <thead><tr>
        <?php foreach (['pos_shift_number', 'pos_branch', 'pos_cashier', 'pos_opened_at', 'pos_closed_at', 'pos_status', 'pos_report'] as $label): ?>
          <th scope="col"><?= lang($label) ?></th>
        <?php endforeach; ?>
      </tr></thead>
      <tbody>
        <?php foreach ($history['rows'] as $row): ?>
          <tr>
            <td><bdi>#<?= $adminEscape((string)$row['id']) ?></bdi></td>
            <td><?= $adminEscape((string)($row['branch_' . $currentLang] ?? $row['branch_id'])) ?></td>
            <td><?= $adminEscape($row['user_name']) ?></td>
            <td><bdi><?= $adminEscape($row['opened_at']) ?></bdi></td>
            <td><bdi><?= $adminEscape($row['closed_at'] ?? '—') ?></bdi></td>
            <td><?= lang($row['status'] === 'closed' ? 'pos_closed' : 'pos_shift_open_status') ?></td>
            <td><a href="/admin/shifts/report?id=<?= $adminEscape((string)$row['id']) ?>"><?= lang('pos_report') ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$history['rows']): ?><tr><td colspan="7"><?= lang('pos_no_results') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php $pagination = $history; $pageFilters = $selected === null ? [] : ['branch_id' => $selected]; require __DIR__ . '/pagination.php'; ?>
</section>
