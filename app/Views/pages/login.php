    <div class="form_account">
        <div class="form-container container">
            <div class="form-title"><?= lang('login') ?></div>

            <?php if (!$adminLogin): ?>
            <div class="social-form">
                <a href="/auth/google/login" class="social-btn btn-google">
                    Google
                    <img src="/images/logos/google.svg" alt="google" class="social-icon">
                </a>
            </div>

            <p class="separator"><span><?= lang('or_separator') ?></span></p>
            <?php endif; ?>

            <?php if (Session::get('password_recovery_success')): ?>
                <p class="signup-text" role="status"><?= htmlspecialchars(lang('password_recovery_success')) ?></p>
                <?php Session::remove('password_recovery_success'); ?>
            <?php endif; ?>

            <?php if (Session::get('login_error')): ?>
                <div style="color: #d9534f; text-align: center; margin-bottom: 15px; font-weight: bold;"><?php echo htmlspecialchars(Session::get('login_error')); ?></div>
            <?php endif; ?>

            <form action="<?= $adminLogin ? '/admin/login' : '/login' ?>" method="POST" class="form">
                <?= CSRF::getField() ?>
                <div class="input-wrapper" >
                    <input type="email" name="email" placeholder="<?= lang('email_placeholder') ?>" required class="input input-mail">
                    <i class="fa-solid fa-envelope icon_form"></i>
                </div>

                <div class="input-wrapper m-none">
                    <input type="password" name="password" placeholder="<?= lang('password_placeholder') ?>" required class="input input-mail">
                    <i class="fa-regular fa-eye-slash icon_form showPss"></i>
                </div>

                <?php if (!$adminLogin): ?>
                <a href="/forgot-password" class="forgot-pass-link"><?= lang('forgot_password') ?></a>
                <?php endif; ?>

                <input type="submit" class="btn-submit" value="<?= lang('login') ?>">

                <?php if (!$adminLogin): ?>
                <p class="signup-text">
                    <?= lang('dont_have_account') ?>
                    <a href="/signup"><?= lang('create_account') ?></a>
                </p>
                <?php endif; ?>
            </form>

        </div>
    </div>
