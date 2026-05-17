<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../admin_functions.php';

// Get export format
$format = $_GET['format'] ?? 'csv';

// Get filters from URL
$search = $_GET['search'] ?? '';
$statusFilter = $_GET['status'] ?? '';

// Get database connection
$conn = getDBConnection();

// Build query
$where = [];
$params = [];
$types = '';

if ($search) {
    $where[] = "(FullName LIKE ? OR StudentID LIKE ? OR Email LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get all users (no limit for export)
$query = "SELECT StudentID, FullName, Email, Course, YearLevel, Role, LastActivity FROM Accounts $whereClause ORDER BY FullName ASC";

$stmt = $conn->prepare($query);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$users = [];

// Get current time for active/inactive calculation
$currentTime = time();
$activeThreshold = 300; // 5 minutes

while ($r = $result->fetch_assoc()) {
    $role = !empty($r['Role']) ? trim($r['Role']) : 'Working';
    
    // Determine active/inactive status
    $status = 'inactive';
    $lastActive = 'Never';
    
    if (!empty($r['LastActivity'])) {
        $lastActivityTime = strtotime($r['LastActivity']);
        if ($lastActivityTime && $lastActivityTime > 0) {
            $timeDiff = $currentTime - $lastActivityTime;
            if ($timeDiff < $activeThreshold) {
                $status = 'active';
            }
            
            if ($timeDiff < 60) {
                $lastActive = 'Just now';
            } elseif ($timeDiff < 3600) {
                $minutes = floor($timeDiff / 60);
                $lastActive = $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
            } elseif ($timeDiff < 86400) {
                $hours = floor($timeDiff / 3600);
                $lastActive = $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
            } else {
                $lastActive = date('M d, Y H:i', $lastActivityTime);
            }
        }
    }
    
    // Apply status filter if specified
    if ($statusFilter !== '' && $status !== $statusFilter) {
        continue;
    }
    
    $users[] = [
        'idNumber' => $r['StudentID'],
        'name' => $r['FullName'],
        'email' => $r['Email'],
        'course' => $r['Course'],
        'yearLevel' => $r['YearLevel'],
        'role' => $role,
        'status' => $status,
        'lastActive' => $lastActive
    ];
}

$stmt->close();
$conn->close();

// Export based on format
switch ($format) {
    case 'pdf':
        exportToPDF($users);
        break;
    case 'excel':
        exportToExcel($users);
        break;
    case 'csv':
    default:
        exportToCSV($users);
        break;
}

// Export to CSV
function exportToCSV($users) {
    $filename = "users_" . date('Y-m-d_His') . ".csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for UTF-8
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Headers
    fputcsv($output, [
        'ID Number',
        'Full Name',
        'Email',
        'Course/Program',
        'Year Level',
        'Role',
        'Status',
        'Last Active'
    ]);
    
    // Data rows
    foreach ($users as $user) {
        fputcsv($output, [
            $user['idNumber'],
            $user['name'],
            $user['email'],
            $user['course'],
            $user['yearLevel'],
            $user['role'],
            ucfirst($user['status']),
            $user['lastActive']
        ]);
    }
    
    fclose($output);
    exit();
}

// Export to Excel (using HTML table method - compatible with Excel)
function exportToExcel($users) {
    $filename = "users_" . date('Y-m-d_His') . ".xls";
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    echo '<head>';
    echo '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';
    echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>';
    echo '<x:Name>Users</x:Name>';
    echo '<x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet>';
    echo '</x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
    echo '</head>';
    echo '<body>';
    
    echo '<table border="1">';
    echo '<thead>';
    echo '<tr style="background-color: #1e40af; color: white; font-weight: bold;">';
    echo '<th>ID Number</th>';
    echo '<th>Full Name</th>';
    echo '<th>Email</th>';
    echo '<th>Course/Program</th>';
    echo '<th>Year Level</th>';
    echo '<th>Role</th>';
    echo '<th>Status</th>';
    echo '<th>Last Active</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';
    
    foreach ($users as $user) {
        // Status color coding
        $statusColors = [
            'active' => '#d1fae5',
            'inactive' => '#f3f4f6'
        ];
        $bgColor = $statusColors[$user['status']] ?? '#f3f4f6';
        
        echo '<tr>';
        echo '<td>' . htmlspecialchars($user['idNumber']) . '</td>';
        echo '<td>' . htmlspecialchars($user['name']) . '</td>';
        echo '<td>' . htmlspecialchars($user['email']) . '</td>';
        echo '<td>' . htmlspecialchars($user['course']) . '</td>';
        echo '<td>' . htmlspecialchars($user['yearLevel']) . '</td>';
        echo '<td>' . htmlspecialchars($user['role']) . '</td>';
        echo '<td style="background-color: ' . $bgColor . '">' . ucfirst($user['status']) . '</td>';
        echo '<td>' . htmlspecialchars($user['lastActive']) . '</td>';
        echo '</tr>';
    }
    
    echo '</tbody>';
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit();
}

// Export to PDF (HTML print version)
function exportToPDF($users) {
    $filename = "users_" . date('Y-m-d_His') . ".html";
    
    // Generate printable HTML that can be printed to PDF
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Users Report</title>
        <style>
            @media print {
                .no-print { display: none; }
                @page { margin: 1cm; }
            }
            body { 
                font-family: Arial, sans-serif; 
                font-size: 11px;
                margin: 20px;
                background: white;
            }
            .header { 
                text-align: center; 
                margin-bottom: 30px;
                border-bottom: 3px solid #1e40af;
                padding-bottom: 20px;
            }
            .header h1 { 
                color: #1e40af; 
                margin: 0 0 10px 0;
                font-size: 24px;
            }
            .header .subtitle {
                color: #666;
                font-size: 12px;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-top: 20px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            th { 
                background-color: #1e40af; 
                color: white; 
                font-weight: bold;
                padding: 12px 8px;
                text-align: left;
                font-size: 10px;
                border: 1px solid #1e40af;
            }
            td { 
                border: 1px solid #ddd; 
                padding: 10px 8px; 
                text-align: left;
                font-size: 10px;
            }
            tr:nth-child(even) { 
                background-color: #f8f9fa; 
            }
            tr:hover {
                background-color: #e9ecef;
            }
            .status-active { 
                background-color: #d1fae5; 
                padding: 4px 8px;
                border-radius: 4px;
                display: inline-block;
            }
            .status-inactive { 
                background-color: #f3f4f6; 
                padding: 4px 8px;
                border-radius: 4px;
                display: inline-block;
            }
            .print-btn {
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 12px 24px;
                background-color: #1e40af;
                color: white;
                border: none;
                border-radius: 6px;
                cursor: pointer;
                font-size: 14px;
                box-shadow: 0 4px 6px rgba(0,0,0,0.1);
                z-index: 1000;
            }
            .print-btn:hover {
                background-color: #1e3a8a;
            }
            .footer {
                margin-top: 30px;
                text-align: center;
                color: #666;
                font-size: 10px;
                padding-top: 20px;
                border-top: 1px solid #ddd;
            }
        </style>
    </head>
    <body>
        <button class="print-btn no-print" onclick="window.print()">
            <i class="fas fa-print"></i> Print to PDF
        </button>
        
        <div class="header">
            <h1>Queue Management System</h1>
            <h2 style="color: #1e40af; margin: 10px 0;">Users Report</h2>
            <div class="subtitle">
                Generated on: <?php echo date('F d, Y g:i A'); ?><br>
                Total Records: <?php echo count($users); ?>
            </div>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th style="width: 12%;">ID Number</th>
                    <th style="width: 25%;">Full Name</th>
                    <th style="width: 20%;">Email</th>
                    <th style="width: 18%;">Course/Program</th>
                    <th style="width: 10%;">Year Level</th>
                    <th style="width: 10%;">Role</th>
                    <th style="width: 10%;">Status</th>
                    <th style="width: 15%;">Last Active</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                <?php
                $statusClass = 'status-' . $user['status'];
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($user['idNumber']); ?></td>
                    <td><?php echo htmlspecialchars($user['name']); ?></td>
                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                    <td><?php echo htmlspecialchars($user['course']); ?></td>
                    <td><?php echo htmlspecialchars($user['yearLevel']); ?></td>
                    <td><?php echo htmlspecialchars($user['role']); ?></td>
                    <td><span class="<?php echo $statusClass; ?>"><?php echo ucfirst($user['status']); ?></span></td>
                    <td><?php echo htmlspecialchars($user['lastActive']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="footer">
            <p>This is an official report from the Queue Management System</p>
            <p>© <?php echo date('Y'); ?> SeQueueR - All Rights Reserved</p>
        </div>
        
        <script>
            // Auto-print dialog after 1 second
            setTimeout(function() {
                // Show print dialog
                // window.print();
            }, 1000);
        </script>
    </body>
    </html>
    <?php
    exit();
}
?>

