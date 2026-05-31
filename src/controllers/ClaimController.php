<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../lib/ai.php';
require_once __DIR__ . '/ItemController.php';

/**
 * Fetch claims with integrated item definitions and administrative tracking properties
 */
function getClaims(?string $status = null, ?int $limit = null, ?int $offset = null): array {
    // FIXED: Appended c.student_reference_photo to fetch student-uploaded proof images safely
    $sql = "SELECT c.*, 
                   c.student_reference_photo, -- ◄ FIXED: Added column injection here
                   i.category, 
                   i.description as item_description, 
                   i.image_path, 
                   i.location_found, 
                   i.date_found,
                   i.hidden_identifier, 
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
    
    // Safely bind types to avoid broken pagination syntax limits in strict SQL engines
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
    // FIXED: Added c.student_reference_photo to single fetch query structure
    $stmt = db()->prepare(
        "SELECT c.*,
                c.student_reference_photo, -- ◄ FIXED: Added column injection here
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
        'hidden_identifier' => $claim['hidden_identifier'] 
    ];
    
    $eval = aiEvaluateAnswer($item, $claim['ai_question'], $answer);

    $stmt = db()->prepare("UPDATE claims SET student_answer = ?, ai_confidence = ?, ai_confidence_reason = ? WHERE id = ?");
    $stmt->execute([$answer, $eval['confidence'], $eval['reason'], $claimId]);

    return $eval;
}

/**
 * Handle staff verification matrix choices with integrated snapshot ledger tracking
 */
function reviewClaim(int $claimId, string $decision, ?string $staffNotes, int $staffId): void {
    $db = db();

    // 1. Fetch Claim historical data BEFORE state modification
    $claim = getClaim($claimId);
    if (!$claim) throw new Exception('Claim not found');

    // 2. Fetch corresponding raw Item details for historical isolation 
    $itemStmt = $db->prepare("SELECT * FROM items WHERE id = ? LIMIT 1");
    $itemStmt->execute([$claim['item_id']]);
    $itemRaw = $itemStmt->fetch(PDO::FETCH_ASSOC);

    // 3. Fetch processing Staff Actor demographics details
    $staffStmt = $db->prepare("SELECT id, google_id, email, name, avatar, role FROM users WHERE id = ? LIMIT 1");
    $staffStmt->execute([$staffId]);
    $staffRaw = $staffStmt->fetch(PDO::FETCH_ASSOC);

    try {
        $db->beginTransaction();

        // 4. Update the verification state status on the target claims entry
        $stmt = $db->prepare("UPDATE claims SET status = ?, staff_notes = ?, reviewed_by = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$decision, $staffNotes, $staffId, $claimId]);

        if ($decision === 'approved') {
            updateItemStatus($claim['item_id'], 'claimed');
            
            // Auto-reject any remaining conflicting candidate entries out there
            $stmt = $db->prepare("UPDATE claims SET status = 'rejected', updated_at = NOW() WHERE item_id = ? AND id != ? AND status = 'pending'");
            $stmt->execute([$claim['item_id'], $claimId]);
        } else {
            // Check fallback structural restoration mapping criteria parameters
            $stmt = $db->prepare("SELECT id FROM claims WHERE item_id = ? AND id != ? AND status = 'pending'");
            $stmt->execute([$claim['item_id'], $claimId]);
            if (!$stmt->fetch()) {
                updateItemStatus($claim['item_id'], 'unclaimed');
            }
        }

        // --- IMMUTABLE POINT-IN-TIME LEDGER SNAPSHOTS ---
        $actorSnapshot = json_encode($staffRaw ?: []);
        $itemSnapshot  = json_encode($itemRaw  ?: []);
        $claimSnapshot = json_encode($claim    ?: []);

        $actionLabel = "claim_" . $decision;
        $detailsPayload = json_encode(['notes' => $staffNotes]);

        // Direct SQL Injection to update audit log parameters safely alongside snapshots
        $logStmt = $db->prepare("
            INSERT INTO audit_log (
                action, actor_id, item_id, claim_id, details, 
                actor_snapshot, item_snapshot, claim_snapshot, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $logStmt->execute([
            $actionLabel,
            $staffId,
            $claim['item_id'],
            $claimId,
            $detailsPayload,
            $actorSnapshot,
            $itemSnapshot,
            $claimSnapshot
        ]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}