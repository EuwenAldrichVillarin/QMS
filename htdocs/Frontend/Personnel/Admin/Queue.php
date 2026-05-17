    <?php
    // Queue Management Dashboard for SeQueueR - Admin
    if (session_status() === PHP_SESSION_NONE) { session_start(); }

    // Check if user is logged in
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
        header('Location: /login');
        exit;
    }

    require_once __DIR__ . '/../../../config.php';
    require_once __DIR__ . '/../admin_functions.php';

    include_once __DIR__ . '/auto_cancel_trigger.php';

    // Get database connection
    $conn = getDBConnection();

    // Get user role
    $userRole = strtolower($_SESSION['user']['role'] ?? '');
    $isAdmin = ($userRole === 'admin');
    
    // Get admin's counter assignment
    $counterNumber = null;
    $counterStmt = $conn->prepare("
        SELECT counter_number 
        FROM counter_assignments 
        WHERE student_id = ? AND is_active = 1 
        ORDER BY assigned_at DESC 
        LIMIT 1
    ");
    $studentIdStr = (string)$_SESSION['user']['studentId'];
    $counterStmt->bind_param("s", $studentIdStr);
    $counterStmt->execute();
    $counterResult = $counterStmt->get_result();
    if ($counterRow = $counterResult->fetch_assoc()) {
        $counterNumber = $counterRow['counter_number'];
    }
    $counterStmt->close();

    // Get current serving queue (filtered by counter)
    $currentlyServing = $counterNumber ? getCurrentlyServing($conn, $counterNumber) : [];
    $currentQueue = !empty($currentlyServing) ? $currentlyServing[0] : null;

    // Get queue details if there's a current queue
    $currentQueueDetails = null;
    $currentServices = [];
    if ($currentQueue) {
        $currentQueueDetails = getQueueDetails($conn, $currentQueue['id']);
        if ($currentQueueDetails && $currentQueueDetails['services']) {
            $currentServices = explode(', ', $currentQueueDetails['services']);
        }
    }

    // Get waiting queues (active) - filtered by counter
    $waitingQueues = $counterNumber ? getWaitingQueuesList($conn, 50, $counterNumber) : [];

    // Get statistics (filtered by counter)
    $stats = $counterNumber ? getQueueStatistics($conn, $counterNumber) : [
        'completed' => 0,
        'stalled' => 0,
        'cancelled' => 0
    ];

    // Get stalled and skipped queues (filtered by counter)
    $stalledQueues = [];
    $skippedQueues = [];
    
    if ($counterNumber) {
        $stalledQuery = "SELECT q.*, GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services FROM queues q LEFT JOIN queue_services qs ON q.id = qs.queue_id WHERE q.status = 'stalled' AND q.window_number = ? AND DATE(q.created_at) = CURDATE() GROUP BY q.id ORDER BY q.created_at ASC";
        $stalledStmt = $conn->prepare($stalledQuery);
        $stalledStmt->bind_param("i", $counterNumber);
        $stalledStmt->execute();
        $stalledResult = $stalledStmt->get_result();
        $stalledQueues = $stalledResult->fetch_all(MYSQLI_ASSOC);
        $stalledStmt->close();

        $skippedQuery = "SELECT q.*, GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services FROM queues q LEFT JOIN queue_services qs ON q.id = qs.queue_id WHERE q.status = 'skipped' AND q.window_number = ? AND DATE(q.created_at) = CURDATE() GROUP BY q.id ORDER BY q.created_at ASC";
        $skippedStmt = $conn->prepare($skippedQuery);
        $skippedStmt->bind_param("i", $counterNumber);
        $skippedStmt->execute();
        $skippedResult = $skippedStmt->get_result();
        $skippedQueues = $skippedResult->fetch_all(MYSQLI_ASSOC);
        $skippedStmt->close();
    }

    // Get completed count
    $completedCount = $stats['completed'];

    // Calculate average service time
    $avgTimeQuery = "
        SELECT AVG(TIMESTAMPDIFF(MINUTE, served_at, completed_at)) as avg_time
        FROM queues
        WHERE status = 'completed' 
        AND DATE(created_at) = CURDATE()
        AND served_at IS NOT NULL 
        AND completed_at IS NOT NULL
    ";
    $avgTimeResult = $conn->query($avgTimeQuery);
    $avgTimeRow = $avgTimeResult->fetch_assoc();
    $avgServiceTime = round($avgTimeRow['avg_time'] ?? 0);

    // Initialize pause state from database (global for all counters)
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

    // Close connection
    $conn->close();

    // Check if there's an error from queue_actions.php
    $hasError = isset($_GET['error']);

    // Calculate total wait time for current queue
    $totalWaitTime = '--';
    if ($currentQueueDetails) {
        // Convert database time to Manila timezone
        $createdTime = new DateTime($currentQueueDetails['created_at'], new DateTimeZone('UTC'));
        $createdTime->setTimezone(new DateTimeZone('Asia/Manila'));
        
        $now = new DateTime('now', new DateTimeZone('Asia/Manila'));
        $diff = $now->diff($createdTime);
        
        if ($diff->h > 0) {
            $totalWaitTime = $diff->h . 'h ' . $diff->i . 'm ' . $diff->s . 's';
        } elseif ($diff->i > 0) {
            $totalWaitTime = $diff->i . 'm ' . $diff->s . 's';
        } else {
            $totalWaitTime = $diff->s . 's';
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Queue Management - SeQueueR</title>
        <link rel="icon" type="image/png" href="/Frontend/favicon.php">
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">
        <style>
            body {
                font-family: 'Inter', sans-serif;
            }
            .pulse-animation {
                animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
            }
            @keyframes pulse {
                0%, 100% { opacity: 1; }
                50% { opacity: .5; }
            }
        </style>
    </head>
    <body class="bg-gray-50">
        <?php include 'Header.php'; ?>
        
        <main class="bg-gray-100 min-h-screen">
            <div class="py-8 px-6 md:px-10 mx-4 md:mx-8 lg:mx-12">
                
                <?php if ($hasError): ?>
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded" role="alert">
                    <div class="flex">
                        <div class="py-1"><i class="fas fa-exclamation-circle mr-2"></i></div>
                        <div>
                            <p class="font-bold">Error</p>
                            <p class="text-sm">An error occurred while processing the queue action. Please try again.</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($isPaused): ?>
                <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-6 rounded" role="alert">
                    <div class="flex">
                        <div class="py-1"><i class="fas fa-pause-circle mr-2"></i></div>
                        <div>
                            <p class="font-bold">Queue System Paused</p>
                            <p class="text-sm">Queue operations are currently paused. Click "RESUME QUEUE" to continue.</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($isAdmin && !$counterNumber): ?>
                <div class="bg-orange-100 border-l-4 border-orange-500 text-orange-700 p-4 mb-6 rounded" role="alert">
                    <div class="flex">
                        <div class="py-1"><i class="fas fa-exclamation-triangle mr-2"></i></div>
                        <div>
                            <p class="font-bold">Warning</p>
                            <p class="text-sm">Unable to perform queue management actions. This is not a counter assigned desktop.</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="grid grid-cols-1 lg:grid-cols-10 gap-8">
                    <!-- Left Panel -->
                    <div class="lg:col-span-7 space-y-6">
                        <!-- Currently Serving Card -->
                        <div id="currentQueueCard" class="bg-white border-2 rounded-lg p-8 text-center shadow-sm" style="border-color: <?php echo $currentQueue ? ($currentQueue['queue_type'] === 'priority' ? '#DAA520' : '#003366') : '#D1D5DB'; ?>;">
                            <div id="currentQueueNumber" class="text-6xl font-bold mb-3" style="color: <?php echo $currentQueue ? ($currentQueue['queue_type'] === 'priority' ? '#DAA520' : '#003366') : '#9CA3AF'; ?>;">
                                <?php echo $currentQueue ? htmlspecialchars($currentQueue['queue_number']) : '--'; ?>
                            </div>
                            <div class="flex items-center justify-center space-x-2">
                                <div id="servingStatusDot" class="w-3 h-3 rounded-full <?php echo $currentQueue && !$isPaused ? 'bg-green-500 pulse-animation' : 'bg-gray-300'; ?>"></div>
                                <span id="servingStatusText" class="font-medium" style="color: <?php echo $currentQueue && !$isPaused ? '#28A745' : '#9CA3AF'; ?>;">
                                    <?php echo $currentQueue ? ($isPaused ? 'Queue Paused' : 'Currently Serving') : 'No Queue Serving'; ?>
                                </span>
                            </div>
                            <?php if ($currentQueue): ?>
                            <div class="mt-2 text-sm text-gray-600">
                                Counter <?php echo $currentQueue['window_number'] ?? '1'; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Student Information & Queue Details -->
                        <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                <!-- Student Information -->
                                <div>
                                    <h3 class="text-lg font-bold text-blue-800 mb-6 pb-2 border-b border-gray-200">Student Information</h3>
                                    <div class="space-y-4">
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Full Name</span>
                                            <p id="studentName" class="font-bold text-gray-800 text-base">
                                                <?php echo $currentQueueDetails ? htmlspecialchars($currentQueueDetails['student_name']) : '--'; ?>
                                            </p>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Student ID</span>
                                            <p id="studentId" class="font-bold text-gray-800 text-base">
                                                <?php echo $currentQueueDetails ? htmlspecialchars($currentQueueDetails['student_id']) : '--'; ?>
                                            </p>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Course</span>
                                            <p id="studentCourse" class="font-bold text-gray-800 text-base">
                                                <?php echo $currentQueueDetails ? htmlspecialchars($currentQueueDetails['course_program']) : '--'; ?>
                                            </p>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Year Level</span>
                                            <p id="studentYear" class="font-bold text-gray-800 text-base">
                                                <?php echo $currentQueueDetails ? htmlspecialchars($currentQueueDetails['year_level']) : '--'; ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Queue Details -->
                                <div>
                                    <h3 class="text-lg font-bold text-blue-800 mb-6 pb-2 border-b border-gray-200">Queue Details</h3>
                                    <div class="space-y-4">
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-2">Priority Type</span>
                                            <div id="priorityType">
                                                <?php if ($currentQueueDetails && $currentQueueDetails['queue_type'] === 'priority'): ?>
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-yellow-200 text-gray-800"><i class="fas fa-star mr-2 text-black"></i>Priority</span>
                                                <?php elseif ($currentQueueDetails && $currentQueueDetails['queue_type'] === 'regular'): ?>
                                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-blue-200 text-gray-800">Regular</span>
                                                <?php else: ?>
                                                <p class="font-bold text-gray-800 text-base">--</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Time Requested</span>
                                            <p id="timeRequested" class="font-bold text-gray-800 text-base">
                                                <?php 
                                                if ($currentQueueDetails) {
                                                    try {
                                                        $time = new DateTime($currentQueueDetails['created_at'], new DateTimeZone('UTC'));
                                                        $time->setTimezone(new DateTimeZone('Asia/Manila'));
                                                        echo $time->format('g:i A');
                                                    } catch (Exception $e) {
                                                        $time = new DateTime($currentQueueDetails['created_at']);
                                                        echo $time->format('g:i A');
                                                    }
                                                } else {
                                                    echo '--';
                                                }
                                                ?>
                                            </p>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 block mb-1">Total Wait Time</span>
                                            <p class="font-bold text-gray-800 text-base" id="totalWaitTime">
                                                <?php echo $currentQueueDetails ? $totalWaitTime : '--'; ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Requested Services -->
                        <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm" id="servicesContainer">
                            <?php if (empty($currentServices)): ?>
                            <h3 class="text-lg font-bold text-blue-800 mb-6">Requested Services</h3>
                            <div class="text-center py-12 text-gray-500">
                                <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                                <p class="text-lg font-medium">No services requested</p>
                                <p class="text-sm">Services will appear here when a student requests them</p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Action Buttons -->
                        <div class="grid grid-cols-2 gap-4">
                            <button onclick="callNextQueue()" 
                                    <?php echo $counterNumber ? '' : 'disabled aria-disabled="true"'; ?>
                                    class="bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-6 rounded-lg flex items-center justify-center space-x-2 shadow-md transition <?php echo $counterNumber ? '' : 'opacity-50 cursor-not-allowed hover:bg-green-600'; ?>">
                                <i class="fas fa-forward"></i>
                                <span>COMPLETE & NEXT</span>
                            </button>
                            <button id="stallQueueBtn" onclick="stallQueue()" 
                                    <?php echo $counterNumber ? '' : 'disabled aria-disabled="true"'; ?>
                                    class="bg-yellow-500 hover:bg-yellow-600 text-black font-semibold py-3 px-6 rounded-lg flex items-center justify-center space-x-2 shadow-md transition <?php echo $counterNumber ? '' : 'opacity-50 cursor-not-allowed hover:bg-yellow-500'; ?>">
                                <i class="fas fa-pause"></i>
                                <span>MARK AS STALLED</span>
                            </button>
                            <button id="skipQueueBtn" onclick="skipQueue()" 
                                    <?php echo $counterNumber ? '' : 'disabled aria-disabled="true"'; ?>
                                    class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-3 px-6 rounded-lg flex items-center justify-center space-x-2 shadow-md transition <?php echo $counterNumber ? '' : 'opacity-50 cursor-not-allowed hover:bg-blue-900'; ?>">
                                <i class="fas fa-step-forward"></i>
                                <span>SKIP QUEUE</span>
                            </button>
                            <button onclick="togglePauseResume()" 
                                    class="bg-white border-2 font-semibold py-3 px-6 rounded-lg flex items-center justify-center space-x-2 transition text-black hover:bg-gray-50"
                                    style="border-color: #FFDD00; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);">
                                <i class="fas <?php echo $isPaused ? 'fa-play' : 'fa-pause'; ?>" id="pauseResumeIcon"></i>
                                <span id="pauseResumeText"><?php echo $isPaused ? 'RESUME QUEUE' : 'PAUSE QUEUE'; ?></span>
                            </button>
                        </div>
                    </div>

                    <!-- Right Panel - Queue Lists -->
                    <div class="lg:col-span-3">
                        <!-- Queue List -->
                        <div class="bg-white border border-gray-200 rounded-lg mb-0">
                            <div class="flex justify-between items-center px-5 py-3 border-b border-gray-200">
                                <h3 class="text-lg font-bold text-blue-900">Queue List</h3>
                                <div class="bg-blue-900 text-white rounded-full w-8 h-8 flex items-center justify-center text-xs font-semibold" id="queue-total-count">-</div>
                            </div>
                            
                            <!-- Active Queue -->
                            <div class="border-b border-gray-200">
                                <button class="group flex justify-between items-center w-full px-5 py-3 bg-blue-50 focus:outline-none" onclick="toggleQueueSection('activeQueue')">
                                    <div class="flex items-center space-x-2">
                                        <i class="fas fa-users text-blue-600 w-4 h-4"></i>
                                        <h4 class="font-semibold text-blue-900 text-sm">Active Queue</h4>
                                        <div class="bg-blue-900 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-semibold" id="queue-active-count">-</div>
                                    </div>
                                    <i class="fas fa-chevron-down text-blue-900 w-4 h-4 transition-transform" id="activeQueue-arrow"></i>
                                </button>
                                <div id="activeQueue-content" class="divide-y divide-gray-200">
                                    <!-- Loading placeholder -->
                                    <div class="px-5 py-8 text-center text-gray-400">
                                        <i class="fas fa-spinner fa-spin text-2xl mb-2"></i>
                                        <p class="text-sm">Loading...</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Stalled Queue -->
                            <div class="border-b border-gray-200">
                                <button class="group flex justify-between items-center w-full px-5 py-3 bg-yellow-50 focus:outline-none" onclick="toggleQueueSection('stalledQueue')">
                                    <div class="flex items-center space-x-2">
                                        <i class="fas fa-exclamation-triangle text-yellow-500 w-4 h-4"></i>
                                        <h4 class="font-semibold text-yellow-600 text-sm">Stalled Queue</h4>
                                        <div class="bg-yellow-400 text-yellow-900 rounded-full w-6 h-6 flex items-center justify-center text-xs font-semibold" id="queue-stalled-count">-</div>
                                    </div>
                                    <i class="fas fa-chevron-down text-yellow-600 w-4 h-4 transition-transform" id="stalledQueue-arrow"></i>
                                </button>
                                <div id="stalledQueue-content" class="divide-y divide-gray-200 hidden">
                                    <!-- Loading placeholder -->
                                    <div class="px-5 py-8 text-center text-gray-400">
                                        <i class="fas fa-spinner fa-spin text-2xl mb-2"></i>
                                        <p class="text-sm">Loading...</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Skipped Queue -->
                            <div class="border-b-0">
                                <button class="group flex justify-between items-center w-full px-5 py-3 bg-red-50 focus:outline-none" onclick="toggleQueueSection('skippedQueue')">
                                    <div class="flex items-center space-x-2">
                                        <i class="fas fa-times-circle text-red-600 w-4 h-4"></i>
                                        <h4 class="font-semibold text-red-600 text-sm">Skipped Queue</h4>
                                        <div class="bg-red-500 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-semibold" id="queue-skipped-count">-</div>
                                    </div>
                                    <i class="fas fa-chevron-down text-red-600 w-4 h-4 transition-transform" id="skippedQueue-arrow"></i>
                                </button>
                                <div id="skippedQueue-content" class="divide-y divide-gray-200 hidden">
                                    <!-- Loading placeholder -->
                                    <div class="px-5 py-8 text-center text-gray-400">
                                        <i class="fas fa-spinner fa-spin text-2xl mb-2"></i>
                                        <p class="text-sm">Loading...</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Today's Transaction Status -->
                        <div class="bg-white border border-gray-200 rounded-lg p-6 border-t-0 rounded-t-none" style="background-color: #DBEAFE;">
                            <h3 class="text-lg font-semibold mb-4" style="color: #003366;">Today's Transaction Status</h3>
                            <div class="grid grid-cols-2 gap-4">
                                <!-- Average Service Time -->
                                <div class="text-center p-4 bg-white rounded-lg shadow-sm">
                                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full mb-3" style="background-color: #003366; box-shadow: 0 0 0 8px #EFF6FF;">
                                        <i class="fas fa-clock text-white text-sm"></i>
                                    </div>
                                    <p class="text-3xl font-bold mb-1" style="color: #003366;" id="avgServiceTime"><?php echo $avgServiceTime; ?> min</p>
                                    <p class="text-base" style="color: #4B5563;">Avg Service Time</p>
                                </div>
                                <!-- Completed -->
                                <div class="text-center p-4 bg-white rounded-lg shadow-sm">
                                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full mb-3" style="background-color: #28A745; box-shadow: 0 0 0 8px #DCFCE7;">
                                        <i class="fas fa-check text-white text-sm"></i>
                                    </div>
                                    <p class="text-3xl font-bold mb-1" style="color: #003366;" id="completedCount"><?php echo $completedCount; ?></p>
                                    <p class="text-base" style="color: #4B5563;">Completed</p>
                                </div>
                                <!-- Stalled -->
                                <div class="text-center p-4 bg-white rounded-lg shadow-sm">
                                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full mb-3" style="background-color: #FFD700; box-shadow: 0 0 0 8px rgba(255, 215, 0, 0.1);">
                                        <i class="fas fa-pause text-white text-sm"></i>
                                    </div>
                                    <p class="text-3xl font-bold mb-1" style="color: #003366;" id="stalledCount"><?php echo count($stalledQueues); ?></p>
                                    <p class="text-base" style="color: #4B5563;">Stalled</p>
                                </div>
                                <!-- Cancelled -->
                                <div class="text-center p-4 bg-white rounded-lg shadow-sm">
                                    <div class="inline-flex items-center justify-center w-8 h-8 rounded-full mb-3" style="background-color: #DC3545; box-shadow: 0 0 0 8px #FEE2E2;">
                                        <i class="fas fa-times text-white text-sm"></i>
                                    </div>
                                    <p class="text-3xl font-bold mb-1" style="color: #003366;" id="cancelledCount"><?php echo count($skippedQueues); ?></p>
                                    <p class="text-base" style="color: #4B5563;">Cancelled</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        
        <?php include '../../Footer.php'; ?>
        
        <!-- Queue Limit Modal -->
        <?php include 'queue_limit_modal.php'; ?>
        
        <script>
        let currentQueueId = <?php echo $currentQueue ? $currentQueue['id'] : 'null'; ?>;
        let isPaused = <?php echo $isPaused ? 'true' : 'false'; ?>;
        let queueCreatedAt = <?php echo $currentQueueDetails ? "'" . $currentQueueDetails['created_at'] . "'" : 'null'; ?>;
        let counterNumber = <?php echo $counterNumber ? $counterNumber : 'null'; ?>;
        let isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
        let waitingQueuesData = [];
        
        // Check if admin can perform action (only pause is allowed for admins without counter)
        function canAdminPerformAction(action) {
            if (isAdmin && !counterNumber && action !== 'toggle_pause') {
                // Warning is already displayed on the page, just prevent the action
                return false;
            }
            return true;
        }
        
        // Toggle queue section
        function toggleQueueSection(sectionId) {
            const content = document.getElementById(sectionId + '-content');
            const arrow = document.getElementById(sectionId + '-arrow');
            
            if (content.classList.contains('hidden')) {
                content.classList.remove('hidden');
                arrow.style.transform = 'rotate(180deg)';
            } else {
                content.classList.add('hidden');
                arrow.style.transform = 'rotate(0deg)';
            }
        }
        
        // Update total wait time every second
        function updateTotalWaitTime() {
            if (queueCreatedAt) {
                const createdAt = new Date(queueCreatedAt);
                const now = new Date();
                const diffMs = now - createdAt;
                
                const hours = Math.floor(diffMs / (1000 * 60 * 60));
                const minutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((diffMs % (1000 * 60)) / 1000);
                
                let timeString = '';
                if (hours > 0) {
                    timeString = `${hours}h ${minutes}m ${seconds}s`;
                } else if (minutes > 0) {
                    timeString = `${minutes}m ${seconds}s`;
                } else {
                    timeString = `${seconds}s`;
                }
                
                document.getElementById('totalWaitTime').textContent = timeString;
            }
        }
        
        // Helper function to convert service code to display name
        function getServiceDisplayName(serviceCode) {
            // Check if service has a reason in parentheses (e.g., "uniform-exemption (Pregnant Women)")
            if (serviceCode.includes('uniform-exemption (')) {
                const match = serviceCode.match(/uniform-exemption \(([^)]+)\)/);
                if (match) {
                    return 'Uniform Exemption (' + match[1] + ')';
                }
            }
            
            const serviceMap = {
                'good-moral': 'Good Moral Certificate',
                'insurance-payment': 'Insurance Payment',
                'approval-letter': 'Approval Letter',
                'temporary-gate-pass': 'Temporary Gate Pass',
                'certificate-request': 'Certificate Request',
                'transcript-of-records': 'Transcript of Records',
                'uniform-exemption': 'Uniform Exemption'
            };
            return serviceMap[serviceCode] || serviceCode;
        }
        
        // Helper function to get required documents based on service
        function getRequiredDocuments(service) {
            // Check if it's a uniform exemption service and extract the reason
            if (service.includes('uniform-exemption')) {
                const baseDoc = 'Valid Student ID/Official Study Load';
                
                // Extract the reason from the service name
                const match = service.match(/uniform-exemption \(([^)]+)\)/);
                if (match) {
                    const reason = match[1];
                    
                    // Map reasons to their specific requirements
                    if (reason.includes('Pregnant')) {
                        return [baseDoc, 'Pregnancy Test/Medical Certificate'];
                    } else if (reason.includes('Married')) {
                        return [baseDoc, 'Marriage Contract'];
                    } else if (reason.includes('Employed')) {
                        return [baseDoc, 'Current Certificate of Employment'];
                    } else if (reason.includes('35 y.o')) {
                        return [baseDoc, 'Birth Certificate'];
                    } else if (reason.includes('Cross-enrollees')) {
                        return [baseDoc, 'Permit to cross-enroll'];
                    } else if (reason.includes('Second coursers')) {
                        return [baseDoc, 'Previous TOR/Diploma'];
                    } else if (reason.includes('Special Cases')) {
                        return [baseDoc, '2 1x1 picture', 'Request Letter'];
                    }
                }
                
                // Default for uniform exemption without specific reason
                return [baseDoc, 'Supporting Document'];
            }
            
            const documentMap = {
                'Good Moral Certificate': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt', '2x2 ID Picture'],
                'good-moral': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt', '2x2 ID Picture'],
                'Insurance Payment': ['Valid Student ID', 'Payment Receipt'],
                'insurance-payment': ['Valid Student ID', 'Payment Receipt'],
                'Approval Letter': ['Valid Student ID', 'Certificate of Registration'],
                'approval-letter': ['Valid Student ID', 'Certificate of Registration'],
                'Temporary Gate Pass': ['Valid Student ID', 'ID Picture'],
                'temporary-gate-pass': ['Valid Student ID', 'ID Picture'],
                'Certificate Request': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt'],
                'certificate-request': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt'],
                'Transcript of Records': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt', 'Clearance'],
                'transcript-of-records': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt', 'Clearance'],
                'default': ['Valid Student ID', 'Certificate of Registration', 'Payment Receipt']
            };
            return documentMap[service] || documentMap['default'];
        }
        
        // Toggle service details visibility
        function toggleServiceDetails(serviceId) {
            const details = document.getElementById(serviceId + '-details');
            const arrow = document.getElementById(serviceId + '-arrow');
            
            if (details && arrow) {
                if (details.style.display === 'none') {
                    details.style.display = 'block';
                    arrow.style.transform = 'rotate(180deg)';
                } else {
                    details.style.display = 'none';
                    arrow.style.transform = 'rotate(0deg)';
                }
            }
        }
        
        // Toggle all documents for a service
        function toggleAllDocuments(serviceId, documentCount) {
            const mainCheckbox = document.getElementById(serviceId + '-checkbox');
            const isChecked = mainCheckbox.checked;
            
            for (let i = 0; i < documentCount; i++) {
                const docCheckbox = document.getElementById(serviceId + '-doc-' + i);
                if (docCheckbox) {
                    docCheckbox.checked = isChecked;
                }
            }
            
            updateDocumentVerification(serviceId, documentCount);
        }
        
        // Update document verification status
        function updateDocumentVerification(serviceId, documentCount) {
            let checkedCount = 0;
            
            for (let i = 0; i < documentCount; i++) {
                const docCheckbox = document.getElementById(serviceId + '-doc-' + i);
                if (docCheckbox && docCheckbox.checked) {
                    checkedCount++;
                }
            }
            
            const countElement = document.getElementById(serviceId + '-count');
            const verificationBox = document.getElementById(serviceId + '-verification');
            const mainCheckbox = document.getElementById(serviceId + '-checkbox');
            
            if (countElement) {
                countElement.textContent = checkedCount + ' of ' + documentCount + ' documents verified';
            }
            
            if (verificationBox) {
                if (checkedCount === documentCount) {
                    verificationBox.className = 'mt-3 border-l-4 border-green-500 bg-green-50 px-3 py-2 rounded';
                    if (mainCheckbox) {
                        mainCheckbox.checked = true;
                    }
                } else {
                    verificationBox.className = 'mt-3 border-l-4 border-gray-400 bg-gray-50 px-3 py-2 rounded';
                    if (mainCheckbox) {
                        mainCheckbox.checked = false;
                    }
                }
            }
        }
        
        // Check if all services are completed
        function areAllServicesCompleted() {
            if (!currentQueueId) return true; // No queue, allow action
            
            const serviceCheckboxes = document.querySelectorAll('#servicesContainer input[id$="-checkbox"]');
            if (serviceCheckboxes.length === 0) return true; // No services, allow action
            
            let uncompleted = [];
            serviceCheckboxes.forEach(checkbox => {
                if (!checkbox.checked) {
                    const label = document.querySelector(`label[for="${checkbox.id}"]`);
                    if (label) {
                        uncompleted.push(label.textContent);
                    }
                }
            });
            
            if (uncompleted.length > 0) {
                alert('Cannot complete queue. The following services have not been fully verified:\n\n' + 
                    uncompleted.map((s, i) => `${i + 1}. ${s}`).join('\n') + 
                    '\n\nPlease check all required documents before completing.');
                return false;
            }
            
            return true;
        }
        
    // Complete queue and move to next
    function callNextQueue() {
        if (!canAdminPerformAction('complete')) {
            return;
        }
        
        if (!counterNumber) {
            alert('No counter assigned to this PC. Queue management is disabled.');
            return;
        }
        
        if (isPaused) {
            alert('Queue system is paused. Please resume first.');
            return;
        }

        // Validate all services are completed before proceeding
        if (currentQueueId && !areAllServicesCompleted()) {
            return; // Stop if validation fails
        }

        if (currentQueueId) {
            performQueueAction('complete', currentQueueId);
        } else {
            performQueueAction('next', null);
        }
    }    // Stall queue
    function stallQueue() {
        if (!canAdminPerformAction('stall')) {
            return;
        }
        
        if (!counterNumber) {
            alert('No counter assigned to this PC. Queue management is disabled.');
            return;
        }
        
        if (isPaused) {
            alert('Queue system is paused. Please resume first.');
            return;
        }

        if (!currentQueueId) {
            alert('No queue is currently being served');
            return;
        }            // Save any unsaved special notes first
            saveUnsavedSpecialNotes(currentQueueId).then(() => {
                performQueueAction('stall', currentQueueId);
            });
        }
        
    // Skip queue
    function skipQueue() {
        if (!canAdminPerformAction('skip')) {
            return;
        }
        
        if (!counterNumber) {
            alert('No counter assigned to this PC. Queue management is disabled.');
            return;
        }
        
        if (isPaused) {
            alert('Queue system is paused. Please resume first.');
            return;
        }

        if (!currentQueueId) {
            alert('No queue is currently being served');
            return;
        }            // Save any unsaved special notes first
            saveUnsavedSpecialNotes(currentQueueId).then(() => {
                performQueueAction('skip', currentQueueId);
            });
        }
        
    // Toggle pause/resume functionality
    function togglePauseResume() {
        // Allow toggling pause even without a counter assignment (admin global control)
        performQueueAction('toggle_pause', null);
    }
    // Resume stalled queue
    function resumeQueue(queueId) {
        if (!canAdminPerformAction('resume')) {
            return;
        }
        
        if (!counterNumber) {
            alert('No counter assigned to this PC. Queue management is disabled.');
            return;
        }
        
        if (isPaused) {
            alert('Queue system is paused. Please resume first.');
            return;
        }            // Check if there's a current serving queue
            if (currentQueueId) {
                // Validate all services are completed before resuming another queue
                if (!areAllServicesCompleted()) {
                    alert('Cannot resume queue. Please complete all service requirements for the currently serving queue first.');
                    return; // Stop if validation fails
                }
            }

            performQueueAction('resume', queueId);
        }
        
        // Helper function to save any unsaved special notes
        function saveUnsavedSpecialNotes(queueId) {
            return new Promise((resolve) => {
                // Find all special note textareas
                const textareas = document.querySelectorAll('textarea[id$="-specialInput"]');
                const savePromises = [];
                
                textareas.forEach(textarea => {
                    const noteText = textarea.value.trim();
                    if (noteText) {
                        const serviceCode = textarea.getAttribute('data-service-code');
                        if (serviceCode) {
                            // Save the note for this specific service
                            const formData = new FormData();
                            formData.append('action', 'add_special_note');
                            formData.append('queue_id', queueId);
                            formData.append('service_code', serviceCode);
                            formData.append('note', noteText);
                            
                            const savePromise = fetch('queue_api.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    // Clear the textarea
                                    textarea.value = '';
                                }
                            })
                            .catch(error => {
                                console.error('Error saving note:', error);
                            });
                            
                            savePromises.push(savePromise);
                        }
                    }
                });
                
                // Wait for all saves to complete
                Promise.all(savePromises).then(() => {
                    resolve();
                }).catch(() => {
                    resolve(); // Continue even if some saves fail
                });
            });
        }
        
        // Add special note to queue via API
        function addSpecialNoteToQueue(serviceId, queueId, serviceCode) {
            const input = document.getElementById(serviceId + '-specialInput');
            const serviceNotesContainer = document.getElementById(serviceId + '-serviceNotes');
            
            if (!input || !input.value.trim()) {
                alert('Please enter a special note before adding.');
                return;
            }
            
            if (!serviceCode) {
                // Try to get service code from data attribute
                serviceCode = input.getAttribute('data-service-code');
                if (!serviceCode) {
                    alert('Service code not found.');
                    return;
                }
            }
            
            const noteText = input.value.trim();
            
            // Send note to API
            const formData = new FormData();
            formData.append('action', 'add_special_note');
            formData.append('queue_id', queueId);
            formData.append('service_code', serviceCode);
            formData.append('note', noteText);
            
            fetch('queue_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update Service Notes display
                    if (serviceNotesContainer) {
                        const emptyState = serviceNotesContainer.querySelector('.text-gray-400.italic.text-center');
                        if (emptyState) {
                            emptyState.remove();
                        }
                        
                        // Display the updated notes
                        const notes = data.notes || noteText;
                        serviceNotesContainer.innerHTML = `<p class="text-sm text-gray-700 whitespace-pre-wrap">${notes.replace(/\n/g, '<br>')}</p>`;
                    }
                    
                    // Clear input
                    input.value = '';
                } else {
                    alert('Error: ' + (data.error || 'Failed to add note'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to add note. Please try again.');
            });
        }
        
        // Generic function to perform queue actions via AJAX
    function performQueueAction(action, queueId) {
        // Prepare the request
        const formData = new FormData();
        formData.append('action', action);  // ALWAYS append action
        if (queueId) {
            formData.append('queue_id', queueId);
        }
        
        // Perform AJAX request (always use POST for actions)
        fetch('queue_api.php', {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Success - update the page data
                    if (action === 'toggle_pause') {
                        // For pause/resume, reload the page to update the session state
                        location.reload();
                    } else {
                        loadQueueData();
                    }
                } else {
                    // Error - show alert
                    if (!window.isLoggingOut) {
                        alert('Error: ' + (data.error || 'Unknown error occurred'));
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                if (!window.isLoggingOut) {
                    alert('Error performing queue action. Please try again.');
                }
            });
    }

    // Update pause banner visibility and button text
    function updatePauseBanner() {
        const pauseBanner = document.querySelector('.bg-yellow-100.border-l-4.border-yellow-500');
        const pauseResumeIcon = document.getElementById('pauseResumeIcon');
        const pauseResumeText = document.getElementById('pauseResumeText');
        const servingStatusText = document.getElementById('servingStatusText');
        const servingStatusDot = document.getElementById('servingStatusDot');
        
        if (pauseBanner) {
            pauseBanner.style.display = isPaused ? 'block' : 'none';
        }
        
        if (pauseResumeIcon) {
            pauseResumeIcon.className = isPaused ? 'fas fa-play' : 'fas fa-pause';
        }
        
        if (pauseResumeText) {
            pauseResumeText.textContent = isPaused ? 'RESUME QUEUE' : 'PAUSE QUEUE';
        }
        
        // Update serving status when paused
        if (currentQueueId && isPaused) {
            if (servingStatusText) {
                servingStatusText.textContent = 'Queue Paused';
                servingStatusText.style.color = '#9CA3AF';
            }
            if (servingStatusDot) {
                servingStatusDot.className = 'w-3 h-3 rounded-full bg-gray-300';
            }
        }
    }
    
    // Refresh only the queue list (for new queues) without affecting currently serving section
    function refreshQueueListOnly() {
        fetch('queue_api.php?action=get_queue_list')
            .then(response => {
                if (response.status === 401) {
                    console.warn('Unauthorized (401) from queue_api.php');
                    return null;
                }
                return response.json();
            })
            .then(data => {
                if (data && data.success) {
                    // Only update queue lists, don't touch currently serving section
                    updateQueueList(data.waitingQueues || [], data.stalledQueues || [], data.skippedQueues || []);
                }
            })
            .catch(error => {
                console.error('Error refreshing queue list:', error);
            });
    }

    // Load queue data from backend using queue_api.php
    function loadQueueData() {
        fetch('queue_api.php?action=get_current_queue')
            .then(response => {
                // If unauthorized (401), just load empty data
                if (response.status === 401) {
                    console.warn('Unauthorized (401) from queue_api.php, loading empty queue data');
                    loadEmptyData();
                    return null;
                }
                return response.json();
            })
            .then(data => {
                if (data && data.success) {
                    // Update pause state
                    if (data.paused !== undefined) {
                        isPaused = !!data.paused;
                        updatePauseBanner();
                    }
                    // Always call updateCurrentQueue, even if currentQueue is null
                    updateCurrentQueue(data.currentQueue || null);
                    updateQueueList(data.waitingQueues || [], data.stalledQueues || [], data.skippedQueues || []);
                    updateStatistics(data.statistics);
                } else {
                    loadEmptyData();
                }
            })
            .catch(error => {
                console.error('Error loading queue data:', error);
                loadEmptyData();
            });
    }

    // Load empty data when no backend connection
    function loadEmptyData() {
        const emptyData = {
            currentQueue: null,
            queueList: [],
            statistics: {
                avgServiceTime: "--",
                completed: 0,
                stalled: 0,
                cancelled: 0
            }
        };
        
        updateCurrentQueue(emptyData.currentQueue);
        updateQueueList(emptyData.queueList, [], []);
        updateStatistics(emptyData.statistics);
    }

    // Update current queue display
    function updateCurrentQueue(queue) {
        const queueCard = document.getElementById('currentQueueCard');
        const queueNumberElement = document.getElementById('currentQueueNumber');
        const servingStatusText = document.getElementById('servingStatusText');
        const servingStatusDot = document.getElementById('servingStatusDot');
        
        // Check if queue exists and has valid data
        if (queue && queue.id && queue.queue_number) {
            currentQueueId = queue.id;
            queueCreatedAt = queue.created_at;
            
            // Update queue number display and colors based on queue type
            if (queueNumberElement) {
                queueNumberElement.textContent = queue.queue_number || '--';
                queueNumberElement.className = 'text-6xl font-bold mb-3';
                // Set color based on queue type
                if (queue.queue_type === 'priority') {
                    queueNumberElement.style.color = '#DAA520';
                } else {
                    queueNumberElement.style.color = '#003366';
                }
            }
            
            // Update card border color based on queue type
            if (queueCard) {
                if (queue.queue_type === 'priority') {
                    queueCard.style.borderColor = '#DAA520';
                } else {
                    queueCard.style.borderColor = '#003366';
                }
            }
            
            // Update serving status text and dot
            if (servingStatusText) {
                if (isPaused) {
                    servingStatusText.textContent = 'Queue Paused';
                    servingStatusText.style.color = '#9CA3AF';
                } else {
                    servingStatusText.textContent = 'Currently Serving';
                    servingStatusText.style.color = '#28A745';
                }
            }
            if (servingStatusDot) {
                if (isPaused) {
                    servingStatusDot.className = 'w-3 h-3 rounded-full bg-gray-300';
                } else {
                    servingStatusDot.className = 'w-3 h-3 rounded-full bg-green-500 pulse-animation';
                }
            }
            
            // Update student information
            document.getElementById('studentName').textContent = queue.student_name || '--';
            document.getElementById('studentId').textContent = queue.student_id || '--';
            document.getElementById('studentCourse').textContent = queue.course_program || '--';
            document.getElementById('studentYear').textContent = queue.year_level || '--';
            document.getElementById('timeRequested').textContent = queue.time_requested || '--';
            
            // Update priority type
            const priorityType = document.getElementById('priorityType');
            if (priorityType) {
                if (queue.queue_type === 'priority') {
                    priorityType.innerHTML = '<span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-yellow-200 text-gray-800"><i class="fas fa-star mr-2 text-black"></i>Priority</span>';
                } else {
                    priorityType.innerHTML = '<span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-gray-200 text-gray-800">Regular</span>';
                }
            }
            
            // Update services with checkboxes
            const servicesContainer = document.getElementById('servicesContainer');
            
            // Handle both array and string formats
            let servicesList = [];
            if (queue.services) {
                if (Array.isArray(queue.services)) {
                    servicesList = queue.services.filter(s => s && s.trim().length > 0);
                } else if (typeof queue.services === 'string' && queue.services.trim().length > 0) {
                    servicesList = queue.services.split(',').map(s => s.trim()).filter(s => s.length > 0);
                }
            }
            
            if (servicesContainer && servicesList.length > 0) {
                // Get service notes for each service
                const serviceNotesMap = queue.service_notes_map || {};
                
                servicesContainer.innerHTML = `
                    <h3 class="text-lg font-bold text-blue-800 mb-6">Requested Services</h3>
                    ${servicesList.map((serviceCode, index) => {
                        const serviceId = 'service-' + index;
                        const serviceCodeTrimmed = serviceCode.trim();
                        const serviceName = getServiceDisplayName(serviceCodeTrimmed);
                        const documents = getRequiredDocuments(serviceCodeTrimmed);
                        // Get notes for this specific service
                        const serviceNote = serviceNotesMap[serviceCodeTrimmed] || '';
                        return `
                        <div class="border border-gray-200 rounded-lg mb-3">
                            <div class="flex items-center justify-between p-4 cursor-pointer hover:bg-gray-50" onclick="toggleServiceDetails('${serviceId}')">
                                <div class="flex items-center space-x-3">
                                    <input type="checkbox" id="${serviceId}-checkbox" class="w-5 h-5 text-gray-400 rounded border-2 border-gray-300" onclick="event.stopPropagation(); toggleAllDocuments('${serviceId}', ${documents.length});" onchange="toggleAllDocuments('${serviceId}', ${documents.length});">
                                    <label for="${serviceId}-checkbox" class="font-semibold text-gray-800 cursor-pointer" onclick="event.stopPropagation();">${serviceName}</label>
                                </div>
                                <i class="fas fa-chevron-down text-gray-600 transition-transform" id="${serviceId}-arrow"></i>
                            </div>
                            <div id="${serviceId}-details" class="px-4 pb-4 border-t border-gray-200" style="display: block;">
                                <p class="text-sm text-gray-600 mb-3 font-semibold mt-4">Required Documents</p>
                                ${documents.map((doc, docIndex) => `
                                    <div class="flex items-center space-x-2 mb-2">
                                        <input type="checkbox" id="${serviceId}-doc-${docIndex}" class="w-4 h-4 text-blue-600 rounded border-2 border-gray-300" onchange="updateDocumentVerification('${serviceId}', ${documents.length})">
                                        <label for="${serviceId}-doc-${docIndex}" class="text-sm text-gray-700">${doc}</label>
                                    </div>
                                `).join('')}
                                <div class="mt-3 border-l-4 border-gray-400 bg-gray-50 px-3 py-2 rounded" id="${serviceId}-verification">
                                    <p class="text-xs text-gray-600 font-medium flex items-center">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        <span id="${serviceId}-count">0 of ${documents.length} documents verified</span>
                                    </p>
                                </div>
                                
                                <!-- Service Notes Section -->
                                <div class="mt-6">
                                    <h4 class="text-sm font-bold text-blue-800 mb-2">Service Notes</h4>
                                    <div id="${serviceId}-serviceNotes" class="bg-gray-50 rounded-lg p-3 min-h-[50px]">
                                        ${queue.status === 'waiting' ? '<p class="text-gray-400 italic text-center text-sm">No service notes yet</p>' : (serviceNote && serviceNote.trim() ? `<p class="text-sm text-gray-700 whitespace-pre-wrap">${serviceNote.replace(/\n/g, '<br>')}</p>` : '<p class="text-gray-400 italic text-center text-sm">No service notes yet</p>')}
                                    </div>
                                </div>
                                
                                <!-- Special Notes Section -->
                                <div class="mt-6">
                                    <div class="flex items-center mb-2">
                                        <i class="fas fa-exclamation-circle text-yellow-500 mr-2"></i>
                                        <h4 class="text-sm font-bold text-blue-800">Special Notes</h4>
                                    </div>
                                    <textarea id="${serviceId}-specialInput" data-service-code="${serviceCodeTrimmed}" class="w-full border border-gray-300 rounded-lg p-3 text-sm text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent resize-none" rows="3" placeholder="Student needs to submit additional documents for verification."></textarea>
                                    <button onclick="addSpecialNoteToQueue('${serviceId}', ${queue.id}, '${serviceCodeTrimmed}')" class="mt-2 border-2 border-dashed border-blue-600 text-blue-600 bg-white font-semibold py-2 px-4 rounded-lg flex items-center justify-center gap-2 hover:bg-blue-50 transition">
                                        <i class="fas fa-plus"></i>
                                        Add Note
                                    </button>
                                </div>
                            </div>
                        </div>
                        `;
                    }).join('')}
                `;
            } else if (servicesContainer) {
                servicesContainer.innerHTML = `
                    <h3 class="text-lg font-bold text-blue-800 mb-6">Requested Services</h3>
                    <div class="text-center py-12 text-gray-500">
                        <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                        <p class="text-lg font-medium">No services requested</p>
                        <p class="text-sm">Services will appear here when a student requests them</p>
                    </div>
                `;
            }
        } else {
            // Clear display - no queue is being served
            currentQueueId = null;
            queueCreatedAt = null;
            
            // Update queue number to grey when no queue
            if (queueNumberElement) {
                queueNumberElement.textContent = '--';
                queueNumberElement.className = 'text-6xl font-bold mb-3';
                queueNumberElement.style.color = '#9CA3AF';
            }
            
            // Update card border to grey when no queue
            if (queueCard) {
                queueCard.style.borderColor = '#D1D5DB';
            }
            
            // Update serving status text to "No Queue Serving" with grey color
            if (servingStatusText) {
                servingStatusText.textContent = 'No Queue Serving';
                servingStatusText.style.color = '#9CA3AF';
            }
            
            // Update dot to grey when no queue
            if (servingStatusDot) {
                servingStatusDot.className = 'w-3 h-3 rounded-full bg-gray-300';
            }
            
            // Clear all student information and queue details
            const studentNameEl = document.getElementById('studentName');
            const studentIdEl = document.getElementById('studentId');
            const studentCourseEl = document.getElementById('studentCourse');
            const studentYearEl = document.getElementById('studentYear');
            const timeRequestedEl = document.getElementById('timeRequested');
            const totalWaitTimeEl = document.getElementById('totalWaitTime');
            const priorityTypeEl = document.getElementById('priorityType');
            
            if (studentNameEl) studentNameEl.textContent = '--';
            if (studentIdEl) studentIdEl.textContent = '--';
            if (studentCourseEl) studentCourseEl.textContent = '--';
            if (studentYearEl) studentYearEl.textContent = '--';
            if (timeRequestedEl) timeRequestedEl.textContent = '--';
            if (totalWaitTimeEl) totalWaitTimeEl.textContent = '--';
            
            // Show -- in priority type when no queue
            if (priorityTypeEl) {
                priorityTypeEl.innerHTML = '<p class="font-bold text-gray-800 text-base">--</p>';
            }
            
            // Clear services
            const servicesContainer = document.getElementById('servicesContainer');
            if (servicesContainer) {
                servicesContainer.innerHTML = `
                    <h3 class="text-lg font-bold text-blue-800 mb-6">Requested Services</h3>
                    <div class="text-center py-12 text-gray-500">
                        <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                        <p class="text-lg font-medium">No services requested</p>
                        <p class="text-sm">Services will appear here when a student requests them</p>
                    </div>
                `;
            }
        }
    }

    // Update queue list
    function updateQueueList(waitingQueues, stalledQueues, skippedQueues) {
        // Store waiting queues data for validation
        waitingQueuesData = waitingQueues || [];
        
        // Update counts
        const totalCount = document.querySelector('.bg-blue-900.text-white.rounded-full.w-8.h-8');
        const activeCount = document.querySelector('.bg-blue-900.text-white.rounded-full.w-6.h-6');
        const stalledCount = document.querySelector('.bg-yellow-400.text-yellow-900.rounded-full.w-6.h-6');
        const skippedCount = document.querySelector('.bg-red-500.text-white.rounded-full.w-6.h-6');
        
        const total = waitingQueues.length + stalledQueues.length + skippedQueues.length;
        if (totalCount) totalCount.textContent = total;
        if (activeCount) activeCount.textContent = waitingQueues.length;
        if (stalledCount) stalledCount.textContent = stalledQueues.length;
        if (skippedCount) skippedCount.textContent = skippedQueues.length;
        
        // Update active queue content
        updateActiveQueue(waitingQueues);
        
        // Update stalled queue content
        updateStalledQueue(stalledQueues);
        
        // Update skipped queue content
        updateSkippedQueue(skippedQueues);
    }

    // Update statistics
    function updateStatistics(stats) {
        const avgServiceTimeEl = document.getElementById('avgServiceTime');
        const completedCountEl = document.getElementById('completedCount');
        const stalledCountEl = document.getElementById('stalledCount');
        const cancelledCountEl = document.getElementById('cancelledCount');
        
        if (avgServiceTimeEl) {
            const avgTime = stats.avgServiceTime;
            if (avgTime === null || avgTime === undefined || avgTime === 0) {
                avgServiceTimeEl.textContent = '--';
            } else {
                avgServiceTimeEl.textContent = avgTime + ' min';
            }
        }
        if (completedCountEl) {
            completedCountEl.textContent = stats.completed || 0;
        }
        if (stalledCountEl) {
            stalledCountEl.textContent = stats.stalled || 0;
        }
        if (cancelledCountEl) {
            cancelledCountEl.textContent = stats.cancelled || 0;
        }
    }

        
        // Update active queue list (copied from Working version format)
        function updateActiveQueue(queues) {
            const activeQueueContent = document.getElementById('activeQueue-content');
            
            if (queues.length === 0) {
                activeQueueContent.innerHTML = '<div class="px-5 py-8 text-center text-gray-500"><i class="fas fa-users text-3xl mb-2"></i><p>No active queue items</p></div>';
            } else {
                activeQueueContent.innerHTML = queues.map(q => {
                    const isPriority = q.queue_type === 'priority';
                    const priorityIcon = isPriority ? '<i class="fas fa-star text-yellow-500 mr-1"></i>' : '';
                    const queueClass = isPriority ? 'P-' : 'R-';
                    const waitMinutes = q.wait_time_minutes || 0;
                    return `
                    <div class="px-5 py-3 hover:bg-blue-50 border-l-4 ${isPriority ? 'border-yellow-400' : 'border-blue-400'}">
                        <div class="flex items-start justify-between mb-2">
                            <div class="flex-1">
                                <div class="flex items-center mb-1">
                                    ${priorityIcon}
                                    <span class="font-bold text-gray-900">${queueClass}${q.queue_number.replace(/[PR]-/, '')}</span>
                                </div>
                                <div class="text-sm text-gray-700 font-medium">${q.student_name}</div>
                                <div class="text-xs text-gray-500">${q.course_program || ''}</div>
                            </div>
                            <div class="text-right">
                                <div class="flex items-center text-xs text-blue-600 font-medium">
                                    <i class="far fa-clock mr-1"></i>
                                    ${waitMinutes} min
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center text-xs text-gray-600">
                            <i class="fas fa-circle text-green-500 mr-1" style="font-size: 6px;"></i>
                            Waiting in queue
                        </div>
                    </div>
                    `;
                }).join('');
            }
        }
        
        // Update stalled queue list (copied from Working version format)
        function updateStalledQueue(queues) {
            const stalledQueueContent = document.getElementById('stalledQueue-content');
            
            if (queues.length === 0) {
                stalledQueueContent.innerHTML = '<div class="px-5 py-8 text-center text-gray-500"><i class="fas fa-exclamation-triangle text-3xl mb-2"></i><p>No stalled queue items</p></div>';
            } else {
                stalledQueueContent.innerHTML = queues.map(q => {
                    const serviceCode = q.services ? q.services.split(', ')[0] : 'Service';
                    const services = getServiceDisplayName(serviceCode.trim());
                    const waitMinutes = q.wait_time_minutes || 0;
                    return `
                    <div class="px-5 py-3 hover:bg-yellow-50 border-l-4 border-yellow-400">
                        <div class="flex items-start justify-between mb-2">
                            <div class="flex-1">
                                <div class="font-bold text-gray-900 mb-1">${q.queue_number}</div>
                                <div class="text-sm text-gray-700 font-medium">${q.student_name}</div>
                                <div class="text-xs text-gray-600">${services}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs text-red-600 font-medium">
                                    <i class="far fa-clock mr-1"></i>
                                    ${waitMinutes} min
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center text-xs text-yellow-600">
                                <i class="fas fa-exclamation-circle mr-1"></i>
                                Missing Documents
                            </div>
                            <button onclick="resumeQueue(${q.id})" 
                                    ${isPaused ? 'disabled' : ''}
                                    class="${isPaused ? 'bg-gray-400 cursor-not-allowed' : 'bg-blue-900 hover:bg-blue-800'} text-white px-3 py-1 rounded text-xs font-medium flex items-center">
                                <i class="fas fa-play mr-1"></i>
                                Resume
                            </button>
                        </div>
                    </div>
                    `;
                }).join('');
            }
        }
        
        // Update skipped queue list (copied from Working version format)
        function updateSkippedQueue(queues) {
            const skippedQueueContent = document.getElementById('skippedQueue-content');
            
            if (queues.length === 0) {
                skippedQueueContent.innerHTML = '<div class="px-5 py-8 text-center text-gray-500"><i class="fas fa-times-circle text-3xl mb-2"></i><p>No skipped queue items</p></div>';
            } else {
                skippedQueueContent.innerHTML = queues.map(q => {
                    const serviceCode = q.services ? q.services.split(', ')[0] : 'Service';
                    const services = getServiceDisplayName(serviceCode.trim());
                    const waitMinutes = q.wait_time_minutes || 0;
                    const remainingTime = 60 - waitMinutes;
                    const isNearExpiry = remainingTime <= 15 && remainingTime > 0;
                    const isExpired = remainingTime <= 0;
                    
                    let statusMessage = 'Not present';
                    let statusClass = 'text-red-600';
                    let borderClass = 'border-red-400';
                    
                    if (isExpired) {
                        statusMessage = 'Auto-cancelling soon';
                        statusClass = 'text-red-800';
                        borderClass = 'border-red-600';
                    } else if (isNearExpiry) {
                        statusMessage = `${remainingTime} min until auto-cancel`;
                        statusClass = 'text-orange-600';
                        borderClass = 'border-orange-400';
                    }
                    
                    return `
                    <div class="px-5 py-3 hover:bg-red-50 border-l-4 ${borderClass}">
                        <div class="flex items-start justify-between mb-2">
                            <div class="flex-1">
                                <div class="font-bold text-gray-900 mb-1">${q.queue_number}</div>
                                <div class="text-sm text-gray-700 font-medium">${q.student_name}</div>
                                <div class="text-xs text-gray-600">${services}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs text-red-600 font-medium">
                                    <i class="far fa-clock mr-1"></i>
                                    ${waitMinutes} min
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center text-xs ${statusClass}">
                                <i class="fas ${isExpired || isNearExpiry ? 'fa-exclamation-triangle' : 'fa-times-circle'} mr-1"></i>
                                ${statusMessage}
                            </div>
                            <button onclick="resumeQueue(${q.id})" 
                                    ${isPaused ? 'disabled' : ''}
                                    class="${isPaused ? 'bg-gray-400 cursor-not-allowed' : 'bg-blue-900 hover:bg-blue-800'} text-white px-3 py-1 rounded text-xs font-medium flex items-center">
                                <i class="fas fa-play mr-1"></i>
                                Resume
                            </button>
                        </div>
                    </div>
                    `;
                }).join('');
            }
        }
        
        // Update queue counts
        function updateQueueCounts(activeQueues, stalledQueues, skippedQueues) {
            // Update total count
            const totalCount = activeQueues.length + stalledQueues.length + skippedQueues.length;
            const totalCountElement = document.getElementById('queue-total-count');
            if (totalCountElement) {
                totalCountElement.textContent = totalCount;
            }
            
            // Update active queue count
            const activeCountElement = document.getElementById('queue-active-count');
            if (activeCountElement) {
                activeCountElement.textContent = activeQueues.length;
            }
            
            // Update stalled queue count
            const stalledCountElement = document.getElementById('queue-stalled-count');
            if (stalledCountElement) {
                stalledCountElement.textContent = stalledQueues.length;
            }
            
            // Update skipped queue count
            const skippedCountElement = document.getElementById('queue-skipped-count');
            if (skippedCountElement) {
                skippedCountElement.textContent = skippedQueues.length;
            }
        }
        
        // Make functions available globally
        window.addSpecialNoteToQueue = addSpecialNoteToQueue;
        window.toggleServiceDetails = toggleServiceDetails;
        window.updateDocumentVerification = updateDocumentVerification;
        
        // Initialize the interface
        document.addEventListener('DOMContentLoaded', function() {
            loadQueueData();
            // Expand all queue sections by default
            const activeArrow = document.getElementById('activeQueue-arrow');
            if (activeArrow) {
                activeArrow.style.transform = 'rotate(180deg)';
            }
            // Remove hidden class from stalled and skipped sections if present
            ['stalledQueue','skippedQueue'].forEach(sectionId => {
                const content = document.getElementById(sectionId + '-content');
                const arrow = document.getElementById(sectionId + '-arrow');
                if (content && content.classList.contains('hidden')) {
                    content.classList.remove('hidden');
                }
                if (arrow) {
                    arrow.style.transform = 'rotate(180deg)';
                }
            });
        });
        
        // Initialize real-time updates
        updateTotalWaitTime();
        setInterval(updateTotalWaitTime, 1000);
        
        // Auto-refresh only the queue list every 5 seconds (not the currently serving section)
        setInterval(refreshQueueListOnly, 5000);
    </script>
    </body>
    </html>