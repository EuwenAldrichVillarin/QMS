<?php
/**
 * PC Counter Management Tool
 * Admin interface to view and manage PC-to-counter assignments
 */

session_start();

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../Personnel/pc_counter_config.php';

// Establish DB connection
$conn = null;
try {
    $conn = getDBConnection();
} catch (Exception $e) {
    // If DB cannot connect, continue but show warning later
    $conn = null;
}

// Check if user is admin (only admins should access this tool)
$isAdmin = isset($_SESSION['user']) && strtolower($_SESSION['user']['role'] ?? '') === 'admin';
if (!$isAdmin) {
    header('Location: /login');
    exit;
}

$currentPCId = getPCIdentifier();
$currentPCCounter = getPCCounter();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PC Counter Management</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8 max-w-6xl">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h1 class="text-3xl font-bold text-gray-800 mb-2">
                <i class="fas fa-desktop text-blue-600 mr-2"></i>
                PC Counter Management
            </h1>
            <p class="text-gray-600">Configure which counter each PC is assigned to</p>
        </div>

        <!-- Current PC Info -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4 flex items-center">
                <i class="fas fa-laptop text-green-600 mr-2"></i>
                Current PC Information
            </h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div class="bg-blue-50 p-4 rounded-lg">
                    <div class="text-sm text-gray-600 mb-1">PC Identifier</div>
                    <div class="text-lg font-mono font-bold text-blue-800">
                        <?php echo htmlspecialchars($currentPCId); ?>
                    </div>
                </div>
                <div class="bg-<?php echo $currentPCCounter ? 'green' : 'red'; ?>-50 p-4 rounded-lg">
                    <div class="text-sm text-gray-600 mb-1">Assigned Counter</div>
                    <div class="text-lg font-bold text-<?php echo $currentPCCounter ? 'green' : 'red'; ?>-800">
                        <?php if ($currentPCCounter): ?>
                            <i class="fas fa-check-circle mr-1"></i>
                            Counter <?php echo $currentPCCounter; ?>
                            <?php if ($currentPCCounter == 4): ?>
                                <span class="text-sm font-normal">(Priority)</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            Not Configured
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- All PC Mappings -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4 flex items-center">
                <i class="fas fa-list text-purple-600 mr-2"></i>
                All PC-to-Counter Mappings
            </h2>
            
            <?php if (empty($PC_COUNTER_MAP)): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4">
                    <div class="flex">
                        <i class="fas fa-exclamation-triangle text-yellow-600 mr-3 mt-1"></i>
                        <div>
                            <p class="font-semibold text-yellow-800">No PCs Configured</p>
                            <p class="text-yellow-700 text-sm mt-1">
                                Please edit <code class="bg-yellow-100 px-2 py-1 rounded">Frontend/Personnel/pc_counter_config.php</code> 
                                to add PC mappings.
                            </p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    PC Identifier
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Counter
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Type
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php 
                            // Get active counter assignments from database
                            $activeCounters = [];
                            try {
                                $stmt = $conn->query("
                                    SELECT counter_number, student_id 
                                    FROM counter_assignments 
                                    WHERE is_active = 1
                                ");
                                while ($row = $stmt->fetch_assoc()) {
                                    $activeCounters[$row['counter_number']] = $row['student_id'];
                                }
                            } catch (Exception $e) {
                                // Ignore errors
                            }
                            
                            foreach ($PC_COUNTER_MAP as $pcId => $counter): 
                                $isCurrentPC = ($pcId === $currentPCId);
                                $isOccupied = isset($activeCounters[$counter]);
                                $counterType = ($counter == 4) ? 'Priority' : 'Regular';
                            ?>
                                <tr class="<?php echo $isCurrentPC ? 'bg-blue-50' : ''; ?>">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <i class="fas fa-desktop text-gray-400 mr-2"></i>
                                            <div class="text-sm font-medium text-gray-900 font-mono">
                                                <?php echo htmlspecialchars($pcId); ?>
                                                <?php if ($isCurrentPC): ?>
                                                    <span class="ml-2 px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                                        This PC
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="text-lg font-bold text-blue-600">
                                            Counter <?php echo $counter; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full 
                                            <?php echo $counter == 4 ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-800'; ?>">
                                            <?php echo $counterType; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($isOccupied): ?>
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                                                <i class="fas fa-user mr-1"></i>
                                                Occupied
                                            </span>
                                        <?php else: ?>
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                                                <i class="fas fa-check mr-1"></i>
                                                Available
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Active Assignments -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold mb-4 flex items-center">
                <i class="fas fa-users text-orange-600 mr-2"></i>
                Currently Active Assignments
            </h2>
            
            <?php
            try {
                $stmt = $conn->query("
                    SELECT 
                        ca.counter_number,
                        ca.student_id,
                        ca.assigned_at,
                        a.FullName,
                        a.Role
                    FROM counter_assignments ca
                    LEFT JOIN Accounts a ON ca.student_id = a.StudentID
                    WHERE ca.is_active = 1
                    ORDER BY ca.counter_number
                ");
                
                if ($stmt->num_rows > 0):
            ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Counter</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned At</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php while ($row = $stmt->fetch_assoc()): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="text-lg font-bold text-blue-600">
                                                Counter <?php echo $row['counter_number']; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars($row['FullName'] ?? 'Unknown'); ?>
                                            </div>
                                            <div class="text-sm text-gray-500">
                                                ID: <?php echo htmlspecialchars($row['student_id']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full 
                                                <?php echo strtolower($row['Role']) === 'admin' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'; ?>">
                                                <?php echo htmlspecialchars($row['Role']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M d, Y h:i A', strtotime($row['assigned_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-2"></i>
                        <p>No active assignments</p>
                    </div>
                <?php endif; ?>
            <?php
            } catch (Exception $e) {
                echo '<div class="bg-red-50 border-l-4 border-red-400 p-4">';
                echo '<p class="text-red-800">Error loading active assignments: ' . htmlspecialchars($e->getMessage()) . '</p>';
                echo '</div>';
            }
            ?>
        </div>

        <!-- Instructions -->
        <div class="bg-blue-50 rounded-lg p-6 mb-6">
            <h3 class="text-lg font-semibold text-blue-900 mb-3">
                <i class="fas fa-info-circle mr-2"></i>
                How to Configure PCs
            </h3>
            <ol class="list-decimal list-inside space-y-2 text-blue-800">
                <li>On each PC, visit this page to see its identifier</li>
                <li>Edit <code class="bg-blue-100 px-2 py-1 rounded">Frontend/Personnel/pc_counter_config.php</code></li>
                <li>Add each PC's identifier to the <code class="bg-blue-100 px-2 py-1 rounded">$PC_COUNTER_MAP</code> array</li>
                <li>Assign counter numbers 1-4 (Counter 4 is for priority queues)</li>
                <li>Save the file and refresh this page to verify</li>
            </ol>
        </div>

        <!-- Actions -->
        <div class="flex gap-4">
            <a href="/login" 
               class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-6 rounded-lg text-center transition">
                <i class="fas fa-sign-in-alt mr-2"></i>
                Go to Login
            </a>
            <a href="Admin/Dashboard.php" 
               class="flex-1 bg-gray-600 hover:bg-gray-700 text-white font-semibold py-3 px-6 rounded-lg text-center transition">
                <i class="fas fa-gauge-high mr-2"></i>
                Admin Dashboard
            </a>
        </div>
    </div>
</body>
</html>
<?php
// Close DB connection if opened
if ($conn instanceof mysqli) {
    $conn->close();
}
?>
