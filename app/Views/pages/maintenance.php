<?php
$locale = Session::get('lang') === 'en' ? 'en' : 'ar';
$store = htmlspecialchars(Setting::getStoreName($locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="<?= $locale === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $store ?> · <?= htmlspecialchars(lang('maintenance_title')) ?></title>
  <link rel="icon" href="<?= htmlspecialchars(Setting::getFaviconUrl(), ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/style.css') ?>">
  <style>
    body { display:grid; place-items:center; min-height:100vh; margin:0; padding:20px; background:#f8fafc; }
    main { width:min(100%, 500px); text-align:center; padding:40px 24px; border-radius:20px; background:#fff; box-shadow:0 10px 25px #0f172a0d; }
    main img { max-width:100%; max-height:80px; margin-bottom:20px; }
    main h1 { color:#0f172a; font-size:28px; margin-bottom:15px; }
    main p { color:#64748b; line-height:1.6; font-size:18px; }
  </style>
</head>
<body>
  <main>
    <img src="<?= htmlspecialchars(Setting::getLogoUrl(), ENT_QUOTES, 'UTF-8') ?>" alt="<?= $store ?>">
    <h1><?= htmlspecialchars(lang('maintenance_heading')) ?></h1>
    <p><?= nl2br(htmlspecialchars(str_replace('<br>', "\n", lang('maintenance_desc')))) ?></p>
  </main>
</body>
</html>
