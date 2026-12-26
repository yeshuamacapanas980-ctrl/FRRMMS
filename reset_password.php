<?php
include_once __DIR__ . '/config/config.php';

$error = '';
$success = '';
$valid_token = false;

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    try {
        // Fixed table name
        $stmt = $pdo->prepare("SELECT * FROM password_reset_tokens WHERE token = ? AND used = 0");
        $stmt->execute([$token]);
        $token_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($token_data) {
            $current_time = date('Y-m-d H:i:s');
            if (strtotime($current_time) <= strtotime($token_data['expires_at'])) {
                $valid_token = true;
                $faculty_id = $token_data['faculty_id'];
                
                if ($_SERVER['REQUEST_METHOD'] == 'POST') {
                    $new_password = $_POST['new_password'];
                    $confirm_password = $_POST['confirm_password'];
                    
                    if ($new_password === $confirm_password) {
                        if (strlen($new_password) >= 6) {
                            // Fixed password hashing
                            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                            
                            // Fixed field name
                            $update_stmt = $pdo->prepare("UPDATE user_login SET password = ? WHERE faculty_id = ?");
                            $update_stmt->execute([$hashed_password, $faculty_id]);
                            
                            // Fixed table name
                            $used_stmt = $pdo->prepare("UPDATE password_reset_tokens SET used = 1 WHERE token = ?");
                            $used_stmt->execute([$token]);
                            
                            $success = "Password reset successfully! You can now login with your new password.";
                            $valid_token = false;
                        } else {
                            $error = "Password must be at least 6 characters long!";
                        }
                    } else {
                        $error = "Passwords do not match!";
                    }
                }
            } else {
                $error = "Reset token has expired! Please request a new OTP.";
            }
        } else {
            $error = "Invalid or already used reset token! Please request a new OTP.";
        }
    } catch(PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
} else {
    $error = "No reset token provided!";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - CvSU Portal</title>
    <link rel="stylesheet" href="index.css">
    <style>
        .password-strength { margin-top: 5px; font-size: 12px; }
        .password-strength.weak { color: #dc3545; }
        .password-strength.medium { color: #ffc107; }
        .password-strength.strong { color: #28a745; }
    </style>
</head>
<body>
    <div class="cvsu-container">
        <div class="cvsu-header">
            <div class="cvsu-logo">CvSU</div>
            <h1 class="cvsu-title">Reset Password</h1>
            <p class="cvsu-subtitle">Create New Password</p>
        </div>
        
        <div class="cvsu-body">
            <?php if (!empty($success)): ?>
                <div class="message success"><?php echo $success; ?></div>
                <div class="back-link">
                    <a href="login.php" class="btn btn-primary" style="display: inline-block; width: auto; padding: 10px 30px;">Go to Login</a>
                </div>
            <?php elseif (!empty($error) && !$valid_token): ?>
                <div class="message error"><?php echo $error; ?></div>
                <div class="back-link">
                    <!-- Fixed redirect URL -->
                    <a href="forgotpassword.php">Request New OTP</a>
                </div>
            <?php else: ?>
                <?php if (!empty($error)): ?>
                    <div class="message error"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($valid_token): ?>
                    <form method="POST" action="">
                        <div class="form-group">
                            <label for="new_password" class="form-label">New Password</label>
                            <input type="password" id="new_password" name="new_password" class="form-input" required minlength="6" placeholder="Enter new password">
                            <div class="password-strength" id="passwordStrength"></div>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password" class="form-label">Confirm Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-input" required minlength="6" placeholder="Confirm new password">
                            <div class="password-strength" id="passwordMatch"></div>
                        </div>
                        
                        <button type="submit" class="btn btn-success">Reset Password</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            
            <div class="back-link">
                <a href="index.php">← Back to Login</a>
            </div>
        </div>
    </div>

    <script>
        function checkStrength() {
            const password = document.getElementById('new_password').value;
            const strength = document.getElementById('passwordStrength');
            
            if (password.length === 0) {
                strength.innerHTML = '';
                return;
            }
            
            let score = 0;
            if (password.length >= 6) score++;
            if (password.match(/[a-z]/)) score++;
            if (password.match(/[A-Z]/)) score++;
            if (password.match(/[0-9]/)) score++;
            if (password.match(/[^a-zA-Z0-9]/)) score++;
            
            let message = 'Weak';
            let className = 'weak';
            if (score >= 4) {
                message = 'Strong';
                className = 'strong';
            } else if (score >= 3) {
                message = 'Medium';
                className = 'medium';
            }
            
            strength.innerHTML = `<span class="${className}">Password strength: ${message}</span>`;
        }

        function checkMatch() {
            const password = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const match = document.getElementById('passwordMatch');
            
            if (confirmPassword === '') {
                match.innerHTML = '';
            } else if (password === confirmPassword) {
                match.innerHTML = '<span class="strong">✓ Passwords match</span>';
            } else {
                match.innerHTML = '<span class="weak">✗ Passwords do not match</span>';
            }
        }

        document.getElementById('new_password')?.addEventListener('input', checkStrength);
        document.getElementById('confirm_password')?.addEventListener('input', checkMatch);
    </script>
</body>
</html>