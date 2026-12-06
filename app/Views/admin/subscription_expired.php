<?php
$locale = Setting::locale();
$adminEscape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$store = $adminEscape(Setting::getStoreName($locale));
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="<?= Setting::HERO_LOCALES[$locale] ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $adminEscape(lang($titleKey)) ?> · <?= $store ?></title>
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/admin.css') ?>">
</head>
<body class="subscription-screen">
  <main class="card">
    <p class="subscription-store"><bdi><?= $store ?></bdi></p>
    <h1><?= $adminEscape(lang($titleKey)) ?></h1>
    <?php if ($ordersPaused): ?>
      <a class="btn-update" href="/store"><?= $adminEscape(lang('subscription_browse_store')) ?></a>
    <?php elseif ($storefrontSuspended): ?>
      <p><?= $adminEscape(lang('subscription_store_retry')) ?></p>
    <?php else: ?>
      <p><?= $adminEscape(lang('subscription_locked_message')) ?></p>
      <dl class="subscription-details">
        <div><dt><?= $adminEscape(lang('subscription_expiry')) ?></dt><dd><bdi><?= $adminEscape($subscription['expires_at']) ?></bdi></dd></div>
        <div><dt><?= $adminEscape(lang('subscription_grace_end')) ?></dt><dd><bdi><?= $adminEscape($subscription['grace_until']) ?></bdi></dd></div>
      </dl>
    <?php endif; ?>
    <div class="subscription-actions">
      <?php if (!$storefrontSuspended && !$ordersPaused): ?>
        <?php if (Plan::demoExpiry() === 'expired'): ?>
          <?= CSRF::action(Plan::DEMO_PATH, $adminEscape(lang('plan_demo_exit')), 'btn-submit', ['choice' => 'reset-expiry']) ?>
        <?php endif; ?>
        <?php require APP_DIR . '/Views/admin/plan/renewal_contact.php'; ?>
        <?= CSRF::action('/admin/logout', $adminEscape(lang('logout')), 'btn-update') ?>
      <?php endif; ?>
      <?= CSRF::languageButton($locale === 'ar' ? 'en' : 'ar', $locale === 'ar' ? 'English' : 'العربية', 'btn-update') ?>
    </div>
  </main>
</body>
</html>
