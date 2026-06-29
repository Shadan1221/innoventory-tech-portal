<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure the user is actually logged in
if (!isset($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($new_password) || empty($confirm_password)) {
        $error = 'Both password fields are required.';
    } elseif (strlen($new_password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'New password and confirm password do not match.';
    } else {
        try {
            // Update password hash and clear password_change_required flag
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, password_change_required = 0 WHERE id = ?");
            $stmt->execute([$password_hash, $_SESSION['user_id']]);

            $_SESSION['password_change_required'] = 0;
            
            // Redirect to dashboard based on role
            $role = $_SESSION['role'] ?? '';
            set_flash('success', 'Your password has been successfully updated.');
            if ($role === 'admin' || $role === 'sub-admin') {
                redirect('admin/dashboard.php');
            } elseif ($role === 'vendor') {
                redirect('vendor/dashboard.php');
            } else {
                redirect('client/dashboard.php');
            }
        } catch (Exception $e) {
            error_log("Password Change Error: " . $e->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - <?php echo SITE_NAME; ?></title>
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
        
        <h1 class="login-title">Change Password</h1>
        <p style="text-align: center; color: var(--text-color); margin-bottom: 25px; font-size: 14px;">
            For security reasons, you must set a new password before you can access your account.
        </p>
        
        <?php if ($error): ?>
            <div class="text-danger" style="margin-bottom: 20px; text-align: center; font-size: 14px;"><?php echo $error; ?></div>
        <?php endif; ?>

        <form action="change_password.php" method="POST">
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
                <label for="show-passwords">Show Passwords</label>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;">Update Password</button>
        </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const showPassword = document.getElementById('show-passwords');
        const newPass = document.getElementById('new_password');
        const confirmPass = document.getElementById('confirm_password');

        if (showPassword) {
            showPassword.addEventListener('change', function() {
                const type = this.checked ? 'text' : 'password';
                newPass.type = type;
                confirmPass.type = type;
            });
        }
    });
    </script>
</body>
</html>
