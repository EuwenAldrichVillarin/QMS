<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: /login');
    exit;
}

// Check if it's an AJAX request - FIXED
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../admin_functions.php';

// Get action and queue ID
$action = $_GET['action'] ?? '';
$queueId = $_GET['id'] ?? null;

// Get database connection
$conn = getDBConnection();

// Get admin's counter assignment
$counterNumber = null;
$counterStmt = $conn->prepare("
    SELECT counter_number 
    FROM counter_assignments 
    WHERE student_id = ? AND is_active = 1 
    ORDER BY assigned_at DESC 
    LIMIT 1
");
$studentIdStr = (string)$_SESSION['user']['studentId'];
$counterStmt->bind_param("s", $studentIdStr);
$counterStmt->execute();
$counterResult = $counterStmt->get_result();
if ($counterRow = $counterResult->fetch_assoc()) {
    $counterNumber = $counterRow['counter_number'];
}
$counterStmt->close();

// Enforce global pause: block all actions when paused, except toggling pause
$isPaused = false;
$pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
if ($pauseStmt) {
    $pauseStmt->execute();
    $pauseResult = $pauseStmt->get_result();
    if ($pauseRow = $pauseResult->fetch_assoc()) {
        $isPaused = (bool)(int)$pauseRow['setting_value'];
    }
    $pauseStmt->close();
}

if ($isPaused && $action !== 'toggle_pause') {
    $conn->close();
    if ($isAjax) {
        echo json_encode(['success' => false, 'error' => 'Queue system is paused']);
        exit;
    } else {
        header('Location: Queue.php?error=paused');
        exit;
    }
}

// Check counter assignment for serving actions (but NOT for toggle_pause)
if ($action !== 'toggle_pause' && !$counterNumber) {
    $conn->close();
    if ($isAjax) {
        echo json_encode(['success' => false, 'error' => 'No counter assignment found. Please assign a counter first.']);
        exit;
    } else {
        header('Location: Queue.php?error=no_counter');
        exit;
    }
}

try {
    switch ($action) {
        case 'complete':
            // Mark current queue as completed
            if ($queueId) {
                // Update current queue to completed
                $stmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'completed',
                        completed_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param("i", $queueId);
                $stmt->execute();
                $stmt->close();
                
                // Log the action
                logQueueAction($conn, $queueId, 'completed', 'Queue marked as completed');
                
                // Get next queue and serve it
                $nextQueue = getNextQueueToServe($conn, $counterNumber);
                if ($nextQueue) {
                    $stmt = $conn->prepare("
                        UPDATE queues 
                        SET status = 'serving',
                            window_number = ?,
                            served_at = NOW(),
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->bind_param("ii", $counterNumber, $nextQueue['id']);
                    $stmt->execute();
                    $stmt->close();
                    
                    logQueueAction($conn, $nextQueue['id'], 'serving', 'Queue now being served at counter ' . $counterNumber);
                }
            }
            break;
            
        case 'stall':
            // Mark current queue as stalled
            if ($queueId) {
                // Update to stalled status
                $stmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'stalled',
                        window_number = NULL,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param("i", $queueId);
                $stmt->execute();
                $stmt->close();
                
                // Log the action
                logQueueAction($conn, $queueId, 'stalled', 'Queue marked as stalled');
                
                // Get next queue and serve it
                $nextQueue = getNextQueueToServe($conn, $counterNumber);
                if ($nextQueue) {
                    $stmt = $conn->prepare("
                        UPDATE queues 
                        SET status = 'serving',
                            window_number = ?,
                            served_at = NOW(),
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->bind_param("ii", $counterNumber, $nextQueue['id']);
                    $stmt->execute();
                    $stmt->close();
                    
                    logQueueAction($conn, $nextQueue['id'], 'serving', 'Queue now being served at counter ' . $counterNumber);
                }
            }
            break;
            
        case 'skip':
            // Mark current queue as skipped
            if ($queueId) {
                // Update to skipped status
                $stmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'skipped',
                        window_number = NULL,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param("i", $queueId);
                $stmt->execute();
                $stmt->close();
                
                // Log the action
                logQueueAction($conn, $queueId, 'skipped', 'Queue skipped');
                
                // Get next queue and serve it
                $nextQueue = getNextQueueToServe($conn, $counterNumber);
                if ($nextQueue) {
                    $stmt = $conn->prepare("
                        UPDATE queues 
                        SET status = 'serving',
                            window_number = ?,
                            served_at = NOW(),
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->bind_param("ii", $counterNumber, $nextQueue['id']);
                    $stmt->execute();
                    $stmt->close();
                    
                    logQueueAction($conn, $nextQueue['id'], 'serving', 'Queue now being served at counter ' . $counterNumber);
                }
            }
            break;
            
        case 'next':
            // Call next queue (without completing current)
            // First, reset any currently serving queue back to waiting
            $resetStmt = $conn->prepare("
                UPDATE queues 
                SET status = 'waiting',
                    window_number = NULL,
                    served_at = NULL
                WHERE status = 'serving'
                AND DATE(created_at) = CURDATE()
            ");
            $resetStmt->execute();
            $resetStmt->close();
            
            // Get next queue and serve it
            $nextQueue = getNextQueueToServe($conn, $counterNumber);
            if ($nextQueue) {
                $stmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        window_number = ?,
                        served_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param("ii", $counterNumber, $nextQueue['id']);
                $stmt->execute();
                $stmt->close();
                
                logQueueAction($conn, $nextQueue['id'], 'serving', 'Queue called to counter ' . $counterNumber);
            }
            break;
            
        case 'resume':
            // Resume a stalled queue
            if ($queueId) {
                $stmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        window_number = ?,
                        served_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param("ii", $counterNumber, $queueId);
                $stmt->execute();
                $stmt->close();
                
                logQueueAction($conn, $queueId, 'resumed', 'Stalled queue resumed at counter ' . $counterNumber);
            }
            break;
            
        case 'toggle_pause':
            // Toggle the pause state in database (global for all counters)
            // Get current pause state from database
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $currentPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $currentPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            // Toggle the pause state
            $newPausedState = $currentPaused ? '0' : '1';
            
            // Update in database
            $updateStmt = $conn->prepare("
                INSERT INTO system_settings (setting_key, setting_value, updated_at)
                VALUES ('queuePaused', ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    setting_value = VALUES(setting_value),
                    updated_at = NOW()
            ");
            $updateStmt->bind_param("s", $newPausedState);
            $updateStmt->execute();
            $updateStmt->close();
            
            // Log the action
            $pauseState = $newPausedState === '1' ? 'paused' : 'resumed';
            logQueueAction($conn, null, $pauseState, 'Queue system ' . $pauseState . ' globally');
            
            break;
            
        default:
            $conn->close();
            if ($isAjax) {
                echo json_encode(['success' => false, 'error' => 'Invalid action']);
                exit;
            } else {
                header('Location: Queue.php');
                exit;
            }
    }
    
    $conn->close();
    
    // Return appropriate response
    if ($isAjax) {
        echo json_encode(['success' => true]);
        exit;
    } else {
        header('Location: Queue.php');
        exit;
    }
    
} catch (Exception $e) {
    error_log("Queue action error: " . $e->getMessage());
    if (isset($conn)) {
        $conn->close();
    }
    
    if ($isAjax) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    } else {
        header('Location: Queue.php?error=1');
        exit;
    }
}
?>