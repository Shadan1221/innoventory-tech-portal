<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
session_start();

$error = '';
$show_otp = false;

if (is_logged_in() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'sub-admin') redirect('admin/dashboard.php');
    elseif ($_SESSION['role'] === 'vendor') redirect('vendor/dashboard.php');
    else redirect('client/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];

        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_deleted = 0");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (isset($user['login_disabled']) && (int)$user['login_disabled'] === 1) {
                $error = "Your account has been disabled, Please contact admin@innoventorysolutions.com, and get your account enabled";
            } else {
                $selected_role = $_POST['role_preference'];
                
                // SECURITY: Strict Role Validation
                if ($user['role'] !== $selected_role) {
                    $error = "Access Denied: Your account does not have " . ucfirst($selected_role) . " privileges.";
                } else {
                // SECURITY: OTP Mandatory for Every Login
                $_SESSION['pending_user'] = $user;
                $otp = generate_otp();
                $_SESSION['otp'] = $otp;
                $_SESSION['otp_expiry'] = time() + 600; // 10 mins

                // OTP should always go to the contact emails configured for it.
                $target_emails = get_otp_emails_by_user($pdo, (int)$user['id'], (string)$user['role']);
                $valid_emails = array_filter($target_emails, function($email) {
                    return filter_var($email, FILTER_VALIDATE_EMAIL);
                });
                
                if (empty($valid_emails)) {
                    $error = 'No valid contact email found for OTP delivery. Please contact admin.';
                    unset($_SESSION['pending_user'], $_SESSION['otp'], $_SESSION['otp_expiry']);
                } else {
                    $all_sent = true;
                    foreach ($valid_emails as $target_email) {
                        $sent = send_otp_email($target_email, $otp);
                        if (!$sent) $all_sent = false;
                    }
                    $_SESSION['otp_sent_error'] = !$all_sent;
                    $show_otp = true;
                }
            }
        }
    } else {
        $error = 'Invalid username or password.';
    }
    } elseif (isset($_POST['verify_otp'])) {
        $entered_otp = sanitize($_POST['otp']);
        if (isset($_SESSION['otp']) && $entered_otp === $_SESSION['otp'] && time() <= $_SESSION['otp_expiry']) {
            $user = $_SESSION['pending_user'];
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['password_change_required'] = (int)$user['password_change_required'];
            
            unset($_SESSION['pending_user']);
            unset($_SESSION['otp']);
            unset($_SESSION['otp_expiry']);

            if ($_SESSION['password_change_required'] === 1) {
                redirect('change_password.php');
            }

            if ($user['role'] === 'admin' || $user['role'] === 'sub-admin') redirect('admin/dashboard.php');
            if ($user['role'] === 'vendor') redirect('vendor/dashboard.php');
            redirect('client/dashboard.php');
        } else {
            $error = 'Invalid or expired OTP.';
            $show_otp = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in - <?php echo SITE_NAME; ?></title>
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
        
        <h1 class="login-title">Sign in</h1>

        <?php 
        $flash = get_flash();
        if ($flash): ?>
            <div class="<?php echo $flash['type'] === 'success' ? 'text-success' : 'text-danger'; ?>" style="margin-bottom: 20px; text-align: center; font-size: 14px; background: <?php echo $flash['type'] === 'success' ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)'; ?>; padding: 10px; border-radius: 6px; border: 1px solid <?php echo $flash['type'] === 'success' ? 'rgba(16, 185, 129, 0.2)' : 'rgba(239, 68, 68, 0.2)'; ?>; color: <?php echo $flash['type'] === 'success' ? '#10b981' : '#ef4444'; ?>;"><?php echo $flash['message']; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="text-danger" style="margin-bottom: 20px; text-align: center;"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if (!$show_otp): ?>
            <form action="index.php" method="POST" id="login-form">
                <input type="hidden" name="role_preference" id="role_preference" value="admin">
                
                <div class="form-group" style="margin-bottom: 30px;">
                    <label class="form-label" style="text-align: center; margin-bottom: 15px;">I am logging in as:</label>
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
                
                <div class="form-group">
                    <label class="form-label" id="username-label">Username</label>
                    <input type="text" name="username" class="form-input" placeholder="Enter your username" required autofocus>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" id="password-input" class="form-input" placeholder="••••••••" required>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <div class="show-password-container" style="margin-bottom: 0;">
                        <input type="checkbox" id="show-password">
                        <label for="show-password" style="user-select: none;">Show Password</label>
                    </div>
                    <a href="forgot_password.php" style="color: var(--primary-color); text-decoration: none; font-size: 14px; font-weight: 500;">Forgot Password?</a>
                </div>

                <button type="submit" name="login" class="btn btn-primary" style="width: 100%;">Sign in</button>
            </form>
        <?php else: ?>
            <div style="text-align: center;">
                <p style="margin-bottom: 25px; color: var(--text-color);">An OTP has been sent to your registered email. Please enter it below to continue.</p>
                <?php if (isset($_SESSION['otp_sent_error']) && $_SESSION['otp_sent_error']): ?>
                    <div style="background-color: #fef3c7; color: #92400e; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; border: 1px solid #fde68a; text-align: left;">
                        <strong>Notice:</strong> SMTP email delivery is not configured on this server. <br>
                        Local Dev OTP Fallback: <strong style="font-size: 16px; letter-spacing: 2px;"><?php echo $_SESSION['otp']; ?></strong>
                    </div>
                <?php endif; ?>
                <form action="index.php" method="POST">
                    <div class="form-group">
                        <label class="form-label">Enter OTP</label>
                        <input type="text" name="otp" class="form-input" style="text-align: center; letter-spacing: 5px; font-weight: bold;" required maxlength="6" autofocus>
                    </div>
                    <button type="submit" name="verify_otp" class="btn btn-primary" style="width: 100%;">Verify OTP</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const dropdown = document.getElementById('role-dropdown');
        const trigger = dropdown.querySelector('.role-dropdown-trigger');
        const items = dropdown.querySelectorAll('.role-dropdown-item');
        const rolePreference = document.getElementById('role_preference');
        const usernameLabel = document.getElementById('username-label');
        const selectedContainer = trigger.querySelector('.role-dropdown-selected');
        
        const showPassword = document.getElementById('show-password');
        const passwordInput = document.getElementById('password-input');

        // Toggle dropdown
        trigger.addEventListener('click', function() {
            dropdown.classList.toggle('open');
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!dropdown.contains(e.target)) {
                dropdown.classList.remove('open');
            }
        });

        // Handle item selection
        items.forEach(item => {
            item.addEventListener('click', function() {
                const role = this.getAttribute('data-role');
                const content = this.innerHTML;
                
                // Update trigger
                selectedContainer.innerHTML = content;
                rolePreference.value = role;
                
                // Update active state
                items.forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                
                // Dynamic label updates
                if (role === 'admin' || role === 'sub-admin') {
                    usernameLabel.textContent = 'Admin Username';
                } else if (role === 'vendor') {
                    usernameLabel.textContent = 'Primary Email ID';
                } else {
                    usernameLabel.textContent = 'Username / Email';
                }
                
                // Close dropdown
                dropdown.classList.remove('open');
            });
        });

        if (showPassword) {
            showPassword.addEventListener('change', function() {
                passwordInput.type = this.checked ? 'text' : 'password';
            });
        }
    });
    </script>
</body>
</html>
