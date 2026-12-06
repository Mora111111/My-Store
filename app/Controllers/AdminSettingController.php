<?php
class AdminSettingController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public function index(): void {
        $settingModel = new Setting();
        $site_settings = $settingModel->getSettings();
        $shippingZones = Plan::hasFeature('shipping_zones') ? (new ShippingZone())->all() : [];
        $brandLogos = Plan::hasFeature('brands') ? (new BrandLogo())->all() : [];
        $storeServices = Plan::hasFeature('services') ? (new StoreService())->all() : [];
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        $toast_section = $_SESSION['settings_toast_section'] ?? 'site-settings';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type'], $_SESSION['settings_toast_section']);
        $showSearch = false;
        $pageIcon = 'fa-gear';
        $pageTitle = 'إعدادات الموقع';
        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/settings/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function update(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            DemoGuard::blockIfDemo(false, '/admin/settings');
            if (!isset($_POST['csrf_token']) || !CSRF::validate($_POST['csrf_token'])) {
                $_SESSION['toast_msg'] = 'فشل التحقق من أمان الطلب.';
                $_SESSION['toast_type'] = 'error';
                header('Location: /admin/settings');
                exit;
            }

            try {
                $shippingValue = $_POST['shipping_cost'] ?? '';
                $shipping = Money::minor($shippingValue === '' ? '0' : $shippingValue, Money::CATALOG_MAX);
                if ($shipping === null) {
                    throw new InvalidArgumentException('invalid_shipping_cost');
                }
                $db = Database::getInstance()->getConnection();
                $settingModel = new Setting();
                $settingModel->getSettings();
                $editable = Setting::heroColumns() + Setting::promoColumns() + Setting::pageColumns() + Setting::featureColumns() + Setting::returnColumns()
                    + Schema::marketingColumns() + ['free_shipping_threshold' => true, 'shift_close_mode' => true];
                $content = Setting::editablePlanFields(array_intersect_key($_POST, $editable));
                $oldPaths = [];

                $saved = (new ManagedUploadBatch())->save(function (ManagedUploadBatch $batch) use ($db, $settingModel, $shipping, $content, &$oldPaths): bool {
                    $branding = $this->readBrandingInput($batch);
                    $db->beginTransaction();
                    try {
                        $previous = $settingModel->getSettings(true);
                        if (!$previous) {
            $db->query("INSERT INTO settings (id, about_text, phone1, phone2, email, address, shipping_cost, facebook_link, maintenance_mode, global_discount, enable_online_payment, slider_mode) VALUES (1, 'متجرنا', '', '', '', '', 0, '', 0, 0, 0, 'featured') ON DUPLICATE KEY UPDATE id = 1");
                        }
                        $oldPaths = array_intersect_key($previous, $branding, Setting::IMAGE_FIELDS);
                        if (!$settingModel->update($branding + $content + Setting::editablePlanFields([
                                'about_text' => Plan::hasFeature('about') ? trim($_POST['about_text'] ?? '') : null,
                                'phone1' => trim($_POST['phone1'] ?? ''),
                                'phone2' => trim($_POST['phone2'] ?? ''),
                                'email' => trim($_POST['email'] ?? ''),
                                'address' => trim($_POST['address'] ?? ''),
                                'shipping_cost' => Money::decimal($shipping),
                                'facebook_link' => trim($_POST['facebook_link'] ?? ''),
                                'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
                                'enable_online_payment' => isset($_POST['enable_online_payment']) ? 1 : 0,
                                'timezone' => trim($_POST['timezone'] ?? 'Africa/Cairo'),
                                'slider_mode' => Plan::hasFeature('custom_branding')
                                    && in_array(trim($_POST['slider_mode'] ?? ''), ['featured', 'latest', 'discounted', 'all'], true)
                                    ? trim($_POST['slider_mode']) : 'featured'
                        ]))) {
                            $db->rollBack();
                            return false;
                        }
                        $db->commit();
                        return true;
                    } catch (Throwable $error) {
                        if ($db->inTransaction()) {
                            $db->rollBack();
                        }
                        throw $error;
                    }
                });
                if (!$saved) {
                    throw new RuntimeException('Settings update failed.');
                }
                AuditLog::record('settings.update', 'settings', 1);
                foreach ($oldPaths as $path) {
                    Product::deleteManagedImage($path);
                }

                $_SESSION['toast_msg'] = 'تم حفظ الإعدادات بنجاح!';
                $_SESSION['toast_type'] = 'success';
                header('Location: /admin/settings');
                exit;
                
            } catch (InvalidArgumentException $e) {
                $_SESSION['toast_msg'] = lang($e->getMessage());
                $_SESSION['toast_type'] = 'error';
            } catch (Throwable $e) {
                error_log('Settings update failed: ' . $e->getMessage());
                $_SESSION['toast_msg'] = lang('store_branding_save_error');
                $_SESSION['toast_type'] = 'error';
            }
        }
        header('Location: /admin/settings');
        exit;
    }

    public function addShippingZone(): void {
        $this->changeShippingZone('create');
    }

    public function toggleShippingZone(): void {
        $this->changeShippingZone('toggle');
    }

    public function deleteShippingZone(): void {
        $this->changeShippingZone('delete');
    }

    private function changeShippingZone(string $operation): never {
        AdminAccess::require('settings');
        if (!Plan::hasFeature('shipping_zones')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
        if (!CSRF::validate($_POST['csrf_token'] ?? null)) {
            AdminAccess::forbid();
        }
        $this->changeSettingsItems(static function () use ($operation): void {
            $zones = new ShippingZone();
            if ($operation === 'create') {
                $id = $zones->create($_POST);
            } else {
                $id = self::itemId('zone_id', 'shipping_zone_invalid');
                if (!$zones->$operation($id)) {
                    throw new InvalidArgumentException('shipping_zone_invalid');
                }
            }
            AuditLog::record('shipping_zone.' . $operation, 'shipping_zone', $id);
        }, 'shipping_zone_saved', 'shipping-zones');
        exit;
    }

    public function addBrandLogo(): void {
        $this->changeSettingsItems(static function (): void {
            $name = $_POST['brand_name'] ?? '';
            if (!is_string($name) || !preg_match('/^[^\p{Cc}]{0,' . BrandLogo::NAME_LENGTH . '}$/uD', $name)) {
                throw new InvalidArgumentException('brand_logos_invalid_name');
            }
            $image = ManagedImage::readUpload('brand_image', false, true);
            if ($image === null) {
                throw new InvalidArgumentException('brand_logos_invalid_image');
            }
            (new BrandLogo())->create(trim($name), $image);
        }, 'brand_logos_added', 'brand-logos');
    }

    public function deleteBrandLogo(): void {
        $this->changeSettingsItems(static function (): void {
            (new BrandLogo())->delete(self::itemId('brand_id', 'brand_logos_not_found'));
        }, 'brand_logos_deleted', 'brand-logos');
    }

    public function addService(): void {
        $this->changeSettingsItems(static function (): void {
            (new StoreService())->create($_POST);
        }, 'service_items_added', 'store-services');
    }

    public function deleteService(): void {
        $this->changeSettingsItems(static function (): void {
            (new StoreService())->delete(self::itemId('service_id', 'service_items_not_found'));
        }, 'service_items_deleted', 'store-services');
    }

    private static function itemId(string $field, string $error): int {
        $id = filter_var($_POST[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($id === false) {
            throw new InvalidArgumentException($error);
        }
        return $id;
    }

    private function changeSettingsItems(callable $mutation, string $success, string $section): void {
        DemoGuard::blockIfDemo(false, '/admin/settings');
        try {
            $mutation();
            $_SESSION['toast_msg'] = lang($success);
            $_SESSION['toast_type'] = 'success';
        } catch (InvalidArgumentException $error) {
            $_SESSION['toast_msg'] = lang($error->getMessage());
            $_SESSION['toast_type'] = 'error';
        } catch (Throwable $error) {
            error_log('Settings items update failed: ' . $error->getMessage());
            $_SESSION['toast_msg'] = lang('store_branding_save_error');
            $_SESSION['toast_type'] = 'error';
        }
        $_SESSION['settings_toast_section'] = $section;
        header('Location: /admin/settings#' . $section, true, 303);
        exit;
    }

    private function readBrandingInput(ManagedUploadBatch $batch): array {
        $branding = [];
        $textLengths = ['store_name_ar' => 150, 'store_name_en' => 150, 'currency_ar' => 20, 'currency_en' => 20];

        foreach ($textLengths as $field => $length) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }

            $value = is_string($_POST[$field]) ? trim($_POST[$field]) : null;
            if ($value === null || !preg_match('/^[^\p{Cc}]{0,' . $length . '}$/uD', $value)) {
                throw new InvalidArgumentException('store_branding_text_error');
            }

            $branding[$field] = $value;
        }

        if (Plan::hasFeature('custom_branding') && array_key_exists('primary_color', $_POST)) {
            $color = $_POST['primary_color'];
            if (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/D', trim($color))) {
                throw new InvalidArgumentException('store_branding_color_error');
            }

            $branding['primary_color'] = trim($color);
        }

        foreach (Setting::IMAGE_FIELDS as $field => $allowIco) {
            $fileKey = $field . '_file';
            if (($_FILES[$fileKey]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $path = $batch->upload($fileKey, $allowIco, true);
            if ($path === null || strlen($path) > 255) {
                throw new InvalidArgumentException('store_branding_upload_error');
            }

            $branding[$field] = $path;
        }

        return $branding;
    }
}
