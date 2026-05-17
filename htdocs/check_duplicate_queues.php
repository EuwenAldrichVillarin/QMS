<?php
/**
 * Check and Fix Duplicate Queue Numbers
 * This script identifies and optionally fixes duplicate queue numbers in the database
 */

require_once 'config.php';

header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html>
<html>
<head>
    <title>Check Duplicate Queue Numbers</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        .info { color: blue; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .button { 
            background-color: #dc3545; 
            color: white; 
            padding: 10px 20px; 
            border: none; 
            border-radius: 5px; 
            cursor: pointer; 
            font-size: 16px;
            margin: 10px 5px;
        }
        .button:hover { background-color: #c82333; }
        .button-fix {
            background-color: #28a745;
        }
        .button-fix:hover {
            background-color: #218838;
        }
    </style>
</head>
<body>";

echo "<h1>🔍 Check Duplicate Queue Numbers</h1>";

try {
    $conn = getDBConnection();
    $today = date('Y-m-d');
    
    // Check for duplicate queue numbers for today
    $duplicateQuery = "
        SELECT queue_number, COUNT(*) as count, 
               GROUP_CONCAT(id ORDER BY id) as queue_ids,
               GROUP_CONCAT(status ORDER BY id) as statuses
        FROM queues 
        WHERE DATE(created_at) = ?
        GROUP BY queue_number 
        HAVING count > 1
        ORDER BY queue_number
    ";
    
    $stmt = $conn->prepare($duplicateQuery);
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $duplicates = [];
    while ($row = $result->fetch_assoc()) {
        $duplicates[] = $row;
    }
    $stmt->close();
    
    if (empty($duplicates)) {
        echo "<div class='success'><h2>✅ No Duplicate Queue Numbers Found!</h2>";
        echo "<p>All queue numbers for today ($today) are unique.</p></div>";
    } else {
        echo "<div class='error'><h2>⚠️ Found " . count($duplicates) . " Duplicate Queue Number(s)</h2></div>";
        
        echo "<table>";
        echo "<tr><th>Queue Number</th><th>Count</th><th>Queue IDs</th><th>Statuses</th><th>Action</th></tr>";
        
        foreach ($duplicates as $dup) {
            $queueIds = explode(',', $dup['queue_ids']);
            $statuses = explode(',', $dup['statuses']);
            
            echo "<tr>";
            echo "<td><strong>" . htmlspecialchars($dup['queue_number']) . "</strong></td>";
            echo "<td>" . $dup['count'] . "</td>";
            echo "<td>" . htmlspecialchars($dup['queue_ids']) . "</td>";
            echo "<td>" . htmlspecialchars($dup['statuses']) . "</td>";
            echo "<td>";
            
            // Find which one to keep (prefer active statuses)
            $keepId = null;
            $priority = ['serving', 'waiting', 'stalled', 'skipped', 'completed', 'cancelled'];
            
            foreach ($priority as $status) {
                $index = array_search($status, $statuses);
                if ($index !== false) {
                    $keepId = $queueIds[$index];
                    break;
                }
            }
            
            if (!$keepId) {
                $keepId = $queueIds[0]; // Keep the first one if no priority match
            }
            
            echo "<form method='POST' style='display: inline;'>";
            echo "<input type='hidden' name='fix' value='1'>";
            echo "<input type='hidden' name='queue_number' value='" . htmlspecialchars($dup['queue_number']) . "'>";
            echo "<input type='hidden' name='keep_id' value='$keepId'>";
            echo "<input type='hidden' name='queue_ids' value='" . htmlspecialchars($dup['queue_ids']) . "'>";
            echo "<button type='submit' class='button button-fix' onclick='return confirm(\"This will delete duplicate queue records. Continue?\");'>Fix Duplicates</button>";
            echo "</form>";
            echo "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
        
        // Show details for each duplicate
        echo "<h3>Duplicate Details:</h3>";
        foreach ($duplicates as $dup) {
            $queueIds = explode(',', $dup['queue_ids']);
            echo "<h4>Queue Number: " . htmlspecialchars($dup['queue_number']) . "</h4>";
            
            $detailQuery = "
                SELECT id, queue_number, status, student_name, student_id, created_at
                FROM queues 
                WHERE queue_number = ? AND DATE(created_at) = ?
                ORDER BY id
            ";
            $detailStmt = $conn->prepare($detailQuery);
            $detailStmt->bind_param("ss", $dup['queue_number'], $today);
            $detailStmt->execute();
            $detailResult = $detailStmt->get_result();
            
            echo "<table>";
            echo "<tr><th>ID</th><th>Status</th><th>Student Name</th><th>Student ID</th><th>Created At</th></tr>";
            while ($detailRow = $detailResult->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . $detailRow['id'] . "</td>";
                echo "<td>" . htmlspecialchars($detailRow['status']) . "</td>";
                echo "<td>" . htmlspecialchars($detailRow['student_name']) . "</td>";
                echo "<td>" . htmlspecialchars($detailRow['student_id']) . "</td>";
                echo "<td>" . htmlspecialchars($detailRow['created_at']) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
            $detailStmt->close();
        }
    }
    
    // Handle fix request
    if (isset($_POST['fix']) && $_POST['fix'] == '1') {
        $queueNumber = $_POST['queue_number'] ?? '';
        $keepId = (int)($_POST['keep_id'] ?? 0);
        $queueIds = explode(',', $_POST['queue_ids'] ?? '');
        
        if ($queueNumber && $keepId && !empty($queueIds)) {
            echo "<h2>🔧 Fixing Duplicates...</h2>";
            
            $conn->begin_transaction();
            try {
                $deleted = 0;
                foreach ($queueIds as $queueId) {
                    $queueId = (int)trim($queueId);
                    if ($queueId != $keepId && $queueId > 0) {
                        // Delete related records first
                        $conn->query("DELETE FROM queue_services WHERE queue_id = $queueId");
                        $conn->query("DELETE FROM queue_logs WHERE queue_id = $queueId");
                        $conn->query("DELETE FROM queue_locks WHERE queue_id = $queueId");
                        
                        // Delete the queue record
                        if ($conn->query("DELETE FROM queues WHERE id = $queueId")) {
                            $deleted++;
                        }
                    }
                }
                
                $conn->commit();
                echo "<div class='success'><p>✅ Successfully fixed duplicates for queue number: <strong>$queueNumber</strong></p>";
                echo "<p>Kept queue ID: $keepId, Deleted: $deleted duplicate(s)</p></div>";
                echo "<p><a href='?' style='color: blue;'>Refresh to check again</a></p>";
                
            } catch (Exception $e) {
                $conn->rollback();
                echo "<div class='error'><p>❌ Error fixing duplicates: " . htmlspecialchars($e->getMessage()) . "</p></div>";
            }
        }
    }
    
    echo "<hr>";
    echo "<p><a href='clear_queue_tables.php' style='color: blue;'>→ Or use Queue System Reset to clear all data</a></p>";
    echo "<p><a href='Frontend/Student/index.php' style='color: blue;'>← Back to Student Portal</a></p>";
    
    $conn->close();
    
} catch (Exception $e) {
    echo "<div class='error'><p>❌ Error: " . htmlspecialchars($e->getMessage()) . "</p></div>";
}

echo "</body></html>";
?>

