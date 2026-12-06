  <div class="contact_us">
    <div class="contact_box container">
      
      <div class="contact form" id="contact-message">
        <h3 class="title"><?= lang('send_us_message') ?></h3>

        <?php if ($error !== null): ?>
          <p role="alert"><?= htmlspecialchars(lang($error)) ?></p>
        <?php endif; ?>

        <form action="/contact" method="POST">
          <?= CSRF::getField() ?>
          <div class="form_box">
            <div class="row_50">
              <div class="input_box">
                <span><?= lang('first_name_label') ?></span>
                <input type="text" name="first_name" maxlength="50" placeholder="<?= lang('first_name_placeholder') ?>" required />
              </div>
              <div class="input_box">
                <span><?= lang('last_name_label') ?></span>
                <input type="text" name="last_name" maxlength="50" placeholder="<?= lang('last_name_placeholder') ?>" required />
              </div>
            </div>

            <div class="row_50">
              <div class="input_box">
                <span><?= lang('email_registered_only') ?></span>
                <input type="email" name="email" maxlength="100" placeholder="<?= lang('email_placeholder') ?? 'البريد الإلكتروني' ?>" required />
              </div>
              <div class="input_box">
                <span><?= lang('phone_whatsapp') ?></span>
                <input type="text" name="phone" maxlength="20" placeholder="<?= lang('phone_placeholder') ?>" required />
              </div>
            </div>

            <div class="row_100">
              <div class="input_box">
                <span><?= lang('message_label') ?></span>
                <textarea name="message" maxlength="5000" placeholder="<?= lang('message_placeholder') ?>" required></textarea>
              </div>
            </div>

            <div class="row_100">
              <div class="input_box">
                <input type="submit" value="<?= lang('send_btn') ?>" />
              </div>
            </div>
          </div>
        </form>
      </div>

      <?php
      $contactSettings = (new Setting())->getSettings();
      $contactPhones = array_filter(array_map('trim', [$contactSettings['phone1'] ?? '', $contactSettings['phone2'] ?? '']));
      $contactEmail = filter_var(trim($contactSettings['email'] ?? ''), FILTER_VALIDATE_EMAIL);
      $contactAddress = trim(langField($contactSettings, 'address'));
      ?>
      <div class="contact info">
        <h3 class="title"><?= lang('connect_with_us') ?></h3>
        <?php foreach ($contactPhones as $phone): ?>
          <div><i class="fa-solid fa-phone footer-icon"></i> <bdi dir="ltr"><?= htmlspecialchars($phone) ?></bdi></div>
        <?php endforeach; ?>
        <?php if ($contactEmail): ?>
          <div><i class="fa-solid fa-envelope footer-icon"></i> <a href="mailto:<?= htmlspecialchars($contactEmail) ?>"><?= htmlspecialchars($contactEmail) ?></a></div>
        <?php endif; ?>
        <?php if ($contactAddress !== ''): ?>
          <div><i class="fa-solid fa-location-dot footer-icon"></i> <span><?= htmlspecialchars($contactAddress) ?></span></div>
        <?php endif; ?>
        <?php if (!$contactPhones && !$contactEmail && $contactAddress === ''): ?>
          <a href="#contact-message"><i class="fa-solid fa-envelope footer-icon" aria-hidden="true"></i> <?= lang('send_us_message') ?></a>
        <?php endif; ?>
      </div>
      <div class="contact map">
        <img src="/images/map.png" alt="<?= htmlspecialchars(lang('connect_with_us'), ENT_QUOTES, 'UTF-8') ?>">
      </div>
    </div>
  </div>
