<?php
/**
 * PC-to-Counter Mapping Configuration
 * Each PC is permanently assigned to a specific counter (1-4)
 * 
 * HOW TO SET UP:
 * 1. For each PC, run this script in browser: pc_counter_config.php?setup=1
 * 2. It will show the PC's unique identifier (computer name or MAC address)
 * 3. Copy that identifier and add it to the mapping below
 * 4. Assign each PC to its designated counter number
 * 
 * Example: 'DESKTOP-ABC123' => 1  (This PC will always be Counter 1)
 */

// PC Identifier to Counter Number Mapping
// For SHARED HOSTING (like byethost), use the CLIENT IP addresses of your 4 PCs
// For LOCAL SERVERS, use computer names
// 
// IMPORTANT: To find each PC's identifier:
// 1. On each PC, open browser and go to: your-site.com/Frontend/Personnel/pc_counter_config.php?setup=1
// 2. Copy the PC identifier shown (will be like "IP_192_168_1_100")
// 3. Add it to the mapping below
//
$PC_COUNTER_MAP = [
    // Format: 'PC_IDENTIFIER' => COUNTER_NUMBER (1-4)
    // IMPORTANT: Each IP address must be unique - no duplicates!
    
    'IP_77_111_246_47' => 1, // Counter 1 - Regular queues
    'IP_77_111_246_45' => 2, // Counter 2 - Regular queues
    'IP_124_105_97_37' => 3, // Counter 3 - Regular queues
    'IP_77_111_246_28' => 4, // Counter 4 - Priority queues

];

/**
 * Get a unique identifier for the current PC/Client
 * For shared hosting, this uses the CLIENT's IP address to identify different PCs
 * For local networks, ensure each PC has a unique local IP
 */
function getPCIdentifier() {
    $identifier = null;
    
    // Method 1: Use CLIENT IP address (best for shared hosting)
    // This identifies the computer accessing the website, not the server
    $clientIp = null;
    
    // Try different methods to get the real client IP
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $clientIp = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // If behind a proxy, get the first IP
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $clientIp = trim($ips[0]);
    } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
        $clientIp = $_SERVER['REMOTE_ADDR'];
    }
    
    if ($clientIp) {
        // Clean and format the IP
        $identifier = 'IP_' . str_replace(['.', ':'], '_', $clientIp);
    }
    
    // Method 2: Fallback - try hostname (works for local servers)
    if (!$identifier) {
        $computerName = gethostname();
        if ($computerName && $computerName !== false && $computerName !== 'localhost') {
            $identifier = strtoupper(trim($computerName));
        }
    }
    
    // Method 3: Last resort
    if (!$identifier) {
        $identifier = 'UNKNOWN_PC';
    }
    
    return $identifier;
}

/**
 * Get the counter number assigned to this PC
 * Returns counter number (1-4) or null if not configured
 */
function getPCCounter() {
    global $PC_COUNTER_MAP;
    
    $pcId = getPCIdentifier();
    
    // Return the assigned counter for this PC
    return $PC_COUNTER_MAP[$pcId] ?? null;
}

/**
 * Check if this PC has a counter assigned
 */
function isPCConfigured() {
    return getPCCounter() !== null;
}

// Setup mode - displays PC identifier for configuration
if (isset($_GET['setup']) || isset($_GET['identify'])) {
    header('Content-Type: text/html; charset=utf-8');
    $pcId = getPCIdentifier();
    $assignedCounter = getPCCounter();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>PC Counter Configuration</title>
        <link rel="icon" type="image/png" href="/Frontend/favicon.php">
        <style>
            body {
                font-family: Arial, sans-serif;
                max-width: 800px;
                margin: 50px auto;
                padding: 20px;
                background: #f5f5f5;
            }
            .container {
                background: white;
                padding: 30px;
                border-radius: 8px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            h1 { color: #333; }
            .info-box {
                background: #e3f2fd;
                padding: 20px;
                border-radius: 5px;
                margin: 20px 0;
                border-left: 4px solid #2196f3;
            }
            .status {
                padding: 10px;
                border-radius: 5px;
                margin: 10px 0;
            }
            .configured {
                background: #c8e6c9;
                color: #2e7d32;
            }
            .not-configured {
                background: #ffccbc;
                color: #d84315;
            }
            code {
                background: #f5f5f5;
                padding: 2px 6px;
                border-radius: 3px;
                font-family: monospace;
                font-size: 14px;
            }
            .instructions {
                margin-top: 20px;
                line-height: 1.6;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🖥️ PC Counter Configuration</h1>
            
            <div class="info-box">
                <h3>This PC's Identifier:</h3>
                <p style="font-size: 18px; font-weight: bold; color: #1976d2;">
                    <?php echo htmlspecialchars($pcId); ?>
                </p>
            </div>
            
            <div class="status <?php echo $assignedCounter ? 'configured' : 'not-configured'; ?>">
                <?php if ($assignedCounter): ?>
                    ✅ <strong>This PC is configured as Counter <?php echo $assignedCounter; ?></strong>
                <?php else: ?>
                    ⚠️ <strong>This PC is NOT configured yet</strong>
                <?php endif; ?>
            </div>
            
            <div class="instructions">
                <h3>Setup Instructions:</h3>
                <ol>
                    <li>Copy this PC's identifier: <code><?php echo htmlspecialchars($pcId); ?></code></li>
                    <li>Open <code>Frontend/Personnel/pc_counter_config.php</code> in a text editor</li>
                    <li>Add or update the entry in <code>$PC_COUNTER_MAP</code>:
                        <pre><code>'<?php echo htmlspecialchars($pcId); ?>' => X,  // Where X is 1, 2, 3, or 4</code></pre>
                    </li>
                    <li>Save the file</li>
                    <li>Repeat for all 4 PCs</li>
                </ol>
                
                <h3>Counter Types:</h3>
                <ul>
                    <li><strong>Counter 1-3:</strong> Regular queues</li>
                    <li><strong>Counter 4:</strong> Priority queues</li>
                </ul>
                
                <h3>Current Configuration:</h3>
                <pre style="background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto;"><?php 
                    echo "\$PC_COUNTER_MAP = [\n";
                    foreach ($PC_COUNTER_MAP as $pc => $counter) {
                        $isCurrent = ($pc === $pcId) ? ' // <-- THIS PC' : '';
                        echo "    '$pc' => $counter,$isCurrent\n";
                    }
                    echo "];";
                ?></pre>
            </div>
            
            <p style="margin-top: 30px;">
                <a href="Signin.php" style="background: #2196f3; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">
                    Go to Login Page
                </a>
            </p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// If accessed directly without setup parameter, redirect to setup mode
if (basename($_SERVER['PHP_SELF']) === 'pc_counter_config.php') {
    header('Location: pc_counter_config.php?setup=1');
    exit;
}
?>
