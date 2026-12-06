<?php
$requiredTier = $spotlight['tier'];
$featureName = lang('plan_feature_' . $feature);
$preview = $spotlight['preview'];
$previewLabel = static fn(string $key): string => $adminEscape(lang('plan_preview_' . $key));
$previewIcons = [
    'pos' => 'cash-register', 'finance' => 'chart-column', 'coupons' => 'ticket', 'variants' => 'swatchbook',
    'branches' => 'code-branch', 'paymob' => 'credit-card', 'returns' => 'rotate-left', 'shipping' => 'truck',
    'marketing' => 'bullhorn', 'audit' => 'clipboard-list', 'branding' => 'palette', 'staff' => 'users',
    'import_export' => 'file-csv',
];
$previewRows = [
    'branches' => ['main' => 'location-dot', 'second' => 'store'],
    'paymob' => ['card' => 'credit-card', 'wallet' => 'wallet'],
    'returns' => ['approved' => 'circle-check'],
    'shipping' => ['ready' => 'box'],
    'audit' => ['activity' => 'clock'],
    'staff' => ['staff' => 'user-group'],
];
$featureMessage = $disabledForStore
    ? sprintf(lang('plan_message_enable'), $storeName, $featureName)
    : sprintf(lang('plan_message_feature'), $storeName, $tierLabel($activeTier), $tierLabel($requiredTier), $featureName);
?>
<section class="card plan-hero plan-spotlight" aria-labelledby="plan-feature-title">
  <div class="plan-spotlight-copy">
    <div class="plan-spotlight-meta">
      <span class="plan-spotlight-feature"><?= $adminEscape($featureName) ?></span>
      <span class="plan-lock-badge">
        <i class="fa-solid <?= $lockedFeature === null ? 'fa-check' : 'fa-lock' ?>" aria-hidden="true"></i><?= $adminEscape($tierLabel($requiredTier)) ?>
      </span>
    </div>
    <h2 id="plan-feature-title"><?= $adminEscape($spotlight['headline']) ?></h2>
    <ul>
      <?php foreach ($spotlight['benefits'] as $benefit): ?>
        <li><i class="fa-solid fa-check" aria-hidden="true"></i><?= $adminEscape($benefit) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($lockedFeature !== null): ?>
      <?php if ($disabledForStore): ?><p><?= $adminEscape(lang('plan_disabled_for_store')) ?></p><?php endif; ?>
      <a class="btn-submit" href="<?= $adminEscape(Plan::whatsappUpgradeLink($contact['whatsapp'], $featureMessage)) ?>">
        <i class="<?= $contact['whatsapp'] === '' ? 'fa-solid fa-arrow-up' : 'fa-brands fa-whatsapp' ?>" aria-hidden="true"></i>
        <?= $adminEscape(lang($disabledForStore ? 'plan_enable_request' : 'plan_upgrade_unlock')) ?>
      </a>
    <?php else: ?>
      <p class="plan-spotlight-included"><?= $adminEscape(lang('plan_included_current')) ?></p>
    <?php endif; ?>
  </div>

  <figure class="plan-preview<?= $lockedFeature === null ? '' : ' plan-preview-locked' ?>" data-plan-preview="<?= $preview ?>">
    <figcaption><i class="fa-solid fa-<?= $previewIcons[$preview] ?>" aria-hidden="true"></i><?= $adminEscape(lang('plan_preview')) ?></figcaption>
    <div class="plan-preview-window">
      <?php if ($preview === 'pos'): ?>
        <strong><?= $previewLabel('sale') ?></strong>
        <div class="plan-preview-line"><span><?= $previewLabel('item') ?> × 2</span><bdi>240.00</bdi></div>
        <div class="plan-preview-line"><span><?= $previewLabel('item') ?> × 1</span><bdi>110.00</bdi></div>
        <div class="plan-preview-line plan-preview-total"><strong><?= $previewLabel('total') ?></strong><bdi>350.00</bdi></div>
      <?php elseif ($preview === 'finance'): ?>
        <div class="plan-preview-line"><strong><?= $adminEscape($featureName) ?></strong><bdi>+18%</bdi></div>
        <div class="plan-preview-bars" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>
      <?php elseif ($preview === 'coupons'): ?>
        <div class="plan-preview-ticket"><strong><bdi>15%</bdi></strong><bdi>WELCOME15</bdi></div>
      <?php elseif ($preview === 'variants'): ?>
        <strong><?= $adminEscape($featureName) ?></strong>
        <div class="plan-preview-swatches" aria-hidden="true"><span></span><span></span><span></span></div>
        <div class="plan-preview-sizes" dir="ltr" aria-hidden="true"><span>S</span><span>M</span><span>L</span></div>
      <?php elseif (isset($previewRows[$preview])): ?>
        <strong><?= $preview === 'paymob' ? 'Paymob' : $adminEscape($featureName) ?></strong>
        <?php foreach ($previewRows[$preview] as $label => $icon): ?>
          <div class="plan-preview-option">
            <i class="fa-solid fa-<?= $icon ?>" aria-hidden="true"></i><?= $previewLabel($label) ?>
            <?php if ($preview === 'branches' && $label === 'main'): ?><i class="fa-solid fa-check" aria-hidden="true"></i><?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php elseif ($preview === 'import_export'): ?>
        <strong><?= $adminEscape($featureName) ?></strong>
        <div class="plan-preview-option"><i class="fa-solid fa-file-csv" aria-hidden="true"></i><bdi>catalog.csv</bdi><i class="fa-solid fa-check" aria-hidden="true"></i></div>
        <div class="plan-preview-skeleton" aria-hidden="true"><span></span><span></span></div>
      <?php else: ?>
        <div class="plan-preview-banner">
          <i class="fa-solid fa-<?= $previewIcons[$preview] ?>" aria-hidden="true"></i><strong><?= $adminEscape($featureName) ?></strong>
        </div>
        <div class="plan-preview-skeleton" aria-hidden="true"><span></span><span></span><span></span></div>
      <?php endif; ?>
    </div>
  </figure>
</section>
