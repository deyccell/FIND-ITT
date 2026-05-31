<?php
require_once __DIR__ . '/../../config/db.php';

function getAuditLogs(int $limit = 100): array {
    $stmt = db()->prepare("
        SELECT 
            a.*,
            u.name AS actor_name
        FROM audit_log a
        LEFT JOIN users u ON a.actor_id = u.id
        ORDER BY a.created_at DESC
        LIMIT ?
    ");

    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}