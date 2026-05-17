<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../admin_functions.php';

include_once __DIR__ . '/auto_cancel_trigger.php';

// Get database connection
$conn = getDBConnection();

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Filters
$search = $_GET['search'] ?? '';
$dateRange = $_GET['date_range'] ?? '';
$status = $_GET['status'] ?? '';
$service = $_GET['service'] ?? '';

// Service filter
$serviceFilter = $_GET['service'] ?? '';

// Sorting - default to newest first (latest to oldest)
$sortColumn = $_GET['sort'] ?? 'created_at';
$sortDirection = strtoupper($_GET['direction'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// Allowed sort columns
$allowedSortColumns = [
    'queue_number' => 'q.queue_number',
    'student_name' => 'q.student_name',
    'status' => 'q.status',
    'created_at' => 'q.created_at',
    'counter_id' => 'q.counter_id',
    'wait_time' => 'TIMESTAMPDIFF(SECOND, q.created_at, q.served_at)'
];

$orderBy = $allowedSortColumns[$sortColumn] ?? 'q.created_at';

// Build query - only show cancelled or completed records
$where = ["DATE(q.created_at) <= CURDATE()"];
$params = [];
$types = '';

// Default filter: only show cancelled or completed (unless status filter is explicitly set)
if (!$status) {
    $where[] = "(q.status = 'cancelled' OR q.status = 'completed')";
} else {
    // If status filter is set, apply it (but only allow cancelled or completed)
    if ($status === 'cancelled' || $status === 'completed') {
        $where[] = "q.status = ?";
        $params[] = $status;
        $types .= 's';
    } else {
        // If invalid status, default to cancelled or completed
        $where[] = "(q.status = 'cancelled' OR q.status = 'completed')";
    }
}

// Service filter
if ($serviceFilter) {
    $where[] = "EXISTS (SELECT 1 FROM queue_services qs WHERE qs.queue_id = q.id AND qs.service_name = ?)";
    $params[] = $serviceFilter;
    $types .= 's';
}

if ($search) {
    $where[] = "(q.queue_number LIKE ? OR q.student_name LIKE ? OR q.student_id LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

if ($dateRange) {
    switch ($dateRange) {
        case 'today':
            $where[] = "DATE(q.created_at) = CURDATE()";
            break;
        case 'week':
            $where[] = "YEARWEEK(q.created_at) = YEARWEEK(NOW())";
            break;
        case 'month':
            $where[] = "MONTH(q.created_at) = MONTH(NOW()) AND YEAR(q.created_at) = YEAR(NOW())";
            break;
    }
}

$whereClause = implode(' AND ', $where);

// Get total count
$countQuery = "SELECT COUNT(*) as total FROM queues q WHERE $whereClause";
if ($types) {
    $countStmt = $conn->prepare($countQuery);
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
} else {
    $countResult = $conn->query($countQuery);
}
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $limit);

// Get transactions
// Handle wait_time sorting specially - need to calculate it in SELECT
$selectWaitTime = '';
$orderByClause = '';
if ($sortColumn === 'wait_time') {
    $selectWaitTime = ', TIMESTAMPDIFF(SECOND, q.created_at, q.served_at) as wait_time_seconds';
    $orderByClause = "ORDER BY wait_time_seconds $sortDirection";
} else {
    $orderByClause = "ORDER BY $orderBy $sortDirection";
}

$query = "
    SELECT 
        q.*,
        a.FullName AS handler_name,
        GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services,
        MIN(qs.service_name) as first_service_name,
        COUNT(qs.id) as services_count
        $selectWaitTime
    FROM queues q
    LEFT JOIN queue_services qs ON q.id = qs.queue_id
    LEFT JOIN Accounts a ON a.StudentID = q.worker_id
    WHERE $whereClause
    GROUP BY q.id
    $orderByClause
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($query);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$transactions = $result->fetch_all(MYSQLI_ASSOC);

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'Header.php'; ?>
    
    <main class="bg-gray-50 min-h-screen">
        <div class="py-8 px-6 md:px-10 mx-4 md:mx-8 lg:mx-12">
            <!-- Header Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold" style="color: #003366;">Transaction History</h1>
                        <p class="text-gray-600 mt-2">View and manage your past queue transactions</p>
                    </div>
                    
                    <!-- Export Button -->
                    <div class="mt-4 sm:mt-0">
                        <div class="relative" id="exportDropdown">
                            <button id="exportBtn" 
                                    class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 px-4 rounded-lg flex items-center space-x-2 <?php echo empty($transactions) ? 'opacity-50 cursor-not-allowed' : ''; ?>" 
                                    onclick="<?php echo !empty($transactions) ? 'toggleExportDropdown(event)' : ''; ?>"
                                    <?php echo empty($transactions) ? 'disabled' : ''; ?>>
                                <i class="fas fa-download text-white"></i>
                                <span>Export</span>
                                <i class="fas fa-chevron-down ml-1 text-white"></i>
                            </button>
                            
                            <!-- Dropdown Menu -->
                            <div id="exportMenu" class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-gray-200 hidden z-10">
                                <div class="py-2">
                                    <div class="px-4 py-2 text-sm font-medium text-gray-700 border-b border-gray-100">
                                        Export Format
                                    </div>
                                    <div class="py-1">
                                        <button onclick="exportToFormat('pdf')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                            <div class="w-6 h-6 bg-red-500 rounded flex items-center justify-center">
                                                <span class="text-white text-xs font-bold">PDF</span>
                                            </div>
                                            <span>PDF Document</span>
                                        </button>
                                        <button onclick="exportToFormat('excel')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                            <div class="w-6 h-6 bg-green-500 rounded flex items-center justify-center">
                                                <span class="text-white text-xs font-bold">XLS</span>
                                            </div>
                                            <span>Excel Spreadsheet</span>
                                        </button>
                                        <button onclick="exportToFormat('csv')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                            <div class="w-6 h-6 bg-blue-500 rounded flex items-center justify-center">
                                                <span class="text-white text-xs font-bold">CSV</span>
                                            </div>
                                            <span>CSV File</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search and Filter Bar -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 mb-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:space-x-4 space-y-4 lg:space-y-0">
                    <!-- Search Input -->
                    <div class="flex-1">
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-search text-gray-400"></i>
                            </div>
                            <input type="text" id="searchInput" value="<?php echo htmlspecialchars($search); ?>" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Search by queue number, student name, or ...">
                        </div>
                    </div>
                    
                    <!-- Filter Dropdowns -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:space-x-4 space-y-4 sm:space-y-0 flex-shrink-0">
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-calendar text-gray-400"></i>
                            </div>
                            <select id="dateRangeFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[180px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Select Date Range</option>
                            <option value="today" <?php echo $dateRange === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="week" <?php echo $dateRange === 'week' ? 'selected' : ''; ?>>This Week</option>
                            <option value="month" <?php echo $dateRange === 'month' ? 'selected' : ''; ?>>This Month</option>
                        </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-circle text-gray-400"></i>
                            </div>
                            <select id="statusFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[150px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <option value="">All Statuses</option>
                            <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-file-alt text-gray-400"></i>
                            </div>
                            <select id="serviceFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[150px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">All Services</option>
                                <option value="approval-letter" <?php echo $serviceFilter === 'approval-letter' ? 'selected' : ''; ?>>Approval Letter</option>
                                <option value="certificate-request" <?php echo $serviceFilter === 'certificate-request' ? 'selected' : ''; ?>>Certificate Request</option>
                                <option value="good-moral" <?php echo $serviceFilter === 'good-moral' ? 'selected' : ''; ?>>Good Moral Certificate</option>
                                <option value="insurance-payment" <?php echo $serviceFilter === 'insurance-payment' ? 'selected' : ''; ?>>Insurance Payment</option>
                                <option value="temporary-gate-pass" <?php echo $serviceFilter === 'temporary-gate-pass' ? 'selected' : ''; ?>>Temporary Gate Pass</option>
                                <option value="transcript-of-records" <?php echo $serviceFilter === 'transcript-of-records' ? 'selected' : ''; ?>>Transcript of Records</option>
                                <option value="uniform-exemption" <?php echo $serviceFilter === 'uniform-exemption' ? 'selected' : ''; ?>>Uniform Exemption</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <button id="clearFiltersBtn" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2 px-4 rounded-md flex items-center space-x-2 whitespace-nowrap border border-gray-300">
                            <i class="fas fa-sync-alt"></i>
                            <span>Clear Filters</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Transaction Table -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 border border-gray-300 rounded-t-lg">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tl-lg cursor-pointer hover:bg-gray-100" onclick="sortTable('queue_number')">
                                    <div class="flex items-center space-x-1">
                                        <span>Queue Number</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'queue_number') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('student_name')">
                                    <div class="flex items-center space-x-1">
                                        <span>Student Name</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'student_name') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300">Service Type</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('status')">
                                    <div class="flex items-center space-x-1">
                                        <span>Status</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'status') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('created_at')">
                                    <div class="flex items-center space-x-1">
                                        <span>Date & Time</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'created_at') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('wait_time')">
                                    <div class="flex items-center space-x-1">
                                        <span>Wait Time</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'wait_time') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tr-lg cursor-pointer hover:bg-gray-100" onclick="sortTable('counter_id')">
                                    <div class="flex items-center space-x-1">
                                        <span>Handled By</span>
                                        <?php 
                                        $icon = 'fa-sort';
                                        $iconColor = 'text-gray-400';
                                        if ($sortColumn === 'counter_id') {
                                            $icon = $sortDirection === 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                                            $iconColor = 'text-gray-600';
                                        }
                                        ?>
                                        <i class="fas <?php echo $icon; ?> <?php echo $iconColor; ?>"></i>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center <?php echo ($totalPages > 1) ? '' : 'rounded-b-lg'; ?>">
                                    <div class="flex flex-col items-center">
                                        <i class="fas fa-history text-gray-300 text-4xl mb-4"></i>
                                        <h3 class="text-lg font-medium text-gray-900 mb-2">No transactions found</h3>
                                        <p class="text-gray-500">Try adjusting your filters or search terms</p>
                                    </div>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php 
                            $transactionCount = count($transactions);
                            $index = 0;
                            $hasPagination = $totalPages > 1;
                            foreach ($transactions as $transaction): 
                                $index++;
                                $isLastRow = ($index === $transactionCount);
                                $firstCellClass = ($isLastRow && !$hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0 rounded-bl-lg' : (($isLastRow && $hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b border-gray-200' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200');
                                $middleCellClass = ($isLastRow && !$hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200';
                                $lastCellClass = ($isLastRow && !$hasPagination) ? 'px-6 py-4 whitespace-nowrap text-sm text-gray-900 border-b-0 rounded-br-lg' : 'px-6 py-4 whitespace-nowrap text-sm text-gray-900 border-b border-gray-200';
                            ?>
                            <tr class="hover:bg-gray-50">
                                <td class="<?php echo $firstCellClass; ?>">
                                    <div class="flex items-center">
                                        <?php if ($transaction['queue_type'] === 'priority'): ?>
                                        <i class="fas fa-star mr-2" style="color: #DAA520;"></i>
                                        <?php endif; ?>
                                        <span class="text-sm font-medium" style="color: <?php echo $transaction['queue_type'] === 'priority' ? '#DAA520' : '#003366'; ?>;"><?php echo htmlspecialchars($transaction['queue_number']); ?></span>
                                    </div>
                                </td>
                                <td class="<?php echo $middleCellClass; ?>">
                                    <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($transaction['student_name']); ?></div>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($transaction['student_id']); ?></div>
                                </td>
                                <td class="<?php echo $middleCellClass; ?>">
                                        <?php 
                                    $serviceCount = (int)($transaction['services_count'] ?? 0);
                                    $firstService = $transaction['first_service_name'] ?? '';
                                    
                                    // Convert service code to display name
                                    $serviceDisplayNames = [
                                        'good-moral' => 'Good Moral',
                                        'insurance-payment' => 'Insurance Payment',
                                        'approval-letter' => 'Approval Letter',
                                        'temporary-gate-pass' => 'Temporary Gate Pass',
                                        'certificate-request' => 'Certificate Request',
                                        'transcript-of-records' => 'Transcript of Records',
                                        'uniform-exemption' => 'Uniform Exemption'
                                    ];
                                    
                                    // Service icons mapping
                                    $serviceIcons = [
                                        'good-moral' => ['icon' => 'fa-star', 'color' => '#FFD700'],
                                        'insurance-payment' => ['icon' => 'fa-money-bill-wave', 'color' => '#10B981'],
                                        'approval-letter' => ['icon' => 'fa-file-signature', 'color' => '#3B82F6'],
                                        'temporary-gate-pass' => ['icon' => 'fa-id-card', 'color' => '#8B5CF6'],
                                        'certificate-request' => ['icon' => 'fa-id-card', 'color' => '#10B981'],
                                        'transcript-of-records' => ['icon' => 'fa-file-alt', 'color' => '#3B82F6'],
                                        'uniform-exemption' => ['icon' => 'fa-tshirt', 'color' => '#F59E0B']
                                    ];
                                    
                                    // Format service name (handle parenthetical info like "uniform-exemption (Second coursers)")
                                    $baseService = $firstService;
                                    $displayName = $firstService;
                                    if (preg_match('/^([a-z-]+)\s*(\(.+\))$/i', $firstService, $matches)) {
                                        $baseService = $matches[1];
                                        $additionalInfo = $matches[2];
                                        $displayName = ($serviceDisplayNames[$baseService] ?? ucwords(str_replace('-', ' ', $baseService))) . ' ' . $additionalInfo;
                                    } else {
                                        $displayName = $serviceDisplayNames[$firstService] ?? ucwords(str_replace('-', ' ', $firstService));
                                    }
                                    
                                    $serviceIcon = $serviceIcons[$baseService] ?? ['icon' => 'fa-file', 'color' => '#6B7280'];
                                    
                                    if ($serviceCount > 1) {
                                        $additionalCount = $serviceCount - 1;
                                        echo '<div class="flex items-center space-x-2"><i class="fas ' . $serviceIcon['icon'] . ' mr-2" style="color: ' . $serviceIcon['color'] . ';"></i><span class="text-sm text-gray-900">' . htmlspecialchars($displayName) . ' <span class="text-blue-600 font-semibold">+' . $additionalCount . '</span></span></div>';
                                    } else {
                                        echo '<div class="flex items-center space-x-2"><i class="fas ' . $serviceIcon['icon'] . ' mr-2" style="color: ' . $serviceIcon['color'] . ';"></i><span class="text-sm text-gray-900">' . htmlspecialchars($displayName ?: 'N/A') . '</span></div>';
                                    }
                                    ?>
                                </td>
                                <td class="<?php echo $middleCellClass; ?>">
                                    <?php
                                    $statusColors = [
                                        'completed' => 'bg-green-100 text-green-800',
                                        'stalled' => 'bg-yellow-100 text-yellow-800',
                                        'skipped' => 'bg-red-100 text-red-800',
                                        'cancelled' => '', // Use inline style instead
                                        'waiting' => 'bg-blue-100 text-blue-800',
                                        'serving' => 'bg-purple-100 text-purple-800'
                                    ];
                                    $statusColor = $statusColors[$transaction['status']] ?? 'bg-gray-100 text-gray-800';
                                    $isCancelled = $transaction['status'] === 'cancelled';
                                    ?>
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $statusColor; ?>" <?php echo $isCancelled ? 'style="background-color: #FEE2E2; color: #991B1B;"' : ''; ?>>
                                        <?php echo ucfirst($transaction['status']); ?>
                                    </span>
                                </td>
                                <td class="<?php echo $middleCellClass; ?>">
                                    <?php 
                                    $datetime = new DateTime($transaction['created_at']);
                                    echo $datetime->format('M d, Y');
                                    ?>
                                    <div class="text-gray-500"><?php echo $datetime->format('g:i A'); ?></div>
                                </td>
                                <td class="<?php echo $middleCellClass; ?>">
                                    <?php 
                                    if ($transaction['served_at'] && $transaction['created_at']) {
                                        $created = new DateTime($transaction['created_at']);
                                        $served = new DateTime($transaction['served_at']);
                                        $diff = $created->diff($served);
                                        
                                        // Calculate total minutes including days
                                        $totalMinutes = (($diff->d * 24 + $diff->h) * 60) + $diff->i;
                                        $seconds = $diff->s;
                                        
                                        // If 60 minutes or more, show hours and minutes (no seconds)
                                        if ($totalMinutes >= 60) {
                                            $hours = floor($totalMinutes / 60);
                                            $minutes = $totalMinutes % 60;
                                            echo $hours . ($hours == 1 ? ' hour ' : ' hours ') . $minutes . ($minutes == 1 ? ' min' : ' mins');
                                        } else {
                                            // Under 60 minutes: show minutes and seconds
                                            if ($totalMinutes > 0 && $seconds > 0) {
                                                echo $totalMinutes . ($totalMinutes == 1 ? ' min ' : ' mins ') . $seconds . ($seconds == 1 ? ' sec' : ' secs');
                                            } elseif ($totalMinutes > 0) {
                                                echo $totalMinutes . ($totalMinutes == 1 ? ' min' : ' mins');
                                            } elseif ($seconds > 0) {
                                                echo $seconds . ($seconds == 1 ? ' sec' : ' secs');
                                            } else {
                                                echo '0 secs';
                                            }
                                        }
                                    } else {
                                        echo '--';
                                    }
                                    ?>
                                </td>
                                <td class="<?php echo $lastCellClass; ?>">
                                    <?php 
                                    $handlerName = $transaction['handler_name'] ?? '';
                                    if ($handlerName !== ''): ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                            <?php echo htmlspecialchars($handlerName); ?>
                                        </span>
                                    <?php elseif (!empty($transaction['counter_id'])): ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                                            Counter <?php echo htmlspecialchars($transaction['counter_id']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">--</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="bg-white border-l border-r border-b border-gray-300 rounded-b-lg px-6 py-4" style="background-color: #F9FAFB;">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-sm mb-4 sm:mb-0" style="color: #485563;">
                    Showing <?php echo min($offset + 1, $totalRows); ?> to <?php echo min($offset + $limit, $totalRows); ?> of <?php echo $totalRows; ?> results
                </div>
                <div class="flex items-center space-x-2">
                        <?php 
                        // Build base URL with all filters and sort parameters
                        $baseUrl = '?';
                        $urlParams = [];
                        if ($search) $urlParams[] = 'search=' . urlencode($search);
                        if ($dateRange) $urlParams[] = 'date_range=' . urlencode($dateRange);
                        if ($status) $urlParams[] = 'status=' . urlencode($status);
                        if ($serviceFilter) $urlParams[] = 'service=' . urlencode($serviceFilter);
                        if ($sortColumn && $sortColumn !== 'created_at') $urlParams[] = 'sort=' . urlencode($sortColumn);
                        if ($sortDirection && $sortDirection !== 'DESC') $urlParams[] = 'direction=' . urlencode(strtolower($sortDirection));
                        $urlSuffix = !empty($urlParams) ? '&' . implode('&', $urlParams) : '';
                        ?>
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?><?php echo $urlSuffix; ?>" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        &lt; Previous
                    </a>
                        <?php else: ?>
                        <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                            &lt; Previous
                        </span>
                        <?php endif; ?>
                        
                        <?php 
                        // Show first page
                        if ($page > 3): ?>
                        <a href="?page=1<?php echo $urlSuffix; ?>" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                            1
                        </a>
                        <?php if ($page > 4): ?>
                        <span class="px-2 text-sm" style="color: #687280;">...</span>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                        <?php 
                        // Show pages around current page
                        $startPage = max(1, $page - 1);
                        $endPage = min($totalPages, $page + 1);
                        for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?php echo $i; ?><?php echo $urlSuffix; ?>" class="px-3 py-2 text-sm font-medium rounded-md border <?php echo $i === $page ? '' : ''; ?>" style="<?php echo $i === $page ? 'color: #FFFFFF; background-color: #004178; border-color: #004178;' : 'color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;'; ?>">
                        <?php echo $i; ?>
                    </a>
                    <?php endfor; ?>
                        
                        <?php 
                        // Show last page
                        if ($page < $totalPages - 2): ?>
                        <?php if ($page < $totalPages - 3): ?>
                        <span class="px-2 text-sm" style="color: #687280;">...</span>
                        <?php endif; ?>
                        <a href="?page=<?php echo $totalPages; ?><?php echo $urlSuffix; ?>" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                            <?php echo $totalPages; ?>
                        </a>
                        <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?><?php echo $urlSuffix; ?>" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        Next &gt;
                    </a>
                        <?php else: ?>
                        <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                            Next &gt;
                        </span>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
    
    <?php include '../../Footer.php'; ?>
    
    <!-- Queue Limit Modal -->
    <?php include 'queue_limit_modal.php'; ?>
    
    <script>
        // Toggle export dropdown
        function toggleExportDropdown(event) {
            event.preventDefault();
            event.stopPropagation();
            
            const menu = document.getElementById('exportMenu');
            if (menu.classList.contains('hidden')) {
                menu.classList.remove('hidden');
            } else {
                menu.classList.add('hidden');
            }
        }
        
        // Close export dropdown
        function closeExportDropdown() {
            document.getElementById('exportMenu').classList.add('hidden');
        }
        
        // Export to format
        function exportToFormat(format) {
            closeExportDropdown();
            
            // Build export URL with current filters
            const params = new URLSearchParams(window.location.search);
            params.set('format', format);
            
            // Open export in new window
            window.location.href = 'export_history.php?' + params.toString();
        }
        
        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const exportDropdown = document.getElementById('exportDropdown');
            if (!exportDropdown.contains(event.target)) {
                closeExportDropdown();
            }
        });
        
        // Sort table
        function sortTable(column) {
            const urlParams = new URLSearchParams(window.location.search);
            const currentSort = urlParams.get('sort');
            const currentDirection = urlParams.get('direction') || 'desc';
            
            // Toggle direction if same column, otherwise default to asc
            if (currentSort === column) {
                urlParams.set('direction', currentDirection === 'asc' ? 'desc' : 'asc');
            } else {
                urlParams.set('sort', column);
                urlParams.set('direction', 'asc');
            }
            
            // Reset to page 1 when sorting
            urlParams.set('page', '1');
            
            window.location.href = '?' + urlParams.toString();
        }
        
        // Setup event listeners for filters
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchInput');
            const dateRangeFilter = document.getElementById('dateRangeFilter');
            const statusFilter = document.getElementById('statusFilter');
            const serviceFilter = document.getElementById('serviceFilter');
            const clearFiltersBtn = document.getElementById('clearFiltersBtn');
            
            // Search input with debounce
            let searchTimeout;
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(function() {
                        applyFilters();
                    }, 300);
                });
            }
            
            // Filter dropdowns
            if (dateRangeFilter) {
                dateRangeFilter.addEventListener('change', applyFilters);
            }
            if (statusFilter) {
                statusFilter.addEventListener('change', applyFilters);
            }
            if (serviceFilter) {
                serviceFilter.addEventListener('change', applyFilters);
            }
            
            // Clear filters button
            if (clearFiltersBtn) {
                clearFiltersBtn.addEventListener('click', clearFilters);
            }
        });
        
        // Apply filters and reload page
        function applyFilters() {
            const urlParams = new URLSearchParams();
            
            // Get current sort parameters
            const currentUrlParams = new URLSearchParams(window.location.search);
            const sort = currentUrlParams.get('sort');
            const direction = currentUrlParams.get('direction');
            
            if (sort) urlParams.set('sort', sort);
            if (direction) urlParams.set('direction', direction);
            
            // Get filter values
            const searchInput = document.getElementById('searchInput');
            const dateRangeFilter = document.getElementById('dateRangeFilter');
            const statusFilter = document.getElementById('statusFilter');
            const serviceFilter = document.getElementById('serviceFilter');
            
            if (searchInput && searchInput.value.trim()) {
                urlParams.set('search', searchInput.value.trim());
            }
            
            if (dateRangeFilter && dateRangeFilter.value) {
                urlParams.set('date_range', dateRangeFilter.value);
            }
            
            if (statusFilter && statusFilter.value) {
                urlParams.set('status', statusFilter.value);
            }
            
            if (serviceFilter && serviceFilter.value) {
                urlParams.set('service', serviceFilter.value);
            }
            
            // Reset to page 1 when filtering
            urlParams.set('page', '1');
            
            window.location.href = 'History.php?' + urlParams.toString();
        }
        
        // Clear all filters
        function clearFilters() {
            const urlParams = new URLSearchParams();
            
            // Preserve sort parameters
            const currentUrlParams = new URLSearchParams(window.location.search);
            const sort = currentUrlParams.get('sort');
            const direction = currentUrlParams.get('direction');
            
            if (sort) urlParams.set('sort', sort);
            if (direction) urlParams.set('direction', direction);
            
            // Reset to page 1
            urlParams.set('page', '1');
            
            window.location.href = 'History.php?' + urlParams.toString();
        }
    </script>
</body>
</html>