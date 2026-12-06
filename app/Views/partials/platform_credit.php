<?php if (!Setting::isFeatureEnabled('white_label')): ?>
  <?php $platformCredit = Plan::upgradeContact(); ?>
  <div class="platform-credit">
    <?= htmlspecialchars(lang('platform_powered_by')) ?>
    <?php $platformLabel = htmlspecialchars($platformCredit['name'] ?: lang('platform_default_name')); ?>
    <?php if ($platformCredit['url'] !== ''): ?>
      <a href="<?= htmlspecialchars($platformCredit['url']) ?>" target="_blank" rel="noopener noreferrer"><bdi><?= $platformLabel ?></bdi></a>
    <?php else: ?>
      <bdi><?= $platformLabel ?></bdi>
    <?php endif; ?>
  </div>
<?php endif; ?>
