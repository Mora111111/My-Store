<fieldset class="staff-editor" data-staff-editor<?= $creatingStaff ? ' hidden disabled' : '' ?>>
  <legend><?= $adminEscape(lang('staff_permissions_heading')) ?></legend>
  <label class="staff-access-mode">
    <span><?= $adminEscape(lang('staff_access_level')) ?></span>
    <select name="admin_access" data-staff-mode>
      <option value="full"><?= $adminEscape(lang('staff_full_admin')) ?></option>
      <option value="scoped"><?= $adminEscape(lang('staff_scoped')) ?></option>
    </select>
  </label>
  <fieldset class="staff-scope" data-staff-scope hidden disabled>
    <legend><?= $adminEscape(lang('staff_allowed_modules')) ?></legend>
    <?php if ($staffBranchesEnabled): ?>
      <label class="staff-access-mode">
        <span><?= $adminEscape(lang('branch_label')) ?></span>
        <select name="branch_id">
          <option value=""><?= $adminEscape(lang('branch_all')) ?></option>
          <?php foreach ($staffBranches as $branch): ?>
            <?php if ($branch['is_active']): ?>
              <option value="<?= (int)$branch['id'] ?>"><?= $adminEscape(Branch::label($branch)) ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <div class="staff-presets" aria-label="<?= $adminEscape(lang('staff_presets')) ?>">
      <?php foreach (AdminAccess::presets() as $preset => $permissions): ?>
        <button type="button" class="btn-update" data-staff-preset="<?= $adminEscape(implode(' ', $permissions)) ?>"><?= $adminEscape(lang('staff_preset_' . $preset)) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="staff-toggle-grid">
      <?php foreach (AdminAccess::modules() as $permission): ?>
        <label class="staff-toggle">
          <input type="checkbox" name="admin_permissions[]" value="<?= $adminEscape($permission) ?>">
          <span><?= $adminEscape(AdminAccess::moduleLabel($permission)) ?></span>
          <?php if (AdminAccess::modulePlanLocked($permission)): ?>
            <i class="fa-solid fa-lock" role="img" aria-label="<?= $adminEscape(lang('plan_locked')) ?>" title="<?= $adminEscape(lang('plan_locked')) ?>"></i>
          <?php endif; ?>
        </label>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <?php if (!$creatingStaff): ?>
    <label class="staff-access-mode" data-staff-otp-group hidden>
      <span><?= $adminEscape(lang('staff_make_full_otp')) ?></span>
      <input name="otp_code" type="text" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" disabled>
    </label>
  <?php endif; ?>
</fieldset>
