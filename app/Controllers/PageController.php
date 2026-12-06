<?php
class PageController {
    public function robots(): void {
        header('Content-Type: text/plain; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            return;
        }
        echo "User-agent: *\nAllow: /\n";
        foreach (['admin', 'checkout', 'cart', 'my-orders', 'login', 'register', 'signup'] as $path) {
            echo "Disallow: /$path\n";
        }
        echo "\nSitemap: " . Seo::url('/sitemap.xml') . "\n";
    }

    public function sitemap(): void {
        $paths = ['/', '/store', '/products', '/contact', '/privacy', '/terms'];
        foreach (['about', 'services'] as $feature) {
            if (Setting::isFeatureEnabled($feature)) {
                $paths[] = '/' . $feature;
            }
        }
        foreach ((new Category(false))->getActive() as $category) {
            $paths[] = Seo::categoryPath($category['slug']);
        }
        header('Content-Type: application/xml; charset=UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $write = static function (string $path): void {
            echo '<url><loc>' . htmlspecialchars(Seo::url($path), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</loc></url>';
        };
        foreach ($paths as $path) {
            $write($path);
        }
        foreach ((new Product())->ids() as $id) {
            $write(Seo::productPath($id));
        }
        echo '</urlset>';
    }

    public function about(): void {
        if (!Setting::isFeatureEnabled('about')) {
            Router::notFound(!Plan::hasFeature('about'));
            return;
        }
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/about.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function contact(?string $error = null): void {
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/contact.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function privacy(): void {
        $this->policy('privacy');
    }

    public function terms(): void {
        $this->policy('terms');
    }

    private function policy(string $policy): void {
        $settings = (new Setting())->getSettings();
        $policyEmail = filter_var(trim((string)($settings['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $policyPhones = array_unique(array_filter(array_map('trim', [(string)($settings['phone1'] ?? ''), (string)($settings['phone2'] ?? '')])));
        require APP_DIR . '/Views/layouts/header.php';
        require APP_DIR . '/Views/pages/policy.php';
        require APP_DIR . '/Views/layouts/footer.php';
    }

    public function sendMessage(): void {
        try {
            $userId = (int)Session::get('user_id');
            if (!SecurityBudget::consume('contact-source', RequestContext::clientIp(), 5, 900)
                || ($userId > 0 && !SecurityBudget::consume('contact-account', (string)$userId, 5, 900))) {
                header('Retry-After: 900');
                http_response_code(429);
                $this->contact('public_form_rate_limited');
                return;
            }

            $message = RequestContext::formText($_POST['message'] ?? null, 5000, true);
            $data = $userId > 0 ? ['user_id' => $userId, 'subject' => 'رسالة من صفحة اتصل بنا'] : self::guestContact($_POST);
            if ($message === null || $data === null) {
                http_response_code(422);
                $this->contact('public_form_invalid');
                return;
            }

            $model = new Message();
            $data['message'] = $message;
            $saved = $userId > 0 ? $model->create($data) : $model->createContactMessage($data);
            if ($saved) {
                header('Location: ' . ($userId > 0 ? '/my-messages?success=1' : '/contact?success=1'), true, 303);
                return;
            }
        } catch (Throwable) {
            error_log('Unable to process storefront contact message.');
        }

        http_response_code(503);
        $this->contact('public_form_unavailable');
    }

    private static function guestContact(array $input): ?array {
        $data = [];
        foreach (['first_name' => 50, 'last_name' => 50, 'phone' => 20, 'email' => 100] as $name => $max) {
            $data[$name] = RequestContext::formText($input[$name] ?? null, $max);
            if ($data[$name] === null) {
                return null;
            }
        }
        return filter_var($data['email'], FILTER_VALIDATE_EMAIL)
            && preg_match('/^\+?[0-9][0-9 ()-]{3,19}$/D', $data['phone']) ? $data : null;
    }
}
