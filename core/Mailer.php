<?php

class Mailer {
    public static function isConfigured(): bool {
        return self::canSend();
    }

    public static function fromAddress(): string {
        return SMTP_FROM_EMAIL !== '' ? SMTP_FROM_EMAIL : SMTP_USER;
    }

    public static function canSend(): bool {
        return SMTP_HOST !== '' && SMTP_PORT >= 1 && SMTP_PORT <= 65535 && SMTP_USER !== '' && SMTP_PASS !== ''
            && filter_var(self::fromAddress(), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function sendMail(string $to, string $subject, string $message, ?string $html = null, ?string $replyTo = null): bool {
        if (!self::canSend() || !filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($subject) > 256
            || preg_match('/[\x00-\x1f\x7f]/', $subject)) {
            return false;
        }

        $from = self::fromAddress();
        $replyHeader = $replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)
            && !preg_match('/[\x00-\x1f\x7f]/', $replyTo) && strcasecmp($from, $replyTo) !== 0
            ? "Reply-To: <$replyTo>\r\n" : '';
        $timeout = 30;
        $socket = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $error, $timeout);
        if (!$socket) {
            error_log('SMTP connection failed (transport code ' . $errno . ').');
            return false;
        }

        stream_set_timeout($socket, $timeout);
        try {
            self::expect($socket, 'greeting', [220]);
            foreach ([
                ['EHLO localhost', 'EHLO', [250]],
                ['AUTH LOGIN', 'AUTH', [334]],
                [base64_encode(SMTP_USER), 'username', [334]],
                [base64_encode(SMTP_PASS), 'password', [235]],
                ["MAIL FROM:<$from>", 'envelope sender', [250]],
                ["RCPT TO:<$to>", 'recipient', [250, 251]],
                ['DATA', 'DATA', [354]],
            ] as [$command, $stage, $codes]) {
                self::write($socket, $command . "\r\n");
                self::expect($socket, $stage, $codes);
            }

            $fromName = preg_replace('/[\x00-\x1f\x7f]+/', ' ', Setting::getStoreName());
            $fromName = preg_match('/[^\x20-\x7e]/', $fromName) ? self::headerText($fromName) : '"' . addcslashes($fromName, '"\\') . '"';
            $headers = "From: $fromName <$from>\r\nTo: $to\r\nSubject: " . self::headerText($subject)
                . "\r\n" . $replyHeader . "MIME-Version: 1.0\r\n";
            $body = self::textPart('plain', $message);
            if ($html !== null) {
                $boundary = 'mail-' . bin2hex(random_bytes(16));
                $body = "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n--$boundary\r\n"
                    . $body . "\r\n--$boundary\r\n" . self::textPart('html', $html) . "\r\n--$boundary--";
            }
            self::write($socket, self::dataFrame($headers . $body));
            self::expect($socket, 'message acceptance', [250]);
            @fwrite($socket, "QUIT\r\n");
            return true;
        } catch (RuntimeException $failure) {
            error_log($failure->getMessage());
            return false;
        } finally {
            fclose($socket);
        }
    }

    private static function textPart(string $type, string $message): string {
        $header = "Content-Type: text/$type; charset=UTF-8\r\n";
        $message = self::normalizeLines($message);
        if (preg_match('/[^\x09\x0a\x0d\x20-\x7e]|[^\r\n]{999}/', $message)) {
            return $header . "Content-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode($message);
        }
        return $header . "\r\n" . $message;
    }

    private static function headerText(string $value): string {
        return preg_match('/[^\x20-\x7e]/', $value) ? mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n") : $value;
    }

    private static function normalizeLines(string $value): string {
        return preg_replace('/\r\n|\r|\n/', "\r\n", $value);
    }

    private static function dataFrame(string $payload): string {
        $stuffed = preg_replace('/(^|\r\n)\./', '$1..', self::normalizeLines($payload));
        return $stuffed . (str_ends_with($stuffed, "\r\n") ? '' : "\r\n") . ".\r\n";
    }

    private static function write($socket, string $bytes): void {
        $length = strlen($bytes);
        for ($offset = 0; $offset < $length; $offset += $written) {
            $written = @fwrite($socket, substr($bytes, $offset));
            if (!$written) {
                throw new RuntimeException('SMTP transport write failed.');
            }
        }
    }

    private static function expect($socket, string $stage, array $codes): void {
        $code = 0;
        for ($lines = 0; $lines < 50; $lines++) {
            $line = @fgets($socket, 1024);
            if ($line === false || !preg_match('/^([0-9]{3})([ -])/', $line, $match)) {
                break;
            }
            $code = (int)$match[1];
            if ($match[2] === ' ') {
                if (in_array($code, $codes, true)) {
                    return;
                }
                break;
            }
        }
        throw new RuntimeException('SMTP ' . $stage . ' failed (response code ' . $code . ').');
    }
}
