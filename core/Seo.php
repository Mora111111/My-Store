<?php

final class Seo {
    public const PRODUCT_IMAGE_FIELDS = ['image_url', 'image_2', 'image_3', 'image_4'];

    public static function url(string $path): string {
        $base = rtrim(BASE_URL, '/');
        if ($base === '') {
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            $scheme = RequestContext::isHttps() ? 'https' : 'http';
            $base = preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::[0-9]{1,5})?$/iD', $host)
                && filter_var("$scheme://$host", FILTER_VALIDATE_URL) ? "$scheme://$host" : '';
        }
        return $base . $path;
    }

    public static function categoryPath(string $slug): string {
        return '/products?category=' . rawurlencode($slug);
    }

    public static function productPath(int $id): string {
        return '/product?id=' . $id;
    }

    public static function render(?array $product = null, ?string $price = null, ?array $catalog = null): void {
        $path = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
        $name = Setting::getStoreName();
        $label = match ($path) {
            '/' => lang('lp_meta_title'),
            '/store' => lang('home'),
            '/products' => lang('products'),
            '/about' => Setting::getPageText('about', 'title'),
            '/services' => Setting::getPageText('services', 'title'),
            '/contact' => lang('contact'),
            '/privacy' => lang('lp_footer_privacy'),
            '/terms' => lang('lp_footer_terms'),
            '/checkout' => lang('summary_title'),
            '/login' => lang('login'),
            default => '',
        };
        $description = match ($path) {
            '/' => Setting::getHeroText('landing', 'description'),
            '/store' => Setting::getHeroText('store', 'description'),
            '/products' => lang('seo_catalog_description'),
            '/about' => Setting::getPageText('about', 'story_1'),
            '/services' => Setting::getPageText('services', 'intro') ?: lang('seo_services_description'),
            '/contact' => lang('seo_contact_description'),
            '/privacy' => lang('policy_privacy_intro'),
            '/terms' => lang('policy_terms_intro'),
            default => '',
        };
        $image = Setting::getLogoUrl();
        $category = $catalog['filters']['categories'] ?? [];
        if ($path === '/products' && count($category) === 1 && isset($catalog['categories'][$category[0]])) {
            $label = Category::getLocalizedName($catalog['categories'][$category[0]]);
            $description = str_replace('{category}', $label, lang('seo_category_description'));
            $path = self::categoryPath($category[0]);
        }

        if ($product !== null) {
            $label = langField($product, 'title');
            $description = langField($product, 'description') ?: $label;
            foreach (self::PRODUCT_IMAGE_FIELDS as $field) {
                $candidate = Product::getImageUrl($product[$field] ?? null, '');
                if (str_starts_with($candidate, 'data:')) {
                    $image = '/product-image?' . http_build_query(['id' => (int)$product['id'], 'image' => $field]);
                    break;
                }
                if ($candidate !== '' && !in_array(parse_url($candidate, PHP_URL_PATH), ['/images/logos/logo.png', '/' . Setting::DEFAULT_STORE_IMAGE], true)) {
                    $image = $candidate;
                    break;
                }
            }
            $path = self::productPath((int)$product['id']);
        }

        $title = $label === '' ? $name : "$label · $name";
        $description = self::plainText($description) ?: self::plainText($title);
        $canonical = self::url($path);
        $image = self::imageUrl($image);
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<title>' . $escape($title) . "</title>\n";
        echo '<meta name="description" content="' . $escape($description) . '">' . "\n";
        echo '<link rel="canonical" href="' . $escape($canonical) . '">' . "\n";
        $tags = ['title' => $title, 'description' => $description, 'type' => $product === null ? 'website' : 'product',
            'url' => $canonical, 'image' => $image];
        foreach ($tags as $tag => $value) {
            echo '<meta property="og:' . $tag . '" content="' . $escape($value) . '">' . "\n";
        }

        if ($product !== null && $price !== null) {
            $currency = strtoupper(Setting::getCurrency('en'));
            $brand = trim((string)($product['brand'] ?? ''));
            $data = [
                '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $label,
                'description' => $description, 'image' => $image,
                'offers' => [
                    '@type' => 'Offer', 'url' => $canonical, 'price' => $price,
                    'priceCurrency' => preg_match('/^[A-Z]{3}$/D', $currency) ? $currency : Payment::CURRENCY,
                    'availability' => 'https://schema.org/' . ((int)$product['quantity'] > 0 ? 'InStock' : 'OutOfStock'),
                ],
            ];
            if ($brand !== '') {
                $data['brand'] = ['@type' => 'Brand', 'name' => $brand];
            }
            echo '<script type="application/ld+json">' . json_encode($data,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE)
                . "</script>\n";
        }
    }

    private static function plainText(string $value): string {
        $value = strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, 180);
    }

    private static function imageUrl(string $image): string {
        if (str_starts_with($image, 'data:')) {
            $image = Setting::getLogoUrl();
        }
        if (preg_match('~^https?://~i', $image)) {
            return $image;
        }
        if (str_starts_with($image, '/product-image?')) {
            return self::url($image);
        }
        return self::url('/' . ltrim(RequestContext::localPath('/' . ltrim($image, '/')), '/'));
    }
}
