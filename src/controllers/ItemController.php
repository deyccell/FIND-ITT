<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../lib/ai.php';

function getItems(?string $status = null): array {
    $sql = "SELECT i.*, u.name as logged_by_name FROM items i LEFT JOIN users u ON i.logged_by = u.id";
    $params = [];
    if ($status) {
        $sql .= " WHERE i.status = ?";
        $params[] = $status;
    }
    $sql .= " ORDER BY i.created_at DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getItem(int $id, bool $includeHidden = false): ?array {
    $stmt = db()->prepare("SELECT * FROM items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) return null;
    if (!$includeHidden) unset($item['hidden_identifier']);
    return $item;
}

function logItem(array $data, int $staffId): int {
    $aiTags = aiGenerateTags($data['category'], $data['description']);
    $stmt = db()->prepare("
        INSERT INTO items (category, description, hidden_identifier, location_found, date_found, image_path, ai_tags, logged_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $data['category'],
        $data['description'],
        $data['hidden_identifier'] ?? null,
        $data['location_found'],
        $data['date_found'],
        $data['image_path'] ?? null,
        $aiTags,
        $staffId
    ]);
    $id = (int) db()->lastInsertId();
    auditLog('item_logged', $staffId, $id, null, ['category' => $data['category']]);
    return $id;
}

function updateItemStatus(int $id, string $status): void {
    $stmt = db()->prepare("UPDATE items SET status = ? WHERE id = ?");
    $stmt->execute([$status, $id]);
}

function deleteItem(int $id): void {
    $stmt = db()->prepare("DELETE FROM items WHERE id = ?");
    $stmt->execute([$id]);
}

function auditLog(string $action, ?int $actorId, ?int $itemId, ?int $claimId, array $details = []): void {
    $stmt = db()->prepare("INSERT INTO audit_log (action, actor_id, item_id, claim_id, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$action, $actorId, $itemId, $claimId, json_encode($details)]);
}
