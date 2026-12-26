<?php
require_once 'C:\Users\ymaca\OneDrive\Desktop\Faculty Management V4\config/config.php';
 // Any logged-in user can access

// Check if this is an AJAX request
$isAjax = isset($_GET['ajax']) && $_GET['ajax'] == 1;

if (!$isAjax) {
    // Full page load - output complete HTML with sidebar
    outputFullPage('profile');
} else {
    // AJAX request - output only content
    outputFacultyProfileContent();
}

function outputFullPage($currentPage = 'dashboard') {
    $faculty_name = $_SESSION['full_name'] ?? "Faculty " . $_SESSION['faculty_id'];
    $department = $_SESSION['department'];
    $role = $_SESSION['role'];
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>My Profile - CvSU Portal</title>
        <link rel="stylesheet" href="dashboardstyle.css">
        <link rel="stylesheet" href="faculty_profile.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </head>
    <body>
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-logo">CvSU</div>
                <div class="sidebar-title">Faculty Portal</div>
                <div class="sidebar-subtitle">Cavite State University</div>
            </div>
            
            <div class="sidebar-menu">
                <a href="dashboard.php" class="menu-item <?php echo $currentPage === 'dashboard' ? 'active' : ''; ?>">
                    <div class="menu-icon"><i class="fas fa-home"></i></div>
                    <div class="menu-text">Dashboard</div>
                </a>
                
                <a href="announcements.php" class="menu-item <?php echo $currentPage === 'announcements' ? 'active' : ''; ?>">
                    <div class="menu-icon"><i class="fas fa-bullhorn"></i></div>
                    <div class="menu-text">Announcements</div>
                </a>
                
                <a href="courses.php" class="menu-item <?php echo $currentPage === 'courses' ? 'active' : ''; ?>">
                    <div class="menu-icon"><i class="fas fa-book"></i></div>
                    <div class="menu-text">My Courses</div>
                </a>
                
                <a href="students.php" class="menu-item <?php echo $currentPage === 'students' ? 'active' : ''; ?>">
                    <div class="menu-icon"><i class="fas fa-users"></i></div>
                    <div class="menu-text">Students</div>
                </a>
                
                <div class="menu-divider"></div>
                
                <a href="faculty_profile.php" class="menu-item <?php echo $currentPage === 'profile' ? 'active' : ''; ?>">
                    <div class="menu-icon"><i class="fas fa-user"></i></div>
                    <div class="menu-text">My Profile</div>
                </a>
                
                <a href="logout.php" class="menu-item">
                    <div class="menu-icon"><i class="fas fa-sign-out-alt"></i></div>
                    <div class="menu-text">Logout</div>
                </a>
            </div>
        </div>

        <!-- Mobile Overlay -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <div class="header-left">
                    <button class="menu-toggle" id="menuToggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1>My Profile</h1>
                </div>
                
                <div class="header-right">
                    <div class="user-info">
                        <div class="user-avatar faculty-avatar">
                            <?php echo substr($faculty_name, 0, 1); ?>
                        </div>
                        <div class="user-details">
                            <div class="user-name"><?php echo htmlspecialchars($faculty_name); ?></div>
                            <div class="user-role">
                                <?php echo htmlspecialchars($department); ?> • 
                                <span class="role-badge faculty">
                                    Faculty Member
                                </span>
                            </div>
                        </div>
                    </div>
                    <a href="logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                </div>
            </div>

            <!-- Content Area -->
            <div class="content">
                <?php outputFacultyProfileContent(); ?>
            </div>
        </div>

        <script src="main.js"></script>
        <script src="faculty_profile.js"></script>
        <script>
            // Mobile sidebar toggle
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            menuToggle.addEventListener('click', () => {
                sidebar.classList.toggle('active');
                sidebarOverlay.classList.toggle('active');
            });

            sidebarOverlay.addEventListener('click', () => {
                sidebar.classList.remove('active');
                sidebarOverlay.classList.remove('active');
            });
        </script>
    </body>
    </html>
    <?php
}

function outputFacultyProfileContent() {
    global $pdo;
    
    // Get current faculty data
    $faculty_id = $_SESSION['faculty_id'];
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE faculty_id = ?");
        $stmt->execute([$faculty_id]);
        $faculty = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$faculty) {
            echo '<div class="error-message">Faculty profile not found.</div>';
            return;
        }
        ?>
        
        <div class="profile-container">
            <div class="profile-header">
                <div class="profile-photo">
                    <?php if (!empty($faculty['photo'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo $faculty['photo']; ?>" alt="Profile Photo" class="profile-img">
                    <?php else: ?>
                        <div class="profile-placeholder">
                            <i class="fas fa-user"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($faculty['first_name'] . ' ' . ($faculty['middle_name'] ? $faculty['middle_name'] . ' ' : '') . $faculty['last_name']); ?></h2>
                    <p class="faculty-id">Faculty ID: <?php echo htmlspecialchars($faculty['faculty_id']); ?></p>
                    <p class="department"><?php echo htmlspecialchars($faculty['department']); ?></p>
                    <span class="status-badge status-<?php echo $faculty['status']; ?>">
                        <i class="fas fa-circle"></i> 
                        <?php echo ucfirst($faculty['status']); ?>
                    </span>
                </div>
            </div>

            <div class="profile-details">
                <div class="detail-card">
                    <h3><i class="fas fa-info-circle"></i> Personal Information</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <label>First Name:</label>
                            <span><?php echo htmlspecialchars($faculty['first_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Middle Name:</label>
                            <span><?php echo htmlspecialchars($faculty['middle_name'] ?: 'N/A'); ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Last Name:</label>
                            <span><?php echo htmlspecialchars($faculty['last_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Birthday:</label>
                            <span><?php echo htmlspecialchars($faculty['birthday']); ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Email:</label>
                            <span><?php echo htmlspecialchars($faculty['email']); ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Role:</label>
                            <span class="role-badge role-<?php echo $faculty['role']; ?>">
                                <?php echo ucfirst($faculty['role']); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="detail-card">
                    <h3><i class="fas fa-file-pdf"></i> CV Document</h3>
                    <?php if (!empty($faculty['cv_file_name'])): ?>
                        <div class="cv-preview">
                            <div class="file-icon">
                                <i class="fas fa-file-pdf"></i>
                            </div>
                            <div class="file-info">
                                <div class="file-name"><?php echo htmlspecialchars($faculty['cv_file_name']); ?></div>
                                <div class="file-size"><?php echo formatFileSize($faculty['cv_file_size']); ?></div>
                            </div>
                            <button class="btn-primary" onclick="downloadCV('<?php echo $faculty['faculty_id']; ?>')">
                                <i class="fas fa-download"></i> Download CV
                            </button>
                        </div>
                    <?php else: ?>
                        <p class="no-cv">No CV uploaded</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <?php
    } catch (PDOException $e) {
        echo '<div class="error-message">Error loading profile: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

function formatFileSize($bytes) {
    if ($bytes == 0) return '0 Bytes';
    $k = 1024;
    $sizes = ['Bytes', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}
?>