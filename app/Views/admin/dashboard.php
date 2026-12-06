<?php
$dashboardMetrics = [
    'primary' => [
        ['/admin/orders', 'purchase_orders', $ordersCount],
        ['/admin/orders', 'admin_pending_orders', $pendingOrdersCount, 'fa-bell', 'c-notifs'],
        ['/admin/products', 'total_products', $productsCount, 'fa-boxes-stacked'],
        ['/admin/finance', 'total_revenue', $totalRevenue === null ? null : Money::formatNumber($totalRevenue), 'fa-sack-dollar', 'c-revenue', lang('currency_egp')],
    ],
    'secondary' => [
        ['/admin/categories', 'active_categories', $categoriesCount],
        ['/admin/messages', 'menu_messages', $messagesCount],
        ['/admin/users', 'dashboard_users', $usersCount],
        ['/admin/coupons', 'dashboard_active_coupons', $activeCouponsCount],
        ['/admin/comments', 'customer_comments', $commentsCount],
        ['/admin/online-visitors', 'menu_visitors', $onlineUsersCount],
    ],
];

$dashboardActions = [
    '/admin/products' => 'admin_quick_products',
    '/admin/orders' => 'admin_quick_orders',
    '/admin/categories' => null,
    '/admin/messages' => null,
    '/admin/settings' => 'admin_quick_settings',
    '/admin/coupons' => 'admin_quick_coupons',
];
if (AdminAccess::canAccessModule('pos')) {
    $dashboardActions['/admin/pos'] = 'pos_menu';
}
if (!$fullAdmin) {
    $dashboardMetrics = ['scoped' => array_merge(...array_values($dashboardMetrics))];
    $dashboardActions = array_filter($dashboardActions, AdminAccess::showsRoute(...), ARRAY_FILTER_USE_KEY);
}
?>
<?php $onboardingCompleted = count(array_filter(array_column($onboardingSteps, 2))); ?>
<?php if ($fullAdmin && $onboardingDismissed === true): ?>
  <div class="onboarding-restore">
    <?= CSRF::action('/admin/onboarding/dismiss', '<i class="fa-solid fa-list-check" aria-hidden="true"></i>' . $adminEscape(lang('onboarding_restore')), 'btn-update', ['restore' => '1']) ?>
  </div>
<?php elseif ($onboardingSteps && ($onboardingDismissed === false || $onboardingCompleted < count($onboardingSteps))): ?>
  <section class="card onboarding-card" aria-labelledby="onboarding-title">
    <header>
      <div>
        <h2 id="onboarding-title"><?= $adminEscape(lang('onboarding_title')) ?></h2>
        <progress max="<?= count($onboardingSteps) ?>" value="<?= $onboardingCompleted ?>" aria-labelledby="onboarding-title"></progress>
        <bdi><?= $onboardingCompleted ?> / <?= count($onboardingSteps) ?></bdi>
      </div>
      <?= CSRF::action('/admin/onboarding/dismiss', $adminEscape(lang('onboarding_dismiss')), 'btn-update') ?>
    </header>
    <ul>
      <?php foreach ($onboardingSteps as [$label, $url, $complete]): ?>
        <li class="<?= $complete ? 'onboarding-complete' : '' ?>">
          <a href="<?= $adminEscape($url) ?>">
            <i class="<?= $complete ? 'fa-solid fa-circle-check' : 'fa-regular fa-circle' ?>" aria-hidden="true"></i>
            <?= $adminEscape(lang($label)) ?>
            <span class="onboarding-state"><?= $adminEscape(lang($complete ? 'onboarding_complete' : 'onboarding_pending')) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
<?php if (!$dashboardActions && !array_filter($dashboardMetrics['scoped'] ?? [], static fn(array $metric): bool => AdminAccess::showsRoute($metric[0]))): ?>
  <section class="card"><p><?= $adminEscape(lang('staff_no_modules')) ?></p></section>
<?php endif; ?>
<?php foreach ($dashboardMetrics as $group => $metrics): ?>
  <div class="stats-grid-beautiful dashboard-kpis dashboard-kpis-<?= $group ?>">
    <?php foreach ($metrics as $metric): ?>
      <?php
      [$path, $label, $value] = $metric;
      $icon = $metric[3] ?? $adminNavLinks[$path][0];
      $variant = $metric[4] ?? '';
      $currency = $metric[5] ?? null;
      $allowed = AdminAccess::can(AdminAccess::routePermission($path));
      $locked = $allowed ? $lockedAdminFeature($path) : null;
      $destination = $allowed ? ($locked === null ? $path : ($fullAdmin ? Plan::upgradePath($locked) : null)) : null;
      $tag = $destination === null ? 'div' : 'a';
      ?>
      <<?= $tag ?> class="b-card dashboard-kpi <?= $variant ?>"<?php if ($destination !== null): ?> href="<?= $adminEscape($destination) ?>"<?php endif; ?>>
        <span class="b-icon-wrapper"><i class="fa-solid <?= $icon ?>" aria-hidden="true"></i></span>
        <h3><?= $adminEscape(lang($label)) ?></h3>
        <?php if ($locked !== null): ?>
          <span class="plan-lock-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i><?= $adminEscape(lang('plan_locked')) ?></span>
        <?php elseif ($allowed && $value !== null): ?>
          <p><bdi dir="ltr"><?= $value ?></bdi><?php if ($currency !== null): ?> <small><?= $adminEscape($currency) ?></small><?php endif; ?></p>
        <?php else: ?>
          <span aria-label="<?= $adminEscape(lang('staff_forbidden_title')) ?>">—</span>
        <?php endif; ?>
      </<?= $tag ?>>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<?php if ($dashboardActions): ?>
<section class="card dashboard-actions" aria-labelledby="dashboard-actions-title">
  <h2 id="dashboard-actions-title"><?= $adminEscape(lang('admin_quick_actions')) ?></h2>
  <ul>
    <?php foreach ($dashboardActions as $path => $label): ?>
      <?php
      [$icon, $navLabel] = $adminNavLinks[$path];
      $locked = $lockedAdminFeature($path);
      ?>
      <li>
        <a href="<?= $adminEscape($locked === null ? $path : Plan::upgradePath($locked)) ?>" class="dashboard-action">
          <span class="icon-wrapper-modern"><i class="fa-solid <?= $icon ?>" aria-hidden="true"></i></span>
          <span><?= $adminEscape(lang($label ?? $navLabel)) ?></span>
          <?php if ($locked === null): ?>
            <i class="fa-solid fa-chevron-right dashboard-action-arrow" aria-hidden="true"></i>
          <?php else: ?>
            <span class="plan-lock-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i><?= $adminEscape(lang('plan_locked')) ?></span>
          <?php endif; ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
