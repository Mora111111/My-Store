<?php

final class AdminPosController {
    private const METHODS = ['pos_cash', 'pos_card', 'pos_wallet'];
    private CashierShift $shifts;

    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            AdminAccess::forbid();
        }
        if (!Plan::hasFeature('pos_accounting')) {
            AdminAccess::forbid(false, 'plan_feature_unavailable');
        }
        $this->shifts = new CashierShift();
        header('Cache-Control: private, no-store');
    }

    public function register(): void {
        AdminAccess::require('pos');
        $shift = $this->shifts->current();
        $branches = $this->shifts->branches();
        $categories = [];
        $catalog = [];
        if ($shift && isset($branches[$shift['branch_id']])) {
            $branch = (int)$shift['branch_id'];
            $categoryModel = new Category(false);
            $categorySlugs = [];
            $products = (new Product())->getAll();
            $ids = array_column($products, 'id');
            $stock = (new Branch())->stockForBranch($branch, $ids);
            $variantModel = new ProductVariant();
            $variants = $variantModel->grouped();
            $variantIds = [];
            foreach ($variants as $options) {
                array_push($variantIds, ...array_keys($options));
            }
            $variantStocks = $variantModel->stocks($variantIds, $branch);
            foreach ($products as $product) {
                $identifier = $product['category_class'];
                $categorySlugs[$identifier] ??= $categoryModel->findByIdentifier($identifier)['slug'] ?? '';
                $options = $variants[$product['id']] ?? [];
                $rows = $options ?: [null];
                foreach ($rows as $variant) {
                    $quantity = $variant !== null ? ($variantStocks[$variant['id']][$branch] ?? 0)
                        : ($options ? array_sum(array_map(static fn(int $id): int => $variantStocks[$id][$branch] ?? 0, array_keys($options)))
                            : ($stock[$product['id']] ?? 0));
                    $catalog[] = [
                        'id' => $product['id'], 'variant_id' => $variant['id'] ?? null,
                        'title' => (string)langField($product, 'title'), 'label' => $variant['label_' . Setting::locale()] ?? '',
                        'search' => implode(' ', [$product['title'], $product['title_en'], $variant['sku'] ?? '', $variant['label_ar'] ?? '', $variant['label_en'] ?? '']),
                        'category' => $categorySlugs[$identifier], 'stock' => (int)$quantity,
                        'price' => $variant['price'] ?? $product['price'], 'image' => Product::getImageUrl($product['image_url']),
                    ];
                }
            }
            $categories = $categoryModel->getActive();
        }
        $this->view('register', 'pos_register', compact('shift', 'branches', 'catalog', 'categories') + ['methods' => self::METHODS]);
    }

    public function checkout(): void {
        AdminAccess::require('pos', true);
        DemoGuard::blockIfDemo(true);
        try {
            $input = json_decode(file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($input)) {
                throw new DomainException('pos_invalid_cart');
            }
            $cart = OrderPricing::cartItems($input['items'] ?? null) ?? throw new DomainException('pos_invalid_cart');
            $method = $input['payment_method'] ?? null;
            $key = $input['idempotency_key'] ?? null;
            $discount = Money::minor($input['discount'] ?? '0');
            if (!in_array($method, self::METHODS, true) || $discount === null
                || !is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
                throw new DomainException('pos_invalid_cart');
            }
            $name = Setting::optionalText($input['customer_name'] ?? '', 100, 'pos_invalid_customer') ?? lang('pos_walk_in');
            $phone = Setting::optionalText($input['customer_phone'] ?? '', 20, 'pos_invalid_customer') ?? '';
            $shiftId = CashierShift::id($input['shift_id'] ?? null);
            $db = Database::getInstance()->getConnection();
            $orders = new Order();
            $orders->ensureDeliveryCodeColumnExists();
            $result = (new Branch($db))->transaction(function () use ($db, $orders, $shiftId, $cart, $method, $discount, $name, $phone, $input, $key): array {
                $shift = $this->shifts->lockOwn($shiftId);
                $branch = (int)$shift['branch_id'];
                if (isset($input['branch_id']) && Money::positiveInteger($input['branch_id'], 2147483647) !== $branch) {
                    throw new DomainException('branch_invalid');
                }
                $existing = $orders->findPosSale($shiftId, $key);
                if ($existing) {
                    return self::saleResponse((int)$existing['id'], (string)$existing['total_price']);
                }
                if ($shift['status'] !== 'open') {
                    throw new DomainException('pos_shift_closed');
                }
                $this->shifts->requireActiveBranch($branch);
                $quote = OrderPricing::quote($db, null, $cart, null, ['threshold' => 0, 'fee' => 0, 'zone' => null], $branch, true);
                $subtotal = Money::minor($quote['subtotal']);
                if ($discount > $subtotal) {
                    throw new DomainException('pos_invalid_discount');
                }
                $remaining = $discount;
                foreach ($quote['items'] as &$line) {
                    $lineTotal = Money::minor($line['line_total']);
                    $applied = min($lineTotal, $remaining);
                    $line['line_total'] = Money::decimal($lineTotal - $applied);
                    $remaining -= $applied;
                }
                unset($line);
                $total = Money::decimal($subtotal - $discount);
                $meta = ['branch_id' => $branch, 'shift_id' => $shiftId, 'cashier_id' => $shift['user_id'], 'channel' => 'pos', 'payment_method' => $method];
                $orders->changeItemStock($branch, $quote['items'], true);
                $id = $orders->create($meta + [
                    'full_name' => $name, 'phone' => $phone, 'address_line1' => '', 'city' => '', 'governorate' => '',
                    'status' => Order::COMPLETED, 'total_price' => $total, 'subtotal' => $quote['subtotal'], 'shipping_fee' => '0.00',
                    'discount_amount' => Money::decimal($discount), 'payment_status' => 'paid',
                    'pos_idempotency_key' => $key,
                    'products' => json_encode($quote['items'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]) ?: throw new RuntimeException('POS order insertion failed');
                SalesLedger::recordOrderItems($db, $id, $meta, $quote['items']);
                AuditLog::record('pos.sale', 'order', $id, [], $branch);
                return self::saleResponse($id, $total);
            });
            $this->json($result);
        } catch (DomainException|InvalidArgumentException|JsonException $error) {
            $status = $error->getCode() === 403 ? 403 : 422;
            $this->json(['success' => false, 'message' => lang($error instanceof JsonException ? 'pos_invalid_cart' : $error->getMessage())], $status);
        } catch (Throwable $error) {
            error_log('POS checkout failed: ' . $error->getMessage());
            $this->json(['success' => false, 'message' => lang('pos_save_failed')], 500);
        }
    }

    private static function saleResponse(int $id, string $total): array {
        return ['success' => true, 'order_id' => $id, 'order_code' => Order::formatOrderNumber($id), 'total' => $total,
            'receipt_url' => '/admin/pos/receipt?id=' . $id];
    }

    public function receipt(): void {
        AdminAccess::require('pos');
        $id = Money::positiveInteger($_GET['id'] ?? null, 2147483647);
        $order = $id === null ? null : (new Order())->findById($id);
        if (!$order || $order['channel'] !== 'pos') {
            Router::notFound();
            return;
        }
        AdminAccess::requireBranchAccess((int)$order['branch_id'], requireMultiBranch: false);
        if (!AdminAccess::isFullAdmin() && !AdminAccess::can('finance') && (int)$order['cashier_id'] !== (int)Session::get('user_id')) {
            AdminAccess::forbid();
        }
        $shift = $this->shifts->receiptShift((string)$order['shift_id']);
        $branch = (new Branch())->findById((int)$order['branch_id']);
        $this->printView('receipt', 'pos_receipt', compact('order', 'shift', 'branch'));
    }

    public function shifts(): void {
        $branches = $this->branchOptions();
        $selected = Money::positiveInteger($_GET['branch_id'] ?? null, 2147483647);
        $history = $this->shifts->history($selected, $this->page());
        $shift = AdminAccess::can('pos') ? $this->shifts->current() : null;
        $openBranches = $this->shifts->branches();
        $this->view('shifts', 'pos_shifts', compact('branches', 'selected', 'history', 'shift', 'openBranches'));
    }

    public function open(): void {
        $this->mutate('pos', fn() => $this->shifts->open($_POST['branch_id'] ?? null, $_POST['opening_cash'] ?? null));
    }

    public function movement(): void {
        $this->mutate('pos', fn(string $id) => $this->shifts->movement($id, $_POST['movement_type'] ?? null, $_POST['amount'] ?? null, $_POST['reason'] ?? ''), true);
    }

    public function close(): void {
        $this->mutate('pos', fn(string $id) => $this->shifts->close($id, $_POST['actual_cash'] ?? null, $_POST['close_note'] ?? ''), true);
    }

    public function note(): void {
        $this->mutate('finance', fn(string $id) => $this->shifts->appendNote($id, $_POST['note'] ?? ''), true);
    }

    public function report(): void {
        try {
            $report = $this->shifts->report(CashierShift::id($_GET['id'] ?? null));
        } catch (DomainException $error) {
            if ($error->getCode() === 403) {
                AdminAccess::forbid();
            }
            Router::notFound();
            return;
        }
        $this->printView('report', 'pos_report', compact('report'));
    }

    public function ledger(): void {
        AdminAccess::require('finance');
        $filters = SalesLedger::scopedFilters($_GET);
        $branches = $this->branchOptions();
        $ledger = SalesLedger::query($filters, $this->page());
        $this->view('ledger', 'pos_ledger', compact('filters', 'branches', 'ledger'));
    }

    private function mutate(string $permission, callable $action, bool $requiresShift = false): void {
        $json = AdminAccess::expectsJson();
        AdminAccess::require($permission, $json);
        $destination = !$requiresShift && ($_POST['return_to'] ?? null) === 'pos' ? '/admin/pos' : '/admin/shifts';
        DemoGuard::blockIfDemo($json, $destination);
        try {
            $shiftId = $requiresShift ? CashierShift::id($_POST['shift_id'] ?? null) : null;
            $id = $requiresShift ? $shiftId : $action();
            if ($requiresShift) {
                $action($shiftId);
                $destination .= '/report?id=' . $id;
            }
            if ($json) {
                $this->json(['success' => true, 'shift_id' => $id]);
                return;
            }
        } catch (DomainException|InvalidArgumentException $error) {
            $status = in_array($error->getCode(), [403, 404], true) ? $error->getCode() : 422;
            if ($json) {
                $this->json(['success' => false, 'message' => lang($error->getMessage())], $status);
                return;
            }
            if ($status === 403) {
                AdminAccess::forbid();
            }
            if ($status === 404) {
                Router::notFound();
                return;
            }
            http_response_code($status);
            $message = lang($error->getMessage());
            $this->view('error', 'pos_shifts', compact('message', 'destination'));
            return;
        } catch (Throwable $error) {
            error_log('Shift update failed: ' . $error->getMessage());
            $message = lang('pos_save_failed');
            if ($json) {
                $this->json(['success' => false, 'message' => $message], 500);
                return;
            }
            http_response_code(500);
            $this->view('error', 'pos_shifts', compact('message', 'destination'));
            return;
        }
        header('Location: ' . $destination, true, 303);
    }

    private function branchOptions(): array {
        return array_filter((new Branch())->all(), static fn(array $branch): bool => AdminAccess::canAccessBranch((int)$branch['id'], requireMultiBranch: false));
    }

    private function page(): int {
        return Money::positiveInteger($_GET['page'] ?? null, 2147483647) ?? 1;
    }

    private function view(string $view, string $title, array $data = []): void {
        extract($data, EXTR_SKIP);
        $pageTitle = lang($title);
        $pageIcon = 'fa-cash-register';
        $adminPageTitleOnly = true;
        $showSearch = false;
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . '/Views/admin/pos/nav.php';
        require APP_DIR . '/Views/admin/pos/' . $view . '.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    private function printView(string $view, string $title, array $data): void {
        extract($data, EXTR_SKIP);
        require APP_DIR . '/Views/admin/pos/print.php';
    }

    private function json(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
