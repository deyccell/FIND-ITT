<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../lib/ai.php';
require_once __DIR__ . '/ItemController.php';

/**
 * Fetch claims with integrated item definitions and administrative tracking properties
 */
function getClaims(?string $status = null, ?int $limit = null, ?int $offset = null): array {
    // 1. Fully unified SQL statement containing the critical hidden_identifier column injection
    $sql = "SELECT c.*, 
                   i.category, 
                   i.description as item_description, 
                   i.image_path, 
                   i.location_found, 
                   i.date_found,
                   i.hidden_identifier, -- ◄ CRITICAL: Now always fetched safely for UI reveals
                   u.name as student_name, 
                   u.email as student_email, 
                   u.avatar as student_avatar
            FROM claims c
            JOIN items i ON c.item_id = i.id
            JOIN users u ON c.student_id = u.id";
    
    if ($status) {
        $sql .= " WHERE c.status = ?";
    }
    
    // Sort matching priority logic by descending submission timestamps
    $sql .= " ORDER BY c.created_at DESC";
    
    if ($limit !== null && $offset !== null) {
        $sql .= " LIMIT ? OFFSET ?";
    }
    
    $stmt = db()->prepare($sql);
    $paramIndex = 1;
    
    // 2. Safely bind types to avoid broken pagination syntax limits in strict SQL engines
    if ($status) {
        $stmt->bindValue($paramIndex++, $status, PDO::PARAM_STR);
    }
    
    if ($limit !== null && $offset !== null) {
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex++, $offset, PDO::PARAM_INT);
    }
    
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Fetch a single claim by its primary key ID
 */
function getClaim(int $id): ?array {
    $stmt = db()->prepare(
        "SELECT c.*,
                i.category,
                i.description  AS item_description,
                i.image_path,
                i.location_found,
                i.date_found,
                i.hidden_identifier,
                u.name         AS student_name,
                u.email        AS student_email,
                u.avatar       AS student_avatar
         FROM claims c
         JOIN items  i ON c.item_id    = i.id
         JOIN users  u ON c.student_id = u.id
         WHERE c.id = ?
         LIMIT 1"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Get total counter aggregates for pagination offsets
 */
function getClaimsCount(?string $status = null): int {
    $sql = "SELECT COUNT(*) FROM claims c";
    $params = [];
    
    if ($status) {
        $sql .= " WHERE c.status = ?";
        $params[] = $status;
    }
    
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

/**
 * Submit a student item claim initialization request
 */
function submitClaim(int $itemId, int $studentId, float $matchScore): array {
    $item = getItem($itemId, true);
    if (!$item) throw new Exception('Item not found');
    if ($item['status'] === 'claimed') throw new Exception('Item already claimed');

    // Prevent duplicate pending processing vectors
    $stmt = db()->prepare("SELECT id FROM claims WHERE item_id = ? AND student_id = ? AND status = 'pending'");
    $stmt->execute([$itemId, $studentId]);
    if ($stmt->fetch()) throw new Exception('You already have a pending claim for this item');

    $question = aiGenerateQuestion($item);

    $stmt = db()->prepare("INSERT INTO claims (item_id, student_id, match_score, ai_question) VALUES (?, ?, ?, ?)");
    $stmt->execute([$itemId, $studentId, $matchScore, $question]);
    $claimId = (int) db()->lastInsertId();

    updateItemStatus($itemId, 'pending');
    auditLog('claim_submitted', $studentId, $itemId, $claimId, ['match_score' => $matchScore]);

    return ['id' => $claimId, 'ai_question' => $question];
}

/**
 * Evaluate answer response updates
 */
function submitAnswer(int $claimId, string $answer): array {
    $claim = getClaim($claimId);
    if (!$claim) throw new Exception('Claim not found');

    // Pack historical criteria variables into an array shape for evaluation safely
    $item = [
        'category'          => $claim['category'], 
        'description'       => $claim['item_description'], 
        'hidden_identifier' => $claim['hidden_identifier'] // This works now thanks to the fixed query selection block
    ];
    
    $eval = aiEvaluateAnswer($item, $claim['ai_question'], $answer);

    $stmt = db()->prepare("UPDATE claims SET student_answer = ?, ai_confidence = ?, ai_confidence_reason = ? WHERE id = ?");
    $stmt->execute([$answer, $eval['confidence'], $eval['reason'], $claimId]);

    return $eval;
}

/**
 * Handle staff verification matrix choices
 */
function reviewClaim(int $claimId, string $decision, ?string $staffNotes, int $staffId): void {
    $claim = getClaim($claimId);
    if (!$claim) throw new Exception('Claim not found');

    $stmt = db()->prepare("UPDATE claims SET status = ?, staff_notes = ?, reviewed_by = ? WHERE id = ?");
    $stmt->execute([$decision, $staffNotes, $staffId, $claimId]);

    if ($decision === 'approved') {
        updateItemStatus($claim['item_id'], 'claimed');
        // Auto-reject any remaining conflicting candidate entries out there
        $stmt = db()->prepare("UPDATE claims SET status = 'rejected' WHERE item_id = ? AND id != ? AND status = 'pending'");
        $stmt->execute([$claim['item_id'], $claimId]);
    } else {
        // Fallback restoration mapping criteria parameters
        $stmt = db()->prepare("SELECT id FROM claims WHERE item_id = ? AND id != ? AND status = 'pending'");
        $stmt->execute([$claim['item_id'], $claimId]);
        if (!$stmt->fetch()) {
            updateItemStatus($claim['item_id'], 'unclaimed');
        }
    }

    auditLog("claim_{$decision}", $staffId, $claim['item_id'], $claimId, ['notes' => $staffNotes]);
}