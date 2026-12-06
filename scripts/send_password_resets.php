<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$root = dirname(__DIR__);
define('APP_DIR', $root . '/app');
require $root . '/config.php';
require $root . '/core/Language.php';
spl_autoload_register(static function (string $class) use ($root): void {
    foreach (['core', 'app/Models'] as $directory) {
        $file = $root . '/' . $directory . '/' . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

if (DemoGuard::isEnabled()) {
    exit(0);
}
$passwordRecoveryEnabled = PasswordRecovery::available();
$subscriptionEmailsEnabled = Mailer::isConfigured();
$orderEmailsEnabled = Plan::hasFeature('order_emails') && $subscriptionEmailsEnabled;
if (!$passwordRecoveryEnabled && !$subscriptionEmailsEnabled) {
    exit(0);
}
$watch = in_array('--watch', $argv, true);
$nextPrune = 0;
$recovery = $passwordRecoveryEnabled ? new PasswordRecovery() : null;
while (true) {
    try {
        if ($subscriptionEmailsEnabled) {
            date_default_timezone_set(Plan::storeTimezone(Database::getInstance()->getConnection()));
            SubscriptionNotice::evaluateAndEnqueue();
            SubscriptionNotice::processBatch();
        }
        if ($orderEmailsEnabled) {
            OrderEmailOutbox::processBatch();
        }
        if ($recovery !== null && time() >= $nextPrune) {
            $recovery->prune();
            $nextPrune = time() + 60;
        }

        for ($processed = 0; $processed < 50; $processed++) {
            $request = $recovery?->next();
            if ($request === null) {
                break;
            }
            $delivery = $recovery->issue($request);
            if ($delivery === null) {
                continue;
            }

            $_SESSION['lang'] = $delivery['preferred_lang'] === 'en' ? 'en' : 'ar';
            Language::load();
            $token = $delivery['token'];
            $link = BASE_URL . 'reset-password#' . $token;
            $sent = false;
            try {
                $sent = Mailer::sendMail($delivery['email'], lang('password_recovery_subject'), sprintf(lang('password_recovery_mail'), $link, $token));
            } catch (Throwable) {
                error_log('Password recovery email could not be delivered.');
            }
            if (!$sent) {
                $recovery->discard($delivery['reset_id']);
            }
        }
    } catch (Throwable) {
        error_log('Recovery worker failed.');
        exit(1);
    }

    if (!$watch) {
        exit(0);
    }
    sleep(5);
}
