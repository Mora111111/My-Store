<?php

final class AdminCustomizationController {
    private const PATH = '/admin/customization';

    public function __construct() {
        AdminAccess::require('settings');
        if (!Plan::hasFeature('product_variants')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
    }

    public function index(): void {
        $settings = (new Setting())->getSettings();
        $attributes = (new ProductVariant())->attributes();
        $message = Session::get('customization_message');
        Session::remove('customization_message');
        $pageIcon = 'fa-sliders';
        $pageTitle = lang('menu_customization');
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/customization/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    public function storeType(): void {
        $this->save('store_type', static function (ProductVariant $model): int {
            $model->storeType($_POST['store_type'] ?? null, ($_POST['variants_enabled'] ?? '') === '1', ($_POST['apply_preset'] ?? '') === '1');
            return 1;
        });
    }

    public function storeAttribute(): void {
        $this->save('save_attribute', static fn(ProductVariant $model): int => $model->saveAttribute(
            isset($_POST['id']) ? ProductVariant::id($_POST['id']) : null, $_POST));
    }

    public function toggleAttribute(): void {
        $this->changeAttribute(false);
    }

    public function deleteAttribute(): void {
        $this->changeAttribute(true);
    }

    private function changeAttribute(bool $delete): never {
        $this->save($delete ? 'delete_attribute' : 'toggle_attribute', static function (ProductVariant $model) use ($delete): int {
            $id = ProductVariant::id($_POST['id'] ?? null);
            $model->changeAttribute($id, $delete);
            return $id;
        });
    }

    public function storeValue(): void {
        $this->save('save_value', static fn(ProductVariant $model): int => $model->saveValue(
            isset($_POST['id']) ? ProductVariant::id($_POST['id']) : null, ProductVariant::id($_POST['attribute_id'] ?? null), $_POST));
    }

    public function deleteValue(): void {
        $this->save('delete_value', static function (ProductVariant $model): int {
            $id = ProductVariant::id($_POST['id'] ?? null);
            $model->deleteValue($id);
            return $id;
        });
    }

    private function save(string $action, callable $mutation): never {
        DemoGuard::blockIfDemo(false, self::PATH);
        try {
            $id = $mutation(new ProductVariant());
            AuditLog::record('variant.' . $action, 'settings', $id);
            Session::set('customization_message', ['variant_saved', true]);
        } catch (DomainException $error) {
            Session::set('customization_message', [$error->getMessage(), false]);
        }
        header('Location: ' . self::PATH, true, 303);
        exit;
    }
}
