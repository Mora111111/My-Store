<?php
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = $policy === 'privacy' ? 'lp_footer_privacy' : 'lp_footer_terms';
?>
<main class="policy-page">
  <article class="policy-card" aria-labelledby="policy-title">
    <header>
      <h1 id="policy-title"><?= $escape(lang($title)) ?></h1>
      <p><?= $escape(lang('policy_' . $policy . '_intro')) ?></p>
    </header>
    <?php foreach (['first', 'second'] as $section): ?>
      <section>
        <h2><?= $escape(lang('policy_' . $policy . '_' . $section . '_title')) ?></h2>
        <p><?= $escape(lang('policy_' . $policy . '_' . $section . '_text')) ?></p>
      </section>
    <?php endforeach; ?>
    <section>
      <h2><?= $escape(lang('contact_us')) ?></h2>
      <ul class="policy-contact">
        <li><a href="/contact"><?= $escape(lang('policy_contact_store')) ?></a></li>
        <?php if ($policyEmail): ?><li><a href="mailto:<?= $escape($policyEmail) ?>"><bdi><?= $escape($policyEmail) ?></bdi></a></li><?php endif; ?>
        <?php foreach ($policyPhones as $phone): ?>
          <?php $normalizedPhone = Order::internationalPhone($phone); ?>
          <?php if ($normalizedPhone !== null): ?>
            <li><a href="tel:+<?= $escape($normalizedPhone) ?>"><bdi dir="ltr"><?= $escape($phone) ?></bdi></a></li>
          <?php else: ?>
            <li><bdi dir="ltr"><?= $escape($phone) ?></bdi></li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ul>
    </section>
  </article>
</main>
