<?php
// reset_queue_number.php - API endpoint to reset queue number counter
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../../config.php';

try {
    $conn = getDBConnection();
    
    $input = json_decode(file_get_contents('php://input'), true);
    $queueType = $input['queue_type'] ?? null;
    
    if (!$queueType || !in_array($queueType, ['regular', 'priority'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid queue type']);
        $conn->close();
        exit;
    }
    
    $prefix = ($queueType === 'priority') ? 'P' : 'R';
    $today = date('Y-m-d');
    
    // Find the minimum active queue number
    // Active statuses: waiting, serving, stalled, skipped
    // Inactive statuses: completed, cancelled
    $minActiveQuery = "
        SELECT MIN(CAST(SUBSTRING_INDEX(queue_number, '-', -1) AS UNSIGNED)) as min_number
        FROM queues 
        WHERE queue_type = ? 
        AND DATE(created_at) = CURDATE()
        AND queue_number LIKE ?
        AND status IN ('waiting', 'serving', 'stalled', 'skipped')
    ";
    $minStmt = $conn->prepare($minActiveQuery);
    $prefixPattern = $prefix . '-%';
    $minStmt->bind_param("ss", $queueType, $prefixPattern);
    $minStmt->execute();
    $minResult = $minStmt->get_result();
    $minRow = $minResult->fetch_assoc();
    $minStmt->close();
    
    // Get minimum active number (0 if no active queues exist)
    $minActiveNumber = $minRow && $minRow['min_number'] !== null ? (int)$minRow['min_number'] : 0;
    
    // If there are active queues, set counter to minActiveNumber - 1
    // This way, the next generated number will be minActiveNumber
    // But we'll check in generateQueueNumber if that number is available
    $counterValue = $minActiveNumber > 0 ? ($minActiveNumber - 1) : 0;
    
    // Update or insert the counter
    $resetStmt = $conn->prepare("UPDATE queue_counters SET current_number = ?, last_reset_date = ? WHERE queue_type = ?");
    $resetStmt->bind_param("iss", $counterValue, $today, $queueType);
    
    if ($resetStmt->execute()) {
        // If no rows were affected, insert a new counter
        if ($resetStmt->affected_rows === 0) {
            $insertStmt = $conn->prepare("INSERT INTO queue_counters (queue_type, current_number, last_reset_date) VALUES (?, ?, ?)");
            $insertStmt->bind_param("sis", $queueType, $counterValue, $today);
            $insertStmt->execute();
            $insertStmt->close();
        }
        
        $resetStmt->close();
        $conn->close();
        
        echo json_encode([
            'success' => true,
            'message' => ucfirst($queueType) . ' queue number counter reset successfully',
            'min_active_number' => $minActiveNumber,
            'counter_set_to' => $counterValue
        ]);
    } else {
        $resetStmt->close();
        $conn->close();
        throw new Exception('Failed to reset queue counter');
    }
    
} catch (Exception $e) {
    error_log("Error resetting queue number: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>

