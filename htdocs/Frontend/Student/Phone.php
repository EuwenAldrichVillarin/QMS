<?php
session_start();
require_once __DIR__ . '/../../config.php';

// Get queue number from URL or session
$queueNumber = $_GET['queue'] ?? $_SESSION['tracking_queue'] ?? '';

if (empty($queueNumber)) {
    header("Location: index.php");
    exit();
}

// Store in session for future refreshes
$_SESSION['tracking_queue'] = $queueNumber;

try {
    $conn = getDBConnection();
    
    // Get queue details
    $stmt = $conn->prepare("
        SELECT 
            q.*,
            (SELECT COUNT(*) FROM queues 
             WHERE status = 'waiting' 
             AND DATE(created_at) = CURDATE()
             AND ((queue_type = 'priority' AND q.queue_type = 'regular') 
                  OR (queue_type = q.queue_type AND created_at < q.created_at))
            ) as people_ahead,
            (SELECT COUNT(*) FROM queues 
             WHERE status = 'waiting' 
             AND DATE(created_at) = CURDATE()
             AND queue_type = q.queue_type
             AND created_at <= q.created_at
            ) as position_in_type
        FROM queues q
        WHERE q.queue_number = ? 
        AND DATE(q.created_at) = CURDATE()
    ");
    
    $stmt->bind_param("s", $queueNumber);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $conn->close();
        die("Queue not found or expired.");
    }
    
    $queueData = $result->fetch_assoc();
    $stmt->close();
    
    // Calculate actual position (1-based)
    $position = ($queueData['people_ahead'] ?? 0) + 1;
    $peopleAhead = $queueData['people_ahead'] ?? 0;
    
    // Determine if priority
    $isPriority = ($queueData['queue_type'] === 'priority');
    
    // Get current serving queue
    $servingStmt = $conn->prepare("
        SELECT queue_number 
        FROM queues 
        WHERE status = 'serving' 
        AND DATE(created_at) = CURDATE()
        LIMIT 1
    ");
    $servingStmt->execute();
    $servingResult = $servingStmt->get_result();
    $currentlyServing = $servingResult->num_rows > 0 ? $servingResult->fetch_assoc()['queue_number'] : null;
    $servingStmt->close();
    
    // Get pause state from database (global for all counters)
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
    
    $conn->close();
    
    // Set colors based on queue type
    if ($isPriority) {
        $bgGradient = "from-orange-100 to-yellow-100";
        $textColor = "text-yellow-400";
        $positionColor = "text-blue-900";
        $borderColor = "border-blue-700";
        $hoverBg = "hover:bg-red-700";
    } else {
        $bgGradient = "from-blue-100 to-blue-200";
        $textColor = "text-blue-700";
        $positionColor = "text-blue-900";
        $borderColor = "border-blue-700";
        $hoverBg = "hover:bg-blue-700";
    }
    
    // Check queue status for notifications
    $showNotification = false;
    $notificationMessage = '';
    
    if ($queueData['status'] === 'serving') {
        $showNotification = true;
        $notificationMessage = "It's your turn! Please proceed to counter " . ($queueData['window_number'] ?? 'N/A');
    } elseif ($peopleAhead <= 3 && $queueData['status'] === 'waiting') {
        $showNotification = true;
        $notificationMessage = "Your turn is approaching! Please prepare your documents.";
    }
    
} catch (Exception $e) {
    error_log("Error in Phone.php: " . $e->getMessage());
    die("An error occurred while fetching queue status.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title>Queue Status - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .queue-card {
            background: white;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        }
        .pulse {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: .5; }
        }
        .screen-blink {
            animation: screenBlink 0.3s ease-in-out;
        }
        @keyframes screenBlink {
            0%, 100% { 
                opacity: 1;
                filter: brightness(1);
            }
            50% { 
                opacity: 0.7;
                filter: brightness(1.5);
            }
        }
        .blink-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(76, 175, 80, 0.4);
            pointer-events: none;
            z-index: 9999;
            animation: overlayBlink 0.3s ease-in-out infinite;
        }
        @keyframes overlayBlink {
            0%, 100% { 
                opacity: 0;
            }
            50% { 
                opacity: 1;
            }
        }
    </style>
</head>
<body class="bg-white text-gray-700 flex flex-col min-h-screen">
    <?php include 'Header.php'; ?>
    
    <main class="flex-grow flex items-start justify-center pt-12 pb-6" style="background-image: linear-gradient(135deg, rgba(227, 242, 253, 0.3) 0%, rgba(225, 233, 240, 0.3) 20%, rgba(223, 227, 238, 0.3) 40%, rgba(212, 217, 232, 0.3) 60%, rgba(200, 208, 224, 0.3) 80%, rgba(188, 199, 216, 0.3) 100%), url('../Assests/Phone Background.png'); background-size: cover; background-position: center; background-repeat: no-repeat;">
        <div class="w-full max-w-md px-4">
            
            <!-- Status Alert -->
            <?php if ($queueData['status'] === 'completed'): ?>
            <div class="bg-green-100 border-l-4 border-green-500 p-4 rounded-lg flex items-start gap-3 mb-5">
                <i class="fas fa-check-circle text-green-600 text-xl mt-1"></i>
                <div class="text-green-800 text-sm font-medium leading-relaxed">
                    Your queue has been completed. Thank you!
                </div>
            </div>
            <?php elseif ($queueData['status'] === 'skipped'): ?>
            <div class="bg-red-100 border-l-4 border-red-500 p-4 rounded-lg flex items-start gap-3 mb-5">
                <i class="fas fa-exclamation-circle text-red-600 text-xl mt-1"></i>
                <div class="text-red-800 text-sm font-medium leading-relaxed">
                    Your queue was skipped. Please approach the counter.
                </div>
            </div>
            <?php elseif ($queueData['status'] === 'stalled'): ?>
            <div class="bg-yellow-100 border-l-4 border-yellow-500 p-4 rounded-lg flex items-start gap-3 mb-5">
                <i class="fas fa-pause-circle text-yellow-600 text-xl mt-1"></i>
                <div class="text-yellow-800 text-sm font-medium leading-relaxed">
                    Your queue is temporarily on hold. Please wait.
                </div>
            </div>
            <?php elseif ($showNotification): ?>
            <div class="bg-green-100 border-l-4 border-green-500 p-4 rounded-lg flex items-start gap-3 mb-5">
                <i class="fas fa-bell text-green-600 text-xl mt-1 pulse"></i>
                <div class="text-green-800 text-sm font-medium leading-relaxed">
                    <?php echo htmlspecialchars($notificationMessage); ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Queue Card -->
            <div class="queue-card w-full">
                <div class="px-5 py-6">
                
                    <!-- Queue Number Section -->
                    <div class="mb-6">
                        <h3 class="text-gray-600 text-xs font-semibold text-center mb-3 tracking-wider flex items-center justify-center gap-2">
                            YOUR QUEUE NUMBER
                            <?php if ($isPriority): ?>
                            <span class="bg-yellow-400 text-white text-xs px-2 py-1 rounded-full font-bold">PRIORITY</span>
                            <?php endif; ?>
                        </h3>
                        <div class="bg-blue-100 rounded-lg py-8 px-4 text-center">
                            <div class="text-6xl font-bold text-blue-900"><?php echo htmlspecialchars($queueNumber); ?></div>
                        </div>
                    </div>

                    <!-- Position Section (only show if waiting) -->
                    <?php if ($queueData['status'] === 'waiting'): ?>
                    <div class="mb-6">
                        <h3 class="text-gray-600 text-xs font-semibold text-center mb-3 tracking-wider">YOUR POSITION</h3>
                        <div class="text-center">
                            <div class="flex items-center justify-center gap-2">
                                <span class="text-6xl font-bold <?php echo $positionColor; ?>"><?php echo $position; ?></span>
                                <span class="text-lg text-gray-600">in line</span>
                            </div>
                            <div class="flex items-center justify-center gap-2 mt-4 text-gray-600 text-sm">
                                <i class="fas fa-users"></i>
                                <span><?php echo $peopleAhead; ?> people ahead of you</span>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Buttons -->
                    <div class="space-y-3 mt-8">
                        <button onclick="refreshStatus()" class="w-full py-3 px-4 border-2 border-blue-600 text-blue-600 <?php echo $hoverBg; ?> font-semibold rounded-lg flex items-center justify-center gap-2 hover:text-white transition">
                            <i class="fas fa-sync-alt"></i>
                            Refresh Status
                        </button>
                        <?php if ($queueData['status'] === 'serving'): ?>
                        <a href="thankyou.php?queue=<?php echo urlencode($queueNumber); ?>" class="w-full py-3 px-4 bg-green-600 text-white font-semibold rounded-lg flex items-center justify-center gap-2 hover:bg-green-700 transition">
                            <i class="fas fa-check-circle"></i>
                            Done
                        </a>
                        <?php elseif ($queueData['status'] === 'waiting'): ?>
                        <button onclick="cancelQueue()" class="w-full py-3 px-4 border-2 border-red-600 text-red-600 font-semibold rounded-lg flex items-center justify-center gap-2 hover:bg-red-600 hover:text-white transition">
                            <i class="fas fa-times-circle"></i>
                            Cancel My Queue
                        </button>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
            
            <!-- Auto-refresh indicator -->
            <?php if ($queueData['status'] === 'waiting' || $queueData['status'] === 'serving' || $queueData['status'] === 'stalled'): ?>
            <div class="text-center mt-4 text-xs text-gray-500">
                <i class="fas fa-sync-alt"></i> Auto-refreshing every 10 seconds
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Pause Notification Modal -->
    <div id="pauseModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 <?php echo $isPaused ? '' : 'hidden'; ?>">
        <div class="bg-white rounded-lg shadow-xl p-8 max-w-md w-full mx-4 transform transition-all">
            <div class="text-center">
                <!-- Pause Icon -->
                <div class="mb-4">
                    <svg class="w-20 h-20 mx-auto text-yellow-500" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 4h4v16H6V4zm8 0h4v16h-4V4z"/>
                    </svg>
                </div>
                
                <!-- Main Message -->
                <h2 class="text-2xl font-bold text-gray-800 mb-3">Queue is Paused</h2>
                
                <!-- Sub Message -->
                <p class="text-sm text-gray-600">Please wait</p>
            </div>
        </div>
    </div>

    <script>
        const queueNumber = '<?php echo addslashes($queueNumber); ?>';
        const queueStatus = '<?php echo $queueData['status']; ?>';
        const previousStatus = sessionStorage.getItem('previousQueueStatus') || '';
        let isPaused = <?php echo $isPaused ? 'true' : 'false'; ?>;
        
        // Function to handle pause state
        function handlePauseState(paused) {
            isPaused = paused;
            const pauseModal = document.getElementById('pauseModal');
            if (pauseModal) {
                if (paused) {
                    pauseModal.classList.remove('hidden');
                } else {
                    pauseModal.classList.add('hidden');
                }
            }
        }
        
        // Initialize pause modal visibility
        handlePauseState(isPaused);
        
        // Initialize audio context on first user interaction (required by browsers)
        let audioContextInitialized = false;
        let globalAudioContext = null;
        
        function initAudioContext() {
            if (!audioContextInitialized) {
                try {
                    globalAudioContext = new (window.AudioContext || window.webkitAudioContext)();
                    audioContextInitialized = true;
                    console.log('Audio context initialized');
                } catch (e) {
                    console.log('Could not initialize audio context:', e);
                }
            }
            return globalAudioContext;
        }
        
        // Initialize on any user interaction
        ['click', 'touchstart', 'keydown'].forEach(event => {
            document.addEventListener(event, function initAudio() {
                initAudioContext();
                // Remove listeners after first interaction
                ['click', 'touchstart', 'keydown'].forEach(evt => {
                    document.removeEventListener(evt, initAudio);
                });
            }, { once: true });
        });
        
        // Check if status is "serving" and trigger alerts on every refresh
        if (queueStatus === 'serving') {
            // Delay audio and blinking by 2 seconds
            setTimeout(function() {
                // Play audio alert using Web Audio API
                function playAlertSound() {
                    try {
                        // Use global audio context or create new one
                        let audioContext = globalAudioContext || initAudioContext();
                        
                        if (!audioContext) {
                            audioContext = new (window.AudioContext || window.webkitAudioContext)();
                        }
                        
                        // Resume audio context if suspended (required by some browsers)
                        if (audioContext.state === 'suspended') {
                            audioContext.resume().then(() => {
                                console.log('Audio context resumed');
                            }).catch(e => {
                                console.log('Could not resume audio context:', e);
                            });
                        }
                        
                        // Play beeps for 3 seconds (6 beeps with 500ms intervals)
                        for (let i = 0; i < 6; i++) {
                            setTimeout(() => {
                                try {
                                    const oscillator = audioContext.createOscillator();
                                    const gainNode = audioContext.createGain();
                                    
                                    oscillator.connect(gainNode);
                                    gainNode.connect(audioContext.destination);
                                    
                                    oscillator.frequency.value = 800; // 800Hz tone
                                    gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
                                    gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.3);
                                    
                                    oscillator.start(audioContext.currentTime);
                                    oscillator.stop(audioContext.currentTime + 0.3);
                                } catch (e) {
                                    console.log('Error playing beep:', e);
                                }
                            }, i * 500); // 500ms between beeps
                        }
                    } catch (e) {
                        console.log('Audio not supported:', e);
                    }
                }
                
                // Play sound
                playAlertSound();
                
                // Trigger screen blinking for 3 seconds
                const blinkOverlay = document.createElement('div');
                blinkOverlay.className = 'blink-overlay';
                document.body.appendChild(blinkOverlay);
                
                // Remove overlay after 3 seconds
                setTimeout(function() {
                    blinkOverlay.remove();
                }, 3000);
                
                // Also add body blink effect for 3 seconds
                document.body.classList.add('screen-blink');
                setTimeout(function() {
                    document.body.classList.remove('screen-blink');
                }, 3000);
                
                // Show browser notification if permission granted (only on first time)
                if (queueStatus === 'serving' && previousStatus !== 'serving' && 'Notification' in window && Notification.permission === 'granted') {
                    new Notification('Your Turn!', {
                        body: "It's your turn! Please proceed to the counter.",
                        icon: '/Frontend/Assests/SAO.png',
                        badge: '/Frontend/Assests/SAO.png'
                    });
                }
            }, 2000); // 2 second delay
        }
        
        // Store current status for next page load
        sessionStorage.setItem('previousQueueStatus', queueStatus);
        
        function refreshStatus() {
            // Add 1.5 second delay before refresh
            setTimeout(function() {
                location.reload();
            }, 1500);
        }

        function cancelQueue() {
            if (confirm('Are you sure you want to cancel your queue?')) {
                fetch('cancel_queue.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'queue_number=' + encodeURIComponent(queueNumber)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Queue cancelled successfully');
                        location.reload();
                    } else {
                        alert('Failed to cancel queue: ' + (data.message || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while cancelling the queue');
                });
            }
        }

        // Auto-refresh every 10 seconds if status is waiting, serving, or stalled
        if (queueStatus === 'waiting' || queueStatus === 'serving' || queueStatus === 'stalled') {
            console.log('Setting up auto-refresh for 10 seconds. Status:', queueStatus);
            
            // Clear any existing interval first
            if (window.refreshInterval) {
                clearInterval(window.refreshInterval);
            }
            
            // Set up new interval
            window.refreshInterval = setInterval(function() {
                const now = new Date();
                console.log('Auto-refreshing status at:', now.toLocaleTimeString(), 'Status:', queueStatus);
                clearInterval(window.refreshInterval); // Clear interval before reload
                window.location.reload(true); // Force page reload
            }, 10000);
            
            console.log('Auto-refresh interval set. Will refresh in 10 seconds.');
        } else {
            // Clear interval if status is not waiting, serving, or stalled
            if (window.refreshInterval) {
                clearInterval(window.refreshInterval);
                window.refreshInterval = null;
                console.log('Auto-refresh stopped. Status:', queueStatus);
            }
        }

        // Check for notifications permission
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }
    </script>
    
    <!-- Notification Banner Footer -->
    <div class="rounded-t-lg px-4 py-3 flex items-center gap-3 shadow-lg mt-auto" style="background-color: #FFD204;">
        <div class="flex-shrink-0 w-8 h-8 bg-blue-900 rounded-full flex items-center justify-center">
            <i class="fas fa-info text-white text-sm"></i>
        </div>
        <p class="text-blue-900 text-sm font-medium flex-1">
            Keep this screen open to receive notifications when your turn approaches
        </p>
    </div>
</body>
</html>