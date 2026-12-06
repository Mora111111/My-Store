<?php
$storefrontAi = Setting::isFeatureEnabled('ai_tools');
$storefrontMarketing = Setting::marketingSettings();
$storefrontPath = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
$storefrontPixels = in_array($storefrontPath, ['/', '/store', '/products', '/product', '/about', '/contact', '/services'], true)
    ? array_filter(array_intersect_key($storefrontMarketing, array_flip(['meta_pixel_id', 'tiktok_pixel_id', 'ga_measurement_id']))) : [];
?>
<script src="<?= Asset::url('/Js/number-format.js') ?>"></script>
<link rel="stylesheet" href="<?= Asset::url('/css/storefront-extras.css') ?>">
<?php if ($storefrontPixels): ?>
  <script type="application/json" id="storefront-pixels"><?= json_encode($storefrontPixels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<?php if ($storefrontAi || $storefrontPixels): ?>
  <script defer src="<?= Asset::url('/Js/storefront-extras.js') ?>"></script>
<?php endif; ?>
