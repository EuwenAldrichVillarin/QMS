<?php
/**
 * Error Log Checker
 * Access this file to see recent PHP errors
 * URL: https://qmscharlie.byethost5.com/check_errors.php
 */

// Enable error display
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

echo "<h1>PHP Error Information</h1>";
echo "<h2>Error Reporting Settings:</h2>";
echo "<pre>";
echo "error_reporting: " . error_reporting() . "\n";
echo "display_errors: " . ini_get('display_errors') . "\n";
echo "display_startup_errors: " . ini_get('display_startup_errors') . "\n";
echo "log_errors: " . ini_get('log_errors') . "\n";
echo "error_log: " . ini_get('error_log') . "\n";
echo "</pre>";

echo "<h2>Common Error Log Locations:</h2>";
echo "<ul>";
echo "<li><strong>ByetHost Default:</strong> /home/vol1_5/byethost5.com/b5_40277518/htdocs/error_log</li>";
echo "<li><strong>PHP Error Log:</strong> " . ini_get('error_log') . "</li>";
echo "<li><strong>Server Error Log:</strong> Check your ByetHost control panel → Error Logs</li>";
echo "</ul>";

echo "<h2>Try to Read Error Log:</h2>";
$errorLogPath = ini_get('error_log');
if ($errorLogPath && file_exists($errorLogPath)) {
    echo "<p>Found error log at: <strong>$errorLogPath</strong></p>";
    $lastLines = file_exists($errorLogPath) ? array_slice(file($errorLogPath), -50) : [];
    if (!empty($lastLines)) {
        echo "<pre style='background: #f5f5f5; padding: 10px; max-height: 500px; overflow-y: auto;'>";
        echo htmlspecialchars(implode('', $lastLines));
        echo "</pre>";
    } else {
        echo "<p>Error log file is empty or unreadable.</p>";
    }
} else {
    echo "<p>Error log path not set or file doesn't exist.</p>";
    echo "<p>Trying common locations...</p>";
    
    $commonPaths = [
        __DIR__ . '/error_log',
        __DIR__ . '/../error_log',
        '/home/vol1_5/byethost5.com/b5_40277518/htdocs/error_log',
        '/tmp/php_errors.log'
    ];
    
    foreach ($commonPaths as $path) {
        if (file_exists($path)) {
            echo "<p>Found log at: <strong>$path</strong></p>";
            $lastLines = array_slice(file($path), -50);
            if (!empty($lastLines)) {
                echo "<pre style='background: #f5f5f5; padding: 10px; max-height: 500px; overflow-y: auto;'>";
                echo htmlspecialchars(implode('', $lastLines));
                echo "</pre>";
            }
            break;
        }
    }
}

echo "<h2>Test Database Connection:</h2>";
try {
    require_once __DIR__ . '/config.php';
    $conn = getDBConnection();
    if ($conn) {
        echo "<p style='color: green;'>✓ Database connection successful!</p>";
        $conn->close();
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Database connection failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<h2>Test checkQueueCapacity Function:</h2>";
try {
    require_once __DIR__ . '/Frontend/check_queue_limit.php';
    $conn = getDBConnection();
    $capacityInfo = checkQueueCapacity($conn);
    echo "<p style='color: green;'>✓ checkQueueCapacity() works!</p>";
    echo "<pre>" . print_r($capacityInfo, true) . "</pre>";
    $conn->close();
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ checkQueueCapacity() failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<hr>";
echo "<p><strong>Note:</strong> Delete this file after debugging for security.</p>";
?>

