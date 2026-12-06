<?php
class NotificationController {
    public function markRead(): void {
        $this->mark(false);
    }

    public function markAllRead(): void {
        $this->mark(true);
    }

    public function markReference(): void {
        header('Content-Type: application/json');
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            $this->respond(401, ['success' => false]);
            return;
        }
        $body = json_decode(file_get_contents('php://input', false, null, 0, 4096), true);
        $type = $body['type'] ?? '';
        $allowedTypes = AdminAccess::notificationTypes();
        if ($allowedTypes !== null && !in_array($type, $allowedTypes, true)) {
            AdminAccess::forbid(true);
        }
        $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($type === 'order' && $id !== false && AdminAccess::branchId() !== null) {
            $order = (new Order())->findById($id);
            AdminAccess::requireBranchAccess(isset($order['branch_id']) ? (int)$order['branch_id'] : null, true);
        }
        if ($type !== 'message' && ($type !== 'order' || $id === false || !(new Order())->getByIdAndUser($id, $userId))) {
            $this->respond(400, ['success' => false]);
            return;
        }

        try {
            $saved = (new Notification())->markByReferenceAsRead($userId, $type, $type === 'order' ? $id : null);
            $this->respond($saved ? 200 : 500, ['success' => $saved]);
        } catch (Throwable $error) {
            error_log('Notification reference update failed: ' . $error);
            $this->respond(500, ['success' => false]);
        }
    }

    private function mark(bool $all): void {
        header('Content-Type: application/json');
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            $this->respond(401, ['success' => false]);
            return;
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf_token'] ?? null;
        if (!is_string($token) || $token === '' || !CSRF::validate($token)) {
            $this->respond(403, ['success' => false]);
            return;
        }

        $notificationId = $all ? null : filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($notificationId === false) {
            $this->respond(400, ['success' => false]);
            return;
        }

        try {
            $notifications = new Notification();
            $saved = $all
                ? $notifications->markAllAsRead($userId)
                : $notifications->markAsRead($notificationId, $userId);
            if ($saved) {
                $this->respond(200, ['success' => true, 'unread_count' => $all ? 0 : $notifications->getUnreadCount($userId)]);
                return;
            }
            if (!$all && AdminAccess::notificationTypes() !== null) {
                AdminAccess::forbid(true);
            }
        } catch (Throwable $e) {
            error_log('Notification read update failed: ' . $e->getMessage());
        }

        $this->respond(500, ['success' => false]);
    }

    private function respond(int $status, array $data): void {
        http_response_code($status);
        echo json_encode($data);
    }
}
