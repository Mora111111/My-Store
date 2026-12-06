<section class="card">
  <form method="get" class="branch-fields">
    <label>
      <span><?= $adminEscape(lang('audit_actor_id')) ?></span>
      <input name="actor_id" type="number" min="1" max="2147483647" value="<?= $auditFilters['actor_id'] ?? '' ?>">
    </label>
    <label>
      <span><?= $adminEscape(lang('audit_entity')) ?></span>
      <select name="entity_type">
        <option value=""><?= $adminEscape(lang('all_filter')) ?></option>
        <?php foreach (AuditLog::ENTITIES as $entity): ?>
          <option value="<?= $entity ?>"<?= ($auditFilters['entity_type'] ?? null) === $entity ? ' selected' : '' ?>><?= $adminEscape(lang('audit_entity_' . $entity)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>
      <span><?= $adminEscape(lang('branch_label')) ?></span>
      <input name="branch_id" type="number" min="1" max="2147483647" list="audit-branches" value="<?= $auditFilters['branch_id'] ?? '' ?>">
      <datalist id="audit-branches">
        <?php foreach ($auditBranches as $branch): ?>
          <option value="<?= (int)$branch['id'] ?>"><?= $adminEscape(Branch::label($branch)) ?></option>
        <?php endforeach; ?>
      </datalist>
    </label>
    <button class="btn-submit" type="submit"><?= $adminEscape(lang('category_apply_filter')) ?></button>
  </form>
  <div class="table-responsive" tabindex="0" role="region" aria-label="<?= $adminEscape(lang('menu_audit_logs')) ?>">
    <table>
      <thead><tr>
        <?php foreach (['audit_time', 'audit_actor', 'audit_action', 'audit_entity', 'branch_label', 'audit_details', 'audit_ip'] as $label): ?>
          <th scope="col"><?= $adminEscape(lang($label)) ?></th>
        <?php endforeach; ?>
      </tr></thead>
      <tbody>
        <?php foreach ($audit['rows'] as $entry): ?>
          <tr>
            <td><bdi><?= $adminEscape($entry['created_at']) ?></bdi></td>
            <td><bdi><?= $adminEscape($entry['actor_name']) ?></bdi><br><bdi><?= $adminEscape($entry['actor_email']) ?></bdi></td>
            <td><bdi><?= $adminEscape($entry['action']) ?></bdi></td>
            <td><?= $adminEscape(lang('audit_entity_' . $entry['entity_type'])) ?> <bdi><?= $entry['entity_id'] === null ? '' : (int)$entry['entity_id'] ?></bdi></td>
            <td><?= $entry['branch_id'] === null ? '—' : (int)$entry['branch_id'] ?></td>
            <td class="table-text"><bdi><?= $adminEscape($entry['details'] ?? '—') ?></bdi></td>
            <td><bdi><?= $adminEscape($entry['ip_address']) ?></bdi></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$audit['rows']): ?><tr><td colspan="7"><?= $adminEscape(lang('audit_empty')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($audit['pages'] > 1): ?>
    <nav class="branch-actions" aria-label="<?= $adminEscape(lang('menu_audit_logs')) ?>">
      <?php if ($audit['page'] > 1): ?><a class="btn-update" href="?<?= $adminEscape(http_build_query($auditFilters + ['page' => $audit['page'] - 1])) ?>"><?= $adminEscape(lang('audit_previous')) ?></a><?php endif; ?>
      <bdi><?= (int)$audit['page'] ?> / <?= (int)$audit['pages'] ?></bdi>
      <?php if ($audit['page'] < $audit['pages']): ?><a class="btn-update" href="?<?= $adminEscape(http_build_query($auditFilters + ['page' => $audit['page'] + 1])) ?>"><?= $adminEscape(lang('audit_next')) ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
