<?php

class AdminCategoryController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public function index(): void {
        $model = new Category();
        $categories = $model->getAll();
        $planQuota = Plan::usageSummary(['categories' => count($categories)])['categories'];
        $productCounts = $model->getProductCounts();
        $toast_msg = $_SESSION['toast_msg'] ?? '';
        $toast_type = $_SESSION['toast_type'] ?? '';
        unset($_SESSION['toast_msg'], $_SESSION['toast_type']);
        $pageIcon = 'fa-tags';
        $pageTitle = lang('menu_categories');
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/categories/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    public function store(): void {
        $this->save(false);
    }

    public function update(): void {
        $this->save(true);
    }

    public function delete(): void {
        DemoGuard::blockIfDemo(false, '/admin/categories');
        $this->validateRequest();
        try {
            $model = new Category();
            $id = $this->getId();
            if ($model->delete($id)) {
                AuditLog::record('category.delete', 'category', $id);
                $this->redirect('category_deleted', true);
            }
            $count = $model->getProductCounts()[$id] ?? 0;
            $this->redirect($count > 0 ? 'category_delete_blocked' : 'category_not_found', false, $count);
        } catch (PDOException $e) {
            error_log('Category deletion failed: ' . $e->getMessage());
            $this->redirect('category_save_failed');
        }
    }

    private function save(bool $isUpdate): void {
        DemoGuard::blockIfDemo(false, '/admin/categories');
        $this->validateRequest();
        $data = [];
        foreach (['name_ar', 'name_en', 'icon', 'sort_order', 'is_active'] as $field) {
            $data[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
        }
        if ($data['icon'] !== '' && !Category::isValidIcon($data['icon'])) {
            $this->redirect('category_invalid_icon');
        }

        try {
            $model = new Category();
            $id = $isUpdate ? $this->getId() : null;
            $saved = $isUpdate ? $model->update($id, $data) : $model->create($data, $id);
            if ($saved) {
                AuditLog::record($isUpdate ? 'category.update' : 'category.create', 'category', $id);
            }
            $this->redirect($saved ? 'category_saved' : 'category_not_found', $saved);
        } catch (DomainException $e) {
            if (Plan::quotaNotice('categories', $e)) {
                header('Location: /admin/categories', true, 303);
                exit;
            }
            $this->redirect($e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->redirect($e->getMessage());
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                $this->redirect('category_duplicate');
            }
            error_log('Category save failed: ' . $e->getMessage());
            $this->redirect('category_save_failed');
        }
    }

    private function getId(): int {
        return filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }

    private function validateRequest(): void {
        $token = $_POST['csrf_token'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !CSRF::validate($token)) {
            $this->redirect('category_csrf_failed');
        }
    }

    private function redirect(string $key, bool $success = false, int $count = 0): never {
        $_SESSION['toast_msg'] = str_replace(':count', (string)$count, lang($key));
        $_SESSION['toast_type'] = $success ? 'success' : 'error';
        header('Location: /admin/categories', true, 303);
        exit;
    }
}
