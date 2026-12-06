<?php
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$branding = Setting::getErrorBranding();
$store = $escape($branding['store_name_' . $locale]);
?>
<!doctype html>
<html lang="<?= $locale ?>" dir="<?= $locale === 'en' ? 'ltr' : 'rtl' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= $escape($copy['server_error_title']) ?> · <?= $store ?></title>
  <link rel="icon" href="/<?= Setting::DEFAULT_STORE_IMAGE ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/style.css') ?>">
  <style>:root { --main-color: <?= $escape($branding['primary_color']) ?>; }</style>
</head>
<body class="store-not-found">
  <main class="store-not-found-card">
    <a href="/store" class="store-not-found-brand">
      <img src="/<?= Setting::DEFAULT_STORE_IMAGE ?>" alt="" width="48" height="48">
      <span><?= $store ?></span>
    </a>
    <h1><?= $escape($copy['server_error_title']) ?></h1>
    <p><?= $escape($copy['server_error_description']) ?></p>
    <nav class="store-not-found-links" aria-label="<?= $escape($copy['page_not_found_links']) ?>">
      <a href="/store" class="store-not-found-primary"><?= $escape($copy['page_not_found_store']) ?></a>
    </nav>
  </main>
</body>
</html>
