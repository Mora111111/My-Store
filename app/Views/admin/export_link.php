<?php if (Plan::hasFeature('data_export')): ?>
  <a class="btn-update" data-export-link href="<?= $adminEscape($exportUrl) ?>">
    <i class="fa-solid fa-file-csv" aria-hidden="true"></i> <?= $adminEscape(lang('export_csv')) ?>
  </a>
<?php elseif ($fullAdmin): ?>
  <a class="plan-lock-badge" href="<?= Plan::upgradePath('data_export') ?>">
    <i class="fa-solid fa-lock" aria-hidden="true"></i> <?= $adminEscape(lang('export_csv')) ?>
  </a>
<?php endif; ?>
