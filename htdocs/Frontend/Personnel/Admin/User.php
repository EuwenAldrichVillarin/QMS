<?php
// Start session and check authentication
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}

// Update LastActivity for current logged-in user on page load
if (isset($_SESSION['user']['studentId'])) {
    require_once __DIR__ . '/../../../config.php';
    $conn = getDBConnection();
    
    // Check if LastActivity column exists
    $checkColumn = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'LastActivity'");
    if ($checkColumn && $checkColumn->num_rows > 0) {
        // Update LastActivity for current user
        $currentDateTime = date('Y-m-d H:i:s');
        $studentId = $_SESSION['user']['studentId'];
        $studentIdInt = (int)$studentId;
        $studentIdStr = (string)$studentId;
        
        $updateStmt = $conn->prepare('UPDATE Accounts SET LastActivity = ? WHERE StudentID = ?');
        if ($updateStmt) {
            $updateStmt->bind_param('si', $currentDateTime, $studentIdInt);
            $updateStmt->execute();
            if ($updateStmt->affected_rows === 0) {
                // Try with string format
                $updateStmt->close();
                $updateStmt2 = $conn->prepare('UPDATE Accounts SET LastActivity = ? WHERE StudentID = ?');
                if ($updateStmt2) {
                    $updateStmt2->bind_param('ss', $currentDateTime, $studentIdStr);
                    $updateStmt2->execute();
                    $updateStmt2->close();
                }
            } else {
                $updateStmt->close();
            }
        }
    }
    $conn->close();
}

// Handle backend actions for Account Management (create user)
if (isset($_GET['action']) && $_GET['action'] === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ensure no previous output corrupts JSON
    if (function_exists('ob_get_level')) {
        while (ob_get_level() > 0) { ob_end_clean(); }
    }
    header('Content-Type: application/json; charset=utf-8');

    require_once __DIR__ . '/../../../config.php';
    
    // Initialize database connection
    try {
        $conn = getDBConnection();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
        exit;
    }

    $fullName = trim($data['fullName'] ?? '');
    $idNumber = trim($data['idNumber'] ?? '');
    $course = trim($data['course'] ?? '');
    $yearLevel = trim($data['yearLevel'] ?? '');
    $email = trim($data['email'] ?? '');
    $mobile = trim($data['mobile'] ?? '');
    $password = (string)($data['password'] ?? '');

    // Validate required fields
    if ($fullName === '' || $idNumber === '' || $course === '' || $yearLevel === '' || $email === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        exit;
    }

    // Validate FullName length (database limit: varchar(32))
    if (strlen($fullName) > 32) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be 32 characters or less']);
        exit;
    }

    // Validate name format: Last Name, First Name Middle Name
    if (strpos($fullName, ',') === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be in format: Last Name, First Name Middle Name (comma required)']);
        exit;
    }
    
    // Check that name contains only allowed characters (letters, spaces, commas, periods, and Ñ - NO numbers or special characters)
    if (!preg_match('/^[a-zA-ZñÑ\s\.,]+$/u', $fullName)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name may only contain letters, spaces, commas, periods, and Ñ. Numbers and special characters are not allowed.']);
        exit;
    }
    
    // Additional validation: ensure name parts contain only letters and spaces (no numbers in name parts)
    $nameParts = explode(',', $fullName);
    foreach ($nameParts as $part) {
        $trimmedPart = trim($part);
        // Check if any part contains numbers or invalid characters
        if (preg_match('/[0-9]/', $trimmedPart)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Full name cannot contain numbers. Please use only letters.']);
            exit;
        }
        // Ensure each part contains at least one letter
        if (!preg_match('/[a-zA-ZñÑ]/', $trimmedPart)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Full name must contain letters in each part.']);
            exit;
        }
    }
    
    // Validate the format more strictly
    $nameParts = explode(',', $fullName);
    if (count($nameParts) !== 2 || trim($nameParts[0]) === '' || trim($nameParts[1]) === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be in format: Last Name, First Name Middle Name']);
        exit;
    }

    // Validate email length (database limit: varchar(32))
    if (strlen($email) > 32) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email must be 32 characters or less']);
        exit;
    }

    // Enhanced email validation
    // Step 1: Basic format check
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email address format']);
        exit;
    }
    
    // Step 2: Check for valid email structure
    $emailParts = explode('@', $email);
    if (count($emailParts) !== 2) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email format. Email must contain @ symbol.']);
        exit;
    }
    
    $localPart = $emailParts[0];  // Part before @
    $domainPart = $emailParts[1]; // Part after @
    
    // Step 3: Validate local part (before @)
    if (strlen($localPart) === 0 || strlen($localPart) > 64) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part (before @) must be 1-64 characters']);
        exit;
    }
    
    // Local part can contain: letters, numbers, dots, hyphens, underscores, plus signs
    if (!preg_match('/^[a-zA-Z0-9._+-]+$/', $localPart)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part contains invalid characters']);
        exit;
    }
    
    // Local part cannot start or end with dot
    if (preg_match('/^\.|\.$/', $localPart)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part cannot start or end with a dot']);
        exit;
    }
    
    // Step 4: Validate domain part (after @)
    if (strlen($domainPart) === 0 || strlen($domainPart) > 255) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain part (after @) is invalid']);
        exit;
    }
    
    // Domain must contain at least one dot
    if (strpos($domainPart, '.') === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain must contain a dot (e.g., example.com)']);
        exit;
    }
    
    // Split domain into parts
    $domainParts = explode('.', $domainPart);
    $tld = end($domainParts);
    
    // Step 5: Validate TLD (top-level domain)
    if (strlen($tld) < 2 || strlen($tld) > 63) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain extension must be 2-63 characters']);
        exit;
    }
    
    if (!preg_match('/^[a-zA-Z]+$/', $tld)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain extension must contain only letters']);
        exit;
    }
    
    // Step 6: Validate domain name parts
    foreach ($domainParts as $part) {
        if (strlen($part) === 0 || strlen($part) > 63) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain name parts must be 1-63 characters']);
            exit;
        }
        // Domain parts can contain letters, numbers, and hyphens
        if (!preg_match('/^[a-zA-Z0-9-]+$/', $part)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain contains invalid characters']);
            exit;
        }
        // Domain parts cannot start or end with hyphen
        if (preg_match('/^-|-$/', $part)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain parts cannot start or end with hyphen']);
            exit;
        }
    }

    // Validate StudentID: must be 8 digits
    $studentIdDigits = preg_replace('/\D+/', '', $idNumber);
    if ($studentIdDigits === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID Number must contain digits']);
        exit;
    }
    if (strlen($studentIdDigits) !== 8) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Student ID must be exactly 8 digits']);
        exit;
    }
    $studentId = (int)$studentIdDigits;

    // Validate mobile number if provided
    if ($mobile !== '') {
        if (strlen($mobile) > 20) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Mobile number must be 20 characters or less']);
            exit;
        }
        if (!preg_match('/^\+63\s?\d{3}\s?\d{3}\s?\d{4}$/', $mobile)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid mobile number format. Use +63 9XX XXX XXXX']);
            exit;
        }
    }

    // Validate password strength
    if (strlen($password) < 8) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters long']);
        exit;
    }
    if (strlen($password) > 72) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Password must be 72 characters or less']);
        exit;
    }
    // Validate password does not contain whitespace
    if (preg_match('/\s/', $password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Password cannot contain whitespace (spaces, tabs, or newlines)']);
        exit;
    }

    // Check for duplicate StudentID
    $checkIdStmt = $conn->prepare("SELECT ID FROM Accounts WHERE StudentID = ? LIMIT 1");
    if ($checkIdStmt) {
        $checkIdStmt->bind_param('i', $studentId);
        $checkIdStmt->execute();
        $checkIdResult = $checkIdStmt->get_result();
        if ($checkIdResult->num_rows > 0) {
            $checkIdStmt->close();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Student ID already exists. Please use a different ID.']);
            exit;
        }
        $checkIdStmt->close();
    }

    // Check for duplicate Email
    $checkEmailStmt = $conn->prepare("SELECT ID FROM Accounts WHERE Email = ? LIMIT 1");
    if ($checkEmailStmt) {
        $checkEmailStmt->bind_param('s', $email);
        $checkEmailStmt->execute();
        $checkEmailResult = $checkEmailStmt->get_result();
        if ($checkEmailResult->num_rows > 0) {
            $checkEmailStmt->close();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Email address already exists. Please use a different email.']);
            exit;
        }
        $checkEmailStmt->close();
    }

    // Hash password using secure method (bcrypt)
    $passwordHash = hashPassword($password);

    // Newly created accounts from this screen are **Working Scholars** by design.
    // Persist that explicitly in the `Role` column so they don't get treated as Admins.
    $defaultRole = 'Working';

    // Update table name here if different from `users`
    $table = 'Accounts';

    // Check if Mobile column exists for insert
    $checkMobile = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'Mobile'");
    $hasMobile = ($checkMobile && $checkMobile->num_rows > 0);

    // Note: Password column is varchar(32) in database, but bcrypt hashes are 60 chars
    // We need to check if we can store bcrypt or need to use MD5 for compatibility
    // For now, we'll try to store bcrypt and handle truncation if needed
    // In production, you should ALTER TABLE to increase Password column size to VARCHAR(255)
    
    // Check Password column size
    $checkPasswordCol = $conn->query("SHOW COLUMNS FROM Accounts WHERE Field = 'Password'");
    $passwordColSize = 32; // default
    if ($checkPasswordCol && $checkPasswordCol->num_rows > 0) {
        $colInfo = $checkPasswordCol->fetch_assoc();
        if (preg_match('/varchar\((\d+)\)/', $colInfo['Type'], $matches)) {
            $passwordColSize = (int)$matches[1];
        }
    }
    
    // If column is too small for bcrypt (60 chars), use MD5 as fallback
    // TODO: Migrate database to support longer password hashes
    if ($passwordColSize < 60) {
        // Use MD5 for compatibility with existing schema
        $passwordHash = md5($password);
        error_log("Warning: Password column too small for bcrypt. Using MD5. Please migrate database schema.");
    }

    // Insert with or without Mobile column
    if ($hasMobile) {
        $stmt = $conn->prepare(
            "INSERT INTO {$table} (FullName, StudentID, Course, YearLevel, Email, Mobile, Password, Role) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param('sisissss', $fullName, $studentId, $course, $yearLevel, $email, $mobile, $passwordHash, $defaultRole);
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO {$table} (FullName, StudentID, Course, YearLevel, Email, Password, Role) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param('sisssss', $fullName, $studentId, $course, $yearLevel, $email, $passwordHash, $defaultRole);
    }

    if (!$stmt->execute()) {
        $error = $stmt->error ?: 'Insert failed';
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $error]);
        $stmt->close();
        exit;
    }

    $newId = $stmt->insert_id;
    $stmt->close();

    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $newId,
            'idNumber' => $studentId,
            'name' => $fullName,
            'email' => $email,
            'course' => $course,
            'yearLevel' => $yearLevel,
            'mobile' => $mobile
        ]
    ]);
    exit;
}

// Handle backend action: update/edit user
if (isset($_GET['action']) && $_GET['action'] === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('ob_get_level')) {
        while (ob_get_level() > 0) { ob_end_clean(); }
    }
    header('Content-Type: application/json; charset=utf-8');

    require_once __DIR__ . '/../../../config.php';
    
    try {
        $conn = getDBConnection();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
        exit;
    }

    $userId = (int)($data['userId'] ?? 0);
    $fullName = trim($data['fullName'] ?? '');
    $idNumber = trim($data['idNumber'] ?? '');
    $course = trim($data['course'] ?? '');
    $yearLevel = trim($data['yearLevel'] ?? '');
    $email = trim($data['email'] ?? '');
    $mobile = trim($data['mobile'] ?? '');
    $password = trim($data['password'] ?? '');

    if ($userId === 0 || $fullName === '' || $idNumber === '' || $course === '' || $yearLevel === '' || $email === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        exit;
    }

    // Validate name format
    if (strpos($fullName, ',') === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be in format: Last Name, First Name Middle Name']);
        exit;
    }
    
    // Check that name contains only allowed characters (letters, spaces, commas, periods, and Ñ - NO numbers or special characters)
    if (!preg_match('/^[a-zA-ZñÑ\s\.,]+$/u', $fullName)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name may only contain letters, spaces, commas, periods, and Ñ. Numbers and special characters are not allowed.']);
        exit;
    }
    
    // Additional validation: ensure name parts contain only letters and spaces (no numbers in name parts)
    $nameParts = explode(',', $fullName);
    foreach ($nameParts as $part) {
        $trimmedPart = trim($part);
        // Check if any part contains numbers or invalid characters
        if (preg_match('/[0-9]/', $trimmedPart)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Full name cannot contain numbers. Please use only letters.']);
            exit;
        }
        // Ensure each part contains at least one letter
        if (!preg_match('/[a-zA-ZñÑ]/', $trimmedPart)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Full name must contain letters in each part.']);
            exit;
        }
    }
    
    if (count($nameParts) !== 2 || trim($nameParts[0]) === '' || trim($nameParts[1]) === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be in format: Last Name, First Name Middle Name']);
        exit;
    }

    // Enhanced email validation
    // Step 1: Basic format check
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email address format']);
        exit;
    }
    
    // Step 2: Check for valid email structure
    $emailParts = explode('@', $email);
    if (count($emailParts) !== 2) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email format. Email must contain @ symbol.']);
        exit;
    }
    
    $localPart = $emailParts[0];  // Part before @
    $domainPart = $emailParts[1]; // Part after @
    
    // Step 3: Validate local part (before @)
    if (strlen($localPart) === 0 || strlen($localPart) > 64) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part (before @) must be 1-64 characters']);
        exit;
    }
    
    // Local part can contain: letters, numbers, dots, hyphens, underscores, plus signs
    if (!preg_match('/^[a-zA-Z0-9._+-]+$/', $localPart)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part contains invalid characters']);
        exit;
    }
    
    // Local part cannot start or end with dot
    if (preg_match('/^\.|\.$/', $localPart)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: local part cannot start or end with a dot']);
        exit;
    }
    
    // Step 4: Validate domain part (after @)
    if (strlen($domainPart) === 0 || strlen($domainPart) > 255) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain part (after @) is invalid']);
        exit;
    }
    
    // Domain must contain at least one dot
    if (strpos($domainPart, '.') === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain must contain a dot (e.g., example.com)']);
        exit;
    }
    
    // Split domain into parts
    $domainParts = explode('.', $domainPart);
    $tld = end($domainParts);
    
    // Step 5: Validate TLD (top-level domain)
    if (strlen($tld) < 2 || strlen($tld) > 63) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain extension must be 2-63 characters']);
        exit;
    }
    
    if (!preg_match('/^[a-zA-Z]+$/', $tld)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid email: domain extension must contain only letters']);
        exit;
    }
    
    // Step 6: Validate domain name parts
    foreach ($domainParts as $part) {
        if (strlen($part) === 0 || strlen($part) > 63) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain name parts must be 1-63 characters']);
            exit;
        }
        // Domain parts can contain letters, numbers, and hyphens
        if (!preg_match('/^[a-zA-Z0-9-]+$/', $part)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain contains invalid characters']);
            exit;
        }
        // Domain parts cannot start or end with hyphen
        if (preg_match('/^-|-$/', $part)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid email: domain parts cannot start or end with hyphen']);
            exit;
        }
    }

    // Validate FullName length (database limit: varchar(32))
    if (strlen($fullName) > 32) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Full name must be 32 characters or less']);
        exit;
    }

    // Validate email length (database limit: varchar(32))
    if (strlen($email) > 32) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email must be 32 characters or less']);
        exit;
    }

    // Validate StudentID: must be 8 digits
    $studentIdDigits = preg_replace('/\D+/', '', $idNumber);
    if ($studentIdDigits === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID Number must contain digits']);
        exit;
    }
    if (strlen($studentIdDigits) !== 8) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Student ID must be exactly 8 digits']);
        exit;
    }
    $studentId = (int)$studentIdDigits;

    // Validate mobile number if provided
    if ($mobile !== '') {
        if (strlen($mobile) > 20) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Mobile number must be 20 characters or less']);
            exit;
        }
        if (!preg_match('/^\+63\s?\d{3}\s?\d{3}\s?\d{4}$/', $mobile)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid mobile number format. Use +63 9XX XXX XXXX']);
            exit;
        }
    }

    // Validate password if provided
    if ($password !== '') {
        if (strlen($password) < 8) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters long']);
            exit;
        }
        if (strlen($password) > 72) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Password must be 72 characters or less']);
            exit;
        }
        // Validate password does not contain whitespace
        if (preg_match('/\s/', $password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Password cannot contain whitespace (spaces, tabs, or newlines)']);
            exit;
        }
    }

    // Check for duplicate StudentID (excluding current user)
    $checkIdStmt = $conn->prepare("SELECT ID FROM Accounts WHERE StudentID = ? AND ID != ? LIMIT 1");
    if ($checkIdStmt) {
        $checkIdStmt->bind_param('ii', $studentId, $userId);
        $checkIdStmt->execute();
        $checkIdResult = $checkIdStmt->get_result();
        if ($checkIdResult->num_rows > 0) {
            $checkIdStmt->close();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Student ID already exists. Please use a different ID.']);
            exit;
        }
        $checkIdStmt->close();
    }

    // Check for duplicate Email (excluding current user)
    $checkEmailStmt = $conn->prepare("SELECT ID FROM Accounts WHERE Email = ? AND ID != ? LIMIT 1");
    if ($checkEmailStmt) {
        $checkEmailStmt->bind_param('si', $email, $userId);
        $checkEmailStmt->execute();
        $checkEmailResult = $checkEmailStmt->get_result();
        if ($checkEmailResult->num_rows > 0) {
            $checkEmailStmt->close();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Email address already exists. Please use a different email.']);
            exit;
        }
        $checkEmailStmt->close();
    }

    // Check if Mobile column exists for update
    $checkMobileCol = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'Mobile'");
    $hasMobileCol = ($checkMobileCol && $checkMobileCol->num_rows > 0);
    
    // Hash password if provided
    $passwordHash = null;
    if ($password !== '') {
        // Check Password column size
        $checkPasswordCol = $conn->query("SHOW COLUMNS FROM Accounts WHERE Field = 'Password'");
        $passwordColSize = 32; // default
        if ($checkPasswordCol && $checkPasswordCol->num_rows > 0) {
            $colInfo = $checkPasswordCol->fetch_assoc();
            if (preg_match('/varchar\((\d+)\)/', $colInfo['Type'], $matches)) {
                $passwordColSize = (int)$matches[1];
            }
        }
        
        // If column is too small for bcrypt (60 chars), use MD5 as fallback
        if ($passwordColSize < 60) {
            $passwordHash = md5($password);
            error_log("Warning: Password column too small for bcrypt. Using MD5. Please migrate database schema.");
        } else {
            $passwordHash = hashPassword($password);
        }
    }

    // Update query - include password and mobile only if applicable
    if ($password !== '' && $passwordHash !== null) {
        if ($hasMobileCol) {
            $stmt = $conn->prepare(
                "UPDATE Accounts SET FullName = ?, StudentID = ?, Course = ?, YearLevel = ?, Email = ?, Mobile = ?, Password = ? WHERE id = ?"
            );
            if (!$stmt) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param('sisssssi', $fullName, $studentId, $course, $yearLevel, $email, $mobile, $passwordHash, $userId);
        } else {
            $stmt = $conn->prepare(
                "UPDATE Accounts SET FullName = ?, StudentID = ?, Course = ?, YearLevel = ?, Email = ?, Password = ? WHERE id = ?"
            );
            if (!$stmt) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param('sissssi', $fullName, $studentId, $course, $yearLevel, $email, $passwordHash, $userId);
        }
    } else {
        if ($hasMobileCol) {
            $stmt = $conn->prepare(
                "UPDATE Accounts SET FullName = ?, StudentID = ?, Course = ?, YearLevel = ?, Email = ?, Mobile = ? WHERE id = ?"
            );
            if (!$stmt) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param('sissssi', $fullName, $studentId, $course, $yearLevel, $email, $mobile, $userId);
        } else {
            $stmt = $conn->prepare(
                "UPDATE Accounts SET FullName = ?, StudentID = ?, Course = ?, YearLevel = ?, Email = ? WHERE id = ?"
            );
            if (!$stmt) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param('sisssi', $fullName, $studentId, $course, $yearLevel, $email, $userId);
        }
    }

    if (!$stmt->execute()) {
        $error = $stmt->error ?: 'Update failed';
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $error]);
        $stmt->close();
        exit;
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $userId,
            'idNumber' => $studentId,
            'name' => $fullName,
            'email' => $email,
            'course' => $course,
            'yearLevel' => $yearLevel,
            'mobile' => $mobile
        ]
    ]);
    exit;
}

// Handle backend action: delete user
if (isset($_GET['action']) && $_GET['action'] === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('ob_get_level')) { while (ob_get_level() > 0) { ob_end_clean(); } }
    header('Content-Type: application/json; charset=utf-8');

    require_once __DIR__ . '/../../../config.php';

    try {
        $conn = getDBConnection();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
        exit;
    }

    $userId = (int)($data['userId'] ?? 0);
    if ($userId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid userId']);
        exit;
    }

    // Prevent deleting currently logged-in user's own account
    $currentStudentId = isset($_SESSION['user']['studentId']) ? (string)$_SESSION['user']['studentId'] : '';

    // Fetch target account role & studentID
    $checkStmt = $conn->prepare('SELECT StudentID, Role FROM Accounts WHERE id = ?');
    if (!$checkStmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
        exit;
    }
    $checkStmt->bind_param('i', $userId);
    $checkStmt->execute();
    $res = $checkStmt->get_result();
    $account = $res ? $res->fetch_assoc() : null;
    $checkStmt->close();

    if (!$account) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Account not found']);
        exit;
    }

    $targetStudentId = (string)$account['StudentID'];
    $targetRole = isset($account['Role']) ? strtolower((string)$account['Role']) : '';

    if ($targetStudentId !== '' && $currentStudentId === $targetStudentId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'You cannot delete your own account while logged in']);
        exit;
    }

    if ($targetRole === 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Deletion of admin accounts is not allowed']);
        exit;
    }

    // Perform delete
    $delStmt = $conn->prepare('DELETE FROM Accounts WHERE id = ?');
    if (!$delStmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
        exit;
    }
    $delStmt->bind_param('i', $userId);
    if (!$delStmt->execute()) {
        $err = $delStmt->error ?: 'Delete failed';
        $delStmt->close();
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $err]);
        exit;
    }
    $affected = $delStmt->affected_rows;
    $delStmt->close();

    if ($affected === 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Account not found or already deleted']);
        exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

// Handle backend action: list users
if (isset($_GET['action']) && $_GET['action'] === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (function_exists('ob_get_level')) { while (ob_get_level() > 0) { ob_end_clean(); } }
    header('Content-Type: application/json; charset=utf-8');

    require_once __DIR__ . '/../../../config.php';
    
    // Initialize database connection
    try {
        $conn = getDBConnection();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    $sort = $_GET['sort'] ?? '';
    $direction = strtolower($_GET['direction'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    
    // First check if LastActivity column exists for sorting
    $hasLastActivityColumn = false;
    $checkColumn = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'LastActivity'");
    if ($checkColumn && $checkColumn->num_rows > 0) {
        $hasLastActivityColumn = true;
    }
    
    $allowedSort = [
        'idNumber' => 'StudentID',
        'name' => 'FullName',
        'email' => 'Email',
        'role' => 'Role',
        'status' => 'LastActivity'
    ];
    
    // Only allow sorting by LastActivity if column exists
    if (!$hasLastActivityColumn) {
        unset($allowedSort['status']);
        unset($allowedSort['lastActive']);
    } else {
        $allowedSort['lastActive'] = 'LastActivity';
    }
    
    $orderBy = $allowedSort[$sort] ?? 'FullName';

    $search = trim((string)($_GET['search'] ?? ''));
    $roleFilter = trim((string)($_GET['role'] ?? ''));
    $statusFilter = trim((string)($_GET['status'] ?? ''));

    $whereSql = '';
    $params = [];
    $types = '';
    $conditions = [];
    
    if ($search !== '') {
        $conditions[] = '(FullName LIKE ? OR Email LIKE ? OR CAST(StudentID AS CHAR) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }
    
    // Check if Role column exists before filtering by it
    $hasRoleColumn = false;
    $checkRoleColumn = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'Role'");
    if ($checkRoleColumn && $checkRoleColumn->num_rows > 0) {
        $hasRoleColumn = true;
    }
    
    if ($roleFilter !== '' && $hasRoleColumn) {
        $conditions[] = 'Role = ?';
        $params[] = $roleFilter;
        $types .= 's';
    }
    
    if (!empty($conditions)) {
        $whereSql = 'WHERE ' . implode(' AND ', $conditions);
    }

    // Count total
    $countSql = "SELECT COUNT(*) AS cnt FROM Accounts $whereSql";
    $countStmt = $conn->prepare($countSql);
    if ($countStmt) {
        if ($types !== '') { $countStmt->bind_param($types, ...$params); }
        $countStmt->execute();
        $countRes = $countStmt->get_result();
        $row = $countRes ? $countRes->fetch_assoc() : ['cnt' => 0];
        $total = (int)($row['cnt'] ?? 0);
        $countStmt->close();
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Count query failed: ' . $conn->error]);
        exit;
    }

    // If LastActivity column doesn't exist yet, try to create it
    if (!$hasLastActivityColumn) {
        // Try to create the LastActivity column if it doesn't exist
        $createColumn = @$conn->query("ALTER TABLE Accounts ADD COLUMN LastActivity DATETIME NULL DEFAULT NULL");
        if ($createColumn) {
            $hasLastActivityColumn = true;
        } else {
            // Check if error is because column already exists (some MySQL versions)
            $error = $conn->error;
            if (stripos($error, 'Duplicate column name') !== false || 
                stripos($error, 'already exists') !== false) {
                // Column exists, just verify
                $verify = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'LastActivity'");
                if ($verify && $verify->num_rows > 0) {
                    $hasLastActivityColumn = true;
                }
            }
        }
    }
    
    // If status filter is active, fetch all records first, then filter and paginate in PHP
    $needsStatusFiltering = ($statusFilter !== '');
    $sqlLimit = $needsStatusFiltering ? '' : ' LIMIT ? OFFSET ?';
    
    // Check if Mobile column exists
    $hasMobileColumn = false;
    $checkMobileColumn = $conn->query("SHOW COLUMNS FROM Accounts LIKE 'Mobile'");
    if ($checkMobileColumn && $checkMobileColumn->num_rows > 0) {
        $hasMobileColumn = true;
    } else {
        // Try to create Mobile column if it doesn't exist
        $createMobile = @$conn->query("ALTER TABLE Accounts ADD COLUMN Mobile VARCHAR(20) NULL DEFAULT NULL");
        if ($createMobile) {
            $hasMobileColumn = true;
        }
    }
    
    // Build SQL query with or without LastActivity, Role, and Mobile
    $selectFields = "id, FullName, StudentID, Course, YearLevel, Email";
    if ($hasRoleColumn) {
        $selectFields .= ", Role";
    }
    if ($hasLastActivityColumn) {
        $selectFields .= ", COALESCE(LastActivity, NULL) as LastActivity";
    }
    if ($hasMobileColumn) {
        $selectFields .= ", Mobile";
    }
    
    $sql = "SELECT $selectFields FROM Accounts $whereSql ORDER BY $orderBy $direction" . $sqlLimit;
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
        exit;
    }

    if ($needsStatusFiltering) {
        // No limit/offset params when status filtering
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
    } else {
        // Normal pagination
        if ($types !== '') {
            $typesWithLimit = $types . 'ii';
            $paramsWithLimit = array_merge($params, [$limit, $offset]);
            $stmt->bind_param($typesWithLimit, ...$paramsWithLimit);
        } else {
            $stmt->bind_param('ii', $limit, $offset);
        }
    }

    $stmt->execute();
    $result = $stmt->get_result();
    
    // Check for execution errors
    if ($stmt->error) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Query execution failed: ' . $stmt->error]);
        exit;
    }
    
    $users = [];
    
    // Get current time for active/inactive calculation
    $currentTime = time();
    $activeThreshold = 30; // 30 seconds threshold: user active only if LastActivity within last 30s (except current user override)
    
    // Try to get session path for checking active logins (fallback method)
    // Note: This may not work reliably in all online environments, so we prioritize LastActivity
    $activeUserSessions = [];
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $sessionPath = session_save_path();
        if (empty($sessionPath) || !is_dir($sessionPath)) {
            $sessionPath = sys_get_temp_dir();
        }
        
        // Pre-load all active sessions to avoid checking files multiple times
        $sessionFiles = @glob($sessionPath . '/sess_*');
        if ($sessionFiles && is_array($sessionFiles)) {
            foreach ($sessionFiles as $sessionFile) {
                if (!is_file($sessionFile) || !is_readable($sessionFile)) {
                    continue;
                }
                // Check if session was modified recently (within threshold)
                $sessionAge = time() - @filemtime($sessionFile);
                if ($sessionAge < $activeThreshold) {
                    $sessionData = @file_get_contents($sessionFile);
                    if ($sessionData !== false) {
                        // Extract studentId from session data - handle different session formats
                        if (preg_match('/studentId["\']?\s*[|:]\s*s:(\d+):"(\d+)"/', $sessionData, $matches)) {
                            $activeUserSessions[$matches[2]] = true;
                        } elseif (preg_match('/"studentId":\s*"(\d+)"/', $sessionData, $matches)) {
                            $activeUserSessions[$matches[1]] = true;
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Session file checking failed - rely on LastActivity only
        // This is expected in many online environments
    }
    
    while ($r = $result->fetch_assoc()) {
        // Get role from database, default to 'Working' if null or empty or column doesn't exist
        $dbRole = '';
        if ($hasRoleColumn && isset($r['Role'])) {
            $dbRole = trim((string)$r['Role']);
        }
        $role = $dbRole !== '' ? $dbRole : 'Working';
        
        // Determine active/inactive status. Mark active based solely on recent LastActivity OR if it's the current logged-in user.
        $status = 'inactive';
        $lastActive = 'Never';
        $studentId = (string)$r['StudentID'];
        $isCurrentUser = (isset($_SESSION['user']['studentId']) && (string)$_SESSION['user']['studentId'] === $studentId);
        
        // PRIMARY METHOD: Check LastActivity timestamp (most reliable for online environments)
        if ($hasLastActivityColumn && isset($r['LastActivity'])) {
            $lastActivityValue = $r['LastActivity'];
            
            // Check if LastActivity is not null and not empty
            if ($lastActivityValue !== null && $lastActivityValue !== '') {
                // Handle both string and DateTime object formats
                if (is_string($lastActivityValue)) {
                    $lastActivityTime = strtotime($lastActivityValue);
                } elseif (is_object($lastActivityValue) && method_exists($lastActivityValue, 'format')) {
                    // DateTime object
                    $lastActivityTime = $lastActivityValue->getTimestamp();
                } else {
                    $lastActivityTime = false;
                }
                
                if ($lastActivityTime && $lastActivityTime > 0) {
                    $timeDiff = $currentTime - $lastActivityTime;
                    
                    // Active if within threshold OR it is the current user
                    if ($timeDiff < $activeThreshold || $isCurrentUser) {
                        $status = 'active';
                        if ($timeDiff < 60) {
                            $lastActive = 'Just now';
                        } else {
                            // Provide relative string for active but not immediate
                            if ($timeDiff < 3600) {
                                $minutes = floor($timeDiff / 60);
                                $lastActive = $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
                            } elseif ($timeDiff < 86400) {
                                $hours = floor($timeDiff / 3600);
                                $lastActive = $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
                            } else {
                                $days = floor($timeDiff / 86400);
                                $lastActive = $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
                            }
                        }
                    } else {
                        // Format LastActive display with relative time for recent activity
                        if ($timeDiff < 60) {
                            // Less than 1 minute ago
                            $lastActive = 'Just now';
                        } elseif ($timeDiff < 3600) {
                            // Less than 1 hour ago - show minutes
                            $minutes = floor($timeDiff / 60);
                            $lastActive = $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
                        } elseif ($timeDiff < 86400) {
                            // Less than 1 day ago - show hours
                            $hours = floor($timeDiff / 3600);
                            $lastActive = $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
                        } elseif ($timeDiff < 604800) {
                            // Less than 1 week ago - show days
                            $days = floor($timeDiff / 86400);
                            $lastActive = $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
                        } elseif ($timeDiff < 2592000) {
                            // Less than ~1 month ago - show weeks
                            $weeks = max(1, floor($timeDiff / 604800));
                            $lastActive = $weeks . ' week' . ($weeks > 1 ? 's' : '') . ' ago';
                        } elseif ($timeDiff < 31536000) {
                            // Less than ~1 year - show months
                            $months = floor($timeDiff / 2592000);
                            $lastActive = $months . ' month' . ($months > 1 ? 's' : '') . ' ago';
                        } else {
                            // 1 year or more - show years
                            $years = floor($timeDiff / 31536000);
                            $lastActive = $years . ' year' . ($years > 1 ? 's' : '') . ' ago';
                        }
                    }
                } else {
                    $lastActive = 'Never';
                }
            } else {
                $lastActive = 'Never';
            }
        } else {
            $lastActive = 'Never';
        }
        
        // Remove previous fallback that promoted users to active purely by session file; rely on combined logic above
        
        // ALWAYS mark current logged-in user as active (if viewing own account)
        if (isset($_SESSION['user']['studentId'])) {
            $currentUserId = (string)$_SESSION['user']['studentId'];
            if ($studentId === $currentUserId) {
                $status = 'active';
                // If user is active, show "Just now" for Last Active
                if ($lastActive === 'Never' || (isset($timeDiff) && $timeDiff >= 60)) {
                    $lastActive = 'Just now';
                } elseif (!isset($timeDiff)) {
                    $lastActive = 'Just now';
                }
            }
        }
        
        $mobile = '';
        if ($hasMobileColumn && isset($r['Mobile'])) {
            $mobile = $r['Mobile'] ?: '';
        }
        
        $users[] = [
            'id' => (int)$r['id'],
            'idNumber' => $studentId,
            'name' => $r['FullName'],
            'email' => $r['Email'],
            'course' => !empty($r['Course']) ? trim($r['Course']) : '', // Ensure course is properly retrieved
            'yearLevel' => !empty($r['YearLevel']) ? trim($r['YearLevel']) : '',
            'mobile' => $mobile,
            'role' => $role,
            'status' => $status,
            'lastActive' => $lastActive
        ];
    }
    $stmt->close();
    
    // Apply status filter if specified (after determining status)
    if ($statusFilter !== '') {
        $users = array_filter($users, function($user) use ($statusFilter) {
            return $user['status'] === $statusFilter;
        });
        $users = array_values($users); // Re-index array
    }
    
    // Recalculate total after filtering
    $total = count($users);
    
    // Apply pagination after filtering
    $users = array_slice($users, $offset, $limit);
    
    // Preserve real database id; optionally add rowNumber if needed
    foreach ($users as $index => &$user) {
        $user['rowNumber'] = $offset + $index + 1;
    }
    unset($user);
    
    $totalPages = max(1, (int)ceil($total / $limit));

    echo json_encode([
        'success' => true,
        'users' => $users,
        'total' => $total,
        'totalPages' => $totalPages
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Management - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
        /* Custom scrollbar for course dropdown in modal */
        #addCourseDropdown {
            scrollbar-width: thin;
            scrollbar-color: #3b82f6 #e5e7eb;
        }
        #addCourseDropdown::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        #addCourseDropdown::-webkit-scrollbar-track {
            background: #e5e7eb;
        }
        #addCourseDropdown::-webkit-scrollbar-thumb {
            background-color: #3b82f6;
            border-radius: 10px;
            border: 2px solid #e5e7eb;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Include Admin Header -->
    <?php include 'Header.php'; ?>
    
    <!-- Main Content -->
    <main class="bg-gray-50 min-h-screen">
        <div class="py-8 px-6 md:px-10 mx-4 md:mx-8 lg:mx-12">
            <!-- Header Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold" style="color: #003366;">Account Management</h1>
                        <p class="text-gray-600 mt-2">Manage working scholar accounts and permissions</p>
                    </div>
                    <!-- Action Buttons -->
                    <div class="mt-4 sm:mt-0 flex items-center space-x-3">
                        <!-- Export Dropdown -->
                        <div class="relative" id="exportDropdown">
                            <button id="exportBtn" class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 px-4 rounded-lg flex items-center space-x-2" onclick="toggleExportDropdown(event)">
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
                        
                        <!-- Add Account Button -->
                        <button onclick="showAddAccountModal()" class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 px-4 rounded-lg flex items-center space-x-2">
                            <i class="fas fa-plus"></i>
                            <span>Add Account</span>
                        </button>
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
                            <input type="text" id="searchInput" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Search by id number, name, email address or role">
                        </div>
                    </div>
                    
                    <!-- Filter Dropdowns -->
                    <div class="flex flex-col sm:flex-row sm:space-x-4 space-y-4 sm:space-y-0">
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-circle text-gray-400 text-xs"></i>
                            </div>
                            <select id="statusFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-8 pr-8 py-2 focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                            </div>
                        </div>
                        
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-id-badge text-gray-400"></i>
                            </div>
                            <select id="roleFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-9 pr-8 py-2 focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">All Roles</option>
                                <option value="Working">Working Scholar</option>
                                <option value="admin">Admin</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                            </div>
                        </div>
                        
                        <button id="clearFiltersBtn" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2 px-4 rounded-md flex items-center space-x-2">
                            <i class="fas fa-sync-alt"></i>
                            <span>Clear Filters</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Users Table -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto overflow-y-visible">
                    <table class="min-w-full divide-y divide-gray-200 border border-gray-300 rounded-t-lg" id="usersTable">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tl-lg cursor-pointer hover:bg-gray-100" onclick="sortTable('idNumber')">
                                    <div class="flex items-center space-x-1">
                                        <span>ID Number</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-idNumber"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('name')">
                                    <div class="flex items-center space-x-1">
                                        <span>Name</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-name"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('email')">
                                    <div class="flex items-center space-x-1">
                                        <span>Email Address</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-email"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('role')">
                                    <div class="flex items-center space-x-1">
                                        <span>Role</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-role"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('status')">
                                    <div class="flex items-center space-x-1">
                                        <span>Status</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-status"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('lastActive')">
                                    <div class="flex items-center space-x-1">
                                        <span>Last Active</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-lastActive"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tr-lg">
                                    <span>Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody" class="bg-white divide-y divide-gray-200">
                            <!-- Data will be populated by JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination -->
            <div id="paginationContainer" class="hidden">
                <div class="bg-white border-l border-r border-b border-gray-300 rounded-b-lg px-6 py-4" style="background-color: #F9FAFB;">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm mb-4 sm:mb-0" style="color: #485563;">
                            Showing <span id="showingFrom">0</span> to <span id="showingTo">0</span> of <span id="totalResults">0</span> results
                        </div>
                        <div id="pagination" class="flex items-center space-x-2">
                            <!-- Pagination will be generated dynamically -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <!-- View User Details Modal -->
    <div id="viewUserModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full mx-4">
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-6 border-b border-gray-200">
                <h2 class="text-xl font-bold text-blue-600" id="modalTitle">View User Details</h2>
                <button onclick="closeViewModal()" class="text-gray-400 hover:text-gray-600 transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <div class="p-6 space-y-6">
                <!-- Personal Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-user mr-2"></i>
                        Personal Information
                    </h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-sm font-medium text-blue-600">Full Name<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1" id="modalFullName">--</p>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-blue-600">ID Number<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1" id="modalIdNumber">--</p>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-blue-600">Course/Program<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1" id="modalCourse">--</p>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-blue-600">Year Level<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1" id="modalYearLevel">--</p>
                        </div>
                    </div>
                </div>
                
                <!-- Contact Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-phone mr-2"></i>
                        Contact Information
                    </h3>
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <label class="text-sm font-medium text-blue-600">Email Address<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1 break-words" id="modalEmail">--</p>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-blue-600">Mobile Number<span class="text-red-500">*</span></label>
                            <p class="text-gray-900 font-medium mt-1" id="modalMobile">--</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Modal Footer -->
            <div class="flex justify-end p-6">
                <button onclick="closeViewModal()" class="border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium" style="padding: 8px 24px; width: 150px; height: 40px;">
                    Close
                </button>
            </div>
        </div>
    </div>
    
    <!-- Add Account Modal -->
    <div id="addAccountModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-6 border-b border-gray-200 sticky top-0 bg-white rounded-t-2xl">
                <h2 class="text-2xl font-bold text-blue-600">Create Working Scholar Account</h2>
                <button onclick="closeAddAccountModal()" class="text-gray-400 hover:text-gray-600 transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <form id="addAccountForm" class="p-6 space-y-6">
                <!-- Personal Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-user mr-2"></i>
                        Personal Information
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Full Name<span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="addFullName" name="fullName" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="Last Name, First Name Middle Name"
                                   pattern="^[A-Za-z0-9ñÑ\s\.,]+$"
                                   title="Use letters, numbers, spaces, commas, periods, and Ñ only"
                                   oninput="restrictFullNameCharacters(this)">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                ID Number<span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="addIdNumber" name="idNumber" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="e.g., 21411277"
                                   maxlength="8"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 8)">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Course/Program<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input aria-label="Search Course/Program" 
                                       autocomplete="off" 
                                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" 
                                       id="addCourseSearch" 
                                       placeholder="Type to search Course/Program" 
                                       type="text" />
                                <div class="absolute inset-y-0 right-3 flex items-center pointer-events-none text-gray-500">
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <ul class="absolute z-10 w-full max-h-48 mt-1 overflow-auto bg-white border border-gray-300 rounded-lg shadow-lg scrollbar-thin hidden" 
                                    id="addCourseDropdown" role="listbox" tabindex="-1">
                                    <!-- Options will be populated by JavaScript -->
                                </ul>
                                <input id="addCourse" name="course" required type="hidden" value=""/>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Year Level<span class="text-red-500">*</span>
                            </label>
                            <select id="addYearLevel" name="yearLevel" required
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent appearance-none bg-white"
                                    style="background-image: url('data:image/svg+xml;charset=UTF-8,%3csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27currentColor%27 stroke-width=%272%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3e%3cpolyline points=%276 9 12 15 18 9%27%3e%3c/polyline%3e%3c/svg%3e'); background-repeat: no-repeat; background-position: right 0.75rem center; background-size: 1.25rem;">
                                <option value="">Select year level</option>
                                <option value="1">1</option>
                                <option value="2">2</option>
                                <option value="3">3</option>
                                <option value="4">4</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- Contact Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-phone mr-2"></i>
                        Contact Information
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Email Address<span class="text-red-500">*</span>
                            </label>
                            <input type="email" id="addEmail" name="email" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="student@uc.edu.ph or personal email">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Mobile Number<span class="text-red-500">*</span>
                            </label>
                            <input type="tel" id="addMobile" name="mobile" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="+63 912 345 6789"
                                   oninput="formatMobileNumber(this)">
                        </div>
                    </div>
                </div>
                
                <!-- Account Security Setup Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-shield-alt mr-2"></i>
                        Account Security Setup
                    </h3>
                    <div class="space-y-3">
                        <label class="flex items-center space-x-3 cursor-pointer">
                            <input type="radio" name="passwordOption" value="auto" checked
                                   class="w-4 h-4 text-blue-600 focus:ring-blue-500"
                                   onchange="togglePasswordOption()">
                            <span class="text-gray-700">Auto-generate secure password (recommended)</span>
                        </label>
                        <label class="flex items-center space-x-3 cursor-pointer">
                            <input type="radio" name="passwordOption" value="manual"
                                   class="w-4 h-4 text-blue-600 focus:ring-blue-500"
                                   onchange="togglePasswordOption()">
                            <span class="text-gray-700">Set temporary password manually</span>
                        </label>
                    </div>
                    
                    <!-- Auto-generated Password Section -->
                    <div id="autoPasswordSection" class="mt-4 bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                        <label class="block text-sm font-medium text-blue-600 mb-2">
                            Generated Password
                        </label>
                        <div class="flex items-center space-x-2">
                            <input type="text" id="generatedPassword" readonly
                                   class="flex-1 px-4 py-2 bg-yellow-100 border border-yellow-300 rounded-lg font-mono text-gray-900"
                                   value="">
                            <button type="button" onclick="regeneratePassword()"
                                    class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium">
                                Regenerate
                            </button>
                            <button type="button" onclick="copyPassword()"
                                    class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium">
                                Copy
                            </button>
                        </div>
                    </div>
                    
                    <!-- Manual Password Section -->
                    <div id="manualPasswordSection" class="hidden mt-4 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Temporary Password<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="manualPassword" name="manualPassword"
                                       class="w-full px-4 py-2 pr-10 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       placeholder="Enter temporary password"
                                       oninput="this.value = this.value.replace(/\s/g, '')">
                                <span aria-label="Show password" class="absolute inset-y-0 right-3 flex items-center text-gray-400 cursor-pointer hover:text-gray-600 transition" onclick="togglePasswordVisibility('manualPassword', 'manualPasswordToggleIcon')">
                                    <i class="fas fa-eye" id="manualPasswordToggleIcon"></i>
                                </span>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Confirm Password<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="confirmPassword" name="confirmPassword"
                                       class="w-full px-4 py-2 pr-10 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       placeholder="Confirm temporary password"
                                       oninput="this.value = this.value.replace(/\s/g, '')">
                                <span aria-label="Show password" class="absolute inset-y-0 right-3 flex items-center text-gray-400 cursor-pointer hover:text-gray-600 transition" onclick="togglePasswordVisibility('confirmPassword', 'confirmPasswordToggleIcon')">
                                    <i class="fas fa-eye" id="confirmPasswordToggleIcon"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            
            <!-- Modal Footer -->
            <div class="flex justify-end gap-3 p-6 border-t border-gray-200 bg-gray-50 rounded-b-2xl">
                <button type="button" onclick="closeAddAccountModal()" 
                        class="border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium"
                        style="padding: 10px 24px; width: 150px; height: 44px;">
                    Cancel
                </button>
                <button type="button" onclick="submitAddAccount()" 
                        class="bg-blue-900 text-white rounded-lg hover:bg-blue-800 transition font-medium flex items-center justify-center gap-2"
                        style="padding: 10px 24px; width: 180px; height: 44px;">
                    <i class="fas fa-user-plus"></i>
                    Add Account
                </button>
            </div>
        </div>
    </div>
    
    <!-- Success Confirmation Modal -->
    <div id="successModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full mx-4 p-8">
            <!-- Success Icon -->
            <div class="flex justify-center mb-6">
                <div class="w-24 h-24 bg-yellow-400 rounded-full flex items-center justify-center">
                    <i class="fas fa-check text-white text-4xl"></i>
                </div>
            </div>
            
            <!-- Success Message -->
            <h2 class="text-2xl font-bold text-blue-600 text-center mb-2">
                Working Scholar Account Created!
            </h2>
            <p class="text-gray-600 text-center mb-6">
                Account successfully added to SeQueueR system
            </p>
            
            <!-- Account Details Summary -->
            <div class="bg-blue-50 rounded-lg p-6 mb-6">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm text-gray-600">Full Name</label>
                        <p class="font-semibold text-gray-900" id="successFullName">--</p>
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">ID Number</label>
                        <p class="font-semibold text-gray-900" id="successIdNumber">--</p>
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">Course/Program</label>
                        <p class="font-semibold text-gray-900" id="successCourse">--</p>
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">Year Level</label>
                        <p class="font-semibold text-gray-900" id="successYearLevel">--</p>
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">Email</label>
                        <p class="font-semibold text-gray-900 break-words" id="successEmail">--</p>
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">Mobile Number</label>
                        <p class="font-semibold text-gray-900" id="successMobile">--</p>
                    </div>
                </div>
            </div>
            
            <!-- Done Button -->
            <div class="flex justify-center">
                <button onclick="closeSuccessModal()" 
                        class="bg-blue-900 text-white rounded-lg hover:bg-blue-800 transition font-semibold"
                        style="padding: 12px 48px; width: 200px; height: 48px;">
                    Done
                </button>
            </div>
        </div>
    </div>
    
    <!-- Edit/Update Account Modal -->
    <div id="editAccountModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-6 border-b border-gray-200 sticky top-0 bg-white rounded-t-2xl">
                <h2 class="text-2xl font-bold text-blue-600" id="editModalTitle">Update Account</h2>
                <button onclick="closeEditAccountModal()" class="text-gray-400 hover:text-gray-600 transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <form id="editAccountForm" class="p-6 space-y-6">
                <input type="hidden" id="editUserId" name="userId">
                
                <!-- Personal Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-user mr-2"></i>
                        Personal Information
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Full Name<span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="editFullName" name="fullName" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="Last Name, First Name Middle Name"
                                   pattern="^[A-Za-z0-9ñÑ\s\.,]+$"
                                   title="Use letters, numbers, spaces, commas, periods, and Ñ only"
                                   oninput="restrictFullNameCharacters(this)">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                ID Number<span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="editIdNumber" name="idNumber" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="e.g., 12345678"
                                   maxlength="8"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 8)">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Course/Program<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input aria-label="Search Course/Program" 
                                       autocomplete="off" 
                                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent" 
                                       id="editCourseSearch" 
                                       placeholder="Type to search Course/Program" 
                                       type="text" />
                                <div class="absolute inset-y-0 right-3 flex items-center pointer-events-none text-gray-500">
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <ul class="absolute z-10 w-full max-h-48 mt-1 overflow-auto bg-white border border-gray-300 rounded-lg shadow-lg scrollbar-thin hidden" 
                                    id="editCourseDropdown" role="listbox" tabindex="-1">
                                    <!-- Options will be populated by JavaScript -->
                                </ul>
                                <input id="editCourse" name="course" required type="hidden" value=""/>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Year Level<span class="text-red-500">*</span>
                            </label>
                            <select id="editYearLevel" name="yearLevel" required
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent appearance-none bg-white"
                                    style="background-image: url('data:image/svg+xml;charset=UTF-8,%3csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27currentColor%27 stroke-width=%272%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3e%3cpolyline points=%276 9 12 15 18 9%27%3e%3c/polyline%3e%3c/svg%3e'); background-repeat: no-repeat; background-position: right 0.75rem center; background-size: 1.25rem;">
                                <option value="">Select year level</option>
                                <option value="1">1</option>
                                <option value="2">2</option>
                                <option value="3">3</option>
                                <option value="4">4</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- Contact Information Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-phone mr-2"></i>
                        Contact Information
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Email Address<span class="text-red-500">*</span>
                            </label>
                            <input type="email" id="editEmail" name="email" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="student@uc.edu.ph or personal email">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Mobile Number<span class="text-red-500">*</span>
                            </label>
                            <input type="tel" id="editMobile" name="mobile" required
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="+63 912 345 6789"
                                   oninput="formatMobileNumber(this)">
                        </div>
                    </div>
                </div>
                
                <!-- Account Security Setup Section -->
                <div>
                    <h3 class="text-lg font-semibold text-blue-600 mb-4 flex items-center">
                        <i class="fas fa-shield-alt mr-2"></i>
                        Account Security Setup
                    </h3>
                    <div class="space-y-3">
                        <label class="flex items-center space-x-3 cursor-pointer">
                            <input type="radio" name="editPasswordOption" value="keep" checked
                                   class="w-4 h-4 text-blue-600 focus:ring-blue-500"
                                   onchange="toggleEditPasswordOption()">
                            <span class="text-gray-700">Keep existing password (no change)</span>
                        </label>
                        <label class="flex items-center space-x-3 cursor-pointer">
                            <input type="radio" name="editPasswordOption" value="auto"
                                   class="w-4 h-4 text-blue-600 focus:ring-blue-500"
                                   onchange="toggleEditPasswordOption()">
                            <span class="text-gray-700">Auto-generate new password</span>
                        </label>
                        <label class="flex items-center space-x-3 cursor-pointer">
                            <input type="radio" name="editPasswordOption" value="manual"
                                   class="w-4 h-4 text-blue-600 focus:ring-blue-500"
                                   onchange="toggleEditPasswordOption()">
                            <span class="text-gray-700">Set new password manually</span>
                        </label>
                    </div>
                    
                    <!-- Auto-generated Password Section -->
                    <div id="editAutoPasswordSection" class="mt-4 bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                        <label class="block text-sm font-medium text-blue-600 mb-2">
                            Generated Password
                        </label>
                        <div class="flex items-center space-x-2">
                            <input type="text" id="editGeneratedPassword" readonly
                                   class="flex-1 px-4 py-2 bg-yellow-100 border border-yellow-300 rounded-lg font-mono text-gray-900"
                                   value="">
                            <button type="button" onclick="regenerateEditPassword()"
                                    class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium">
                                Regenerate
                            </button>
                            <button type="button" onclick="copyEditPassword()"
                                    class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium">
                                Copy
                            </button>
                        </div>
                    </div>
                    
                    <!-- Manual Password Section -->
                    <div id="editManualPasswordSection" class="hidden mt-4 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Temporary Password<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="editManualPassword" name="manualPassword"
                                       class="w-full px-4 py-2 pr-10 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       placeholder="Enter temporary password"
                                       oninput="this.value = this.value.replace(/\s/g, '')">
                                <span aria-label="Show password" class="absolute inset-y-0 right-3 flex items-center text-gray-400 cursor-pointer hover:text-gray-600 transition" onclick="togglePasswordVisibility('editManualPassword', 'editManualPasswordToggleIcon')">
                                    <i class="fas fa-eye" id="editManualPasswordToggleIcon"></i>
                                </span>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-blue-600 mb-2">
                                Confirm Password<span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="password" id="editConfirmPassword" name="confirmPassword"
                                       class="w-full px-4 py-2 pr-10 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                       placeholder="Confirm temporary password"
                                       oninput="this.value = this.value.replace(/\s/g, '')">
                                <span aria-label="Show password" class="absolute inset-y-0 right-3 flex items-center text-gray-400 cursor-pointer hover:text-gray-600 transition" onclick="togglePasswordVisibility('editConfirmPassword', 'editConfirmPasswordToggleIcon')">
                                    <i class="fas fa-eye" id="editConfirmPasswordToggleIcon"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            
            <!-- Modal Footer -->
            <div class="flex justify-end gap-3 p-6 border-t border-gray-200 bg-gray-50 rounded-b-2xl">
                <button type="button" onclick="closeEditAccountModal()" 
                        class="border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium"
                        style="padding: 10px 24px; width: 150px; height: 44px;">
                    Cancel
                </button>
                <button type="button" onclick="submitEditAccount()" 
                        class="bg-blue-900 text-white rounded-lg hover:bg-blue-800 transition font-medium flex items-center justify-center gap-2"
                        style="padding: 10px 24px; width: 200px; height: 44px;">
                    <i class="fas fa-user-check"></i>
                    Update Account
                </button>
            </div>
        </div>
    </div>
    
    <!-- Include Footer -->
    <?php include '../../Footer.php'; ?>
    
    <!-- Queue Limit Modal -->
    <?php include 'queue_limit_modal.php'; ?>
    
    <script>
        // Backend-ready JavaScript for Account Management
        let users = [];
        let currentPage = 1;
        let totalPages = 1;
        let totalCount = 0;
        let itemsPerPage = 10;
        let currentSort = { column: '', direction: 'asc' };
        let currentFilters = {
            search: '',
            status: '',
            role: ''
        };
        
        const FULLNAME_ALLOWED_REGEX = /^[A-Za-z0-9ñÑ\s\.,]+$/;
        
        function restrictFullNameCharacters(input) {
            if (!input) return;
            const original = input.value || '';
            // Only allow letters (including ñÑ), spaces, commas, and periods - NO numbers or special characters
            const sanitized = original.replace(/[^A-Za-zñÑ\s\.,]/g, '');
            if (sanitized !== original) {
                input.value = sanitized;
            }
        }
        
        function enforceFullNameValidity(input) {
            if (!input) return true;
            restrictFullNameCharacters(input);
            const value = (input.value || '').trim();
            
            if (value === '') {
                input.setCustomValidity('Full name is required.');
                return false;
            }
            
            if (!value.includes(',')) {
                input.setCustomValidity('Full name must include a comma after the last name.');
                return false;
            }
            
            if (!FULLNAME_ALLOWED_REGEX.test(value)) {
                input.setCustomValidity('Use letters, numbers, spaces, commas, periods, and Ñ only.');
                return false;
            }
            
            input.setCustomValidity('');
            return true;
        }
        
        // Format mobile number as +63 XXX XXX XXXX
        function formatMobileNumber(input) {
            let value = input.value;
            
            // Remove all non-digit characters except +
            value = value.replace(/[^\d+]/g, '');
            
            // If user has typed anything, ensure it starts with +63
            if (value.length > 0) {
                if (!value.startsWith('+63')) {
                    // Remove any existing + or 63 at start and add proper prefix
                    value = '+63' + value.replace(/^\+?63/, '');
                }
                
                // Limit to +63 and 10 digits (total 13 characters without spaces)
                if (value.length > 13) {
                    value = value.substring(0, 13);
                }
                
                // Format as +63 XXX XXX XXXX
                let formatted = '+63';
                const digits = value.substring(3); // Get digits after +63
                
                if (digits.length > 0) {
                    formatted += ' ' + digits.substring(0, 3); // First 3 digits
                }
                if (digits.length > 3) {
                    formatted += ' ' + digits.substring(3, 6); // Next 3 digits
                }
                if (digits.length > 6) {
                    formatted += ' ' + digits.substring(6, 10); // Last 4 digits
                }
                
                value = formatted;
            }
            
            input.value = value;
        }
        
        // Initialize the interface
        document.addEventListener('DOMContentLoaded', function() {
            loadUsers();
            setupEventListeners();
            
            // Initial keepalive to seed LastActivity
            updateLastActivity();

            // Keepalive every 60s (updates DB timestamp)
            setInterval(updateLastActivity, 60000);

            // Incremental AJAX status refresh every 15s (no full rebuild)
            setInterval(incrementalStatusRefresh, 15000);

            // Full table reload every 60s for structural changes (new users, deletions)
            setInterval(loadUsers, 60000);
            
            const addFullNameInput = document.getElementById('addFullName');
            const editFullNameInput = document.getElementById('editFullName');
            [addFullNameInput, editFullNameInput].forEach(input => {
                if (!input) return;
                // Only validate on blur to avoid annoying tooltips while typing
                input.addEventListener('blur', () => enforceFullNameValidity(input));
                // Clear any validation errors while typing
                input.addEventListener('input', () => input.setCustomValidity(''));
            });
        });
        
        // Update LastActivity for current user
        function updateLastActivity() {
            fetch('../keepalive.php')
                .then(response => {
                    if (response.status === 401) {
                        // User logged out, redirect to login
                        window.location.href = '../Signin.php';
                        return;
                    }
                    if (!response.ok) {
                        console.error('Activity update failed:', response.status);
                        return;
                    }
                    return response.json();
                })
                .then(data => {
                    if (data && data.success) {
                        // Only update status/lastActive cells to avoid flicker
                        incrementalStatusRefresh();
                    }
                })
                .catch(error => {
                    console.error('Error updating LastActivity:', error);
                });
        }

        // Incremental status/lastActive refresh without rebuilding full table
        function incrementalStatusRefresh() {
            const params = new URLSearchParams({
                action: 'list',
                page: currentPage,
                limit: itemsPerPage,
                sort: currentSort.column,
                direction: currentSort.direction,
                search: currentFilters.search,
                status: currentFilters.status,
                role: currentFilters.role
            });
            fetch('?' + params.toString())
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    if (!data || !data.success) return;
                    const map = new Map();
                    (data.users || []).forEach(u => map.set(String(u.id), u));
                    document.querySelectorAll('#usersTableBody tr[data-user-id]').forEach(row => {
                        const id = row.getAttribute('data-user-id');
                        if (!map.has(id)) return;
                        const u = map.get(id);
                        const dot = row.querySelector('.status-dot');
                        const statusText = row.querySelector('.status-text');
                        const lastActiveText = row.querySelector('.last-active-text');
                        if (dot && statusText) {
                            if (u.status === 'active') {
                                dot.style.backgroundColor = '#16A34A';
                                statusText.textContent = 'Active';
                                statusText.style.color = '#22C55E';
                            } else {
                                dot.style.backgroundColor = '#9CA3AF';
                                statusText.textContent = 'Inactive';
                                statusText.style.color = '#6B7280';
                            }
                        }
                        if (lastActiveText) {
                            lastActiveText.textContent = u.lastActive || 'Never';
                        }
                    });
                })
                .catch(() => {});
        }
        
        // Load users from backend
        function loadUsers() {
            const params = new URLSearchParams({
                page: currentPage,
                limit: itemsPerPage,
                sort: currentSort.column,
                direction: currentSort.direction,
                ...currentFilters
            });
            
            // Fetch from backend in this file
            console.log('Loading users from:', `User.php?action=list&${params}`);
            fetch(`User.php?action=list&${params}`)
                .then(response => {
                    console.log('Response status:', response.status, response.statusText);
                    if (!response.ok) {
                        return response.text().then(text => {
                            console.error('Server error:', response.status, text);
                            throw new Error(`Server error: ${response.status} - ${text.substring(0, 200)}`);
                        });
                    }
                    return response.text().then(text => {
                        console.log('Raw response:', text.substring(0, 500));
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            console.error('JSON parse error:', e, 'Text:', text);
                            throw new Error('Invalid JSON response: ' + text.substring(0, 200));
                        }
                    });
                })
                .then(data => {
                    console.log('Parsed data:', data);
                    if (data && data.success !== false) {
                        users = data.users || [];
                        totalPages = data.totalPages || 1;
                        totalCount = data.total || users.length;
                        console.log('Users loaded:', users.length, 'Total:', totalCount);
                        updateUsersTable();
                        updatePagination();
                        updateExportButton();
                    } else {
                        console.error('Backend error:', data);
                        alert('Error loading users: ' + (data && data.error ? data.error : 'Unknown error'));
                        users = [];
                        totalPages = 1;
                        totalCount = 0;
                        updateUsersTable();
                        updatePagination();
                        updateExportButton();
                    }
                })
                .catch(error => {
                    console.error('Error loading users:', error);
                    alert('Failed to load users: ' + error.message);
                    // No dummy data - empty state
                    users = [];
                    totalPages = 1;
                    totalCount = 0;
                    updateUsersTable();
                    updatePagination();
                    updateExportButton();
                });
        }
        
        // Update users table
        function updateUsersTable() {
            const tbody = document.getElementById('usersTableBody');
            const table = document.getElementById('usersTable');
            const paginationContainer = document.getElementById('paginationContainer');
            const userCount = users.length;
            const hasPagination = totalPages > 1;
            
            // Update table rounded corners based on pagination
            if (table) {
                if (hasPagination) {
                    table.classList.remove('rounded-b-lg');
                    table.classList.add('rounded-t-lg');
                } else {
                    table.classList.remove('rounded-t-lg');
                    table.classList.add('rounded-lg');
                }
            }
            
            if (users.length === 0) {
                const roundedClass = hasPagination ? '' : 'rounded-b-lg';
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center ${roundedClass}">
                            <div class="flex flex-col items-center">
                                <i class="fas fa-users text-gray-300 text-4xl mb-4"></i>
                                <h3 class="text-lg font-medium text-gray-900 mb-2">No users found</h3>
                                <p class="text-gray-500">No user accounts available at the moment.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }
            
            tbody.innerHTML = users.map((user, index) => {
                const isLastRow = (index === userCount - 1);
                const firstCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0 rounded-bl-lg' : (isLastRow && hasPagination ? 'px-6 py-4 whitespace-nowrap border-b border-gray-200' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200');
                const middleCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200';
                const lastCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap text-sm text-gray-500 border-b-0 rounded-br-lg relative' : 'px-6 py-4 whitespace-nowrap text-sm text-gray-500 border-b border-gray-200 relative';
                
                // Compute initials: match header logic
                let initials = '';
                if (user.name) {
                    let name = user.name.trim();
                    if (name.includes(',')) {
                        let parts = name.split(',');
                        let lastName = parts[0].trim();
                        let afterComma = parts[1] ? parts[1].trim().split(/\s+/) : [];
                        let givenNames = [];
                        afterComma.forEach(function(p) {
                            let clean = p.replace(/\./g, '').trim();
                            if (clean !== '') {
                                givenNames.push(clean);
                            }
                        });
                        let firstInitial = '';
                        let secondInitial = '';
                        if (givenNames.length >= 2) {
                            firstInitial = givenNames[0][0];
                            secondInitial = givenNames[1][0];
                        } else if (givenNames.length === 1) {
                            firstInitial = givenNames[0][0];
                            secondInitial = lastName[0];
                        }
                        initials = (firstInitial + secondInitial).toUpperCase();
                    } else {
                        // No comma: use first letter of first and second word
                        const words = name.trim().split(/\s+/);
                        if (words.length === 1) {
                            initials = words[0].substring(0, 2).toUpperCase();
                        } else {
                            initials = (words[0][0] + words[1][0]).toUpperCase();
                        }
                    }
                }
                return `
                <tr class="hover:bg-gray-50" data-user-id="${user.id}" data-student-id="${user.idNumber}">
                    <td class="${firstCellClass}">
                        <span class="text-sm font-medium text-gray-900">${user.idNumber}</span>
                    </td>
                    <td class="${middleCellClass}">
                        <div class="flex items-center">
                            <div class="h-10 w-10 flex-shrink-0">
                                <div class="w-10 h-10 rounded-full bg-blue-900 text-white font-semibold flex items-center justify-center text-lg select-none" title="${user.name}">${initials}</div>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-gray-900">${user.name}</div>
                            </div>
                        </div>
                    </td>
                    <td class="${middleCellClass}">
                        <span class="text-sm text-gray-900">${user.email}</span>
                    </td>
                    <td class="${middleCellClass}">
                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full ${
                            (user.role && user.role.toLowerCase() === 'admin') ? '' : 'bg-blue-100 text-blue-800'
                        }" style="${(user.role && user.role.toLowerCase() === 'admin') ? 'background-color: #FEE2E2; color: #991B1B;' : ''}">
                            ${(user.role && user.role.toLowerCase() === 'admin') ? 'Admin' : (user.role === 'Working' ? 'Working Scholar' : (user.role ? user.role.charAt(0).toUpperCase() + user.role.slice(1).replace(/_/g, ' ') : 'Working Scholar'))}
                        </span>
                    </td>
                    <td class="${middleCellClass}">
                        <div class="flex items-center" data-status-wrapper>
                            <div class="w-2 h-2 rounded-full mr-2 status-dot" style="${user.status === 'active' ? 'background-color: #16A34A;' : 'background-color: #9CA3AF;'}"></div>
                            <span class="text-sm capitalize status-text" style="${user.status === 'active' ? 'color: #22C55E;' : 'color: #6B7280;'}">${user.status === 'active' ? 'Active' : 'Inactive'}</span>
                        </div>
                    </td>
                    <td class="${middleCellClass}">
                        <div class="flex items-center last-active-wrapper">
                            <i class="fas fa-clock text-gray-400 mr-2"></i>
                            <span class="text-sm text-gray-900 last-active-text">${user.lastActive || 'Never'}</span>
                        </div>
                    </td>
                    <td class="${lastCellClass}">
                        <button onclick="toggleActionMenu(${user.id}, event)" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <div id="actionDropdown-${user.id}" class="hidden fixed bg-white rounded-xl shadow-xl border border-gray-200" style="z-index: 9999; min-width: 140px;">
                            <div class="py-2">
                                <button onclick="viewUser(${user.id})" class="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center space-x-3 transition">
                                    <i class="far fa-eye text-gray-600 text-base"></i>
                                    <span class="font-medium">View</span>
                                </button>
                                <button onclick="editUser(${user.id})" class="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center space-x-3 transition">
                                    <i class="fas fa-edit text-blue-500 text-base"></i>
                                    <span class="font-medium">Edit</span>
                                </button>
                                <button onclick="deleteUser(${user.id})" class="w-full text-left px-4 py-3 text-sm text-red-600 hover:bg-red-50 flex items-center space-x-3 transition">
                                    <i class="fas fa-trash-alt text-red-600 text-base"></i>
                                    <span class="font-medium">Delete</span>
                                </button>
                            </div>
                        </div>
                    </td>
                </tr>
            `;
            }).join('');
        }
        
        // Update pagination
        function updatePagination() {
            const pagination = document.getElementById('pagination');
            const paginationContainer = document.getElementById('paginationContainer');
            const showingFrom = document.getElementById('showingFrom');
            const showingTo = document.getElementById('showingTo');
            const totalResults = document.getElementById('totalResults');
            
            const startItem = (currentPage - 1) * itemsPerPage + 1;
            const endItem = Math.min(currentPage * itemsPerPage, totalCount);
            
            showingFrom.textContent = totalCount > 0 ? startItem : 0;
            showingTo.textContent = endItem;
            totalResults.textContent = totalCount;
            
            if (totalPages <= 1) {
                paginationContainer.classList.add('hidden');
                return;
            }
            
            paginationContainer.classList.remove('hidden');
            let paginationHTML = '';
            
            // Previous button
            if (currentPage > 1) {
                paginationHTML += `
                    <button onclick="changePage(${currentPage - 1})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        &lt; Previous
                    </button>
                `;
            } else {
                paginationHTML += `
                    <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                        &lt; Previous
                    </span>
                `;
            }
            
            // Show first page
            if (currentPage > 3) {
                paginationHTML += `
                    <button onclick="changePage(1)" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">1</button>
                `;
                if (currentPage > 4) {
                    paginationHTML += `<span class="px-2 text-sm" style="color: #687280;">...</span>`;
                }
            }
            
            // Show pages around current page
            const startPage = Math.max(1, currentPage - 1);
            const endPage = Math.min(totalPages, currentPage + 1);
            for (let i = startPage; i <= endPage; i++) {
                paginationHTML += `
                    <button onclick="changePage(${i})" class="px-3 py-2 text-sm font-medium rounded-md border" style="${i === currentPage ? 'color: #FFFFFF; background-color: #004178; border-color: #004178;' : 'color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;'}">
                        ${i}
                    </button>
                `;
            }
            
            // Show last page
            if (currentPage < totalPages - 2) {
                if (currentPage < totalPages - 3) {
                    paginationHTML += `<span class="px-2 text-sm" style="color: #687280;">...</span>`;
                }
                paginationHTML += `
                    <button onclick="changePage(${totalPages})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">${totalPages}</button>
                `;
            }
            
            // Next button
            if (currentPage < totalPages) {
                paginationHTML += `
                    <button onclick="changePage(${currentPage + 1})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        Next &gt;
                    </button>
                `;
            } else {
                paginationHTML += `
                    <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                        Next &gt;
                    </span>
                `;
            }
            
            pagination.innerHTML = paginationHTML;
        }
        
        // Update export button state
        function updateExportButton() {
            const exportBtn = document.getElementById('exportBtn');
            if (typeof users !== 'undefined' && Array.isArray(users) && users.length > 0) {
                exportBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                exportBtn.classList.add('hover:bg-blue-800');
                exportBtn.disabled = false;
            } else {
                exportBtn.classList.add('opacity-50', 'cursor-not-allowed');
                exportBtn.classList.remove('hover:bg-blue-800');
                exportBtn.disabled = true;
            }
        }
        
        // Setup event listeners
        function setupEventListeners() {
            document.getElementById('searchInput').addEventListener('input', debounce(handleSearch, 300));
            document.getElementById('statusFilter').addEventListener('change', handleFilterChange);
            document.getElementById('roleFilter').addEventListener('change', handleFilterChange);
            document.getElementById('clearFiltersBtn').addEventListener('click', clearFilters);
            
            // Close dropdowns when clicking outside
            document.addEventListener('click', function(event) {
                const exportDropdown = document.getElementById('exportDropdown');
                if (!exportDropdown.contains(event.target)) {
                    closeExportDropdown();
                }
                
                // Close all action menus if clicking outside
                document.querySelectorAll('[id^="actionDropdown-"]').forEach(menu => {
                    if (!menu.contains(event.target) && !event.target.closest('button[onclick*="toggleActionMenu"]')) {
                        menu.classList.add('hidden');
                    }
                });
                
                // Close view modal when clicking outside
                const viewModal = document.getElementById('viewUserModal');
                if (event.target === viewModal) {
                    closeViewModal();
                }
            });
            
            // Close modals on Escape key
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    const viewModal = document.getElementById('viewUserModal');
                    if (!viewModal.classList.contains('hidden')) {
                        closeViewModal();
                    }
                    
                    const addAccountModal = document.getElementById('addAccountModal');
                    if (!addAccountModal.classList.contains('hidden')) {
                        closeAddAccountModal();
                    }
                    
                    const editAccountModal = document.getElementById('editAccountModal');
                    if (!editAccountModal.classList.contains('hidden')) {
                        closeEditAccountModal();
                    }
                    
                    const successModal = document.getElementById('successModal');
                    if (!successModal.classList.contains('hidden')) {
                        closeSuccessModal();
                    }
                }
            });
            
            // Close add account modal when clicking outside
            document.getElementById('addAccountModal')?.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeAddAccountModal();
                }
            });
            
            // Close edit account modal when clicking outside
            document.getElementById('editAccountModal')?.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeEditAccountModal();
                }
            });
            
            // Close success modal when clicking outside
            document.getElementById('successModal')?.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeSuccessModal();
                }
            });
        }
        
        // Handle search
        function handleSearch(event) {
            currentFilters.search = event.target.value;
            currentPage = 1;
            loadUsers();
        }
        
        // Handle filter changes
        function handleFilterChange(event) {
            const filterType = event.target.id.replace('Filter', '');
            currentFilters[filterType] = event.target.value;
            currentPage = 1;
            loadUsers();
        }
        
        // Clear all filters
        function clearFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('statusFilter').value = '';
            document.getElementById('roleFilter').value = '';
            
            currentFilters = {
                search: '',
                status: '',
                role: ''
            };
            
            currentPage = 1;
            loadUsers();
        }
        
        // Change page
        function changePage(page) {
            currentPage = page;
            loadUsers();
        }
        
        // Sort table
        function sortTable(column) {
            if (currentSort.column === column) {
                currentSort.direction = currentSort.direction === 'asc' ? 'desc' : 'asc';
            } else {
                currentSort.column = column;
                currentSort.direction = 'asc';
            }
            
            // Update sort icons
            document.querySelectorAll('[id^="sortIcon-"]').forEach(icon => {
                icon.className = 'fas fa-sort text-gray-400';
            });
            
            const sortIcon = document.getElementById(`sortIcon-${column}`);
            if (sortIcon) {
                sortIcon.className = currentSort.direction === 'asc' 
                    ? 'fas fa-sort-up text-gray-600' 
                    : 'fas fa-sort-down text-gray-600';
            }
            
            currentPage = 1;
            loadUsers();
        }
        
        // Toggle export dropdown
        function toggleExportDropdown(event) {
            event.preventDefault();
            event.stopPropagation();
            
            const exportBtn = document.getElementById('exportBtn');
            if (exportBtn && exportBtn.disabled) {
                console.log('Export button is disabled');
                return;
            }
            
            const menu = document.getElementById('exportMenu');
            if (!menu) {
                console.error('Export menu not found');
                return;
            }
            
            // Toggle the menu visibility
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
        
        // Toggle action menu
        function toggleActionMenu(userId, event) {
            event.stopPropagation();
            const menu = document.getElementById(`actionDropdown-${userId}`);
            const button = event.currentTarget;
            
            // Close all other action menus
            document.querySelectorAll('[id^="actionDropdown-"]').forEach(m => {
                if (m.id !== `actionDropdown-${userId}`) {
                    m.classList.add('hidden');
                }
            });
            
            if (menu.classList.contains('hidden')) {
                // Get button position
                const rect = button.getBoundingClientRect();
                
                // Position the menu: below the button and aligned to the right
                menu.style.top = `${rect.bottom + 8}px`;
                menu.style.left = `${rect.left - 100}px`; // Position to the left of the button
                
                menu.classList.remove('hidden');
            } else {
                menu.classList.add('hidden');
            }
        }
        
        // Export to format
        function exportToFormat(format) {
            closeExportDropdown();
            
            // Check if users exist (warn but still allow export - backend will handle empty case)
            if (typeof users === 'undefined' || !Array.isArray(users) || users.length === 0) {
                if (!confirm('No users are currently loaded. The export may be empty. Do you want to continue?')) {
                    return;
                }
            }
            
            // Build export URL with current filters
            const params = new URLSearchParams(window.location.search);
            params.set('format', format);
            
            // Open export in new window
            window.location.href = 'export_users.php?' + params.toString();
        }
        
        // Action functions
        function viewUser(userId) {
            // Find the user by ID
            const user = users.find(u => u.id === userId);
            if (!user) {
                console.error('User not found:', userId);
                return;
            }
            
            // Populate modal with user data
            document.getElementById('modalTitle').textContent = `View #${user.idNumber || 'Unknown'} Details`;
            document.getElementById('modalFullName').textContent = user.name || '--';
            document.getElementById('modalIdNumber').textContent = user.idNumber || '--';
            // Handle course - check if it exists and is not empty, display course name
            const courseValue = (user.course && user.course.trim() !== '') ? getCourseDisplayName(user.course.trim()) : '--';
            document.getElementById('modalCourse').textContent = courseValue;
            // Handle year level - check if it exists and is not empty
            const yearLevelValue = (user.yearLevel && user.yearLevel.toString().trim() !== '') ? user.yearLevel : '--';
            document.getElementById('modalYearLevel').textContent = yearLevelValue;
            document.getElementById('modalEmail').textContent = user.email || '--';
            document.getElementById('modalMobile').textContent = user.mobile || '--';
            
            // Debug: Log user data to console to help diagnose issues
            console.log('Viewing user:', {
                id: user.id,
                idNumber: user.idNumber,
                name: user.name,
                course: user.course,
                yearLevel: user.yearLevel,
                email: user.email,
                mobile: user.mobile
            });
            
            // Show modal
            document.getElementById('viewUserModal').classList.remove('hidden');
            
            // Close action menu
            document.getElementById(`actionDropdown-${userId}`).classList.add('hidden');
        }
        
        function closeViewModal() {
            document.getElementById('viewUserModal').classList.add('hidden');
        }
        
        // Make function globally available
        window.closeViewModal = closeViewModal;
        
        function editUser(userId) {
            // Find the user by ID
            const user = users.find(u => u.id === userId);
            if (!user) {
                console.error('User not found:', userId);
                return;
            }
            
            // Populate modal with user data
            document.getElementById('editModalTitle').textContent = `Update #${user.idNumber || 'Unknown'} Account`;
            document.getElementById('editUserId').value = user.id;
            document.getElementById('editFullName').value = user.name || '';
            document.getElementById('editIdNumber').value = user.idNumber || '';
            // Set course in both search input and hidden input
            const currentCourse = user.course || '';
            document.getElementById('editCourseSearch').value = currentCourse;
            document.getElementById('editCourse').value = currentCourse;
            document.getElementById('editYearLevel').value = user.yearLevel || '';
            document.getElementById('editEmail').value = user.email || '';
            document.getElementById('editMobile').value = user.mobile || '';
            
            // Hide both password sections by default (keep existing password)
            document.getElementById('editAutoPasswordSection').classList.add('hidden');
            document.getElementById('editManualPasswordSection').classList.add('hidden');
            
            // Reset radio buttons to "keep"
            document.querySelector('input[name="editPasswordOption"][value="keep"]').checked = true;
            
            // Show modal
            document.getElementById('editAccountModal').classList.remove('hidden');
            
            // Initialize course search after modal is shown
            setTimeout(initEditCourseSearch, 100);
            
            // Close action menu
            document.getElementById(`actionDropdown-${userId}`).classList.add('hidden');
        }
        
        function closeEditAccountModal() {
            document.getElementById('editAccountModal').classList.add('hidden');
        }
        
        function toggleEditPasswordOption() {
            const selected = document.querySelector('input[name="editPasswordOption"]:checked').value;
            const autoSection = document.getElementById('editAutoPasswordSection');
            const manualSection = document.getElementById('editManualPasswordSection');
            
            if (selected === 'keep') {
                autoSection.classList.add('hidden');
                manualSection.classList.add('hidden');
            } else if (selected === 'auto') {
                regenerateEditPassword();
                autoSection.classList.remove('hidden');
                manualSection.classList.add('hidden');
            } else {
                autoSection.classList.add('hidden');
                manualSection.classList.remove('hidden');
            }
        }
        
        function regenerateEditPassword() {
            const charset = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
            const specialChars = '!@#$%^&*';
            const numbers = '0123456789';
            const upperCase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            const lowerCase = 'abcdefghijklmnopqrstuvwxyz';
            
            let password = '';
            
            // Ensure at least one of each type
            password += upperCase[Math.floor(Math.random() * upperCase.length)];
            password += lowerCase[Math.floor(Math.random() * lowerCase.length)];
            password += numbers[Math.floor(Math.random() * numbers.length)];
            password += specialChars[Math.floor(Math.random() * specialChars.length)];
            
            // Fill the rest randomly (total 12 characters)
            for (let i = password.length; i < 12; i++) {
                password += charset[Math.floor(Math.random() * charset.length)];
            }
            
            // Shuffle the password
            password = password.split('').sort(() => Math.random() - 0.5).join('');
            
            document.getElementById('editGeneratedPassword').value = password;
        }
        
        function copyEditPassword() {
            const passwordInput = document.getElementById('editGeneratedPassword');
            passwordInput.select();
            passwordInput.setSelectionRange(0, 99999); // For mobile devices
            
            navigator.clipboard.writeText(passwordInput.value).then(() => {
                // Show success message
                const copyBtn = event.target.closest('button');
                const originalText = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                copyBtn.classList.add('bg-green-50', 'text-green-600', 'border-green-300');
                
                setTimeout(() => {
                    copyBtn.innerHTML = originalText;
                    copyBtn.classList.remove('bg-green-50', 'text-green-600', 'border-green-300');
                }, 2000);
            }).catch(err => {
                console.error('Failed to copy password:', err);
                alert('Failed to copy password. Please copy manually.');
            });
        }
        
        function submitEditAccount() {
            const form = document.getElementById('editAccountForm');
            
            // Validate form
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            
            const fullNameInput = document.getElementById('editFullName');
            const fullName = fullNameInput.value;
            
            if (!enforceFullNameValidity(fullNameInput)) {
                fullNameInput.reportValidity();
                fullNameInput.focus();
                return;
            }
            
            // Validate name format: Last Name, First Name Middle Name
            if (!fullName.includes(',')) {
                alert('Full name must be in this format: Last Name, First Name Middle Name\n(comma required after last name)');
                fullNameInput.focus();
                return;
            }
            
            // Check that name contains only allowed characters (NO numbers or special characters)
            const namePattern = /^[A-Za-zñÑ\s\.,]+$/;
            if (!namePattern.test(fullName)) {
                alert('Full name may only contain letters, spaces, commas, periods, and Ñ. Numbers and special characters are not allowed.');
                fullNameInput.focus();
                return;
            }
            
            // Validate the format more strictly
            const nameParts = fullName.split(',');
            if (nameParts.length !== 2 || nameParts[0].trim() === '' || nameParts[1].trim() === '') {
                alert('Full name must be in this format: Last Name, First Name Middle Name\n(comma required after last name)');
                fullNameInput.focus();
                return;
            }
            
            // Additional check: ensure no numbers in name parts
            for (let part of nameParts) {
                if (/\d/.test(part.trim())) {
                    alert('Full name cannot contain numbers. Please use only letters.');
                    fullNameInput.focus();
                    return;
                }
            }
            
            // Enhanced email validation
            const emailInput = document.getElementById('editEmail');
            const emailValue = emailInput.value.trim();
            
            // Step 1: Basic format check
            const basicEmailPattern = /^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
            if (!basicEmailPattern.test(emailValue)) {
                alert('Invalid email address format\nExample: user@example.com');
                emailInput.focus();
                return;
            }
            
            // Step 2: Split email into parts
            const emailParts = emailValue.split('@');
            if (emailParts.length !== 2) {
                alert('Invalid email format. Email must contain @ symbol.');
                emailInput.focus();
                return;
            }
            
            const localPart = emailParts[0];
            const domainPart = emailParts[1];
            
            // Step 3: Validate local part (before @)
            if (localPart.length === 0 || localPart.length > 64) {
                alert('Invalid email: local part (before @) must be 1-64 characters');
                emailInput.focus();
                return;
            }
            
            // Local part cannot start or end with dot
            if (localPart.startsWith('.') || localPart.endsWith('.')) {
                alert('Invalid email: local part cannot start or end with a dot');
                emailInput.focus();
                return;
            }
            
            // Step 4: Validate domain part (after @)
            if (domainPart.length === 0 || domainPart.length > 255) {
                alert('Invalid email: domain part (after @) is invalid');
                emailInput.focus();
                return;
            }
            
            // Domain must contain at least one dot
            if (!domainPart.includes('.')) {
                alert('Invalid email: domain must contain a dot (e.g., example.com)');
                emailInput.focus();
                return;
            }
            
            // Step 5: Validate domain parts
            const domainParts = domainPart.split('.');
            const tld = domainParts[domainParts.length - 1];
            
            // Validate TLD
            if (!tld || tld.length < 2 || tld.length > 63) {
                alert('Invalid email: domain extension must be 2-63 characters');
                emailInput.focus();
                return;
            }
            
            if (!/^[a-zA-Z]+$/.test(tld)) {
                alert('Invalid email: domain extension must contain only letters');
                emailInput.focus();
                return;
            }
            
            // Validate each domain part
            for (let part of domainParts) {
                if (part.length === 0 || part.length > 63) {
                    alert('Invalid email: domain name parts must be 1-63 characters');
                    emailInput.focus();
                    return;
                }
                
                // Domain parts cannot start or end with hyphen
                if (part.startsWith('-') || part.endsWith('-')) {
                    alert('Invalid email: domain parts cannot start or end with hyphen');
                    emailInput.focus();
                    return;
                }
            }
            
            // Validate mobile number format
            const mobileNumber = document.getElementById('editMobile').value;
            if (!mobileNumber.startsWith('+63')) {
                alert('Mobile number must start with +63');
                document.getElementById('editMobile').focus();
                return;
            }
            
            // Check if mobile has 10 digits after +63 (allowing spaces)
            const mobileDigits = mobileNumber.replace(/\D/g, '').substring(2); // Remove +63 and count remaining
            if (mobileDigits.length !== 10) {
                alert('Mobile number must have 10 digits after +63\nExample: +63 912 345 6789');
                document.getElementById('editMobile').focus();
                return;
            }
            
            // Check if first digit after +63 is 9
            if (!mobileDigits.startsWith('9')) {
                alert('Please enter a valid mobile number\nMobile numbers must start with +63 9');
                document.getElementById('editMobile').focus();
                return;
            }
            
            const passwordOption = document.querySelector('input[name="editPasswordOption"]:checked').value;
            let password = '';
            if (passwordOption === 'auto') {
                password = document.getElementById('editGeneratedPassword').value;
            } else if (passwordOption === 'manual') {
                password = document.getElementById('editManualPassword').value;
            }
            // If 'keep', password stays empty and backend won't update it
            
            const formData = {
                userId: document.getElementById('editUserId').value,
                fullName: fullName,
                idNumber: document.getElementById('editIdNumber').value,
                course: normalizeCourseName(document.getElementById('editCourse').value), // Normalize course name
                yearLevel: document.getElementById('editYearLevel').value,
                email: document.getElementById('editEmail').value,
                mobile: mobileNumber,
                passwordOption: passwordOption,
                password: password
            };
            
            // Validate manual password if selected
            if (formData.passwordOption === 'manual') {
                const manualPassword = document.getElementById('editManualPassword').value;
                const confirmPassword = document.getElementById('editConfirmPassword').value;
                
                if (!manualPassword || !confirmPassword) {
                    alert('Please enter and confirm the password.');
                    return;
                }
                
                // Check for whitespace in password
                if (/\s/.test(manualPassword)) {
                    alert('Password cannot contain whitespace (spaces, tabs, or newlines).');
                    document.getElementById('editManualPassword').focus();
                    return;
                }
                
                if (manualPassword !== confirmPassword) {
                    alert('Passwords do not match. Please try again.');
                    return;
                }
            }
            
            // Send data to backend
            fetch(`?action=update`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(formData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Account updated successfully!');
                    closeEditAccountModal();
                    // Reload user list from server to reflect changes immediately
                    loadUsers();
                } else {
                    alert('Error updating account: ' + (data.error || 'Unknown error'));
                }
            })
            .catch((error) => {
                console.error('Error:', error);
                alert('Network error: ' + error.message);
            });
        }
        
        function deleteUser(userId) {
            if (!userId || userId <= 0) {
                alert('Invalid user id');
                return;
            }
            const user = users.find(u => u.id === userId);
            const name = user ? user.name : 'this account';
            if (!confirm('Are you sure you want to permanently delete ' + name + '? This action cannot be undone.')) {
                return;
            }
            fetch('?action=delete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ userId })
            })
            .then(r => r.json())
            .then(data => {
                if (data && data.success) {
                    // Remove from local array then reload full list to keep pagination accurate
                    users = users.filter(u => u.id !== userId);
                    loadUsers();
                } else {
                    alert('Delete failed: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('Network error: ' + err.message);
            });
        }
        
        // Complete course list (full names - alphabetically sorted)
        const courses = [
            'BS Accountancy',
            'BS Architecture',
            'BS Biology',
            'BS Business Administration',
            'BS Civil Engineering',
            'BS Computer Engineering',
            'BS Computer Science',
            'BS Criminology',
            'BS Education',
            'BS Electrical Engineering',
            'BS Electronics Engineering',
            'BS Entrepreneurship',
            'BS Hotel and Restaurant Management',
            'BS Information Technology',
            'BS Information Systems',
            'BS Mechanical Engineering',
            'BS Medical Technology',
            'BS Nursing',
            'BS Pharmacy',
            'BS Psychology',
            'BS Social Work',
            'BS Tourism Management'
        ];
        
        // Function to normalize course name (for display consistency)
        function normalizeCourseName(courseName) {
            if (!courseName) return '';
            return courseName.trim();
        }
        
        // Function to get display name for course
        function getCourseDisplayName(courseName) {
            if (!courseName) return '--';
            return normalizeCourseName(courseName);
        }
        
        // Initialize course search dropdown for add account modal
        function initAddCourseSearch() {
            const input = document.getElementById('addCourseSearch');
            const dropdown = document.getElementById('addCourseDropdown');
            const hiddenInput = document.getElementById('addCourse');
            let filteredCourses = [...courses];
            let focusedIndex = -1;
            let searchTimeout;

            if (!input || !dropdown || !hiddenInput) return;

            // Populate dropdown with courses (showing full course names)
            function populateDropdown(coursesToShow) {
                dropdown.innerHTML = '';
                if (coursesToShow.length === 0) {
                    dropdown.innerHTML = '<li class="px-3 py-2 text-gray-500 cursor-default select-none">No results found</li>';
                    return;
                }
                
                coursesToShow.forEach(course => {
                    const li = document.createElement('li');
                    li.className = 'cursor-pointer px-3 py-2 hover:bg-blue-100';
                    li.setAttribute('data-value', course);
                    li.setAttribute('role', 'option');
                    li.setAttribute('tabindex', '0');
                    li.textContent = course; // Show full course name
                    
                    li.addEventListener('click', () => selectOption(li));
                    li.addEventListener('mouseenter', () => {
                        clearFocus();
                        li.classList.add('bg-blue-200');
                        focusedIndex = coursesToShow.indexOf(course);
                    });
                    
                    dropdown.appendChild(li);
                });
            }

            // Toggle dropdown visibility
            function toggleDropdown(show) {
                if (show) {
                    dropdown.classList.remove('hidden');
                    input.setAttribute('aria-expanded', 'true');
                    populateDropdown(filteredCourses);
                } else {
                    dropdown.classList.add('hidden');
                    input.setAttribute('aria-expanded', 'false');
                    focusedIndex = -1;
                }
            }

            // Clear focus from all options
            function clearFocus() {
                dropdown.querySelectorAll('li').forEach(li => {
                    li.classList.remove('bg-blue-200');
                });
            }

            // Filter courses based on search term
            function filterCourses(searchTerm) {
                const term = searchTerm.toLowerCase();
                filteredCourses = courses.filter(course => {
                    const courseLower = course.toLowerCase();
                    return courseLower.includes(term);
                });
                populateDropdown(filteredCourses);
            }

            // Select option
            function selectOption(option) {
                if (option.classList.contains('cursor-default')) return;
                const selectedCourse = option.getAttribute('data-value');
                // Store the full course name (database supports VARCHAR)
                const courseValue = normalizeCourseName(selectedCourse);
                input.value = selectedCourse; // Display full course name
                hiddenInput.value = courseValue; // Store full course name for database
                input.setCustomValidity('');
                toggleDropdown(false);
                focusedIndex = -1;
            }

            // Search courses with debouncing
            function searchCourses(searchTerm) {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    if (searchTerm.length > 0) {
                        filterCourses(searchTerm);
                    } else {
                        filteredCourses = [...courses];
                        populateDropdown(filteredCourses);
                    }
                }, 150);
            }

            // Event listeners
            input.addEventListener('click', () => {
                if (input.value.length === 0) {
                    filteredCourses = [...courses];
                }
                toggleDropdown(true);
            });

            input.addEventListener('input', (e) => {
                const value = e.target.value;
                if (value.length > 0) {
                    toggleDropdown(true);
                    searchCourses(value);
                } else {
                    hiddenInput.value = '';
                    filteredCourses = [...courses];
                    if (!dropdown.classList.contains('hidden')) {
                        populateDropdown(filteredCourses);
                    }
                }

                const typed = value.trim();
                if (typed) {
                    // Try to find by full name
                    const byName = courses.find(c => c.toLowerCase() === typed.toLowerCase());
                    if (byName) {
                        hiddenInput.value = byName;
                        input.setCustomValidity('');
                    } else {
                        // Try to find by partial match
                        const byPartial = courses.find(c => c.toLowerCase().includes(typed.toLowerCase()));
                        if (byPartial) {
                            hiddenInput.value = byPartial;
                            input.setCustomValidity('');
                        } else {
                            hiddenInput.value = '';
                        }
                    }
                }
            });

            input.addEventListener('blur', () => {
                const typed = input.value.trim();
                if (!typed) {
                    hiddenInput.value = '';
                    return;
                }
                const byName = courses.find(c => c.toLowerCase() === typed.toLowerCase());
                if (hiddenInput.value && hiddenInput.value.toLowerCase() === typed.toLowerCase()) {
                    input.setCustomValidity('');
                    return;
                }
                if (byName) {
                    input.value = byName;
                    hiddenInput.value = byName;
                    input.setCustomValidity('');
                } else {
                    // Try partial match
                    const byPartial = courses.find(c => c.toLowerCase().includes(typed.toLowerCase()));
                    if (byPartial) {
                        input.value = byPartial;
                        hiddenInput.value = byPartial;
                        input.setCustomValidity('');
                    } else {
                        hiddenInput.value = '';
                    }
                }
            });

            input.addEventListener('keydown', (e) => {
                const visibleOptions = Array.from(dropdown.querySelectorAll('li:not(.cursor-default)'));
                
                if (dropdown.classList.contains('hidden')) {
                    if (e.key === 'ArrowDown' || e.key === 'Enter') {
                        e.preventDefault();
                        toggleDropdown(true);
                    }
                    return;
                }

                switch(e.key) {
                    case 'ArrowDown':
                        e.preventDefault();
                        focusedIndex = (focusedIndex + 1) % visibleOptions.length;
                        clearFocus();
                        visibleOptions[focusedIndex].classList.add('bg-blue-200');
                        visibleOptions[focusedIndex].scrollIntoView({ block: 'nearest' });
                        break;
                    case 'ArrowUp':
                        e.preventDefault();
                        focusedIndex = (focusedIndex - 1 + visibleOptions.length) % visibleOptions.length;
                        clearFocus();
                        visibleOptions[focusedIndex].classList.add('bg-blue-200');
                        visibleOptions[focusedIndex].scrollIntoView({ block: 'nearest' });
                        break;
                    case 'Enter':
                        e.preventDefault();
                        if (focusedIndex >= 0 && visibleOptions[focusedIndex]) {
                            selectOption(visibleOptions[focusedIndex]);
                        }
                        break;
                    case 'Escape':
                        toggleDropdown(false);
                        break;
                }
            });

            // Close dropdown when clicking outside
            document.addEventListener('click', (e) => {
                if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                    toggleDropdown(false);
                }
            });
        }
        
        // Initialize course search dropdown for edit account modal (same as add)
        function initEditCourseSearch() {
            const input = document.getElementById('editCourseSearch');
            const dropdown = document.getElementById('editCourseDropdown');
            const hiddenInput = document.getElementById('editCourse');
            let filteredCourses = [...courses];
            let focusedIndex = -1;
            let searchTimeout;

            if (!input || !dropdown || !hiddenInput) return;

            // Populate dropdown with courses (showing full course names)
            function populateDropdown(coursesToShow) {
                dropdown.innerHTML = '';
                if (coursesToShow.length === 0) {
                    dropdown.innerHTML = '<li class="px-3 py-2 text-gray-500 cursor-default select-none">No results found</li>';
                    return;
                }
                
                coursesToShow.forEach(course => {
                    const li = document.createElement('li');
                    li.className = 'cursor-pointer px-3 py-2 hover:bg-blue-100';
                    li.setAttribute('data-value', course);
                    li.setAttribute('role', 'option');
                    li.setAttribute('tabindex', '0');
                    li.textContent = course; // Show full course name
                    
                    li.addEventListener('click', () => selectOption(li));
                    li.addEventListener('mouseenter', () => {
                        clearFocus();
                        li.classList.add('bg-blue-200');
                        focusedIndex = coursesToShow.indexOf(course);
                    });
                    
                    dropdown.appendChild(li);
                });
            }

            // Toggle dropdown visibility
            function toggleDropdown(show) {
                if (show) {
                    dropdown.classList.remove('hidden');
                    input.setAttribute('aria-expanded', 'true');
                    populateDropdown(filteredCourses);
                } else {
                    dropdown.classList.add('hidden');
                    input.setAttribute('aria-expanded', 'false');
                    focusedIndex = -1;
                }
            }

            // Clear focus from all options
            function clearFocus() {
                dropdown.querySelectorAll('li').forEach(li => {
                    li.classList.remove('bg-blue-200');
                });
            }

            // Filter courses based on search term
            function filterCourses(searchTerm) {
                const term = searchTerm.toLowerCase();
                filteredCourses = courses.filter(course => {
                    const courseLower = course.toLowerCase();
                    return courseLower.includes(term);
                });
                populateDropdown(filteredCourses);
            }

            // Select option
            function selectOption(option) {
                if (option.classList.contains('cursor-default')) return;
                const selectedCourse = option.getAttribute('data-value');
                // Store the full course name (database supports VARCHAR)
                const courseValue = normalizeCourseName(selectedCourse);
                input.value = selectedCourse; // Display full course name
                hiddenInput.value = courseValue; // Store full course name for database
                input.setCustomValidity('');
                toggleDropdown(false);
                focusedIndex = -1;
            }

            // Search courses with debouncing
            function searchCourses(searchTerm) {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    if (searchTerm.length > 0) {
                        filterCourses(searchTerm);
                    } else {
                        filteredCourses = [...courses];
                        populateDropdown(filteredCourses);
                    }
                }, 150);
            }

            // Event listeners
            input.addEventListener('click', () => {
                if (input.value.length === 0) {
                    filteredCourses = [...courses];
                }
                toggleDropdown(true);
            });

            input.addEventListener('input', (e) => {
                const value = e.target.value;
                if (value.length > 0) {
                    toggleDropdown(true);
                    searchCourses(value);
                } else {
                    hiddenInput.value = '';
                    filteredCourses = [...courses];
                    if (!dropdown.classList.contains('hidden')) {
                        populateDropdown(filteredCourses);
                    }
                }

                const typed = value.trim();
                if (typed) {
                    const exact = courses.find(c => c.toLowerCase() === typed.toLowerCase());
                    if (exact) {
                        hiddenInput.value = exact;
                        input.setCustomValidity('');
                    } else {
                        hiddenInput.value = '';
                    }
                }
            });

            input.addEventListener('blur', () => {
                const typed = input.value.trim();
                if (!typed) {
                    hiddenInput.value = '';
                    return;
                }
                const byName = courses.find(c => c.toLowerCase() === typed.toLowerCase());
                if (hiddenInput.value && hiddenInput.value.toLowerCase() === typed.toLowerCase()) {
                    input.setCustomValidity('');
                    return;
                }
                if (byName) {
                    input.value = byName;
                    hiddenInput.value = byName;
                    input.setCustomValidity('');
                } else {
                    const byPartial = courses.find(c => c.toLowerCase().includes(typed.toLowerCase()));
                    if (byPartial) {
                        input.value = byPartial;
                        hiddenInput.value = byPartial;
                        input.setCustomValidity('');
                    } else {
                        hiddenInput.value = '';
                    }
                }
            });

            input.addEventListener('keydown', (e) => {
                const visibleOptions = Array.from(dropdown.querySelectorAll('li:not(.cursor-default)'));
                
                if (dropdown.classList.contains('hidden')) {
                    if (e.key === 'ArrowDown' || e.key === 'Enter') {
                        e.preventDefault();
                        toggleDropdown(true);
                    }
                    return;
                }

                switch(e.key) {
                    case 'ArrowDown':
                        e.preventDefault();
                        focusedIndex = (focusedIndex + 1) % visibleOptions.length;
                        clearFocus();
                        visibleOptions[focusedIndex].classList.add('bg-blue-200');
                        visibleOptions[focusedIndex].scrollIntoView({ block: 'nearest' });
                        break;
                    case 'ArrowUp':
                        e.preventDefault();
                        focusedIndex = (focusedIndex - 1 + visibleOptions.length) % visibleOptions.length;
                        clearFocus();
                        visibleOptions[focusedIndex].classList.add('bg-blue-200');
                        visibleOptions[focusedIndex].scrollIntoView({ block: 'nearest' });
                        break;
                    case 'Enter':
                        e.preventDefault();
                        if (focusedIndex >= 0 && visibleOptions[focusedIndex]) {
                            selectOption(visibleOptions[focusedIndex]);
                        }
                        break;
                    case 'Escape':
                        toggleDropdown(false);
                        break;
                }
            });

            // Close dropdown when clicking outside
            document.addEventListener('click', (e) => {
                if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                    toggleDropdown(false);
                }
            });
        }
        
        function showAddAccountModal() {
            // Reset form
            document.getElementById('addAccountForm').reset();
            
            // Generate initial password
            regeneratePassword();
            
            // Show auto password section by default
            document.getElementById('autoPasswordSection').classList.remove('hidden');
            document.getElementById('manualPasswordSection').classList.add('hidden');
            
            // Reset course search
            const courseSearch = document.getElementById('addCourseSearch');
            const courseHidden = document.getElementById('addCourse');
            if (courseSearch) courseSearch.value = '';
            if (courseHidden) courseHidden.value = '';
            
            // Show modal
            document.getElementById('addAccountModal').classList.remove('hidden');
            
            // Initialize course search after modal is shown
            setTimeout(initAddCourseSearch, 100);
        }
        
        function closeAddAccountModal() {
            document.getElementById('addAccountModal').classList.add('hidden');
            
            // Reset course search
            const courseSearch = document.getElementById('addCourseSearch');
            const courseHidden = document.getElementById('addCourse');
            if (courseSearch) courseSearch.value = '';
            if (courseHidden) courseHidden.value = '';
        }
        
        function togglePasswordOption() {
            const autoSelected = document.querySelector('input[name="passwordOption"]:checked').value === 'auto';
            const autoSection = document.getElementById('autoPasswordSection');
            const manualSection = document.getElementById('manualPasswordSection');
            
            if (autoSelected) {
                autoSection.classList.remove('hidden');
                manualSection.classList.add('hidden');
            } else {
                autoSection.classList.add('hidden');
                manualSection.classList.remove('hidden');
            }
        }
        
        function regeneratePassword() {
            const charset = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
            const specialChars = '!@#$%^&*';
            const numbers = '0123456789';
            const upperCase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            const lowerCase = 'abcdefghijklmnopqrstuvwxyz';
            
            let password = '';
            
            // Ensure at least one of each type
            password += upperCase[Math.floor(Math.random() * upperCase.length)];
            password += lowerCase[Math.floor(Math.random() * lowerCase.length)];
            password += numbers[Math.floor(Math.random() * numbers.length)];
            password += specialChars[Math.floor(Math.random() * specialChars.length)];
            
            // Fill the rest randomly (total 12 characters)
            for (let i = password.length; i < 12; i++) {
                password += charset[Math.floor(Math.random() * charset.length)];
            }
            
            // Shuffle the password
            password = password.split('').sort(() => Math.random() - 0.5).join('');
            
            document.getElementById('generatedPassword').value = password;
        }
        
        // Toggle password visibility
        function togglePasswordVisibility(inputId, iconId) {
            const passwordInput = document.getElementById(inputId);
            const toggleIcon = document.getElementById(iconId);
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
        
        function copyPassword() {
            const passwordInput = document.getElementById('generatedPassword');
            passwordInput.select();
            passwordInput.setSelectionRange(0, 99999); // For mobile devices
            
            navigator.clipboard.writeText(passwordInput.value).then(() => {
                // Show success message
                const copyBtn = event.target.closest('button');
                const originalText = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                copyBtn.classList.add('bg-green-50', 'text-green-600', 'border-green-300');
                
                setTimeout(() => {
                    copyBtn.innerHTML = originalText;
                    copyBtn.classList.remove('bg-green-50', 'text-green-600', 'border-green-300');
                }, 2000);
            }).catch(err => {
                console.error('Failed to copy password:', err);
                alert('Failed to copy password. Please copy manually.');
            });
        }
        
        function submitAddAccount() {
            const form = document.getElementById('addAccountForm');
            
            // Validate form
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            
            const fullNameInput = document.getElementById('addFullName');
            const fullName = fullNameInput.value;
            
            if (!enforceFullNameValidity(fullNameInput)) {
                fullNameInput.reportValidity();
                fullNameInput.focus();
                return;
            }
            
            // Validate name format: Last Name, First Name Middle Name
            if (!fullName.includes(',')) {
                alert('Full name must be in this format: Last Name, First Name Middle Name\n(comma required after last name)');
                fullNameInput.focus();
                return;
            }
            
            // Check that name contains only allowed characters (NO numbers or special characters)
            const namePattern = /^[A-Za-zñÑ\s\.,]+$/;
            if (!namePattern.test(fullName)) {
                alert('Full name may only contain letters, spaces, commas, periods, and Ñ. Numbers and special characters are not allowed.');
                fullNameInput.focus();
                return;
            }
            
            // Validate the format more strictly
            const nameParts = fullName.split(',');
            if (nameParts.length !== 2 || nameParts[0].trim() === '' || nameParts[1].trim() === '') {
                alert('Full name must be in this format: Last Name, First Name Middle Name\n(comma required after last name)');
                fullNameInput.focus();
                return;
            }
            
            // Additional check: ensure no numbers in name parts
            for (let part of nameParts) {
                if (/\d/.test(part.trim())) {
                    alert('Full name cannot contain numbers. Please use only letters.');
                    fullNameInput.focus();
                    return;
                }
            }
            
            // Enhanced email validation
            const emailInput = document.getElementById('addEmail');
            const emailValue = emailInput.value.trim();
            
            // Step 1: Basic format check
            const basicEmailPattern = /^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
            if (!basicEmailPattern.test(emailValue)) {
                alert('Invalid email address format\nExample: user@example.com');
                emailInput.focus();
                return;
            }
            
            // Step 2: Split email into parts
            const emailParts = emailValue.split('@');
            if (emailParts.length !== 2) {
                alert('Invalid email format. Email must contain @ symbol.');
                emailInput.focus();
                return;
            }
            
            const localPart = emailParts[0];
            const domainPart = emailParts[1];
            
            // Step 3: Validate local part (before @)
            if (localPart.length === 0 || localPart.length > 64) {
                alert('Invalid email: local part (before @) must be 1-64 characters');
                emailInput.focus();
                return;
            }
            
            // Local part cannot start or end with dot
            if (localPart.startsWith('.') || localPart.endsWith('.')) {
                alert('Invalid email: local part cannot start or end with a dot');
                emailInput.focus();
                return;
            }
            
            // Step 4: Validate domain part (after @)
            if (domainPart.length === 0 || domainPart.length > 255) {
                alert('Invalid email: domain part (after @) is invalid');
                emailInput.focus();
                return;
            }
            
            // Domain must contain at least one dot
            if (!domainPart.includes('.')) {
                alert('Invalid email: domain must contain a dot (e.g., example.com)');
                emailInput.focus();
                return;
            }
            
            // Step 5: Validate domain parts
            const domainParts = domainPart.split('.');
            const tld = domainParts[domainParts.length - 1];
            
            // Validate TLD
            if (!tld || tld.length < 2 || tld.length > 63) {
                alert('Invalid email: domain extension must be 2-63 characters');
                emailInput.focus();
                return;
            }
            
            if (!/^[a-zA-Z]+$/.test(tld)) {
                alert('Invalid email: domain extension must contain only letters');
                emailInput.focus();
                return;
            }
            
            // Validate each domain part
            for (let part of domainParts) {
                if (part.length === 0 || part.length > 63) {
                    alert('Invalid email: domain name parts must be 1-63 characters');
                    emailInput.focus();
                    return;
                }
                
                // Domain parts cannot start or end with hyphen
                if (part.startsWith('-') || part.endsWith('-')) {
                    alert('Invalid email: domain parts cannot start or end with hyphen');
                    emailInput.focus();
                    return;
                }
            }
            
            // Validate mobile number format
            const mobileNumber = document.getElementById('addMobile').value;
            if (!mobileNumber.startsWith('+63')) {
                alert('Mobile number must start with +63');
                document.getElementById('addMobile').focus();
                return;
            }
            
            // Check if mobile has 10 digits after +63 (allowing spaces)
            const mobileDigits = mobileNumber.replace(/\D/g, '').substring(2); // Remove +63 and count remaining
            if (mobileDigits.length !== 10) {
                alert('Mobile number must have 10 digits after +63\nExample: +63 912 345 6789');
                document.getElementById('addMobile').focus();
                return;
            }
            
            // Check if first digit after +63 is 9
            if (!mobileDigits.startsWith('9')) {
                alert('Please enter a valid mobile number\nMobile numbers must start with +63 9');
                document.getElementById('addMobile').focus();
                return;
            }
            
            // Validate course selection
            const courseValue = document.getElementById('addCourse').value;
            if (!courseValue) {
                alert('Please select a course/program from the dropdown list.');
                document.getElementById('addCourseSearch').focus();
                return;
            }
            
            // Normalize course name for database
            const normalizedCourse = normalizeCourseName(courseValue);
            
            const formData = {
                fullName: fullName,
                idNumber: document.getElementById('addIdNumber').value,
                course: normalizedCourse, // Use full course name (database supports VARCHAR)
                yearLevel: document.getElementById('addYearLevel').value,
                email: document.getElementById('addEmail').value,
                mobile: mobileNumber,
                passwordOption: document.querySelector('input[name="passwordOption"]:checked').value,
                password: document.querySelector('input[name="passwordOption"]:checked').value === 'auto' 
                    ? document.getElementById('generatedPassword').value 
                    : document.getElementById('manualPassword').value
            };
            
            // Validate manual password if selected
            if (formData.passwordOption === 'manual') {
                const manualPassword = document.getElementById('manualPassword').value;
                const confirmPassword = document.getElementById('confirmPassword').value;
                
                if (!manualPassword || !confirmPassword) {
                    alert('Please enter and confirm the password.');
                    return;
                }
                
                // Check for whitespace in password
                if (/\s/.test(manualPassword)) {
                    alert('Password cannot contain whitespace (spaces, tabs, or newlines).');
                    document.getElementById('manualPassword').focus();
                    return;
                }
                
                if (manualPassword !== confirmPassword) {
                    alert('Passwords do not match. Please try again.');
                    return;
                }
            }
            
            // TODO: Send data to backend
            console.log('Submitting account data:', formData);
            
            // Create account via backend handler in this file
            fetch('User.php?action=create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(formData)
            })
            .then(response => response.json())
            .then(data => {
                if (data && data.success) {
                    closeAddAccountModal();
                    showSuccessModal(formData);
                    loadUsers();
                } else {
                    throw new Error(data && data.error ? data.error : 'Unknown error');
                }
            })
            .catch((error) => {
                console.error('Error:', error);
                alert('Failed to create account: ' + (error?.message || 'Unknown error'));
            });
        }
        
        // Show success modal
        function showSuccessModal(accountData) {
            // Populate modal with account data
            document.getElementById('successFullName').textContent = accountData.fullName;
            document.getElementById('successIdNumber').textContent = accountData.idNumber;
            document.getElementById('successCourse').textContent = accountData.course;
            document.getElementById('successYearLevel').textContent = accountData.yearLevel;
            document.getElementById('successEmail').textContent = accountData.email;
            document.getElementById('successMobile').textContent = accountData.mobile;
            
            // Show modal
            document.getElementById('successModal').classList.remove('hidden');
        }
        
        // Close success modal
        function closeSuccessModal() {
            document.getElementById('successModal').classList.add('hidden');
        }
        
        // Make functions globally available
        window.showAddAccountModal = showAddAccountModal;
        window.closeAddAccountModal = closeAddAccountModal;
        window.togglePasswordOption = togglePasswordOption;
        window.regeneratePassword = regeneratePassword;
        window.copyPassword = copyPassword;
        window.submitAddAccount = submitAddAccount;
        window.showSuccessModal = showSuccessModal;
        window.closeSuccessModal = closeSuccessModal;
        window.closeEditAccountModal = closeEditAccountModal;
        window.toggleEditPasswordOption = toggleEditPasswordOption;
        window.regenerateEditPassword = regenerateEditPassword;
        window.copyEditPassword = copyEditPassword;
        window.submitEditAccount = submitEditAccount;
        
        // Debounce function for search
        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }
        
        // Auto-refresh data every 60 seconds
        setInterval(loadUsers, 60000);
        
        // Note: Keep-alive functionality is handled by Header.php for all admin pages
    </script>
</body>
</html>
