<?php
class CSRF {
    public static function generate(): string {
        $token = Session::get('csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set('csrf_token', $token);
        }
        return $token;
    }

    public static function validate(mixed $token): bool {
        $expected = Session::get('csrf_token');
        return is_string($expected) && $expected !== '' && is_string($token) && $token !== ''
            && hash_equals($expected, $token);
    }

    public static function action(string $path, string $label, string $class = '', array $fields = [], string $style = ''): string {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $form = '<form class="inline-security-action" method="post" action="' . $escape($path) . '">' . self::getField();
        foreach ($fields as $name => $value) {
            $form .= '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
        }
        return $form . '<button type="submit" class="' . $escape($class) . '" style="' . $escape($style) . '">' . $label . '</button></form>';
    }

    public static function languageButton(string $locale, string $label, string $class = '', string $style = ''): string {
        return self::action('/switch-lang', $label, $class, [
            'lang' => $locale,
            'return_to' => RequestContext::localPath($_SERVER['REQUEST_URI'] ?? '/'),
        ], $style);
    }
    public static function getField(): string {
        return '<input type="hidden" name="csrf_token" value="' . self::generate() . '">';
    }
}
