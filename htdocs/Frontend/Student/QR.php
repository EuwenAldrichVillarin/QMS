<?php
session_start();
require_once __DIR__ . '/../../config.php';

// Get data from session
$studentData = [
    'full_name' => $_SESSION['fullname'] ?? '',
    'student_id' => $_SESSION['studentid'] ?? '',
    'year_level' => $_SESSION['yearlevel'] ?? '',
    'course_program' => $_SESSION['courseprogram'] ?? ''
];

$selectedServices = $_SESSION['selected_services'] ?? [];
$uniformExemptionReason = $_SESSION['uniform_exemption_reason'] ?? '';
$priorityGroup = $_SESSION['priority_group'] ?? 'no';
$generateQr = $_SESSION['generate_qr'] ?? 'no';

// Append uniform exemption reason to the service name if applicable
if (!empty($uniformExemptionReason)) {
    foreach ($selectedServices as $key => $service) {
        if ($service === 'uniform-exemption') {
            $selectedServices[$key] = 'uniform-exemption (' . $uniformExemptionReason . ')';
        }
    }
}

// Validate required data
if (empty($studentData['full_name']) || empty($studentData['student_id'])) {
    header("Location: index.php");
    exit();
}

// Initialize variables to prevent undefined variable errors
$queueNumber = '';
$queueType = 'regular';
$trackingUrl = '';
$qrCodeImageUrl = '';

try {
    // Get database connection
    $conn = getDBConnection();
    
    // Determine queue type
    $queueType = 'regular';
    if (isset($_SESSION['priority_group']) && $_SESSION['priority_group'] === 'yes') {
        $queueType = 'priority';
    } elseif ($priorityGroup === 'yes') {
        $queueType = 'priority';
    }
    
    // Generate queue number
    $queueNumber = generateQueueNumber($conn, $queueType);
    
    // Generate QR code URL that redirects to track.php
    $trackingUrl = "https://qmscharlie.byethost5.com/Frontend/Student/track.php?queue=" . urlencode($queueNumber);
    $qrCodeImageUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($trackingUrl);
    
    // Prepare queue data
    $queueData = [
        'queue_number' => $queueNumber,
        'queue_type' => $queueType,
        'student_name' => $studentData['full_name'],
        'student_id' => $studentData['student_id'],
        'year_level' => $studentData['year_level'],
        'course_program' => $studentData['course_program'],
        'services_count' => count($selectedServices),
        'has_qr' => 1,
        'qr_code_url' => $qrCodeImageUrl
    ];
    
    // Insert queue record
    $queueId = insertQueueRecord($conn, $queueData);
    
    // Insert selected services
    if (!empty($selectedServices)) {
        insertQueueServices($conn, $queueId, $selectedServices);
    }
    
    // Log queue generation
    logQueueAction($conn, $queueId, 'generated', 'Queue number generated with QR code - Type: ' . $queueType);
    
    // Close connection
    $conn->close();
    
    error_log("Queue generated: $queueNumber (Type: $queueType) with tracking URL: $trackingUrl");
    
    // Clear session data after successful generation
    unset($_SESSION['fullname'], $_SESSION['studentid'], $_SESSION['yearlevel'], 
          $_SESSION['courseprogram'], $_SESSION['selected_services'], 
          $_SESSION['priority_group'], $_SESSION['generate_qr']);
    
} catch (Exception $e) {
    error_log("Error in QR.php: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Get the actual error message
    $errorMessage = $e->getMessage();
    $userMessage = "An error occurred while generating your queue number. Please try again.";
    
    // Provide more specific error messages
    if (strpos($errorMessage, "QUEUE_LIMIT_REACHED") !== false) {
        $userMessage = "Queue number limit reached. Please contact administrator to reset the queue counter.";
    } elseif (strpos($errorMessage, "does not exist") !== false) {
        $userMessage = "Database table missing. Please contact administrator. Error: " . htmlspecialchars($errorMessage);
    } elseif (strpos($errorMessage, "Connection") !== false) {
        $userMessage = "Database connection error. Please try again later.";
    } elseif (strpos($errorMessage, "Duplicate") !== false) {
        $userMessage = "Queue number conflict detected. Please try again.";
    } elseif (strpos($errorMessage, "prepare") !== false || strpos($errorMessage, "execute") !== false) {
        $userMessage = "Database query error: " . htmlspecialchars($errorMessage);
    } elseif (strpos($errorMessage, "Unknown column") !== false) {
        $userMessage = "Database schema error. Please contact administrator. Error: " . htmlspecialchars($errorMessage);
    } else {
        // For debugging, show the actual error message
        $userMessage = "Error: " . htmlspecialchars($errorMessage);
    }
    
    // Store error for display
    $displayError = $userMessage;
    
    // Don't die here, let the HTML display the error
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title><?php echo isset($displayError) ? 'Queue Generation Error' : 'Queue Number Generated'; ?> - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body { font-family: 'Poppins', sans-serif; }
        .success-animation { animation: bounceIn 0.6s ease-out; }
        @keyframes bounceIn {
            0% { transform: scale(0.3); opacity: 0; }
            50% { transform: scale(1.05); }
            70% { transform: scale(0.9); }
            100% { transform: scale(1); opacity: 1; }
        }
        .fade-in { animation: fadeInUp 0.8s ease-out; }
        @keyframes fadeInUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-gradient-to-r from-white via-slate-200 to-sky-500">
    <?php include 'Header.php'; ?>
    
    <main class="flex-grow flex items-center justify-center px-4 py-6 relative overflow-hidden">
        <img alt="Background" aria-hidden="true" class="absolute inset-0 w-full h-full object-cover opacity-20 pointer-events-none select-none" src="/Frontend/Assests/Background.png"/>
        <div class="bg-white rounded-lg border-2 max-w-xl w-full p-8 text-center relative z-10" style="border-color: #0C479D;">
            
            <?php if (isset($displayError)): ?>
            <!-- Error Icon -->
            <div class="flex justify-center mb-6">
                <div class="bg-red-400 rounded-full p-4 success-animation" style="width: 64px; height: 64px; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-exclamation-triangle text-lg" style="color: #ffffff;"></i>
                </div>
            </div>
            
            <!-- Error Message -->
            <h2 class="text-red-900 text-lg mb-2 fade-in">
                Queue Generation Failed
            </h2>
            
            <hr class="border-slate-200 mb-6"/>
            
            <p class="text-gray-700 mb-6">
                <?php echo $displayError; ?>
            </p>
            
            <div class="fade-in flex justify-center gap-3">
                <button onclick="window.location.href='QueueRequest.php'"
                        class="bg-blue-900 text-white rounded-md py-3 px-8 text-sm hover:bg-blue-800 transition flex items-center justify-center gap-2">
                    <i class="fas fa-arrow-left"></i>
                    Try Again
                </button>
            </div>
            
            <?php else: ?>
            <!-- Success Icon -->
            <div class="flex justify-center mb-6">
                <div class="bg-yellow-400 rounded-full p-4 success-animation" style="width: 64px; height: 64px; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-check text-lg" style="color: #003366;"></i>
                </div>
            </div>
            
            <!-- Success Message -->
            <h2 class="text-blue-900 text-lg mb-2 fade-in">
                Your queue number has been<br>
                successfully generated!
            </h2>
            
            <hr class="border-slate-200 mb-6"/>
            
            <!-- Queue Number -->
            <div class="mb-6 fade-in">
                <h3 class="text-blue-900 font-bold text-2xl mb-2">Your Queue Number<br></h3>
                <div class="flex items-center justify-center text-6xl font-black mb-4" style="color: <?php echo $queueType === 'priority' ? '#DAA520' : '#000000'; ?>;">
                    <?php if ($queueType === 'priority'): ?>
                        <i class="fas fa-star text-2xl mr-2" style="color: #DAA520;"></i> 
                    <?php endif; ?>
                    <?php echo htmlspecialchars($queueNumber); ?>
                </div>
            </div>
            
            <!-- QR Code -->
            <div class="mb-6 fade-in">
                <div class="border-2 border-black rounded-lg p-4 inline-block">
                    <img src="<?php echo htmlspecialchars($qrCodeImageUrl); ?>" 
                         alt="QR Code for Queue <?php echo htmlspecialchars($queueNumber); ?>" 
                         class="w-48 h-48 mx-auto"/>
                </div>
                <p class="text-gray-500 text-xs mt-3">
                    Scan to track your queue status
                </p>
            </div>
            
            <!-- Action Button -->
            <div class="fade-in flex justify-center">
                <button onclick="window.location.href='https://qmscharlie.byethost5.com/index.php'"
                        class="bg-blue-900 text-white rounded-md py-3 px-8 text-sm hover:bg-blue-800 transition flex items-center justify-center gap-2">
                    <i class="fas fa-check"></i>
                    Finish
                </button>
            </div>
            <?php endif; ?>
        </div>
    </main>
    
    <?php include '../Footer.php'; ?>

    <?php if (!isset($displayError)): ?>
    <script>
        const queueNumber = '<?php echo addslashes($queueNumber); ?>';
        const queueType = '<?php echo $queueType; ?>';
        const qrCodeUrl = '<?php echo addslashes($qrCodeImageUrl); ?>';
        
        console.log('Queue generated:', queueNumber, '(Type:', queueType, ')');
        console.log('QR Code generated: Yes');
        console.log('Tracking URL:', '<?php echo addslashes($trackingUrl); ?>');
        
        function downloadQR() {
            // Create a temporary link to download the QR code
            const link = document.createElement('a');
            link.href = qrCodeUrl;
            link.download = 'queue-' + queueNumber + '.png';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
    <?php endif; ?>
</body>
</html>