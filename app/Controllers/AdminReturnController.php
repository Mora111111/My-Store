<?php

final class AdminReturnController {
    public function __construct() {
        if (Session::get('user_role') !== 'admin') {
            AdminAccess::forbid();
        }
    }

    public function index(): void {
        $assigned = AdminAccess::branchId(requireMultiBranch: false);
        $branch = Money::positiveInteger($_GET['branch_id'] ?? null, 2147483647);
        if ($assigned !== null && $branch !== null && $branch !== $assigned) {
            AdminAccess::forbid();
        }
        $branches = $assigned === null ? array_column((new Branch())->all(), null, 'id') : [];
        $page = Money::positiveInteger($_GET['page'] ?? null, 2147483647) ?? 1;
        $returns = (new ReturnRequest())->page($_GET, $assigned ?? $branch, $page);
        $this->view($returns, $branches);
    }

    public function lookup(): void {
        header('Cache-Control: private, no-store');
        try {
            $result = (new ReturnRequest())->lookup(ReturnRequest::orderId($_GET['order_id'] ?? null));
            $result['items'] = array_map(static fn(array $item): array => [
                'id' => (string)$item['id'], 'label' => ReturnRequest::itemLabel($item), 'remaining_qty' => (int)$item['remaining_qty'],
            ], $result['items']);
            $this->json(['success' => true] + $result);
        } catch (DomainException $error) {
            $this->failure($error, true);
        }
    }

    public function direct(): void {
        $this->mutate(static fn(ReturnRequest $model): string => $model->createAndCompleteDirect($_POST), true);
    }

    public function resolve(): void {
        $this->mutate(static function (ReturnRequest $model): string {
            $id = ReturnRequest::returnId($_POST['return_id'] ?? null);
            $model->resolveRequest($id, $_POST);
            return $id;
        });
    }

    public function receipt(): void {
        header('Cache-Control: private, no-store');
        try {
            $receipt = (new ReturnRequest())->receipt(ReturnRequest::returnId($_GET['id'] ?? null));
        } catch (DomainException $error) {
            $this->failure($error, false);
            return;
        }
        $view = 'return_receipt';
        $title = 'return_receipt';
        require APP_DIR . '/Views/admin/pos/print.php';
    }

    private function mutate(callable $action, bool $direct = false): void {
        $json = AdminAccess::expectsJson();
        DemoGuard::blockIfDemo($json, '/admin/returns');
        try {
            $id = $action(new ReturnRequest());
            $url = '/admin/returns/receipt?id=' . $id;
            if ($json) {
                $this->json(['success' => true, 'return_id' => $id] + ($direct ? ['receipt_url' => $url] : []), $direct ? 201 : 200);
                return;
            }
            header('Location: ' . ($direct ? $url : '/admin/returns'), true, 303);
        } catch (DomainException|InvalidArgumentException $error) {
            $this->failure($error, $json);
        } catch (Throwable $error) {
            error_log('Return update failed: ' . $error->getMessage());
            $this->failure(new DomainException('return_save_failed', 500), $json);
        }
    }

    private function failure(Throwable $error, bool $json): void {
        $status = in_array($error->getCode(), [403, 404, 500], true) ? $error->getCode() : 422;
        $message = lang($error->getMessage());
        if ($json) {
            $this->json(['success' => false, 'message' => $message], $status);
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
        $this->view(error: $message);
    }

    private function view(array $returns = [], array $branches = [], ?string $error = null): void {
        $returnsPosContext = ($_GET['context'] ?? null) === 'pos';
        $pageTitle = lang('plan_feature_returns_refunds');
        $pageIcon = 'fa-rotate-left';
        $adminPageTitleOnly = true;
        $showSearch = false;
        require APP_DIR . '/Views/admin/layout_start.php';
        require APP_DIR . ($returnsPosContext ? '/Views/admin/pos/nav.php' : '/Views/admin/orders/nav.php');
        require APP_DIR . '/Views/admin/returns/index.php';
        require APP_DIR . '/Views/admin/layout_end.php';
    }

    private function json(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
