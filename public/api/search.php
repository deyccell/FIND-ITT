<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/lib/ai.php';

header('Content-Type: application/json');
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']); exit;
}

$body = json_decode(file_get_contents('php://input'), true);
$description = trim($body['description'] ?? '');
if (!$description) { echo json_encode(['error' => 'description is required']); exit; }

try {
    $stmt = db()->query("SELECT * FROM items WHERE status IN ('unclaimed','pending')");
    $items = $stmt->fetchAll();
    if (empty($items)) { echo json_encode(['matches' => []]); exit; }

    $aiMatches = aiMatchItems($description, $items);
    $matches = [];
    foreach ($aiMatches as $m) {
        foreach ($items as $item) {
            if ((string)$item['id'] === (string)$m['item_id']) {
                unset($item['hidden_identifier']);
                $matches[] = ['item' => $item, 'score' => $m['score'], 'reason' => $m['reason']];
                break;
            }
        }
    }
    echo json_encode(['matches' => $matches]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
