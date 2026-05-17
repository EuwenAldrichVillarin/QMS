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

// Initialize variables to prevent undefined variable errors
$queueNumber = '';
$queueType = 'regular';
$queueGenerated = false;

// Validate required data
if (empty($studentData['full_name']) || empty($studentData['student_id'])) {
    header("Location: index.php");
    exit();
}

try {
    // Get database connection
    $conn = getDBConnection();
    
    // Determine queue type - check both session variable formats
    $queueType = 'regular'; // default
    if (isset($_SESSION['priority_group']) && $_SESSION['priority_group'] === 'yes') {
        $queueType = 'priority';
    } elseif ($priorityGroup === 'yes') {
        $queueType = 'priority';
    }
    
    // Generate queue number
    $queueNumber = generateQueueNumber($conn, $queueType);
    
    // Prepare queue data
    $queueData = [
        'queue_number' => $queueNumber,
        'queue_type' => $queueType,
        'student_name' => $studentData['full_name'],
        'student_id' => $studentData['student_id'],
        'year_level' => $studentData['year_level'],
        'course_program' => $studentData['course_program'],
        'services_count' => count($selectedServices),
        'has_qr' => 0,
        'qr_code_url' => null
    ];
    
    // Insert queue record
    $queueId = insertQueueRecord($conn, $queueData);
    
    // Insert selected services
    if (!empty($selectedServices)) {
        insertQueueServices($conn, $queueId, $selectedServices);
    }
    
    // Log queue generation
    logQueueAction($conn, $queueId, 'generated', 'Queue number generated without QR code - Type: ' . $queueType);
    
    // Close connection
    $conn->close();
    
    // Log successful queue generation
    error_log("Queue successfully generated: $queueNumber (Type: $queueType, Student: {$studentData['student_id']})");
    
    // Mark as successfully generated
    $queueGenerated = true;
    
    // Clear session data after successful generation
    unset($_SESSION['fullname'], $_SESSION['studentid'], $_SESSION['yearlevel'], 
          $_SESSION['courseprogram'], $_SESSION['selected_services'], 
          $_SESSION['priority_group'], $_SESSION['generate_qr']);
    
} catch (Throwable $e) {
    error_log("Error in QueueNumber.php: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Mark as failed
    $queueGenerated = false;
    
    // Check for common errors and provide more specific messages
    $errorMessage = $e->getMessage();
    $userMessage = "An error occurred while generating your queue number. Please try again.";
    
    // Provide user-friendly error messages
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
    
    // Show error page instead of dying
    $queueGenerated = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title><?php echo $queueGenerated ? 'Queue Number Generated' : 'Queue Generation Error'; ?> - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body { font-family: 'Poppins', sans-serif; }
        .success-animation {
            animation: bounceIn 0.6s ease-out;
        }
        @keyframes bounceIn {
            0% { transform: scale(0.3); opacity: 0; }
            50% { transform: scale(1.05); }
            70% { transform: scale(0.9); }
            100% { transform: scale(1); opacity: 1; }
        }
        .fade-in {
            animation: fadeInUp 0.8s ease-out;
        }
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
            
            <?php if ($queueGenerated): ?>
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
            <?php else: ?>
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
                <?php echo htmlspecialchars($userMessage ?? 'An unexpected error occurred.'); ?>
            </p>
            
            <div class="fade-in flex justify-center">
                <button onclick="window.location.href='QueueRequest.php'"
                        class="bg-blue-900 text-white rounded-md py-3 px-8 text-sm hover:bg-blue-800 transition flex items-center justify-center gap-2">
                    <i class="fas fa-arrow-left"></i>
                    Try Again
                </button>
            </div>
            <?php endif; ?>
            
            <?php if ($queueGenerated): ?>
            <!-- Queue Number (only show if successful) -->
            <div class="mb-6 fade-in">
                <h3 class="text-blue-900 font-bold text-2xl mb-2 text-center">Your Queue Number<br></h3>
           		<div class="flex items-center justify-center text-6xl font-black mb-4" style="color: <?php echo $queueType === 'priority' ? '#DAA520' : '#000000'; ?>; padding-top: 80px; padding-bottom: 80px;">                    
                    <?php if ($queueType === 'priority'): ?>
                        <i class="fas fa-star text-2xl mr-2" style="color: #DAA520;"></i> 
                    <?php endif; ?>
                    <?php echo htmlspecialchars($queueNumber); ?>
                </div>
                <p class="text-gray-500 text-sm text-center mx-auto" style="max-width: fit-content; padding-left: 80px; padding-right: 80px;">
                    Please take a seat and wait for your queue number to appear on the screen.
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

    <?php if ($queueGenerated): ?>
    <script>
        // Log queue number generation for analytics
        const queueNumber = '<?php echo addslashes($queueNumber); ?>';
        const queueType = '<?php echo $queueType; ?>';
        
        console.log('Queue number generated:', queueNumber, '(Type:', queueType, ')');
    </script>
    <?php endif; ?>
</body>
</html>