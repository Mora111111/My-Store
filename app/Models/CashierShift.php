<?php

final class CashierShift {
    private PDO $db;
    private Branch $branches;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? Database::getInstance()->getConnection();
        $this->branches = new Branch($this->db);
    }

    public static function id(mixed $raw): string {
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string)$raw)
            || (strlen((string)$raw) === 20 && strcmp((string)$raw, '18446744073709551615') > 0)) {
            throw new DomainException('pos_shift_missing', 404);
        }
        return (string)$raw;
    }

    public static function closeMode(): string {
        return ((new Setting())->getSettings()['shift_close_mode'] ?? null) === 'open' ? 'open' : 'blind';
    }

    public function branches(): array {
        return array_filter($this->branches->active(), static fn(array $branch): bool => AdminAccess::canAccessBranch((int)$branch['id'], requireMultiBranch: false));
    }

    public function current(): ?array {
        $row = $this->query("SELECT * FROM cashier_shifts WHERE user_id = ? AND status = 'open' LIMIT 1", [Session::get('user_id')])->fetch();
        return $row && AdminAccess::canAccessBranch((int)$row['branch_id'], requireMultiBranch: false) ? $row : null;
    }

    public function history(?int $branch, int $page): array {
        $assigned = AdminAccess::branchId(requireMultiBranch: false);
        $where = [];
        $values = [];
        if (!AdminAccess::can('finance')) {
            AdminAccess::require('pos');
            $where[] = 's.user_id = ?';
            $values[] = Session::get('user_id');
        }
        if (($branch = $assigned ?? $branch) !== null) {
            $where[] = 's.branch_id = ?';
            $values[] = $branch;
        }
        $from = ' FROM cashier_shifts s LEFT JOIN branches b ON b.id = s.branch_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $count = (int)$this->query('SELECT COUNT(*)' . $from, $values)->fetchColumn();
        $pages = max(1, (int)ceil($count / 30));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * 30;
        $rows = $this->query('SELECT s.id, s.branch_id, s.user_name, s.status, s.opened_at, s.closed_at,
            b.name_ar AS branch_ar, b.name_en AS branch_en' . $from . ' ORDER BY s.opened_at DESC, s.id DESC LIMIT 30 OFFSET ' . $offset, $values)->fetchAll();
        return compact('rows', 'page', 'pages');
    }

    public function open(mixed $branch, mixed $amount): string {
        $branchId = Money::positiveInteger($branch, 2147483647);
        $opening = self::amount($amount);
        if ($branchId === null) {
            throw new DomainException('branch_invalid');
        }
        $this->checkBranch($branchId);
        return $this->branches->transaction(function () use ($branchId, $opening): string {
            $userId = (int)Session::get('user_id');
            if (!$this->query("SELECT id FROM elogin WHERE id = ? AND role = 'admin' AND is_banned = 0 FOR UPDATE", [$userId])->fetchColumn()) {
                throw new DomainException('staff_forbidden_message', 403);
            }
            if ($this->query("SELECT id FROM cashier_shifts WHERE user_id = ? AND status = 'open' LIMIT 1", [$userId])->fetchColumn()) {
                throw new DomainException('pos_shift_already_open');
            }
            $this->requireActiveBranch($branchId);
            $this->query('INSERT INTO cashier_shifts (branch_id, user_id, user_name, close_mode, opening_cash) VALUES (?, ?, ?, ?, ?)',
                [$branchId, $userId, self::actorName(), self::closeMode(), Money::decimal($opening)]);
            $id = $this->db->lastInsertId();
            AuditLog::record('shift.open', 'shift', (int)$id, [], $branchId);
            return $id;
        });
    }

    public function requireActiveBranch(int $branch): void {
        if (!isset($this->branches->active(true)[$branch])) {
            throw new DomainException('branch_invalid');
        }
    }

    public function lockOwn(string $id): array {
        $shift = $this->find($id, true);
        if ((int)$shift['user_id'] !== (int)Session::get('user_id') || !AdminAccess::can('pos')) {
            throw new DomainException('staff_forbidden_message', 403);
        }
        return $shift;
    }

    public function lockOwnOpen(string $id): array {
        $shift = $this->lockOwn($id);
        if ($shift['status'] !== 'open') {
            throw new DomainException('pos_shift_closed');
        }
        return $shift;
    }

    public function lockOpenForBranch(int $branch): string {
        $id = $this->query("SELECT id FROM cashier_shifts WHERE user_id = ? AND branch_id = ? AND status = 'open' LIMIT 1 FOR UPDATE",
            [Session::get('user_id'), $branch])->fetchColumn();
        return $id === false ? throw new DomainException('return_open_shift_required') : (string)$id;
    }

    public function movement(string $id, mixed $type, mixed $amount, mixed $reason): void {
        $minor = self::amount($amount);
        if ($minor <= 0 || !in_array($type, ['cash_in', 'cash_out'], true)) {
            throw new DomainException('pos_invalid_amount');
        }
        $reason = self::noteText($reason, 255, true);
        $this->branches->transaction(function () use ($id, $type, $minor, $reason): void {
            $shift = $this->lockOwnOpen($id);
            $this->query('INSERT INTO shift_cash_movements (shift_id, branch_id, user_id, movement_type, amount, reason) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $shift['branch_id'], $shift['user_id'], $type, Money::decimal($minor), $reason]);
            AuditLog::record('shift.' . $type, 'shift', (int)$id, [], (int)$shift['branch_id']);
        });
    }

    public function close(string $id, mixed $actual, mixed $note): void {
        $actual = self::amount($actual);
        $note = self::noteText($note, 500, false);
        $this->branches->transaction(function () use ($id, $actual, $note): void {
            $shift = $this->lockOwnOpen($id);
            $totals = $this->totals($shift);
            $variance = $actual - $totals['expected_cash'];
            $this->query("UPDATE cashier_shifts SET cash_sales_total = ?, card_sales_total = ?, wallet_sales_total = ?,
                cash_in_total = ?, cash_out_total = ?, cash_refunds_total = ?, expected_cash = ?, sales_count = ?, items_sold_count = ?,
                actual_cash = ?, variance = ?, status = 'closed', closed_at = CURRENT_TIMESTAMP, close_mode = ?, close_note = ?
                WHERE id = ? AND status = 'open'", [
                ...array_values(self::decimals($totals)), Money::decimal($actual), self::checkedDecimal($variance), self::closeMode(), $note, $id,
            ]);
            AuditLog::record('shift.close', 'shift', (int)$id, [], (int)$shift['branch_id']);
        });
    }

    public function appendNote(string $id, mixed $note): void {
        AdminAccess::require('finance');
        $note = self::noteText($note, 500, true);
        $this->branches->transaction(function () use ($id, $note): void {
            $shift = $this->find($id, true);
            if ($shift['status'] !== 'closed') {
                throw new DomainException('pos_shift_open_status');
            }
            $this->query('INSERT INTO shift_audit_notes (shift_id, author_id, author_name, note) VALUES (?, ?, ?, ?)',
                [$id, Session::get('user_id'), self::actorName(), $note]);
            AuditLog::record('shift.note', 'shift', (int)$id, [], (int)$shift['branch_id']);
        });
    }

    public function receiptShift(string $id): array {
        return $this->find($id);
    }

    public function report(string $id): array {
        return $this->branches->transaction(function () use ($id): array {
            $shift = $this->find($id);
            $own = (int)$shift['user_id'] === (int)Session::get('user_id');
            if (!AdminAccess::can('finance') && !($own && AdminAccess::can('pos'))) {
                throw new DomainException('staff_forbidden_message', 403);
            }
            $closed = $shift['status'] === 'closed';
            $mode = $closed ? $shift['close_mode'] : self::closeMode();
            $visible = $closed || $mode === 'open' || AdminAccess::isFullAdmin() || (AdminAccess::can('finance') && !$own);
            $totals = $visible ? ($closed ? $shift : self::decimals($this->totals($shift))) : [];
            $movements = $this->query('SELECT * FROM shift_cash_movements WHERE shift_id = ? ORDER BY id', [$id])->fetchAll();
            $notes = $closed ? $this->query('SELECT * FROM shift_audit_notes WHERE shift_id = ? ORDER BY id', [$id])->fetchAll() : [];
            $items = $visible ? $this->query('SELECT i.order_id, i.title_ar, i.title_en, i.variant_label_ar, i.variant_label_en, i.quantity,
                i.unit_price, i.line_total, i.sold_at FROM order_items i JOIN orders o ON o.id = i.order_id
                WHERE i.shift_id = ? AND o.channel = ? AND o.status = ? ORDER BY i.sold_at, i.id', [$id, 'pos', Order::COMPLETED])->fetchAll() : [];
            $returns = $visible ? $this->query("SELECT r.return_code, r.order_id, r.processed_at, i.title_ar, i.title_en,
                i.variant_label_ar, i.variant_label_en, i.quantity, i.line_refund FROM return_requests r
                JOIN return_items i ON i.return_id = r.id WHERE r.shift_id = ? AND r.status = 'completed'
                AND r.refund_method = 'cash_drawer' ORDER BY r.id, i.id", [$id])->fetchAll() : [];
            return [
                'id' => $shift['id'], 'user_name' => $shift['user_name'], 'opened_at' => $shift['opened_at'],
                'closed_at' => $shift['closed_at'], 'opening_cash' => $shift['opening_cash'], 'branch' => $this->branches->findById((int)$shift['branch_id']),
                'close_note' => $shift['close_note'], 'closed' => $closed, 'mode' => $mode, 'own' => $own,
                'totals' => $totals, 'movements' => $movements, 'notes' => $notes, 'items' => $items, 'returns' => $returns,
            ];
        });
    }

    private function totals(array $shift): array {
        $id = $shift['id'];
        $sales = $this->query("SELECT
            COALESCE(SUM(CASE WHEN payment_method = 'pos_cash' THEN total_price ELSE 0 END), 0) AS cash_sales_total,
            COALESCE(SUM(CASE WHEN payment_method = 'pos_card' THEN total_price ELSE 0 END), 0) AS card_sales_total,
            COALESCE(SUM(CASE WHEN payment_method = 'pos_wallet' THEN total_price ELSE 0 END), 0) AS wallet_sales_total,
            COUNT(*) AS sales_count FROM orders WHERE shift_id = ? AND channel = 'pos' AND status = ?", [$id, Order::COMPLETED])->fetch();
        $movements = $this->query("SELECT
            COALESCE(SUM(CASE WHEN movement_type = 'cash_in' THEN amount ELSE 0 END), 0) AS cash_in_total,
            COALESCE(SUM(CASE WHEN movement_type = 'cash_out' THEN amount ELSE 0 END), 0) AS cash_out_total
            FROM shift_cash_movements WHERE shift_id = ?", [$id])->fetch();
        $items = $this->query("SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i JOIN orders o ON o.id = i.order_id
            WHERE i.shift_id = ? AND o.channel = 'pos' AND o.status = ?", [$id, Order::COMPLETED])->fetchColumn();
        $cash = self::amount($sales['cash_sales_total']);
        $in = self::amount($movements['cash_in_total']);
        $out = self::amount($movements['cash_out_total']);
        $refunds = self::amount($this->query("SELECT COALESCE(SUM(refund_total), 0) FROM return_requests
            WHERE shift_id = ? AND status = 'completed' AND refund_method = 'cash_drawer'", [$id])->fetchColumn());
        return [
            'cash_sales_total' => $cash, 'card_sales_total' => self::amount($sales['card_sales_total']),
            'wallet_sales_total' => self::amount($sales['wallet_sales_total']), 'cash_in_total' => $in, 'cash_out_total' => $out,
            'cash_refunds_total' => $refunds, 'expected_cash' => self::amount($shift['opening_cash']) + $cash + $in - $out - $refunds,
            'sales_count' => (int)$sales['sales_count'], 'items_sold_count' => (int)$items,
        ];
    }

    private static function decimals(array $totals): array {
        foreach (['cash_sales_total', 'card_sales_total', 'wallet_sales_total', 'cash_in_total', 'cash_out_total', 'cash_refunds_total', 'expected_cash'] as $key) {
            $totals[$key] = self::checkedDecimal($totals[$key]);
        }
        return $totals;
    }

    private static function checkedDecimal(int $amount): string {
        if (abs($amount) > Money::ORDER_MAX) {
            throw new DomainException('pos_invalid_amount');
        }
        return Money::decimal($amount);
    }

    private function find(string $id, bool $lock = false): array {
        $shift = $this->query('SELECT * FROM cashier_shifts WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch();
        if (!$shift) {
            throw new DomainException('pos_shift_missing', 404);
        }
        $this->checkBranch((int)$shift['branch_id']);
        return $shift;
    }

    private function checkBranch(int $branch): void {
        if (!AdminAccess::canAccessBranch($branch, requireMultiBranch: false)) {
            throw new DomainException('staff_forbidden_message', 403);
        }
    }

    private function query(string $sql, array $params): PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private static function amount(mixed $value): int {
        return Money::minor($value) ?? throw new DomainException('pos_invalid_amount');
    }

    private static function noteText(mixed $raw, int $length, bool $required): ?string {
        $text = Setting::optionalText($raw, $length, 'pos_invalid_note');
        if ($required && $text === null) {
            throw new DomainException('pos_invalid_note');
        }
        return $text;
    }

    private static function actorName(): string {
        return mb_substr((string)Session::get('user_name'), 0, 150);
    }
}
