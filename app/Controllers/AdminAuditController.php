<?php

final class AdminAuditController {
    public function index(): void {
        AdminAccess::requireFullAdmin();
        if (!Plan::hasFeature('audit_log')) {
            (new AdminPlanController())->index('audit_log');
            return;
        }
        header('Cache-Control: private, no-store');
        $auditFilters = AuditLog::normalizeFilters($_GET);
        $page = Money::positiveInteger($_GET['page'] ?? null, 2147483647) ?? 1;
        $audit = AuditLog::list($auditFilters, $page);
        $auditBranches = (new Branch())->all();
        $pageTitle = lang('menu_audit_logs');
        $pageIcon = 'fa-clipboard-list';
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/audit_logs/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }
}
