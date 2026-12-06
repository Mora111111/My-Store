<?php

final class AdminBranchController {
    private Branch $branches;

    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
        AdminAccess::requireFullAdmin();
        if (!Plan::hasFeature('multi_branch')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
        $this->branches = new Branch();
    }

    public function index(): void {
        $branches = $this->branches->all();
        $planQuota = Plan::usageSummary(['branches' => count($branches)])['branches'];
        $pageTitle = lang('menu_branches');
        $pageIcon = 'fa-code-branch';
        $message = Session::get('branch_message');
        Session::remove('branch_message');
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/branches/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    public function store(): void {
        $this->save('create', fn() => $this->branches->create($this->fields()));
    }

    public function update(): void {
        $this->save('update', fn(int $id) => $this->branches->update($id, $this->fields()));
    }

    public function toggle(): void {
        $this->save('toggle', $this->branches->toggle(...));
    }

    public function setDefault(): void {
        $this->save('set_default', $this->branches->setDefault(...));
    }

    public function delete(): void {
        $this->save('delete', $this->branches->delete(...));
    }

    private function save(string $operation, callable $write): never {
        DemoGuard::blockIfDemo(false, '/admin/branches');
        try {
            if ($operation === 'create') {
                $id = $write();
            } else {
                $id = $this->id();
                $write($id);
            }
            AuditLog::record('branch.' . $operation, 'branch', $id, [], $id);
            Session::set('branch_message', ['branch_saved', true]);
        } catch (DomainException $error) {
            if (!Plan::quotaNotice('branches', $error)) {
                Session::set('branch_message', [$error->getMessage(), false]);
            }
        }
        header('Location: /admin/branches', true, 303);
        exit;
    }

    private function id(): int {
        return Money::positiveInteger($_POST['branch_id'] ?? null, 2147483647) ?? throw new DomainException('branch_invalid');
    }

    private function fields(): array {
        $fields = [];
        foreach (Branch::DETAIL_FIELDS as $name => $length) {
            $input = $_POST[$name] ?? '';
            $value = !str_starts_with($name, 'name_') && is_string($input) && trim($input) === ''
                ? '' : RequestContext::formText($input, $length);
            if ($value === null) {
                throw new DomainException('branch_invalid');
            }
            $fields[] = $value;
        }
        return $fields;
    }
}
