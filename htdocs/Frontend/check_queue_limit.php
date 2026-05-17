<?php
/**
 * check_queue_limit.php
 * 
 * Functions to check and enforce queue capacity limits
 * Include this in your queue creation files
 * 
 * IMPORTANT: config.php MUST be required BEFORE including this file
 * This file contains ONLY function definitions - NO require/include statements
 * DO NOT add any require_once or include statements to this file
 */

/**
 * Check if queue system has reached capacity
 * 
 * @param mysqli $conn Database connection
 * @return array ['canQueue' => bool, 'current' => int, 'max' => int, 'message' => string]
 */
function checkQueueCapacity($conn) {
    try {
        // Count active queues (waiting + serving)
        $stmt = $conn->prepare("
            SELECT COUNT(*) as active_count
            FROM queues
            WHERE status IN ('waiting', 'serving')
            AND DATE(created_at) = CURDATE()
        ");
        
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $activeCount = (int)$row['active_count'];
        $stmt->close();
        
        // No capacity limit - always allow queueing
        $canQueue = true;
        
        return [
            'canQueue' => $canQueue,
            'current' => $activeCount,
            'max' => null,
            'remaining' => null,
            'message' => "Queue available ({$activeCount} active)"
        ];
        
    } catch (Exception $e) {
        error_log("Error checking queue capacity: " . $e->getMessage());
        
        // If error, allow queueing (fail-open)
        return [
            'canQueue' => true,
            'current' => 0,
            'max' => null,
            'remaining' => null,
            'message' => 'Queue capacity check unavailable'
        ];
    }
}


/**
 * Get queue statistics including capacity info
 * 
 * @param mysqli $conn Database connection
 * @return array Statistics including capacity usage
 */
function getQueueCapacityStats($conn) {
    $capacityInfo = checkQueueCapacity($conn);
    
    $maxCapacity = $capacityInfo['max'] ?? null;
    $utilizationPercentage = null;
    
    if ($maxCapacity !== null && $maxCapacity > 0) {
        $utilizationPercentage = round(($capacityInfo['current'] / $maxCapacity) * 100, 1);
    }
    
    return [
        'current_active' => $capacityInfo['current'],
        'max_capacity' => $maxCapacity,
        'remaining_slots' => $capacityInfo['remaining'],
        'utilization_percentage' => $utilizationPercentage,
        'is_full' => !$capacityInfo['canQueue']
    ];
}

/**
 * Display queue capacity warning/error message
 * 
 * @param array $capacityInfo Result from checkQueueCapacity()
 * @return string HTML for capacity message
 */
function getCapacityAlertHTML($capacityInfo) {
    $maxCapacity = $capacityInfo['max'] ?? null;
    $percentage = null;
    
    if ($maxCapacity !== null && $maxCapacity > 0) {
        $percentage = ($capacityInfo['current'] / $maxCapacity) * 100;
    }
    
    if (!$capacityInfo['canQueue']) {
        // Full capacity - Error
        return '
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded" role="alert">
            <div class="flex">
                <div class="py-1"><i class="fas fa-exclamation-circle mr-2"></i></div>
                <div>
                    <p class="font-bold">Queue System Full</p>
                    <p class="text-sm">The queue has reached maximum capacity (' . $capacityInfo['current'] . '/' . $capacityInfo['max'] . '). Please try again later.</p>
                </div>
            </div>
        </div>';
    } elseif ($percentage !== null && $percentage >= 90) {
        // Near capacity - Warning
        return '
        <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-6 rounded" role="alert">
            <div class="flex">
                <div class="py-1"><i class="fas fa-exclamation-triangle mr-2"></i></div>
                <div>
                    <p class="font-bold">Queue Almost Full</p>
                    <p class="text-sm">Only ' . $capacityInfo['remaining'] . ' slot(s) remaining. Queue quickly!</p>
                </div>
            </div>
        </div>';
    } elseif ($percentage !== null && $percentage >= 75) {
        // Moderate capacity - Info
        return '
        <div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-6 rounded" role="alert">
            <div class="flex">
                <div class="py-1"><i class="fas fa-info-circle mr-2"></i></div>
                <div>
                    <p class="font-bold">High Queue Volume</p>
                    <p class="text-sm">' . $capacityInfo['remaining'] . ' slot(s) remaining. Consider queueing soon.</p>
                </div>
            </div>
        </div>';
    }
    
    return ''; // No message needed
}
?>