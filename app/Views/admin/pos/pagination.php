<?php if ($pagination['pages'] > 1): ?>
  <nav class="pos-nav" aria-label="<?= $adminEscape(lang('pos_pages')) ?>">
    <?php foreach ([-1 => 'pos_previous', 1 => 'pos_next'] as $step => $translation): ?>
      <?php $target = $pagination['page'] + $step; ?>
      <?php if ($target >= 1 && $target <= $pagination['pages']): ?>
        <a class="btn-update" href="?<?= $adminEscape(http_build_query(['page' => $target] + $pageFilters)) ?>"><?= lang($translation) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
    <span><bdi><?= (int)$pagination['page'] ?> / <?= (int)$pagination['pages'] ?></bdi></span>
  </nav>
<?php endif; ?>
