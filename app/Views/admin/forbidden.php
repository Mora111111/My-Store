<section class="card staff-forbidden" aria-labelledby="staff-forbidden-title">
  <span class="plan-hero-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
  <h2 id="staff-forbidden-title"><?= $adminEscape(lang('staff_forbidden_title')) ?></h2>
  <p><?= $adminEscape($message) ?></p>
  <a class="btn-submit" href="/admin"><?= $adminEscape(lang('staff_back_to_dashboard')) ?></a>
</section>
