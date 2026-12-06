<?php
$footerSettingModel = new Setting();
$footerSettings = $footerSettingModel->getSettings();
$footerPhones = array_filter(array_map('trim', [$footerSettings['phone1'] ?? '', $footerSettings['phone2'] ?? '']));
$footerEmail = filter_var(trim($footerSettings['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$footerAddress = trim(langField($footerSettings, 'address'));
$footerSocial = trim($footerSettings['facebook_link'] ?? '');
$footerAbout = Setting::isFeatureEnabled('about', $footerSettings) ? trim($footerSettings['about_text'] ?? '') : '';
$defaultArabicAbout = 'نحن متجر على الإنترنت نقدم أفضل المنتجات ذات الجودة العالية والتسليم السريع';
if ($footerAbout === '' || $footerAbout === $defaultArabicAbout) {
    $footerAbout = lang('footer_about_text');
}
$storeLogo = Setting::getLogoUrl();
$usesDefaultLogo = parse_url($storeLogo, PHP_URL_PATH) === '/' . Setting::DEFAULT_STORE_IMAGE;
if (!filter_var($footerSocial, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($footerSocial, PHP_URL_SCHEME)), ['http', 'https'], true)) {
    $footerSocial = '';
}
?>
<div class="cart" id="cart-drawer" inert>
  <h2 class="cart_title"><?= lang('cart_title') ?></h2>
  <div class="cart_content"></div>
  <?php if (Setting::isFeatureEnabled('coupons')): ?>
  <div class="promo-code-section" id="promo-section" style="display: none; padding: 15px 20px; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; margin-bottom: 15px; background: #f8fafc;">
      <div style="display: flex; gap: 8px;">
          <input type="text" id="promo_code_input" placeholder="<?= lang('have_promo_code') ?>" style="flex: 1; min-width: 0; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; font-family: inherit; font-size: 14px; text-transform: uppercase;">
          <button type="button" id="apply_promo_btn" style="background: #0f172a; color: #fff; border: none; padding: 0 15px; border-radius: 6px; cursor: pointer; font-family: inherit; font-weight: bold; transition: 0.3s;"><?= lang('promo_apply') ?></button>
      </div>
      <p id="promo_message" role="status" style="margin: 8px 0 0 0; font-size: 13px; font-weight: bold;"></p>
  </div>
  <?php endif; ?>
  <div class="total">
    <div class="total_title"><?= lang('total_title') ?></div>
    <div class="total_price">0 <?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></div>
  </div>
  <a href="/checkout" class="btn_buy"><?= lang('checkout') ?></a>
  <div class="cart_empty">
    <div><img src="/images/Cart-img.png" alt="Empty Cart"></div>
    <p><?= lang('cart_empty') ?></p>
    <a href="/products" class="btn_shopping"><?= lang('shop_now') ?></a>
  </div>
  <button type="button" id="cart-close" aria-label="<?= $currentLang === 'ar' ? 'إغلاق السلة' : 'Close cart' ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
</div>

<footer class="footer">
  <div class="footer_container container grid_content">
    <div class="footer_item">
      <h3 class="footer_title"><?= lang('footer_about') ?></h3>
      <p class="footer_p"><?= htmlspecialchars($footerAbout, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
      <img src="<?= htmlspecialchars($storeLogo, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(Setting::getStoreName(), ENT_QUOTES, 'UTF-8') ?>" class="footer_img<?= $usesDefaultLogo ? '' : ' footer_img_custom' ?>">
    </div>
    <div class="footer_item">
      <h3 class="footer_title"><?= lang('account') ?></h3>
      <ul class="footer_list">
        <?php if (!Session::isLoggedIn()): ?>
          <li class="footer_li">
            <a href="/login" class="footer_link"><?= lang('login') ?></a>
          </li>
          <li class="footer_li">
            <a href="/signup" class="footer_link"><?= lang('create_account') ?></a>
          </li>
        <?php endif; ?>
        <li class="footer_li">
          <a href="/store" class="footer_link"><?= lang('home') ?></a>
        </li>
        <li class="footer_li">
          <a href="/products" class="footer_link"><?= lang('products') ?></a>
        </li>
      </ul>
    </div>
    <div class="footer_item">
      <h3 class="footer_title"><?= lang('footer_links') ?></h3>
      <ul class="footer_list">
        <?php foreach (['services', 'about'] as $feature): ?>
          <?php if (Setting::isFeatureEnabled($feature, $footerSettings)): ?>
            <li class="footer_li"><a href="/<?= $feature ?>" class="footer_link"><?= lang($feature) ?></a></li>
          <?php endif; ?>
        <?php endforeach; ?>
        <li class="footer_li">
          <a href="/store#features" class="footer_link"><?= lang('featured_products') ?></a>
        </li>
        <li class="footer_li">
          <a href="/store#latest" class="footer_link"><?= lang('latest_products') ?></a>
        </li>
        <li class="footer_li">
          <a href="/contact" class="footer_link"><?= lang('contact_us') ?></a>
        </li>
        <li class="footer_li"><a href="/privacy" class="footer_link"><?= lang('lp_footer_privacy') ?></a></li>
        <li class="footer_li"><a href="/terms" class="footer_link"><?= lang('lp_footer_terms') ?></a></li>
      </ul>
    </div>
    <div class="footer_item">
      <h3 class="footer_title"><?= lang('contact_us') ?></h3>
      <ul class="footer_list">
        <li class="footer_li"><i class="fa-solid fa-comment footer-icon" aria-hidden="true"></i> <a class="footer_link" href="/contact"><?= lang('send_us_message') ?></a></li>
        <?php foreach ($footerPhones as $phone): ?>
          <li class="footer_li"><i class="fa-solid fa-phone footer-icon"></i> <bdi dir="ltr"><?= htmlspecialchars($phone) ?></bdi></li>
        <?php endforeach; ?>
        <?php if ($footerEmail): ?>
          <li class="footer_li"><i class="fa-solid fa-envelope footer-icon"></i> <a class="footer_link" href="mailto:<?= htmlspecialchars($footerEmail) ?>"><?= htmlspecialchars($footerEmail) ?></a></li>
        <?php endif; ?>
        <?php if ($footerAddress !== ''): ?>
          <li class="footer_li"><i class="fa-solid fa-location-dot footer-icon"></i> <span><?= htmlspecialchars($footerAddress) ?></span></li>
        <?php endif; ?>
        <?php if ($footerSocial !== ''): ?>
          <li class="footer_li"><i class="fa-brands fa-facebook footer-icon" style="color:#1877F2;"></i> <a class="footer_link" href="<?= htmlspecialchars($footerSocial) ?>" target="_blank" rel="noopener noreferrer"><?= lang('follow_us_facebook') ?></a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
  <p class="copyright container"><?= htmlspecialchars(lang('copyright'), ENT_QUOTES, 'UTF-8') ?></p>
</footer>
<?php require APP_DIR . '/Views/partials/platform_credit.php'; ?>
<?php require APP_DIR . '/Views/partials/storefront_support.php'; ?>

<script src="<?= Asset::url('/Js/product-media.js') ?>"></script>
<script src="<?= Asset::url('/Js/app.js') ?>"></script>
<script src="<?= Asset::url('/Js/scroll.js') ?>"></script>
<script src="<?= Asset::url('/Js/account.js') ?>"></script>
<script src="<?= Asset::url('/Js/payment.js') ?>"></script>

<script>
document.addEventListener('click', async function(e) {
    const btn = e.target.closest('.heart-action-btn');
    if (!btn) return;
    
    e.preventDefault();
    e.stopPropagation();
    
    const productId = btn.getAttribute('data-product-id');
    const icon = btn.querySelector('i');
    
    btn.style.transform = 'scale(1.3)';
    setTimeout(() => btn.style.transform = 'scale(1)', 200);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    
    try {
        const response = await fetch('/toggle-favorite', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ product_id: productId, csrf_token: csrfToken })
        });
        
        if (response.status === 401 || response.status === 403) {
            window.location.href = '/login';
            return;
        }
        
        const data = await response.json();
        
        if (data.success) {
            if (data.status === 'added') {
                icon.classList.remove('fa-regular');
                icon.classList.add('fa-solid');
            } else {
                icon.classList.remove('fa-solid');
                icon.classList.add('fa-regular');
            }
        }
    } catch (error) {
        console.error(error);
    }
});
</script>
<?php if (Setting::isFeatureEnabled('online_visitors')): ?>
<script src="<?= Asset::url('/Js/visitor-geo.js') ?>"></script>
<?php endif; ?>
<script>
const readReference = document.querySelector('[data-notification-type]');
if (readReference) {
  fetch('/api/notifications/mark-reference', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
    },
    body: JSON.stringify({type: readReference.dataset.notificationType, id: readReference.dataset.notificationId})
  }).catch(() => {});
}
</script>
</body>
</html>
