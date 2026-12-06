<main class="main">
    <section class="about_us_page container">
      <h2 class="main_title"><?= htmlspecialchars(Setting::getPageText('about', 'title'), ENT_QUOTES, 'UTF-8') ?></h2>

      <div class="about_us_content">
        <h3 class="about_brand"><?= htmlspecialchars(Setting::getPageText('about', 'brand'), ENT_QUOTES, 'UTF-8') ?></h3>
        <?php foreach (range(1, 4) as $paragraph): ?>
          <p class="about_us_lead">
            <?= nl2br(htmlspecialchars(Setting::getPageText('about', 'story_' . $paragraph), ENT_QUOTES, 'UTF-8'), false) ?>
          </p>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if (Setting::isFeatureEnabled('about_partners')): ?>
      <section class="team_section container" style="padding-bottom: 100px;">
        <h2 class="main_title"><?= htmlspecialchars(Setting::getPageText('about_partners', 'title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="grid_content">
          <?php foreach (Setting::ABOUT_PARTNERS as $number => [$icon]): ?>
            <?php $heading = $number === 1 ? 'h2' : 'h3'; ?>
            <div class="testimonial_box">
              <i class="fa-solid <?= $icon ?> quote_icon"></i>
              <<?= $heading ?>><?= htmlspecialchars(Setting::getPageText('about_partners', $number . '_name'), ENT_QUOTES, 'UTF-8') ?></<?= $heading ?>>
              <p style="font-weight: 700; color: var(--black-color); margin: 5px 0;"><?= htmlspecialchars(Setting::getPageText('about_partners', $number . '_role'), ENT_QUOTES, 'UTF-8') ?></p>
              <p><?= nl2br(htmlspecialchars(Setting::getPageText('about_partners', $number . '_description'), ENT_QUOTES, 'UTF-8'), false) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  </main>
