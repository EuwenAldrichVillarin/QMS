<?php
/**
 * Test script to isolate the error in QueueRequest.php
 * Access: https://qmscharlie.byethost5.com/test_queue_request.php
 */

// Enable all error reporting
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');

echo "<h1>QueueRequest.php Error Diagnostic</h1>";
echo "<p>Testing each component step by step...</p>";

// Test 1: Basic PHP
echo "<h2>Test 1: Basic PHP</h2>";
echo "<p style='color: green;'>✓ PHP is working</p>";

// Test 2: Session
echo "<h2>Test 2: Session</h2>";
try {
    session_start();
    echo "<p style='color: green;'>✓ Session started successfully</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Session failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test 3: Config file
echo "<h2>Test 3: Loading config.php</h2>";
try {
    $configPath = __DIR__ . '/config.php';
    if (!file_exists($configPath)) {
        throw new Exception("config.php not found at: $configPath");
    }
    require_once $configPath;
    echo "<p style='color: green;'>✓ config.php loaded successfully</p>";
    
    // Check if function exists
    if (function_exists('getDBConnection')) {
        echo "<p style='color: green;'>✓ getDBConnection() function exists</p>";
    } else {
        echo "<p style='color: red;'>✗ getDBConnection() function NOT found</p>";
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ config.php failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

// Test 4: check_queue_limit.php
echo "<h2>Test 4: Loading check_queue_limit.php</h2>";
try {
    $checkLimitPath = __DIR__ . '/Frontend/check_queue_limit.php';
    echo "<p>Looking for file at: <code>$checkLimitPath</code></p>";
    
    if (!file_exists($checkLimitPath)) {
        throw new Exception("check_queue_limit.php not found at: $checkLimitPath");
    }
    echo "<p style='color: green;'>✓ File exists</p>";
    
    // Try to read the file first
    $fileContent = file_get_contents($checkLimitPath);
    echo "<p>File size: " . strlen($fileContent) . " bytes</p>";
    
    // Try to require it
    ob_start();
    require_once $checkLimitPath;
    $output = ob_get_clean();
    
    if (!empty($output)) {
        echo "<p style='color: orange;'>⚠ Warning: File produced output: " . htmlspecialchars($output) . "</p>";
    }
    
    echo "<p style='color: green;'>✓ check_queue_limit.php loaded successfully</p>";
    
    // Check if function exists
    if (function_exists('checkQueueCapacity')) {
        echo "<p style='color: green;'>✓ checkQueueCapacity() function exists</p>";
    } else {
        echo "<p style='color: red;'>✗ checkQueueCapacity() function NOT found</p>";
    }
} catch (Throwable $e) {
    echo "<p style='color: red;'>✗ check_queue_limit.php failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Error type: " . get_class($e) . "</p>";
    echo "<p>File: " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p>Line: " . $e->getLine() . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

// Test 5: Database connection
echo "<h2>Test 5: Database Connection</h2>";
try {
    if (!function_exists('getDBConnection')) {
        throw new Exception("getDBConnection() function not available");
    }
    $conn = getDBConnection();
    if ($conn) {
        echo "<p style='color: green;'>✓ Database connection successful</p>";
        $conn->close();
    } else {
        echo "<p style='color: red;'>✗ Database connection returned null</p>";
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Database connection failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

// Test 6: checkQueueCapacity function
echo "<h2>Test 6: checkQueueCapacity() Function</h2>";
try {
    if (!function_exists('checkQueueCapacity')) {
        throw new Exception("checkQueueCapacity() function not available");
    }
    $conn = getDBConnection();
    $capacityInfo = checkQueueCapacity($conn);
    echo "<p style='color: green;'>✓ checkQueueCapacity() executed successfully</p>";
    echo "<pre>" . print_r($capacityInfo, true) . "</pre>";
    $conn->close();
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ checkQueueCapacity() failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

// Test 7: Try to include Header.php
echo "<h2>Test 7: Header.php File</h2>";
try {
    $headerPath = __DIR__ . '/Frontend/Student/Header.php';
    if (!file_exists($headerPath)) {
        throw new Exception("Header.php not found at: $headerPath");
    }
    echo "<p style='color: green;'>✓ Header.php exists</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Header.php check failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test 8: Try to include Footer.php
echo "<h2>Test 8: Footer.php File</h2>";
try {
    $footerPath = __DIR__ . '/Frontend/Footer.php';
    if (!file_exists($footerPath)) {
        throw new Exception("Footer.php not found at: $footerPath");
    }
    echo "<p style='color: green;'>✓ Footer.php exists</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Footer.php check failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test 9: Try to actually execute QueueRequest.php line by line
echo "<h2>Test 9: Simulating QueueRequest.php Execution</h2>";
echo "<p>Attempting to execute the same code as QueueRequest.php...</p>";

try {
    // This is what QueueRequest.php does at the top
    $conn = getDBConnection();
    $capacityInfo = checkQueueCapacity($conn);
    $queueFull = !$capacityInfo['canQueue'];
    
    if ($queueFull) {
        $_SESSION['queue_capacity_error'] = 'Queue system is currently at full capacity (' . 
                                             $capacityInfo['current'] . ' active queues). Please try again later.';
    }
    
    $conn->close();
    
    echo "<p style='color: green;'>✓ All QueueRequest.php initialization code executed successfully!</p>";
    echo "<p>Queue Full Status: " . ($queueFull ? 'YES' : 'NO') . "</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ QueueRequest.php simulation failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<hr>";
echo "<h2>Summary</h2>";
echo "<p>If all tests pass, the issue might be in the HTML/JavaScript part of QueueRequest.php</p>";
echo "<p>If any test fails, that's where the problem is!</p>";
?>

