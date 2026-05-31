<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../lib/ai.php';

/**
 * Get all items (with staff name preserved even if user is deleted)
 */
function getItems(?string $status = null): array {

    $sql = "
        SELECT 
            i.*,
            COALESCE(i.logged_by_name, u.name) AS logged_by_name
        FROM items i
        LEFT JOIN users u ON i.logged_by = u.id
    ";

    $params = [];

    if ($status) {
        $sql .= " WHERE i.status = ? ";
        $params[] = $status;
    }

    $sql .= " ORDER BY i.created_at DESC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Get single item safely
 */
function getItem(int $id, bool $includeHidden = false): ?array {

    $stmt = db()->prepare("
        SELECT i.*, 
               COALESCE(i.logged_by_name, u.name) AS logged_by_name
        FROM items i
        LEFT JOIN users u ON i.logged_by = u.id
        WHERE i.id = ?
    ");

    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if (!$item) return null;

    if (!$includeHidden) {
        unset($item['hidden_identifier']);
    }

    return $item;
}

/**
 * Log new item (WITH SNAPSHOT NAME FIX)
 */
function logItem(array $data, int $staffId): int {

    $aiTags = aiGenerateTags($data['category'], $data['description']);

    // Get staff name snapshot (IMPORTANT for soft delete safety)
    $stmtUser = db()->prepare("SELECT name FROM users WHERE id = ?");
    $stmtUser->execute([$staffId]);
    $staffName = $stmtUser->fetchColumn();

    $stmt = db()->prepare("
        INSERT INTO items (
            category,
            description,
            hidden_identifier,
            location_found,
            date_found,
            image_path,
            ai_tags,
            logged_by,
            logged_by_name
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $data['category'],
        $data['description'],
        $data['hidden_identifier'] ?? null,
        $data['location_found'],
        $data['date_found'],
        $data['image_path'] ?? null,
        $aiTags,
        $staffId,
        $staffName
    ]);

    $id = (int) db()->lastInsertId();

    auditLog('item_logged', $staffId, $id, null, [
        'category' => $data['category']
    ]);

    return $id;
}

/**
 * Update item status
 */
function updateItemStatus(int $id, string $status): void {
    $stmt = db()->prepare("UPDATE items SET status = ? WHERE id = ?");
    $stmt->execute([$status, $id]);
}

/**
 * SAFE DELETE (you can later convert this to soft delete if needed)
 */
function deleteItem(int $id): void {
    $stmt = db()->prepare("DELETE FROM items WHERE id = ?");
    $stmt->execute([$id]);
}

/**
 * AUDIT LOG (unchanged but safe)
 */
function auditLog(
    string $action,
    ?int $actorId,
    ?int $itemId,
    ?int $claimId,
    array $details = []
): void {

    $stmt = db()->prepare("
        INSERT INTO audit_log (
            action,
            actor_id,
            item_id,
            claim_id,
            details
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $action,
        $actorId,
        $itemId,
        $claimId,
        json_encode($details)
    ]);
}

/**
 * Create a new Lost Item Report (Submitted by a Student)
 */
function createLostReport(array $data, int $studentId): int {
    $stmt = db()->prepare("
        INSERT INTO lost_reports (
            student_id,
            category,
            description,
            distinct_marks,
            location_lost,
            date_lost,
            image_path,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'searching')
    ");

    $stmt->execute([
        $studentId,
        $data['category'],
        $data['description'],
        $data['distinct_marks'] ?? null,
        $data['location_lost'] ?? null,
        $data['date_lost'] ?? null,
        $data['image_path'] ?? null
    ]);

    return (int) db()->lastInsertId();
}

/**
 * Get all lost reports (can be filtered by status or student_id)
 */
function getLostReports(?int $studentId = null, ?string $status = null): array {
    $sql = "SELECT lr.*, u.name as student_name, u.email as student_email 
            FROM lost_reports lr
            JOIN users u ON lr.student_id = u.id";
    
    $where = [];
    $params = [];

    if ($studentId) {
        $where[] = "lr.student_id = ?";
        $params[] = $studentId;
    }

    if ($status) {
        $where[] = "lr.status = ?";
        $params[] = $status;
    }

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY lr.created_at DESC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Get a single lost report details
 */
function getLostReport(int $id): ?array {
    $stmt = db()->prepare("
        SELECT lr.*, u.name as student_name, u.email as student_email 
        FROM lost_reports lr
        JOIN users u ON lr.student_id = u.id
        WHERE lr.id = ?
    ");
    $stmt->execute([$id]);
    $report = $stmt->fetch();
    return $report ?: null;
}

/**
 * Advanced Auto-Matching Engine
 * Finds inventory items matching the category, lost after the found date, or using keywords
 */
function findPotentialMatches(array $report): array {
    // 1. Core structural match: Same category, found on/after it was lost, and still unclaimed
    $sql = "
        SELECT i.*, 
               COALESCE(u.name, 'Unknown Staff') AS logged_by_name
        FROM items i
        LEFT JOIN users u ON i.logged_by = u.id
        WHERE i.category = ? 
          AND i.status = 'unclaimed'
          AND i.date_found >= ?
        ORDER BY i.date_found ASC
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute([
        $report['category'],
        $report['date_lost']
    ]);

    return $stmt->fetchAll();
}