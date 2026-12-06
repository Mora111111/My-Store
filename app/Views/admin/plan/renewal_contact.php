<?php
$renewalContact = $subscription['renewal_contact'];
$renewalLink = Plan::renewalLink($renewalContact);
?>
<?php if ($renewalLink !== ''): ?>
  <a class="btn-update" href="<?= $adminEscape($renewalLink) ?>"><?= $adminEscape(lang('subscription_renew')) ?></a>
<?php elseif ($renewalContact !== ''): ?>
  <span class="subscription-contact"><bdi><?= $adminEscape($renewalContact) ?></bdi></span>
<?php endif; ?>
