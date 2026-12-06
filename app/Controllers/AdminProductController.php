<?php
class AdminProductController {
    private const IMPORT_PATH = '/admin/products/import';
    private const IMPORT_PREVIEW = 'product_import_preview';

    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public function index(): void {
        $productModel = new Product();
        $products = $productModel->getAll();
        $productBrands = $productModel->brands();
        $planQuota = Plan::usageSummary(['products' => count($products)])['products'];
        $categoryModel = new Category();
        $categories = $categoryModel->getAll();
        $categoryFilter = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
        $filterCategory = $categoryModel->findByIdentifier($categoryFilter);
        if ($categoryFilter !== '') {
            $products = $filterCategory === null ? [] : $categoryModel->filterProducts($products, $filterCategory);
        }
        $showSearch = true;
        $stockBranches = (new Branch())->stockEditorOptions();
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type']);
        $pageIcon = 'fa-box-open';
        $pageTitle = 'إدارة المنتجات';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/products/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function import(): void {
        $this->guardImport();
        $error = Session::get('product_import_error');
        Session::remove('product_import_error');
        $this->renderImport(error: $error);
    }

    public function importTemplate(): void {
        $this->guardImport();
        $stream = fopen('php://memory', 'w+');
        try {
            (new ProductImport())->template($stream);
            rewind($stream);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="products-template.csv"');
            header('Cache-Control: private, no-store');
            fpassthru($stream);
        } catch (DomainException $error) {
            $this->renderImport(error: $error->getMessage());
        } finally {
            fclose($stream);
        }
    }

    public function importPreview(): void {
        $this->guardImport();
        Session::remove(self::IMPORT_PREVIEW);
        try {
            [$valid, $rows, $remaining] = (new ProductImport())->preview($_FILES['csv_file'] ?? null);
        } catch (DomainException $error) {
            $this->renderImport(error: $error->getMessage());
            return;
        }
        $token = $valid ? bin2hex(random_bytes(32)) : '';
        if ($token !== '') {
            Session::set(self::IMPORT_PREVIEW, [
                'token' => $token,
                'user' => Session::get('user_id'),
                'expires' => time() + 1800,
                'rows' => $valid,
            ]);
        }
        $this->renderImport($rows, count($valid), $remaining, $token);
    }

    public function importCommit(): void {
        $this->guardImport();
        $redirect = self::IMPORT_PATH;
        try {
            $count = (new ProductImport())->commit(static function (): array {
                $preview = Session::get(self::IMPORT_PREVIEW);
                $token = $_POST['preview_token'] ?? null;
                if (!$preview || !is_string($token) || !hash_equals($preview['token'], $token)
                    || $preview['user'] !== Session::get('user_id') || $preview['expires'] <= time()) {
                    return [];
                }
                Session::remove(self::IMPORT_PREVIEW);
                return $preview['rows'];
            });
            $this->productResult(true, sprintf(lang('import_success'), $count), '');
            $redirect = '/admin/products';
        } catch (DomainException $error) {
            Session::set('product_import_error', $error->getMessage());
        } catch (Throwable) {
            error_log('Product import failed.');
            Session::set('product_import_error', 'import_failed');
        }
        header('Location: ' . $redirect, true, 303);
    }

    private function guardImport(): void {
        AdminAccess::require('products');
        if (!Plan::hasFeature('bulk_import')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
        DemoGuard::blockIfDemo(false, '/admin/products');
    }

    private function renderImport(array $rows = [], int $validCount = 0, ?int $remaining = null, string $token = '', ?string $error = null): void {
        header('Cache-Control: private, no-store');
        $pageIcon = 'fa-file-csv';
        $pageTitle = lang('import_csv');
        $adminPageTitleOnly = true;
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/products/import.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    public function create(): void {
        $pageIcon = 'fa-plus-circle';
        $pageTitle = 'إضافة منتج جديد';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/products/create.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function store(): void {
        $redirect = '/admin/products';
        DemoGuard::blockIfDemo(false, $redirect);
        $products = new Product();
        $categories = new Category();
        try {
            if (Plan::limit('products') !== null) {
                Plan::requireCapacity('products', $products->countAll());
            }
            $category = $this->requireProductCategory($categories, $redirect);
            $data = $this->productInput($redirect);

            $db = Database::getInstance()->getConnection();
            $createdId = null;
            $saved = Plan::withQuotaLock($db, 'products', static function () use ($products, $categories, $category, $data, &$createdId): bool {
                if (Plan::limit('products') !== null) {
                    Plan::requireCapacity('products', $products->countAll());
                }
                return (new ManagedUploadBatch())->save(static function (ManagedUploadBatch $batch) use ($products, $categories, $category, $data, &$createdId): bool {
                    $images = self::uploadImages($batch);
                    if (!isset($images['image_url'])) {
                        throw new InvalidArgumentException('يرجى اختيار صورة للمنتج.');
                    }
                    return $categories->withProductCategory((int)$category['id'], static function (string $value) use ($products, $data, $images, &$createdId): bool {
                        return $products->create($data + $images + ['category_class' => $value], $createdId);
                    });
                });
            });
            if ($saved) {
                AuditLog::record('product.create', 'product', $createdId);
            }
            $this->productResult($saved, 'تمت إضافة المنتج بنجاح!', 'حدث خطأ في قاعدة البيانات.');
        } catch (DomainException $error) {
            if (!Plan::quotaNotice('products', $error)) {
                $this->productResult(false, '', lang($error->getMessage()));
            }
        } catch (InvalidArgumentException $error) {
            $this->productResult(false, '', $error->getMessage());
        } catch (Throwable) {
            error_log('Product creation failed.');
            $this->productResult(false, '', 'حدث خطأ في قاعدة البيانات.');
        }
        header('Location: ' . $redirect, true, 303);
    }

    public function edit(): void {
        $productModel = new Product();
        $id = intval($_GET['id'] ?? 0);
        $branches = new Branch();
        $stockBranch = $branches->adminStockBranch();
        $product = $productModel->findSellableById($id, $stockBranch);
        
        if (!$product) {
            header('Location: /admin/products');
            exit;
        }
        
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type']);
        
        $categoryModel = new Category();
        $categories = $categoryModel->getAll();
        $selectedProductCategory = $categoryModel->findByIdentifier($product['category_class']);
        $stockBranches = $branches->stockEditorOptions();
        $singleStock = (int)$product['quantity'];
        $branchStocks = count($stockBranches) > 1 ? $branches->getProductBranchStocks($id) : [$stockBranch => $singleStock];
        $variantModel = new ProductVariant();
        $variantEditor = Setting::isFeatureEnabled('product_variants') ? $variantModel : null;
        $productVariants = $variantEditor?->grouped([$id], false)[$id] ?? [];
        $usesVariantStock = $variantModel->hasActive($id);
        $variantStockLocked = $usesVariantStock && !Plan::hasFeature('product_variants');
        $productBrands = $productModel->brands();
        $pageIcon = 'fa-pen-to-square';
        $pageTitle = 'تعديل المنتج';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/products/edit.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function update(): void {
        DemoGuard::blockIfDemo(false, '/admin/products');
        $products = new Product();
        $id = (int)($_POST['id'] ?? 0);
        if (!$products->findById($id)) {
            header('Location: /admin/products', true, 303);
            return;
        }

        $redirect = '/admin/products/edit?id=' . $id;
        $categories = new Category();
        $category = $this->requireProductCategory($categories, $redirect);
        $hasStockInput = isset($_POST['branch_stock']) || isset($_POST['quantity']);
        $data = $this->productInput($redirect, $hasStockInput && !(new ProductVariant())->hasActive($id));
        $oldPaths = [];

        try {
            $saved = (new ManagedUploadBatch())->save(function (ManagedUploadBatch $batch) use ($products, $categories, $category, $data, $id, &$oldPaths): bool {
                $images = self::uploadImages($batch);
                return $categories->withProductCategory((int)$category['id'], static function (string $value) use ($products, $id, $data, $images, &$oldPaths): bool {
                    (new Branch())->active(true);
                    $current = $products->findById($id, true);
                    if (!$current) {
                        return false;
                    }
                    $oldPaths = array_intersect_key($current, $images);
                    return $products->update($id, $data + $images + ['category_class' => $value]);
                });
            });
            if ($saved) {
                AuditLog::record('product.update', 'product', $id);
                foreach ($oldPaths as $path) {
                    Product::deleteManagedImage($path);
                }
                $redirect = '/admin/products';
            }
            $this->productResult($saved, 'تم تعديل المنتج بنجاح!', 'حدث خطأ أثناء التحديث.');
        } catch (DomainException $error) {
            $this->productResult(false, '', lang($error->getMessage()));
        } catch (Throwable) {
            error_log('Product update failed.');
            $this->productResult(false, '', 'حدث خطأ أثناء التحديث.');
        }
        header('Location: ' . $redirect, true, 303);
    }

    private static function uploadImages(ManagedUploadBatch $batch): array {
        $images = [];
        foreach (Product::IMAGE_FIELDS as $input => $column) {
            $path = $batch->upload($input);
            if ($path !== null) {
                $images[$column] = $path;
            }
        }
        return $images;
    }

    private function productResult(bool $saved, string $success, string $failure): void {
        Session::set('toast_type', $saved ? 'success' : 'error');
        Session::set('toast_msg', $saved ? $success : $failure);
    }

    private function productInput(string $redirectUrl, bool $readStock = true): array {
        $price = Money::minor($_POST['price'] ?? '0', Money::CATALOG_MAX);
        $oldPriceValue = $_POST['old_price'] ?? '';
        $oldPrice = Money::minor($oldPriceValue === '' ? '0' : $oldPriceValue, Money::CATALOG_MAX);
        try {
            $stock = $readStock ? (new Branch())->adminStockMap($_POST['branch_stock'] ?? null, $_POST['quantity'] ?? '10') : [];
        } catch (DomainException) {
            $stock = null;
        }
        $cost = $_POST['cost_price'] ?? '';
        if ($price === null || $oldPrice === null || $stock === null || ($cost !== '' && Money::minor($cost, Money::CATALOG_MAX) === null)) {
            Session::set('toast_msg', lang('invalid_product_price_or_stock'));
            Session::set('toast_type', 'error');
            header('Location: ' . $redirectUrl, true, 303);
            exit;
        }

        $brand = [];
        if (array_key_exists('brand', $_POST)) {
            $raw = $_POST['brand'];
            $blank = is_string($raw) && trim($raw) === '';
            $value = RequestContext::formText($raw, 100);
            if (!$blank && $value === null) {
                Session::set('toast_msg', lang('product_brand_invalid'));
                Session::set('toast_type', 'error');
                header('Location: ' . $redirectUrl, true, 303);
                exit;
            }
            $brand['brand'] = $value;
        }

        return $brand + [
            'title' => trim($_POST['title'] ?? ''),
            'title_en' => trim($_POST['title_en'] ?? ''),
            'price' => Money::decimal($price),
            ...array_intersect_key($_POST, ['cost_price' => true]),
            'old_price' => Money::decimal($oldPrice),
            'description' => trim($_POST['description'] ?? ''),
            'description_en' => trim($_POST['description_en'] ?? ''),
            'branch_stocks' => $stock,
        ];
    }

    private function requireProductCategory(Category $model, string $redirectUrl): array {
        $value = $_POST['category_class'] ?? null;
        $category = is_string($value) && mb_strlen(trim($value), 'UTF-8') <= Category::VALUE_LIMIT ? $model->findByIdentifier($value) : null;
        if ($category === null) {
            $_SESSION['toast_msg'] = lang('product_category_invalid');
            $_SESSION['toast_type'] = 'error';
            header('Location: ' . $redirectUrl, true, 303);
            exit;
        }
        return $category;
    }

    public function storeVariant(): void {
        $this->mutateVariant('create', static function (ProductVariant $model, int $productId): void {
            $mode = $_POST['variant_mode'] ?? 'single';
            if (!in_array($mode, ['single', 'generate'], true)) {
                throw new DomainException('variant_invalid');
            }
            if ($mode === 'single') {
                foreach ((array)($_POST['options'] ?? []) as $choices) {
                    if (!is_array($choices) || count($choices) !== 1) {
                        throw new DomainException('variant_invalid');
                    }
                }
            }
            if (!$model->createVariants($productId, $_POST)) {
                throw new DomainException('variant_invalid');
            }
        });
    }

    public function updateVariant(): void {
        $this->mutateVariant('update', static function (ProductVariant $model, int $productId): void {
            $model->updateVariant($productId, ProductVariant::id($_POST['variant_id'] ?? null), $_POST);
        });
    }

    public function deleteVariant(): void {
        $this->mutateVariant('delete', static function (ProductVariant $model, int $productId): void {
            $model->deleteVariant($productId, ProductVariant::id($_POST['variant_id'] ?? null));
        });
    }

    private function mutateVariant(string $action, callable $mutation): never {
        AdminAccess::require('products');
        if (!Setting::isFeatureEnabled('product_variants')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
        $scope = AdminAccess::branchId(requireMultiBranch: false);
        if ($scope !== null && ($action !== 'update'
            || array_diff_key($_POST, array_flip(['csrf_token', 'product_id', 'variant_id', 'branch_stock', 'quantity']))
            || (!isset($_POST['branch_stock']) && !isset($_POST['quantity']))
            || (isset($_POST['branch_stock']) && isset($_POST['quantity'])))) {
            AdminAccess::forbid();
        }
        $id = Money::positiveInteger($_POST['product_id'] ?? null, 2147483647);
        $path = $id === null ? '/admin/products' : '/admin/products/edit?id=' . $id;
        DemoGuard::blockIfDemo(false, $path);
        try {
            $mutation(new ProductVariant(), $id ?? throw new DomainException('variant_invalid'));
            AuditLog::record('variant.' . $action, 'product', $id, [], $scope);
            $this->productResult(true, lang('variant_saved'), '');
        } catch (DomainException $error) {
            $this->productResult(false, '', lang($error->getMessage()));
        }
        header('Location: ' . $path, true, 303);
        exit;
    }

    public function delete(): void {
        AdminAccess::requireBranchAccess(null, requireMultiBranch: false);
        DemoGuard::blockIfDemo(false, '/admin/products');
        if (!CSRF::validate($_POST['csrf_token'] ?? null)) {
            $this->productResult(false, '', 'فشل التحقق من أمان الطلب.');
            header('Location: /admin/products', true, 303);
            return;
        }

        $db = Database::getInstance()->getConnection();
        $db->beginTransaction();
        try {
            (new Branch($db))->active(true);
            $products = new Product();
            $id = (int)($_POST['id'] ?? 0);
            $product = $products->findById($id, true);
            if ($product && $products->delete($id)) {
                $db->commit();
                AuditLog::record('product.delete', 'product', $id);
                foreach (Product::IMAGE_FIELDS as $column) {
                    Product::deleteManagedImage($product[$column] ?? null);
                }
                $this->productResult(true, 'تم حذف المنتج بنجاح.', '');
            } else {
                $db->rollBack();
            }
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Product deletion failed.');
            $this->productResult(false, '', 'حدث خطأ في قاعدة البيانات.');
        }
        header('Location: /admin/products', true, 303);
    }
}
