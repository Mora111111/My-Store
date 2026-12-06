<div class="form_account">
    <div class="form-container container">
        <h1 class="form-title"><?= htmlspecialchars(lang('password_recovery_title')) ?></h1>
        <?php if ($notice !== null): ?>
            <p class="signup-text" role="status"><?= htmlspecialchars(lang($notice)) ?></p>
        <?php endif; ?>
        <form action="<?= $adminSetup ? '/admin/login?setup=1' : '/reset-password' ?>" method="POST" class="form">
            <?= CSRF::getField() ?>
            <div class="input-wrapper" id="password-reset-code-row">
                <input type="text" name="token" id="password-reset-code" value="<?= htmlspecialchars($token ?? '') ?>" dir="ltr" autocomplete="off"
                    autocapitalize="none" spellcheck="false" maxlength="64" pattern="[a-f0-9]{64}" required class="input"
                    placeholder="<?= htmlspecialchars(lang('password_recovery_code')) ?>" aria-label="<?= htmlspecialchars(lang('password_recovery_code')) ?>">
            </div>
            <div class="input-wrapper">
                <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required class="input"
                    placeholder="<?= htmlspecialchars(lang('new_password_label')) ?>" aria-label="<?= htmlspecialchars(lang('new_password_label')) ?>">
            </div>
            <div class="input-wrapper">
                <input type="password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required class="input"
                    placeholder="<?= htmlspecialchars(lang('confirm_password_placeholder')) ?>" aria-label="<?= htmlspecialchars(lang('confirm_password_placeholder')) ?>">
            </div>
            <p><?= htmlspecialchars(lang('password_recovery_strength')) ?></p>
            <button type="submit" class="btn-submit"><?= htmlspecialchars(lang('password_recovery_title')) ?></button>
        </form>
        <p class="signup-text"><a href="<?= $adminSetup ? '/admin/login' : '/forgot-password' ?>"><?= htmlspecialchars(lang($adminSetup ? 'login' : 'forgot_password')) ?></a></p>
    </div>
</div>
<script src="<?= Asset::url('/Js/password-recovery.js') ?>"></script>
