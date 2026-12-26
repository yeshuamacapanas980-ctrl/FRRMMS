// ===== DARK MODE FUNCTIONALITY =====
function initializeDarkMode() {
    const darkModeToggle = document.getElementById('darkModeToggle');
    const currentTheme = localStorage.getItem('theme') || 'light';
    
    console.log('Initializing dark mode. Current theme:', currentTheme);
    console.log('Dark mode toggle element:', darkModeToggle);
    
    // Apply saved theme
    document.documentElement.setAttribute('data-theme', currentTheme);
    
    if (darkModeToggle) {
        // Update toggle state
        updateDarkModeToggle(currentTheme);
        
        // Add event listener
        darkModeToggle.addEventListener('click', toggleDarkMode);
        console.log('Dark mode event listener added');
    } else {
        console.error('Dark mode toggle button not found!');
    }
}

function toggleDarkMode() {
    console.log('Dark mode toggle clicked');
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    console.log('Changing theme from', currentTheme, 'to', newTheme);
    
    // Apply new theme
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    
    // Update toggle state
    updateDarkModeToggle(newTheme);
    
    // Refresh all active iframes with new theme
    refreshActiveIframes(newTheme);
}

function updateDarkModeToggle(theme) {
    const darkModeToggle = document.getElementById('darkModeToggle');
    if (darkModeToggle) {
        darkModeToggle.setAttribute('data-theme', theme);
        console.log('Toggle updated to theme:', theme);
    }
}

function refreshActiveIframes(theme) {
    // Get all active iframes
    const activeIframes = document.querySelectorAll('.content-area.active iframe');
    
    console.log('Refreshing', activeIframes.length, 'active iframes with theme:', theme);
    
    activeIframes.forEach(iframe => {
        if (iframe.src) {
            // Update URL with new theme parameter
            const newUrl = updateUrlTheme(iframe.src, theme);
            console.log('Updating iframe URL:', newUrl);
            iframe.src = newUrl;
        }
    });
}

function updateUrlTheme(url, theme) {
    // Remove existing theme parameter and add new one
    const urlWithoutTheme = url.replace(/[?&]theme=[^&]*/, '');
    const separator = urlWithoutTheme.includes('?') ? '&' : '?';
    return urlWithoutTheme + separator + 'theme=' + theme;
}

// ===== DASHBOARD NAVIGATION =====
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM fully loaded, initializing dashboard...');
    
    // Initialize dark mode immediately
    initializeDarkMode();

    const navLinks = document.querySelectorAll('.nav-link');
    const pageTitle = document.getElementById('page-title');
    const pageTitles = {
        'dashboard': 'Faculty Management Dashboard',
        'audit-trails': 'Audit Trails',
        'archived': 'University Archives',
        'faculty-members': 'Faculty Members Management',
        'schedule': 'Schedule Management',
        'your-schedule': 'My Personal Schedule', 
        'upload-document': 'Upload Document',
        'view-documents': 'My Documents',
        'document-status': 'Document Submission Status',
        'admin-documents': 'Document Management (Admin)',
        'faculty-reports': 'Faculty Reports & Analytics',
        'announcements': 'Announcements Management',
        'analytics': 'Analytics & Reports',
        'set-meeting': 'Set Meeting',
        'events': 'Events Calendar',
        'settings': 'System Settings',
        'logout': 'Logout'
    };

    // Initialize role-based UI
    initializeRoleBasedUI();

    // Initialize notification system
    initializeNotificationSystem();

    // Load page content
    function loadPage(page) {
        console.log('Loading page:', page);
        
        // Check role-based access
        if (!checkPageAccess(page)) {
            return;
        }
        
        // Update active states
        navLinks.forEach(link => {
            link.classList.remove('active');
            if (link.dataset.page === page) {
                link.classList.add('active');
            }
        });

        // Hide all content areas
        document.querySelectorAll('.content-area').forEach(area => {
            area.classList.remove('active');
        });

        // Update page title
        pageTitle.textContent = pageTitles[page] || 'CvSU Dashboard';

        // Load content based on page
        switch(page) {
            case 'dashboard':
                document.getElementById('dashboard-content').classList.add('active');
                loadDashboardContent();
                break;
                 
            case 'archived': 
            loadArchivedPage();
            break;

             case 'audit-trails': 
            loadAuditTrailsPage();
            break;
            
            case 'edit-profile':
                loadEditProfilePage();
                break;
            
            case 'faculty-members':
                loadFacultyMembersPage();
                break;
            
            case 'upload-document':
                loadUploadDocumentPage();
                break;
            
            case 'view-documents':
                loadViewDocumentsPage();
                break;
            
            case 'document-status':
                loadDocumentStatusPage();
                break;
            
            case 'admin-documents':
                loadAdminDocumentsPage();
                break;
            
            case 'faculty-reports':
                loadFacultyReportsPage();
                break;
            
            case 'announcements':
                loadAnnouncementsPage();
                break;
            
            case 'your-schedule':
                loadYourSchedulePage();
                break;
            
            case 'schedule':
                loadSchedulePage();
                break;

            case 'logout':
                loadLogoutPage();
                break;
            
            default:
                loadPlaceholderPage(page);
                break;
        }
    }

// Role-based page access control
function checkPageAccess(page) {
    const restrictedPages = {
        'faculty': ['announcements', 'faculty-members', 'schedule', 'admin-documents', 'faculty-reports'],
        'secretary': ['faculty-members'], // Secretary can access all pages except faculty members
        'admin': [] // Admin can access all pages
    };
    
    const userRestrictedPages = restrictedPages[userRole] || [];
    
    if (userRestrictedPages.includes(page)) {
        showNotification('Access Denied', 'You do not have permission to access this module.', 'error');
        return false;
    }
    
    return true;
}

// Initialize role-based UI
function initializeRoleBasedUI() {
    console.log('Initializing UI for role:', userRole);
    
    // Hide restricted navigation items
    const restrictedPages = {
        'faculty': ['announcements', 'faculty-members', 'schedule', 'admin-documents', 'faculty-reports','archived', 'audit-trails' ],
        'secretary': ['faculty-members'], // Hide only faculty members for secretary
        'admin': []
    };
    
    const userRestrictedPages = restrictedPages[userRole] || [];
    
    userRestrictedPages.forEach(page => {
        const navLink = document.querySelector(`[data-page="${page}"]`);
        if (navLink) {
            navLink.parentElement.style.display = 'none';
            console.log('Hiding navigation item:', page);
        }
    });
    
    // Also hide quick action buttons based on role
    const quickActions = document.querySelectorAll('.action-btn');
    quickActions.forEach(btn => {
        const targetPage = btn.getAttribute('onclick')?.match(/loadPage\('([^']+)'\)/)?.[1];
        if (targetPage && !checkPageAccess(targetPage)) {
            btn.style.display = 'none';
        }
    });
}

// Show notification function
function showNotification(title, message, type = 'info') {
    // Remove existing notification
    const existingNotification = document.querySelector('.notification-toast');
    if (existingNotification) {
            existingNotification.remove();
        }
        
        const notification = document.createElement('div');
        notification.className = `notification-toast ${type}`;
        notification.innerHTML = `
            <div class="notification-toast-icon">
                <i class="fas fa-${getNotificationIcon(type)}"></i>
            </div>
            <div class="notification-toast-content">
                <div class="notification-toast-title">${title}</div>
                <div class="notification-toast-message">${message}</div>
            </div>
            <button class="notification-toast-close">
                <i class="fas fa-times"></i>
            </button>
        `;
        
        document.body.appendChild(notification);
        
        // Add close handler
        notification.querySelector('.notification-toast-close').addEventListener('click', function() {
            notification.remove();
        });
        
        // Auto remove after 5 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }

    function getNotificationIcon(type) {
        const icons = {
            'success': 'check-circle',
            'error': 'exclamation-circle',
            'warning': 'exclamation-triangle',
            'info': 'info-circle'
        };
        return icons[type] || 'info-circle';
    }

   // Load audit Trails Page with theme parameter
function loadAuditTrailsPage() {
    const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
    const targetArea = document.getElementById('audit-trails-content');
    targetArea.innerHTML = `
        <div class="audit-trails-container-full">
            <div class="content-iframe">
                <iframe src="audittrails/audit_trails.php?theme=${currentTheme}" class="content-frame" id="audittrailsFrame"></iframe>
            </div>
        </div>
    `;
    targetArea.classList.add('active');
}
    // Load Edit Profile Page with theme parameter
    function loadEditProfilePage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('edit-profile-content');
        targetArea.innerHTML = `
            <div class="edit-profile-container-full">
                <div class="content-iframe">
                    <iframe src="edit_profile/editinfo.php?theme=${currentTheme}" class="content-frame" id="editProfileFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }
    
// Load University Archives Page with theme parameter
function loadArchivedPage() {
    const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
    const targetArea = document.getElementById('archived-content');
    targetArea.innerHTML = `
        <div class="archived-container-full">
            <div class="content-iframe">
                <iframe src="archived/archive_dashboard.php?theme=${currentTheme}" class="content-frame" id="archiveFrame"></iframe>
            </div>
        </div>
    `;
    targetArea.classList.add('active');
}

    // Load Announcements Page with theme parameter
    function loadAnnouncementsPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('announcements-content');
        targetArea.innerHTML = `
            <div class="announcement-content">
                <iframe src="announcements/announcements.php?theme=${currentTheme}" class="announcement-iframe" id="announcementFrame"></iframe>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load Document Status Page with theme parameter
    function loadDocumentStatusPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('document-status-content');
        targetArea.innerHTML = `
            <div class="document-status-container">
                <div class="content-iframe">
                    <iframe src="upload_document/faculty_document_status.php?theme=${currentTheme}" class="content-frame" id="documentStatusFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load View Documents Page with theme parameter
    function loadViewDocumentsPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('view-documents-content');
        targetArea.innerHTML = `
            <div class="view-documents-container">
                <div class="content-iframe">
                    <iframe src="upload_document/view_documents.php?theme=${currentTheme}" class="content-frame" id="viewDocumentsFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load Admin Documents Page with theme parameter
    function loadAdminDocumentsPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('admin-documents-content');
        targetArea.innerHTML = `
            <div class="admin-documents-container">
                <div class="content-iframe">
                    <iframe src="upload_document/admin_document_status.php?theme=${currentTheme}" class="content-frame" id="adminDocumentsFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load Faculty Reports Page with theme parameter
    function loadFacultyReportsPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('faculty-reports-content');
        targetArea.innerHTML = `
            <div class="faculty-reports-container">
                <div class="content-iframe">
                    <iframe src="report/faculty_reports.php?theme=${currentTheme}" class="content-frame" id="facultyReportsFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load Upload Document Page with theme parameter
    function loadUploadDocumentPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('upload-document-content');
        targetArea.innerHTML = `
            <div class="upload-document-container">
                <div class="content-iframe">
                    <iframe src="upload_document/upload_form.php?theme=${currentTheme}" class="content-frame" id="uploadFrame"></iframe>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load faculty members page with theme parameter
    function loadFacultyMembersPage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('faculty-members-content');
        targetArea.innerHTML = `
            <div class="faculty-content">
                <iframe src="facultymember/facultymember.php?theme=${currentTheme}" class="faculty-iframe" id="facultyFrame"></iframe>
            </div>
        `;
        targetArea.classList.add('active');
    }

    function loadSchedulePage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('schedule-content');
        targetArea.innerHTML = `
            <div class="schedule-content">
                <iframe src="Schedule/schedule.php?theme=${currentTheme}" class="schedule-iframe" id="scheduleFrame"></iframe>
            </div>
        `;
        targetArea.classList.add('active');
    }

    function loadYourSchedulePage() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const targetArea = document.getElementById('your-schedule-content');
        targetArea.innerHTML = `
            <div class="schedule-content">
                <iframe src="Schedule/Your_schedule.php?theme=${currentTheme}" class="schedule-iframe" id="yourScheduleFrame"></iframe>
            </div>
        `;
        targetArea.classList.add('active');
    }

    function loadLogoutPage() {
        window.location.href = 'logout.php';
    }

    function loadPlaceholderPage(page) {
        const targetArea = document.getElementById(page + '-content');
        targetArea.innerHTML = `
            <div class="card">
                <div class="card-header">
                    <h3>${pageTitles[page]}</h3>
                </div>
                <div class="card-body">
                    <p>This section is under development. Content for ${page} will be displayed here.</p>
                    <div class="empty-state">
                        <i class="fas fa-tools" style="font-size: 3rem; color: var(--cvsu-gray); margin-bottom: 1rem;"></i>
                        <p>Coming soon...</p>
                    </div>
                </div>
            </div>
        `;
        targetArea.classList.add('active');
    }

    // Load dashboard content
    function loadDashboardContent() {
        const targetArea = document.getElementById('dashboard-content');
        targetArea.classList.add('active');
        
        // Load dashboard data
        loadDashboardData();
    }

    // Load dashboard data
    function loadDashboardData() {
        // Simulate API call to get document data
        setTimeout(() => {
            // This would normally be an AJAX call to your PHP backend
            const documentData = getMockDocumentData();
            updateDashboardStats(documentData);
            displayRecentUploads(documentData.recentUploads);
            updateDocumentTypeCounts(documentData.byType);
        }, 500);
    }

    // Mock data functions (replace with actual API calls)
    function getMockDocumentData() {
        return {
            totalDocuments: 24,
            recentUploadsCount: 5,
            activeSections: 8,
            gradesheetsCount: 6,
            recentUploads: [
                { id: 1, name: 'CS101_Midterm_Gradesheet.xlsx', type: 'GRADESHEET', section: 'BSIT-3A', date: '2024-01-15 14:30', size: '245 KB' },
                { id: 2, name: 'IT102_Syllabus.pdf', type: 'SYLLABUS', section: 'BSCS-2B', date: '2024-01-14 10:15', size: '1.2 MB' },
                { id: 3, name: 'Attendance_Form_Week1.pdf', type: 'ATTENDANCE_FORM', section: 'BSIT-1A', date: '2024-01-13 09:45', size: '890 KB' },
                { id: 4, name: 'Final_Exam_TOS.docx', type: 'TOS', section: 'BSCS-4A', date: '2024-01-12 16:20', size: '345 KB' },
                { id: 5, name: 'CS201_Gradesheet.xlsx', type: 'GRADESHEET', section: 'BSIT-2C', date: '2024-01-11 11:30', size: '312 KB' }
            ],
            byType: {
                'TOS': 4,
                'SYLLABUS': 5,
                'GRADESHEET': 6,
                'ATTENDANCE_FORM': 5,
                'ACCEPTANCE_FORM': 3,
                'DISTRIBUTION_FORM': 1
            }
        };
    }

    // Update dashboard statistics
    function updateDashboardStats(data) {
        // Update any dashboard stats if needed
        console.log('Dashboard data updated:', data);
    }

    // Display recent uploads
    function displayRecentUploads(uploads) {
        // Display recent uploads in dashboard if needed
        console.log('Recent uploads:', uploads);
    }

    // Update document type counts
    function updateDocumentTypeCounts(byType) {
        // Update document type counts if needed
        console.log('Document type counts:', byType);
    }

    // Add click event listeners to navigation links
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            if (this.getAttribute('href') === 'logout.php') {
                return;
            }
            e.preventDefault();
            const page = this.dataset.page;
            loadPage(page);
        });
    });

    // Initialize with dashboard
    loadPage('dashboard');
});

// ===== NOTIFICATION SYSTEM =====

// Global variables
let unreadNotifications = new Set();

function initializeNotificationSystem() {
    console.log('Initializing notification system...');
    
    const notificationBell = document.getElementById('notificationBell');
    const notificationsDropdown = document.getElementById('notificationsDropdown');

    // Load notifications immediately
    loadNotifications();

    // Toggle dropdown
    if (notificationBell) {
        notificationBell.addEventListener('click', function(e) {
            e.stopPropagation();
            const wasVisible = notificationsDropdown.classList.contains('show');
            notificationsDropdown.classList.toggle('show');
            
            // If opening the dropdown, mark all as read and clear counter
            if (!wasVisible && notificationsDropdown.classList.contains('show')) {
                markAllAsRead();
            }
        });
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', function() {
        if (notificationsDropdown) {
            notificationsDropdown.classList.remove('show');
        }
    });

    // Prevent dropdown from closing when clicking inside
    if (notificationsDropdown) {
        notificationsDropdown.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    }

    // Auto-refresh notifications every 30 seconds
    setInterval(loadNotifications, 30000);

    // Initialize modal event listeners
    initializeModal();
}

function initializeModal() {
    // Modal close handlers
    const modal = document.getElementById('notificationModal');
    const modalClose = document.getElementById('modalClose');
    const modalCloseBtn = document.getElementById('modalCloseBtn');
    const modalViewAllBtn = document.getElementById('modalViewAllBtn');
    
    if (modalClose) {
        modalClose.addEventListener('click', closeModal);
    }
    
    if (modalCloseBtn) {
        modalCloseBtn.addEventListener('click', closeModal);
    }
    
    if (modalViewAllBtn) {
        modalViewAllBtn.addEventListener('click', function() {
            closeModal();
            if (typeof loadPage === 'function') {
                loadPage('announcements');
            }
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
        if (e.key === 'Escape') {
            closeModal();
        }
    });
}

function loadNotifications() {
    console.log('Loading notifications...');
    
    // Try different possible paths for the announcement handler
    const possiblePaths = [
        'announcements/announcement_handler.php',
        '../announcements/announcement_handler.php',
        'announcement_handler.php'
    ];
    
    let fetchPromise = null;
    
    // Try each path until one works
    for (const path of possiblePaths) {
        fetchPromise = fetch(path + '?action=get_recent_announcements&t=' + Date.now())
            .then(response => {
                if (response.ok) {
                    return response.json();
                }
                throw new Error(`Failed to fetch from ${path}`);
            })
            .catch(error => {
                console.log(`Failed to load from ${path}:`, error.message);
                return Promise.reject(error);
            });
        
        // Break if we get a successful promise
        if (fetchPromise) break;
    }
    
    if (!fetchPromise) {
        console.error('No valid paths found for announcement handler');
        updateNotificationsUI([]);
        return;
    }
    
    fetchPromise
        .then(data => {
            console.log('Notifications data:', data);
            if (data.success) {
                updateNotificationsUI(data.data || []);
            } else {
                console.error('Failed to load notifications:', data.message);
                updateNotificationsUI([]);
            }
        })
        .catch(error => {
            console.error('Error loading notifications:', error);
            updateNotificationsUI([]);
        });
}

function updateNotificationsUI(announcements) {
    const notificationsList = document.getElementById('notificationsList');
    const notificationCount = document.getElementById('notificationCount');
    const notificationBell = document.getElementById('notificationBell');

    if (!notificationsList || !notificationCount || !notificationBell) {
        console.error('Notification elements not found');
        return;
    }

    console.log('Updating UI with', announcements.length, 'announcements');

    if (!announcements || announcements.length === 0) {
        notificationsList.innerHTML = `
            <div class="notifications-empty">
                <i class="fas fa-bell-slash" style="font-size: 2rem; margin-bottom: 10px;"></i>
                <p>No new announcements</p>
                <p class="text-muted" style="font-size: 0.8rem; margin-top: 5px;">Check back later for updates</p>
            </div>
        `;
        notificationCount.style.display = 'none';
        notificationBell.classList.remove('has-notifications');
        return;
    }

    // Update unread notifications set with new announcements
    announcements.forEach(ann => {
        if (ann.id && !unreadNotifications.has(ann.id)) {
            unreadNotifications.add(ann.id);
        }
    });

    // Update count based on unread notifications
    const unreadCount = unreadNotifications.size;
    
    if (unreadCount > 0) {
        notificationCount.textContent = unreadCount > 99 ? '99+' : unreadCount;
        notificationCount.style.display = 'flex';
        notificationBell.classList.add('has-notifications');
    } else {
        notificationCount.style.display = 'none';
        notificationBell.classList.remove('has-notifications');
    }

    // Build notifications list with enhanced details
    let html = '';
    announcements.slice(0, 10).forEach(announcement => {
        const categoryLabels = {
            'general': '📢 General',
            'meeting': '👥 Meeting',
            'event': '🎉 Event',
            'urgent': '🚨 Urgent',
            'other': '📋 Other'
        };

        const timeAgo = getTimeAgo(announcement.created_at);
        const isUnread = announcement.id && unreadNotifications.has(announcement.id);
        const urgencyClass = announcement.category === 'urgent' ? 'urgent-notification' : '';
        const unreadClass = isUnread ? 'unread-notification' : '';

        html += `
            <div class="notification-item ${urgencyClass} ${unreadClass}" onclick="viewAnnouncement(${announcement.id || 0})">
                <div class="notification-header-row">
                    <div class="notification-title">${escapeHtml(announcement.title || 'No Title')}</div>
                    <span class="notification-category category-${announcement.category || 'general'}">
                        ${categoryLabels[announcement.category] || '📢 Announcement'}
                    </span>
                </div>
                <div class="notification-description">
                    ${escapeHtml((announcement.description || 'No description available').length > 120 ? 
                        (announcement.description || '').substring(0, 120) + '...' : 
                        announcement.description || 'No description available')}
                </div>
                <div class="notification-meta">
                    <div class="notification-time">
                        <i class="fas fa-clock"></i>
                        ${timeAgo}
                    </div>
                    <div class="notification-author">
                        <i class="fas fa-user"></i>
                        ${escapeHtml(announcement.created_by || 'Unknown')}
                    </div>
                </div>
                ${isUnread ? '<div class="unread-indicator"></div>' : ''}
            </div>
        `;
    });

    // Add "View All" link if there are many announcements
    if (announcements.length > 10) {
        html += `
            <div class="notifications-footer">
                <a href="#" class="view-all-link" onclick="closeModal(); loadPage('announcements'); return false;">
                    <i class="fas fa-list"></i> View All Announcements (${announcements.length})
                </a>
            </div>
        `;
    }

    notificationsList.innerHTML = html;
}

function viewAnnouncement(announcementId) {
    if (!announcementId) return;
    
    console.log('Viewing announcement details:', announcementId);
    
    // Mark this specific announcement as read
    unreadNotifications.delete(announcementId);
    
    // Update the counter
    updateNotificationCounter();
    
    // Remove unread indicator from this item
    const notificationItem = document.querySelector(`.notification-item[onclick="viewAnnouncement(${announcementId})"]`);
    if (notificationItem) {
        notificationItem.classList.remove('unread-notification');
        const indicator = notificationItem.querySelector('.unread-indicator');
        if (indicator) {
            indicator.remove();
        }
    }
    
    // Load and show announcement details in modal
    loadAnnouncementDetails(announcementId);
}

function loadAnnouncementDetails(announcementId) {
    // Try different possible paths for the announcement handler
    const possiblePaths = [
        'announcements/announcement_handler.php',
        '../announcements/announcement_handler.php',
        'announcement_handler.php'
    ];
    
    let fetchPromise = null;
    
    for (const path of possiblePaths) {
        fetchPromise = fetch(path + '?action=get_announcement_details&id=' + announcementId + '&t=' + Date.now())
            .then(response => {
                if (response.ok) {
                    return response.json();
                }
                throw new Error(`Failed to fetch from ${path}`);
            })
            .catch(error => {
                console.log(`Failed to load from ${path}:`, error.message);
                return Promise.reject(error);
            });
        
        if (fetchPromise) break;
    }
    
    if (!fetchPromise) {
        showErrorModal('Could not load announcement details.');
        return;
    }
    
    // Show loading state
    showLoadingModal();
    
    fetchPromise
        .then(data => {
            if (data.success && data.data) {
                showAnnouncementModal(data.data);
            } else {
                showErrorModal(data.message || 'Failed to load announcement details.');
            }
        })
        .catch(error => {
            console.error('Error loading announcement details:', error);
            showErrorModal('Network error loading announcement details.');
        });
}

function showAnnouncementModal(announcement) {
    const modal = document.getElementById('notificationModal');
    const modalBody = document.getElementById('modalBody');
    
    if (!modal || !modalBody) {
        console.error('Modal elements not found');
        return;
    }
    
    const categoryLabels = {
        'general': '📢 General',
        'meeting': '👥 Meeting', 
        'event': '🎉 Event',
        'urgent': '🚨 Urgent',
        'other': '📋 Other'
    };
    
    const timeAgo = getTimeAgo(announcement.created_at);
    const formattedDate = formatDetailedDate(announcement.created_at);
    
    let modalContent = `
        <div class="notification-modal-title">${escapeHtml(announcement.title || 'No Title')}</div>
        <span class="notification-modal-category category-${announcement.category || 'general'}">
            ${categoryLabels[announcement.category] || '📢 Announcement'}
        </span>
        <div class="notification-modal-description">
            ${escapeHtml(announcement.description || 'No description available.')}
        </div>
        <div class="notification-modal-meta">
            <div class="notification-modal-meta-item">
                <i class="fas fa-user"></i>
                <span><strong>Author:</strong> ${escapeHtml(announcement.created_by || 'Unknown')}</span>
            </div>
            <div class="notification-modal-meta-item">
                <i class="fas fa-clock"></i>
                <span><strong>Posted:</strong> ${formattedDate} (${timeAgo})</span>
            </div>
    `;
    
    // Add meeting details if available
    if (announcement.category === 'meeting' && announcement.meeting_date) {
        modalContent += `
            <div class="notification-modal-meeting">
                <h4><i class="fas fa-calendar-check"></i> Meeting Details</h4>
                <div class="notification-modal-meeting-details">
                    <div class="notification-modal-meta-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span><strong>Date & Time:</strong> ${formatDetailedDate(announcement.meeting_date)}</span>
                    </div>
        `;
        
        if (announcement.meeting_location) {
            modalContent += `
                    <div class="notification-modal-meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><strong>Location:</strong> ${escapeHtml(announcement.meeting_location)}</span>
                    </div>
            `;
        }
        
        modalContent += `</div></div>`;
    }
    
    modalContent += `</div>`;
    
    modalBody.innerHTML = modalContent;
    
    // Add urgent styling if needed
    if (announcement.category === 'urgent') {
        modal.classList.add('urgent');
    } else {
        modal.classList.remove('urgent');
    }
    
    // Show modal
    modal.classList.add('show');
    document.body.style.overflow = 'hidden'; // Prevent background scrolling
}

function showLoadingModal() {
    const modal = document.getElementById('notificationModal');
    const modalBody = document.getElementById('modalBody');
    
    if (!modal || !modalBody) return;
    
    modalBody.innerHTML = `
        <div style="text-align: center; padding: 40px 20px;">
            <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: #007bff; margin-bottom: 16px;"></i>
            <div style="color: #6c757d; font-size: 1rem;">Loading announcement details...</div>
        </div>
    `;
    
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function showErrorModal(message) {
    const modal = document.getElementById('notificationModal');
    const modalBody = document.getElementById('modalBody');
    
    if (!modal || !modalBody) return;
    
    modalBody.innerHTML = `
        <div style="text-align: center; padding: 40px 20px;">
            <i class="fas fa-exclamation-triangle" style="font-size: 2rem; color: #dc3545; margin-bottom: 16px;"></i>
            <div style="color: #dc3545; font-size: 1rem; margin-bottom: 8px;">Error Loading Announcement</div>
            <div style="color: #6c757d; font-size: 0.9rem;">${escapeHtml(message)}</div>
        </div>
    `;
    
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    const modal = document.getElementById('notificationModal');
    if (modal) {
        modal.classList.remove('show');
        document.body.style.overflow = ''; // Restore scrolling
    }
}

function markAllAsRead() {
    console.log('Marking all notifications as read');
    // Clear all unread notifications
    unreadNotifications.clear();
    
    // Update UI
    updateNotificationCounter();
    
    // Remove unread indicators
    const notificationItems = document.querySelectorAll('.notification-item');
    notificationItems.forEach(item => {
        item.classList.remove('unread-notification');
        const indicator = item.querySelector('.unread-indicator');
        if (indicator) {
            indicator.remove();
        }
    });
}

function updateNotificationCounter() {
    const notificationCount = document.getElementById('notificationCount');
    const notificationBell = document.getElementById('notificationBell');
    const unreadCount = unreadNotifications.size;
    
    if (notificationCount) {
        if (unreadCount > 0) {
            notificationCount.textContent = unreadCount > 99 ? '99+' : unreadCount;
            notificationCount.style.display = 'flex';
        } else {
            notificationCount.style.display = 'none';
        }
    }
    
    if (notificationBell) {
        if (unreadCount > 0) {
            notificationBell.classList.add('has-notifications');
        } else {
            notificationBell.classList.remove('has-notifications');
        }
    }
}

// ===== UTILITY FUNCTIONS =====

// Global function to load documents by type
function loadDocumentsByType(type) {
    // This would navigate to a filtered view of documents
    console.log('Loading documents of type:', type);
    showAlert(`Showing ${type} documents`, 'success');
    
    // You can implement actual navigation like:
    // window.location.href = `view_documents.php?type=${type}`;
    // Or load a filtered view in the current dashboard
}

function formatDetailedDate(dateString) {
    try {
        return new Date(dateString).toLocaleString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return dateString || 'Unknown date';
    }
}

function getTimeAgo(dateString) {
    if (!dateString) return 'Unknown time';
    
    try {
        const date = new Date(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMins = Math.floor(diffMs / (1000 * 60));
        const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
        const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));

        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffHours < 24) return `${diffHours}h ago`;
        if (diffDays < 7) return `${diffDays}d ago`;
        
        return date.toLocaleDateString();
    } catch (e) {
        return 'Unknown time';
    }
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Global alert function
function showAlert(message, type) {
    let alertElement = document.getElementById('global-alert');
    if (!alertElement) {
        alertElement = document.createElement('div');
        alertElement.id = 'global-alert';
        alertElement.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 8px;
            font-weight: 500;
            z-index: 1000;
            max-width: 400px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        `;
        document.body.appendChild(alertElement);
    }

    alertElement.textContent = message;
    alertElement.style.display = 'block';
    alertElement.style.background = type === 'success' ? '#d4edda' : '#f8d7da';
    alertElement.style.color = type === 'success' ? '#155724' : '#721c24';
    alertElement.style.border = type === 'success' ? '1px solid #c3e6cb' : '1px solid #f5c6cb';

    setTimeout(() => {
        alertElement.style.display = 'none';
    }, 5000);
}

// Cross-tab notification handling
document.addEventListener('DOMContentLoaded', function() {
    // Listen for new announcements from other tabs
    window.addEventListener('storage', function(e) {
        if (e.key === 'latestAnnouncement' && e.newValue) {
            try {
                const notificationEvent = JSON.parse(e.newValue);
                if (notificationEvent.type === 'NEW_ANNOUNCEMENT') {
                    showNewAnnouncement(notificationEvent.data);
                }
            } catch (error) {
                console.error('Error processing storage event:', error);
            }
        }
    });

    // Request notification permission
    if ('Notification' in window) {
        if (Notification.permission === 'default') {
            Notification.requestPermission();
        }
    }
});

// Global function to show new announcement notification
function showNewAnnouncement(announcement) {
    console.log('New announcement received:', announcement);
    
    if (announcement && announcement.id) {
        // Add to unread notifications
        unreadNotifications.add(announcement.id);
        
        // Refresh notifications to show the new one
        loadNotifications();
        
        // Show desktop notification if supported
        if ('Notification' in window) {
            if (Notification.permission === 'granted') {
                new Notification('New CvSU Announcement: ' + (announcement.title || 'New Announcement'), {
                    body: (announcement.description || '').substring(0, 100) + '...',
                    icon: '/favicon.ico',
                    tag: 'announcement-' + announcement.id
                });
            } else if (Notification.permission === 'default') {
                // Request permission if not yet asked
                Notification.requestPermission().then(permission => {
                    if (permission === 'granted') {
                        new Notification('New CvSU Announcement: ' + (announcement.title || 'New Announcement'), {
                            body: (announcement.description || '').substring(0, 100) + '...',
                            icon: '/favicon.ico'
                        });
                    }
                });
            }
        }
        
        // Show alert if showAlert function exists
        if (typeof showAlert === 'function') {
            showAlert('🎉 New announcement: ' + (announcement.title || 'New Announcement'), 'success');
        } else {
            console.log('New announcement:', announcement.title);
        }
    }
}

// Make loadPage function globally accessible
window.loadPage = function(page) {
    // Find and trigger click on the corresponding nav link
    const navLink = document.querySelector(`[data-page="${page}"]`);
    if (navLink) {
        navLink.click();
    }
};

// Make notification functions globally available
window.loadNotifications = loadNotifications;
window.markAllAsRead = markAllAsRead;
window.viewAnnouncement = viewAnnouncement;
window.showNewAnnouncement = showNewAnnouncement;
window.closeModal = closeModal;

// Make dark mode functions globally available
window.toggleDarkMode = toggleDarkMode;
window.initializeDarkMode = initializeDarkMode;