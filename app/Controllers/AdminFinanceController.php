<?php
class AdminFinanceController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            header('Location: /');
            exit;
        }
    }

    public static function resolveRange(mixed $range): array {
        if (!in_array($range, ['today', '7d', '30d'], true)) {
            $range = '7d';
        }
        $end = date('Y-m-d H:i:s');
        if ($range === 'today') {
            $start = date('Y-m-d 00:00:00');
        } elseif ($range === '30d') {
            $start = date('Y-m-d H:i:s', strtotime('-30 days'));
        } else {
            $start = date('Y-m-d H:i:s', strtotime('-7 days'));
        }
        return [$range, $start, $end];
    }

    private function financeData(string $start, string $end, ?int $branch): array {
        $orderModel = new Order();
        return [
            'kpis' => $orderModel->getRevenueSummary($start, $end, $branch),
            'daily' => $orderModel->getDailyRevenue($start, $end, $branch),
            'donut' => $orderModel->getStatusBreakdown($start, $end, $branch)
        ];
    }

    public function index(): void {
        [$range, $start, $end] = self::resolveRange($_GET['range'] ?? null);
        $branches = new Branch();
        $branchFilter = $branches->adminFilter($_GET['branch_id'] ?? null);
        $branchFilterOptions = AdminAccess::branchId() === null && Plan::hasFeature('multi_branch') ? $branches->all() : [];
        $finance = $this->financeData($start, $end, $branchFilter);
        $kpis = $finance['kpis'];
        $daily = $finance['daily'];
        $donut = $finance['donut'];
        $activeRange = $range;

        $showSearch = false;
        $pageIcon = 'fa-chart-line';
        $pageTitle = lang('finance_title');

        require_once APP_DIR . '/Views/admin/layout_start.php';
        require_once APP_DIR . '/Views/admin/finance/index.php';
        require_once APP_DIR . '/Views/admin/layout_end.php';
    }

    public function data(): void {
        [$range, $start, $end] = self::resolveRange($_GET['range'] ?? null);
        $branch = (new Branch())->adminFilter($_GET['branch_id'] ?? null);
        header('Content-Type: application/json');
        echo json_encode(array_merge(['range' => $range], $this->financeData($start, $end, $branch)));
        exit;
    }
}
