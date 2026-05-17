<?php
session_start();
require_once __DIR__ . '/../../config.php';

// Get queue number from URL
$queueNumber = $_GET['queue'] ?? '';

if (empty($queueNumber)) {
    header("Location: index.php");
    exit();
}

try {
    $conn = getDBConnection();
    
    // Get queue details
    $stmt = $conn->prepare("
        SELECT * FROM queues 
        WHERE queue_number = ? 
        AND DATE(created_at) = CURDATE()
        LIMIT 1
    ");
    
    $stmt->bind_param("s", $queueNumber);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $conn->close();
        header("Location: index.php");
        exit();
    }
    
    $queueData = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    
} catch (Exception $e) {
    error_log("Error in thankyou.php: " . $e->getMessage());
    header("Location: index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title>Thank You - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>
<body class="bg-white text-gray-700 flex flex-col min-h-screen">
    <?php include 'Header.php'; ?>
    
    <main class="flex-grow flex items-center justify-center pt-12 pb-6" style="background-image: linear-gradient(135deg, rgba(227, 242, 253, 0.3) 0%, rgba(225, 233, 240, 0.3) 20%, rgba(223, 227, 238, 0.3) 40%, rgba(212, 217, 232, 0.3) 60%, rgba(200, 208, 224, 0.3) 80%, rgba(188, 199, 216, 0.3) 100%), url('../Assests/Phone Background.png'); background-size: cover; background-position: center; background-repeat: no-repeat;">
        <div class="w-full max-w-md px-4">
            <div class="bg-white rounded-lg shadow-lg p-8 text-center">
                <!-- Success Icon -->
                <div class="mb-6">
                    <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto">
                        <i class="fas fa-check-circle text-green-600 text-5xl"></i>
                    </div>
                </div>
                
                <!-- Thank You Message -->
                <h1 class="text-3xl font-bold text-blue-900 mb-4">Thank You!</h1>
                <p class="text-gray-600 mb-2">Your queue has been completed.</p>
                <p class="text-gray-600 mb-6">We hope you had a great experience with our service.</p>
                
                <!-- Queue Number -->
                <div class="bg-blue-50 rounded-lg p-4">
                    <p class="text-sm text-gray-600 mb-1">Queue Number</p>
                    <p class="text-2xl font-bold text-blue-900"><?php echo htmlspecialchars($queueNumber); ?></p>
                </div>
            </div>
        </div>
    </main>
    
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

