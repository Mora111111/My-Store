<!doctype html>
<?php
$currentLang = Setting::locale();
$adminEscape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isReceipt = in_array($view, ['receipt', 'return_receipt'], true);
$back = match ($view) {
    'receipt' => '/admin/pos',
    'return_receipt' => '/admin/returns',
    default => '/admin/shifts',
};
?>
<html lang="<?= $currentLang ?>" dir="<?= $currentLang === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $adminEscape(lang($title)) ?></title>
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>">
  <link rel="stylesheet" href="<?= Asset::url('/css/admin.css') ?>">
  <link rel="icon" href="<?= $adminEscape(Setting::getFaviconUrl()) ?>">
  <script defer src="<?= Asset::url('/Js/pos.js') ?>"></script>
</head>
<body class="pos-print<?= $isReceipt ? ' pos-thermal' : '' ?>">
  <main class="pos-document">
    <nav class="pos-nav pos-print-controls">
      <a class="btn-update" href="<?= $back ?>"><?= lang('pos_back') ?></a>
      <button type="button" data-pos-print class="btn-update"><?= lang('pos_print') ?></button>
    </nav>
    <?php require __DIR__ . '/' . $view . '.php'; ?>
  </main>
</body>
</html>
