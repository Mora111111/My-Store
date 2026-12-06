<div class="form_account">
    <div class="form-container container">
        <h1 class="form-title"><?= htmlspecialchars(lang('forgot_password')) ?></h1>
        <?php if ($notice !== null): ?>
            <p class="signup-text" role="status"><?= htmlspecialchars(lang($notice)) ?></p>
        <?php endif; ?>
        <?php if ($notice === 'password_recovery_support'): ?>
            <p class="signup-text"><a href="/contact"><?= htmlspecialchars(lang('contact_us')) ?></a></p>
        <?php else: ?>
            <form action="/forgot-password" method="POST" class="form">
                <?= CSRF::getField() ?>
                <p><?= htmlspecialchars(lang('password_recovery_email')) ?></p>
                <div class="input-wrapper">
                    <input type="email" name="email" maxlength="255" autocomplete="email" required class="input input-mail"
                        placeholder="<?= htmlspecialchars(lang('email_placeholder')) ?>" aria-label="<?= htmlspecialchars(lang('email_placeholder')) ?>">
                    <i class="fa-solid fa-envelope icon_form" aria-hidden="true"></i>
                </div>
                <button type="submit" class="btn-submit"><?= htmlspecialchars(lang('password_recovery_send')) ?></button>
            </form>
        <?php endif; ?>
        <p class="signup-text"><a href="/login"><?= htmlspecialchars(lang('login')) ?></a></p>
    </div>
</div>
