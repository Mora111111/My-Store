<?php if (AdminAccess::isFullAdmin()): ?>
  <a class="plan-lock-badge" href="<?= Plan::upgradePath('ai_tools') ?>">
    <i class="fa-solid fa-lock" aria-hidden="true"></i> <?= htmlspecialchars(lang('plan_feature_ai_tools')) ?>
  </a>
<?php else: ?>
  <span class="plan-lock-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?= htmlspecialchars(lang('plan_feature_ai_tools')) ?></span>
<?php endif; ?>
