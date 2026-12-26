<?php
session_start();
$error = '';
// In your index.php, add this to show logout messages
if (isset($_GET['logout'])) {
    echo '<div class="alert alert-info">You have been successfully logged out.</div>';
}
if (isset($_GET['timeout'])) {
    $reason = $_GET['reason'] ?? 'inactivity';
    echo '<div class="alert alert-warning">Your session has expired due to ' . htmlspecialchars($reason) . '. Please login again.</div>';
}


// If already logged in, redirect to dashboard
if (isset($_SESSION['faculty_id'])) {
    header("Location: Dashboard.php");
    exit();
}

// Prevent browser caching
header("Cache-Control: no-cache, no-store, must-revalidate"); // HTTP 1.1.
header("Pragma: no-cache"); // HTTP 1.0.
header("Expires: 0"); // Proxies

// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'ixkmnadyik_Faculty_Portal';

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Function to check if user is locked out
function isUserLockedOut($conn, $faculty_id) {
    $stmt = $conn->prepare("SELECT lockout_until FROM login_attempts WHERE faculty_id = ?");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['lockout_until'] > time();
    }
    $stmt->close();
    return false;
}

// Function to get remaining lockout time
function getRemainingLockoutTime($conn, $faculty_id) {
    $stmt = $conn->prepare("SELECT lockout_until FROM login_attempts WHERE faculty_id = ?");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return max(0, $row['lockout_until'] - time());
    }
    $stmt->close();
    return 0;
}

// Function to increment failed attempts
function incrementFailedAttempts($conn, $faculty_id) {
    // Check if record exists
    $stmt = $conn->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE faculty_id = ?");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $current_time = time();
    $lockout_until = 0;
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $attempts = $row['attempts'] + 1;
        $last_attempt = $row['last_attempt'];
        
        // If last attempt was more than 5 minutes ago, reset attempts
        if (($current_time - $last_attempt) > 300) {
            $attempts = 1;
        }
        
        // Check if we need to lock the account
        if ($attempts >= 3) {
            $lockout_until = $current_time + 300; // 5 minutes lockout
        }
        
        // Update existing record
        $stmt = $conn->prepare("UPDATE login_attempts SET attempts = ?, last_attempt = ?, lockout_until = ? WHERE faculty_id = ?");
        $stmt->bind_param("iiis", $attempts, $current_time, $lockout_until, $faculty_id);
    } else {
        // Create new record
        $attempts = 1;
        $stmt = $conn->prepare("INSERT INTO login_attempts (faculty_id, attempts, last_attempt, lockout_until) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("siii", $faculty_id, $attempts, $current_time, $lockout_until);
    }
    
    $stmt->execute();
    $stmt->close();
    
    return $attempts;
}

// Function to reset failed attempts
function resetFailedAttempts($conn, $faculty_id) {
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE faculty_id = ?");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $stmt->close();
}

// Function to get failed attempts count
function getFailedAttempts($conn, $faculty_id) {
    $stmt = $conn->prepare("SELECT attempts FROM login_attempts WHERE faculty_id = ?");
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['attempts'];
    }
    $stmt->close();
    return 0;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $faculty_id = trim($_POST['faculty_id']);
    $password_input = $_POST['password'];
    
    // Validate faculty ID format (exactly 4 digits)
    if (!preg_match('/^\d{4}$/', $faculty_id)) {
        $error = "Faculty ID must be exactly 4 digits!";
    } else {
        // Check if user is locked out
        if (isUserLockedOut($conn, $faculty_id)) {
            $remaining_time = getRemainingLockoutTime($conn, $faculty_id);
            $remaining_minutes = ceil($remaining_time / 60);
            $error = "Too many failed login attempts. Please wait $remaining_minutes minutes before trying again.";
        } else {
            try {
                $stmt = $conn->prepare("SELECT ul.*, fp.first_name, fp.middle_name, fp.last_name 
                                       FROM user_login ul 
                                       LEFT JOIN faculty_profiles fp ON ul.faculty_id = fp.faculty_id 
                                       WHERE ul.faculty_id = ? AND ul.is_active = TRUE");
                $stmt->bind_param("s", $faculty_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $faculty = $result->fetch_assoc();
                
                if ($faculty) {
                    // Debug: Show what we're comparing
                    error_log("Login attempt - Faculty ID: $faculty_id");
                    error_log("Stored hash: " . $faculty['password']);
                    error_log("Input password: $password_input");
                    
                    // Verify password
                    if (password_verify($password_input, $faculty['password'])) {
                        // Reset login attempts on successful login
                        resetFailedAttempts($conn, $faculty_id);
                        
                        // Set ALL session variables needed by dashboard
                        $_SESSION['faculty_id'] = $faculty['faculty_id'];
                        $_SESSION['first_name'] = $faculty['first_name'] ?? '';
                        $_SESSION['middle_name'] = $faculty['middle_name'] ?? '';
                        $_SESSION['last_name'] = $faculty['last_name'] ?? '';
                        $_SESSION['department'] = $faculty['department'];
                        $_SESSION['role'] = $faculty['role'];
                        $_SESSION['email'] = $faculty['email'];
                        
                        // Log login activity
                        error_log("User {$faculty['faculty_id']} ({$faculty['role']}) logged in successfully");
                        
                        $stmt->close();
                        $conn->close();
                        
                        header('Location: Dashboard.php');
                        exit();
                    } else {
                        // Increment failed attempts
                        $attempts = incrementFailedAttempts($conn, $faculty_id);
                        
                        // Check if we've reached the limit
                        if ($attempts >= 3) {
                            $remaining_time = getRemainingLockoutTime($conn, $faculty_id);
                            $remaining_minutes = ceil($remaining_time / 60);
                            $error = "Too many failed login attempts. Please wait $remaining_minutes minutes before trying again.";
                            error_log("Account locked for faculty ID: $faculty_id after 3 failed attempts");
                        } else {
                            $remaining_attempts = 3 - $attempts;
                            $error = "Invalid password! $remaining_attempts attempts remaining.";
                            error_log("Password verification failed for faculty ID: $faculty_id. Attempt: $attempts");
                        }
                    }
                } else {
                    // Faculty ID not found
                    $remaining_attempts = 3 - getFailedAttempts($conn, $faculty_id);
                    if ($remaining_attempts > 0) {
                        $error = "Faculty ID not found or account inactive! $remaining_attempts attempts remaining.";
                    } else {
                        $remaining_time = getRemainingLockoutTime($conn, $faculty_id);
                        $remaining_minutes = ceil($remaining_time / 60);
                        $error = "Too many failed login attempts. Please wait $remaining_minutes minutes before trying again.";
                    }
                    error_log("Faculty ID not found: $faculty_id");
                }
                
                $stmt->close();
                
            } catch(Exception $e) {
                $error = "Database error: " . $e->getMessage();
                error_log("Login error: " . $e->getMessage());
            }
        }
    }
}

// Get lockout status for display (if faculty ID was submitted)
$display_lockout = false;
$remaining_seconds = 0;
if (isset($_POST['faculty_id']) && preg_match('/^\d{4}$/', $_POST['faculty_id'])) {
    $submitted_faculty_id = trim($_POST['faculty_id']);
    if (isUserLockedOut($conn, $submitted_faculty_id)) {
        $display_lockout = true;
        $remaining_seconds = getRemainingLockoutTime($conn, $submitted_faculty_id);
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Login - CvSU Portal</title>
    <link rel="stylesheet" href="index.css">
    <style>
        .input-hint {
            font-size: 12px;
            color: #6c757d;
            margin-top: 5px;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        .message.warning {
            background: #fff3cd;
            color: #856404;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #ffeaa7;
        }
        .attempts-info {
            font-size: 12px;
            color: #dc3545;
            margin-top: 5px;
            font-weight: bold;
        }
        .lockout-info {
            background: #f8d7da;
            color: #721c24;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            text-align: center;
            font-weight: bold;
        }
        .form-disabled {
            opacity: 0.6;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <div class="cvsu-container">
        <div class="cvsu-header">
            <div class="cvsu-logo"></div>
            <h1 class="cvsu-title">Faculty Portal</h1>
            <p class="cvsu-subtitle">Cavite State University</p>
        </div>
        
        <div class="cvsu-body">
            <?php if (!empty($error)): ?>
                <div class="message <?php echo strpos($error, 'wait') !== false ? 'warning' : 'error'; ?>">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($display_lockout && $remaining_seconds > 0): ?>
                <div class="lockout-info">
                    Account temporarily locked<br>
                    Time remaining: <span id="countdown"><?php echo $remaining_seconds; ?></span> seconds
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm" <?php echo ($display_lockout) ? 'class="form-disabled"' : ''; ?>>
                <div class="form-group">
                    <label for="faculty_id" class="form-label">Faculty ID</label>
                    <input type="text" id="faculty_id" name="faculty_id" class="form-input" required 
                           placeholder="Enter your 4-digit faculty ID"
                           pattern="\d{4}" 
                           title="Faculty ID must be exactly 4 digits"
                           maxlength="4"
                           value="<?php echo isset($_POST['faculty_id']) ? htmlspecialchars($_POST['faculty_id']) : ''; ?>"
                           <?php echo ($display_lockout) ? 'disabled' : ''; ?>>
                    <div class="input-hint">Must be exactly 4 digits (e.g., 1001, 2001)</div>
                </div>
                
                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" id="password" name="password" class="form-input" required 
                           placeholder="Enter your password"
                           <?php echo ($display_lockout) ? 'disabled' : ''; ?>>
                </div>
                
                <button type="submit" class="btn btn-primary" 
                    <?php echo ($display_lockout) ? 'disabled' : ''; ?>>
                    Login to Portal
                </button>
            </form>
            
            <div class="back-link">
                <a href="#" class="frp-link" onclick="switchToForgotPassword()"><i class="fas fa-key"></i> Forgot Password?</a>
            </div>
        </div>
    </div>

    <script>
        function switchToForgotPassword() {
            window.location.href = 'forgotpassword.php';
        }
        
        // Client-side validation to ensure only numbers are entered
        document.getElementById('faculty_id').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
        
        // Auto-focus on faculty ID field if not locked out
        <?php if (!$display_lockout): ?>
            document.getElementById('faculty_id').focus();
        <?php endif; ?>
        
        // Countdown timer for lockout
        <?php if ($display_lockout && $remaining_seconds > 0): ?>
            let countdownElement = document.getElementById('countdown');
            let remainingTime = <?php echo $remaining_seconds; ?>;
            
            function updateCountdown() {
                if (remainingTime <= 0) {
                    countdownElement.textContent = '0';
                    // Enable form and reload
                    document.getElementById('loginForm').classList.remove('form-disabled');
                    document.getElementById('faculty_id').disabled = false;
                    document.getElementById('password').disabled = false;
                    document.querySelector('.btn-primary').disabled = false;
                    return;
                }
                
                countdownElement.textContent = remainingTime;
                remainingTime--;
                setTimeout(updateCountdown, 1000);
            }
            
            updateCountdown();
        <?php endif; ?>
    </script>
</body>
</html>