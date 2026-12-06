<?php

final class AdminExportController {
    public function orders(): void {
        $this->authorize('orders');
        $branch = (new Branch())->adminFilter(AdminAccess::isFullAdmin() ? ($_GET['branch_id'] ?? null) : null, requireMultiBranch: false);
        $rows = $this->orderRows((new Order())->getAll($branch));
        $this->send('orders', ['Order ID', 'Branch ID', 'Customer', 'Phone', 'Governorate', 'Status', 'Subtotal', 'Discount', 'Shipping', 'Total', 'Currency', 'Created at', lang('variant_title')], $rows, ['Subtotal', 'Discount', 'Shipping', 'Total']);
    }

    private function orderRows(array $orders): iterable {
        foreach ($orders as $row) {
            $variants = array_filter(array_map(Order::variantLabel(...), Order::productItems($row)));
            yield [$row['id'], $row['branch_id'], $row['full_name'], $row['phone'], $row['governorate'], $row['status'],
                $row['subtotal'], $row['discount_amount'], $row['shipping_fee'], $row['total_price'], Setting::orderCurrency($row), $row['created_at'], implode(' | ', $variants)];
        }
    }

    public function products(): void {
        $this->authorize('products');
        $branches = new Branch();
        $branch = $branches->adminStockBranch(aggregate: true);
        $products = (new Product())->getAllWithStock($branch, aggregate: $branch === null);
        $filter = $_GET['category'] ?? '';
        if (is_string($filter) && trim($filter) !== '') {
            $categories = new Category();
            $category = $categories->findByIdentifier(trim($filter));
            $products = $category === null ? [] : $categories->filterProducts($products, $category);
        }
        $labels = $branch === null ? $branches->all() : [];
        $stocks = $labels ? $branches->catalogStock(null) : [];
        $headers = ['Product ID', 'Name', 'English name', 'Brand', 'Category', 'Price', $branch === null ? 'Total stock' : 'Branch stock'];
        if ($labels) {
            $headers[] = 'Stock by branch';
        }
        $this->send('products', $headers, $this->productRows($products, $stocks, $labels), ['Price']);
    }

    private function productRows(array $products, array $stocks, array $labels): iterable {
        foreach ($products as $row) {
            $stock = $stocks[$row['id']] ?? [];
            $values = [$row['id'], $row['title'], $row['title_en'], $row['brand'], $row['category_class'], $row['price'],
                $row['quantity']];
            if ($labels) {
                $values[] = implode(' | ', array_map(static fn(array $item): string => Branch::label($item) . ': ' . ($stock[$item['id']] ?? 0), $labels));
            }
            yield $values;
        }
    }

    public function finance(): void {
        $this->authorize('finance');
        [$range, $start, $end] = AdminFinanceController::resolveRange($_GET['range'] ?? null);
        $branch = (new Branch())->adminFilter(AdminAccess::isFullAdmin() ? ($_GET['branch_id'] ?? null) : null);
        $orders = new Order();
        $summary = $orders->getRevenueSummary($start, $end, $branch);
        $rows = [['Summary', $range, $summary['orders'], $summary['gross'], $summary['discounts'], $summary['shipping'], $summary['net'], $summary['aov']]];
        foreach ($orders->getDailyRevenue($start, $end, $branch) as $day) {
            $rows[] = ['Daily', $day['day'], $day['orders_count'], null, null, null, $day['net'], null];
        }
        $this->send('finance', ['Row type', 'Period', 'Orders', 'Gross', 'Discounts', 'Shipping', 'Net', 'Average order value'], $rows, ['Gross', 'Discounts', 'Shipping', 'Net', 'Average order value']);
    }

    public function salesLedger(): void {
        $this->authorize('finance', 'pos_accounting');
        $columns = [
            'sold_at', 'order_id', 'branch_id', 'cashier_id', 'shift_id', 'channel', 'payment_method', 'product_id', 'variant_id',
            'sku', 'title_ar', 'title_en', 'variant_label_ar', 'variant_label_en', 'quantity', 'unit_price', 'unit_cost', 'line_total', 'line_profit',
            'total_refunds', 'refunded_units', 'net_sales', 'net_profit',
        ];
        $rows = (static function () use ($columns): iterable {
            foreach (SalesLedger::export(SalesLedger::scopedFilters($_GET)) as $row) {
                yield array_map(static fn(string $column): mixed => $row[$column], $columns);
            }
        })();
        $this->send('sales-ledger', $columns, $rows, ['unit_price', 'unit_cost', 'line_total', 'line_profit', 'total_refunds', 'net_sales', 'net_profit']);
    }

    private function authorize(string $module, ?string $requiredFeature = null): void {
        $expectJson = AdminAccess::expectsJson();
        AdminAccess::require($module, $expectJson);
        $feature = $requiredFeature !== null && !Plan::hasFeature($requiredFeature) ? $requiredFeature
            : (!Plan::hasFeature('data_export') ? 'data_export' : ($requiredFeature === null && AdminAccess::modulePlanLocked($module) ? $module : null));
        if ($feature === null) {
            return;
        }
        if (!AdminAccess::isFullAdmin() || $expectJson) {
            AdminAccess::forbid($expectJson, 'plan_feature_unavailable');
        }
        http_response_code(403);
        (new AdminPlanController())->index($feature);
        exit;
    }

    private function send(string $name, array $headers, iterable $rows, array $decimalColumns = []): void {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '.csv"');
        header('Cache-Control: private, no-store');
        $output = fopen('php://output', 'wb');
        fwrite($output, "\xEF\xBB\xBF");
        self::writeRow($output, $headers);
        $decimalIndexes = array_intersect($headers, $decimalColumns);
        foreach ($rows as $row) {
            self::writeRow($output, $row, $decimalIndexes);
        }
        fclose($output);
    }

    private static function writeRow($output, array $row, array $decimalIndexes = []): void {
        foreach ($row as $index => $value) {
            $row[$index] = isset($decimalIndexes[$index]) && is_numeric($value)
                ? Money::formatNumber($value)
                : self::neutralize($value);
        }
        fputcsv($output, $row, ',', '"', '', "\r\n");
    }

    private static function neutralize(mixed $value): mixed {
        return is_string($value) && preg_match('/^[\p{Z}\s\x{FEFF}]*[=+@\t\r-]/u', $value) ? "'" . $value : $value;
    }
}
