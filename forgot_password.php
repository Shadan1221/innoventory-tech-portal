<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';
$success = '';

// Determine current step (default is 1)
$step = isset($_SESSION['forgot_step']) ? (int)$_SESSION['forgot_step'] : 1;

// Handle restarting/cancelling the flow
if (isset($_GET['action']) && $_GET['action'] === 'reset') {
    unset(
        $_SESSION['forgot_user_id'],
        $_SESSION['forgot_email'],
        $_SESSION['forgot_role'],
        $_SESSION['forgot_otp'],
        $_SESSION['forgot_otp_expiry'],
        $_SESSION['forgot_step'],
        $_SESSION['forgot_otp_sent_error']
    );
    redirect('forgot_password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_otp'])) {
        // STEP 1: Process username & role, find email, generate and send OTP
        $username = sanitize($_POST['username'] ?? '');
        $role = $_POST['role_preference'] ?? 'client';

        if (empty($username)) {
            $error = 'Username is required.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ? AND is_deleted = 0");
            $stmt->execute([$username, $role]);
            $user = $stmt->fetch();

            if (!$user) {
                // For security, don't explicitly say "user not found" to prevent user enumeration.
                // However, this is an internal portal, so let's be helpful but reasonably secure.
                $error = 'No matching user found with the selected role.';
            } else {
                $target_emails = get_otp_emails_by_user($pdo, (int)$user['id'], (string)$user['role']);
                $valid_emails = array_filter($target_emails, function($email) {
                    return filter_var($email, FILTER_VALIDATE_EMAIL);
                });
                
                if (empty($valid_emails)) {
                    $error = 'No valid contact email found for OTP delivery. Please contact the administrator.';
                } else {
                    $otp = generate_otp();
                    $_SESSION['forgot_user_id'] = $user['id'];
                    $_SESSION['forgot_email'] = implode(", ", array_map('mask_email', $valid_emails));
                    $_SESSION['forgot_role'] = $role;
                    $_SESSION['forgot_otp'] = $otp;
                    $_SESSION['forgot_otp_expiry'] = time() + 600; // 10 minutes
                    $_SESSION['forgot_step'] = 2;
                    
                    $all_sent = true;
                    foreach ($valid_emails as $target_email) {
                        $sent = send_otp_email($target_email, $otp, 'reset');
                        if (!$sent) $all_sent = false;
                    }
                    $_SESSION['forgot_otp_sent_error'] = !$all_sent;
                    
                    redirect('forgot_password.php');
                }
            }
        }
    } elseif (isset($_POST['verify_otp'])) {
        // STEP 2: Verify entered OTP
        $entered_otp = sanitize($_POST['otp'] ?? '');
        
        if (empty($entered_otp)) {
            $error = 'Please enter the OTP code.';
        } elseif (!isset($_SESSION['forgot_otp']) || time() > $_SESSION['forgot_otp_expiry']) {
            $error = 'OTP has expired. Please request a new one.';
        } elseif ($entered_otp !== $_SESSION['forgot_otp']) {
            $error = 'Invalid OTP. Please check the code and try again.';
        } else {
            $_SESSION['forgot_step'] = 3;
            redirect('forgot_password.php');
        }
    } elseif (isset($_POST['reset_password'])) {
        // STEP 3: Enter new password and update in database
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $user_id = $_SESSION['forgot_user_id'] ?? null;

        if (!$user_id) {
            $error = 'Session expired. Please restart the forgot password process.';
            $_SESSION['forgot_step'] = 1;
        } elseif (empty($new_password) || empty($confirm_password)) {
            $error = 'Both password fields are required.';
        } elseif (strlen($new_password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Reset password & clear the change forced flag since they are explicitly resetting it here.
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, password_change_required = 0 WHERE id = ?");
                $stmt->execute([$password_hash, $user_id]);

                // Clear session
                unset(
                    $_SESSION['forgot_user_id'],
                    $_SESSION['forgot_email'],
                    $_SESSION['forgot_role'],
                    $_SESSION['forgot_otp'],
                    $_SESSION['forgot_otp_expiry'],
                    $_SESSION['forgot_step'],
                    $_SESSION['forgot_otp_sent_error']
                );

                set_flash('success', 'Your password has been successfully updated. Please sign in.');
                redirect('index.php');
            } catch (Exception $e) {
                error_log("Password Reset Error: " . $e->getMessage());
                $error = 'Something went wrong. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/css/style.css'); ?>?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <script src="<?php echo asset('assets/js/theme.js'); ?>" defer></script>
</head>
<body class="login-container">
    <div class="theme-toggle-container">
        <button id="themeToggle" class="theme-toggle-btn">
            <svg class="theme-toggle-icon" viewBox="0 0 24 24"><path d="M20 15.31L23.31 12 20 8.69V4h-4.69L12 .69 8.69 4H4v4.69L.69 12 4 15.31V20h4.69L12 23.31 15.31 20H20v-4.69zM12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6 6 2.69 6 6-2.69 6-6 6z"/></svg>
        </button>
    </div>

    <div class="login-card">
        <div class="logo-container" style="text-align: center; margin-bottom: 20px;">
            <img src="logo/logo%20(dark).png" alt="Innoventory Solutions" class="logo-large logo-dark-theme" style="max-width: 200px; height: auto; margin: 0 auto;">
            <img src="logo/logo%20(light).png" alt="Innoventory Solutions" class="logo-large logo-light-theme" style="max-width: 200px; height: auto; margin: 0 auto;">
        </div>
        
        <h1 class="login-title">Forgot Password</h1>

        <?php if ($error): ?>
            <div class="text-danger" style="margin-bottom: 20px; text-align: center; font-size: 14px;"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <!-- STEP 1: Enter Username & Role -->
            <form action="forgot_password.php" method="POST" id="forgot-form-step1">
                <input type="hidden" name="role_preference" id="role_preference" value="admin">

                <div class="form-group" style="margin-bottom: 30px;">
                    <label class="form-label" style="text-align: center; margin-bottom: 15px;">My role is:</label>
                    <div class="role-dropdown" id="role-dropdown">
                        <div class="role-dropdown-trigger">
                            <div class="role-dropdown-selected">
                                <svg class="role-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                                <span>Admin</span>
                            </div>
                            <svg class="dropdown-arrow" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5H7z"/></svg>
                        </div>
                        <div class="role-dropdown-menu">
                            <div class="role-dropdown-item active" data-role="admin">
                                <svg class="role-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                                <span>Admin</span>
                            </div>
                            <div class="role-dropdown-item" data-role="sub-admin">
                                <svg class="role-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                                <span>Sub-Admin</span>
                            </div>
                            <div class="role-dropdown-item" data-role="vendor">
                                <svg class="role-icon" viewBox="0 0 24 24"><path d="M20 8h-3V4H3c-1.1 0-2 .9-2 2v11h2c0 1.66 1.34 3 3 3s3-1.34 3-3h6c0 1.66 1.34 3 3 3s3-1.34 3-3h2v-5l-3-4zM6 18.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm13.5-9l1.96 2.5H17V9.5h2.5zm-1.5 9c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/></svg>
                                <span>Vendor</span>
                            </div>
                            <div class="role-dropdown-item" data-role="client">
                                <svg class="role-icon" viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                                <span>Client</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 25px;">
                    <label class="form-label" id="username-label">Username</label>
                    <input type="text" name="username" class="form-input" placeholder="Enter your username" required autofocus>
                </div>

                <button type="submit" name="send_otp" class="btn btn-primary" style="width: 100%; margin-bottom: 15px;">Send OTP</button>
                <div style="text-align: center;">
                    <a href="index.php" style="color: var(--text-color); font-size: 14px; text-decoration: none;">Back to Sign In</a>
                </div>
            </form>

        <?php elseif ($step === 2): ?>
            <!-- STEP 2: Enter OTP -->
            <div style="text-align: center;">
                <p style="margin-bottom: 20px; color: var(--text-color); font-size: 14px;">
                    An OTP has been sent to your registered email: <br>
                    <strong style="color: var(--primary-color);"><?php echo htmlspecialchars(mask_email($_SESSION['forgot_email'])); ?></strong>
                </p>

                <?php if (isset($_SESSION['forgot_otp_sent_error']) && $_SESSION['forgot_otp_sent_error']): ?>
                    <div style="background-color: #fef3c7; color: #92400e; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 13px; border: 1px solid #fde68a; text-align: left;">
                        <strong>Notice:</strong> SMTP email delivery is not configured on this server. <br>
                        Local Dev OTP Fallback: <strong style="font-size: 15px; letter-spacing: 2px;"><?php echo $_SESSION['forgot_otp']; ?></strong>
                    </div>
                <?php endif; ?>

                <form action="forgot_password.php" method="POST">
                    <div class="form-group" style="margin-bottom: 25px;">
                        <label class="form-label">Enter 6-Digit OTP</label>
                        <input type="text" name="otp" class="form-input" style="text-align: center; letter-spacing: 5px; font-weight: bold;" required maxlength="6" autofocus>
                    </div>
                    
                    <button type="submit" name="verify_otp" class="btn btn-primary" style="width: 100%; margin-bottom: 15px;">Verify OTP</button>
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 14px;">
                        <a href="forgot_password.php?action=reset" style="color: var(--text-color); text-decoration: none;">Start Over</a>
                        <a href="forgot_password.php?action=reset" style="color: var(--primary-color); text-decoration: none; font-weight: 500;">Resend OTP</a>
                    </div>
                </form>
            </div>

        <?php elseif ($step === 3): ?>
            <!-- STEP 3: Change Password -->
            <form action="forgot_password.php" method="POST">
                <div class="form-group">
                    <label class="form-label">New Password</label>
                    <input type="password" name="new_password" id="new_password" class="form-input" placeholder="Min 8 characters" required minlength="8" autofocus>
                </div>
                
                <div class="form-group" style="margin-bottom: 25px;">
                    <label class="form-label">Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" class="form-input" placeholder="Re-enter password" required minlength="8">
                </div>

                <div class="show-password-container" style="margin-bottom: 25px;">
                    <input type="checkbox" id="show-passwords">
                    <label for="show-passwords" style="user-select: none;">Show Passwords</label>
                </div>

                <button type="submit" name="reset_password" class="btn btn-primary" style="width: 100%;">Reset Password</button>
            </form>
        <?php endif; ?>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Dropdown setup for Step 1
        const dropdown = document.getElementById('role-dropdown');
        if (dropdown) {
            const trigger = dropdown.querySelector('.role-dropdown-trigger');
            const items = dropdown.querySelectorAll('.role-dropdown-item');
            const rolePreference = document.getElementById('role_preference');
            const usernameLabel = document.getElementById('username-label');
            const selectedContainer = trigger.querySelector('.role-dropdown-selected');
            
            trigger.addEventListener('click', function() {
                dropdown.classList.toggle('open');
            });

            document.addEventListener('click', function(e) {
                if (!dropdown.contains(e.target)) {
                    dropdown.classList.remove('open');
                }
            });

            items.forEach(item => {
                item.addEventListener('click', function() {
                    const role = this.getAttribute('data-role');
                    const content = this.innerHTML;
                    
                    selectedContainer.innerHTML = content;
                    rolePreference.value = role;
                    
                    items.forEach(i => i.classList.remove('active'));
                    this.classList.add('active');
                    
                    if (role === 'admin' || role === 'sub-admin') {
                        usernameLabel.textContent = 'Admin Username';
                    } else if (role === 'vendor') {
                        usernameLabel.textContent = 'Primary Email ID';
                    } else {
                        usernameLabel.textContent = 'Username / Email';
                    }
                    
                    dropdown.classList.remove('open');
                });
            });
        }

        // Show/hide passwords
        const showPassword = document.getElementById('show-passwords');
        const newPass = document.getElementById('new_password');
        const confirmPass = document.getElementById('confirm_password');

        if (showPassword) {
            showPassword.addEventListener('change', function() {
                const type = this.checked ? 'text' : 'password';
                if (newPass) newPass.type = type;
                if (confirmPass) confirmPass.type = type;
            });
        }
    });
    </script>
</body>
</html>
<?php
// Simple helper to mask email address for security display
function mask_email($email) {
    if (!$email) return '';
    $parts = explode('@', $email);
    $name = $parts[0];
    $domain = $parts[1] ?? '';
    $len = strlen($name);
    if ($len <= 3) {
        $masked = str_repeat('*', $len);
    } else {
        $masked = substr($name, 0, 2) . str_repeat('*', $len - 4) . substr($name, -2);
    }
    return $masked . '@' . $domain;
}
?>
