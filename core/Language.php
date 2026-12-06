<?php
class Language {
    private static array $translations = [];

    public static function load(): void {
        $lang = $_SESSION['lang'] ?? 'ar';
        $file = APP_DIR . "/Language/{$lang}.php";
        
        if (file_exists($file)) {
            self::$translations = require $file;
        } else {
            self::$translations = require APP_DIR . "/Language/ar.php"; // لغة افتراضية
        }
    }

    public static function get(string $key): string {
        $translation = self::$translations[$key] ?? $key;
        $currentLang = $_SESSION['lang'] ?? 'ar';

        if ($key === 'currency_egp' || $key === 'price_display') {
            return Setting::getCurrency($currentLang);
        }

        if (isset(self::$translations[$key]) && str_contains($translation, ':store')) {
            return str_replace(':store', Setting::getStoreName($currentLang), $translation);
        }

        if (isset(self::$translations[$key]) && str_contains($translation, ':currency')) {
            return str_replace(':currency', htmlspecialchars(Setting::getCurrency($currentLang), ENT_QUOTES, 'UTF-8'), $translation);
        }

        return $translation;
    }
}

// دالة مساعدة (Helper) نستخدمها مباشرة في واجهات الـ HTML
function lang(string $key): string {
    return Language::get($key);
}

// دالة لجلب الحقول الديناميكية من قاعدة البيانات حسب اللغة
function langField(array $row, string $field): string {
    $lang = $_SESSION['lang'] ?? 'ar';
    if ($lang === 'en' && !empty($row[$field . '_en'])) {
        return $row[$field . '_en'];
    }
    return $row[$field] ?? '';
}