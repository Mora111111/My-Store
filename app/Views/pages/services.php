<?php
$serviceLocale = Setting::locale();
$serviceIntro = Setting::getPageText('services', 'intro');
$serviceCta = Setting::getPageText('services', 'cta');
if (!$storeServices) {
    $defaultServices = [
        'fa-wrench' => 'certified_maintenance',
        'fa-envelope' => 'instant_response',
        'fa-headset' => 'tech_support',
        'fa-memory' => 'device_upgrades',
        'fa-shop' => 'pickup_location',
    ];
    foreach ($defaultServices as $icon => $key) {
        $storeServices[] = ['icon' => $icon, 'title_' . $serviceLocale => lang($key), 'description_' . $serviceLocale => lang($key . '_desc')];
    }
}
?>
<section class="services services_page container">
  <h2 class="main_title"><?= htmlspecialchars(Setting::getPageText('services', 'title'), ENT_QUOTES, 'UTF-8') ?></h2>
  <?php if ($serviceIntro !== ''): ?>
    <p class="service_p services_intro"><?= nl2br(htmlspecialchars($serviceIntro, ENT_QUOTES, 'UTF-8'), false) ?></p>
  <?php endif; ?>
  <div class="services_horizontal">
    <?php foreach ($storeServices as $service): ?>
      <div class="service">
        <div class="service_icon_wrap">
          <i class="fa-solid <?= htmlspecialchars($service['icon'], ENT_QUOTES, 'UTF-8') ?> service_icon"></i>
        </div>
        <h3 class="service_title"><?= htmlspecialchars($service['title_' . $serviceLocale], ENT_QUOTES, 'UTF-8') ?></h3>
        <p class="service_p"><?= nl2br(htmlspecialchars($service['description_' . $serviceLocale], ENT_QUOTES, 'UTF-8'), false) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($serviceCta !== ''): ?>
    <div class="services_cta"><a href="/contact" class="btn"><?= htmlspecialchars($serviceCta, ENT_QUOTES, 'UTF-8') ?></a></div>
  <?php endif; ?>
</section>
