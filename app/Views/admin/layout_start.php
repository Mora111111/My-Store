<!DOCTYPE html>
<?php
$currentLang = Setting::locale();
$pageDir = $currentLang === 'en' ? 'ltr' : 'rtl';
$currentUri = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH), '/');
$fullAdmin = AdminAccess::isFullAdmin();
$subscription = $fullAdmin ? Plan::subscriptionInfo() : null;
$showStockAlerts = AdminAccess::canAccessModule('products');
if ($showStockAlerts) {
    $outOfStockCount ??= (new Product())->countOutOfStock(AdminAccess::branchId());
}
$posPath = AdminAccess::can('pos') ? '/admin/pos' : '/admin/sales-ledger';
$adminGroups = [
    'admin_nav_overview' => [
        '/admin' => ['fa-gauge', 'dashboard'],
    ],
    'admin_nav_store' => [
        '/admin/categories' => ['fa-layer-group', 'menu_categories'],
        '/admin/products' => ['fa-box-open', 'menu_products'],
        '/admin/orders' => ['fa-cart-shopping', 'menu_orders'],
        '/admin/customization' => ['fa-sliders', 'menu_customization'],
        '/admin/coupons' => ['fa-tags', 'menu_coupons'],
        '/admin/finance' => ['fa-chart-line', 'menu_finance'],
        $posPath => ['fa-cash-register', 'plan_feature_pos_accounting'],
        '/admin/branches' => ['fa-code-branch', 'menu_branches'],
    ],
    'admin_nav_customers' => [
        '/admin/out-of-stock' => ['fa-bell', 'order_notifications'],
        '/admin/messages' => ['fa-envelope', 'menu_messages'],
        '/admin/users' => ['fa-users', 'menu_users'],
        '/admin/comments' => ['fa-comments', 'menu_comments'],
        '/admin/online-visitors' => ['fa-globe', 'menu_visitors'],
    ],
    'admin_nav_system' => [
        '/admin/settings' => ['fa-gear', 'menu_settings'],
        '/admin/audit-logs' => ['fa-clipboard-list', 'menu_audit_logs'],
    ],
];
$adminTitles = [
    '/admin/products/edit' => 'title_edit_product',
    '/admin/out-of-stock' => 'out_of_stock_title',
    '/admin/coupons' => 'manage_coupons',
    '/admin/finance' => 'finance_title',
    '/admin/settings' => 'title_site_settings',
];
$adminNavLinks = array_merge(...array_values($adminGroups));
$planPath = Plan::upgradePath();
$routeSegments = explode('/', $currentUri);
$activeAdminPath = '/admin' . (isset($routeSegments[2]) ? '/' . $routeSegments[2] : '');
$activeAdminPath = match ($activeAdminPath) {
    '/admin/returns' => empty($returnsPosContext) && AdminAccess::can('orders') ? '/admin/orders' : $posPath,
    '/admin/pos', '/admin/shifts', '/admin/sales-ledger' => $posPath,
    '/admin/export' => ($routeSegments[3] ?? '') === 'sales-ledger' ? $posPath : '/admin/' . ($routeSegments[3] ?? ''),
    '/admin/onboarding' => '/admin',
    default => $activeAdminPath,
};
if (($activeAdminPath !== $planPath && !isset($adminNavLinks[$activeAdminPath]))
    || !AdminAccess::showsRoute($activeAdminPath)
    || ($activeAdminPath === '/admin/customization' && !$fullAdmin && !Plan::hasFeature('product_variants'))) {
    $activeAdminPath = '/admin';
}
$adminTitleKey = isset($adminPageTitleOnly) ? null : (isset($activeTier) ? 'plan_title' : ($adminTitles[$currentUri] ?? $adminNavLinks[$currentUri][1] ?? null));
$adminTitle = $adminTitleKey === null ? ($pageTitle ?? lang('admin_default_title')) : lang($adminTitleKey);
$adminName = trim((string)Session::get('user_name'));
$adminEscape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$lockedAdminFeature = static function (string $path): ?string {
    $feature = Plan::adminFeature($path);
    return $feature !== null && !Plan::hasFeature($feature) ? $feature : null;
};
$quotaNotice = Session::get('plan_quota_notice');
if (is_array($quotaNotice) && $quotaNotice['path'] === $currentUri) {
    Session::remove('plan_quota_notice');
} else {
    $quotaNotice = null;
}
?>
<html lang="<?= $currentLang ?>" dir="<?= $pageDir ?>" style="--admin-primary: <?= $adminEscape(Setting::getPrimaryColor()) ?>">
<head>
  <script src="<?= Asset::url('/Js/number-format.js') ?>"></script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= CSRF::generate() ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/all.min.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/admin.css') ?>">
  <script>window.STORE_IMAGE_HOSTS = <?= json_encode(Product::allowedImageHosts(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
  <link rel="icon" href="<?= $adminEscape(Setting::getFaviconUrl()) ?>">
  <title><?= $adminEscape($adminTitle) ?> · <?= $adminEscape(lang('admin_title')) ?></title>
</head>
<body>
  <aside class="sidebar" id="admin-sidebar" tabindex="0" aria-label="<?= $adminEscape(lang('admin_navigation')) ?>">
    <div class="sidebar-brand">
      <a href="/admin" class="sidebar-brand-link">
        <span class="sidebar-logo"><img src="<?= $adminEscape(Setting::getLogoUrl()) ?>" alt="" width="44" height="44"></span>
        <bdi><?= $adminEscape(Setting::getStoreName($currentLang)) ?></bdi>
      </a>
      <button type="button" class="admin-sidebar-close admin-icon-btn" id="admin-sidebar-close" aria-label="<?= $adminEscape(lang('admin_menu_close')) ?>">
        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
      </button>
    </div>
    <nav class="sidebar-navigation" aria-label="<?= $adminEscape(lang('admin_navigation')) ?>">
      <?php foreach ($adminGroups as $group => $adminLinks): ?>
        <?php
        $adminLinks = array_filter($adminLinks, AdminAccess::showsRoute(...), ARRAY_FILTER_USE_KEY);
        if (!$adminLinks) {
            continue;
        }
        ?>
        <section class="sidebar-group" aria-labelledby="<?= $group ?>">
          <h2 id="<?= $group ?>"><?= lang($group) ?></h2>
          <ul>
            <?php foreach ($adminLinks as $path => [$navIcon, $label]): ?>
              <?php
              $active = $activeAdminPath === $path;
              $locked = Plan::adminFeature($path);
              if ($path === '/admin/customization' && !$fullAdmin && $locked !== null && !Plan::hasFeature($locked)) {
                  continue;
              }
              $locked = $lockedAdminFeature($path);
              ?>
              <li>
                <a href="<?= $adminEscape($locked === null ? $path : Plan::upgradePath($locked)) ?>" class="sidebar-link<?= $active ? ' active' : '' ?><?= $locked === null ? '' : ' sidebar-link-locked' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                  <i class="fa-solid <?= $navIcon ?>" aria-hidden="true"></i><span class="sidebar-link-label"><?= lang($label) ?></span>
                  <?php if ($locked !== null): ?>
                    <span class="plan-lock-badge plan-tier-badge" role="img" aria-label="<?= $adminEscape(lang('plan_locked') . ' · ' . lang('plan_tier_' . Plan::requiredTier($locked))) ?>">
                      <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    </span>
                  <?php endif; ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endforeach; ?>
      <?php if ($fullAdmin): ?>
      <a class="sidebar-plan<?= $activeAdminPath === $planPath ? ' active' : '' ?>" href="<?= $planPath ?>"<?= $activeAdminPath === $planPath ? ' aria-current="page"' : '' ?>>
        <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
        <span><?= $adminEscape(lang('plan_title')) ?></span>
        <strong><?= $adminEscape(lang('plan_tier_' . Plan::current())) ?></strong>
      </a>
      <?php endif; ?>
    </nav>
  </aside>

  <div class="admin-backdrop" id="admin-backdrop" aria-hidden="true"></div>
  <div class="main-content">
    <header class="header">
      <div class="header-title-group">
        <button type="button" class="admin-menu-toggle admin-icon-btn" id="admin-menu-toggle" aria-label="<?= $adminEscape(lang('admin_menu_open')) ?>" aria-controls="admin-sidebar" aria-expanded="false">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <span class="admin-page-icon"><i class="fa-solid <?= $adminEscape($pageIcon ?? 'fa-gear') ?>" aria-hidden="true"></i></span>
        <h1><?= $adminEscape($adminTitle) ?></h1>
        <?php if (($planQuota['limit'] ?? null) !== null): ?>
          <?php $quotaTag = $fullAdmin ? 'a' : 'span'; ?>
          <<?= $quotaTag ?> class="plan-quota-badge<?= $planQuota['reached'] ? ' plan-usage-reached' : '' ?>"<?= $fullAdmin ? ' href="' . Plan::upgradePath() . '"' : '' ?> aria-label="<?= $adminEscape(sprintf(lang('plan_usage_label'), $planQuota['count'], $planQuota['limit'])) ?>">
            <bdi dir="ltr"><?= $planQuota['count'] ?> / <?= $planQuota['limit'] ?></bdi>
          </<?= $quotaTag ?>>
        <?php endif; ?>
      </div>
      <div class="header-actions">
        <a href="/" target="_blank" rel="noopener" class="view-store-btn" title="<?= $adminEscape(lang('open_store_window')) ?>">
          <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span class="header-action-label"><?= lang('admin_view_store') ?></span>
        </a>
        <?php if ($showStockAlerts): ?>
        <a href="/admin/out-of-stock" class="admin-icon-btn admin-alert-btn" aria-label="<?= $adminEscape(lang('out_of_stock_title') . ($outOfStockCount > 0 ? ' (' . (int)$outOfStockCount . ')' : '')) ?>" title="<?= $adminEscape(lang('out_of_stock_title')) ?>">
          <i class="fa-regular fa-bell" aria-hidden="true"></i>
          <?php if ($outOfStockCount > 0): ?>
            <span class="admin-alert-count" aria-hidden="true"><?= (int)$outOfStockCount ?></span>
          <?php endif; ?>
        </a>
        <?php endif; ?>
        <?= CSRF::languageButton($currentLang === 'ar' ? 'en' : 'ar', '<i class="fa-solid fa-globe" aria-hidden="true"></i><span>' . ($currentLang === 'ar' ? 'EN' : 'عربي') . '</span>', 'admin-language-btn') ?>
        <?php if ($adminName !== ''): ?>
          <span class="admin-identity"><i class="fa-regular fa-user" aria-hidden="true"></i><bdi><?= $adminEscape($adminName) ?></bdi></span>
        <?php endif; ?>
        <?= CSRF::action('/logout', '<i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span class="header-action-label">' . $adminEscape(lang('logout')) . '</span>', 'logout-btn') ?>
      </div>
    </header>

    <main class="content-area">
      <?php if (Plan::canUseDemoSimulator()): ?>
        <?php require APP_DIR . '/Views/admin/plan/simulator.php'; ?>
      <?php endif; ?>
      <?php if (in_array($subscription['state'] ?? '', ['expiring_soon', 'grace'], true)): ?>
        <aside class="card subscription-banner" aria-label="<?= $adminEscape(lang('subscription_status')) ?>">
          <div>
            <strong><?= $adminEscape(lang('subscription_' . $subscription['state'])) ?></strong>
            <span><?= $adminEscape($subscription['state'] === 'grace'
                ? sprintf(lang('subscription_grace_remaining'), $subscription['grace_days_remaining'])
                : sprintf(lang('subscription_remaining'), $subscription['days_remaining'])) ?></span>
          </div>
          <?php require APP_DIR . '/Views/admin/plan/renewal_contact.php'; ?>
        </aside>
      <?php endif; ?>
      <?php if ($quotaNotice !== null): ?>
        <p class="card plan-quota-notice" role="alert">
          <span><?= $adminEscape(lang($quotaNotice['key'])) ?></span>
          <?php if ($fullAdmin): ?><a href="<?= Plan::upgradePath() ?>"><?= $adminEscape(lang('plan_compare')) ?></a><?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if (DemoGuard::isEnabled()): ?>
        <div class="card admin-demo-note" role="note">
          <strong><?= lang('demo_mode_title') ?></strong>
          <p><?= lang('demo_mode_notice') ?></p>
        </div>
      <?php endif; ?>
      <?php if (isset($_SESSION['demo_guard_error'])): ?>
        <p role="alert" class="badge badge-warning admin-demo-alert"><?= $adminEscape($_SESSION['demo_guard_error']) ?></p>
        <?php unset($_SESSION['demo_guard_error']); ?>
      <?php endif; ?>
