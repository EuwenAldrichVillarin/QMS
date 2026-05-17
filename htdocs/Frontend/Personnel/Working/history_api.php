<?php
/**
 * Backend API for Working Transaction History
 * Returns transaction history filtered by worker's counter for working accounts
 * Returns all transaction history for admin accounts
 */

session_start();
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../admin_functions.php';

header('Content-Type: application/json; charset=utf-8');

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}

$userRole = strtolower($_SESSION['user']['role'] ?? '');

$studentId = $_SESSION['user']['studentId'];
$counterNumber = $_SESSION['user']['counterNumber'] ?? null;
$isAdmin = ($userRole === 'admin');

// For working accounts, require counter assignment
if (!$isAdmin && !$counterNumber) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No counter assignment found']);
    exit;
}

$conn = getDBConnection();

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Filters
$search = $_GET['search'] ?? '';
$dateRange = $_GET['date_range'] ?? '';
$status = $_GET['status'] ?? '';
$service = $_GET['service'] ?? '';

// Sorting - default to newest first (latest to oldest)
$sortColumn = $_GET['sort_column'] ?? 'created_at';
$sortDirection = strtoupper($_GET['sort_direction'] ?? 'DESC');

// Validate sort column to prevent SQL injection
$allowedColumns = ['queue_number', 'student_name', 'status', 'created_at', 'served_at'];
if (!in_array($sortColumn, $allowedColumns)) {
    $sortColumn = 'created_at';
}

// Validate sort direction
if ($sortDirection !== 'ASC' && $sortDirection !== 'DESC') {
    $sortDirection = 'DESC';
}

// Build query - filter by counter_id only for working accounts, only show cancelled or completed
$where = ["DATE(q.created_at) <= CURDATE()", "(q.status = 'cancelled' OR q.status = 'completed')"];
$params = [];
$types = '';

// Only filter by counter_id for working accounts (not admin)
if (!$isAdmin && $counterNumber) {
    $where[] = "q.counter_id = ?";
    $params[] = $counterNumber;
    $types = 'i';
}

if ($search) {
    $where[] = "(q.queue_number LIKE ? OR q.student_name LIKE ? OR q.student_id LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

if ($status) {
    $where[] = "q.status = ?";
    $params[] = $status;
    $types .= 's';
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

// Service filter
if ($service) {
    $where[] = "EXISTS (
        SELECT 1 FROM queue_services qs 
        WHERE qs.queue_id = q.id 
        AND qs.service_name LIKE ?
    )";
    $serviceTerm = "%$service%";
    $params[] = $serviceTerm;
    $types .= 's';
}

$whereClause = implode(' AND ', $where);

// Get total count
$countQuery = "
    SELECT COUNT(DISTINCT q.id) as total 
    FROM queues q
    WHERE $whereClause
";

$countStmt = $conn->prepare($countQuery);
if ($types) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $limit);
$countStmt->close();

// Get transactions - build ORDER BY clause safely
$orderByClause = "ORDER BY q.$sortColumn $sortDirection";

$query = "
    SELECT 
        q.*,
        GROUP_CONCAT(qs.service_name SEPARATOR ', ') as services
    FROM queues q
    LEFT JOIN queue_services qs ON q.id = qs.queue_id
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
$transactions = [];

// Service name formatting function
function formatServiceName($serviceName) {
    $serviceDisplayNames = [
        'good-moral' => 'Good Moral',
        'insurance-payment' => 'Insurance Payment',
        'approval-letter' => 'Approval Letter',
        'temporary-gate-pass' => 'Temporary Gate Pass',
        'certificate-request' => 'Certificate Request',
        'transcript-of-records' => 'Transcript of Records',
        'uniform-exemption' => 'Uniform Exemption'
    ];
    
    // Check if service name contains parentheses (like "uniform-exemption (Second coursers)")
    if (preg_match('/^([a-z-]+)\s*(\(.+\))$/i', $serviceName, $matches)) {
        $baseService = $matches[1];
        $additionalInfo = $matches[2];
        $formatted = $serviceDisplayNames[$baseService] ?? ucwords(str_replace('-', ' ', $baseService));
        return $formatted . ' ' . $additionalInfo;
    }
    
    return $serviceDisplayNames[$serviceName] ?? ucwords(str_replace('-', ' ', $serviceName));
}

while ($row = $result->fetch_assoc()) {
    // Format transaction data
    $createdAt = new DateTime($row['created_at']);
    
    $waitTime = '--';
    if ($row['served_at'] && $row['created_at']) {
        $created = new DateTime($row['created_at']);
        $served = new DateTime($row['served_at']);
        $diff = $created->diff($served);
        
        // Calculate total minutes including days
        $totalMinutes = (($diff->d * 24 + $diff->h) * 60) + $diff->i;
        $seconds = $diff->s;
        
        // If 60 minutes or more, show hours and minutes (no seconds)
        if ($totalMinutes >= 60) {
            $hours = floor($totalMinutes / 60);
            $minutes = $totalMinutes % 60;
            $waitTime = $hours . ($hours == 1 ? ' hour ' : ' hours ') . $minutes . ($minutes == 1 ? ' min' : ' mins');
        } else {
            // Under 60 minutes: show minutes and seconds
            if ($totalMinutes > 0 && $seconds > 0) {
                $waitTime = $totalMinutes . ($totalMinutes == 1 ? ' min ' : ' mins ') . $seconds . ($seconds == 1 ? ' sec' : ' secs');
            } elseif ($totalMinutes > 0) {
                $waitTime = $totalMinutes . ($totalMinutes == 1 ? ' min' : ' mins');
            } elseif ($seconds > 0) {
                $waitTime = $seconds . ($seconds == 1 ? ' sec' : ' secs');
            } else {
                $waitTime = '0 secs';
            }
        }
    }
    
    $services = $row['services'] ? explode(', ', $row['services']) : [];
    
    $transactions[] = [
        'id' => $row['id'],
        'queueNumber' => $row['queue_number'],
        'studentName' => $row['student_name'],
        'studentId' => $row['student_id'],
        'serviceType' => !empty($services) ? formatServiceName($services[0]) : 'N/A',
        'additionalServices' => count($services) - 1,
        'status' => $row['status'],
        'dateTime' => $createdAt->format('M d, Y'),
        'time' => $createdAt->format('g:i A'),
        'waitTime' => $waitTime,
        'priority' => $row['queue_type'] === 'priority' ? 'priority' : 'regular'
    ];
}

$stmt->close();
$conn->close();

echo json_encode([
    'success' => true,
    'transactions' => $transactions,
    'totalPages' => $totalPages,
    'currentPage' => $page,
    'totalResults' => $totalRows
]);
?>

