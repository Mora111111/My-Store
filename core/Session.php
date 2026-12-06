<?php
class Session {
    public static function set(string $key, $value): void { $_SESSION[$key] = $value; }
    public static function get(string $key) { return $_SESSION[$key] ?? null; }
    public static function remove(string $key): void { unset($_SESSION[$key]); }
    public static function start(): void {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => SESSION_COOKIE_SECURE || RequestContext::isHttps() || str_starts_with(BASE_URL, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function destroy(): void {
        $cookie = session_get_cookie_params();
        unset($cookie['lifetime']);
        $cookie['expires'] = time() - 3600;
        setcookie(session_name(), '', $cookie);
        session_unset();
        session_destroy();
    }
    public static function isLoggedIn(): bool { return isset($_SESSION['user_id']); }

    public static function authenticate(array $user): void {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Could not rotate the authenticated session');
        }
        $_SESSION = [
            'user_id' => (int)$user['id'],
            'user_name' => $user['name'],
            'user_email' => $user['email'],
            'user_role' => $user['role'],
            'admin_permissions' => $user['admin_permissions'],
            'branch_id' => $user['branch_id'] ?? null,
            'user_session_version' => (int)$user['session_version'],
            'authenticated_at' => time(),
            'authenticated_activity' => time(),
            'lang' => in_array($user['preferred_lang'] ?? '', ['ar', 'en'], true) ? $user['preferred_lang'] : 'ar',
        ];
    }

    public static function verifyIdentity(): bool {
        if (!self::isLoggedIn() && !isset($_SESSION['user_role'])) {
            return true;
        }

        $id = (int)($_SESSION['user_id'] ?? 0);
        $user = $id > 0 ? (new User())->findById($id) : false;
        $now = time();
        $started = (int)($_SESSION['authenticated_at'] ?? 0);
        $activity = (int)($_SESSION['authenticated_activity'] ?? 0);
        if ($user && !$user['is_banned'] && $started + 43200 > $now && $activity + 1800 > $now
            && in_array($user['role'], ['user', 'admin'], true)
            && $user['role'] === ($_SESSION['user_role'] ?? null)
            && (int)$user['session_version'] === ($_SESSION['user_session_version'] ?? null)) {
            $_SESSION['authenticated_activity'] = $now;
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['admin_permissions'] = $user['admin_permissions'];
            $_SESSION['branch_id'] = $user['branch_id'] ?? null;
            return true;
        }

        $locale = $_SESSION['lang'] ?? 'ar';
        $_SESSION = ['lang' => in_array($locale, ['ar', 'en'], true) ? $locale : 'ar'];
        if (!session_regenerate_id(true)) {
            self::destroy();
            return false;
        }
        self::set('login_error', lang($user && $user['is_banned'] ? 'account_banned_msg' : 'auth_session_expired'));
        return false;
    }

    private const UNKNOWN = 'غير محدد';
    private const GEO_USER_AGENT = 'MyStoreGeoResolver/1.0';
    private const OFFLINE_TTL = 300;

    private static function normalizeKey(string $value): string {
        $v = mb_strtolower(trim($value), 'UTF-8');
        $v = preg_replace('/[\x{0640}]/u', '', $v);
        $v = preg_replace('/[\x{064B}-\x{0652}]/u', '', $v);
        $v = preg_replace('/[\x{0622}\x{0623}\x{0625}]/u', '', $v);
        $v = preg_replace('/[ـ]/u', '', $v);
        $v = preg_replace('/^(?:محافظه|محافظة|governorate|gov\.?)\s+/u', '', $v);
        $v = preg_replace('/\s+(?:محافظه|محافظة|governorate|gov\.?)$/u', '', $v);
        $v = preg_replace('/^al[\s\-_]+/u', '', $v);
        $v = preg_replace('/[\s\-_.,]+/u', ' ', $v);
        return trim($v);
    }

    public static function governorateMap(): array {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [
            'القاهرة' => ['cairo', 'cairo gov', 'qahirah', 'qahira', 'alcairo', 'kairo', 'القاهره', 'القاهرة'],
            'الجيزة' => ['giza', 'giza gov', 'jiza', 'jizzah', 'gizeh', 'الجيزه', 'الجيزة', '6th of october', '6th october', 'sixth of october', 'october 6', '6 october', 'city of 6th october', '٦ أكتوبر', '٦ أكتوبر', 'مدينه ٦ أكتوبر'],
            'الإسكندرية' => ['alexandria', 'alexanderia', 'alex', 'alex gov', 'الاسكندريه', 'الإسكندرية'],
            'الدقهلية' => ['dakahlia', 'dakahlia gov', 'dakahlia governorate', 'mansoura', 'mansourah', 'منصورة', 'الدقهليه', 'الدقهلية'],
            'الشرقية' => ['sharqia', 'sharqia gov', 'sharqia governorate', 'zagazig', 'الزقازيق', 'الشرقيه', 'الشرقية'],
            'القليوبية' => ['qalyubia', 'qaliubia', 'qalyubia gov', 'qalyubia governorate', 'benha', 'banha', 'banna', 'بنها', 'القليوبيه', 'القليوبية'],
            'الغربية' => ['gharbia', 'gharbia gov', 'gharbia governorate', 'tanta', 'طنطا', 'الغربيه', 'الغربية'],
            'المنوفية' => ['menofia', 'menoufia', 'monofia', 'menoufia gov', 'shibin el kom', 'shibin elkom', 'shebin el kom', 'شبين الكوم', 'المنوفيه', 'المنوفية'],
            'البحيرة' => ['beheira', 'behera', 'beheira gov', 'damanhour', 'damanhur', 'دمنهور', 'البحيره', 'البحيرة'],
            'كفر الشيخ' => ['kafr el sheikh', 'kafr el shikh', 'kafr elsheikh', 'kafr sheikh', 'kafr elsheikh', 'كفر الشيخ'],
            'دمياط' => ['damietta', 'damiatta', 'damiat', 'دمياط'],
            'بورسعيد' => ['port said', 'portsaid', 'port saeed', 'بورسعيد'],
            'الإسماعيلية' => ['ismailia', 'ismailia gov', 'ismailia governorate', 'ismailia city', 'الاسماعيله', 'الإسماعيلية'],
            'السويس' => ['suez', 'suez gov', 'suez governorate', 'السويس'],
            'الفيوم' => ['faiyum', 'fayoum', 'faoum', 'faiyum gov', 'الفيوم'],
            'بني سويف' => ['beni suef', 'beni suif', 'beni suif gov', 'beni suyef', 'بنى سويف', 'بني سويف'],
            'المنيا' => ['minya', 'minya gov', 'minya governorate', 'al minya', 'المنيا', 'المنياه'],
            'أسيوط' => ['asyut', 'asuit', 'assiut', 'asyout', 'asiut', 'أسيوط'],
            'سوهاج' => ['sohag', 'sohag gov', 'sohag governorate', 'سوهاج'],
            'قنا' => ['qena', 'qena gov', 'qena governorate', 'قنا'],
            'الأقصر' => ['luxor', 'luxor gov', 'luxor governorate', 'الاقصر', 'الأقصر'],
            'أسوان' => ['aswan', 'assuan', 'aswan gov', 'اسوان', 'أسوان'],
            'البحر الأحمر' => ['red sea', 'red sea gov', 'redsea', 'bahr el ahmar', 'البحر الاحمر', 'البحر الأحمر'],
            'الوادي الجديد' => ['new valley', 'newvalley', 'wadi el nidar', 'wadi al nidar', 'الوادي الجديد'],
            'مطروح' => ['matrouh', 'matruh', 'maritut', 'matrooh', 'مطروح'],
            'شمال سيناء' => ['north sinai', 'northsinai', 'shimal sina', 'شمال سيناء'],
            'جنوب سيناء' => ['south sinai', 'southsinai', 'shomul sina', 'جنوب سيناء'],
        ];
        return $map;
    }

    private static function cityToGovernorateMap(): array {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [
            'hurghada' => 'البحر الأحمر',
            'hurghada red sea' => 'البحر الأحمر',
            'الغردقه' => 'البحر الأحمر',
            'الغردقة' => 'البحر الأحمر',
            'سمرقان' => 'البحر الأحمر',
            'sharm el sheikh' => 'جنوب سيناء',
            'sharm elsheikh' => 'جنوب سيناء',
            'sharm el sheikh south sinai' => 'جنوب سيناء',
            'شرم الشيخ' => 'جنوب سيناء',
            'شرم الشيش' => 'جنوب سيناء',
            'dahab' => 'جنوب سيناء',
            'دهب' => 'جنوب سيناء',
            'nagaa hammadi' => 'البحر الأحمر',
            'نجا حمادي' => 'البحر الأحمر',
            'مرسى مراد' => 'البحر الأحمر',
            'sidi barrani' => 'مطروح',
            'مرسى مطروح' => 'مطروح',
            'marsa matruh' => 'مطروح',
            '6th of october city' => 'الجيزة',
            'sheikh zayed' => 'الجيزة',
            'الشيخ زايد' => 'الجيزة',
            'october city' => 'الجيزة',
            'مدينة نصر' => 'القاهرة',
            'مدينة ٦ أكتوبر' => 'الجيزة',
            'المحلة الكبرى' => 'الغربية',
            'smouha' => 'الإسكندرية',
            'سمكرة' => 'الإسكندرية',
            'برج العرب' => 'الإسكندرية',
            'burg el arab' => 'الإسكندرية',
        ];
        return $map;
    }

    private static function countryTable(): array {
        static $table = null;
        if ($table !== null) {
            return $table;
        }
        $table = [
            'EG' => ['ar' => 'مصر', 'en' => 'Egypt', 'alias' => []],
            'SA' => ['ar' => 'السعودية', 'en' => 'Saudi Arabia', 'alias' => ['saudi']],
            'AE' => ['ar' => 'الإمارات', 'en' => 'United Arab Emirates', 'alias' => ['uae']],
            'KW' => ['ar' => 'الكويت', 'en' => 'Kuwait', 'alias' => []],
            'QA' => ['ar' => 'قطر', 'en' => 'Qatar', 'alias' => []],
            'BH' => ['ar' => 'البحرين', 'en' => 'Bahrain', 'alias' => []],
            'OM' => ['ar' => 'عُمان', 'en' => 'Oman', 'alias' => []],
            'JO' => ['ar' => 'الأردن', 'en' => 'Jordan', 'alias' => []],
            'LB' => ['ar' => 'لبنان', 'en' => 'Lebanon', 'alias' => []],
            'IQ' => ['ar' => 'العراق', 'en' => 'Iraq', 'alias' => []],
            'LY' => ['ar' => 'ليبيا', 'en' => 'Libya', 'alias' => []],
            'SD' => ['ar' => 'السودان', 'en' => 'Sudan', 'alias' => []],
            'SS' => ['ar' => 'جنوب السودان', 'en' => 'South Sudan', 'alias' => ['southern sudan']],
            'MA' => ['ar' => 'المغرب', 'en' => 'Morocco', 'alias' => []],
            'TN' => ['ar' => 'تونس', 'en' => 'Tunisia', 'alias' => []],
            'DZ' => ['ar' => 'الجزائر', 'en' => 'Algeria', 'alias' => []],
            'PS' => ['ar' => 'فلسطين', 'en' => 'Palestine', 'alias' => ['palestinian territory']],
            'SY' => ['ar' => 'سوريا', 'en' => 'Syria', 'alias' => ['syrian arab republic']],
            'YE' => ['ar' => 'اليمن', 'en' => 'Yemen', 'alias' => []],
            'US' => ['ar' => 'الولايات المتحدة', 'en' => 'United States', 'alias' => ['usa', 'united states of america', 'us', 'america']],
            'GB' => ['ar' => 'المملكة المتحدة', 'en' => 'United Kingdom', 'alias' => ['uk', 'great britain', 'britain', 'england']],
            'DE' => ['ar' => 'ألمانيا', 'en' => 'Germany', 'alias' => []],
            'FR' => ['ar' => 'فرنسا', 'en' => 'France', 'alias' => []],
            'TR' => ['ar' => 'تركيا', 'en' => 'Turkey', 'alias' => ['turkiye', 'türkiye']],
            'RU' => ['ar' => 'روسيا', 'en' => 'Russia', 'alias' => ['russian federation']],
            'CN' => ['ar' => 'الصين', 'en' => 'China', 'alias' => ['peoples republic of china']],
            'JP' => ['ar' => 'اليابان', 'en' => 'Japan', 'alias' => []],
            'IN' => ['ar' => 'الهند', 'en' => 'India', 'alias' => []],
            'PK' => ['ar' => 'باكستان', 'en' => 'Pakistan', 'alias' => []],
            'ID' => ['ar' => 'إندونيسيا', 'en' => 'Indonesia', 'alias' => []],
            'MY' => ['ar' => 'ماليزيا', 'en' => 'Malaysia', 'alias' => []],
            'CA' => ['ar' => 'كندا', 'en' => 'Canada', 'alias' => []],
            'AU' => ['ar' => 'أستراليا', 'en' => 'Australia', 'alias' => []],
            'NZ' => ['ar' => 'نيوزيلندا', 'en' => 'New Zealand', 'alias' => []],
            'IT' => ['ar' => 'إيطاليا', 'en' => 'Italy', 'alias' => []],
            'ES' => ['ar' => 'إسبانيا', 'en' => 'Spain', 'alias' => []],
            'NL' => ['ar' => 'هولندا', 'en' => 'Netherlands', 'alias' => ['the netherlands', 'holland']],
            'BE' => ['ar' => 'بلجيكا', 'en' => 'Belgium', 'alias' => []],
            'SE' => ['ar' => 'السويد', 'en' => 'Sweden', 'alias' => []],
            'NO' => ['ar' => 'النرويج', 'en' => 'Norway', 'alias' => []],
            'DK' => ['ar' => 'الدنمارك', 'en' => 'Denmark', 'alias' => []],
            'FI' => ['ar' => 'فنلندا', 'en' => 'Finland', 'alias' => []],
            'CH' => ['ar' => 'سويسرا', 'en' => 'Switzerland', 'alias' => []],
            'AT' => ['ar' => 'النمسا', 'en' => 'Austria', 'alias' => []],
            'IE' => ['ar' => 'أيرلندا', 'en' => 'Ireland', 'alias' => []],
            'PT' => ['ar' => 'البرتغال', 'en' => 'Portugal', 'alias' => []],
            'GR' => ['ar' => 'اليونان', 'en' => 'Greece', 'alias' => []],
            'BR' => ['ar' => 'البرازيل', 'en' => 'Brazil', 'alias' => []],
            'MX' => ['ar' => 'المكسيك', 'en' => 'Mexico', 'alias' => []],
            'ZA' => ['ar' => 'جنوب أفريقيا', 'en' => 'South Africa', 'alias' => []],
            'NG' => ['ar' => 'نيجيريا', 'en' => 'Nigeria', 'alias' => []],
            'KE' => ['ar' => 'كينيا', 'en' => 'Kenya', 'alias' => []],
            'ET' => ['ar' => 'إثيوبيا', 'en' => 'Ethiopia', 'alias' => []],
        ];
        return $table;
    }

    private static function resolveCountryCode(string $name): string {
        static $index = null;
        if ($index === null) {
            $index = [];
            foreach (self::countryTable() as $code => $entry) {
                $index[self::normalizeKey((string)$entry['ar'])] = $code;
                $index[self::normalizeKey((string)$entry['en'])] = $code;
                $index[strtolower($code)] = $code;
                foreach ((array)$entry['alias'] as $alias) {
                    $index[self::normalizeKey((string)$alias)] = $code;
                }
            }
        }
        $key = self::normalizeKey($name);
        if ($key === '') {
            return '';
        }
        return $index[$key] ?? '';
    }

    public static function countryNameMap(): array {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        foreach (self::countryTable() as $code => $entry) {
            $map[$code] = (string)$entry['ar'];
        }
        return $map;
    }

    public static function normalizeLocation(string $country, string $countryCode, string $region, string $city): array {
        $countryCode = strtoupper(trim($countryCode));
        $country = trim($country);
        $region = trim($region);
        $city = trim($city);

        $lowCountry = mb_strtolower($country, 'UTF-8');
        $nameCode = self::resolveCountryCode($country);
        $isEgypt = ($countryCode === 'EG')
            || ($nameCode === 'EG')
            || in_array($lowCountry, ['egypt', 'مصر'], true)
            || in_array(self::normalizeKey($country), ['egypt', 'مصر'], true);

        if ($isEgypt) {
            $governorate = self::resolveGovernorate($region !== '' ? $region : $city);
            $resolvedCity = self::resolveGovernorate($city);
            if ($resolvedCity === '' || $resolvedCity === $governorate || self::normalizeKey($resolvedCity) === self::normalizeKey($governorate)) {
                $resolvedCity = '';
            }
            return [
                'country' => 'مصر',
                'country_code' => 'EG',
                'region' => $governorate !== '' ? $governorate : self::UNKNOWN,
                'city' => $resolvedCity !== '' ? $resolvedCity : ($governorate !== '' ? $governorate : self::UNKNOWN),
            ];
        }

        $names = self::countryNameMap();

        if ($countryCode === '' || !isset($names[$countryCode])) {
            if ($nameCode !== '') {
                $countryCode = $nameCode;
            }
        }

        if ($country === '' || self::normalizeKey($country) === self::normalizeKey(self::UNKNOWN)) {
            $country = isset($names[$countryCode]) ? $names[$countryCode] : ($countryCode !== '' ? $countryCode : self::UNKNOWN);
        } elseif ($nameCode !== '' && isset($names[$nameCode])) {
            $country = $names[$nameCode];
        }

        $resolvedRegion = trim($region);
        if ($resolvedRegion === '' || self::normalizeKey($resolvedRegion) === self::normalizeKey(self::UNKNOWN)) {
            $resolvedRegion = trim($city);
        }
        if ($resolvedRegion === '' || self::normalizeKey($resolvedRegion) === self::normalizeKey(self::UNKNOWN)) {
            $resolvedRegion = self::UNKNOWN;
        }

        $resolvedCity = trim($city);
        if ($resolvedCity === '' || self::normalizeKey($resolvedCity) === self::normalizeKey($resolvedRegion)) {
            $resolvedCity = $resolvedRegion;
        }

        return [
            'country' => $country,
            'country_code' => $countryCode,
            'region' => $resolvedRegion,
            'city' => $resolvedCity,
        ];
    }

    private static function resolveGovernorate(string $value): string {
        $key = self::normalizeKey($value);
        if ($key === '' || self::normalizeKey($key) === self::normalizeKey(self::UNKNOWN)) {
            return '';
        }
        $cityMap = self::cityToGovernorateMap();
        if (isset($cityMap[$key])) {
            return $cityMap[$key];
        }
        foreach (self::governorateMap() as $canonical => $variants) {
            if (self::normalizeKey($canonical) === $key) {
                return $canonical;
            }
            foreach ($variants as $variant) {
                if (self::normalizeKey($variant) === $key) {
                    return $canonical;
                }
            }
        }
        return '';
    }

    private static function isPublicIp(string $ip): bool {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private static function isTrackableRequest(): bool {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: $uri);

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'HEAD' || $method === 'OPTIONS') {
            return false;
        }

        $extension = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        $staticExtensions = [
            'css', 'js', 'mjs', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg', 'ico',
            'webmanifest', 'xml', 'txt', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp3', 'mp4',
            'webm', 'ogg', 'wav', 'avi', 'mov', 'pdf', 'zip', 'rar', '7z', 'json', 'csv',
        ];
        if ($extension !== '' && in_array($extension, $staticExtensions, true)) {
            return false;
        }

        $agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($agent !== '' && preg_match('/render|uptimerobot|pingdom|statuscake|gtmetrix|googlehc|kube-probe|go-http-client|curl|wget|python-requests|node-fetch|headlesschrome|libwww-perl|java\/|okhttp|axios/i', $agent)) {
            return false;
        }

        if (empty($_SERVER['HTTP_ACCEPT_LANGUAGE']) && $path === '/') {
            return false;
        }

        return true;
    }

    public static function analyticsKey(): ?string {
        $id = session_id();
        if ($id === '') {
            return null;
        }
        $key = ANALYTICS_KEY;
        if ($key === '') {
            $key = self::get('analytics_salt');
            if (!is_string($key)) {
                $key = bin2hex(random_bytes(32));
                self::set('analytics_salt', $key);
            }
        }
        return 'h1:' . hash_hmac('sha256', $id, $key);
    }

    private static function curlGet(string $url, int $connectMs = 1200, int $totalMs = 1800): ?string {
        if (!function_exists('curl_init')) {
            return null;
        }
        $handle = curl_init($url);
        if ($handle === false) {
            return null;
        }
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT_MS, $connectMs);
        curl_setopt($handle, CURLOPT_TIMEOUT_MS, $totalMs);
        curl_setopt($handle, CURLOPT_USERAGENT, self::GEO_USER_AGENT);
        curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($handle, CURLOPT_ACCEPT_ENCODING, '');
        $body = curl_exec($handle);
        $error = curl_error($handle);
        curl_close($handle);
        if ($body === false || $body === '' || $error !== '') {
            return null;
        }
        return (string)$body;
    }

    public static function locationComplete(array $location): bool {
        $country = trim((string)($location['country'] ?? ''));
        $region = trim((string)($location['region'] ?? ''));
        return $country !== '' && $country !== self::UNKNOWN && $region !== '' && $region !== self::UNKNOWN;
    }

    private static function isGenericEgyptGateway(?array $location): bool {
        if (!is_array($location)) {
            return false;
        }
        if (strtoupper((string)($location['country_code'] ?? '')) !== 'EG') {
            return false;
        }
        return in_array(trim((string)($location['region'] ?? '')), ['القاهرة', 'الجيزة'], true);
    }

    private static function resolveFromOrderAddress($db, int $userId): ?array {
        if ($db === null || $userId <= 0) {
            return null;
        }
        try {
            $stmt = $db->prepare("SELECT city, governorate FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $candidates = [
                trim((string)($row['governorate'] ?? '')),
                trim((string)($row['city'] ?? '')),
            ];
            foreach ($candidates as $candidate) {
                if ($candidate === '' || $candidate === self::UNKNOWN) {
                    continue;
                }
                $governorate = self::resolveGovernorate($candidate);
                if ($governorate !== '') {
                    return self::normalizeLocation('مصر', 'EG', $governorate, $governorate);
                }
            }
        } catch (Throwable $e) {
        }
        return null;
    }

    public static function resolveProviders(string $ip, $userId = null): array {
        $db = null;
        try {
            $db = Database::getInstance()->getConnection();
        } catch (Throwable $e) {
        }

        if ($userId !== null && is_numeric($userId)) {
            $fromOrder = self::resolveFromOrderAddress($db, (int)$userId);
            if ($fromOrder !== null) {
                return $fromOrder;
            }
        }

        if (!self::isPublicIp($ip)) {
            return self::normalizeLocation(self::UNKNOWN, '', '', '');
        }

        return self::fetchTierTwo($ip) ?? self::normalizeLocation(self::UNKNOWN, '', '', '');
    }

    private static function fetchTierTwo(string $ip): ?array {
        $raw = self::curlGet('https://ipwho.is/' . rawurlencode($ip), 1500, 2500);
        if ($raw === null) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['success'] ?? false) === false) {
            return null;
        }
        return self::normalizeLocation(
            (string)($data['country'] ?? ''),
            (string)($data['country_code'] ?? ''),
            (string)($data['region'] ?? ''),
            (string)($data['city'] ?? '')
        );
    }


    private static function getVisitorLocation(): array {
        $ip = RequestContext::clientIp();
        $cached = self::get('visitor_location');
        if (is_array($cached) && ($cached['ip'] ?? null) === $ip && ($cached['expires_at'] ?? 0) > time()) {
            return $cached;
        }
        $resolved = self::resolveProviders($ip, self::get('user_id'));
        $resolved['ip'] = $ip;
        $resolved['expires_at'] = time() + 600;
        self::set('visitor_location', $resolved);
        return $resolved;
    }

    public static function ensureOnlineSchema(): void {
        $db = Database::getInstance()->getConnection();
        Schema::table($db, 'online_users', "CREATE TABLE IF NOT EXISTS online_users (
            session_id VARCHAR(255) NOT NULL PRIMARY KEY,
            user_id INT NULL,
            user_name VARCHAR(255) NULL,
            last_activity INT NOT NULL,
            ip_address VARCHAR(64) NULL,
            country VARCHAR(120) NULL,
            country_code VARCHAR(10) NULL,
            region VARCHAR(120) NULL,
            city VARCHAR(120) NULL,
            current_page VARCHAR(255) NULL,
            device_type VARCHAR(30) NULL,
            CONSTRAINT chk_online_session_key CHECK (session_id REGEXP '^h1:[0-9a-f]{64}$'),
            KEY idx_online_activity (last_activity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        if (Schema::allowsDdl()) {
            Schema::columns($db, 'online_users', [
                'user_id' => 'INT NULL', 'user_name' => 'VARCHAR(255) NULL', 'ip_address' => 'VARCHAR(64) NULL',
                'country' => 'VARCHAR(120) NULL', 'country_code' => 'VARCHAR(10) NULL', 'region' => 'VARCHAR(120) NULL',
                'city' => 'VARCHAR(120) NULL', 'current_page' => 'VARCHAR(255) NULL', 'device_type' => 'VARCHAR(30) NULL',
            ]);
        }
    }

    public static function trackOnline(): void {
        if (!self::isTrackableRequest()) {
            return;
        }
        $sessionId = self::analyticsKey();
        if (!$sessionId) {
            return;
        }

        $ip = RequestContext::clientIp();
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return;
        }
        if (!self::isPublicIp($ip)) {
            return;
        }

        try {
            self::ensureOnlineSchema();
            $db = Database::getInstance()->getConnection();
            $time = time();

            $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
            $userName = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : null;

            $location = self::getVisitorLocation();

            $deviceType = preg_match('/Mobile|Android|iPhone|iPad/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'Mobile' : 'Desktop';
            $currentPage = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
            if ($currentPage === '') {
                $currentPage = '/';
            }
            if (strlen($currentPage) > 255) {
                $currentPage = substr($currentPage, 0, 255);
            }

            $stmt = $db->prepare("
                INSERT INTO online_users (session_id, user_id, user_name, last_activity, ip_address, country, country_code, region, city, current_page, device_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                user_name = VALUES(user_name),
                last_activity = VALUES(last_activity),
                ip_address = VALUES(ip_address),
                country = VALUES(country),
                country_code = VALUES(country_code),
                region = VALUES(region),
                city = VALUES(city),
                current_page = VALUES(current_page),
                device_type = VALUES(device_type)
            ");
            $stmt->execute([
                $sessionId,
                $userId,
                $userName,
                $time,
                $ip,
                $location['country'] ?? self::UNKNOWN,
                $location['country_code'] ?? '',
                $location['region'] ?? self::UNKNOWN,
                $location['city'] ?? self::UNKNOWN,
                $currentPage,
                $deviceType,
            ]);


            $db->prepare("DELETE FROM online_users WHERE last_activity < ? OR session_id NOT LIKE 'h1:%'")->execute([$time - self::OFFLINE_TTL]);
        } catch (Throwable $e) {
        }
    }

    public static function forceResolveIp(string $ip, $userId = null): ?array {
        $ip = trim($ip);
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP) || !self::isPublicIp($ip)) {
            return null;
        }

        $resolved = self::resolveProviders($ip, $userId);
        if (!is_array($resolved) || !self::locationComplete($resolved)) {
            $_SESSION['geo_force_failures'] = (int)($_SESSION['geo_force_failures'] ?? 0) + 1;
            return null;
        }

        unset($_SESSION['geo_force_failures']);


        return $resolved;
    }

    public static function saveVisitorLocation(array $payload): bool {
        $key = self::analyticsKey();
        if ($key === null) {
            return false;
        }
        $parts = [];
        foreach (['country', 'country_code', 'region', 'city'] as $field) {
            $value = $payload[$field] ?? '';
            if (!is_string($value) || strlen($value) > 480 || !preg_match('/^[^\p{Cc}<>]*$/uD', $value)) {
                return false;
            }
            $parts[] = mb_substr(trim($value), 0, $field === 'country_code' ? 2 : 120);
        }
        $location = self::normalizeLocation(...$parts);
        if (!self::locationComplete($location)) {
            return false;
        }
        self::ensureOnlineSchema();
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare('UPDATE online_users SET country = ?, country_code = ?, region = ?, city = ? WHERE session_id = ? AND last_activity >= ?');
        $stmt->execute([$location['country'], $location['country_code'], $location['region'], $location['city'], $key, time() - self::OFFLINE_TTL]);
        if ($stmt->rowCount() === 0) {
            $active = $db->prepare('SELECT 1 FROM online_users WHERE session_id = ? AND last_activity >= ?');
            $active->execute([$key, time() - self::OFFLINE_TTL]);
            if (!$active->fetchColumn()) {
                return false;
            }
        }
        self::set('visitor_location', $location + ['ip' => RequestContext::clientIp(), 'expires_at' => time() + 600]);
        return true;
    }

    public static function getOnlineCount(): int {
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("SELECT COUNT(*) FROM online_users WHERE last_activity >= ? AND session_id LIKE 'h1:%'");
            $stmt->execute([time() - self::OFFLINE_TTL]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}
