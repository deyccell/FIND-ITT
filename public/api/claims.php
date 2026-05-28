<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/controllers/ClaimController.php';

header('Content-Type: application/json');
requireLogin();

$body = json_decode(file_get_contents('php://input'), true);
$action = $body['action'] ?? '';
$user = getCurrentUser();

try {
    if ($action === 'submit') {
        $result = submitClaim((int)$body['item_id'], $user['id'], (float)($body['match_score'] ?? 0));
        echo json_encode($result);
    } elseif ($action === 'answer') {
        $result = submitAnswer((int)$body['claim_id'], $body['answer']);
        echo json_encode(['ok' => true, 'evaluation' => $result]);
    } else {
        echo json_encode(['error' => 'Unknown action']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
