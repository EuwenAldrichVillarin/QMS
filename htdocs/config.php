<?php
// Start an output buffer to prevent accidental output from breaking JSON responses
if (function_exists('ob_get_level') && ob_get_level() === 0) { ob_start(); }
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
if (function_exists('mysqli_report')) { mysqli_report(MYSQLI_REPORT_OFF); }

// Set PHP timezone (Philippines timezone - UTC+8)
// Change this to your actual timezone if different
date_default_timezone_set('Asia/Manila');
// Database Configuration File
// Create this file in your project root directory

// Database credentials
define('DB_HOST', 'sql204.byethost5.com');
define('DB_USER', 'b5_40277518');
define('DB_PASS', 'euwen123');
define('DB_NAME', 'b5_40277518_QMS');

// Create database connection
function getDBConnection() {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        // Check connection
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        
        // Set charset to utf8mb4
        $conn->set_charset("utf8mb4");
        
        // Try to set timezone to Manila, but continue even if it fails
        try {
            $conn->query("SET time_zone = '+08:00'");
        } catch (Exception $e) {
            error_log("Warning: Could not set timezone: " . $e->getMessage());
            // Continue without timezone setting
        }
        
        return $conn;
    } catch (Exception $e) {
        error_log("Database connection error: " . $e->getMessage());
        die("Database connection failed. Please try again later.");
    }
}



// Function to generate next queue number
function generateQueueNumber($conn, $queueType) {
    // Use FOR UPDATE lock to prevent race conditions
    $maxRetries = 5;
    $retryDelay = 100000; // 100ms in microseconds
    
        for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
        try {
            // Set transaction isolation level to SERIALIZABLE to prevent phantom reads
            // This ensures no other transaction can insert rows that would affect our query
            $conn->query("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
            
            // Start transaction with retry logic
            $conn->begin_transaction();
            
            // Get queue limit from settings (default 100)
            $queueLimit = 100;
            $limitStmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'queueLimit'");
            if ($limitStmt) {
                $limitStmt->execute();
                $limitResult = $limitStmt->get_result();
                if ($limitRow = $limitResult->fetch_assoc()) {
                    $queueLimit = (int)$limitRow['setting_value'];
                }
                $limitStmt->close();
            }
            
            $prefix = ($queueType === 'priority') ? 'P' : 'R';
            $today = date('Y-m-d');
            
            // Get ALL queue numbers for today of this type with FOR UPDATE lock
            // IMPORTANT: Due to UNIQUE constraint on queue_number, we cannot reuse ANY queue number
            // even if it's completed or cancelled. We must check ALL statuses, not just active ones.
            // This prevents conflicts when the queue limit is increased after queues have been created.
            $existingQuery = $conn->prepare("
                SELECT queue_number 
                FROM queues 
                WHERE queue_type = ? 
                AND DATE(created_at) = ?
                AND queue_number LIKE ?
                FOR UPDATE
            ");
            $queuePattern = $prefix . '-%';
            $existingQuery->bind_param("sss", $queueType, $today, $queuePattern);
            $existingQuery->execute();
            $existingResult = $existingQuery->get_result();
            
            // Extract all used numbers
            $usedNumbers = [];
            while ($row = $existingResult->fetch_assoc()) {
                // Extract numeric part from queue_number (e.g., "R-013" -> 13)
                if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', $row['queue_number'], $matches)) {
                    $usedNumbers[] = (int)$matches[1];
                }
            }
            $existingQuery->close();
            
            // Find the next available number
            $nextNumber = null;
            
            // Start from 1 and find the first available number
            for ($num = 1; $num <= $queueLimit; $num++) {
                if (!in_array($num, $usedNumbers)) {
                    $nextNumber = $num;
                    break;
                }
            }
            
            // If still no number found (all slots full), throw an exception
            if ($nextNumber === null) {
                $conn->rollback();
                throw new Exception("Queue is full. All $queueLimit queue numbers are currently active (waiting or being served). Please wait for some queue entries to be completed before creating new ones.");
            }
            
            $queueNumber = $prefix . '-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
            
            // Verify the queue number doesn't already exist for today (check ALL statuses, not just active)
            // This is critical because the UNIQUE constraint on queue_number prevents ANY duplicate
            // Even if a queue is completed/cancelled, we can't reuse its number due to UNIQUE constraint
            // So we must check if ANY queue with this number exists for today, regardless of status
            $checkStmt = $conn->prepare("
                SELECT id, status
                FROM queues 
                WHERE queue_number = ? 
                AND DATE(created_at) = ?
                FOR UPDATE
            ");
            $checkStmt->bind_param("ss", $queueNumber, $today);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            if ($checkResult->num_rows > 0) {
                $existingQueue = $checkResult->fetch_assoc();
                $checkStmt->close();
                $conn->rollback();
                
                // This number already exists (even if completed/cancelled), so we need to find the next one
                // Add it to used numbers and retry the whole process
                throw new Exception("Duplicate queue number detected during generation. Retrying...");
            }
            $checkStmt->close();
            
            // Update queue_counters table for tracking (optional, but kept for compatibility)
            $tableCheck = $conn->query("SHOW TABLES LIKE 'queue_counters'");
            if ($tableCheck->num_rows > 0) {
                $updateStmt = $conn->prepare("
                    INSERT INTO queue_counters (queue_type, current_number, last_reset_date) 
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        current_number = VALUES(current_number),
                        last_reset_date = VALUES(last_reset_date)
                ");
                $updateStmt->bind_param("sis", $queueType, $nextNumber, $today);
                $updateStmt->execute();
                $updateStmt->close();
            }
            
            // Commit transaction
            $conn->commit();
            
            return $queueNumber;
            
        } catch (Exception $e) {
            // Rollback on error
            if ($conn->inTransaction) {
                $conn->rollback();
            }
            
            // If it's a deadlock, lock timeout, or duplicate error, retry after a brief delay
            if ($attempt < $maxRetries - 1 && 
                (strpos($e->getMessage(), 'Deadlock') !== false || 
                 strpos($e->getMessage(), 'Lock wait timeout') !== false ||
                 strpos($e->getMessage(), 'Duplicate') !== false ||
                 strpos($e->getMessage(), 'Retrying') !== false)) {
                usleep($retryDelay * ($attempt + 1)); // Exponential backoff
                continue; // Retry
            }
            
            // Otherwise, throw the error
            error_log("Error generating queue number (attempt " . ($attempt + 1) . "): " . $e->getMessage());
            throw $e;
        }
    }
    
    // If we've exhausted all retries
    throw new Exception("Unable to generate queue number after $maxRetries attempts. Please try again.");
}


// Function to insert queue record
function insertQueueRecord($conn, $queueData) {
    try {
        $stmt = $conn->prepare("
            INSERT INTO queues (
                queue_number, queue_type, student_name, student_id, 
                year_level, course_program, services_count, has_qr, qr_code_url
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $qrCodeUrl = $queueData['qr_code_url'] ?? null;
        
        $stmt->bind_param(
            "ssssssiis",
            $queueData['queue_number'],
            $queueData['queue_type'],
            $queueData['student_name'],
            $queueData['student_id'],
            $queueData['year_level'],
            $queueData['course_program'],
            $queueData['services_count'],
            $queueData['has_qr'],
            $qrCodeUrl
        );
        
        if (!$stmt->execute()) {
            $errorCode = $stmt->errno;
            $errorMsg = $stmt->error;
            
            // Check if it's a duplicate key error (1062 is MySQL duplicate entry error code)
            if ($errorCode == 1062 || strpos($errorMsg, 'Duplicate entry') !== false || strpos($errorMsg, 'queue_number') !== false) {
                throw new Exception("Duplicate queue number detected. Please try again.");
            }
            
            throw new Exception("Execute failed: " . $errorMsg);
        }
        
        $insertId = $conn->insert_id;
        $stmt->close();
        
        return $insertId;
        
    } catch (Exception $e) {
        error_log("Error inserting queue record: " . $e->getMessage());
        throw $e;
    }
}

// Function to insert queue services
function insertQueueServices($conn, $queueId, $services) {
    try {
        // Check if queue_services table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'queue_services'");
        if ($tableCheck->num_rows === 0) {
            throw new Exception("Database table 'queue_services' does not exist. Please create the table first.");
        }
        
        $stmt = $conn->prepare("INSERT INTO queue_services (queue_id, service_name) VALUES (?, ?)");
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        foreach ($services as $service) {
            $stmt->bind_param("is", $queueId, $service);
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert service '$service': " . $stmt->error);
            }
        }
        
        $stmt->close();
        return true;
    } catch (Exception $e) {
        error_log("Error inserting queue services: " . $e->getMessage());
        throw $e;
    }
}

// Function to log queue action
function logQueueAction($conn, $queueId, $action, $description = '') {
    try {
        $stmt = $conn->prepare("INSERT INTO queue_logs (queue_id, action, description) VALUES (?, ?, ?)");
        
        if (!$stmt) {
            error_log("Prepare failed for queue log: " . $conn->error);
            return false;
        }
        
        $stmt->bind_param("iss", $queueId, $action, $description);
        $result = $stmt->execute();
        $stmt->close();
        
        return $result;
    } catch (Exception $e) {
        error_log("Error logging queue action: " . $e->getMessage());
        return false;
    }
}

// Function to reset daily counters (optional - call this daily via cron job or automatically)
function resetDailyCounters($conn) {
    try {
        $today = date('Y-m-d');
        
        $stmt = $conn->prepare("
            UPDATE queue_counters 
            SET current_number = 0, last_reset_date = ? 
            WHERE last_reset_date < ?
        ");
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("ss", $today, $today);
        $result = $stmt->execute();
        $stmt->close();
        
        return $result;
    } catch (Exception $e) {
        error_log("Error resetting counters: " . $e->getMessage());
        return false;
    }
}

// Function to get current queue statistics
function getQueueStats($conn, $queueType = null) {
    try {
        if ($queueType) {
            $stmt = $conn->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) as waiting,
                    SUM(CASE WHEN status = 'serving' THEN 1 ELSE 0 END) as serving,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
                FROM queues 
                WHERE queue_type = ? AND DATE(created_at) = CURDATE()
            ");
            $stmt->bind_param("s", $queueType);
        } else {
            $stmt = $conn->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) as waiting,
                    SUM(CASE WHEN status = 'serving' THEN 1 ELSE 0 END) as serving,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
                FROM queues 
                WHERE DATE(created_at) = CURDATE()
            ");
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        $stats = $result->fetch_assoc();
        $stmt->close();
        
        return $stats;
    } catch (Exception $e) {
        error_log("Error getting queue stats: " . $e->getMessage());
        return null;
    }
}

/**
 * Hash password using bcrypt (secure method)
 * Falls back to MD5 if bcrypt is not available (legacy support)
 * 
 * @param string $password Plain text password
 * @return string Hashed password
 */
function hashPassword($password) {
    // Use bcrypt if available (PHP 5.5+)
    if (function_exists('password_hash')) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    // Fallback to MD5 for older PHP versions (legacy)
    return md5($password);
}

/**
 * Verify password against stored hash
 * Supports both bcrypt and MD5 (legacy) hashes
 * 
 * @param string $password Plain text password
 * @param string $hash Stored password hash
 * @return bool True if password matches
 */
function verifyPassword($password, $hash) {
    // Check if hash is bcrypt (starts with $2y$ or $2a$)
    if (preg_match('/^\$2[ay]\$\d{2}\$/', $hash)) {
        // Use password_verify for bcrypt
        if (function_exists('password_verify')) {
            return password_verify($password, $hash);
        }
    }
    // Check if hash is MD5 (32 hex characters)
    elseif (preg_match('/^[a-f0-9]{32}$/i', $hash)) {
        return hash_equals(strtolower($hash), strtolower(md5($password)));
    }
    // Plain text fallback (for legacy accounts - should be migrated)
    return hash_equals($hash, $password);
}

/**
 * Check if password needs rehashing (upgrade from MD5 to bcrypt)
 * 
 * @param string $hash Current password hash
 * @return bool True if password should be rehashed
 */
function passwordNeedsRehash($hash) {
    // If it's not bcrypt, it needs rehashing
    return !preg_match('/^\$2[ay]\$\d{2}\$/', $hash);
}
?>