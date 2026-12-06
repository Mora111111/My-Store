    </main>
  </div>

<script src="<?= Asset::url('/Js/admin.js') ?>"></script>
<?php if (Setting::isFeatureEnabled('online_visitors')): ?>
<script src="<?= Asset::url('/Js/visitor-geo.js') ?>"></script>
<?php endif; ?>
</body>
</html>
