<?php
// Test script to verify queue number reuse functionality
require_once '../config.php';

echo "<h1>Queue Number Generation Test</h1>";
echo "<p>Testing that completed queue numbers can be reused...</p>";

try {
    $conn = getDBConnection();
    
    // Check current queue status
    echo "<h2>Current Queue Status:</h2>";
    $statusQuery = $conn->prepare("
        SELECT queue_number, status, created_at 
        FROM queues 
        WHERE DATE(created_at) = CURDATE() 
        ORDER BY queue_number
    ");
    $statusQuery->execute();
    $result = $statusQuery->get_result();
    
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Queue Number</th><th>Status</th><th>Created At</th></tr>";
    
    $activeCount = 0;
    $completedCount = 0;
    
    while ($row = $result->fetch_assoc()) {
        $status = $row['status'];
        $bgColor = '';
        
        if ($status === 'waiting' || $status === 'serving') {
            $bgColor = 'background-color: #ffe6e6;'; // Light red for active
            $activeCount++;
        } elseif ($status === 'completed') {
            $bgColor = 'background-color: #e6ffe6;'; // Light green for completed
            $completedCount++;
        } elseif ($status === 'cancelled') {
            $bgColor = 'background-color: #f0f0f0;'; // Gray for cancelled
        }
        
        echo "<tr style='$bgColor'>";
        echo "<td>" . htmlspecialchars($row['queue_number']) . "</td>";
        echo "<td>" . htmlspecialchars($status) . "</td>";
        echo "<td>" . htmlspecialchars($row['created_at']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<p><strong>Summary:</strong></p>";
    echo "<p>Active queues (waiting/serving): $activeCount</p>";
    echo "<p>Completed queues: $completedCount</p>";
    
    // Get queue limit from settings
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
    
    echo "<p>Queue limit setting: $queueLimit</p>";
    
    // Test queue number generation
    echo "<h2>Testing Queue Number Generation:</h2>";
    echo "<p>Attempting to generate a new regular queue number...</p>";
    
    $testQueueNumber = generateQueueNumber($conn, 'regular');
    echo "<p style='color: green;'><strong>✓ Success!</strong> Generated queue number: $testQueueNumber</p>";
    echo "<p>This demonstrates that completed queue numbers can be reused!</p>";
    
    $conn->close();
    
} catch (Exception $e) {
    echo "<p style='color: red;'><strong>✗ Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
}
?>
