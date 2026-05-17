<?php
/**
 * Backend API for Working Queue Management
 * Handles queue operations for workers at their assigned counters
 */

session_start();
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../admin_functions.php';

header('Content-Type: application/json; charset=utf-8');

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}

$studentId = $_SESSION['user']['studentId'];
$counterNumber = $_SESSION['user']['counterNumber'] ?? null;

$conn = getDBConnection();

// If counter number is not in session, try to get it from database
if (!$counterNumber) {
    $studentIdStr = (string)$studentId;
    $counterStmt = $conn->prepare("
        SELECT counter_number 
        FROM counter_assignments 
        WHERE student_id = ? AND is_active = 1 
        ORDER BY assigned_at DESC 
        LIMIT 1
    ");
    $counterStmt->bind_param("s", $studentIdStr);
    $counterStmt->execute();
    $counterResult = $counterStmt->get_result();
    if ($counterRow = $counterResult->fetch_assoc()) {
        $counterNumber = (int)$counterRow['counter_number'];
        // Update session with the counter number for future requests
        $_SESSION['user']['counterNumber'] = $counterNumber;
    }
    $counterStmt->close();
    
    // If still no counter number, try to assign one based on PC configuration
    if (!$counterNumber) {
        require_once __DIR__ . '/../admin_functions.php';
        require_once __DIR__ . '/../pc_counter_config.php';
        
        // Try to assign counter based on PC configuration
        $assignedCounter = assignCounterToWorker($conn, $studentId);
        if ($assignedCounter !== false && $assignedCounter !== null) {
            $counterNumber = (int)$assignedCounter;
            // Update session with the counter number
            $_SESSION['user']['counterNumber'] = $counterNumber;
        }
    }
}

if (!$counterNumber) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No counter assignment found. Please log out and log in again, or contact administrator if the problem persists.']);
    exit;
}
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Auto-cancel skipped queues that haven't been resumed after 1 hour
// Check if skipped_at column exists, if not use updated_at
try {
    // First, check if we need to add skipped_at column
    $checkColumnStmt = $conn->query("SHOW COLUMNS FROM queues LIKE 'skipped_at'");
    $hasSkippedAtColumn = $checkColumnStmt->num_rows > 0;
    $checkColumnStmt->close();
    
    if ($hasSkippedAtColumn) {
        // Use skipped_at column for precise tracking
        $autoCancelStmt = $conn->prepare("
            UPDATE queues 
            SET status = 'cancelled',
                updated_at = NOW()
            WHERE status = 'skipped'
            AND DATE(created_at) = CURDATE()
            AND skipped_at IS NOT NULL
            AND TIMESTAMPDIFF(MINUTE, skipped_at, NOW()) >= 60
        ");
    } else {
        // Fallback to updated_at (less precise but functional)
        $autoCancelStmt = $conn->prepare("
            UPDATE queues 
            SET status = 'cancelled',
                updated_at = NOW()
            WHERE status = 'skipped'
            AND DATE(created_at) = CURDATE()
            AND TIMESTAMPDIFF(MINUTE, updated_at, NOW()) >= 60
        ");
    }
    
    $autoCancelStmt->execute();
    $cancelledCount = $autoCancelStmt->affected_rows;
    $autoCancelStmt->close();
    
    // Log auto-cancelled queues
    if ($cancelledCount > 0) {
        error_log("Auto-cancelled $cancelledCount skipped queues after 1 hour");
        
        // Log the action for each cancelled queue
        if ($hasSkippedAtColumn) {
            $logStmt = $conn->prepare("
                SELECT id FROM queues 
                WHERE status = 'cancelled' 
                AND DATE(updated_at) = CURDATE()
                ORDER BY updated_at DESC 
                LIMIT ?
            ");
            $logStmt->bind_param("i", $cancelledCount);
            $logStmt->execute();
            $result = $logStmt->get_result();
            while ($row = $result->fetch_assoc()) {
                logQueueAction($conn, $row['id'], 'auto-cancelled', 'Automatically cancelled after 1 hour of being skipped');
            }
            $logStmt->close();
        }
    }
} catch (Exception $e) {
    error_log("Auto-cancel error: " . $e->getMessage());
}

try {
    switch ($action) {
        case 'get_current_queue':
            // Check if service_notes column exists in queue_services table
            $checkColumnStmt = $conn->query("SHOW COLUMNS FROM queue_services LIKE 'service_notes'");
            $hasServiceNotesColumn = $checkColumnStmt->num_rows > 0;
            $checkColumnStmt->close();
            
            // Get current queue being served at this counter
            $stmt = $conn->prepare("
                SELECT 
                    q.*,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.counter_id = ? 
                AND q.status = 'serving'
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY q.served_at DESC
                LIMIT 1
            ");
            $stmt->bind_param("i", $counterNumber);
            $stmt->execute();
            $result = $stmt->get_result();
            $currentQueue = $result->fetch_assoc();
            $stmt->close();
            
            // Get service notes for each service if column exists
            $serviceNotesMap = [];
            if ($currentQueue && $hasServiceNotesColumn) {
                $notesStmt = $conn->prepare("
                    SELECT service_name, service_notes 
                    FROM queue_services 
                    WHERE queue_id = ? AND service_notes IS NOT NULL AND service_notes != ''
                ");
                $notesStmt->bind_param("i", $currentQueue['id']);
                $notesStmt->execute();
                $notesResult = $notesStmt->get_result();
                while ($noteRow = $notesResult->fetch_assoc()) {
                    $serviceNotesMap[$noteRow['service_name']] = $noteRow['service_notes'];
                }
                $notesStmt->close();
            }
            $currentQueue['service_notes_map'] = $serviceNotesMap;
            
            // Get waiting queues filtered by counter type: counter 4 = priority only, counters 1-3 = regular only
            $queueTypeFilter = ($counterNumber == 4) ? 'priority' : 'regular';
            $waitingStmt = $conn->prepare("
                SELECT 
                    q.id,
                    q.queue_number,
                    q.queue_type,
                    q.student_name,
                    q.student_id,
                    q.year_level,
                    q.course_program,
                    q.services_count,
                    q.created_at,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                WHERE q.status = 'waiting'
                AND q.queue_type = ?
                AND DATE(q.created_at) = CURDATE()
                ORDER BY q.created_at ASC
            ");
            $waitingStmt->bind_param('s', $queueTypeFilter);
            $waitingStmt->execute();
            $waitingResult = $waitingStmt->get_result();
            $waitingQueues = $waitingResult->fetch_all(MYSQLI_ASSOC);
            $waitingStmt->close();
            
            // Get stalled queues for this counter
            $stalledStmt = $conn->prepare("
                SELECT 
                    q.*,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.counter_id = ?
                AND q.status = 'stalled'
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY q.created_at ASC
            ");
            $stalledStmt->bind_param("i", $counterNumber);
            $stalledStmt->execute();
            $stalledResult = $stalledStmt->get_result();
            $stalledQueues = $stalledResult->fetch_all(MYSQLI_ASSOC);
            $stalledStmt->close();
            
            // Get skipped queues for this counter
            $skippedStmt = $conn->prepare("
                SELECT 
                    q.*,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.counter_id = ?
                AND q.status = 'skipped'
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY q.created_at ASC
            ");
            $skippedStmt->bind_param("i", $counterNumber);
            $skippedStmt->execute();
            $skippedResult = $skippedStmt->get_result();
            $skippedQueues = $skippedResult->fetch_all(MYSQLI_ASSOC);
            $skippedStmt->close();
            
            // Get statistics for this counter
            $statsStmt = $conn->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status = 'stalled' THEN 1 ELSE 0 END) as stalled,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                    AVG(CASE 
                        WHEN status = 'completed' AND served_at IS NOT NULL AND completed_at IS NOT NULL
                        THEN TIMESTAMPDIFF(MINUTE, served_at, completed_at)
                        ELSE NULL
                    END) as avg_service_time
                FROM queues
                WHERE counter_id = ?
                AND DATE(created_at) = CURDATE()
            ");
            $statsStmt->bind_param("i", $counterNumber);
            $statsStmt->execute();
            $statsResult = $statsStmt->get_result();
            $stats = $statsResult->fetch_assoc();
            $statsStmt->close();
            
            // Format current queue data
            if ($currentQueue) {
                $createdAt = new DateTime($currentQueue['created_at'], new DateTimeZone('UTC'));
                $createdAt->setTimezone(new DateTimeZone('Asia/Manila'));
                $currentQueue['time_requested'] = $createdAt->format('g:i A');
                
                if ($currentQueue['served_at']) {
                    $servedAt = new DateTime($currentQueue['served_at']);
                    $waitTime = $servedAt->diff($createdAt);
                    $currentQueue['wait_time'] = $waitTime->h . 'h ' . $waitTime->i . 'm';
                } else {
                    $currentQueue['wait_time'] = '--';
                }
                
                $currentQueue['services'] = $currentQueue['services'] ? explode(', ', $currentQueue['services']) : [];
            }
            
            // Check global pause state
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            echo json_encode([
                'success' => true,
                'currentQueue' => $currentQueue,
                'waitingQueues' => $waitingQueues,
                'stalledQueues' => $stalledQueues,
                'skippedQueues' => $skippedQueues,
                'statistics' => [
                    'avgServiceTime' => round($stats['avg_service_time'] ?? 0) . ' min',
                    'completed' => (int)($stats['completed'] ?? 0),
                    'stalled' => (int)($stats['stalled'] ?? 0),
                    'cancelled' => (int)($stats['cancelled'] ?? 0)
                ],
                'counterNumber' => $counterNumber,
                'paused' => $isPaused
            ]);
            break;
        
        case 'get_queue_list':
            // Get only queue lists without current queue data (for auto-refresh)
            // Get waiting queues filtered by counter type: counter 4 = priority only, counters 1-3 = regular only
            $queueTypeFilter = ($counterNumber == 4) ? 'priority' : 'regular';
            $waitingStmt = $conn->prepare("
                SELECT 
                    q.id,
                    q.queue_number,
                    q.queue_type,
                    q.student_name,
                    q.student_id,
                    q.year_level,
                    q.course_program,
                    q.services_count,
                    q.created_at,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                WHERE q.status = 'waiting'
                AND q.queue_type = ?
                AND DATE(q.created_at) = CURDATE()
                ORDER BY q.created_at ASC
            ");
            $waitingStmt->bind_param('s', $queueTypeFilter);
            $waitingStmt->execute();
            $waitingResult = $waitingStmt->get_result();
            $waitingQueues = $waitingResult->fetch_all(MYSQLI_ASSOC);
            $waitingStmt->close();
            
            // Get stalled queues for this counter
            $stalledStmt = $conn->prepare("
                SELECT 
                    q.*,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.counter_id = ?
                AND q.status = 'stalled'
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY q.created_at ASC
            ");
            $stalledStmt->bind_param("i", $counterNumber);
            $stalledStmt->execute();
            $stalledResult = $stalledStmt->get_result();
            $stalledQueues = $stalledResult->fetch_all(MYSQLI_ASSOC);
            $stalledStmt->close();
            
            // Get skipped queues for this counter
            $skippedStmt = $conn->prepare("
                SELECT 
                    q.*,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services,
                    TIMESTAMPDIFF(MINUTE, q.created_at, NOW()) as wait_time_minutes
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.counter_id = ?
                AND q.status = 'skipped'
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY q.created_at ASC
            ");
            $skippedStmt->bind_param("i", $counterNumber);
            $skippedStmt->execute();
            $skippedResult = $skippedStmt->get_result();
            $skippedQueues = $skippedResult->fetch_all(MYSQLI_ASSOC);
            $skippedStmt->close();
            
            echo json_encode([
                'success' => true,
                'waitingQueues' => $waitingQueues,
                'stalledQueues' => $stalledQueues,
                'skippedQueues' => $skippedQueues
            ]);
            break;
            
        case 'next':
            // Check if queue system is globally paused
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            if ($isPaused) {
                throw new Exception('Queue system is paused. Please wait for admin to resume.');
            }
            
            // Call next queue without completing current one
            // Reset any currently serving queue for this counter back to waiting
            $resetStmt = $conn->prepare("
                UPDATE queues 
                SET status = 'waiting',
                    window_number = NULL,
                    served_at = NULL,
                    updated_at = NOW()
                WHERE status = 'serving'
                AND counter_id = ?
                AND DATE(created_at) = CURDATE()
            ");
            $resetStmt->bind_param("i", $counterNumber);
            $resetStmt->execute();
            $resetStmt->close();

            // Get next queue that matches this counter's type
            $nextQueue = getNextQueueForCounter($conn, $counterNumber);
            if ($nextQueue) {
                $nextStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        counter_id = ?,
                        window_number = ?,
                        served_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
                $nextStmt->bind_param("iisi", $counterNumber, $counterNumber, $studentId, $nextQueue['id']);
                $nextStmt->execute();
                $nextStmt->close();

                logQueueAction($conn, $nextQueue['id'], 'serving', "Queue called to counter $counterNumber");
            }

            echo json_encode(['success' => true, 'message' => 'Next queue called']);
            break;

        case 'complete':
            // Check if queue system is globally paused
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            if ($isPaused) {
                throw new Exception('Queue system is paused. Please wait for admin to resume.');
            }
            
            // Complete current queue and get next
            $queueId = $_POST['queue_id'] ?? null;
            
            if (!$queueId) {
                throw new Exception('Queue ID is required');
            }
            
            // Start transaction for data integrity
            $conn->begin_transaction();
            
            try {
                // Verify this queue belongs to this counter
                $verifyStmt = $conn->prepare("
                    SELECT id, counter_id, status FROM queues 
                    WHERE id = ? AND counter_id = ?
                ");
                $verifyStmt->bind_param("ii", $queueId, $counterNumber);
                $verifyStmt->execute();
                $verifyResult = $verifyStmt->get_result();
                
                if ($verifyResult->num_rows === 0) {
                    $verifyStmt->close();
                    throw new Exception('Queue not found or not assigned to this counter');
                }
                
                $queueData = $verifyResult->fetch_assoc();
                $verifyStmt->close();
                
                // Check if already completed
                if ($queueData['status'] === 'completed') {
                    throw new Exception('Queue already completed');
                }
                
                // Mark as completed
                $completeStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'completed',
                        completed_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
                $completeStmt->bind_param("si", $studentId, $queueId);
                $completeStmt->execute();
                $completeStmt->close();
                
                logQueueAction($conn, $queueId, 'completed', "Completed by worker at counter $counterNumber");
                
                // Get next queue that matches this counter's type
                $nextQueue = getNextQueueForCounter($conn, $counterNumber);
                if ($nextQueue) {
                    $nextStmt = $conn->prepare("
                        UPDATE queues 
                        SET status = 'serving',
                            counter_id = ?,
                            window_number = ?,
                            served_at = NOW(),
                            updated_at = NOW(),
                            worker_id = ?
                        WHERE id = ?
                    ");
                    $nextStmt->bind_param("iisi", $counterNumber, $counterNumber, $studentId, $nextQueue['id']);
                    $nextStmt->execute();
                    $nextStmt->close();
                    
                    logQueueAction($conn, $nextQueue['id'], 'serving', "Now being served at counter $counterNumber");
                }
                
                // Commit transaction
                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'Queue completed']);
                
            } catch (Exception $e) {
                // Rollback on error
                $conn->rollback();
                throw $e;
            }
            break;
            
        case 'stall':
            // Check if queue system is globally paused
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            if ($isPaused) {
                throw new Exception('Queue system is paused. Please wait for admin to resume.');
            }
            
            // Mark queue as stalled
            $queueId = $_POST['queue_id'] ?? null;
            
            if (!$queueId) {
                throw new Exception('Queue ID is required');
            }
            
            // Verify this queue belongs to this counter
            $verifyStmt = $conn->prepare("
                SELECT id, counter_id FROM queues 
                WHERE id = ? AND counter_id = ?
            ");
            $verifyStmt->bind_param("ii", $queueId, $counterNumber);
            $verifyStmt->execute();
            $verifyResult = $verifyStmt->get_result();
            
            if ($verifyResult->num_rows === 0) {
                $verifyStmt->close();
                throw new Exception('Queue not found or not assigned to this counter');
            }
            $verifyStmt->close();
            
            $stallStmt = $conn->prepare("
                UPDATE queues 
                SET status = 'stalled',
                    updated_at = NOW(),
                    worker_id = ?
                WHERE id = ?
            ");
            $stallStmt->bind_param("si", $studentId, $queueId);
            $stallStmt->execute();
            $stallStmt->close();
            
            logQueueAction($conn, $queueId, 'stalled', "Stalled by worker at counter $counterNumber");
            
            // Get next queue that matches this counter's type
            $nextQueue = getNextQueueForCounter($conn, $counterNumber);
            if ($nextQueue) {
                $nextStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        counter_id = ?,
                        window_number = ?,
                        served_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
                $nextStmt->bind_param("iisi", $counterNumber, $counterNumber, $studentId, $nextQueue['id']);
                $nextStmt->execute();
                $nextStmt->close();
                
                logQueueAction($conn, $nextQueue['id'], 'serving', "Now being served at counter $counterNumber");
            }
            
            echo json_encode(['success' => true, 'message' => 'Queue stalled']);
            break;
            
        case 'skip':
            // Check if queue system is globally paused
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            if ($isPaused) {
                throw new Exception('Queue system is paused. Please wait for admin to resume.');
            }
            
            // Skip queue
            $queueId = $_POST['queue_id'] ?? null;
            
            if (!$queueId) {
                throw new Exception('Queue ID is required');
            }
            
            // Verify this queue belongs to this counter
            $verifyStmt = $conn->prepare("
                SELECT id, counter_id FROM queues 
                WHERE id = ? AND counter_id = ?
            ");
            $verifyStmt->bind_param("ii", $queueId, $counterNumber);
            $verifyStmt->execute();
            $verifyResult = $verifyStmt->get_result();
            
            if ($verifyResult->num_rows === 0) {
                $verifyStmt->close();
                throw new Exception('Queue not found or not assigned to this counter');
            }
            $verifyStmt->close();
            
            // Check if skipped_at column exists
            $checkColumnStmt = $conn->query("SHOW COLUMNS FROM queues LIKE 'skipped_at'");
            $hasSkippedAtColumn = $checkColumnStmt->num_rows > 0;
            $checkColumnStmt->close();
            
            if ($hasSkippedAtColumn) {
                $skipStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'skipped',
                        skipped_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
            } else {
                $skipStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'skipped',
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
            }
            $skipStmt->bind_param("si", $studentId, $queueId);
            $skipStmt->execute();
            $skipStmt->close();
            
            logQueueAction($conn, $queueId, 'skipped', "Skipped by worker at counter $counterNumber");
            
            // Get next queue that matches this counter's type
            $nextQueue = getNextQueueForCounter($conn, $counterNumber);
            if ($nextQueue) {
                $nextStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        counter_id = ?,
                        window_number = ?,
                        served_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
                $nextStmt->bind_param("iisi", $counterNumber, $counterNumber, $studentId, $nextQueue['id']);
                $nextStmt->execute();
                $nextStmt->close();
                
                logQueueAction($conn, $nextQueue['id'], 'serving', "Now being served at counter $counterNumber");
            }
            
            echo json_encode(['success' => true, 'message' => 'Queue skipped']);
            break;
            
        case 'add_special_note':
            // Add special note to a specific service in a queue
            $queueId = $_POST['queue_id'] ?? null;
            $serviceCode = trim($_POST['service_code'] ?? '');
            $note = trim($_POST['note'] ?? '');
            
            if (!$queueId) {
                throw new Exception('Queue ID is required');
            }
            
            if (empty($serviceCode)) {
                throw new Exception('Service code is required');
            }
            
            if (empty($note)) {
                throw new Exception('Note cannot be empty');
            }
            
            // Check if service_notes column exists in queue_services table
            $checkColumnStmt = $conn->query("SHOW COLUMNS FROM queue_services LIKE 'service_notes'");
            $hasServiceNotesColumn = $checkColumnStmt->num_rows > 0;
            $checkColumnStmt->close();
            
            if (!$hasServiceNotesColumn) {
                // Create the column if it doesn't exist
                $alterStmt = $conn->query("ALTER TABLE queue_services ADD COLUMN service_notes TEXT NULL AFTER service_name");
                if (!$alterStmt) {
                    throw new Exception('Failed to create service_notes column: ' . $conn->error);
                }
            }
            
            // Verify this queue belongs to this counter
            $verifyStmt = $conn->prepare("
                SELECT id, counter_id FROM queues 
                WHERE id = ? AND counter_id = ?
            ");
            $verifyStmt->bind_param("ii", $queueId, $counterNumber);
            $verifyStmt->execute();
            $verifyResult = $verifyStmt->get_result();
            
            if ($verifyResult->num_rows === 0) {
                $verifyStmt->close();
                throw new Exception('Queue not found');
            }
            $verifyStmt->close();
            
            // Update service notes for this specific service
            $updateStmt = $conn->prepare("
                UPDATE queue_services 
                SET service_notes = ?
                WHERE queue_id = ? AND service_name = ?
            ");
            $updateStmt->bind_param("sis", $note, $queueId, $serviceCode);
            $updateStmt->execute();
            
            if ($updateStmt->affected_rows === 0) {
                $updateStmt->close();
                throw new Exception('Service not found in this queue');
            }
            $updateStmt->close();
            
            logQueueAction($conn, $queueId, 'note_added', "Special note added for service $serviceCode: $note");
            
            echo json_encode(['success' => true, 'message' => 'Note added successfully', 'notes' => $note]);
            break;
            
        case 'resume':
            // Check if queue system is globally paused
            $pauseStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queuePaused'");
            $isPaused = false;
            if ($pauseStmt) {
                $pauseStmt->execute();
                $pauseResult = $pauseStmt->get_result();
                if ($pauseRow = $pauseResult->fetch_assoc()) {
                    $isPaused = (bool)(int)$pauseRow['setting_value'];
                }
                $pauseStmt->close();
            }
            
            if ($isPaused) {
                throw new Exception('Queue system is paused. Please wait for admin to resume.');
            }
            
            // Resume a stalled or skipped queue
            $queueId = $_POST['queue_id'] ?? null;
            
            if (!$queueId) {
                throw new Exception('Queue ID is required');
            }
            
            // Verify this queue belongs to this counter and is stalled or skipped
            $verifyStmt = $conn->prepare("
                SELECT id, counter_id, status FROM queues 
                WHERE id = ? AND counter_id = ? AND (status = 'stalled' OR status = 'skipped')
            ");
            $verifyStmt->bind_param("ii", $queueId, $counterNumber);
            $verifyStmt->execute();
            $verifyResult = $verifyStmt->get_result();
            
            if ($verifyResult->num_rows === 0) {
                $verifyStmt->close();
                throw new Exception('Queue not found or cannot be resumed');
            }
            $verifyStmt->close();
            
            // Check if there's already a queue being served at this counter
            $currentStmt = $conn->prepare("
                SELECT id FROM queues 
                WHERE counter_id = ? AND status = 'serving' AND DATE(created_at) = CURDATE()
            ");
            $currentStmt->bind_param("i", $counterNumber);
            $currentStmt->execute();
            $currentResult = $currentStmt->get_result();
            
            // If there's a current queue being served, complete it first
            if ($currentResult->num_rows > 0) {
                $currentQueue = $currentResult->fetch_assoc();
                $currentQueueId = $currentQueue['id'];
                $currentStmt->close();
                
                // Complete the current queue
                $completeStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'completed',
                        completed_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $completeStmt->bind_param("i", $currentQueueId);
                $completeStmt->execute();
                $completeStmt->close();
                
                // Log the completion
                logQueueAction($conn, $currentQueueId, 'completed', $studentId, 'Queue completed automatically before resuming another queue');
            } else {
                $currentStmt->close();
            }
            
            // Check if skipped_at column exists
            $checkColumnStmt = $conn->query("SHOW COLUMNS FROM queues LIKE 'skipped_at'");
            $hasSkippedAtColumn = $checkColumnStmt->num_rows > 0;
            $checkColumnStmt->close();
            
            // Resume the queue by setting it back to serving and clearing skipped_at
            if ($hasSkippedAtColumn) {
                $resumeStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        served_at = NOW(),
                        updated_at = NOW(),
                        skipped_at = NULL,
                        worker_id = ?
                    WHERE id = ?
                ");
            } else {
                $resumeStmt = $conn->prepare("
                    UPDATE queues 
                    SET status = 'serving',
                        served_at = NOW(),
                        updated_at = NOW(),
                        worker_id = ?
                    WHERE id = ?
                ");
            }
            $resumeStmt->bind_param("si", $studentId, $queueId);
            $resumeStmt->execute();
            $resumeStmt->close();
            
            logQueueAction($conn, $queueId, 'resumed', "Resumed by worker at counter $counterNumber");
            
            echo json_encode(['success' => true, 'message' => 'Queue resumed']);
            break;
            
        case 'release_counter':
            // Release counter assignment when user closes browser or navigates away
            // This endpoint is called via the beforeunload event
            // Note: $studentId is already validated at the top of this file (lines 14-18)
            // where we check the session and ensure user is logged in with 'working' role
            releaseCounterAssignment($conn, $studentId);
            
            // Clear LastActivity to mark user as offline
            $studentIdInt = (int)$studentId;
            $clearActivityStmt = $conn->prepare('UPDATE Accounts SET LastActivity = NULL WHERE StudentID = ?');
            if ($clearActivityStmt) {
                $clearActivityStmt->bind_param('i', $studentIdInt);
                $clearActivityStmt->execute();
                $clearActivityStmt->close();
            }
            
            echo json_encode(['success' => true, 'message' => 'Counter released']);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }
    
} catch (Exception $e) {
    error_log("Queue API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$conn->close();
?>