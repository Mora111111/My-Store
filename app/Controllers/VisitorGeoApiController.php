<?php

class VisitorGeoApiController {
    public function store(): void {
        header('Content-Type: application/json; charset=UTF-8');
        if (!Setting::isFeatureEnabled('online_visitors')) {
            http_response_code(403);
            echo json_encode(['status' => 'skipped']);
            return;
        }
        $data = json_decode(file_get_contents('php://input', false, null, 0, 4097), true);
        try {
            if (!is_array($data) || !SecurityBudget::consume('visitor-region', (string)Session::analyticsKey(), 5, 300)) {
                http_response_code(is_array($data) ? 429 : 400);
                echo json_encode(['status' => 'skipped']);
                return;
            }
            echo json_encode(['status' => Session::saveVisitorLocation($data) ? 'ok' : 'skipped']);
        } catch (Throwable $error) {
            error_log('Visitor region update failed: ' . $error);
            http_response_code(503);
            echo json_encode(['status' => 'skipped']);
        }
    }
}
