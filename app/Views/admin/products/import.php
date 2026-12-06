<section class="card">
  <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; justify-content:space-between;">
    <a class="btn-update" href="/admin/products"><i class="fa-solid fa-box-open" aria-hidden="true"></i> <?= $adminEscape(lang('plan_resource_products')) ?></a>
    <a class="btn-update" href="/admin/products/import/template"><i class="fa-solid fa-download" aria-hidden="true"></i> <?= $adminEscape(lang('import_template')) ?></a>
  </div>
  <?php if ($error !== null): ?>
    <p role="alert" class="badge badge-warning" style="margin-block:12px;"><?= $adminEscape(lang($error)) ?></p>
  <?php endif; ?>
  <form method="post" action="/admin/products/import/preview" enctype="multipart/form-data" style="margin-top:18px;">
    <?= CSRF::getField() ?>
    <div class="form_row">
      <label for="import-csv-file"><?= $adminEscape(lang('import_file')) ?></label>
      <input id="import-csv-file" name="csv_file" type="file" accept=".csv" aria-describedby="import-csv-limit" required style="max-width:100%;">
      <p id="import-csv-limit"><?= $adminEscape(lang('import_file_limit')) ?></p>
    </div>
    <button class="btn-submit" type="submit"><?= $adminEscape(lang('import_preview')) ?></button>
  </form>
</section>

<?php if ($rows): ?>
  <?php $overQuota = $remaining !== null && $validCount > $remaining; ?>
  <section class="card">
    <h2><?= $adminEscape(lang('import_preview')) ?></h2>
    <p role="status"><?= $adminEscape(sprintf(lang('import_preview_summary'), $validCount, count($rows) - $validCount)) ?></p>
    <?php if ($remaining !== null): ?>
      <p><?= $adminEscape(sprintf(lang('import_remaining'), $remaining)) ?></p>
    <?php endif; ?>
    <?php if ($overQuota): ?>
      <p role="alert" class="badge badge-warning"><?= $adminEscape(lang('plan_quota_reached')) ?></p>
    <?php endif; ?>
    <div class="table-responsive" tabindex="0">
      <table style="width:100%;">
        <thead>
          <tr>
            <th scope="col"><?= $adminEscape(lang('import_row')) ?></th>
            <th scope="col"><?= $adminEscape(lang('col_product_name')) ?></th>
            <th scope="col"><?= $adminEscape(lang('lbl_status')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td><?= $row['line'] ?></td>
              <td class="table-text"><?= $adminEscape($row['title']) ?></td>
              <td class="table-text">
                <?php if (!$row['errors']): ?>
                  <span class="badge badge-success"><?= $adminEscape(lang('import_valid')) ?></span>
                <?php else: ?>
                  <ul style="padding-inline-start:18px;">
                    <?php foreach ($row['errors'] as $field => $reason): ?>
                      <li><?= $adminEscape(lang($reason)) ?><?php if (is_string($field)): ?> <bdi><?= $adminEscape($field) ?></bdi><?php endif; ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($token !== ''): ?>
      <form method="post" action="/admin/products/import/commit" style="margin-top:16px;">
        <?= CSRF::getField() ?>
        <input type="hidden" name="preview_token" value="<?= $adminEscape($token) ?>">
        <button class="btn-submit" type="submit"<?= $overQuota ? ' disabled' : '' ?>><?= $adminEscape(sprintf(lang('import_commit'), $validCount)) ?></button>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>
