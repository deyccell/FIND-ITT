<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/lib/ai.php';

requireLogin();

// Always output JSON — catch everything including fatal errors
header('Content-Type: application/json');

function respond(array $data): void {
    echo json_encode($data);
    exit;
}

// Global error handler so PHP errors return JSON instead of HTML
set_exception_handler(function(Throwable $e) {
    http_response_code(500);
    respond(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
});

set_error_handler(function(int $errno, string $errstr) {
    respond(['success' => false, 'message' => "PHP error ($errno): $errstr"]);
});

$user = getCurrentUser();

// Transitioned from raw JSON string reading to standard multi-part form parameters 
// to gracefully accept file uploads alongside textual inputs
$itemId = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
$answer = isset($_POST['student_answer']) ? trim($_POST['student_answer']) : '';
$uploadedPhotoPath = null;

if (!$itemId) respond(['success' => false, 'message' => 'Invalid item ID.']);
if (!$answer) respond(['success' => false, 'message' => 'Please provide a description.']);

// 1. Process Optional Student Reference Photo Upload
if (isset($_FILES['student_reference_photo']) && $_FILES['student_reference_photo']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['student_reference_photo']['tmp_name'];
    $fileName    = $_FILES['student_reference_photo']['name'];
    
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

    if (in_array($fileExtension, $allowedExtensions)) {
        // Generate a secure, unique hash name matching your project conventions
        $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
        
        // Define directory paths matching your find-it setup
        $uploadFileDir = __DIR__ . '/../../public/uploads/';
        $dest_path     = $uploadFileDir . $newFileName;
        
        if (!is_dir($uploadFileDir)) {
            mkdir($uploadFileDir, 0755, true);
        }

        if (move_uploaded_file($fileTmpPath, $dest_path)) {
            $uploadedPhotoPath = 'http://localhost/find-it/public/uploads/' . $newFileName;
        } else {
            respond(['success' => false, 'message' => 'Failed to move uploaded reference photo file.']);
        }
    } else {
        respond(['success' => false, 'message' => 'Invalid file extension. Only JPG, JPEG, PNG, and WEBP are allowed.']);
    }
}

// 2. Fetch the corresponding item from inventory
try {
    $stmt = db()->prepare("SELECT * FROM items WHERE id = ? LIMIT 1");
    $stmt->execute([$itemId]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    respond(['success' => false, 'message' => 'DB error fetching item: ' . $e->getMessage()]);
}

if (!$item) respond(['success' => false, 'message' => 'Item not found.']);

// Normalise status check — handles matching cases safely
$status = strtolower(trim($item['status'] ?? ''));
if ($status !== 'unclaimed') {
    respond(['success' => false, 'message' => 'This item has already been claimed or is pending review.']);
}

// 3. Check for existing pending claim from this student
try {
    $stmt = db()->prepare("
        SELECT id FROM claims
        WHERE item_id = ? AND student_id = ? AND status = 'pending'
        LIMIT 1
    ");
    $stmt->execute([$itemId, $user['id']]);
    if ($stmt->fetch()) {
        respond(['success' => false, 'message' => 'You already have a pending claim for this item.']);
    }
} catch (PDOException $e) {
    respond(['success' => false, 'message' => 'DB error checking claims: ' . $e->getMessage()]);
}

// 4. Generate validation question via ai.php integration
$itemForAI = [
    'category'          => $item['category']          ?? '',
    'description'       => $item['description']       ?? '',
    'location_found'    => $item['location_found']    ?? '',
    'hidden_identifier' => $item['hidden_identifier'] ?? '', 
];

try {
    $aiQuestion = aiGenerateQuestion($itemForAI);
} catch (Throwable $e) {
    $aiQuestion = 'Please describe any unique detail about this item that only the true owner would know.';
}

// 5. Execute DB Transaction to insert claim and update inventory state in tandem
try {
    $db = db();
    $db->beginTransaction();

    // Insert new pending claim including the student's optional verification image path
    $stmt = $db->prepare("
        INSERT INTO claims (
            item_id, student_id, ai_question, student_answer, 
            student_reference_photo, status, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, 'pending', NOW(), NOW())
    ");
    $stmt->execute([$itemId, $user['id'], $aiQuestion, $answer, $uploadedPhotoPath]);

    // Update main inventory item status so it drops out of the public searching scope instantly
    $updateStmt = $db->prepare("
        UPDATE items 
        SET status = 'pending', updated_at = NOW() 
        WHERE id = ?
    ");
    $updateStmt->execute([$itemId]);

    $db->commit();

    respond(['success' => true, 'message' => 'Claim submitted! OSAS staff will review your description shortly.']);

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    respond(['success' => false, 'message' => 'DB error executing claim transaction: ' . $e->getMessage()]);
}