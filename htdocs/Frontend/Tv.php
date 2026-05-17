<?php 
// TV Board - Now Serving and Next in Queue with TTS
// This file serves the initial HTML and data via AJAX API endpoint
// API endpoint: /Frontend/Tv.php?action=api
require_once __DIR__ . '/../config.php';

// API endpoint for AJAX requests
if (isset($_GET['action']) && $_GET['action'] === 'api') {
    header('Content-Type: application/json; charset=utf-8');
    
    $servingQueues = [];
    $nextQueues = [];
    
    try {
        $conn = getDBConnection();
        
        // Get currently serving queues for each counter
        $servingStmt = $conn->prepare("
            SELECT 
                q.id,
                q.queue_number,
                q.queue_type,
                q.counter_id,
                q.status,
                q.served_at
            FROM queues q
            WHERE q.status = 'serving'
            AND DATE(q.created_at) = CURDATE()
            AND q.counter_id IN (1, 2, 3, 4)
            ORDER BY q.counter_id ASC, q.served_at DESC
        ");
        
        if ($servingStmt) {
            $servingStmt->execute();
            $servingResult = $servingStmt->get_result();
            
            $counterServing = [];
            while ($row = $servingResult->fetch_assoc()) {
                // Counter 4 should only show priority queues
                if ($row['counter_id'] == 4 && strpos($row['queue_number'], 'P-') !== 0) {
                    continue;
                }
                
                if (!isset($counterServing[$row['counter_id']])) {
                    $counterServing[$row['counter_id']] = $row['queue_number'];
                }
            }
            
            // Initialize all counters (1-4)
            for ($i = 1; $i <= 4; $i++) {
                $servingQueues[$i] = $counterServing[$i] ?? '--';
            }
            
            $servingStmt->close();
        }
        
        // Get next queues in queue (waiting status)
        $nextStmt = $conn->prepare("
            SELECT 
                q.id,
                q.queue_number,
                q.queue_type,
                q.created_at
            FROM queues q
            WHERE q.status = 'waiting'
            AND DATE(q.created_at) = CURDATE()
            ORDER BY 
                CASE WHEN q.queue_type = 'priority' THEN 0 ELSE 1 END ASC,
                q.created_at ASC
            LIMIT 6
        ");
        
        if ($nextStmt) {
            $nextStmt->execute();
            $nextResult = $nextStmt->get_result();
            
            while ($row = $nextResult->fetch_assoc()) {
                $nextQueues[] = $row['queue_number'];
            }
            
            $nextStmt->close();
        }
        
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
    } catch (Exception $e) {
        error_log("TV Board API Error: " . $e->getMessage());
        $isPaused = false;
    }
    
    // Ensure we have exactly 6 slots for next in queue
    while (count($nextQueues) < 6) {
        $nextQueues[] = '--';
    }
    $nextQueues = array_slice($nextQueues, 0, 6);
    
    echo json_encode([
        'servingQueues' => $servingQueues,
        'nextQueues' => $nextQueues,
        'paused' => $isPaused,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// Initial page load - serve HTML with empty placeholders
$servingQueues = ['--', '--', '--', '--'];
$nextQueues = ['--', '--', '--', '--', '--', '--'];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>SeQueueR TV Board</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <style>
        body { 
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-[#f3f4f6]" style="background-image: url('Assests/QueueReqPic.png'); background-size: cover; background-position: center; background-repeat: no-repeat; background-attachment: fixed;">
    <?php include __DIR__ . '/TvHeader.php'; ?>

    <main id="tvMain" class="flex-grow mt-4 sm:mt-6 md:mt-0 transition-all duration-300 ease-in-out">
        <div class="px-4 sm:px-6 md:px-8 lg:px-10 xl:px-12 2xl:px-16 mx-auto py-4 sm:py-6 md:py-8 lg:py-10 max-w-[1920px] w-full">
            <div class="flex flex-col lg:flex-row lg:gap-6 xl:gap-1">
                <!-- Left: Now Serving -->
                <div class="flex-1 lg:flex-[7] xl:-mr-2 2xl:-mr-4">
                    <div class="bg-blue-900 text-white rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg px-3 sm:px-4 md:px-5 lg:px-6 py-2 sm:py-2.5 md:py-3 lg:py-3.5 xl:py-4 mb-3 sm:mb-4 md:mb-5 lg:mb-6">
                        <h2 class="text-center text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl font-extrabold tracking-wide sm:tracking-wider">NOW SERVING</h2>
                    </div>

                    <!-- Counter 1 -->
                    <div class="flex items-stretch gap-0 mb-3 sm:mb-4 md:mb-5 lg:mb-6 xl:mb-7 2xl:mb-9 rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg overflow-hidden">
                        <div class="bg-blue-900 text-white px-3 sm:px-4 md:px-6 lg:px-8 xl:px-12 2xl:px-16 3xl:px-20 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span class="text-xs sm:text-sm md:text-base lg:text-lg xl:text-xl 2xl:text-2xl font-extrabold tracking-wide">COUNTER 1</span>
                        </div>
                        <div class="flex-1 bg-white border border-[#E5E7EB] sm:border-2 rounded-r-lg sm:rounded-r-xl md:rounded-r-2xl px-3 sm:px-4 md:px-5 lg:px-6 xl:px-8 2xl:px-10 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span id="counter-1" class="text-gray-300 font-bold text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl">--</span>
                        </div>
                    </div>

                    <!-- Counter 2 -->
                    <div class="flex items-stretch gap-0 mb-3 sm:mb-4 md:mb-5 lg:mb-6 xl:mb-7 2xl:mb-9 rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg overflow-hidden">
                        <div class="bg-blue-900 text-white px-3 sm:px-4 md:px-6 lg:px-8 xl:px-12 2xl:px-16 3xl:px-20 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span class="text-xs sm:text-sm md:text-base lg:text-lg xl:text-xl 2xl:text-2xl font-extrabold tracking-wide">COUNTER 2</span>
                        </div>
                        <div class="flex-1 bg-white border border-[#E5E7EB] sm:border-2 rounded-r-lg sm:rounded-r-xl md:rounded-r-2xl px-3 sm:px-4 md:px-5 lg:px-6 xl:px-8 2xl:px-10 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span id="counter-2" class="text-gray-300 font-bold text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl">--</span>
                        </div>
                    </div>

                    <!-- Counter 3 -->
                    <div class="flex items-stretch gap-0 mb-3 sm:mb-4 md:mb-5 lg:mb-6 xl:mb-7 2xl:mb-9 rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg overflow-hidden">
                        <div class="bg-blue-900 text-white px-3 sm:px-4 md:px-6 lg:px-8 xl:px-12 2xl:px-16 3xl:px-20 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span class="text-xs sm:text-sm md:text-base lg:text-lg xl:text-xl 2xl:text-2xl font-extrabold tracking-wide">COUNTER 3</span>
                        </div>
                        <div class="flex-1 bg-white border border-[#E5E7EB] sm:border-2 rounded-r-lg sm:rounded-r-xl md:rounded-r-2xl px-3 sm:px-4 md:px-5 lg:px-6 xl:px-8 2xl:px-10 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span id="counter-3" class="text-gray-300 font-bold text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl">--</span>
                        </div>
                    </div>

                    <!-- Counter 4 -->
                    <div class="flex items-stretch gap-0 mb-3 sm:mb-4 md:mb-5 lg:mb-6 xl:mb-7 2xl:mb-9 rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg overflow-hidden">
                        <div class="bg-blue-900 text-white px-3 sm:px-4 md:px-6 lg:px-8 xl:px-12 2xl:px-16 3xl:px-20 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span class="text-xs sm:text-sm md:text-base lg:text-lg xl:text-xl 2xl:text-2xl font-extrabold tracking-wide">COUNTER 4</span>
                        </div>
                        <div class="flex-1 bg-white border border-[#E5E7EB] sm:border-2 rounded-r-lg sm:rounded-r-xl md:rounded-r-2xl px-3 sm:px-4 md:px-5 lg:px-6 xl:px-8 2xl:px-10 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center">
                            <span id="counter-4" class="text-gray-300 font-bold text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl">--</span>
                        </div>
                    </div>
                </div>

                <!-- Right: Next in Queue -->
                <aside class="w-full lg:flex-[2.5] lg:self-stretch xl:-ml-2 2xl:-ml-4 mt-4 lg:mt-0 lg:min-w-0">
                    <div class="rounded-lg sm:rounded-xl md:rounded-2xl shadow-md sm:shadow-lg overflow-hidden w-full sm:max-w-[240px] md:max-w-[260px] lg:max-w-[280px] xl:max-w-[300px] bg-white lg:ml-auto h-auto lg:h-[calc(100%-25px)] flex flex-col">
                        <div class="bg-blue-900 text-white px-2 sm:px-3 md:px-4 lg:px-5 py-2 sm:py-2.5 md:py-3 lg:py-3.5 xl:py-4">
                            <h3 class="text-base sm:text-lg md:text-xl lg:text-2xl xl:text-3xl font-extrabold tracking-wide sm:tracking-wider text-center">NEXT IN QUEUE</h3>
                        </div>
                        <div class="p-2 sm:p-3 md:p-4 lg:p-5 xl:p-6 space-y-2 sm:space-y-3 md:space-y-4 lg:space-y-5 flex-1">
                            <!-- Display next 6 queues -->
                            <?php for ($i = 0; $i < 6; $i++): ?>
                            <div class="bg-gray-100 border border-gray-200 sm:border-2 rounded-md sm:rounded-lg md:rounded-xl px-2 sm:px-3 h-[40px] sm:h-[45px] md:h-[50px] lg:h-[55px] xl:h-[60px] flex items-center justify-center w-full sm:w-[120px] md:w-[140px] lg:w-[160px] xl:w-[180px] mx-auto">
                                <span id="next-queue-<?php echo $i; ?>" class="text-gray-400 text-xs sm:text-sm md:text-base lg:text-lg">--</span>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/TvFooter.php'; ?>

    <!-- Pause Notification Modal -->
    <div id="pauseModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
        <div class="bg-white rounded-lg shadow-xl p-8 max-w-md w-full mx-4 transform transition-all">
            <div class="text-center">
                <!-- Pause Icon -->
                <div class="mb-4">
                    <svg class="w-20 h-20 mx-auto text-yellow-500" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 4h4v16H6V4zm8 0h4v16h-4V4z"/>
                    </svg>
                </div>
                
                <!-- Main Message -->
                <h2 class="text-2xl font-bold text-gray-800 mb-3">Queueing is Paused</h2>
                
                <!-- Sub Message -->
                <p class="text-sm text-gray-600">You can still request for a service</p>
            </div>
        </div>
    </div>

    <script>
        // Auto-update every 2 seconds without page refresh
        const updateInterval = 2000; // 2 seconds
        
        // Store previous state to detect changes
        let previousServingQueues = {1: '--', 2: '--', 3: '--', 4: '--'};
        let isPaused = false;
        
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
        
        // TTS Configuration
        const ttsEnabled = true; // Set to false to disable TTS
        let speechQueue = [];
        let isSpeaking = false;
        
        // Function to speak queue numbers with proper pronunciation
        function speakQueueNumber(queueNumber) {
            // Remove star symbol if present
            const cleanNumber = queueNumber.replace('⭐ ', '');
            
            // Split queue number (e.g., "R-001" becomes ["R", "001"])
            const parts = cleanNumber.split('-');
            if (parts.length !== 2) return cleanNumber;
            
            const prefix = parts[0];
            const number = parts[1];
            
            // Convert prefix to words
            let prefixWord = '';
            if (prefix === 'R') prefixWord = 'Regular';
            else if (prefix === 'P') prefixWord = 'Priority';
            else prefixWord = prefix;
            
            // Speak each digit separately for clarity
            const digits = number.split('').join(' ');
            
            return `${prefixWord} ${digits}`;
        }
        
        // Function to add announcement to queue
        function announceQueue(queueNumber, counterNumber) {
            if (!ttsEnabled || queueNumber === '--') return;
            
            const spokenQueue = speakQueueNumber(queueNumber);
            const message = `Now serving ${spokenQueue}. Please proceed to counter ${counterNumber}.`;
            
            speechQueue.push(message);
            processNextSpeech();
        }
        
        // Function to process speech queue
        function processNextSpeech() {
            if (isSpeaking || speechQueue.length === 0) return;
            
            isSpeaking = true;
            const message = speechQueue.shift();
            
            // Check if browser supports Speech Synthesis
            if ('speechSynthesis' in window) {
                const utterance = new SpeechSynthesisUtterance(message);
                utterance.rate = 0.9; // Slightly slower for clarity
                utterance.pitch = 1.0;
                utterance.volume = 1.0;
                utterance.lang = 'en-US';
                
                utterance.onend = () => {
                    isSpeaking = false;
                    // Wait a bit before next announcement
                    setTimeout(processNextSpeech, 500);
                };
                
                utterance.onerror = (error) => {
                    console.error('Speech synthesis error:', error);
                    isSpeaking = false;
                    processNextSpeech();
                };
                
                window.speechSynthesis.speak(utterance);
            } else {
                console.warn('Speech synthesis not supported in this browser');
                isSpeaking = false;
            }
        }
        
        function updateQueue() {
            fetch('<?php echo $_SERVER["PHP_SELF"]; ?>?action=api', {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json'
                }
            })
            .then(response => response.json())
            .then(data => {
                // Handle pause state
                if (data && typeof data.paused !== 'undefined') {
                    handlePauseState(data.paused);
                }
                
                if (data && data.servingQueues && data.nextQueues) {
                    // Update serving queues for counters 1-4
                    for (let i = 1; i <= 4; i++) {
                        const queueNumber = data.servingQueues[i] || '--';
                        const element = document.getElementById(`counter-${i}`);
                        if (element) {
                            let displayText = queueNumber;
                            // Add star for priority queues at counter 4
                            if (i === 4 && queueNumber !== '--' && queueNumber.startsWith('P-')) {
                                displayText = '⭐ ' + queueNumber;
                            }
                            
                            // Check if queue changed (new customer being served)
                            if (queueNumber !== '--' && queueNumber !== previousServingQueues[i]) {
                                // Announce the new queue
                                announceQueue(queueNumber, i);
                            }
                            
                            // Update previous state
                            previousServingQueues[i] = queueNumber;
                            
                            // Only update if different (prevent unnecessary DOM updates)
                            if (element.textContent !== displayText) {
                                element.textContent = displayText;
                                
                                // Update container styling for counter displays
                                const container = element.parentElement;
                                const baseContainerClasses = 'flex-1 bg-white border border-[#E5E7EB] sm:border-2 rounded-r-lg sm:rounded-r-xl md:rounded-r-2xl px-3 sm:px-4 md:px-5 lg:px-6 xl:px-8 2xl:px-10 py-3 sm:py-4 md:py-5 lg:py-6 xl:py-8 2xl:py-10 flex items-center justify-center';
                                const baseTextClasses = 'font-bold text-lg sm:text-xl md:text-2xl lg:text-3xl xl:text-4xl';
                                
                                if (queueNumber === '--') {
                                    element.className = `text-gray-300 ${baseTextClasses}`;
                                    container.className = baseContainerClasses;
                                } else if (queueNumber.startsWith('P-')) {
                                    // Priority queue: white background, light grey border, gold text and star
                                    element.className = `text-[#DAA520] ${baseTextClasses}`;
                                    container.className = baseContainerClasses;
                                } else {
                                    // Regular queue: white background, light grey border, dark blue text
                                    element.className = `text-[#003366] ${baseTextClasses}`;
                                    container.className = baseContainerClasses;
                                }
                            }
                        }
                    }
                    
                    // Update next in queue
                    for (let i = 0; i < 6; i++) {
                        const queueNumber = data.nextQueues[i] || '--';
                        const element = document.getElementById(`next-queue-${i}`);
                        if (element) {
                            // Prepare display text with star for priority queues
                            let displayText = queueNumber;
                            if (queueNumber !== '--' && queueNumber.startsWith('P-')) {
                                displayText = '⭐ ' + queueNumber;
                            }
                            
                            // Only update if different
                            if (element.textContent !== displayText) {
                                element.textContent = displayText;
                                
                                // Update styling based on queue type
                                const container = element.parentElement;
                                const baseClasses = 'rounded-md sm:rounded-lg md:rounded-xl px-2 sm:px-3 h-[40px] sm:h-[45px] md:h-[50px] lg:h-[55px] xl:h-[60px] flex items-center justify-center w-full sm:w-[120px] md:w-[140px] lg:w-[160px] xl:w-[180px] mx-auto border border-gray-200 sm:border-2';
                                const baseTextClasses = 'text-xs sm:text-sm md:text-base lg:text-lg';
                                
                                if (queueNumber === '--') {
                                    container.className = `bg-gray-100 border-gray-200 ${baseClasses}`;
                                    element.className = `text-gray-400 ${baseTextClasses}`;
                                } else if (queueNumber.startsWith('P-')) {
                                    // Priority queue: white background, gold border and text with star
                                    container.className = `bg-white border-[#DAA520] ${baseClasses}`;
                                    element.className = `text-[#DAA520] font-bold ${baseTextClasses}`;
                                } else {
                                    // Regular queue: white background, light grey border, dark blue text
                                    container.className = `bg-white border-[#E5E7EB] ${baseClasses}`;
                                    element.className = `text-[#003366] font-bold ${baseTextClasses}`;
                                }
                            }
                        }
                    }
                }
            })
            .catch(error => {
                console.error('Error fetching queue data:', error);
            });
        }
        
        // Update immediately on page load
        updateQueue();
        
        // Then update every 2 seconds
        setInterval(updateQueue, updateInterval);
    </script>
</body>
</html>