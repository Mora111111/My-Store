<?php
$demoTier = Plan::current();
$demoWarning = Plan::demoExpiry() === 'warning';
?>
<aside class="card plan-simulator" aria-label="<?= $adminEscape(lang('plan_demo_title')) ?>">
  <strong><i class="fa-solid fa-flask" aria-hidden="true"></i> <?= $adminEscape(lang('plan_demo_title')) ?></strong>
  <small><?= $adminEscape(lang('plan_demo_session_note')) ?></small>
  <form method="post" action="<?= Plan::DEMO_PATH ?>" class="plan-simulator-controls">
    <?= CSRF::getField() ?>
    <input type="hidden" name="return_to" value="<?= $adminEscape(RequestContext::localPath($_SERVER['REQUEST_URI'] ?? '/admin')) ?>">
    <?php foreach (array_keys(Plan::allTiers()) as $demoOption): ?>
      <button type="submit" name="choice" value="<?= $demoOption ?>" class="btn-update" aria-pressed="<?= $demoTier === $demoOption ? 'true' : 'false' ?>"><?= $adminEscape(lang('plan_tier_' . $demoOption)) ?></button>
    <?php endforeach; ?>
    <button type="submit" name="choice" value="warning" class="btn-update" aria-pressed="<?= $demoWarning ? 'true' : 'false' ?>"><?= $adminEscape(lang('plan_demo_warning')) ?></button>
    <button type="submit" name="choice" value="expired" class="btn-update"><?= $adminEscape(lang('plan_demo_expired')) ?></button>
  </form>
</aside>
