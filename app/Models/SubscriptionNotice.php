<?php

final class SubscriptionNotice {
    private const WELCOME = 'welcome_onboarding';
    private const SETUP_PLACEHOLDER = '%%ADMIN_SETUP_URL%%';

    public static function evaluateAndEnqueue(): int {
        if (!Mailer::isConfigured() || DemoGuard::isEnabled()) {
            return 0;
        }
        $subscription = Plan::subscriptionInfo();
        $type = match ($subscription['state']) {
            'expiring_soon' => match (true) {
                $subscription['days_remaining'] >= 4 => 'expiring_7d',
                $subscription['days_remaining'] >= 2 => 'expiring_3d',
                default => 'expiring_1d',
            },
            'grace' => 'grace_started',
            'expired' => 'expired_locked',
            default => null,
        };
        if ($type === null) {
            return 0;
        }

        $db = Database::getInstance()->getConnection();
        Schema::ensureSubscriptionNotices($db);
        $cycle = substr($subscription['expires_at'], 0, 10);
        $recipients = $db->query('SELECT u.email, u.preferred_lang FROM elogin u WHERE ' . PasswordRecovery::FULL_ADMIN);
        $count = 0;
        foreach ($recipients->fetchAll() as $recipient) {
            if (!filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $locale = self::locale($recipient['preferred_lang']);
            $strings = require APP_DIR . '/Language/' . $locale . '.php';
            $contact = $subscription['renewal_contact'];
            $renewalLink = Plan::renewalLink($contact);
            $details = [$strings['subscription_expiry'] => $subscription['expires_at']];
            if ($subscription['state'] !== 'expiring_soon') {
                $details[$strings['subscription_grace_end']] = $subscription['grace_until'];
            }
            if ($contact !== '' && $renewalLink === '') {
                $details[$strings['subscription_renew']] = $contact;
            }
            $message = match ($subscription['state']) {
                'expiring_soon' => sprintf($strings['subscription_remaining'], $subscription['days_remaining']),
                'grace' => sprintf($strings['subscription_grace_remaining'], $subscription['grace_days_remaining']),
                default => $strings['subscription_locked_message'],
            };
            $entry = self::message($locale, $strings['subscription_' . $subscription['state']], $message, $details,
                $renewalLink === '' ? [] : [$strings['subscription_renew'] => $renewalLink]);
            $count += (int)(self::enqueue($db, $cycle, $type, $recipient['email'], $locale, $entry) !== 0);
        }
        return $count;
    }

    public static function queueWelcome(PDO $db, array $admin): int {
        $locale = self::locale($admin['preferred_lang']);
        $strings = require APP_DIR . '/Language/' . $locale . '.php';
        $subscription = Plan::subscriptionInfo();
        $details = [$strings['subscription_plan'] => $strings['plan_tier_' . Plan::current()]];
        if ($subscription['has_expiry']) {
            $details[$strings['subscription_expiry']] = $subscription['expires_at'];
        }
        $entry = self::message($locale, $strings['subscription_welcome'], $strings['subscription_welcome_message'], $details, [
            $strings['subscription_store_url'] => BASE_URL,
            $strings['subscription_admin_url'] => BASE_URL . 'admin/login',
            $strings['subscription_set_password'] => self::SETUP_PLACEHOLDER,
        ]);
        $cycle = $admin['id'] . ':' . $admin['session_version'] . ':' . bin2hex(random_bytes(4));
        return self::enqueue($db, $cycle, self::WELCOME, $admin['email'], $locale, $entry);
    }

    public static function processBatch(?int $noticeId = null): array {
        if (!Mailer::isConfigured() || DemoGuard::isEnabled()) {
            return ['sent' => 0, 'retried' => 0, 'failed' => 0, 'cancelled' => 0];
        }
        $db = Database::getInstance()->getConnection();
        Schema::ensureSubscriptionNotices($db);
        return MailOutbox::process($db, 'subscription_notices', 'subscription-email',
            static function (array $row) use ($db): ?bool {
                if ($row['notice_type'] !== self::WELCOME) {
                    $recipient = $db->prepare('SELECT 1 FROM elogin u WHERE u.email = ? AND ' . PasswordRecovery::FULL_ADMIN);
                    $recipient->execute([$row['recipient_email']]);
                    return $recipient->fetchColumn() === false ? null
                        : Mailer::sendMail($row['recipient_email'], $row['subject'], $row['body_text'], $row['body_html']);
                }
                if (!str_starts_with(strtolower(BASE_URL), 'https://')) {
                    return false;
                }
                [$id, $version] = explode(':', $row['cycle_key'], 3);
                $recovery = new PasswordRecovery();
                $setup = $recovery->issueAdminSetup((int)$id, $version, $row['recipient_email']);
                if ($setup === null) {
                    return null;
                }
                $sent = false;
                try {
                    $link = BASE_URL . 'admin/login?setup=1&locale=' . self::locale($row['locale']) . '#' . $setup['token'];
                    $sent = Mailer::sendMail($row['recipient_email'], $row['subject'],
                        str_replace(self::SETUP_PLACEHOLDER, $link, $row['body_text']),
                        str_replace(self::SETUP_PLACEHOLDER, self::escape($link), $row['body_html']));
                    return $sent;
                } finally {
                    if (!$sent) {
                        $recovery->discard($setup['reset_id']);
                    }
                }
            }, $noticeId);
    }

    private static function enqueue(PDO $db, string $cycle, string $type, string $email, string $locale, array $entry): int {
        $stmt = $db->prepare('INSERT IGNORE INTO subscription_notices
            (cycle_key, notice_type, recipient_email, locale, subject, body_html, body_text, scheduled_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
        $stmt->execute([$cycle, $type, $email, $locale, ...$entry]);
        return $stmt->rowCount() === 1 ? (int)$db->lastInsertId() : 0;
    }

    private static function message(string $locale, string $title, string $message, array $details, array $links): array {
        $store = Setting::getStoreName($locale);
        $subject = mb_strcut($title . ' · ' . preg_replace('/[\x00-\x1f\x7f]/', ' ', $store), 0, 255, 'UTF-8');
        $direction = Setting::HERO_LOCALES[$locale];
        $plain = [$store, $message, ''];
        $html = '<!doctype html><html lang="' . $locale . '" dir="' . $direction . '"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<body style="margin:0;background:#f4f6f8;color:#17212b;font-family:Arial,sans-serif;padding:12px">'
            . '<main style="max-width:600px;margin:auto;background:#fff;padding:20px;border-radius:12px">'
            . '<h1>' . self::escape($title) . '</h1><p>' . self::escape($store) . '</p><p>' . self::escape($message) . '</p>';
        foreach ($details as $label => $value) {
            $plain[] = $label . ': ' . $value;
            $html .= '<p>' . self::escape($label) . ': <bdi>' . self::escape($value) . '</bdi></p>';
        }
        foreach ($links as $label => $url) {
            $plain[] = $label . ': ' . $url;
            $html .= '<p><a href="' . self::escape($url) . '">' . self::escape($label) . '</a></p>';
        }
        return [$subject, $html . '</main></body></html>', implode("\n", $plain)];
    }

    private static function escape(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function locale(string $locale): string {
        return $locale === 'en' ? 'en' : 'ar';
    }
}
