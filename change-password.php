<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Validation
    if ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($new_password) < 8 || 
               !preg_match('/[A-Z]/', $new_password) || 
               !preg_match('/[a-z]/', $new_password) || 
               !preg_match('/[0-9]/', $new_password) || 
               !preg_match('/[!@#$%^&*()\-_=+]/', $new_password)) {
        $error = "Password must be at least 8 characters long and include an uppercase letter, a lowercase letter, a number, and a special character.";
    } else {
        try {
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, password_change_required = 0 WHERE id = ?");
            $stmt->execute([$password_hash, $_SESSION['user_id']]);

            // Transactional security mail for successful password update.
            send_password_changed_email_for_user($pdo, (int)$_SESSION['user_id'], (string)$_SESSION['role']);
            
            unset($_SESSION['force_password_change']);
            $success = "Password updated successfully.";
            
            // Redirect based on role
            $role = $_SESSION['role'];
            if ($role === 'admin' || $role === 'sub-admin') $redirect_url = 'admin/dashboard.php';
            elseif ($role === 'vendor') $redirect_url = 'vendor/dashboard.php';
            else $redirect_url = 'client/dashboard.php';
            
            set_flash('success', $success);
            redirect($redirect_url);
        } catch (Exception $e) {
            $error = "Error updating password: " . $e->getMessage();
        }
    }
}

// Minimal header logic for this page since it might be accessed before full dashboard access
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/css/style.css'); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
</head>
<body style="background: var(--bg-color); color: var(--text-color); font-family: 'Inter', sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0;">
    <div class="widget-card" style="max-width: 400px; width: 100%; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
        <h2 style="margin-top: 0; text-align: center; color: var(--primary-blue);">Change Password</h2>
        <p style="text-align: center; font-size: 14px; margin-bottom: 25px;">You must change your password to continue.</p>
        
        <?php if ($error): ?>
            <div style="background: #fee2e2; color: #991b1b; padding: 10px; border-radius: 4px; margin-bottom: 20px; font-size: 14px;"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label class="form-label">New Password</label>
                <input type="password" name="new_password" class="form-input" required autofocus>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm_password" class="form-input" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px;">Update Password</button>
        </form>
    </div>
</body>
</html>
