<?php
class ProductController {
    public function index(): void {
        $catalog = (new Product())->catalogPage($_GET);
        if ($catalog['bad_branch']) {
            http_response_code(422);
        }
        
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/products.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }

    public function suggest(): void {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        $query = RequestContext::formText($_GET['q'] ?? null, 100);
        $items = [];
        if ($query !== null && mb_strlen($query) >= 2) {
            try {
                if (SecurityBudget::consume('catalog-suggest', RequestContext::clientIp(), 60, 60)) {
                    $items = (new Product())->suggest($query);
                } else {
                    http_response_code(429);
                    header('Retry-After: ' . (60 - time() % 60));
                }
            } catch (Throwable $error) {
                error_log('Catalog suggestions unavailable: ' . $error->getMessage());
                http_response_code(503);
            }
        }
        echo json_encode(['items' => $items], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function image(): void {
        $id = Money::positiveInteger($_GET['id'] ?? null, 2147483647);
        $field = $_GET['image'] ?? 'image_url';
        if ($id === null || !in_array($field, Seo::PRODUCT_IMAGE_FIELDS, true)) {
            Router::notFound();
            return;
        }

        $product = (new Product())->findById($id);
        $image = Product::getImageUrl($product[$field] ?? null, '');
        if (!str_starts_with($image, 'data:')) {
            Router::notFound();
            return;
        }

        [$contentType, $encoded] = explode(',', $image, 2);
        $bytes = base64_decode($encoded, true);
        header('Content-Type: ' . substr($contentType, 5, -7));
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: public, max-age=300');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            echo $bytes;
        }
    }

    public function show(): void {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            Router::notFound(true);
            return;
        }
        $productModel = new Product();
        $product = $productModel->findSellableById((int)$id, aggregate: true);
        if (!$product) {
            Router::notFound(true);
            return;
        }

        $productCategory = (new Category())->findByIdentifier($product['category_class']);
        $branches = new Branch();
        $availabilityBranches = $branches->checkoutOptions();
        $availabilityStocks = $availabilityBranches ? $branches->getProductBranchStocks((int)$id) : [];
        $reviewsEnabled = Setting::isFeatureEnabled('comments');
        $hasPurchased = false;
        $userId = (int)Session::get('user_id');
        if ($reviewsEnabled && $userId > 0) {
            $orderModel = new Order();
            $hasPurchased = $orderModel->hasPurchasedProduct($userId, (int)$product['id'], $product['title']);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_comment'])) {
            if (!$reviewsEnabled) {
                http_response_code(403);
                echo htmlspecialchars(lang('plan_feature_unavailable'), ENT_QUOTES, 'UTF-8');
                return;
            }
            if ($userId <= 0 || !$hasPurchased) {
                header("Location: /product?id=" . $id . "#comments-section");
                exit();
            }

            $customerName = RequestContext::formText($_POST['customer_name'] ?? null, 100);
            $commentText = RequestContext::formText($_POST['comment_text'] ?? null, 5000, true);
            $userRating = Money::positiveInteger($_POST['user_rating'] ?? null, 5) ?? 5;

            if (!empty($customerName) && !empty($commentText)) {
                $commentModel = new Comment();
                $commentModel->createComment((int)$id, $customerName, $commentText, '', $userRating, $userId);
                $commentModel->updateProductAverageRating((int)$id);
            }
            header("Location: /product?id=" . $id . "#comments-section");
            exit();
        }

        $comments = $reviewsEnabled ? (new Comment())->getByProductId((int)$id) : [];
        $starsHtml = $reviewsEnabled ? Product::ratingStars((float)($product['rating'] ?? 0)) : '';
        $offers = (new Coupon())->getActiveStrikethroughCoupons();
        $variantModel = new ProductVariant();
        $variants = $variantModel->grouped([(int)$id])[$id] ?? [];
        $variantStocks = $variantModel->stocks(array_keys($variants));
        $variantPrices = ProductVariant::displayPrices($product, $variants, $offers);
        $defaultVariantBranch = $variants ? $branches->defaultId() : null;
        $pricing = ProductVariant::cardPricing($product, $variants, $offers);
        $final_price = $pricing['effective_price'] / 100;
        $original_price = ($pricing['original_price'] ?? $pricing['effective_price']) / 100;
        $has_coupon_discount = $pricing['original_price'] !== null;
        $discount_pct_badge = Money::formatNumber($pricing['discount_percentage']);
        $seoProduct = $product;
        $seoProductPrice = Money::decimal($pricing['effective_price']);
        
        require_once APP_DIR . '/Views/layouts/header.php';
        require_once APP_DIR . '/Views/pages/product_details.php';
        require_once APP_DIR . '/Views/layouts/footer.php';
    }
}
