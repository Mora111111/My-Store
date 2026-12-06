<?php
class HomeController {
    public function landing(): void {
        try {
            $categories = (new Category())->getActive();
        } catch (PDOException $e) {
            error_log('Landing categories unavailable: ' . $e->getMessage());
            $categories = [];
        }
        require_once APP_DIR . '/Views/pages/landing.php';
    }
    public function store(): void {
        $productModel = new Product();
        $featuredProducts = $productModel->getFeatured();
        $latestProducts = $productModel->getLatest();
        $activeCouponsRaw = (new Coupon())->getActiveStrikethroughCoupons();
        
        usort($activeCouponsRaw, function($a,$b) {
            if ($a['discount_type'] ===$b['discount_type']) return $b['discount_value'] <=>$a['discount_value'];
            return $a['discount_type'] === 'percentage' ? -1 : 1;
        });
        $activeCoupons =$activeCouponsRaw;

        $settingModel = new Setting();
        $site_settings = $settingModel->getSettings();
        $variantModel = new ProductVariant();
        $variants = $variantModel->grouped(array_values(array_unique(array_column([...$featuredProducts, ...$latestProducts], 'id'))));
        $customBranding = Plan::hasFeature('custom_branding');
        $reviewsEnabled = Setting::isFeatureEnabled('comments', $site_settings);
        $sliderProducts = $customBranding
            ? $productModel->getSliderProducts($site_settings['slider_mode'] ?? 'featured', $activeCoupons)
            : [];
        $promotionProduct = null;
        foreach ($sliderProducts as $sliderProduct) {
            if ((int)($sliderProduct['quantity'] ?? 0) > 0) {
                $promotionProduct = $sliderProduct;
                break;
            }
        }
        
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/home.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }
}
