<?php
$locale = Setting::locale();
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$store = $escape(Setting::getStoreName($locale));
?>
<!doctype html>
<html lang="<?= $locale ?>" dir="<?= $locale === 'en' ? 'ltr' : 'rtl' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $escape(lang('page_not_found_title')) ?> · <?= $store ?></title>
  <link rel="icon" href="<?= $escape(Setting::getFaviconUrl()) ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/style.css') ?>">
  <style>:root { --main-color: <?= $escape(Setting::getPrimaryColor()) ?>; }</style>
</head>
<body class="store-not-found">
  <main class="store-not-found-card">
    <a href="/store" class="store-not-found-brand">
      <img src="<?= $escape(Setting::getLogoUrl()) ?>" alt="" width="48" height="48">
      <span><?= $store ?></span>
    </a>
    <h1><?= $escape(lang('page_not_found_title')) ?></h1>
    <p><?= $escape(lang('page_not_found_description')) ?></p>
    <nav class="store-not-found-links" aria-label="<?= $escape(lang('page_not_found_links')) ?>">
      <a href="/store" class="store-not-found-primary"><?= $escape(lang('page_not_found_store')) ?></a>
      <a href="/products"><?= $escape(lang('products')) ?></a>
      <a href="/contact"><?= $escape(lang('contact_us')) ?></a>
    </nav>
  </main>
</body>
</html>
