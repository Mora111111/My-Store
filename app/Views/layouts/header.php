<?php
$currentLang = $_SESSION['lang'] ?? 'ar';
$pageDir = ($currentLang === 'en') ? 'ltr' : 'rtl';
$storeName = htmlspecialchars(Setting::getStoreName($currentLang), ENT_QUOTES, 'UTF-8');
$storeLogoUrl = htmlspecialchars(Setting::getLogoUrl(), ENT_QUOTES, 'UTF-8');
$storeFaviconUrl = htmlspecialchars(Setting::getFaviconUrl(), ENT_QUOTES, 'UTF-8');
$storePrimaryColor = htmlspecialchars(Setting::getPrimaryColor(), ENT_QUOTES, 'UTF-8');

$navigationCategories = (new Category())->getActive();
$recentNotifications = [];
$unreadNotifCount = 0;
$notificationLocale = $currentLang === 'en' ? 'en' : 'ar';
if (isset($_SESSION['user_id'])) {
    try {
        $notificationModel = new Notification();
        $notificationUserId = (int)$_SESSION['user_id'];
        $recentNotifications = $notificationModel->getRecentForUser($notificationUserId, 15);
        $unreadNotifCount = $notificationModel->getUnreadCount($notificationUserId);
    } catch (Throwable $e) {
        error_log('Notification header failed: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $currentLang ?>" dir="<?= $pageDir ?>">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="stylesheet" href="<?= Asset::url('/css/all.min.css') ?>" />
  <link rel="stylesheet" href="<?= Asset::url('/css/cairo.css') ?>" />
  <link rel="stylesheet" href="<?= Asset::url('/style.css') ?>" />
  <script defer src="<?= Asset::url('/Js/catalog-filters.js') ?>"></script>
  <style>:root { --main-color: <?= $storePrimaryColor ?>; }</style>
  <link rel="icon" href="<?= $storeFaviconUrl ?>">
  <?php Seo::render($seoProduct ?? null, $seoProductPrice ?? null, $catalog ?? null); ?>
  <?php require APP_DIR . '/Views/partials/cart_dictionary.php'; ?>
  <script>window.STORE_IMAGE_HOSTS = <?= json_encode(Product::allowedImageHosts(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
  <meta name="csrf-token" content="<?= CSRF::generate() ?>">
  <?php require APP_DIR . '/Views/partials/storefront_head.php'; ?>

  <style>

    .safe-header {
      background-color: rgba(255, 255, 255, 0.98);
      backdrop-filter: blur(8px);
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      position: fixed; left: 0; top: 0; width: 100%; z-index: 1000;
    }
    .safe-nav {
      display: flex; justify-content: space-between; align-items: center;
      height: 80px; padding: 0 30px; max-width: 1400px; margin: 0 auto;
    }
    .safe-right { display: flex; align-items: center; gap: 30px; }
    .safe-icons { display: flex; align-items: center; gap: 15px; }
    .safe-links { display: flex; align-items: center; gap: 20px; list-style: none; margin: 0; padding: 0; }
    .safe-links a { color: #0f172a; font-weight: 700; font-size: 16px; transition: 0.2s; text-decoration: none; }
    .safe-links a:hover, .safe-links a.active { color: var(--main-color); }
    
    .safe-search {
      flex: 1; max-width: 500px; margin: 0 20px; display: flex; align-items: center; background: #f8fafc;
      border: 1px solid #e2e8f0; border-radius: 25px; padding: 5px 20px; transition: 0.3s;
    }
    .safe-search:focus-within { border-color: var(--main-color); background: #fff; box-shadow: 0 0 0 3px rgba(14,165,233,0.1); }
    .safe-search input { border: none; background: transparent; width: 100%; padding: 8px 0; outline: none; font-size: 14px; font-family: inherit; }
    .safe-search button { background: none; border: none; color: var(--main-color); font-size: 18px; cursor: pointer; margin-inline-start: 10px; }
    
    .safe-logo { display: flex; align-items: center; flex: 0 0 auto; }

    .lang-switch-btn {
        background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; padding: 6px 12px;
        border-radius: 20px; font-size: 14px; font-weight: 700; text-decoration: none;
        display: flex; align-items: center; gap: 6px; transition: 0.3s;
    }
    .lang-switch-btn:hover { background: #e2e8f0; color: var(--main-color); }

    .profile-dropdown-container { position: relative; }
    .profile-trigger { padding: 0; border: 0; background: transparent; }
    html[dir="ltr"] .profile-menu::before { left: 25px; right: auto; }
    html[dir="rtl"] .profile-menu::before { right: 25px; left: auto; }

    .notif-dropdown-container { position: relative; flex-shrink: 0; }
    .notif-trigger {
      position: relative; display: grid; place-items: center; width: 2.5rem; height: 2.5rem;
      border: 1px solid #e2e8f0; border-radius: 50%; background: #f8fafc;
      color: #0f172a; font-size: 1.125rem; cursor: pointer;
    }
    .notif-trigger:hover, .notif-trigger[aria-expanded="true"] { background: #e0f2fe; color: #0369a1; }
    .notif-badge {
      position: absolute; top: -0.25rem; inset-inline-end: -0.375rem; min-width: 1.125rem;
      padding: 0.125rem 0.25rem; border-radius: 1rem; background: #b91c1c; color: white;
      font-size: 0.6875rem; line-height: 1.2; font-weight: 700; text-align: center;
    }
    .notif-panel {
      position: absolute; inset-inline-start: 0; top: calc(100% + 0.75rem); z-index: 5;
      width: min(24rem, calc(100vw - 24px)); border: 1px solid #e2e8f0;
      border-radius: 12px; background: white; color: #0f172a; box-shadow: 0 10px 30px rgb(15 23 42 / 16%);
    }
    .notif-panel-header {
      display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
      padding: 0.875rem 1rem; border-bottom: 1px solid #e2e8f0;
    }
    .notif-panel-header h2 { margin: 0; font-size: 1rem; }
    #mark-all-read-btn {
      border: 0; background: transparent; color: #0369a1;
      font: inherit; font-size: 0.8125rem; font-weight: 700; cursor: pointer;
    }
    #mark-all-read-btn:disabled { opacity: 0.65; cursor: wait; }
    .notif-list { max-height: min(24rem, calc(100vh - 145px)); overflow-y: auto; }
    .notif-item {
      position: relative; display: grid; gap: 0.375rem; padding: 0.75rem 1rem;
      padding-inline-start: 1.75rem; border-bottom: 1px solid #e2e8f0;
      color: inherit; text-decoration: none; overflow-wrap: anywhere;
    }
    .notif-item:last-child { border-bottom: 0; }
    button.notif-item {
      width: 100%; border-inline: 0; border-block-start: 0;
      background: transparent; text-align: start; font: inherit; cursor: pointer;
    }
    .notif-item.is-unread { background: #eff6ff; }
    .notif-item.is-unread::before {
      content: ""; position: absolute; top: 1.05rem; inset-inline-start: 0.75rem;
      width: 0.5rem; height: 0.5rem; border-radius: 50%; background: #2563eb;
    }
    .notif-item:hover, .notif-item:focus-visible { background: #e0f2fe; }
    .notif-message, .notif-item-meta, .notif-empty { color: #475569; font-size: 0.8125rem; }
    .notif-item-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.25rem 0.75rem; }
    .notif-item-meta span { color: #0369a1; }
    .notif-empty { padding: 1.25rem 1rem; margin: 0; text-align: center; }

    .mobile-toggle, button.nav_menu_close { background: transparent; border: 0; }
    .mobile-toggle { display: none; }
    .mobile-sidebar-content { display: none; }
    .mobile-sidebar-content .cart_count { margin-inline-start: auto; background: #ef4444; color: #fff; padding: 2px 8px; border-radius: 10px; font-size: 13px; }
    .mobile-nav-backdrop { display: none; }

    @media (max-width: 800px) {
      .notif-dropdown-container { margin-inline-start: 0.375rem; }
      .notif-trigger { width: 2.25rem; height: 2.25rem; }
      .notif-panel { position: fixed; top: 75px; left: 12px; right: 12px; width: auto; }

      .safe-nav {
        height: auto;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        padding: 0.5rem 3% !important;
        gap: 0.5rem;
      }

      .safe-right {
        order: 1;
        flex: 0 0 auto;
        width: auto;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0;
      }

      .safe-search {
        order: 2;
        flex: 1 1 0%;
        width: auto;
        min-width: 0;
        max-width: none;
        margin: 0;
        padding: 0.1875rem 0.625rem;
        box-sizing: border-box;
      }

      .safe-search input {
        width: 100%;
        min-width: 0;
        padding: 0.3125rem 0;
        font-size: 0.8125rem;
      }

      .safe-search button {
        font-size: 0.9375rem;
        margin-inline-start: 0.375rem;
        padding: 0;
        flex-shrink: 0;
      }

      .safe-logo {
        order: 3;
        margin: 0;
      }

      .safe-logo .nav_logo {
        max-width: min(160px, 29vw);
      }

      .safe-icons {
        display: none !important;
      }

      .mobile-toggle {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 0.5rem;
        background: #f1f5f9;
        font-size: 1.25rem;
        color: #0f172a;
        cursor: pointer;
        margin: 0;
        transition: 0.25s ease;
      }

      .mobile-nav-backdrop {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.62);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        z-index: 1004;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.35s ease, visibility 0.35s ease;
      }

      .mobile-nav-backdrop.active {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
      }

      .nav_menu {
        position: fixed;
        top: 0;
        <?= $pageDir === 'rtl' ? 'right' : 'left' ?>: -100%;
        width: 82vw;
        max-width: 18.5rem;
        height: 100vh;
        background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%) !important;
        box-shadow: <?= $pageDir === 'rtl' ? '-0.5rem' : '0.5rem' ?> 0 2rem rgba(2, 6, 23, 0.45) !important;
        flex-direction: column;
        z-index: 1005;
        transition: 0.38s cubic-bezier(0.16, 1, 0.3, 1);
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0 !important;
        display: block !important;
        box-sizing: border-box;
      }

      .nav_menu.show_menu {
        <?= $pageDir === 'rtl' ? 'right' : 'left' ?>: 0 !important;
      }

      .nav_menu_close {
        position: absolute;
        top: 1rem;
        <?= $pageDir === 'rtl' ? 'left' : 'right' ?>: 1rem;
        width: 2.125rem;
        height: 2.125rem;
        border-radius: 50%;
        background: rgba(239, 68, 68, 0.15);
        font-size: 1.125rem;
        color: #f87171 !important;
        cursor: pointer;
        display: flex !important;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        transition: 0.25s ease;
      }

      .mobile-sidebar-content {
        display: flex;
        flex-direction: column;
        flex-wrap: wrap;
        gap: 0.5rem;
        padding: 3.5rem 5% 1.125rem;
        background: rgba(15, 23, 42, 0.45);
        border-bottom: 1px solid rgba(148, 163, 184, 0.14);
        width: 100%;
        box-sizing: border-box;
      }

      .mob-btn {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-start;
        gap: 0.75rem;
        background: rgba(255, 255, 255, 0.06) !important;
        padding: 0.75rem 0.875rem;
        border-radius: 0.75rem;
        border: 1px solid rgba(148, 163, 184, 0.14);
        color: #f1f5f9 !important;
        font-size: 0.9rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        width: 100%;
        box-sizing: border-box;
        transition: 0.25s ease;
      }

      .mob-btn:hover,
      .mob-btn:active {
        background: rgba(56, 189, 248, 0.15) !important;
        border-color: rgba(56, 189, 248, 0.35);
        color: #ffffff !important;
      }

      .mobile-sidebar-content .logout-link, .mobile-sidebar-content .logout-link i { color: #ef4444 !important; }

      .mob-btn i {
        color: #38bdf8;
        font-size: 1.125rem;
        width: 1.5rem;
        text-align: center;
        flex-shrink: 0;
      }

      .safe-links {
        display: flex;
        flex-direction: column;
        flex-wrap: wrap;
        align-items: stretch;
        padding: 0.75rem 4%;
        margin: 0 !important;
        gap: 0.25rem;
        width: 100%;
        box-sizing: border-box;
      }

      .safe-links li {
        width: 100%;
        margin: 0 !important;
        border-bottom: none;
      }

      .safe-links a {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        padding: 0.8125rem 0.875rem;
        border-radius: 0.75rem;
        color: #cbd5e1 !important;
        font-size: 0.95rem;
        font-weight: 600;
        transition: 0.25s ease;
      }

      .safe-links a:hover {
        background: rgba(56, 189, 248, 0.12);
        color: #ffffff !important;
      }

      .safe-links a.active {
        background: linear-gradient(135deg, #38bdf8, #2dd4bf);
        color: #0f172a !important;
        font-weight: 700;
        box-shadow: 0 0.375rem 1rem rgba(56, 189, 248, 0.28);
      }
    }
  </style>
</head>

<body>
  <header class="safe-header" id="header">
    <nav class="safe-nav container">
      
      <div class="safe-right">
        
        <button type="button" class="mobile-toggle" id="nav-toggle" aria-controls="nav-menu" aria-expanded="false"
          aria-label="<?= $currentLang === 'ar' ? 'القائمة' : 'Menu' ?>">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        <?php if (isset($_SESSION['user_id'])): ?>
          <div class="notif-dropdown-container">
            <button type="button" class="notif-trigger" id="notif-btn" aria-label="<?= lang('notifications_title') ?>" aria-controls="notif-menu" aria-expanded="false">
              <i class="<?= $unreadNotifCount > 0 ? 'fa-solid' : 'fa-regular' ?> fa-bell" aria-hidden="true"></i>
              <span class="notif-badge" id="notif-badge" aria-live="polite" <?= $unreadNotifCount === 0 ? 'hidden' : '' ?>><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
            </button>
            <section class="notif-panel" id="notif-menu" aria-labelledby="notif-title" hidden>
              <div class="notif-panel-header">
                <h2 id="notif-title"><?= lang('notifications_title') ?></h2>
                <button type="button" id="mark-all-read-btn" <?= $unreadNotifCount === 0 ? 'hidden' : '' ?>><?= lang('notifications_mark_all_read') ?></button>
              </div>
              <div class="notif-list">
                <?php if (!$recentNotifications): ?>
                  <p class="notif-empty"><?= lang('notifications_empty') ?></p>
                <?php endif; ?>
                <?php foreach ($recentNotifications as $notification): ?>
                  <?php
                  $notifIsRead = (int)$notification['is_read'];
                  $notifTitle = htmlspecialchars($notification['title_' . $notificationLocale], ENT_QUOTES, 'UTF-8');
                  $notifMessage = (string)($notification['message_' . $notificationLocale] ?? '');
                  $notifLink = RequestContext::localPath($notification['link'] ?? null);
                  $notifHasLink = $notifLink !== '/';
                  $notifTag = $notifHasLink ? 'a' : 'button';
                  $notifTime = (string)$notification['created_at'];
                  if ($notification['type'] === 'order') {
                      $notifTitle = preg_replace('/(#[0-9]+)$/', '<bdi dir="ltr">$1</bdi>', $notifTitle);
                  }
                  ?>
                  <<?= $notifTag ?> class="notif-item<?= $notifIsRead ? '' : ' is-unread' ?>"
                    <?= $notifHasLink ? 'href="' . htmlspecialchars($notifLink, ENT_QUOTES, 'UTF-8') . '"' : 'type="button"' ?>
                    data-notif-id="<?= (int)$notification['id'] ?>" data-is-read="<?= $notifIsRead ?>">
                    <strong><?= $notifTitle ?></strong>
                    <?php if ($notifMessage !== ''): ?>
                      <span class="notif-message"><?= nl2br(htmlspecialchars($notifMessage, ENT_QUOTES, 'UTF-8')) ?></span>
                    <?php endif; ?>
                    <span class="notif-item-meta">
                      <time dir="ltr" datetime="<?= htmlspecialchars(str_replace(' ', 'T', $notifTime), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($notifTime, ENT_QUOTES, 'UTF-8') ?></time>
                      <?php if ($notifHasLink): ?><span><?= lang('notifications_view_details') ?></span><?php endif; ?>
                    </span>
                  </<?= $notifTag ?>>
                <?php endforeach; ?>
              </div>
            </section>
          </div>
        <?php endif; ?>

        <div class="safe-icons nav_btns">
          <?php if ($currentLang === 'ar'): ?>
            <?= CSRF::languageButton('en', '<i class="fa-solid fa-globe"></i> EN', 'lang-switch-btn', '') ?>
          <?php else: ?>
            <?= CSRF::languageButton('ar', '<i class="fa-solid fa-globe"></i> AR', 'lang-switch-btn', '') ?>
          <?php endif; ?>

          <div class="login_toggle profile-dropdown-container">
            <?php if (isset($_SESSION['user_id'])): ?>
              <button type="button" class="login_link profile-trigger" id="profile-btn" aria-controls="profile-menu"
                aria-expanded="false" aria-label="<?= htmlspecialchars(lang('account')) ?>">
                <i class="fa-solid fa-circle-user" aria-hidden="true" style="color: var(--main-color); font-size: 26px;"></i>
              </button>
              <div class="profile-menu" id="profile-menu" style="<?= $pageDir === 'rtl' ? 'right:-15px; left:auto;' : 'left:-15px; right:auto;' ?>">
                <div class="profile-header">
                  <?= lang('hello') ?>، <span><?php echo (isset($_SESSION['user_name']) && !empty(trim($_SESSION['user_name']))) ? htmlspecialchars(explode(' ', trim($_SESSION['user_name']))[0]) : lang('guest_user'); ?></span> 👋
                </div>
                <ul class="profile-links">
                  <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                    <li><a href="/admin"><i class="fa-solid fa-gauge"></i> <?= lang('dashboard') ?></a></li>
                  <?php else: ?>
                    <li><a href="/profile"><i class="fa-solid fa-user-gear"></i> <?= lang('profile') ?></a></li>
                    <li><a href="/my-orders"><i class="fa-solid fa-box-open"></i> <?= lang('my_orders') ?></a></li>
                    <li><a href="/my-messages"><i class="fa-solid fa-envelope"></i> <?= lang('my_messages') ?></a></li>
                  <?php endif; ?>
                  <li><?= CSRF::action('/logout', '<i class="fa-solid fa-arrow-right-from-bracket"></i> ' . htmlspecialchars(lang('logout')), 'logout-link', [], '') ?></li>
                </ul>
              </div>
            <?php else: ?>
              <a href="/login" class="login_link"><i class="fa-regular fa-user" style="font-size: 22px; color: #000;"></i></a>
            <?php endif; ?>
          </div>

          <button type="button" class="nav_shop" id="cart-shop" data-cart-open aria-controls="cart-drawer" aria-expanded="false" aria-label="<?= htmlspecialchars(lang('cart'), ENT_QUOTES, 'UTF-8') ?>">
            <img src="/images/icons/cart.png" alt="" style="width: 26px;">
            <span class="cart_count" data-empty aria-hidden="true">0</span>
          </button>
        </div>

        <div class="nav_menu" id="nav-menu">
          <button type="button" class="nav_menu_close" id="menu-close" aria-label="<?= $currentLang === 'ar' ? 'إغلاق القائمة' : 'Close menu' ?>">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          </button>
          
          <div class="mobile-sidebar-content">
              <?php if ($currentLang === 'ar'): ?>
                <?= CSRF::languageButton('en', '<i class="fa-solid fa-globe"></i> English', 'mob-btn', 'background:#f1f5f9;') ?>
              <?php else: ?>
                <?= CSRF::languageButton('ar', '<i class="fa-solid fa-globe"></i> العربية', 'mob-btn', 'background:#f1f5f9;') ?>
              <?php endif; ?>

              <?php if (isset($_SESSION['user_id'])): ?>
                  <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                      <a href="/admin" class="mob-btn"><i class="fa-solid fa-gauge"></i> <?= lang('dashboard') ?></a>
                  <?php else: ?>
                      <a href="/profile" class="mob-btn"><i class="fa-solid fa-user-gear"></i> <?= lang('profile') ?></a>
                      <a href="/my-orders" class="mob-btn"><i class="fa-solid fa-box-open"></i> <?= lang('my_orders') ?></a>
                      <a href="/my-messages" class="mob-btn"><i class="fa-solid fa-envelope"></i> <?= lang('my_messages') ?></a>
                  <?php endif; ?>
                  <?= CSRF::action('/logout', '<i class="fa-solid fa-arrow-right-from-bracket"></i> ' . htmlspecialchars(lang('logout')), 'mob-btn logout-link') ?>
              <?php else: ?>
                  <a href="/login" class="mob-btn"><i class="fa-solid fa-user-lock"></i> <?= lang('login') ?></a>
              <?php endif; ?>
              
              <button type="button" class="mob-btn" data-cart-open aria-controls="cart-drawer" aria-expanded="false">
                  <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                  <span><?= lang('cart') ?></span>
                  <span class="cart_count">0</span>
              </button>
          </div>

          <ul class="safe-links nav-list">
            <?php $currentUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); ?>
            <li class="nav-item"><a href="/store" class="nav_link <?= ($currentUri === '/store') ? 'active' : '' ?>"><?= lang('home') ?></a></li>
            <li class="nav-item"><a href="/products" class="nav_link <?= ($currentUri === '/products' || $currentUri === '/product') ? 'active' : '' ?>"><?= lang('products') ?></a></li>
            <?php foreach (['services', 'about'] as $feature): ?>
              <?php if (Setting::isFeatureEnabled($feature)): ?>
                <li class="nav-item"><a href="/<?= $feature ?>" class="nav_link <?= $currentUri === '/' . $feature ? 'active' : '' ?>"><?= lang($feature) ?></a></li>
              <?php endif; ?>
            <?php endforeach; ?>
            <li class="nav-item"><a href="/contact" class="nav_link <?= ($currentUri === '/contact') ? 'active' : '' ?>"><?= lang('contact') ?></a></li>
          </ul>
        </div>

        <div class="mobile-nav-backdrop" id="mobile-nav-backdrop"></div>
      </div>

      <form action="/products" method="GET" class="safe-search" data-catalog-autocomplete>
          <button type="submit" aria-label="<?= htmlspecialchars(lang('search_placeholder')) ?>"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
          <?php foreach ($catalog['filters']['attrs'] ?? [] as $code => $values): ?>
            <?php foreach ($values as $id): ?>
              <input type="hidden" name="attrs[<?= htmlspecialchars($code) ?>][]" value="<?= (int)$id ?>">
            <?php endforeach; ?>
          <?php endforeach; ?>
          <?php foreach (array_diff_key($catalog['params'] ?? [], ['search' => true, 'attrs' => true]) as $name => $value): ?>
            <?php foreach ((array)$value as $entry): ?>
              <input type="hidden" name="<?= htmlspecialchars(is_array($value) ? $name . '[]' : $name) ?>" value="<?= htmlspecialchars((string)$entry) ?>">
            <?php endforeach; ?>
          <?php endforeach; ?>
          <input type="search" name="search" maxlength="120" autocomplete="off" aria-label="<?= htmlspecialchars(lang('search_placeholder')) ?>"
            placeholder="<?= htmlspecialchars(lang('search_placeholder')) ?>" value="<?= htmlspecialchars($catalog['filters']['search'] ?? '') ?>">
      </form>

      <a href="/store" class="safe-logo">
        <img src="<?= $storeLogoUrl ?>" alt="<?= $storeName ?>" class="nav_logo" />
      </a>

    </nav>
  </header>
<script>
(function () {
  var h = document.getElementById('header');
  if (!h) return;
  function syncHeaderOffset() {
    var height = h.offsetHeight;
    if (height > 0) {
      document.documentElement.style.setProperty('--mobile-header-offset', height + 'px');
    }
  }
  syncHeaderOffset();
  if (typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(syncHeaderOffset).observe(h);
  } else {
    window.addEventListener('resize', syncHeaderOffset);
  }
  window.addEventListener('load', syncHeaderOffset);
})();
</script>
