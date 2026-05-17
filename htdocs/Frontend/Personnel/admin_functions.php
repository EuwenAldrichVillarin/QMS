<?php
// Admin Queue Functions

// Get total queues for today
function getTodayTotalQueues($conn, $counterNumber = null) {
    try {
        $today = date('Y-m-d');
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE window_number = ?
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("is", $counterNumber, $today);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE DATE(created_at) = ?
            ");
            $stmt->bind_param("s", $today);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting total queues: " . $e->getMessage());
        return 0;
    }
}

// Get waiting queues (status = 'waiting')
function getWaitingQueues($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'waiting'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'waiting'
                AND DATE(created_at) = CURDATE()
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting waiting queues: " . $e->getMessage());
        return 0;
    }
}

// Get currently serving queue (status = 'serving') - UPDATED to include ID
function getCurrentlyServing($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            // Filter by specific counter
            $stmt = $conn->prepare("
                SELECT id, queue_number, student_name, queue_type, window_number 
                FROM queues 
                WHERE status = 'serving'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
                ORDER BY updated_at DESC
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            // Get all (for backward compatibility)
            $stmt = $conn->prepare("
                SELECT id, queue_number, student_name, queue_type, window_number 
                FROM queues 
                WHERE status = 'serving'
                AND DATE(created_at) = CURDATE()
                ORDER BY updated_at DESC
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting currently serving: " . $e->getMessage());
        return [];
    }
}

// Get pending queues count (status = 'waiting')
function getPendingQueuesCount($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'waiting'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'waiting'
                AND DATE(created_at) = CURDATE()
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting pending queues: " . $e->getMessage());
        return 0;
    }
}

// Get completed queues count (status = 'completed')
function getCompletedQueuesCount($conn, $counterNumber = null) {
    try {
        $today = date('Y-m-d');
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'completed'
                AND window_number = ?
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("is", $counterNumber, $today);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'completed'
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("s", $today);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting completed queues: " . $e->getMessage());
        return 0;
    }
}

// Get priority queues count
function getPriorityQueuesCount($conn, $counterNumber = null) {
    try {
        $today = date('Y-m-d');
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE queue_type = 'priority'
                AND window_number = ?
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("is", $counterNumber, $today);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE queue_type = 'priority'
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("s", $today);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting priority queues: " . $e->getMessage());
        return 0;
    }
}

// Get regular queues count
function getRegularQueuesCount($conn, $counterNumber = null) {
    try {
        $today = date('Y-m-d');
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE queue_type = 'regular'
                AND window_number = ?
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("is", $counterNumber, $today);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE queue_type = 'regular'
                AND DATE(created_at) = ?
            ");
            $stmt->bind_param("s", $today);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting regular queues: " . $e->getMessage());
        return 0;
    }
}

// Get all waiting queues with details
function getWaitingQueuesList($conn, $limit = 10, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            // Filter by counter capability: window_number is NULL (unassigned) and queue type matches counter
            // Counter 4: only priority queues
            // Counters 1-3: only regular queues
            if ($counterNumber == 4) {
                $stmt = $conn->prepare("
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
                        q.status,
                        GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
                    FROM queues q
                    LEFT JOIN queue_services qs ON q.id = qs.queue_id
                    WHERE q.status = 'waiting'
                    AND q.window_number IS NULL
                    AND q.queue_type = 'priority'
                    AND DATE(q.created_at) = CURDATE()
                    GROUP BY q.id
                    ORDER BY q.created_at ASC
                    LIMIT ?
                ");
                $stmt->bind_param("i", $limit);
            } else {
                $stmt = $conn->prepare("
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
                        q.status,
                        GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
                    FROM queues q
                    LEFT JOIN queue_services qs ON q.id = qs.queue_id
                    WHERE q.status = 'waiting'
                    AND q.window_number IS NULL
                    AND q.queue_type = 'regular'
                    AND DATE(q.created_at) = CURDATE()
                    GROUP BY q.id
                    ORDER BY q.created_at ASC
                    LIMIT ?
                ");
                $stmt->bind_param("i", $limit);
            }
        } else {
            // Get all (for backward compatibility)
            $stmt = $conn->prepare("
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
                    q.status,
                    GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
                FROM queues q
                LEFT JOIN queue_services qs ON q.id = qs.queue_id
                WHERE q.status = 'waiting'
                AND q.window_number IS NULL
                AND DATE(q.created_at) = CURDATE()
                GROUP BY q.id
                ORDER BY 
                    CASE WHEN q.queue_type = 'priority' THEN 0 ELSE 1 END,
                    q.created_at ASC
                LIMIT ?
            ");
            $stmt->bind_param("i", $limit);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting waiting queues list: " . $e->getMessage());
        return [];
    }
}

// Get queue details by ID
function getQueueDetails($conn, $queueId) {
    try {
        $stmt = $conn->prepare("
            SELECT 
                q.*,
                GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
            FROM queues q
            LEFT JOIN queue_services qs ON q.id = qs.queue_id
            WHERE q.id = ?
            GROUP BY q.id
        ");
        $stmt->bind_param("i", $queueId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    } catch (Exception $e) {
        error_log("Error getting queue details: " . $e->getMessage());
        return null;
    }
}

// Get average waiting time (in minutes)
function getAverageWaitingTime($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT 
                    AVG(TIMESTAMPDIFF(MINUTE, created_at, served_at)) as avg_wait
                FROM queues
                WHERE status = 'completed'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
                AND served_at IS NOT NULL
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            $stmt = $conn->prepare("
                SELECT 
                    AVG(TIMESTAMPDIFF(MINUTE, created_at, served_at)) as avg_wait
                FROM queues
                WHERE status = 'completed'
                AND DATE(created_at) = CURDATE()
                AND served_at IS NOT NULL
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return round($row['avg_wait'] ?? 0, 1);
    } catch (Exception $e) {
        error_log("Error getting average waiting time: " . $e->getMessage());
        return 0;
    }
}

// Get stalled queues count
function getStalledQueuesCount($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'stalled'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'stalled'
                AND DATE(created_at) = CURDATE()
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting stalled queues: " . $e->getMessage());
        return 0;
    }
}

// Get cancelled queues count
function getCancelledQueuesCount($conn, $counterNumber = null) {
    try {
        if ($counterNumber !== null) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'cancelled'
                AND window_number = ?
                AND DATE(created_at) = CURDATE()
            ");
            $stmt->bind_param("i", $counterNumber);
        } else {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as total 
                FROM queues 
                WHERE status = 'cancelled'
                AND DATE(created_at) = CURDATE()
            ");
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['total'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting cancelled queues: " . $e->getMessage());
        return 0;
    }
}

// Get queue statistics for dashboard
function getQueueStatistics($conn, $counterNumber = null) {
    return [
        'total_today' => getTodayTotalQueues($conn, $counterNumber),
        'waiting' => getWaitingQueues($conn, $counterNumber),
        'serving' => count(getCurrentlyServing($conn, $counterNumber)),
        'pending' => getPendingQueuesCount($conn, $counterNumber),
        'completed' => getCompletedQueuesCount($conn, $counterNumber),
        'priority' => getPriorityQueuesCount($conn, $counterNumber),
        'regular' => getRegularQueuesCount($conn, $counterNumber),
        'avg_wait_time' => getAverageWaitingTime($conn, $counterNumber),
        'stalled' => getStalledQueuesCount($conn, $counterNumber),
        'cancelled' => getCancelledQueuesCount($conn, $counterNumber)
    ];
}

// Update queue status - REMOVED (no longer needed, handled in queue_actions.php directly)

// Get next queue to serve (priority first, then regular by time)
function getNextQueueToServe($conn, $counterNumber = null) {
    try {
        // Queues have window_number = NULL when waiting to be called
        // Counter 4 serves ONLY priority queues
        // Counters 1-3 serve ONLY regular queues
        $whereConditions = "status = 'waiting' AND DATE(created_at) = CURDATE() AND window_number IS NULL";
        
        if ($counterNumber !== null) {
            if ($counterNumber == 4) {
                // Counter 4 can ONLY serve priority queues
                $whereConditions .= " AND queue_type = 'priority'";
            } else {
                // Counters 1-3 can ONLY serve regular queues
                $whereConditions .= " AND queue_type = 'regular'";
            }
        }
        
        $stmt = $conn->prepare("
            SELECT 
                id,
                queue_number,
                queue_type,
                student_name,
                services_count
            FROM queues
            WHERE {$whereConditions}
            ORDER BY created_at ASC
            LIMIT 1
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    } catch (Exception $e) {
        error_log("Error getting next queue: " . $e->getMessage());
        return null;
    }
}

// Assign a counter to a worker based on PC configuration
// This function uses PC-based counter assignment
// Returns counter number (1-4) on success, false if PC not configured or counter occupied
function assignCounterToWorker($conn, $studentId) {
    try {
        // Load PC counter configuration
        require_once __DIR__ . '/pc_counter_config.php';
        
        // Convert to string since student_id is VARCHAR(50) in the database
        $studentIdStr = (string)$studentId;
        
        // First, check if this worker already has an active counter assignment
        $checkStmt = $conn->prepare("
            SELECT counter_number 
            FROM counter_assignments 
            WHERE student_id = ? AND is_active = 1 
            LIMIT 1
        ");
        $checkStmt->bind_param("s", $studentIdStr);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult && $checkResult->num_rows > 0) {
            // Worker already has an active counter assignment
            $row = $checkResult->fetch_assoc();
            $checkStmt->close();
            return (int)$row['counter_number'];
        }
        $checkStmt->close();
        
        // Get the counter number assigned to this PC
        $pcCounter = getPCCounter();
        
        if ($pcCounter === null) {
            // PC not configured in pc_counter_config.php
            error_log("PC not configured: " . getPCIdentifier() . ". Please configure this PC in pc_counter_config.php");
            return false;
        }
        
        // Check if the PC's designated counter is already occupied
        // Also check if the occupying user is still active (LastActivity within last 30 minutes)
        $occupiedStmt = $conn->prepare("
            SELECT ca.id, ca.student_id, a.LastActivity
            FROM counter_assignments ca
            LEFT JOIN Accounts a ON a.StudentID = CAST(ca.student_id AS UNSIGNED)
            WHERE ca.counter_number = ? AND ca.is_active = 1 
            LIMIT 1
        ");
        $occupiedStmt->bind_param("i", $pcCounter);
        $occupiedStmt->execute();
        $occupiedResult = $occupiedStmt->get_result();
        
        if ($occupiedResult && $occupiedResult->num_rows > 0) {
            $occupiedRow = $occupiedResult->fetch_assoc();
            $occupiedStudentId = $occupiedRow['student_id'];
            $lastActivity = $occupiedRow['LastActivity'];
            
            // Check if the occupying user is still active (logged in within last 30 minutes)
            $isStale = false;
            if ($lastActivity) {
                $lastActivityTime = strtotime($lastActivity);
                $currentTime = time();
                $minutesSinceActivity = ($currentTime - $lastActivityTime) / 60;
                
                // If user hasn't been active for more than 30 minutes, consider it stale
                if ($minutesSinceActivity > 30) {
                    $isStale = true;
                }
            } else {
                // If LastActivity is NULL, consider it stale (user logged out)
                $isStale = true;
            }
            
            // If the counter is occupied by the same user, return the counter number
            if ($occupiedStudentId === $studentIdStr) {
                $occupiedStmt->close();
                return (int)$pcCounter;
            }
            
            // If stale, release it and continue with assignment
            if ($isStale) {
                error_log("Counter $pcCounter has stale assignment for student $occupiedStudentId, releasing it");
                $releaseStmt = $conn->prepare("
                    UPDATE counter_assignments 
                    SET is_active = 0, released_at = NOW()
                    WHERE counter_number = ? AND is_active = 1
                ");
                $releaseStmt->bind_param("i", $pcCounter);
                $releaseStmt->execute();
                $releaseStmt->close();
            } else {
                // Counter is actively occupied by another user
                $occupiedStmt->close();
                error_log("Counter $pcCounter is actively occupied by student $occupiedStudentId");
                return false;
            }
        }
        $occupiedStmt->close();
        
        // Assign this PC's counter to the worker
        $assignStmt = $conn->prepare("
            INSERT INTO counter_assignments (student_id, counter_number, assigned_at, is_active)
            VALUES (?, ?, NOW(), 1)
        ");
        $assignStmt->bind_param("si", $studentIdStr, $pcCounter);
        
        if ($assignStmt->execute()) {
            $assignStmt->close();
            
            // Update LastActivity in Accounts table when counter is assigned
            $currentDateTime = date('Y-m-d H:i:s');
            $studentIdInt = (int)$studentId;
            $updateActivityStmt = $conn->prepare('UPDATE Accounts SET LastActivity = ? WHERE StudentID = ?');
            if ($updateActivityStmt) {
                $updateActivityStmt->bind_param('si', $currentDateTime, $studentIdInt);
                $updateActivityStmt->execute();
                $updateActivityStmt->close();
            }
            
            return $pcCounter;
        } else {
            $assignStmt->close();
            error_log("Failed to assign counter $pcCounter to student $studentIdStr");
            return false;
        }
        
    } catch (Exception $e) {
        error_log("Error assigning counter to worker: " . $e->getMessage());
        return false;
    }
}

// Release counter assignment when worker logs out
function releaseCounterAssignment($conn, $studentId) {
    try {
        // Always bind as string since student_id is VARCHAR(50) in the database
        $studentIdStr = (string)$studentId;
        
        // Release any active counter assignments for this student
        $releaseStmt = $conn->prepare("
            UPDATE counter_assignments 
            SET is_active = 0, released_at = NOW()
            WHERE student_id = ? AND is_active = 1
        ");
        
        if (!$releaseStmt) {
            error_log("Failed to prepare release statement: " . $conn->error);
            return false;
        }
        
        $releaseStmt->bind_param("s", $studentIdStr);
        
        if (!$releaseStmt->execute()) {
            error_log("Failed to execute release: " . $releaseStmt->error);
            $releaseStmt->close();
            return false;
        }
        
        $releaseStmt->close();
        
        // Update LastActivity in Accounts table when counter is released
        $currentDateTime = date('Y-m-d H:i:s');
        $studentIdInt = (int)$studentId;
        $updateActivityStmt = $conn->prepare('UPDATE Accounts SET LastActivity = ? WHERE StudentID = ?');
        if ($updateActivityStmt) {
            $updateActivityStmt->bind_param('si', $currentDateTime, $studentIdInt);
            $updateActivityStmt->execute();
            $updateActivityStmt->close();
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log("Error releasing counter assignment: " . $e->getMessage());
        return false;
    }
}

// Get next queue for a specific counter based on counter type
// Counters 1-3 handle regular queues, Counter 4 handles priority queues
function getNextQueueForCounter($conn, $counterNumber) {
    try {
        // Determine counter type: counters 1-3 are regular, counter 4 is priority
        $counterType = ($counterNumber == 4) ? 'priority' : 'regular';
        
        // Get the next waiting queue that matches this counter's type
        // Priority queues go first, then regular queues by creation time
        $stmt = $conn->prepare("
            SELECT 
                id,
                queue_number,
                queue_type,
                student_name,
                student_id,
                services_count
            FROM queues
            WHERE status = 'waiting'
            AND queue_type = ?
            AND DATE(created_at) = CURDATE()
            ORDER BY created_at ASC
            LIMIT 1
        ");
        
        $stmt->bind_param("s", $counterType);
        $stmt->execute();
        $result = $stmt->get_result();
        $queue = $result->fetch_assoc();
        $stmt->close();
        
        return $queue ? $queue : null;
    } catch (Exception $e) {
        error_log("Error getting next queue for counter: " . $e->getMessage());
        return null;
    }
}
?>