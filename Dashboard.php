<?php
session_start();
require __DIR__ . '/config/config.php';
require_once __DIR__ . '/facultymember/Faculty.php';

// Get session data
$antiBackScript = initializeSecureSession();
$faculty_id = $_SESSION['faculty_id'] ?? '';
$first_name = $_SESSION['first_name'] ?? '';
$middle_name = $_SESSION['middle_name'] ?? '';
$last_name = $_SESSION['last_name'] ?? '';
$department = $_SESSION['department'] ?? 'Unknown Department';
$is_admin = $_SESSION['is_admin'] ?? false;

// Redirect to login if not authenticated
if (!isset($_SESSION['faculty_id'])) {
    header("Location: index.php");
    exit();
}


// Initialize faculty object and get detailed stats
$database = new Database();
$db = $database->getConnection();
$faculty = new Faculty($db);

// Get comprehensive statistics
$stats = $faculty->getStats();




// Get recent announcements for notifications
$recent_announcements = [];
try {
    $announcement_query = "SELECT id, title, category, created_at, created_by 
                        FROM announcements 
                        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                        ORDER BY created_at DESC 
                        LIMIT 10";
    $announcement_stmt = $db->prepare($announcement_query);
    $announcement_stmt->execute();
    $recent_announcements = $announcement_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error getting recent announcements: " . $e->getMessage());
    $recent_announcements = [];
}

// Get additional faculty status breakdown
try {
    // Get active faculty count by status
    $query = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN f.is_active = 1 THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN f.is_active = 0 THEN 1 ELSE 0 END) as inactive_count,
                SUM(CASE WHEN p.is_archived = 1 THEN 1 ELSE 0 END) as archived_count
            FROM user_login f 
            INNER JOIN faculty_profiles p ON f.faculty_id = p.faculty_id";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    $status_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Merge with existing stats
    $stats = array_merge($stats, $status_stats);
    
} catch (Exception $e) {
    error_log("Error getting faculty status stats: " . $e->getMessage());
    // Set default values if there's an error
    $stats = array_merge($stats, [
        'total' => 0,
        'active_count' => 0,
        'inactive_count' => 0,
        'archived_count' => 0
    ]);
}

// Get profile picture for logged-in user - FIXED VERSION
$profile_picture_base64 = null;
$has_profile_picture = false;

try {
    $profile_query = "SELECT photo FROM faculty_profiles WHERE faculty_id = ?";
    $profile_stmt = $db->prepare($profile_query);
    $profile_stmt->execute([$faculty_id]);
    $profile_data = $profile_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($profile_data && !empty($profile_data['photo'])) {
        // The photo is already base64 encoded in the database, so we can use it directly
        $profile_picture_base64 = $profile_data['photo'];
        $has_profile_picture = true;
    }
} catch (Exception $e) {
    error_log("Error getting profile picture: " . $e->getMessage());
}

// Create a display name safely
function formatName($firstName, $middleName, $lastName) {
    $name_parts = [];
    if (!empty($lastName)) $name_parts[] = $lastName;
    if (!empty($firstName)) $name_parts[] = $firstName;
    if (!empty($middleName)) $name_parts[] = $middleName;
    
    return empty($name_parts) ? 'Faculty Member' : implode(', ', $name_parts);
}

$display_name = formatName($first_name, $middle_name, $last_name);

// Generate avatar initials safely
$avatar_initials = 'FM';
if (!empty($first_name) && !empty($last_name)) {
    $avatar_initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
} elseif (!empty($first_name)) {
    $avatar_initials = strtoupper(substr($first_name, 0, 2));
} elseif (!empty($last_name)) {
    $avatar_initials = strtoupper(substr($last_name, 0, 2));
}

// Get faculty schedule data
$scheduleData = [];
if (function_exists('getFacultySchedule') && !empty($faculty_id)) {
    $scheduleData = getFacultySchedule($faculty_id);
}

// Faculty Document Manager Class
class FacultyDocumentManager {
    private $conn;
    private $faculty_id;

    public function __construct($faculty_id) {
        $database = new Database();
        $this->conn = $database->getConnection();
        $this->faculty_id = $faculty_id;
    }

    // Get required documents for current faculty
    public function getMyRequiredDocuments($academic_year = null, $semester = null, $term_type = null) {
        if (!$academic_year) {
            $academic_year = date('Y') . '-' . (date('Y') + 1);
        }
        
        $query = "SELECT 
                    dd.document_type,
                    dd.deadline_date,
                    dd.close_date,
                    dd.open_date,
                    dd.status as deadline_status,
                    dd.academic_year,
                    dd.semester,
                    dd.term_type,
                    fd.uploaded_at,
                    fd.file_name,
                    CASE 
                        WHEN fd.uploaded_at IS NULL THEN 'Not Submitted'
                        WHEN fd.uploaded_at <= dd.deadline_date THEN 'Submitted On Time'
                        ELSE 'Submitted Late'
                    END as status_text,
                    CASE 
                        WHEN fd.uploaded_at IS NULL AND NOW() > dd.deadline_date THEN 'Overdue'
                        ELSE 'Within Deadline'
                    END as overdue_status
                  FROM document_deadlines dd
                  LEFT JOIN faculty_documents fd ON fd.faculty_id = :faculty_id 
                    AND fd.document_type = dd.document_type 
                    AND fd.academic_year = dd.academic_year 
                    AND fd.semester = dd.semester
                    AND fd.term_type = dd.term_type
                  WHERE dd.status = 'active'
                    AND dd.is_required = 1
                    AND (dd.academic_year = :academic_year OR :academic_year IS NULL OR :academic_year = '')
                    AND (dd.semester = :semester OR :semester IS NULL OR :semester = '')
                    AND (dd.term_type = :term_type OR :term_type IS NULL OR :term_type = '')
                  ORDER BY dd.deadline_date ASC";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":faculty_id", $this->faculty_id);
        $stmt->bindParam(":academic_year", $academic_year);
        $stmt->bindParam(":semester", $semester);
        $stmt->bindParam(":term_type", $term_type);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Check if document can be uploaded (within open/close dates)
    public function canUploadDocument($document_type, $academic_year, $semester, $term_type) {
        $query = "SELECT COUNT(*) FROM document_deadlines 
                  WHERE document_type = :document_type 
                  AND academic_year = :academic_year 
                  AND semester = :semester 
                  AND term_type = :term_type
                  AND status = 'active' 
                  AND open_date <= NOW() 
                  AND close_date >= NOW()";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":document_type", $document_type);
        $stmt->bindParam(":academic_year", $academic_year);
        $stmt->bindParam(":semester", $semester);
        $stmt->bindParam(":term_type", $term_type);
        $stmt->execute();

        return $stmt->fetchColumn() > 0;
    }

    // Get submission statistics for faculty
    public function getMySubmissionStats($academic_year = null, $semester = null, $term_type = null) {
        $documents = $this->getMyRequiredDocuments($academic_year, $semester, $term_type);
        
        $stats = [
            'total' => count($documents),
            'submitted' => 0,
            'not_submitted' => 0,
            'on_time' => 0,
            'late' => 0,
            'overdue' => 0
        ];

        foreach ($documents as $doc) {
            if ($doc['uploaded_at']) {
                $stats['submitted']++;
                if ($doc['status_text'] === 'Submitted On Time') {
                    $stats['on_time']++;
                } else {
                    $stats['late']++;
                }
            } else {
                $stats['not_submitted']++;
                if ($doc['overdue_status'] === 'Overdue') {
                    $stats['overdue']++;
                }
            }
        }

        return $stats;
    }
}

// Use the canAccessModule function from config.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CvSU Faculty Dashboard</title>
    <link rel="stylesheet" href="dashboardstyle.css">
    <link rel="stylesheet" href="notificationstyle.css">
    <link rel="stylesheet" href="darkmode.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Notification Modal Styles -->
    <style>
    .notification-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 2000;
        backdrop-filter: blur(5px);
    }

    .notification-modal.show {
        display: flex;
        align-items: center;
        justify-content: center;
        animation: fadeIn 0.3s ease;
    }

    .notification-modal-content {
        background: white;
        border-radius: 16px;
        width: 90%;
        max-width: 500px;
        max-height: 80vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        position: relative;
        -webkit-overflow-scrolling: touch;
    }

    .notification-modal-header {
        padding: 20px 24px;
        border-bottom: 1px solid #e9ecef;
        background: #f8f9fa;
        border-radius: 16px 16px 0 0;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .notification-modal-header h3 {
        margin: 0;
        font-size: 1.3rem;
        color: #2d3748;
        font-weight: 700;
        line-height: 1.3;
    }

    .notification-modal-body {
        padding: 24px;
    }

    .notification-modal-title {
        font-size: 1.25rem;
        font-weight: 700;
        color: #2d3748;
        margin-bottom: 12px;
        line-height: 1.4;
    }

    .notification-modal-category {
        display: inline-block;
        padding: 6px 12px;
        border-radius: 12px;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        margin-bottom: 16px;
        line-height: 1.2;
    }

    .notification-modal-description {
        color: #4a5568;
        font-size: 1rem;
        line-height: 1.6;
        margin-bottom: 20px;
        white-space: pre-wrap;
        word-wrap: break-word;
    }

    .notification-modal-meta {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 16px;
        background: #f8f9fa;
        border-radius: 8px;
        margin-bottom: 20px;
    }

    .notification-modal-meta-item {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 0.9rem;
        color: #6c757d;
    }

    .notification-modal-meta-item i {
        width: 16px;
        text-align: center;
        color: #868e96;
    }

    .notification-modal-footer {
        padding: 20px 24px;
        border-top: 1px solid #e9ecef;
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        background: #f8f9fa;
        border-radius: 0 0 16px 16px;
    }

    .modal-btn {
        padding: 10px 20px;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .modal-btn-primary {
        background: #007bff;
        color: white;
    }

    .modal-btn-primary:hover {
        background: #0056b3;
        transform: translateY(-1px);
    }

    .modal-btn-secondary {
        background: #6c757d;
        color: white;
    }

    .modal-btn-secondary:hover {
        background: #545b62;
        transform: translateY(-1px);
    }

    .modal-btn:active {
        transform: translateY(0);
    }

    .notification-modal-close {
        position: absolute;
        top: 20px;
        right: 20px;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #6c757d;
        cursor: pointer;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
    }

    .notification-modal-close:hover {
        background: #e9ecef;
        color: #495057;
    }

    /* Required Documents Styles */
    .required-documents-section {
        background: white;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 2px 15px rgba(0,0,0,0.1);
        border: 1px solid #e9ecef;
    }
    
    .required-documents-section h3 {
        color: #2c3e50;
        margin-bottom: 20px;
        font-size: 1.4rem;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .required-documents-section h3 i {
        color: #007bff;
    }
    
    .doc-stats-overview {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }
    
    .doc-stat-card {
        background: #f8f9fa;
        border-radius: 10px;
        padding: 20px;
        text-align: center;
        border-left: 4px solid #6c757d;
    }
    
    .doc-stat-card.submitted {
        border-left-color: #28a745;
        background: #f8fff9;
    }
    
    .doc-stat-card.pending {
        border-left-color: #ffc107;
        background: #fffbf0;
    }
    
    .doc-stat-card.overdue {
        border-left-color: #dc3545;
        background: #fff5f5;
    }
    
    .doc-stat-number {
        font-size: 2rem;
        font-weight: bold;
        margin-bottom: 5px;
    }
    
    .doc-stat-card .doc-stat-number { color: #6c757d; }
    .doc-stat-card.submitted .doc-stat-number { color: #28a745; }
    .doc-stat-card.pending .doc-stat-number { color: #ffc107; }
    .doc-stat-card.overdue .doc-stat-number { color: #dc3545; }
    
    .doc-stat-label {
        color: #6c757d;
        font-size: 0.9rem;
        font-weight: 500;
    }
    
    .required-docs-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 20px;
        margin-bottom: 20px;
    }
    
    .doc-card {
        background: white;
        border-radius: 10px;
        padding: 20px;
        border: 2px solid #e9ecef;
        transition: all 0.3s ease;
    }
    
    .doc-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 20px rgba(0,0,0,0.1);
    }
    
    .doc-status-submitted {
        border-left: 4px solid #28a745;
        background: #f8fff9;
    }
    
    .doc-status-late {
        border-left: 4px solid #ffc107;
        background: #fffbf0;
    }
    
    .doc-status-pending {
        border-left: 4px solid #17a2b8;
        background: #f0f9ff;
    }
    
    .doc-status-overdue {
        border-left: 4px solid #dc3545;
        background: #fff5f5;
    }
    
    .doc-card-header {
        display: flex;
        align-items: flex-start;
        gap: 15px;
        margin-bottom: 15px;
    }
    
    .doc-icon {
        width: 50px;
        height: 50px;
        border-radius: 10px;
        background: #007bff;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1.2rem;
    }
    
    .doc-status-submitted .doc-icon { background: #28a745; }
    .doc-status-late .doc-icon { background: #ffc107; }
    .doc-status-pending .doc-icon { background: #17a2b8; }
    .doc-status-overdue .doc-icon { background: #dc3545; }
    
    .doc-info {
        flex: 1;
    }
    
    .doc-title {
        margin: 0 0 5px 0;
        color: #2c3e50;
        font-size: 1.1rem;
        font-weight: 600;
    }
    
    .doc-period {
        margin: 0;
        color: #6c757d;
        font-size: 0.85rem;
    }
    
    .doc-status {
        flex-shrink: 0;
    }
    
    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    
    .doc-status-submitted .status-badge {
        background: #d4edda;
        color: #155724;
    }
    
    .doc-status-late .status-badge {
        background: #fff3cd;
        color: #856404;
    }
    
    .doc-status-pending .status-badge {
        background: #d1ecf1;
        color: #0c5460;
    }
    
    .doc-status-overdue .status-badge {
        background: #f8d7da;
        color: #721c24;
    }
    
    .doc-details {
        margin-bottom: 15px;
        padding: 12px;
        background: #f8f9fa;
        border-radius: 6px;
    }
    
    .doc-details > div {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
        font-size: 0.9rem;
    }
    
    .doc-details > div:last-child {
        margin-bottom: 0;
    }
    
    .doc-details i {
        width: 16px;
        color: #6c757d;
    }
    
    .doc-time-remaining {
        color: #dc3545;
        font-weight: 500;
    }
    
    .doc-actions {
        display: flex;
        gap: 10px;
    }
    
    .doc-btn {
        padding: 8px 16px;
        border: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 500;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        transition: all 0.2s ease;
    }
    
    .btn-view {
        background: #17a2b8;
        color: white;
    }
    
    .btn-view:hover {
        background: #138496;
        transform: translateY(-1px);
    }
    
    .btn-upload {
        background: #28a745;
        color: white;
    }
    
    .btn-upload:hover {
        background: #218838;
        transform: translateY(-1px);
    }
    
    .btn-reupload {
        background: #ffc107;
        color: #212529;
    }
    
    .btn-reupload:hover {
        background: #e0a800;
        transform: translateY(-1px);
    }
    
    .btn-disabled {
        background: #6c757d;
        color: white;
        cursor: not-allowed;
    }
    
    .empty-docs-state {
        text-align: center;
        padding: 40px 20px;
        color: #6c757d;
    }
    
    .empty-docs-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #adb5bd;
    }
    
    .empty-docs-state h4 {
        margin-bottom: 10px;
        color: #495057;
    }
    
    .docs-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 15px;
        border-top: 1px solid #e9ecef;
        color: #6c757d;
        font-size: 0.9rem;
    }
    
    /* Dark Mode Support for Required Documents */
    [data-theme="dark"] .required-documents-section {
        background: #2d3748;
        border-color: #4a5568;
    }
    
    [data-theme="dark"] .required-documents-section h3 {
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .doc-stat-card {
        background: #4a5568;
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .doc-stat-card.submitted {
        background: #2d4a2d;
    }
    
    [data-theme="dark"] .doc-stat-card.pending {
        background: #4a3c00;
    }
    
    [data-theme="dark"] .doc-stat-card.overdue {
        background: #4a2d2d;
    }
    
    [data-theme="dark"] .doc-card {
        background: #2d3748;
        border-color: #4a5568;
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .doc-title {
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .doc-period {
        color: #a0aec0;
    }
    
    [data-theme="dark"] .doc-details {
        background: #4a5568;
    }
    
    [data-theme="dark"] .doc-details i {
        color: #a0aec0;
    }
    
    [data-theme="dark"] .docs-footer {
        border-top-color: #4a5568;
        color: #a0aec0;
    }

    /* Meeting Details in Modal */
    .notification-modal-meeting {
        background: #e8f5e8;
        border: 1px solid #28a745;
        border-radius: 8px;
        padding: 16px;
        margin-bottom: 20px;
    }

    .notification-modal-meeting h4 {
        margin: 0 0 12px 0;
        color: #155724;
        font-size: 1rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .notification-modal-meeting h4 i {
        color: #28a745;
    }

    .notification-modal-meeting-details {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    /* Urgent Notification Modal Styling */
    .notification-modal.urgent .notification-modal-header {
        background: #fff5f5;
        border-bottom: 2px solid #dc3545;
    }

    .notification-modal.urgent .notification-modal-title {
        color: #dc3545;
    }

    /* Animation */
    @keyframes fadeIn {
        from {
            opacity: 0;
        }
        to {
            opacity: 1;
        }
    }

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(30px) scale(0.95);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .notification-modal-content {
        animation: slideUp 0.3s ease;
    }

    /* Mobile Optimizations for Modal */
    @media (max-width: 767px) {
        .notification-modal {
            padding: 20px;
        }
        
        .notification-modal-content {
            width: 95%;
            max-height: 85vh;
            border-radius: 12px;
        }
        
        .notification-modal-header {
            padding: 16px 20px;
        }
        
        .notification-modal-header h3 {
            font-size: 1.2rem;
        }
        
        .notification-modal-body {
            padding: 20px;
        }
        
        .notification-modal-title {
            font-size: 1.1rem;
        }
        
        .notification-modal-description {
            font-size: 0.95rem;
        }
        
        .notification-modal-footer {
            padding: 16px 20px;
            flex-direction: column;
        }
        
        .modal-btn {
            width: 100%;
            justify-content: center;
        }
        
        .notification-modal-close {
            top: 12px;
            right: 12px;
            width: 28px;
            height: 28px;
            font-size: 1.3rem;
        }

        .required-docs-grid {
            grid-template-columns: 1fr;
        }
        
        .doc-stats-overview {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .doc-card-header {
            flex-direction: column;
            text-align: center;
        }
        
        .doc-status {
            margin-top: 10px;
        }
        
        .docs-footer {
            flex-direction: column;
            gap: 10px;
            text-align: center;
        }
    }

    /* Dark Mode Support for Modal */
    [data-theme="dark"] .notification-modal-content {
        background: #2d3748;
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .notification-modal-header {
        background: #4a5568;
        border-bottom-color: #4a5568;
    }
    
    [data-theme="dark"] .notification-modal-header h3 {
        color: #f7fafc;
    }
    
    [data-theme="dark"] .notification-modal-title {
        color: #f7fafc;
    }
    
    [data-theme="dark"] .notification-modal-description {
        color: #cbd5e0;
    }
    
    [data-theme="dark"] .notification-modal-meta {
        background: #4a5568;
    }
    
    [data-theme="dark"] .notification-modal-meta-item {
        color: #a0aec0;
    }
    
    [data-theme="dark"] .notification-modal-footer {
        background: #4a5568;
        border-top-color: #4a5568;
    }
    
    [data-theme="dark"] .notification-modal-close {
        color: #a0aec0;
    }
    
    [data-theme="dark"] .notification-modal-close:hover {
        background: #4a5568;
        color: #e2e8f0;
    }
    
    [data-theme="dark"] .notification-modal.urgent .notification-modal-header {
        background: #742a2a;
        border-bottom-color: #dc3545;
    }

    [data-theme="dark"] .notification-modal-meeting {
        background: #2d4a2d;
        border: 1px solid #38a169;
    }

    [data-theme="dark"] .notification-modal-meeting h4 {
        color: #9ae6b4;
    }

    [data-theme="dark"] .notification-modal-meeting h4 i {
        color: #38a169;
    }

    /* Quick Actions Dark Mode Styles */
    [data-theme="dark"] .quick-actions-section {
        background: #2d3748;
        border: 1px solid #4a5568;
    }

    [data-theme="dark"] .quick-actions-section h3 {
        color: #e2e8f0;
    }

    [data-theme="dark"] .action-btn {
        background: #4a5568;
        border: 1px solid #718096;
        color: #e2e8f0;
    }

    [data-theme="dark"] .action-btn:hover {
        background: #5a67d8;
        border-color: #5a67d8;
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(90, 103, 216, 0.3);
    }

    [data-theme="dark"] .action-btn i {
        color: #a0aec0;
    }

    [data-theme="dark"] .action-btn:hover i {
        color: white;
    }

    /* Notifications Dropdown Dark Mode */
    [data-theme="dark"] .notifications-dropdown {
        background: #2d3748;
        border: 1px solid #4a5568;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
    }

    [data-theme="dark"] .notifications-header {
        background: #4a5568;
        border-bottom: 1px solid #4a5568;
    }

    [data-theme="dark"] .notifications-header h3 {
        color: #f7fafc;
    }

    [data-theme="dark"] .notification-item {
        border-bottom: 1px solid #4a5568;
    }

    [data-theme="dark"] .notification-item:hover {
        background: #4a5568;
    }

    [data-theme="dark"] .notification-title {
        color: #e2e8f0;
    }

    [data-theme="dark"] .notification-category {
        color: #a0aec0;
    }

    [data-theme="dark"] .notification-time {
        color: #718096;
    }

    [data-theme="dark"] .notifications-footer {
        background: #4a5568;
        border-top: 1px solid #4a5568;
    }

    [data-theme="dark"] .view-all-btn {
        color: #63b3ed;
    }

    [data-theme="dark"] .view-all-btn:hover {
        color: #90cdf4;
        background: #4a5568;
    }

    /* Notification Bell Dark Mode */
    [data-theme="dark"] .notification-bell {
        color: #e2e8f0;
    }

    [data-theme="dark"] .notification-bell:hover {
        background: #4a5568;
    }

    [data-theme="dark"] .notification-count {
        background: #e53e3e;
        color: white;
    }

    .role-badge {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.7rem;
        font-weight: 600;
        text-align: center;
        margin-top: 5px;
        display: inline-block;
    }

    /* Ensure hidden menu items are properly hidden */
    .nav-links li[style*="display: none"] {
        display: none !important;
    }

    /* Profile picture styles */
    .profile-pic-small {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e9ecef;
    }

    [data-theme="dark"] .profile-pic-small {
        border: 2px solid #4a5568;
    }

    .avatar-small {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 14px;
        border: 2px solid #e9ecef;
    }

    [data-theme="dark"] .avatar-small {
        border: 2px solid #4a5568;
    }

    /* User info styles */
    .compact-profile {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 8px 12px;
        border-radius: 8px;
        transition: background-color 0.2s ease;
    }

    .compact-profile:hover {
        background-color: #f8f9fa;
    }

    [data-theme="dark"] .compact-profile:hover {
        background-color: #4a5568;
    }

    .user-text {
        display: flex;
        flex-direction: column;
    }

    .user-text .name {
        font-weight: 600;
        color: #2d3748;
        font-size: 0.9rem;
    }

    [data-theme="dark"] .user-text .name {
        color: #e2e8f0;
    }

    .user-text .meta {
        font-size: 0.8rem;
        color: #6c757d;
    }

    [data-theme="dark"] .user-text .meta {
        color: #a0aec0;
    }

    .user-info-with-notifications {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    /* University Calendar Modal Styles */
    .university-calendar-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 2000;
        backdrop-filter: blur(5px);
    }

    .university-calendar-modal.show {
        display: flex;
        align-items: center;
        justify-content: center;
        animation: fadeIn 0.3s ease;
    }

    .university-calendar-modal-content {
        background: white;
        border-radius: 16px;
        width: 90%;
        max-width: 900px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        position: relative;
    }

    .university-calendar-modal-header {
        padding: 20px 24px;
        border-bottom: 1px solid #e9ecef;
        background: #f8f9fa;
        border-radius: 16px 16px 0 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .university-calendar-modal-header h3 {
        margin: 0;
        font-size: 1.3rem;
        color: #2d3748;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .university-calendar-modal-header h3 i {
        color: #007bff;
    }

    .university-calendar-modal-close {
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #6c757d;
        cursor: pointer;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
    }

    .university-calendar-modal-close:hover {
        background: #e9ecef;
        color: #495057;
    }

    .university-calendar-modal-body {
        padding: 24px;
    }

    .calendar-upload-section {
        margin-bottom: 20px;
        padding: 15px;
        background: #f8f9fa;
        border-radius: 8px;
        border: 1px solid #e9ecef;
    }

    .upload-calendar-btn {
        background: #007bff;
        color: white;
        border: none;
        padding: 10px 16px;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s ease;
    }

    .upload-calendar-btn:hover {
        background: #0056b3;
        transform: translateY(-1px);
    }

    .academic-year-selector {
        margin-top: 15px;
        padding: 15px;
        background: white;
        border-radius: 6px;
        border: 1px solid #dee2e6;
    }

    .academic-year-selector label {
        font-weight: 600;
        margin-right: 8px;
        color: #495057;
    }

    .academic-year-selector select {
        padding: 6px 12px;
        border: 1px solid #ced4da;
        border-radius: 4px;
        margin-right: 15px;
    }

    .confirm-upload-btn {
        background: #28a745;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
    }

    .confirm-upload-btn:hover {
        background: #218838;
    }

    .calendar-view-options {
        display: flex;
        gap: 8px;
        margin-bottom: 20px;
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 15px;
    }

    .calendar-view-btn {
        padding: 8px 16px;
        border: none;
        border-radius: 8px;
        background: #f8f9fa;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.2s ease;
        font-weight: 500;
    }

    .calendar-view-btn.active,
    .calendar-view-btn:hover {
        background: #007bff;
        color: white;
    }

    .calendar-view {
        display: none;
    }

    .calendar-view.active {
        display: block;
    }

    .calendar-view h4 {
        margin: 0 0 20px 0;
        color: #2d3748;
        font-size: 1.1rem;
        font-weight: 600;
    }

    .semester-navigation {
        display: flex;
        gap: 8px;
        margin-bottom: 20px;
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 15px;
    }

    .semester-nav-btn {
        padding: 8px 16px;
        border: none;
        border-radius: 6px;
        background: #f8f9fa;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.2s ease;
        font-weight: 500;
    }

    .semester-nav-btn.active,
    .semester-nav-btn:hover {
        background: #007bff;
        color: white;
    }

    .calendar-images {
        min-height: 400px;
    }

    .semester-image {
        display: none;
        text-align: center;
    }

    .semester-image.active {
        display: block;
    }

    .semester-image img {
        max-width: 100%;
        max-height: 600px;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }

    .no-image-message {
        text-align: center;
        color: #6c757d;
        font-style: italic;
        padding: 60px 20px;
        background: #f8f9fa;
        border-radius: 8px;
        border: 2px dashed #dee2e6;
    }

    .academic-year-selector {
        display: none;
    }

    /* Dark Mode Support for University Calendar */
    [data-theme="dark"] .university-calendar-modal-content {
        background: #2d3748;
        color: #e2e8f0;
    }

    [data-theme="dark"] .university-calendar-modal-header {
        background: #4a5568;
        border-bottom-color: #4a5568;
    }

    [data-theme="dark"] .university-calendar-modal-header h3 {
        color: #f7fafc;
    }

    [data-theme="dark"] .calendar-upload-section {
        background: #4a5568;
        border-color: #4a5568;
    }

    [data-theme="dark"] .academic-year-selector {
        background: #2d3748;
        border-color: #4a5568;
    }

    [data-theme="dark"] .academic-year-selector label {
        color: #e2e8f0;
    }

    [data-theme="dark"] .academic-year-selector select {
        background: #4a5568;
        border-color: #718096;
        color: #e2e8f0;
    }

    [data-theme="dark"] .calendar-view-options {
        border-bottom-color: #4a5568;
    }

    [data-theme="dark"] .calendar-view-btn {
        background: #4a5568;
        color: #a0aec0;
    }

    [data-theme="dark"] .calendar-view-btn.active,
    [data-theme="dark"] .calendar-view-btn:hover {
        background: #007bff;
        color: white;
    }

    [data-theme="dark"] .calendar-view h4 {
        color: #e2e8f0;
    }

    [data-theme="dark"] .semester-navigation {
        border-bottom-color: #4a5568;
    }

    [data-theme="dark"] .semester-nav-btn {
        background: #4a5568;
        color: #a0aec0;
    }

    [data-theme="dark"] .semester-nav-btn.active,
    [data-theme="dark"] .semester-nav-btn:hover {
        background: #007bff;
        color: white;
    }

    [data-theme="dark"] .semester-image img {
        border-color: #4a5568;
    }

    [data-theme="dark"] .no-image-message {
        background: #4a5568;
        border-color: #718096;
        color: #a0aec0;
    }

    /* Mobile Responsive for University Calendar */
    @media (max-width: 767px) {
        .university-calendar-modal-content {
            width: 95%;
            max-height: 85vh;
            border-radius: 12px;
        }
        
        .university-calendar-modal-header {
            padding: 16px 20px;
        }
        
        .university-calendar-modal-body {
            padding: 20px;
        }
        
        .calendar-view-options {
            flex-direction: column;
        }
        
        .semester-navigation {
            flex-direction: column;
        }
        
        .academic-year-selector {
            flex-direction: column;
            gap: 10px;
        }
        
        .academic-year-selector select {
            margin-right: 0;
            margin-bottom: 10px;
            width: 100%;
        }
    }
    </style>
</head>
<body>
<div class="dashboard-container">
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="logo">
            <h2>CvSU Dashboard</h2>
            <p>Cavite State University</p>
            <div class="role-badge">
                Role: <?php echo getUserRole(); ?>
            </div>
        </div>
        <ul class="nav-links">
            <li class="nav-section-header">Management Section</li>
        
            <li><a href="#" class="nav-link active" data-page="dashboard"><i class="fas fa-home"></i> Dashboard</a></li>
            <li><a href="#" class="nav-link" data-page="edit-profile"><i class="fas fa-user-edit"></i> Edit Profile</a></li> 
            
            <?php if (canAccessModule('faculty-members')): ?>
            <li><a href="#" class="nav-link" data-page="faculty-members"><i class="fas fa-users"></i> Faculty Members</a></li>
            <?php endif; ?>
            
            <?php if (canAccessModule('announcements')): ?>
            <li><a href="#" class="nav-link" data-page="announcements"><i class="fas fa-bullhorn"></i> Announcements</a></li>
            <?php endif; ?>
            
            <li class="nav-section-header">Schedule Section</li>
            
            <?php if (canAccessModule('schedule')): ?>
            <li><a href="#" class="nav-link" data-page="schedule"><i class="fas fa-calendar-alt"></i> Schedule Management</a></li>
            <?php endif; ?>
            
            <li><a href="#" class="nav-link" data-page="your-schedule"><i class="fas fa-calendar-check"></i> My Schedule</a></li>
            
            
            <li class="nav-section-header">Document Management</li>
            
            <?php if (canAccessModule('admin-documents')): ?>
            <li><a href="#" class="nav-link" data-page="admin-documents"><i class="fas fa-cog"></i> Admin Documents</a></li>
            <?php endif; ?>
            
            <li><a href="#" class="nav-link" data-page="document-status"><i class="fas fa-file-alt"></i> Document Status</a></li>
            <li><a href="#" class="nav-link" data-page="upload-document"><i class="fas fa-upload"></i> Upload Documents</a></li>
            <li><a href="#" class="nav-link" data-page="view-documents"><i class="fas fa-eye"></i> View My Documents</a></li>
            
            <li class="nav-section-header">Other Sections</li>  
            <li><a href="#" class="nav-link" data-page="archived"><i class="fas fa-archive"></i> University Archives</a></li>
            <li><a href="#" class="nav-link" data-page="audit-trails"><i class="fas fa-history"></i> Audit Trails</a></li>
            <?php if (canAccessModule('faculty-reports')): ?>
            <li><a href="#" class="nav-link" data-page="faculty-reports"><i class="fas fa-chart-bar"></i> Faculty Reports</a></li>
            <?php endif; ?>
            
            <li><a href="logout.php" class="nav-link" data-page="logout"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1 id="page-title">Faculty Management Dashboard</h1>
            <div class="user-info-with-notifications">
                <!-- University Calendar Button -->
                <div>
                    <button id="viewUniversityCalendarBtn" class="university-calendar-btn">
                        View University <i class="fa fa-calendar" aria-hidden="true"></i>
                    </button>
                </div>
                
                <!-- Dark Mode Toggle -->
                <div class="theme-toggle-container">
                    <span class="theme-label">Dark Mode</span>
                    <button class="dark-mode-toggle" id="darkModeToggle" aria-label="Toggle dark mode">
                        <i class="fas fa-sun sun"></i>
                        <i class="fas fa-moon moon"></i>
                    </button>
                </div>

                <!-- Notifications Bell -->
                <div class="notifications-container">
                    <div class="notification-bell" id="notificationBell">
                        <i class="fas fa-bell"></i>
                        <span class="notification-count" id="notificationCount">0</span>
                    </div>
                    <div class="notifications-dropdown" id="notificationsDropdown">
                        <div class="notifications-header">
                            <h3>Recent Announcements</h3>
                        </div>
                        <div id="notificationsList">
                            <!-- Notifications will be loaded here -->
                        </div>
                        <div class="notifications-footer">
                        
                        </div>
                    </div>
                </div>

                <div class="user-info">
                    <div class="compact-profile">
                        <?php if ($has_profile_picture): ?>
                            <img src="data:image/jpeg;base64,<?php echo $profile_picture_base64; ?>" alt="Profile" class="profile-pic-small">
                        <?php else: ?>
                            <div class="avatar-small"><?php echo htmlspecialchars($avatar_initials); ?></div>
                        <?php endif; ?>
                        <div class="user-text">
                            <div class="name"><?php echo htmlspecialchars($display_name); ?></div>
                            <div class="meta"><?php echo htmlspecialchars($department); ?> • ID: <?php echo htmlspecialchars($faculty_id); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dynamic Content Area - CORRECTED STRUCTURE -->
        <div id="content-area">
            <!-- University Archives Content Area -->
            <div id="archived-content" class="content-area">
                <div class="archived-container-full">
                    <div class="archive-header">
                        <h2><i class="fas fa-archive"></i> University Archives</h2>
                        <p>Comprehensive archive management system</p>
                    </div>
                    <div class="content-iframe">
                        <iframe src="Archived/archive_dashboard.php" class="content-frame" id="archiveFrame"></iframe>
                    </div>
                </div>
            </div>

            <!-- Audit Trails Content Area -->
            <div id="audit-trails-content" class="content-area">
                <div class="audit-trails-container-full">
                    <div class="archive-header">
                        <h2><i class="fas fa-history"></i> Audit Trails</h2>
                        <p>History of system activities and changes</p>
                    </div>
                    <div class="content-iframe">
                        <iframe src="audittrails/audit_trails.php" class="content-frame" id="auditTrailsFrame"></iframe>
                    </div>
                </div>
            </div>
            
            <!-- Edit Profile Content Area -->
            <div id="edit-profile-content" class="content-area">
                <div class="edit-profile-container-full">
                    <div class="profile-header">
                        <h2><i class="fas fa-user-edit"></i> Edit Profile</h2>
                        <p>Manage your personal information and security settings</p>
                    </div>
                    <div class="content-iframe">
                        <iframe src="edit_profile/editinfo.php" class="content-frame" id="editProfileFrame"></iframe>
                    </div>
                </div>
            </div>

            <!-- Document Management Content Areas -->
            <div id="document-status-content" class="content-area"></div>
            <div id="view-documents-content" class="content-area"></div>
            <div id="admin-documents-content" class="content-area"></div>
            <div id="upload-document-content" class="content-area"></div>
            <div id="faculty-reports-content" class="content-area"></div>
            
            <!-- Schedule Content Areas -->
            <div id="schedule-content" class="content-area"></div>
            
            <div id="your-schedule-content" class="content-area">
                <div class="schedule-container-full">
                    <div class="schedule-header">
                        <h2><i class="fas fa-calendar-check"></i> My Weekly Schedule</h2>
                        <div class="schedule-controls">
                            <button class="btn btn-primary" id="refreshSchedule">
                                <i class="fas fa-sync-alt"></i> Refresh Schedule
                            </button>
                            <button class="btn btn-secondary" id="printSchedule">
                                <i class="fas fa-print"></i> Print
                            </button>
                        </div>
                    </div>
                    
                    <div id="schedule-loading" class="loading">
                        <i class="fas fa-spinner fa-spin"></i> Loading your schedule...
                    </div>
                    
                    <div id="schedule-display" style="display: none;"></div>
                    <div id="schedule-empty" class="empty-state" style="display: none;">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No Schedule Found</h3>
                        <p>Your schedule will appear here once classes are assigned to you.</p>
                        <p class="text-muted">Please contact the administration if you believe this is an error.</p>
                    </div>
                </div>
            </div>

            <!-- Dashboard Content Area -->
            <div id="dashboard-content" class="content-area active">
                <div class="dashboard-welcome">
                    <h2>Welcome, <?php echo htmlspecialchars($first_name); ?>!</h2>
                    <p>Here's an overview of your faculty management system.</p>      
                </div>
                
                <?php if ($_SESSION['role'] === 'faculty'): ?>
                    <!-- Required Documents Section for Faculty Members -->
                    <div class="required-documents-section">
                        <h3><i class="fas fa-file-alt"></i> My Required Documents</h3>
                        
                        <?php
                        // Get required documents for current faculty
                        $docManager = new FacultyDocumentManager($faculty_id);
                        $current_academic_year = date('Y') . '-' . (date('Y') + 1);
                        $current_semester = '';
                        $current_term_type = '';
                        
                        $required_docs = $docManager->getMyRequiredDocuments($current_academic_year, $current_semester, $current_term_type);
                        $submission_stats = $docManager->getMySubmissionStats($current_academic_year, $current_semester, $current_term_type);
                        
                        // Document type labels
                        $documentLabels = [
                            'SYLLABUS' => 'Syllabus',
                            'ACCEPTANCE_FORM' => 'Acceptance Form',
                            'ATTENDANCE_FORM' => 'Attendance Form',
                            'DISTRIBUTION_FORM' => 'Distribution Form',
                            'GRADESHEET' => 'Gradesheet'
                        ];
                        ?>
                        
                        <!-- Submission Statistics -->
                        <div class="doc-stats-overview">
                            <div class="doc-stat-card">
                                <div class="doc-stat-number"><?php echo $submission_stats['total']; ?></div>
                                <div class="doc-stat-label">Total Required</div>
                            </div>
                            <div class="doc-stat-card submitted">
                                <div class="doc-stat-number"><?php echo $submission_stats['submitted']; ?></div>
                                <div class="doc-stat-label">Submitted</div>
                            </div>
                            <div class="doc-stat-card pending">
                                <div class="doc-stat-number"><?php echo $submission_stats['not_submitted']; ?></div>
                                <div class="doc-stat-label">Pending</div>
                            </div>
                            <div class="doc-stat-card overdue">
                                <div class="doc-stat-number"><?php echo $submission_stats['overdue']; ?></div>
                                <div class="doc-stat-label">Overdue</div>
                            </div>
                        </div>

                        <?php if (empty($required_docs)): ?>
                            <div class="empty-docs-state">
                                <i class="fas fa-file-excel"></i>
                                <h4>No Required Documents</h4>
                                <p>No document requirements found for the current academic period.</p>
                                <p class="text-muted">Please check back later or contact administration if you believe this is an error.</p>
                            </div>
                        <?php else: ?>
                            <div class="required-docs-grid">
                                <?php foreach ($required_docs as $doc): 
                                    $can_upload = $docManager->canUploadDocument($doc['document_type'], $doc['academic_year'], $doc['semester'], $doc['term_type']);
                                    $is_overdue = $doc['overdue_status'] === 'Overdue';
                                    $is_submitted = !empty($doc['uploaded_at']);
                                    $is_late = $is_submitted && $doc['status_text'] === 'Submitted Late';
                                    
                                    // Determine status
                                    if ($is_submitted) {
                                        $status_class = $is_late ? 'doc-status-late' : 'doc-status-submitted';
                                        $status_text = $is_late ? 'Submitted Late' : 'Submitted';
                                        $status_icon = $is_late ? 'exclamation-triangle' : 'check-circle';
                                    } else {
                                        $status_class = $is_overdue ? 'doc-status-overdue' : 'doc-status-pending';
                                        $status_text = $is_overdue ? 'Overdue' : 'Pending';
                                        $status_icon = $is_overdue ? 'exclamation-triangle' : 'clock';
                                    }
                                    
                                    // Calculate time remaining
                                    $time_remaining = '';
                                    if (!$is_submitted && !$is_overdue) {
                                        $now = new DateTime();
                                        $deadline = new DateTime($doc['deadline_date']);
                                        $interval = $now->diff($deadline);
                                        
                                        if ($interval->days > 0) {
                                            $time_remaining = $interval->days . ' day' . ($interval->days > 1 ? 's' : '') . ' left';
                                        } else if ($interval->h > 0) {
                                            $time_remaining = $interval->h . ' hour' . ($interval->h > 1 ? 's' : '') . ' left';
                                        } else {
                                            $time_remaining = 'Less than 1 hour left';
                                        }
                                    }
                                ?>
                                    <div class="doc-card <?php echo $status_class; ?>">
                                        <div class="doc-card-header">
                                            <div class="doc-icon">
                                                <i class="fas fa-file-alt"></i>
                                            </div>
                                            <div class="doc-info">
                                                <h4 class="doc-title"><?php echo htmlspecialchars($documentLabels[$doc['document_type']] ?? $doc['document_type']); ?></h4>
                                                <p class="doc-period">
                                                    <?php echo htmlspecialchars($doc['academic_year']); ?> • 
                                                    <?php echo htmlspecialchars($doc['semester']); ?> • 
                                                    <?php echo htmlspecialchars($doc['term_type']); ?>
                                                </p>
                                            </div>
                                            <div class="doc-status">
                                                <span class="status-badge <?php echo $status_class; ?>">
                                                    <i class="fas fa-<?php echo $status_icon; ?>"></i>
                                                    <?php echo $status_text; ?>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="doc-details">
                                            <div class="doc-deadline">
                                                <i class="far fa-clock"></i>
                                                <span>Due: <?php echo date('M j, Y g:i A', strtotime($doc['deadline_date'])); ?></span>
                                            </div>
                                            <?php if ($time_remaining): ?>
                                                <div class="doc-time-remaining">
                                                    <i class="fas fa-hourglass-half"></i>
                                                    <span><?php echo $time_remaining; ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($doc['uploaded_at']): ?>
                                                <div class="doc-submitted">
                                                    <i class="far fa-calendar-check"></i>
                                                    <span>Submitted: <?php echo date('M j, Y g:i A', strtotime($doc['uploaded_at'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="doc-actions">
                                            <?php if ($is_submitted): ?>
                                               
                                                
                                            <?php else: ?>
                                                <?php if ($can_upload): ?>
                                                    
                                                <?php else: ?>
                                                    <button class="doc-btn btn-disabled" disabled>
                                                        <i class="fas fa-ban"></i>
                                                        <?php echo $is_overdue ? 'Submission Closed' : 'Upload Not Available'; ?>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="docs-footer">
                                <p>Showing <?php echo count($required_docs); ?> required document<?php echo count($required_docs) != 1 ? 's' : ''; ?> for current academic period</p>
                                <a href="#" class="nav-link" data-page="document-status" style="color: #007bff; text-decoration: none;">
                                    <i class="fas fa-list"></i> View All Document Requirements
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                <?php else: ?>
                    <!-- Original Statistics Section for Admin/Secretary -->
                    <!-- Faculty Status Overview -->
                    <div class="status-overview-section">
                        <h3><i class="fas fa-chart-pie"></i> Faculty Status Overview</h3>
                        <div class="dashboard-cards">
                            <div class="card status-card">
                                <div class="card-header">
                                    <div class="card-title">Total Faculty Members</div>
                                    <div class="card-icon" style="background-color: #28a745;">
                                        <i class="fas fa-users"></i>
                                    </div>
                                </div>
                                <div class="card-value"><?php echo htmlspecialchars($stats['total_faculty']); ?></div>
                                <div class="card-breakdown">
                                    <span class="status-item active">
                                        <i class="fas fa-circle"></i> Active: <?php echo htmlspecialchars($stats['active_count'] ?? $stats['total_faculty']); ?>
                                    </span>
                                    <span class="status-item inactive">
                                        <i class="fas fa-circle"></i> Inactive: <?php echo htmlspecialchars($stats['inactive_count'] ?? 0); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="card status-card">
                                <div class="card-header">
                                    <div class="card-title">Active Faculty</div>
                                    <div class="card-icon" style="background-color: #20c997;">
                                        <i class="fas fa-user-check"></i>
                                    </div>
                                </div>
                                <div class="card-value"><?php echo htmlspecialchars($stats['active_count'] ?? $stats['total_faculty']); ?></div>
                                <div class="card-change positive">
                                    <i class="fas fa-arrow-up"></i> Currently Active
                                </div>
                            </div>


                            <div class="card status-card">
                                <div class="card-header">
                                    <div class="card-title">Archived Faculty</div>
                                    <div class="card-icon" style="background-color: #17a2b8;">
                                        <i class="fas fa-archive"></i>
                                    </div>
                                </div>
                                <div class="card-value"><?php echo htmlspecialchars($stats['archived_faculty']); ?></div>
                                <div class="card-change">
                                    <i class="fas fa-archive"></i> Archived Members
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Quick Actions -->
                <div class="quick-actions-section">
                    <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                    <div class="action-buttons">
                        <?php if ($_SESSION['role'] === 'faculty'): ?>
                            <button type="button" class="action-btn" onclick="loadPage('upload-document')">
                                <i class="fas fa-upload"></i>
                                <span>Upload Documents</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('your-schedule')">
                                <i class="fas fa-calendar-alt"></i>
                                <span>My Schedule</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('view-documents')">
                                <i class="fas fa-eye"></i>
                                <span>View My Documents</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('document-status')">
                                <i class="fas fa-file-alt"></i>
                                <span>Document Status</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('edit-profile')">
                                <i class="fas fa-user-edit"></i>
                                <span>Edit Profile</span>
                            </button>
                        <?php else: ?>
                            <button type="button" class="action-btn" onclick="loadPage('faculty-members')">
                                <i class="fas fa-users"></i>
                                <span>Manage Faculty</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('upload-document')">
                                <i class="fas fa-upload"></i>
                                <span>Upload Documents</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('schedule')">
                                <i class="fas fa-calendar-alt"></i>
                                <span>View Schedule</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('announcements')">
                                <i class="fas fa-bullhorn"></i>
                                <span>Post Announcement</span>
                            </button>
                            <button type="button" class="action-btn" onclick="loadPage('faculty-reports')">
                                <i class="fas fa-chart-bar"></i>
                                <span>View Reports</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="footer">
                    <p>Cavite State University Dashboard &copy; 2025 | Excellence, Service, and Leadership</p>
                </div>
            </div>

            <!-- Other Content Areas -->
            <div id="faculty-members-content" class="content-area"></div>
            <div id="announcements-content" class="content-area"></div>              
        </div>
    </div>
</div>

<!-- Notification Modal -->
<div class="notification-modal" id="notificationModal">
    <div class="notification-modal-content">
        <button class="notification-modal-close" id="modalClose">
            <i class="fas fa-times"></i>
        </button>
        <div class="notification-modal-header">
            <h3>Announcement Details</h3>
        </div>
        <div class="notification-modal-body" id="modalBody">
            <!-- Modal content will be loaded here -->
        </div>
        <div class="notification-modal-footer">
            <button class="modal-btn modal-btn-secondary" id="modalCloseBtn">
                <i class="fas fa-times"></i> Close
            </button>
            <button class="modal-btn modal-btn-primary" id="modalViewAllBtn">
                <i class="fas fa-list"></i> View All Announcements
            </button>
        </div>
    </div>
</div>

<!-- University Calendar Modal -->
<div class="university-calendar-modal" id="universityCalendarModal">
    <div class="university-calendar-modal-content">
        <div class="university-calendar-modal-header">
            <h3><i class="fas fa-calendar-alt"></i> University Calendar</h3>
            <button class="university-calendar-modal-close" id="universityCalendarModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="university-calendar-modal-body">
            <!-- Upload Button for Admin/Secretary -->
           
            <div class="calendar-upload-section">
                <button class="upload-calendar-btn" id="uploadCalendarBtn">
                    <i class="fas fa-upload"></i> Upload New Calendar
                </button>
                <input type="file" id="calendarFileInput" accept="image/*" style="display: none;">
                
                <!-- Academic Year Selection -->
                <div class="academic-year-selector" id="academicYearSelector">
                    <label for="academicYear">Select Academic Year:</label>
                    <select id="academicYear">
                        <option value="2024-2025">2024-2025</option>
                        <option value="2023-2024">2023-2024</option>
                        <option value="2022-2023">2022-2023</option>
                    </select>
                    
                    <label for="semesterType" style="margin-left: 15px;">Select Semester:</label>
                    <select id="semesterType">
                        <option value="first">First Semester</option>
                        <option value="second">Second Semester</option>
                        <option value="summer">Summer Semester</option>
                    </select>
                    
                    <button class="confirm-upload-btn" id="confirmUploadBtn" style="margin-left: 15px;">
                        Press to Upload
                    </button>
                </div>
            </div>
    
            <div class="calendar-view-options">
                <button class="calendar-view-btn active" data-view="academic">Academic Calendar</button>
            </div>
            
            <div class="calendar-content">
                <div id="academic-calendar" class="calendar-view active">
                    <h4>Academic Year 2024-2025</h4>
                    
                    <!-- Semester Navigation -->
                    <div class="semester-navigation">
                        <button class="semester-nav-btn active" data-semester="first">First Semester</button>
                        <button class="semester-nav-btn" data-semester="second">Second Semester</button>
                        <button class="semester-nav-btn" data-semester="summer">Summer Semester</button>
                    </div>
                    
                    <!-- Calendar Images Display -->
                    <div class="calendar-images">
                        <div class="semester-image active" data-semester="first">
                            <img id="firstSemImg" src="" alt="First Semester Calendar" style="max-width: 100%; display: none;">
                            <p class="no-image-message" id="firstSemMsg">No calendar image uploaded for First Semester</p>
                        </div>
                        <div class="semester-image" data-semester="second">
                            <img id="secondSemImg" src="" alt="Second Semester Calendar" style="max-width: 100%; display: none;">
                            <p class="no-image-message" id="secondSemMsg">No calendar image uploaded for Second Semester</p>
                        </div>
                        <div class="semester-image" data-semester="summer">
                            <img id="summerSemImg" src="" alt="Summer Semester Calendar" style="max-width: 100%; display: none;">
                            <p class="no-image-message" id="summerSemMsg">No calendar image uploaded for Summer Semester</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Pass PHP data to JavaScript -->
<script>
const facultyId = "<?php echo $faculty_id; ?>";
const scheduleData = <?php echo json_encode($scheduleData); ?>;
const facultyName = "<?php echo htmlspecialchars($display_name); ?>";
const userRole = "<?php echo $_SESSION['role'] ?? 'faculty'; ?>";
const isAdmin = <?php echo ($_SESSION['role'] ?? '') === 'admin' ? 'true' : 'false'; ?>;
const isSecretary = <?php echo ($_SESSION['role'] ?? '') === 'Secretary' ? 'true' : 'false'; ?>;
const isFaculty = <?php echo ($_SESSION['role'] ?? '') === 'faculty' ? 'true' : 'false'; ?>;
const recentAnnouncements = <?php echo json_encode($recent_announcements); ?>;
const hasProfilePicture = <?php echo $has_profile_picture ? 'true' : 'false'; ?>;

// Initialize dark mode immediately to prevent flash
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
});
</script>

<script>
// University Calendar Modal Functionality with Right Positioning
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('universityCalendarModal');
    const openBtn = document.getElementById('viewUniversityCalendarBtn');
    const closeBtn = document.getElementById('universityCalendarModalClose');
    
    // Open modal
    function openCalendarModal() {
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        
        // Add show class with slight delay for animation
        setTimeout(() => {
            modal.classList.add('show');
        }, 10);
        
        loadCalendarData();
    }

    // Close modal - FIXED VERSION
    function closeModal() {
        // Remove show class to trigger closing animation
        modal.classList.remove('show');
        
        // Wait for animation to complete before hiding completely
        setTimeout(() => {
            modal.style.display = 'none';
            document.body.style.overflow = 'auto';
        }, 300); // This should match your CSS animation duration
    }

    // Open modal when button is clicked
    if (openBtn) {
        openBtn.addEventListener('click', openCalendarModal);
    }

    // Close modal when X button is clicked - FIXED
    if (closeBtn) {
        closeBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            closeModal();
        });
    }
    
    // Close modal when clicking outside
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeModal();
            }
        });
    }

    // Close modal with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.classList.contains('show')) {
            closeModal();
        }
    });

    // Add CSS transition for smooth closing
    const style = document.createElement('style');
    style.textContent = `
        .university-calendar-modal {
            transition: opacity 0.3s ease;
        }
        .university-calendar-modal:not(.show) {
            opacity: 0;
            pointer-events: none;
        }
        .university-calendar-modal-content {
            transition: transform 0.3s ease, opacity 0.3s ease;
        }
        .university-calendar-modal:not(.show) .university-calendar-modal-content {
            transform: translateX(100px) scale(0.95);
            opacity: 0;
        }
    `;
    document.head.appendChild(style);

    // Rest of your existing calendar functionality...
    const uploadBtn = document.getElementById('uploadCalendarBtn');
    const fileInput = document.getElementById('calendarFileInput');
    const yearSelector = document.getElementById('academicYearSelector');
    const academicYearSelect = document.getElementById('academicYear');
    const semesterSelect = document.getElementById('semesterType');
    const confirmUploadBtn = document.getElementById('confirmUploadBtn');
    
    // Calendar display elements
    const semesterNavBtns = document.querySelectorAll('.semester-nav-btn');
    const semesterImages = document.querySelectorAll('.semester-image');
    
    // Upload button click
    if (uploadBtn) {
        uploadBtn.addEventListener('click', function() {
            // Only show upload options for admin/secretary
            if (userRole === 'admin' || userRole === 'Secretary') {
                yearSelector.style.display = yearSelector.style.display === 'block' ? 'none' : 'block';
            } else {
                alert('Only administrators and secretaries can upload calendar images.');
            }
        });
    }
    
    // File input change
    if (fileInput) {
        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    const academicYear = academicYearSelect.value;
                    const semester = semesterSelect.value;
                    const imageData = e.target.result;
                    
                    // Save to database
                    saveCalendarToDatabase(academicYear, semester, imageData);
                };
                
                reader.readAsDataURL(this.files[0]);
            }
        });
    }
    
    // Confirm upload button
    if (confirmUploadBtn) {
        confirmUploadBtn.addEventListener('click', function() {
            fileInput.click();
        });
    }
    
    // Semester navigation
    semesterNavBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const semester = this.getAttribute('data-semester');
            
            // Update active button
            semesterNavBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            // Update active semester image
            semesterImages.forEach(img => img.classList.remove('active'));
            document.querySelector(`.semester-image[data-semester="${semester}"]`).classList.add('active');
        });
    });
    
    // Save calendar image to database
    function saveCalendarToDatabase(academicYear, semester, imageData) {
        const formData = new FormData();
        formData.append('action', 'save_calendar');
        formData.append('academic_year', academicYear);
        formData.append('semester', semester);
        formData.append('image_data', imageData);
        
        fetch('calendar_handler.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Update display
                updateCalendarDisplay(academicYear);
                
                // Reset upload section
                yearSelector.style.display = 'none';
                fileInput.value = '';
                
                alert(`Calendar image uploaded for ${academicYear} ${getSemesterName(semester)}`);
            } else {
                alert('Error uploading calendar: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error uploading calendar image');
        });
    }
    
    // Load calendar data from database
    function loadCalendarData() {
        const academicYear = document.querySelector('#academic-calendar h4').textContent.split(' ').slice(-1)[0];
        
        fetch(`calendar_handler.php?action=get_calendar&academic_year=${academicYear}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateCalendarDisplay(academicYear, data.calendarData);
                } else {
                    console.error('Error loading calendar data:', data.message);
                }
            })
            .catch(error => {
                console.error('Error loading calendar data:', error);
            });
    }
    
    // Update calendar display
    function updateCalendarDisplay(academicYear, calendarData = null) {
        // If no data provided, we'll load it
        if (!calendarData) {
            loadCalendarData();
            return;
        }
        
        // Update semester images
        const firstSemImg = document.getElementById('firstSemImg');
        const secondSemImg = document.getElementById('secondSemImg');
        const summerSemImg = document.getElementById('summerSemImg');
        
        const firstSemMsg = document.getElementById('firstSemMsg');
        const secondSemMsg = document.getElementById('secondSemMsg');
        const summerSemMsg = document.getElementById('summerSemMsg');
        
        if (calendarData.first) {
            firstSemImg.src = calendarData.first;
            firstSemImg.style.display = 'block';
            firstSemMsg.style.display = 'none';
        } else {
            firstSemImg.style.display = 'none';
            firstSemMsg.style.display = 'block';
        }
        
        if (calendarData.second) {
            secondSemImg.src = calendarData.second;
            secondSemImg.style.display = 'block';
            secondSemMsg.style.display = 'none';
        } else {
            secondSemImg.style.display = 'none';
            secondSemMsg.style.display = 'block';
        }
        
        if (calendarData.summer) {
            summerSemImg.src = calendarData.summer;
            summerSemImg.style.display = 'block';
            summerSemMsg.style.display = 'none';
        } else {
            summerSemImg.style.display = 'none';
            summerSemMsg.style.display = 'block';
        }
    }
    
    // Helper function to get semester name
    function getSemesterName(semester) {
        switch(semester) {
            case 'first': return 'First Semester';
            case 'second': return 'Second Semester';
            case 'summer': return 'Summer Semester';
            default: return 'Semester';
        }
    }
});
</script>

<script src="main.js"></script>
<?php echo $antiBackScript; ?>
</body>
</html>