<div class="table-responsive pos-table pos-document-items" tabindex="0">
  <table>
    <thead><tr>
      <?php if (!$receipt): ?><th scope="col"><?= lang('pos_sold_at') ?></th><?php endif; ?>
      <?php foreach (['pos_product', 'pos_units', 'pos_unit_price', 'pos_total'] as $label): ?>
        <th scope="col"><?= lang($label) ?></th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
      <?php foreach ($items as $item): ?>
        <?php $label = Order::variantLabel($item); ?>
        <tr>
          <?php if (!$receipt): ?><td><bdi><?= $adminEscape($item['sold_at']) ?></bdi></td><?php endif; ?>
          <td class="table-text"><?= $adminEscape(($item['title_' . $currentLang] ?? '') ?: $item['title_ar']) ?>
            <?php if ($label !== ''): ?><small><?= $adminEscape($label) ?></small><?php endif; ?>
          </td>
          <?php foreach (['quantity', 'unit_price', 'line_total'] as $field): ?>
            <td><bdi><?= Money::formatNumber($item[$field]) ?></bdi></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
