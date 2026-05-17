<?php
// Error handling configuration
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_log("QueueRequest3.php loaded");

// Start output buffering to prevent accidental output
if (!ob_get_level()) {
    ob_start();
}

// Start session safely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Require the main config file
require_once __DIR__ . '/../../config.php';

// Service information for popups
$serviceInfo = [
    'good-moral' => [
        'title' => 'Request for Good Moral Certificate',
        'required_documents' => [
            'Certificate of Good Moral Request Form'
        ]
    ],
    'insurance-payment' => [
        'title' => 'Insurance Payment',
        'required_documents' => [
            'Insurance Payment Slip (with Name, Year Level, ID Number, and Date)'
        ]
    ],
    'approval-letter' => [
        'title' => 'Submission of Approval/Transmittal Letter',
        'required_documents' => [
            'Approval/Transmittal Letter Form'
        ]
    ],
    'temporary-gate-pass' => [
        'title' => 'Request for Temporary Gate Pass',
        'required_documents' => [
            'Temporary Gate Pass Slip (with Name, Year Level, ID Number, and Date)'
        ]
    ],
    'uniform-exemption' => [
        'title' => 'Request for Uniform Exemption',
        'eligible_students' => [
            'Pregnant Women',
            'Married Students',
            'Employed',
            'Student over 35 y.o.',
            'Cross-enrollees',
            'Second coursers',
            'Special Cases'
        ],
        'required_documents' => [
            'Pregnancy Test/Medical Cert',
            'Marriage Contract',
            'Current Certificate of Employment',
            'Birth Certificate',
            'Permit to cross-enroll',
            'Previous TOR/Diploma (2nd coursers)',
            '2 1x1 picture',
            'Official Study Load',
            'Request Letter',
            'Others:'
        ]
    ],
    'enrollment-transfer' => [
        'title' => 'Enrollment/Transfer',
        'required_documents' => [
            'Enrollment/Transfer Form'
        ]
    ]
];

// Get student data from session (from Step 1)
$studentData = [
    'full_name' => $_SESSION['fullname'] ?? '',
    'student_id' => $_SESSION['studentid'] ?? '',
    'year_level' => $_SESSION['yearlevel'] ?? '',
    'course_program' => $_SESSION['courseprogram'] ?? ''
];

// Get selected services from session (from Step 2)
$selectedServices = $_SESSION['selected_services'] ?? [];

// Get uniform exemption reason from session
$uniformExemptionReason = $_SESSION['uniform_exemption_reason'] ?? '';

// Check queue limit status fresh from database (not from session to avoid stale data)
$queueLimitStatus = [
    'regular_limit_reached' => false,
    'priority_limit_reached' => false,
    'queue_limit' => 100
];

try {
    $conn = getDBConnection();
    
    // Get queue limit from settings (fresh from database)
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
    $queueLimitStatus['queue_limit'] = $queueLimit;
    
    // Check regular queues - only count active queues (waiting, serving, stalled, skipped)
    $regularQuery = "
        SELECT COUNT(DISTINCT queue_number) as count
        FROM queues 
        WHERE queue_type = 'regular' 
        AND DATE(created_at) = CURDATE()
        AND queue_number LIKE 'R-%'
        AND status IN ('waiting', 'serving', 'stalled', 'skipped')
    ";
    $regularResult = $conn->query($regularQuery);
    if ($regularResult) {
        $regularRow = $regularResult->fetch_assoc();
        $regularCount = (int)($regularRow['count'] ?? 0);
        if ($regularCount >= $queueLimit) {
            $queueLimitStatus['regular_limit_reached'] = true;
        }
    }
    
    // Check priority queues - only count active queues (waiting, serving, stalled, skipped)
    $priorityQuery = "
        SELECT COUNT(DISTINCT queue_number) as count
        FROM queues 
        WHERE queue_type = 'priority' 
        AND DATE(created_at) = CURDATE()
        AND queue_number LIKE 'P-%'
        AND status IN ('waiting', 'serving', 'stalled', 'skipped')
    ";
    $priorityResult = $conn->query($priorityQuery);
    if ($priorityResult) {
        $priorityRow = $priorityResult->fetch_assoc();
        $priorityCount = (int)($priorityRow['count'] ?? 0);
        if ($priorityCount >= $queueLimit) {
            $queueLimitStatus['priority_limit_reached'] = true;
        }
    }
    
    $conn->close();
    
    // Update session with fresh data for consistency
    $_SESSION['queue_limit_status'] = $queueLimitStatus;
    
} catch (Exception $e) {
    error_log("Error checking queue limit in QueueRequest3.php: " . $e->getMessage());
    // On error, use defaults (fail-open - allow queueing)
}

$regularLimitReached = $queueLimitStatus['regular_limit_reached'] ?? false;
$priorityLimitReached = $queueLimitStatus['priority_limit_reached'] ?? false;
$bothLimitsReached = $regularLimitReached && $priorityLimitReached;

// Map uniform exemption reasons to their specific requirements
$uniformExemptionReasonRequirements = [
    'Pregnant Women' => ['Pregnancy Test/Medical Cert'],
    'Married Students' => ['Marriage Contract'],
    'Employed' => ['Current Certificate of Employment'],
    'Student over 35 y.o.' => ['Birth Certificate'],
    'Cross-enrollees' => ['Permit to cross-enroll'],
    'Second coursers' => ['Previous TOR/Diploma (2nd coursers)'],
    'Special Cases' => ['2 1x1 picture', 'Official Study Load', 'Request Letter', 'Others:']
];

// Handle service removal
if (isset($_GET['remove']) && isset($_GET['index'])) {
    $indexToRemove = (int)$_GET['index'];
    if (isset($selectedServices[$indexToRemove])) {
        unset($selectedServices[$indexToRemove]);
        $selectedServices = array_values($selectedServices); // Re-index array
        $_SESSION['selected_services'] = $selectedServices;
        // Redirect to prevent resubmission
        header('Location: QueueRequest3.php');
        exit;
    }
}

// Handle priority group submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['priority_group']) && !isset($_POST['final_submit'])) {
    // Set JSON header
    header('Content-Type: application/json; charset=utf-8');
    
    try {
        $_SESSION['priority_group'] = $_POST['priority_group'];
        $_SESSION['priority_group_details'] = $_POST['priority_group_details'] ?? '';
        
        // Return success response for AJAX
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle final form submission (after QR code modal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['final_submit'])) {
    // Make sure priority_group is set in session
    if (isset($_POST['priority_group'])) {
        $_SESSION['priority_group'] = $_POST['priority_group'];
    }
    
    $_SESSION['generate_qr'] = $_POST['generate_qr'] ?? 'no';
    
    // Debug: Log what we're about to process
    error_log("Processing queue request - Priority: " . ($_SESSION['priority_group'] ?? 'not set'));
    
    // Redirect based on QR preference
    if ($_POST['generate_qr'] === 'yes') {
        header('Location: QR.php');
        exit;
    } else {
        header('Location: QueueNumber.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title>Queue Number Request - Review</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body { 
            font-family: 'Poppins', sans-serif;
            position: relative;
        }
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url('../Assests/QueueReqPic.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            z-index: -1;
        }
        .radio-circle { border-radius: 50% !important; aspect-ratio: 1; }
        .modal { animation: fadeIn 0.3s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .modal-backdrop { animation: fadeInBackdrop 0.3s ease-out; }
        @keyframes fadeInBackdrop { from { opacity: 0; } to { opacity: 1; } }
    </style>
</head>
<body class="min-h-screen flex flex-col">
    <?php include 'Header.php'; ?>
    
    <main class="flex-grow flex items-start justify-center pt-20 pb-20 relative overflow-hidden">
        <div class="relative z-10 bg-white rounded-lg shadow-lg max-w-xl w-full p-8" style="box-shadow: 0 8px 24px rgb(0 0 0 / 0.1);">
            <div class="flex justify-center mb-6">
                <div class="bg-yellow-100 rounded-full p-4">
                    <i class="fas fa-ticket-alt text-yellow-400 text-xl"></i>
                </div>
            </div>
            <h2 class="text-blue-900 font-extrabold text-xl text-center mb-2">Request Your Queue Number</h2>
            <p class="text-center text-slate-600 mb-6 text-sm">Please provide the following information to get your queue number</p>
            
            <div class="flex items-center justify-between text-xs md:text-sm mb-4">
                <span class="font-semibold text-blue-900">Step 3 of 3</span>
                <span class="text-gray-500">Review & Submit</span>
            </div>
            <div class="w-full h-1 rounded-full bg-slate-300 mb-6 relative">
                <div class="h-1 rounded-full bg-yellow-400 w-full"></div>
            </div>
            <hr class="border-slate-200 mb-6"/>
            
            <form action="QueueRequest3.php" method="POST" id="reviewForm">
                <!-- Student Information Section -->
                <h3 class="text-blue-900 font-semibold mb-4 text-sm">Student Information</h3>
                <div class="bg-stone-50 border border-slate-200 rounded-lg p-5 mb-6 shadow-sm">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs text-gray-700 mb-1">Full Name</label>
                            <p class="text-sm text-gray-800 font-medium"><?php echo htmlspecialchars($studentData['full_name']); ?></p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 mb-1">Year Level</label>
                            <p class="text-sm text-gray-800 font-medium"><?php echo htmlspecialchars($studentData['year_level']); ?></p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 mb-1">Student ID Number</label>
                            <p class="text-sm text-gray-800 font-medium"><?php echo htmlspecialchars($studentData['student_id']); ?></p>
                        </div>
                        
                        <div>
                            <label class="block text-xs text-gray-700 mb-1">Course/Program</label>
                            <p class="text-sm text-gray-800 font-medium"><?php echo htmlspecialchars($studentData['course_program']); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- Selected Services Section -->
                <h3 class="text-blue-900 font-semibold mb-4 text-sm">Selected Services</h3>
                <div class="space-y-3 mb-8">
                    <?php if (empty($selectedServices)): ?>
                    <div class="bg-white border border-slate-200 rounded-lg p-4 text-center shadow-sm">
                        <p class="text-slate-500 text-sm">No services selected. Please go back to Step 2 to select services.</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($selectedServices as $index => $serviceKey): ?>
                    <div class="bg-white border border-slate-200 rounded-lg p-4 flex items-center justify-between shadow-sm">
                        <div class="flex items-center gap-3">
                            <span class="text-sm text-slate-900 font-medium"><?php echo htmlspecialchars($serviceInfo[$serviceKey]['title'] ?? $serviceKey); ?></span>
                            <button type="button" class="w-5 h-5 bg-blue-700 rounded-full flex items-center justify-center hover:bg-blue-800 transition" 
                                    onclick="showServiceInfo('<?php echo htmlspecialchars($serviceKey); ?>')">
                                <i class="fas fa-info text-white text-xs"></i>
                            </button>
                        </div>
                        <button type="button" class="flex items-center justify-center hover:opacity-70 transition" 
                                onclick="removeService(<?php echo $index; ?>)">
                            <i class="fas fa-trash text-red-500 text-sm"></i>
                        </button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div class="mt-8 flex justify-center" style="gap: 80px;">
                    <button class="flex items-center gap-2 border border-gray-300 rounded-md text-gray-700 text-sm hover:bg-gray-100 transition font-medium" 
                            type="button" onclick="window.location.href='QueueRequest2.php'" style="padding: 16px 32px; width: 130px; height: 36px; justify-content: center;">
                        <i class="fas fa-arrow-left text-sm"></i>
                        Back
                    </button>
                    <button class="bg-blue-900 text-white rounded-md text-sm hover:bg-blue-800 transition flex items-center justify-center gap-2 font-medium" 
                            type="button" onclick="validateAndContinue()" style="padding: 16px 32px; width: 130px; height: 36px;">
                        Next
                        <i class="fas fa-arrow-right text-sm"></i>
                    </button>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../Footer.php'; ?>

    <!-- Service Information Modal -->
    <div id="serviceModal" class="fixed inset-0 bg-black bg-opacity-50 hidden modal-backdrop z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg max-w-md w-full p-6 modal">
            <div class="flex justify-between items-center mb-4">
                <h3 id="modalTitle" class="text-lg font-semibold text-slate-900"></h3>
                <button type="button" onclick="closeServiceInfo()" class="text-slate-400 hover:text-slate-600 transition">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <div class="mb-6">
                <div class="flex items-center gap-2 mb-3">
                    <div class="bg-yellow-100 rounded-full p-2">
                        <i class="fas fa-check text-yellow-400 text-sm"></i>
                    </div>
                    <h4 class="font-semibold text-slate-900">Required Documents</h4>
                </div>
                <ul id="modalDocuments" class="space-y-2 text-sm text-slate-700">
                    <!-- Documents will be populated by JavaScript -->
                </ul>
            </div>
            <div class="flex justify-end">
                <button type="button" onclick="closeServiceInfo()" 
                        class="bg-blue-900 text-white px-6 py-2 rounded-md text-sm hover:bg-blue-800 transition">
                    Got It
                </button>
            </div>
        </div>
    </div>

    <!-- Required Documents Confirmation Modal -->
    <div id="documentsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden modal-backdrop z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg max-w-md w-full p-6 modal" style="border-radius: 8px;">
            <div class="flex justify-between items-center mb-4 pb-3 border-b border-gray-200">
                <h3 id="documentsModalTitle" class="text-lg font-bold text-blue-900"></h3>
                <button type="button" onclick="closeDocumentsModal()" class="text-gray-500 hover:text-gray-700 transition">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <div class="mb-6">
                <div class="flex items-center gap-2 mb-4">
                    <div class="bg-yellow-100 rounded-full p-2">
                        <i class="fas fa-check text-yellow-400 text-sm"></i>
                    </div>
                    <h4 class="font-semibold text-blue-900">Required Documents</h4>
                </div>
                <ul id="documentsModalList" class="space-y-2 text-sm text-gray-700 pl-0">
                    <!-- Documents will be populated by JavaScript -->
                </ul>
            </div>
            <div class="flex justify-center">
                <button type="button" onclick="handleDocumentsGotIt()" 
                        class="bg-blue-900 text-white px-6 py-3 rounded-md text-sm hover:bg-blue-800 transition font-medium w-full">
                    Got It
                </button>
            </div>
        </div>
    </div>

    <!-- Priority Group Modal -->
    <div id="priorityModal" class="fixed inset-0 bg-black bg-opacity-50 hidden modal-backdrop z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg max-w-md w-full p-6 modal">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-blue-900">Do you belong to the priority group?</h3>
                <button type="button" onclick="closePriorityModal()" class="text-slate-400 hover:text-slate-600 transition">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <p class="text-sm text-gray-600 mb-6">Priority groups receive expedited processing</p>
            
            <form id="priorityForm">
                <input type="hidden" name="priority_group" id="priorityGroupValue" value="<?php echo $priorityLimitReached ? 'no' : ($regularLimitReached ? 'yes' : 'no'); ?>">
                <div class="space-y-4 mb-6">
                    <!-- Yes Option (Priority) -->
                    <label class="block <?php echo $priorityLimitReached ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'; ?>">
                        <input type="radio" name="priority_option" value="yes" class="sr-only" id="priority-yes" 
                               <?php echo $priorityLimitReached ? 'disabled' : ''; ?>>
                        <div class="border-2 <?php echo $priorityLimitReached ? 'border-gray-300 bg-gray-100' : 'border-green-500 bg-green-50 hover:border-green-300'; ?> rounded-lg p-4 transition" id="yes-option">
                            <div class="flex items-center gap-3">
                                <div class="w-5 h-5 border-2 <?php echo $priorityLimitReached ? 'border-gray-400' : 'border-green-500'; ?> flex items-center justify-center radio-circle" id="yes-circle">
                                    <div class="w-3 h-3 <?php echo $priorityLimitReached ? 'bg-gray-400' : 'bg-green-500'; ?> rounded-full hidden" id="yes-dot"></div>
                                </div>
                                <div class="flex-1">
                                    <div class="font-medium text-slate-900">Yes</div>
                                    <div class="text-sm text-gray-600">I belong to a priority group (PWD, Senior Citizen, Pregnant, etc.)</div>
                                    <?php if ($priorityLimitReached): ?>
                                    <div class="text-xs text-red-600 mt-1 font-medium">Priority queue limit reached</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </label>
                    
                    <!-- No Option (Regular) -->
                    <label class="block <?php echo $regularLimitReached ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'; ?>">
                        <input type="radio" name="priority_option" value="no" class="sr-only" id="priority-no"
                               <?php echo $regularLimitReached ? 'disabled' : ($priorityLimitReached ? '' : 'checked'); ?>>
                        <div class="border-2 <?php echo $regularLimitReached ? 'border-gray-300 bg-gray-100' : ($priorityLimitReached ? 'border-red-200 hover:border-red-300' : 'border-red-500 bg-red-50'); ?> rounded-lg p-4 transition" id="no-option">
                            <div class="flex items-center gap-3">
                                <div class="w-5 h-5 border-2 <?php echo $regularLimitReached ? 'border-gray-400' : 'border-red-500'; ?> flex items-center justify-center radio-circle" id="no-circle">
                                    <div class="w-3 h-3 <?php echo $regularLimitReached ? 'bg-gray-400 hidden' : ($priorityLimitReached ? 'bg-red-500 hidden' : 'bg-red-500'); ?> rounded-full" id="no-dot"></div>
                                </div>
                                <div class="flex-1">
                                    <div class="font-medium text-slate-900">No</div>
                                    <div class="text-sm text-gray-600">I am requesting regular service</div>
                                    <?php if ($regularLimitReached): ?>
                                    <div class="text-xs text-red-600 mt-1 font-medium">Regular queue limit reached</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </label>
                </div>
                
                <?php if ($bothLimitsReached): ?>
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">
                    <div class="flex items-start">
                        <i class="fas fa-exclamation-triangle text-red-500 mt-1 mr-3"></i>
                        <div>
                            <p class="font-bold">Queue Limit Reached</p>
                            <p class="text-sm">Both Regular and Priority queue limits have been reached. Please contact administrator to reset the queue counter.</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closePriorityModal()" 
                            class="border border-blue-500 text-blue-500 rounded-md text-sm hover:bg-blue-50 transition font-medium px-6 py-2 min-w-[100px]">
                        Cancel
                    </button>
                    <button type="button" onclick="submitPriorityForm()" 
                            class="bg-blue-900 text-white rounded-md text-sm hover:bg-blue-800 transition font-medium px-6 py-2 min-w-[100px] <?php echo $bothLimitsReached ? 'opacity-50 cursor-not-allowed' : ''; ?>"
                            <?php echo $bothLimitsReached ? 'disabled' : ''; ?>>
                        Continue
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- QR Code Modal -->
    <div id="qrCodeModal" class="fixed inset-0 bg-black bg-opacity-50 hidden modal-backdrop z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg max-w-md w-full p-6 modal">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-slate-900"></h3>
                <button type="button" onclick="closeQrCodeModal()" class="text-slate-400 hover:text-slate-600 transition">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <div class="flex flex-col items-center mb-6">
                <div class="bg-yellow-100 rounded-full p-4 mb-4">
                    <i class="fas fa-qrcode text-yellow-400 text-xl"></i>
                </div>
                <h3 class="text-blue-900 font-extrabold text-xl text-center mb-2">Would you like to receive a QR code for mobile access?</h3>
                <p class="text-center text-slate-600 text-sm">Scan the QR code on your mobile device to track your queue status anytime</p>
            </div>

            <form id="qrCodeForm" method="POST" action="QueueRequest3.php">
                <input type="hidden" name="final_submit" value="1">
                <input type="hidden" name="priority_group" id="finalPriorityGroup" value="">
                <input type="hidden" name="generate_qr" id="generateQrValue" value="no">
                
                <div class="space-y-4 mb-6">
                    <!-- Yes, Generate QR Code Option -->
                    <label class="block cursor-pointer">
                        <input type="radio" name="qr_option" value="yes" class="sr-only" id="qr-yes">
                        <div class="border-2 border-green-500 bg-green-50 rounded-lg p-4 hover:border-green-300 transition" id="qr-yes-option">
                            <div class="flex items-center justify-between gap-3">
                                <div class="bg-gray-100 rounded-full p-3 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-download text-blue-500 text-lg"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="font-medium text-slate-900">Yes, Generate QR Code</div>
                                    <div class="text-sm text-gray-600">Receive a QR code via email or download to access your queue on mobile</div>
                                </div>
                                <div class="w-5 h-5 border-2 border-green-500 flex items-center justify-center radio-circle flex-shrink-0">
                                    <div class="w-3 h-3 bg-green-500 rounded-full hidden" id="qr-yes-dot"></div>
                                </div>
                            </div>
                        </div>
                    </label>

                    <!-- No, Continue Without QR Option -->
                    <label class="block cursor-pointer">
                        <input type="radio" name="qr_option" value="no" class="sr-only" id="qr-no" checked>
                        <div class="border-2 border-red-500 bg-red-50 rounded-lg p-4 hover:border-red-300 transition" id="qr-no-option">
                            <div class="flex items-center justify-between gap-3">
                                <div class="bg-gray-100 rounded-full p-3 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-desktop text-gray-500 text-lg"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="font-medium text-slate-900">No, Continue Without QR</div>
                                    <div class="text-sm text-gray-600">Proceed without mobile access (you can still track via web browser)</div>
                                </div>
                                <div class="w-5 h-5 border-2 border-red-500 flex items-center justify-center radio-circle flex-shrink-0">
                                    <div class="w-3 h-3 bg-red-500 rounded-full" id="qr-no-dot"></div>
                                </div>
                            </div>
                        </div>
                    </label>
                </div>

                <div class="flex gap-3">
                    <button type="button" onclick="closeQrCodeModal()" 
                            class="flex-1 border border-blue-500 text-blue-500 rounded-md text-sm hover:bg-blue-50 transition font-medium px-6 py-3">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="flex-1 bg-blue-900 text-white rounded-md text-sm hover:bg-blue-800 transition font-medium px-6 py-3">
                        Confirm
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const serviceInfo = <?php echo json_encode($serviceInfo, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
        const uniformExemptionReason = <?php echo json_encode($uniformExemptionReason, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
        const uniformExemptionReasonRequirements = <?php echo json_encode($uniformExemptionReasonRequirements, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
        const regularLimitReached = <?php echo $regularLimitReached ? 'true' : 'false'; ?>;
        const priorityLimitReached = <?php echo $priorityLimitReached ? 'true' : 'false'; ?>;
        const bothLimitsReached = <?php echo $bothLimitsReached ? 'true' : 'false'; ?>;
        let selectedPriorityGroup = 'no'; // Default to 'no' (regular queue)
        
        // Validate services before continuing
        function validateAndContinue() {
            const selectedServices = <?php echo json_encode($selectedServices, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
            
            if (!selectedServices || selectedServices.length === 0) {
                alert('Please select at least one service before continuing.\n\nGo back to Step 2 to select your required services.');
                return;
            }
            
            // Check if both limits are reached
            if (bothLimitsReached) {
                alert('Queue number limit has been reached for both Regular and Priority queues. Please contact administrator to reset the queue counter.');
                return;
            }
            
            // If validation passes, show the priority modal
            showPriorityModal();
        }
        
        function showServiceInfo(serviceKey) {
            const info = serviceInfo[serviceKey];
            if (!info) return;
            
            document.getElementById('modalTitle').textContent = info.title;
            const documentsList = document.getElementById('modalDocuments');
            documentsList.innerHTML = '';
            
            // Special handling for uniform-exemption
            if (serviceKey === 'uniform-exemption') {
                // Add Requirements section
                const reqDiv = document.createElement('div');
                reqDiv.className = 'mb-2';
                reqDiv.innerHTML = '<h5 class="font-semibold text-slate-900 mb-2">REQUIREMENTS (Copy Only)</h5>';
                const reqList = document.createElement('ul');
                reqList.className = 'space-y-1 ml-4';
                
                // Filter requirements based on selected reason
                let requirementsToShow = [];
                
                if (uniformExemptionReason && uniformExemptionReasonRequirements[uniformExemptionReason]) {
                    // Show only the reason-specific requirements
                    requirementsToShow = [...uniformExemptionReasonRequirements[uniformExemptionReason]];
                } else {
                    // If no reason selected, show message
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-2';
                    li.innerHTML = `
                        <span class="text-slate-400 mt-1">•</span>
                        <span class="text-slate-500 italic">Please select a reason in Step 2 to view requirements</span>
                    `;
                    reqList.appendChild(li);
                }
                
                requirementsToShow.forEach(doc => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-2';
                    li.innerHTML = `
                        <span class="text-slate-400 mt-1">•</span>
                        <span>${doc}</span>
                    `;
                    reqList.appendChild(li);
                });
                reqDiv.appendChild(reqList);
                documentsList.appendChild(reqDiv);
            } else {
                // Regular format for other services
                info.required_documents.forEach(doc => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-2';
                    li.innerHTML = `
                        <span class="text-slate-400 mt-1">•</span>
                        <span>${doc}</span>
                    `;
                    documentsList.appendChild(li);
                });
            }
            
            document.getElementById('serviceModal').classList.remove('hidden');
        }
        
        function closeServiceInfo() {
            document.getElementById('serviceModal').classList.add('hidden');
        }
        
        function removeService(index) {
            if (confirm('Are you sure you want to remove this service?')) {
                window.location.href = 'QueueRequest3.php?remove=1&index=' + index;
            }
        }
        
        // Documents Modal Functions
        function showDocumentsModal() {
            const selectedServices = <?php echo json_encode($selectedServices, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
            const serviceInfo = <?php echo json_encode($serviceInfo, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
            
            if (selectedServices.length === 0) {
                // No services selected, go directly to priority modal
                showPriorityModal();
                return;
            }
            
            // Determine title - use first service or show combined
            let modalTitle = '';
            if (selectedServices.length === 1) {
                const serviceKey = selectedServices[0];
                modalTitle = serviceInfo[serviceKey]?.title || serviceKey;
            } else {
                // Multiple services - show generic title or first service
                const firstServiceKey = selectedServices[0];
                modalTitle = serviceInfo[firstServiceKey]?.title || 'Required Documents';
            }
            
            // Set modal title
            document.getElementById('documentsModalTitle').textContent = modalTitle;
            
            // Populate documents list with blue bullet points
            const documentsList = document.getElementById('documentsModalList');
            documentsList.innerHTML = '';
            
            // Check if uniform-exemption is selected
            const hasUniformExemption = selectedServices.includes('uniform-exemption');
            
            // Special handling if uniform-exemption is selected
            if (hasUniformExemption) {
                const info = serviceInfo['uniform-exemption'];
                
                // Add Requirements section
                const reqDiv = document.createElement('div');
                reqDiv.className = 'mb-2';
                reqDiv.innerHTML = '<h5 class="font-semibold text-blue-900 mb-2">REQUIREMENTS (Copy Only)</h5>';
                const reqList = document.createElement('ul');
                reqList.className = 'space-y-1 ml-4';
                
                // Filter requirements based on selected reason
                let requirementsToShow = [];
                
                if (uniformExemptionReason && uniformExemptionReasonRequirements[uniformExemptionReason]) {
                    // Show only the reason-specific requirements
                    requirementsToShow = [...uniformExemptionReasonRequirements[uniformExemptionReason]];
                } else {
                    // If no reason selected, show message
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-3';
                    li.innerHTML = `
                        <span class="inline-block w-2 h-2 rounded-full bg-blue-900 mt-2 flex-shrink-0"></span>
                        <span class="text-gray-700 italic">Please select a reason in Step 2 to view requirements</span>
                    `;
                    reqList.appendChild(li);
                }
                
                requirementsToShow.forEach(doc => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-3';
                    li.innerHTML = `
                        <span class="inline-block w-2 h-2 rounded-full bg-blue-900 mt-2 flex-shrink-0"></span>
                        <span class="text-gray-700">${doc}</span>
                    `;
                    reqList.appendChild(li);
                });
                reqDiv.appendChild(reqList);
                documentsList.appendChild(reqDiv);
            } else {
                // Regular format - collect all unique documents from all selected services
                const allDocuments = new Set();
                selectedServices.forEach(serviceKey => {
                    const docs = serviceInfo[serviceKey]?.required_documents || [];
                    docs.forEach(doc => allDocuments.add(doc));
                });
                
                Array.from(allDocuments).forEach(doc => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-3';
                    li.innerHTML = `
                        <span class="inline-block w-2 h-2 rounded-full bg-blue-900 mt-2 flex-shrink-0"></span>
                        <span class="text-gray-700">${doc}</span>
                    `;
                    documentsList.appendChild(li);
                });
            }
            
            // Show the modal
            document.getElementById('documentsModal').classList.remove('hidden');
        }
        
        function closeDocumentsModal() {
            document.getElementById('documentsModal').classList.add('hidden');
        }
        
        function handleDocumentsGotIt() {
            closeDocumentsModal();
            // Show priority modal after documents modal is closed
            showPriorityModal();
        }
        
        // Priority Modal Functions
        function showPriorityModal() {
            document.getElementById('priorityModal').classList.remove('hidden');
        }
        
        function closePriorityModal() {
            document.getElementById('priorityModal').classList.add('hidden');
        }
        
        // Priority Form Submission
        function submitPriorityForm() {
            // Check if both limits are reached
            if (bothLimitsReached) {
                alert('Queue number limit has been reached for both Regular and Priority queues. Please contact administrator to reset the queue counter.');
                return;
            }
            
            const form = document.getElementById('priorityForm');
            const formData = new FormData(form);
            
            // Get the selected priority group value
            const checkedRadio = document.querySelector('input[name="priority_option"]:checked');
            if (!checkedRadio) {
                alert('Please select whether you belong to a priority group or not.');
                return;
            }
            if (checkedRadio.disabled) {
                alert('Please select a valid queue type option.');
                return;
            }
            
            const priorityOption = checkedRadio.value;
            selectedPriorityGroup = priorityOption;
            
            // Update the hidden input value
            document.getElementById('priorityGroupValue').value = priorityOption;
            
            // Submit to session via AJAX
            formData.set('priority_group', priorityOption);
            
            fetch('QueueRequest3.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closePriorityModal();
                    showQrCodeModal();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                // Continue anyway
                closePriorityModal();
                showQrCodeModal();
            });
        }
        
        // QR Code Modal Functions
        function showQrCodeModal() {
            // Set the priority group value in the final form
            document.getElementById('finalPriorityGroup').value = selectedPriorityGroup;
            
            closePriorityModal();
            document.getElementById('qrCodeModal').classList.remove('hidden');
        }
        
        function closeQrCodeModal() {
            document.getElementById('qrCodeModal').classList.add('hidden');
        }
        
        // Handle radio button selection for Priority Modal
        document.addEventListener('DOMContentLoaded', function() {
            const yesRadio = document.getElementById('priority-yes');
            const noRadio = document.getElementById('priority-no');
            const yesOption = document.getElementById('yes-option');
            const noOption = document.getElementById('no-option');
            const yesDot = document.getElementById('yes-dot');
            const noDot = document.getElementById('no-dot');
            
            yesOption.addEventListener('click', function() {
                if (priorityLimitReached) {
                    alert('Priority queue limit has been reached. Please select Regular service.');
                    return;
                }
                yesRadio.checked = true;
                noRadio.checked = false;
                selectedPriorityGroup = 'yes';
                updateVisualSelection();
            });
            
            noOption.addEventListener('click', function() {
                if (regularLimitReached) {
                    alert('Regular queue limit has been reached. Please select Priority service.');
                    return;
                }
                noRadio.checked = true;
                yesRadio.checked = false;
                selectedPriorityGroup = 'no';
                updateVisualSelection();
            });
            
            function updateVisualSelection() {
                if (yesRadio.checked && !yesRadio.disabled) {
                    yesOption.classList.add('border-green-500', 'bg-green-50');
                    yesOption.classList.remove('border-green-200');
                    yesDot.classList.remove('hidden');
                    noOption.classList.remove('border-red-500', 'bg-red-50');
                    noOption.classList.add('border-red-200');
                    noDot.classList.add('hidden');
                } else if (noRadio.checked && !noRadio.disabled) {
                    noOption.classList.add('border-red-500', 'bg-red-50');
                    noOption.classList.remove('border-red-200');
                    noDot.classList.remove('hidden');
                    yesOption.classList.remove('border-green-500', 'bg-green-50');
                    yesOption.classList.add('border-green-200');
                    yesDot.classList.add('hidden');
                }
            }
            
            // Handle QR code modal radio button selection
            const qrYesRadio = document.getElementById('qr-yes');
            const qrNoRadio = document.getElementById('qr-no');
            const qrYesOption = document.getElementById('qr-yes-option');
            const qrNoOption = document.getElementById('qr-no-option');
            const qrYesDot = document.getElementById('qr-yes-dot');
            const qrNoDot = document.getElementById('qr-no-dot');
            const generateQrValue = document.getElementById('generateQrValue');
            
            qrYesOption.addEventListener('click', function() {
                qrYesRadio.checked = true;
                qrNoRadio.checked = false;
                generateQrValue.value = 'yes';
                updateQrVisualSelection();
            });
            
            qrNoOption.addEventListener('click', function() {
                qrNoRadio.checked = true;
                qrYesRadio.checked = false;
                generateQrValue.value = 'no';
                updateQrVisualSelection();
            });
            
            // Add validation on QR form submit
            document.getElementById('qrCodeForm').addEventListener('submit', function(e) {
                const checkedQrRadio = document.querySelector('input[name="qr_option"]:checked');
                if (!checkedQrRadio) {
                    e.preventDefault();
                    alert('Please select whether you want to generate a QR code or not.');
                    return false;
                }
            });
            
            function updateQrVisualSelection() {
                if (qrYesRadio.checked) {
                    qrYesOption.classList.add('border-green-500', 'bg-green-50');
                    qrYesOption.classList.remove('border-green-200');
                    qrYesDot.classList.remove('hidden');
                    qrNoOption.classList.remove('border-red-500', 'bg-red-50');
                    qrNoOption.classList.add('border-red-200');
                    qrNoDot.classList.add('hidden');
                } else if (qrNoRadio.checked) {
                    qrNoOption.classList.add('border-red-500', 'bg-red-50');
                    qrNoOption.classList.remove('border-red-200');
                    qrNoDot.classList.remove('hidden');
                    qrYesOption.classList.remove('border-green-500', 'bg-green-50');
                    qrYesOption.classList.add('border-green-200');
                    qrYesDot.classList.add('hidden');
                }
            }
            
            // Initialize visual selection on page load
            // Set default to "no" for both priority and QR code
            if (!priorityLimitReached && !regularLimitReached) {
                noRadio.checked = true;
                selectedPriorityGroup = 'no';
            }
            qrNoRadio.checked = true;
            generateQrValue.value = 'no';
            updateVisualSelection();
            updateQrVisualSelection();
        });
        
        // Close modals when clicking outside
        document.getElementById('serviceModal').addEventListener('click', function(e) {
            if (e.target === this) closeServiceInfo();
        });
        
        document.getElementById('documentsModal').addEventListener('click', function(e) {
            if (e.target === this) closeDocumentsModal();
        });
        
        document.getElementById('priorityModal').addEventListener('click', function(e) {
            if (e.target === this) closePriorityModal();
        });
        
        document.getElementById('qrCodeModal').addEventListener('click', function(e) {
            if (e.target === this) closeQrCodeModal();
        });
    </script>
</body>
</html>