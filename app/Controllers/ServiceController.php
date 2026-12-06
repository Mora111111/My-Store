<?php
class ServiceController {
    public function legacy(): void {
        if ($this->available()) {
            header('Location: /services', true, 302);
        }
    }

    public function index(): void {
        if (!$this->available()) {
            return;
        }
        $storeServices = (new StoreService())->all();
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/services.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    private function available(): bool {
        if (Setting::isFeatureEnabled('services')) {
            return true;
        }
        Router::notFound(!Plan::hasFeature('services'));
        return false;
    }
}
