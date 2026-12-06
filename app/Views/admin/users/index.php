<?php $staffEnabled = Plan::hasFeature('staff_permissions'); ?>
<?php if (!empty($toast_msg)): ?>
  <p role="status" class="badge <?= ($toast_type ?? '') === 'success' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($toast_msg) ?></p>
<?php endif; ?>
<?php if (!$staffEnabled): ?>
  <section class="card plan-hero staff-upgrade" aria-labelledby="staff-upgrade-title">
    <span class="plan-hero-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
    <div>
      <h2 id="staff-upgrade-title"><?= $adminEscape(lang('staff_permissions_heading')) ?></h2>
      <p><?= $adminEscape(lang('staff_feature_locked')) ?></p>
    </div>
    <a class="btn-submit" href="<?= Plan::upgradePath('staff_permissions') ?>"><?= $adminEscape(lang('plan_upgrade_unlock')) ?></a>
  </section>
<?php endif; ?>
<?php if (!$staffBranchesEnabled): ?>
  <p><a class="plan-lock-badge" href="<?= Plan::upgradePath('multi_branch') ?>"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?= $adminEscape(lang('branch_assignment_locked')) ?></a></p>
<?php endif; ?>
<div class="modal-overlay" id="addUserModal">
  <div class="modal-content<?= $staffEnabled ? ' staff-add-modal' : '' ?>" style="width:450px;">
    <h2 style="margin-bottom:25px; color:var(--admin-text);"><i class="fa-solid fa-user-plus" style="margin-inline-end:10px; color:var(--admin-primary-ink);"></i><?= lang('title_add_user') ?></h2>
    <form method="POST" action="/admin/users/add">
      <?= CSRF::getField() ?>
      <div class="form-group">
        <label><?= lang('lbl_fname') ?></label>
        <input type="text" name="fname" required>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_lname') ?></label>
        <input type="text" name="lname" required>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_email') ?></label>
        <input type="email" name="email" required>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_password') ?></label>
        <input type="password" name="password" required>
      </div>
      <div class="form-group">
        <label><?= lang('lbl_role') ?></label>
        <select name="role" id="add-user-role">
          <option value="user"><?= lang('role_user') ?></option>
          <option value="admin"><?= lang('role_admin') ?></option>
        </select>
      </div>
      <div class="form-group" id="add-user-otp-group" hidden>
        <label for="add-user-otp"><?= lang('admin_create_otp') ?></label>
        <input id="add-user-otp" type="text" name="otp_code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" disabled>
      </div>
      <?php if ($staffEnabled): ?>
        <?php $creatingStaff = true; require __DIR__ . '/permissions_fields.php'; ?>
      <?php endif; ?>
      <div style="display:flex; gap:10px; margin-top:25px;">
        <button type="submit" name="add_user" class="btn-success" style="flex:1;"><i class="fa-solid fa-check"></i> <?= lang('btn_add') ?></button>
        <button type="button" class="btn-cancel" onclick="closeAddModal()" style="flex:1;"><i class="fa-solid fa-xmark"></i> <?= lang('btn_cancel') ?></button>
      </div>
    </form>
  </div>
</div>

<?php if ($staffEnabled): ?>
  <dialog class="card staff-permissions-dialog" id="staff-permissions-dialog" aria-labelledby="staff-permissions-title">
    <h2 id="staff-permissions-title"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><?= $adminEscape(lang('staff_edit_permissions')) ?></h2>
    <p class="staff-dialog-email" data-staff-email></p>
    <form method="POST" action="/admin/users/update-permissions">
      <?= CSRF::getField() ?>
      <input type="hidden" name="user_id">
      <?php $creatingStaff = false; require __DIR__ . '/permissions_fields.php'; ?>
      <div class="staff-dialog-actions">
        <button type="submit" class="btn-submit"><?= $adminEscape(lang('staff_save_permissions')) ?></button>
        <button type="button" class="btn-cancel" data-staff-close><?= $adminEscape(lang('btn_cancel')) ?></button>
      </div>
    </form>
  </dialog>
<?php endif; ?>

<div class="modal-overlay" id="deleteConfirmModal">
  <div class="modal-content" style="width:400px; text-align:center;">
    <i class="fa-solid fa-triangle-exclamation" style="font-size:50px; color:var(--admin-danger); margin-bottom:20px;"></i>
    <h3 style="margin-bottom:10px;"><?= lang('title_confirm_delete') ?></h3>
    <p style="color:var(--admin-text-muted); margin-bottom:25px;"><?= lang('desc_confirm_delete') ?></p>
    <div style="display:flex; gap:10px;">
      <form method="POST" action="/admin/users/delete" style="flex:1; display:flex; margin:0;">
        <?= CSRF::getField() ?>
        <input type="hidden" name="id" id="deleteUserId">
        <button type="submit" class="btn-danger" style="width:100%; justify-content:center; border:none; cursor:pointer; font-family:inherit;"><?= lang('btn_yes_delete') ?></button>
      </form>
      <button onclick="closeDeleteModal()" class="btn-cancel" style="flex:1;"><?= lang('btn_cancel') ?></button>
    </div>
  </div>
</div>

<div class="stats-container">
    <div class="stat-card">
      <i class="fa-solid fa-user-group" style="font-size:40px; color:var(--admin-primary-ink);"></i>
      <div><h4 style="color:var(--admin-text-muted); margin-bottom:5px;"><?= lang('stat_total_users') ?></h4><span style="font-size:32px; font-weight:800;"><?php echo $totalUsers; ?></span></div>
    </div>
    <div class="stat-card">
      <i class="fa-solid fa-user-tie" style="font-size:40px; color:var(--admin-warning);"></i>
      <div><h4 style="color:var(--admin-text-muted); margin-bottom:5px;"><?= lang('stat_admins') ?></h4><span style="font-size:32px; font-weight:800;"><?php echo $totalAdmins; ?></span></div>
    </div>
  </div>

    <form method="GET" action="/admin/users" class="admin-search">
        <input type="text" name="search" placeholder="<?= lang('ph_search_users') ?>" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" style="flex:1 1 180px;">
        <button type="submit" class="btn-submit"><i class="fa-solid fa-magnifying-glass"></i> <?= lang('btn_search') ?></button>
        <?php if (!empty($_GET['search'])): ?>
            <a href="/admin/users" class="btn-cancel"><?= lang('btn_cancel') ?></a>
        <?php endif; ?>
    </form>

  <div class="card">
    <div class="table-responsive" tabindex="0">
      <table>
        <thead>
          <tr><th><?= lang('th_user') ?></th><th><?= lang('th_email') ?></th><th><?= lang('th_role') ?></th><th><?= lang('th_change_role') ?></th><th><?= lang('th_actions') ?></th></tr>
        </thead>
        <tbody>
          <?php foreach ($users as $row):
            $row_fname = $row['fname'] ?? $row['Fname'] ?? $row['first_name'] ?? $row['name'] ?? lang('role_user');
            $row_lname = $row['lname'] ?? $row['Lname'] ?? $row['last_name'] ?? '';
            $initials = mb_substr($row_fname, 0, 1);
            $is_banned = isset($row['is_banned']) ? (int)$row['is_banned'] : 0;
            $isAdminAccount = $row['role'] === 'admin';
            $is_super_admin = AdminAccess::isOwnerEmail($row['email']);
            $grants = AdminAccess::permissions(array_replace($row, ['is_banned' => 0]));
            $accessLabel = !$isAdminAccount ? 'role_user' : ($is_super_admin ? 'staff_owner' : ($grants === null ? 'staff_full_admin' : 'staff_scoped'));
          ?>
          <tr style="<?php echo $is_banned ? 'opacity: 0.7; background: var(--admin-danger-soft);' : ''; ?>">
            <td class="table-text">
              <div class="table-user">
                <span class="user-avatar <?php echo $is_banned ? 'banned' : ''; ?>"><?php echo htmlspecialchars($initials); ?></span>
                <div>
                  <?php echo htmlspecialchars($row_fname . ' ' . $row_lname); ?>
                  <?php if($is_banned): ?><br><span style="background: var(--admin-danger); color: var(--admin-on-primary); padding: 2px 6px; border-radius: 4px; font-size: 11px;"><?= lang('badge_banned') ?></span><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="table-text" dir="ltr"><?php echo htmlspecialchars($row['email'] ?? ''); ?></td>
            <td>
              <span style="padding:6px 14px; border-radius:40px; font-weight:600; font-size:13px; background:<?php echo (isset($row['role']) && $row['role']=='admin') ? 'var(--admin-warning-soft)' : 'var(--admin-primary-soft)'; ?>; color:<?php echo (isset($row['role']) && $row['role']=='admin') ? 'var(--admin-warning)' : 'var(--admin-primary-ink)'; ?>;">
                <?= $adminEscape(lang($accessLabel)) ?>
              </span>
              <?php if ($isAdminAccount && $grants !== null): ?>
                <div class="staff-chip-list">
                  <?php if ($staffBranchesEnabled): ?>
                    <span class="staff-chip"><bdi><?= $adminEscape(isset($row['branch_id']) ? ($staffBranchLabels[$row['branch_id']] ?? lang('branch_inactive')) : lang('branch_all')) ?></bdi></span>
                  <?php endif; ?>
                  <?php foreach ($grants as $permission): ?>
                    <span class="staff-chip"><?= $adminEscape(AdminAccess::moduleLabel($permission)) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <?php if($is_super_admin): ?>
                <span style="padding:6px 14px; border-radius:40px; font-weight:600; font-size:12px; background:var(--admin-primary-soft); color:var(--admin-primary-ink); white-space:nowrap;"><i class="fa-solid fa-crown"></i> <?= lang('super_admin_badge') ?></span>
              <?php elseif($row['id'] != Session::get('user_id')): ?>
              <form method="POST" action="/admin/users/update-role" class="role-update-form actions-flex">
    <?= CSRF::getField() ?>
    <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
    <select name="new_role" style="padding:6px; border-radius:8px; border:1px solid var(--admin-border-strong);">
      <option value="user" <?php echo (isset($row['role']) && $row['role']=='user' ? 'selected' : ''); ?>><?= lang('role_user') ?></option>
      <option value="admin" <?php echo (isset($row['role']) && $row['role']=='admin' ? 'selected' : ''); ?>><?= lang('role_admin') ?></option>
    </select>
    <button type="submit" name="update_role" class="btn-primary"><i class="fa-solid fa-pen"></i> <?= lang('btn_confirm') ?></button>
  </form>
              <?php else: ?>
                <span style="color:var(--admin-text-muted);">______</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="actions-flex">
                <?php if ($staffEnabled && $isAdminAccount && !$is_super_admin): ?>
                  <button type="button" class="btn-update staff-edit-button" data-staff-edit="<?= (int)$row['id'] ?>"
                    data-staff-email="<?= $adminEscape($row['email']) ?>" data-staff-mode-value="<?= $grants === null ? 'full' : 'scoped' ?>"
                    data-staff-branch="<?= (int)($row['branch_id'] ?? 0) ?>"
                    data-staff-grants="<?= $adminEscape(implode(' ', $grants ?? [])) ?>">
                    <i class="fa-solid fa-user-shield" aria-hidden="true"></i><?= $adminEscape(lang('staff_edit_permissions')) ?>
                  </button>
                <?php endif; ?>
                <?php if($is_super_admin): ?>
                  <span style="padding:6px 14px; border-radius:40px; font-weight:600; font-size:12px; background:var(--admin-primary-soft); color:var(--admin-primary-ink); white-space:nowrap;"><i class="fa-solid fa-shield-halved"></i> <?= lang('super_admin_badge') ?></span>
                <?php elseif($row['id'] != Session::get('user_id')): ?>
                    <form method="POST" action="/admin/users/ban" style="display:inline;">
                      <?= CSRF::getField() ?>
                      <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                      <input type="hidden" name="current_status" value="<?php echo $is_banned; ?>">
                      <?php if($is_banned): ?>
                        <button type="submit" name="toggle_ban" class="btn-unban"><i class="fa-solid fa-unlock"></i> <?= lang('btn_unban') ?></button>
                      <?php else: ?>
                        <button type="submit" name="toggle_ban" class="btn-ban"><i class="fa-solid fa-ban"></i> <?= lang('btn_ban') ?></button>
                      <?php endif; ?>
                    </form>
                    <button onclick="openDeleteModal(<?php echo $row['id']; ?>)" class="btn-danger"><i class="fa-solid fa-trash"></i> <?= lang('btn_delete') ?></button>
                <?php else: ?>
                  <span style="color:var(--admin-text-muted);"><?= lang('lbl_your_account') ?></span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<div id="otpModal" class="modal-overlay" style="display:none;">
  <div class="modal-content-modern" style="max-width:400px; background: var(--admin-surface); padding: 25px; border-radius: 15px; text-align: center; position: relative;">
    <div class="modal-header-modern" style="margin-bottom: 20px;">
      <h3 class="modal-title-modern" style="margin: 0; color: var(--admin-text); display: flex; align-items: center; justify-content: center; gap: 10px;">
        <div class="icon-wrapper-modern" style="color: var(--admin-primary-ink); font-size: 24px;"><i class="fa-solid fa-shield-halved"></i></div>
        <?= lang('title_otp') ?>
      </h3>
      <i class="fa-solid fa-xmark close-btn-modern" onclick="document.getElementById('otpModal').style.display='none'" style="position: absolute; inset-block-start:15px; inset-inline-end:15px; cursor: pointer; font-size: 20px; color: var(--admin-text-muted);"></i>
    </div>
    <div class="modal-body-modern">
      <p class="modal-desc-modern" style="color: var(--admin-text-muted); margin-bottom: 20px;"><?= lang('desc_otp') ?></p>
      <form action="/admin/users/verify-role-otp" method="POST">
        <?= CSRF::getField() ?>
        <div class="form-group" style="margin-bottom: 20px;">
          <input type="text" name="otp_code" maxlength="6" placeholder="000000" 
                 style="text-align:center; font-size:28px; letter-spacing:8px; font-weight:800; border-radius:12px; border:2px solid var(--admin-border); width: 100%; padding: 15px; box-sizing: border-box;" required>
        </div>
        <div class="modal-footer-modern" style="display: flex; gap: 10px;">
          <button type="button" class="btn-cancel-modern" onclick="document.getElementById('otpModal').style.display='none'" style="flex:1;"><?= lang('btn_cancel') ?></button>
          <button type="submit" class="btn-save-modern" style="flex:1;"><?= lang('btn_confirm_upgrade') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  const addModal = document.getElementById('addUserModal');
  function openAddModal() { addModal.style.display = 'flex'; }
  function closeAddModal() { addModal.style.display = 'none'; }
  const deleteModal = document.getElementById('deleteConfirmModal');
  function openDeleteModal(userId) {
    document.getElementById('deleteUserId').value = userId;
    deleteModal.style.display = 'flex';
  }
  function closeDeleteModal() { deleteModal.style.display = 'none'; }
  const otpModal = document.getElementById('otpModal');
const addUserRole = document.getElementById('add-user-role');
const addUserOtp = document.getElementById('add-user-otp');
const updateAddUserOtp = () => {
  const required = addUserRole.value === 'admin';
  document.getElementById('add-user-otp-group').hidden = !required;
  addUserOtp.disabled = !required;
  addUserOtp.required = required;
  if (!required) addUserOtp.value = '';
};
addUserRole.addEventListener('change', updateAddUserOtp);
updateAddUserOtp();
  
  window.onclick = (e) => {
    if(e.target === addModal) closeAddModal();
    if(e.target === deleteModal) closeDeleteModal();
    if(e.target === otpModal) otpModal.style.display = 'none';
  }

  document.querySelectorAll('.role-update-form').forEach(form => {
    form.addEventListener('submit', async function(e) {
        const roleSelect = this.querySelector('select[name="new_role"]');
        if (roleSelect.value === 'admin') {
            e.preventDefault();
            const userId = this.querySelector('input[name="user_id"]').value;
            const csrfInput = this.querySelector('input[name^="csrf"]');
            const csrfToken = csrfInput ? csrfInput.value : '';
            
            const btn = this.querySelector('button');
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

            try {
                const formData = new FormData();
                formData.append('user_id', userId);
                if (csrfToken) formData.append(csrfInput.name, csrfToken);

                const res = await fetch('/admin/users/request-otp', { method: 'POST', body: formData });
                const data = await res.json();

                if (data.success) {
                    otpModal.style.display = 'flex';
                } else {
                    alert(data.message || <?= json_encode(lang('alert_otp_failed'), JSON_HEX_TAG) ?>);
                }
            } catch (err) {
                alert('<?= lang('alert_server_error') ?>');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }
    });
});
</script>
