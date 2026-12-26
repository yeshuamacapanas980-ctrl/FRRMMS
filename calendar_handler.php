<?php
session_start();
require __DIR__ . '/config/config.php';

header('Content-Type: application/json');

// Check if user is authenticated
if (!isset($_SESSION['faculty_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$database = new Database();
$db = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'save_calendar':
            saveCalendar($db);
            break;
            
        case 'get_calendar':
            getCalendar($db);
            break;
            
        case 'get_available_years':
            getAvailableYears($db);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch (Exception $e) {
    error_log("Calendar handler error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}

function saveCalendar($db) {
    // Check if user has permission (admin or secretary)
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'Secretary') {
        echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
        return;
    }
    
    $academic_year = $_POST['academic_year'] ?? '';
    $semester = $_POST['semester'] ?? '';
    $image_data = $_POST['image_data'] ?? '';
    
    if (empty($academic_year) || empty($semester) || empty($image_data)) {
        echo json_encode(['success' => false, 'message' => 'Missing required data']);
        return;
    }
    
    // Validate academic year format (e.g., 2024-2025)
    if (!preg_match('/^\d{4}-\d{4}$/', $academic_year)) {
        echo json_encode(['success' => false, 'message' => 'Invalid academic year format']);
        return;
    }
    
    // Validate semester
    $valid_semesters = ['first', 'second', 'summer'];
    if (!in_array($semester, $valid_semesters)) {
        echo json_encode(['success' => false, 'message' => 'Invalid semester']);
        return;
    }
    
    // Check if calendar entry already exists
    $check_query = "SELECT id FROM university_calendars 
                   WHERE academic_year = ? AND semester = ?";
    $check_stmt = $db->prepare($check_query);
    $check_stmt->execute([$academic_year, $semester]);
    $existing = $check_stmt->fetch();
    
    if ($existing) {
        // Update existing entry
        $query = "UPDATE university_calendars 
                 SET image_data = ?, updated_at = NOW(), updated_by = ?
                 WHERE academic_year = ? AND semester = ?";
        $stmt = $db->prepare($query);
        $success = $stmt->execute([$image_data, $_SESSION['faculty_id'], $academic_year, $semester]);
    } else {
        // Insert new entry
        $query = "INSERT INTO university_calendars (academic_year, semester, image_data, created_by, created_at)
                 VALUES (?, ?, ?, ?, NOW())";
        $stmt = $db->prepare($query);
        $success = $stmt->execute([$academic_year, $semester, $image_data, $_SESSION['faculty_id']]);
    }
    
    if ($success) {
        echo json_encode(['success' => true, 'message' => 'Calendar saved successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save calendar']);
    }
}

function getCalendar($db) {
    $academic_year = $_GET['academic_year'] ?? '';
    
    if (empty($academic_year)) {
        echo json_encode(['success' => false, 'message' => 'Academic year required']);
        return;
    }
    
    $query = "SELECT semester, image_data FROM university_calendars 
             WHERE academic_year = ? ORDER BY semester";
    $stmt = $db->prepare($query);
    $stmt->execute([$academic_year]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $calendarData = [
        'first' => '',
        'second' => '',
        'summer' => ''
    ];
    
    foreach ($results as $row) {
        $calendarData[$row['semester']] = $row['image_data'];
    }
    
    echo json_encode([
        'success' => true,
        'calendarData' => $calendarData
    ]);
}

function getAvailableYears($db) {
    $query = "SELECT DISTINCT academic_year FROM university_calendars ORDER BY academic_year DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $years = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo json_encode([
        'success' => true,
        'years' => $years
    ]);
}
?>