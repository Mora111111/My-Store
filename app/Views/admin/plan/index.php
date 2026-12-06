<?php
$tierLabel = static fn(string $tier): string => lang('plan_tier_' . $tier);
$limitLabel = static fn(?int $limit): string => $limit === null ? lang('plan_unlimited') : (string)$limit;
$contactIcons = ['url' => 'fa-solid fa-arrow-up-right-from-square', 'whatsapp' => 'fa-brands fa-whatsapp', 'email' => 'fa-regular fa-envelope', 'phone' => 'fa-solid fa-phone'];
$hasContact = (bool)array_filter(array_intersect_key($contact, $contactIcons));
$higherTiers = array_slice($tiers, array_search($activeTier, array_keys($tiers), true) + 1, null, true);
$storeName = Setting::getStoreName($currentLang);
$upgradeLink = static fn(string $tier): string => Plan::whatsappUpgradeLink($contact['whatsapp'],
    sprintf(lang('plan_message_upgrade'), $storeName, $tierLabel($activeTier), $tierLabel($tier)));
$capacityTier = static function (string $resource, int $limit) use ($higherTiers): ?string {
    foreach ($higherTiers as $tier => $definition) {
        $next = $definition['limits'][$resource];
        if ($next === null || $next > $limit) {
            return $tier;
        }
    }
    return null;
};
$groups = Plan::showcaseGroups();
$groupResources = ['catalog' => ['products', 'categories'], 'retail' => ['admins', 'branches']];
$allProFeatures = $activeTier === 'pro' && !in_array(false, array_map(Plan::hasFeature(...), $tiers['pro']['features']), true);
?>
<div class="plan-page">
  <?php if ($spotlight !== null): ?>
    <?php require APP_DIR . '/Views/admin/plan/spotlight.php'; ?>
  <?php endif; ?>
  <?php if (!empty($subscription['has_expiry'])): ?>
    <section class="card plan-overview" aria-labelledby="subscription-status">
      <header class="plan-section-heading">
        <div>
          <p><?= $adminEscape(lang('subscription_status')) ?></p>
          <h2 id="subscription-status"><?= $adminEscape(lang('subscription_' . $subscription['state'])) ?></h2>
        </div>
      </header>
      <dl class="subscription-details">
        <div><dt><?= $adminEscape(lang('subscription_expiry')) ?></dt><dd><bdi><?= $adminEscape($subscription['expires_at']) ?></bdi></dd></div>
        <div><dt><?= $adminEscape(lang('subscription_days_left')) ?></dt><dd><bdi><?= $subscription['days_remaining'] ?></bdi></dd></div>
        <?php if ($subscription['state'] === 'grace'): ?>
          <div><dt><?= $adminEscape(lang('subscription_grace_end')) ?></dt><dd><bdi><?= $adminEscape($subscription['grace_until']) ?></bdi></dd></div>
        <?php endif; ?>
      </dl>
    </section>
  <?php endif; ?>
  <section class="card plan-overview" aria-labelledby="plan-current-title">
    <header class="plan-section-heading">
      <div>
        <p><?= $adminEscape(lang('plan_current')) ?></p>
        <h2 id="plan-current-title"><?= $adminEscape($tierLabel($activeTier)) ?></h2>
      </div>
      <a href="#plan-comparison" class="btn-update"><?= $adminEscape(lang('plan_compare')) ?></a>
    </header>
    <div class="plan-usage-grid">
      <?php foreach ($usage as $resource => ['count' => $count, 'limit' => $limit, 'reached' => $reached]): ?>
        <?php $near = $limit !== null && !$reached && $count / $limit >= .8; ?>
        <div class="plan-usage-item<?= $reached ? ' plan-usage-reached' : ($near ? ' plan-usage-near' : '') ?>">
          <h3 id="plan-usage-<?= $resource ?>"><?= $adminEscape(lang('plan_resource_' . $resource)) ?></h3>
          <?php if ($limit === null): ?>
            <p><bdi><?= $count ?></bdi><span class="plan-usage-unlimited"><?= $adminEscape($limitLabel($limit)) ?></span></p>
          <?php else: ?>
            <p><bdi dir="ltr"><?= $count ?> / <?= $limit ?></bdi></p>
            <meter min="0" max="<?= $limit ?>" value="<?= min($count, $limit) ?>" aria-labelledby="plan-usage-<?= $resource ?>"></meter>
            <?php if ($near || $reached): ?>
              <?php
              $nextTier = $capacityTier($resource, $limit);
              $capacityLink = $nextTier === null ? '#plan-upgrade'
                  : ($reached ? $upgradeLink($nextTier) : '#plan-tier-' . $nextTier);
              ?>
              <small class="plan-usage-nudge">
                <?= $adminEscape(lang($reached ? 'plan_quota_full' : ($nextTier ? 'plan_quota_near' : 'plan_quota_near_contact'))) ?>
                <a href="<?= $adminEscape($capacityLink) ?>"><?= $adminEscape($nextTier && !$reached ? $tierLabel($nextTier) : lang('plan_upgrade_action')) ?></a>
              </small>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="plan-tier-grid">
    <?php foreach ($tiers as $tier => $definition): ?>
      <?php [$price, $cycle] = Plan::pricing($tier); ?>
      <section id="plan-tier-<?= $tier ?>" class="card plan-tier-card plan-tier-<?= $tier ?>" aria-labelledby="plan-tier-name-<?= $tier ?>">
        <div class="plan-tier-labels">
          <span><?= $adminEscape(lang('plan_badge_' . $tier)) ?></span>
          <?php if ($tier === $activeTier): ?><span class="plan-tier-current"><?= $adminEscape(lang('plan_current')) ?></span><?php endif; ?>
        </div>
        <h2 id="plan-tier-name-<?= $tier ?>"><?= $adminEscape($tierLabel($tier)) ?></h2>
        <p class="plan-tier-price<?= $price === '' ? ' plan-tier-price-contact' : '' ?>">
          <strong><bdi><?= $adminEscape($price === '' ? lang('plan_price_contact') : $price) ?></bdi></strong>
          <?php if ($price !== '' && $cycle !== ''): ?><small><bdi><?= $adminEscape($cycle) ?></bdi></small><?php endif; ?>
        </p>
        <p class="plan-tier-value"><?= $adminEscape(lang('plan_value_' . $tier)) ?></p>
        <dl class="plan-tier-limits">
          <?php foreach ($definition['limits'] as $resource => $limit): ?>
            <div><dt><?= $adminEscape(lang('plan_resource_' . $resource)) ?></dt><dd><bdi><?= $adminEscape($limitLabel($limit)) ?></bdi></dd></div>
          <?php endforeach; ?>
        </dl>
        <?php if (isset($higherTiers[$tier])): ?>
          <a class="<?= $tier === 'growth' ? 'btn-submit' : 'btn-update' ?>" href="<?= $adminEscape($upgradeLink($tier)) ?>"><?= $adminEscape(lang('plan_upgrade_action')) ?> <i class="fa-solid fa-arrow-up" aria-hidden="true"></i></a>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>

  <section class="card plan-comparison" id="plan-comparison" aria-labelledby="plan-comparison-title">
    <div class="plan-section-heading">
      <h2 id="plan-comparison-title"><?= $adminEscape(lang('plan_compare')) ?></h2>
      <div class="plan-comparison-filters" hidden>
        <button type="button" class="btn-update" data-plan-view="all" aria-pressed="true" aria-controls="plan-comparison-table"><?= $adminEscape(lang('plan_all_features')) ?></button>
        <button type="button" class="btn-update" data-plan-view="gains" aria-pressed="false" aria-controls="plan-comparison-table"><?= $adminEscape(lang('plan_gains_only')) ?></button>
      </div>
    </div>
    <p class="plan-comparison-note"><?= $adminEscape(lang('plan_comparison_limits_note')) ?></p>
    <p class="plan-comparison-note" data-plan-note="<?= $activeTier === 'pro' ? 'pro' : 'empty' ?>" role="status" hidden>
      <?= $adminEscape(lang($activeTier === 'pro' ? ($allProFeatures ? 'plan_gains_pro' : 'plan_gains_pro_restricted') : 'plan_gains_empty')) ?>
    </p>
    <div class="table-responsive" tabindex="0">
      <table id="plan-comparison-table">
        <thead>
          <tr>
            <th scope="col"><?= $adminEscape(lang('plan_capabilities')) ?></th>
            <?php foreach ($tiers as $tier => $definition): ?>
              <th scope="col"<?= $tier === $activeTier ? ' class="plan-selected"' : '' ?>>
                <?= $adminEscape($tierLabel($tier)) ?>
                <?php if ($tier === $activeTier): ?><span><?= $adminEscape(lang('plan_current_short')) ?></span><?php endif; ?>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <?php foreach ($groups as $group => $features): ?>
          <tbody data-plan-group>
            <tr class="plan-group-heading"><th scope="rowgroup" colspan="4"><?= $adminEscape(lang('plan_group_' . $group)) ?></th></tr>
            <?php
            $rows = $group === 'catalog' ? ['plan_essentials' => ['essentials', '', false]] : [];
            foreach ($groupResources[$group] ?? [] as $resource) {
                $limit = $usage[$resource]['limit'];
                $gain = $activeTier === 'pro'
                    ? $tiers['growth']['limits'][$resource] !== $tiers['pro']['limits'][$resource]
                    : $limit !== null && $capacityTier($resource, $limit) !== null;
                $rows['plan_resource_' . $resource] = ['quota', $resource, $gain];
            }
            foreach (array_keys($features) as $key) {
                $gain = $activeTier === 'pro' ? Plan::requiredTier($key) === 'pro' : !Plan::hasFeature($key);
                $rows['plan_feature_' . $key] = ['feature', $key, $gain];
            }
            ?>
            <?php foreach ($rows as $label => [$type, $key, $gain]): ?>
              <tr data-plan-gain="<?= $gain ? 'true' : 'false' ?>">
                <th scope="row">
                  <?= $adminEscape(lang($label)) ?>
                  <?php if ($type === 'essentials' || in_array($key, ['shipping_labels', 'returns_refunds'], true)): ?>
                    <span><?= $adminEscape(lang($type === 'essentials' ? 'plan_essentials_desc' : 'plan_description_' . $key)) ?></span>
                  <?php endif; ?>
                </th>
                <?php foreach ($tiers as $tier => $definition): ?>
                  <td<?= $tier === $activeTier ? ' class="plan-selected"' : '' ?>>
                    <?php if ($type === 'quota'): ?>
                      <?= $adminEscape($limitLabel($definition['limits'][$key])) ?>
                    <?php else: ?>
                      <?php $included = $type === 'essentials' || in_array($key, $definition['features'], true); ?>
                      <i class="fa-solid <?= $included ? 'fa-check' : 'fa-minus' ?>" role="img" aria-label="<?= $adminEscape(lang($included ? 'plan_included' : 'plan_not_included')) ?>"></i>
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        <?php endforeach; ?>
      </table>
    </div>
  </section>

  <section class="card plan-upgrade" id="plan-upgrade" aria-labelledby="plan-upgrade-title">
    <div>
      <h2 id="plan-upgrade-title"><?= $adminEscape(lang('plan_upgrade')) ?></h2>
      <p><?= $adminEscape($hasContact && $contact['name'] !== ''
          ? sprintf(lang('plan_contact_platform'), $contact['name'])
          : lang($hasContact ? 'plan_contact_available' : 'plan_contact_owner')) ?></p>
    </div>
    <?php if ($hasContact): ?>
      <div class="plan-contact-actions">
        <?php foreach ($contactIcons as $channel => $icon): ?>
          <?php if ($contact[$channel] !== ''): ?>
            <a class="<?= $channel === 'url' ? 'btn-submit' : 'btn-update' ?>" href="<?= $adminEscape($contact[$channel]) ?>">
              <i class="<?= $icon ?>" aria-hidden="true"></i> <?= $adminEscape(lang('plan_contact_' . $channel)) ?>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
