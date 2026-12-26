<?php
 include_once __DIR__ . '/config/config.php';

$message = '';
$error = '';
$show_otp_form = false;
$faculty_id = '';

ob_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['faculty_id']) && !isset($_POST['otp'])) {
        $faculty_id = trim($_POST['faculty_id']);
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM user_login WHERE faculty_id = ? AND is_active = TRUE");
            $stmt->execute([$faculty_id]);
            $faculty = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($faculty) {
                $otp = sprintf("%06d", random_int(1, 999999));
                $token = bin2hex(random_bytes(50));
                $otp_expires = date('Y-m-d H:i:s', time() + 600);
                $token_expires = date('Y-m-d H:i:s', time() + 3600);
                
                $pdo->prepare("DELETE FROM password_reset_tokens WHERE faculty_id = ?")->execute([$faculty_id]);
                
                $insert_stmt = $pdo->prepare("INSERT INTO password_reset_tokens (faculty_id, otp, token, otp_expires_at, expires_at, used) VALUES (?, ?, ?, ?, ?, 0)");
                $result = $insert_stmt->execute([$faculty_id, $otp, $token, $otp_expires, $token_expires]);
                
                if ($result) {
                    if (sendOTPEmail($faculty['email'], $faculty_id, $otp)) {
                        $message = "OTP has been sent to your registered email address!";
                        $show_otp_form = true;
                    } else {
                        $error = "Failed to send email. Please try again.";
                    }
                } else {
                    $error = "Failed to generate OTP. Please try again.";
                }
            } else {
                $error = "Faculty ID not found!";
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['otp'])) {
        $faculty_id = trim($_POST['faculty_id']);
        $otp = trim($_POST['otp']);
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM password_reset_tokens WHERE faculty_id = ? AND otp = ? AND used = 0");
            $stmt->execute([$faculty_id, $otp]);
            $token_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($token_data) {
                $current_time = date('Y-m-d H:i:s');
                if (strtotime($current_time) <= strtotime($token_data['otp_expires_at'])) {
                    ob_end_clean();
                    header("Location: reset_password.php?token=" . $token_data['token']);
                    exit();
                } else {
                    $error = "OTP has expired! Please request a new one.";
                    $show_otp_form = true;
                }
            } else {
                $error = "Invalid OTP! Please check and try again.";
                $show_otp_form = true;
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['resend_otp'])) {
        $faculty_id = trim($_POST['faculty_id']);
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM user_login WHERE faculty_id = ? AND is_active = TRUE");
            $stmt->execute([$faculty_id]);
            $faculty = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($faculty) {
                $otp = sprintf("%06d", random_int(1, 999999));
                $token = bin2hex(random_bytes(50));
                $otp_expires = date('Y-m-d H:i:s', time() + 600);
                $token_expires = date('Y-m-d H:i:s', time() + 3600);
                
                $update_stmt = $pdo->prepare("UPDATE password_reset_tokens SET otp = ?, token = ?, otp_expires_at = ?, expires_at = ?, used = 0 WHERE faculty_id = ?");
                $update_stmt->execute([$otp, $token, $otp_expires, $token_expires, $faculty_id]);
                
                if (sendOTPEmail($faculty['email'], $faculty_id, $otp)) {
                    $message = "New OTP has been sent to your email!";
                    $show_otp_form = true;
                } else {
                    $error = "Failed to resend OTP. Please try again.";
                }
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - CvSU Portal</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="otp.css">
</head>
<body>
    <div class="cvsu-container">
        <div class="cvsu-header">
            <div class="cvsu-logo">CvSU</div>
            <h1 class="cvsu-title">Password Recovery</h1>
            <p class="cvsu-subtitle">Secure OTP Verification</p>
        </div>
        
        <div class="cvsu-body">
            <?php if (!empty($message)): ?>
                <div class="message success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if (!$show_otp_form): ?>
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="faculty_id" class="form-label">Faculty ID</label>
                        <input type="text" id="faculty_id" name="faculty_id" class="form-input" value="<?php echo htmlspecialchars($faculty_id); ?>" required placeholder="Enter your faculty ID">
                    </div>
                    <button type="submit" class="btn btn-primary">Send OTP Verification</button>
                </form>
            <?php else: ?>
                <div class="otp-instructions">
                    <div class="icon">📧</div>
                    <h3>Check Your Email</h3>
                    <p>We've sent a 6-digit OTP to your registered email address.</p>
                </div>
                
                <form method="POST" action="" id="otpForm">
                    <input type="hidden" name="faculty_id" value="<?php echo htmlspecialchars($faculty_id); ?>">
                    <div class="form-group">
                        <label for="otp" class="form-label">Enter OTP Code</label>
                        <input type="text" id="otp" name="otp" class="form-input otp-input" maxlength="6" required pattern="[0-9]{6}" placeholder="000000" autofocus>
                    </div>
                    <div class="timer" id="timer">OTP valid for: 10:00</div>
                    <button type="submit" class="btn btn-success">Verify & Continue</button>
                </form>
                
                <div class="resend-option">
                    <form method="POST" action="">
                        <input type="hidden" name="faculty_id" value="<?php echo htmlspecialchars($faculty_id); ?>">
                        <input type="hidden" name="resend_otp" value="1">
                        <button type="submit" class="btn btn-secondary">Resend OTP</button>
                    </form>
                </div>
            <?php endif; ?>
            
            <div class="back-link">
                <a href="index.php">← Back to Login</a>
            </div>
        </div>
    </div>

    <?php if ($show_otp_form): ?>
    <script>
        let timeLeft = 600;
        
        function updateTimer() {
            const minutes = Math.floor(timeLeft / 60);
            const seconds = timeLeft % 60;
            document.getElementById('timer').innerHTML = 
                `<div class="countdown">${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}</div>`;
            
            if (timeLeft > 0) {
                timeLeft--;
                setTimeout(updateTimer, 1000);
            } else {
                document.getElementById('timer').innerHTML = '<div class="message error">OTP expired! Please request a new one.</div>';
            }
        }
        
        updateTimer();
        document.getElementById('otp').focus();
        
        // Auto-submit when OTP is complete
        document.getElementById('otp').addEventListener('input', function(e) {
            if (this.value.length === 6) {
                document.getElementById('otpForm').submit();
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>
<?php
ob_end_flush();
?>