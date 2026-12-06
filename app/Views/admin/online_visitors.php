<div class="stats-grid-beautiful">
  <div class="b-card c-total">
    <div class="b-icon-wrapper"><i class="fa-solid fa-globe"></i></div>
    <div class="b-info">
      <h3><?= lang('stats_total_online') ?></h3>
      <p><?= (int)$totalOnline ?></p>
    </div>
  </div>
  <div class="b-card c-egypt">
    <div class="b-icon-wrapper"><i class="fa-solid fa-location-dot"></i></div>
    <div class="b-info">
      <h3><?= lang('stats_egypt_visitors') ?></h3>
      <p><?= (int)$egyptCount ?></p>
    </div>
  </div>
  <div class="b-card c-foreign">
    <div class="b-icon-wrapper"><i class="fa-solid fa-earth-americas"></i></div>
    <div class="b-info">
      <h3><?= lang('stats_foreign_visitors') ?></h3>
      <p><?= (int)$foreignCount ?></p>
    </div>
  </div>
</div>

<div class="geo-section">
  <h3><i class="fa-solid fa-chart-simple" style="color:var(--admin-primary-ink);"></i> <?= lang('geo_breakdown_title') ?></h3>
  <p class="geo-hint"><?= lang('online_visitors_title') ?></p>
  <div class="geo-group">
    <span class="geo-group-title"><?= lang('stats_egypt_visitors') ?></span>
    <?php if (!empty($governorateBreakdown)): ?>
      <?php foreach ($governorateBreakdown as $govName => $govCount): ?>
        <span class="geo-pill is-egypt">
          <i class="fa-solid fa-map-pin" style="color:var(--admin-success);"></i>
          <span><?= htmlspecialchars($govName) ?></span>
          <span class="geo-count"><?= (int)$govCount ?></span>
        </span>
      <?php endforeach; ?>
    <?php else: ?>
      <span class="geo-empty"><?= lang('no_online_visitors') ?></span>
    <?php endif; ?>
  </div>
  <div class="geo-group">
    <span class="geo-group-title"><?= lang('stats_foreign_visitors') ?></span>
    <?php if (!empty($countryBreakdown)): ?>
      <?php foreach ($countryBreakdown as $countryName => $countryCount): ?>
        <span class="geo-pill">
          <i class="fa-solid fa-earth-americas" style="color:var(--admin-warning);"></i>
          <span><?= htmlspecialchars($countryName) ?></span>
          <span class="geo-count"><?= (int)$countryCount ?></span>
        </span>
      <?php endforeach; ?>
    <?php else: ?>
      <span class="geo-empty"><?= lang('no_online_visitors') ?></span>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <h2 style="margin-top:0;"><i class="fa-solid fa-users-viewfinder"></i> <?= lang('online_visitors_title') ?></h2>
  <div class="table-responsive" tabindex="0">
    <table>
      <tr>
        <th><?= lang('col_user') ?></th>
        <th><?= lang('col_country') ?></th>
        <th><?= lang('col_governorate') ?></th>
        <th><?= lang('col_page_device') ?></th>
        <th><?= lang('col_ip') ?></th>
        <th><?= lang('col_last_activity') ?></th>
      </tr>
      <?php if (!empty($onlineUsers)): ?>
        <?php foreach ($onlineUsers as $user): ?>
          <?php
          $code = strtoupper(trim((string)($user['country_code'] ?? '')));
          $country = trim((string)($user['country'] ?? ''));
          if ($country === '' || $country === 'غير محدد') {
              $country = lang('undefined_location');
          }
          $region = trim((string)($user['region'] ?? ''));
          if ($region === '' || $region === 'غير محدد') {
              $region = lang('undefined_location');
          }
          $city = trim((string)($user['city'] ?? ''));
          if ($city === '' || $city === $region || $city === 'غير محدد') {
              $city = '';
          }
          $isEgypt = ($code === 'EG') || ($country === 'مصر');
          $device = (string)($user['device_type'] ?? '');
          $isMobile = ($device === 'Mobile');
          $page = (string)($user['current_page'] ?? '/');
          if ($page === '') {
              $page = '/';
          }
          $isAdminPage = (strpos($page, '/admin') === 0);
          $pageLabel = $isAdminPage ? lang('admin_panel_page') : $page;
          $elapsed = time() - (int)($user['last_activity'] ?? 0);
          if ($elapsed < 60) {
              $relative = sprintf(lang('time_seconds_ago'), (int)$elapsed);
          } elseif ($elapsed < 3600) {
              $relative = sprintf(lang('time_minutes_ago'), (int)floor($elapsed / 60));
          } else {
              $relative = date('h:i A', (int)($user['last_activity'] ?? 0));
          }
          ?>
        <tr>
          <td>
              <?php if (!empty($user['user_name'])): ?>
                  <span class="user-badge"><i class="fa-solid fa-user-check"></i> <?= htmlspecialchars($user['user_name']) ?></span>
              <?php else: ?>
                  <span class="guest-badge"><i class="fa-solid fa-user-secret"></i> <?= lang('guest_anonymous') ?></span>
              <?php endif; ?>
          </td>
          <td>
            <span class="country-name">
              <span><?= htmlspecialchars($country) ?></span>
              <?php if ($code !== ''): ?>
                <span class="country-code-badge"><?= htmlspecialchars($code) ?></span>
              <?php endif; ?>
            </span>
          </td>
          <td>
            <?php if ($isEgypt && $region !== lang('undefined_location')): ?>
              <span class="gov-badge"><i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($region) ?></span>
              <?php if ($city !== ''): ?>
                <span class="gov-city"><?= htmlspecialchars($city) ?></span>
              <?php endif; ?>
            <?php else: ?>
              <span class="country-name">
                <span><?= htmlspecialchars($region) ?></span>
              </span>
              <?php if ($city !== '' && $city !== $region): ?>
                <span class="gov-city"><?= htmlspecialchars($city) ?></span>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <span class="page-chip">
              <span class="device-chip">
                <i class="fa-solid <?= $isMobile ? 'fa-mobile-screen-button' : 'fa-desktop' ?>"></i>
                <span><?= $isMobile ? lang('device_mobile') : lang('device_desktop') ?></span>
              </span>
              <span class="page-path"><?= htmlspecialchars($pageLabel) ?></span>
            </span>
          </td>
          <td>
            <span class="ip-text" style="font-weight:600; color:var(--admin-primary-ink);"><?= htmlspecialchars($user['ip_address'] ?? lang('unknown_ip')) ?></span>
          </td>
          <td>
            <span class="rel-time"><?= htmlspecialchars($relative) ?></span>
            <span class="date-badge">
              <i class="fa-regular fa-clock"></i>
              <?= date('h:i A', (int)($user['last_activity'] ?? 0)) ?>
            </span>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="6" style="text-align:center; padding:40px; color:var(--admin-text-muted); font-size:16px;">
            <i class="fa-solid fa-user-slash" style="font-size:40px; margin-bottom:15px; opacity:0.5;"></i><br>
            <?= lang('no_online_visitors') ?>
          </td>
        </tr>
      <?php endif; ?>
    </table>
  </div>
</div>
