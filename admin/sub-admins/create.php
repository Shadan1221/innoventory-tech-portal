<?php
/**
 * admin/sub-admins/create.php
 * SQL: 
 * CREATE TABLE IF NOT EXISTS `sub_admins` (
 *     `id` INT AUTO_INCREMENT PRIMARY KEY,
 *     `user_id` INT NOT NULL,
 *     `onboarding_date` DATE NOT NULL,
 *     `name` VARCHAR(255) NOT NULL,
 *     `email` VARCHAR(255) NOT NULL UNIQUE,
 *     `address` TEXT,
 *     `city` VARCHAR(100),
 *     `state` VARCHAR(100),
 *     `country` VARCHAR(100),
 *     `pan_number` VARCHAR(20),
 *     `term_of_work` ENUM('Full-time', 'Part-time', 'Contract', 'Internship') NOT NULL,
 *     `is_deleted` TINYINT(1) DEFAULT 0,
 *     `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 *     `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 *     FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
 * );
 */
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ensure_users_password_change_column($pdo);
        ensure_system_schema($pdo);
        $pdo->beginTransaction();

        $username = sanitize($_POST['username']);
        if (empty($username)) throw new Exception("Username is required.");
        $email = sanitize($_POST['email']);
        
        // Task 10 Polish: Domain Validation (Innoventory domain only)
        if (!preg_match('/@innoventory\.com$/i', $email)) {
             throw new Exception("Sub-admin email must be on the @innoventory.com domain.");
        }

        // Check if username/email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) throw new Exception("Username already exists.");

        $stmt = $pdo->prepare("SELECT id FROM sub_admins WHERE email = ? AND is_deleted = 0");
        $stmt->execute([$email]);
        if ($stmt->fetch()) throw new Exception("Email already registered to another sub-admin.");

        // Auto-generate password
        $plain_password = generate_random_password(12);
        $password_hash = password_hash($plain_password, PASSWORD_DEFAULT);
        
        // 1. Create User
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, password_change_required) VALUES (?, ?, 'sub-admin', 1)");
        $stmt->execute([$username, $password_hash]);
        $user_id = $pdo->lastInsertId();

        // 2. Create Sub-Admin
        $name = sanitize($_POST['name']);
        $onboarding_date = $_POST['onboarding_date'];
        $address = sanitize($_POST['address']);
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        $pan_number = sanitize($_POST['pan_number']);
        $term_of_work = $_POST['term_of_work'];

        $stmt = $pdo->prepare("INSERT INTO sub_admins (user_id, onboarding_date, name, email, address, city, state, country, pan_number, term_of_work) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $onboarding_date, $name, $email, $address, $city, $state, $country, $pan_number, $term_of_work]);
        $sub_admin_id = $pdo->lastInsertId();

        // 3. Handle File Uploads
        $file_fields = ['tds', 'nda', 'employment_agreement', 'pan_card', 'others'];
        $upload_paths = get_structured_upload_paths('sub-admin', (int)$user_id, 'documents');
        $upload_base = $upload_paths['absolute_dir'];

        foreach ($file_fields as $field) {
            if (isset($_FILES[$field]) && $_FILES[$field]['error'] === 0) {
                $name_orig = $_FILES[$field]['name'];
                $tmp_name = $_FILES[$field]['tmp_name'];
                $filename = build_unique_filename($upload_base, $name_orig);
                $target_path = $upload_base . $filename;
                $db_path = $upload_paths['relative_dir'] . $filename;
                
                if (move_uploaded_file($tmp_name, $target_path)) {
                    $type_label = ucwords(str_replace('_', ' ', $field));
                    $stmt = $pdo->prepare("INSERT INTO sub_admin_files (sub_admin_id, file_type, file_path, original_name) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$sub_admin_id, $type_label, $db_path, $name_orig]);
                }
            }
        }

        $pdo->commit();

        // 4. Send Welcome Email
        $subject = "Welcome to Innoventory Solutions - Sub-Admin Account Created";
        $login_link = BASE_URL . '/index.php';
        $message = "
            <h2>Welcome to the Team, $name</h2>
            <p>Your sub-admin account is ready. Use the credentials below to login:</p>
            <p><strong>Username:</strong> $username</p>
            <p><strong>Password:</strong> $plain_password</p>
            <p><a href='$login_link'>Login to Tech Portal</a></p>
            <p>For security, please change your password upon your first login.</p>
        ";
        $mail_sent = send_email($email, $subject, $message);

        if ($mail_sent) {
            $msg = 'The details and credentials have been sent to your mail ' . htmlspecialchars($email) . ' please check your mail.';
        } else {
            $msg = 'Sub-Admin onboarded successfully, but the email could not be sent. Username: ' . htmlspecialchars($username) . ' / Password: ' . htmlspecialchars($plain_password);
        }
        set_flash('success', $msg);
        redirect('admin/sub-admins/list.php?onboarded=1&msg=' . urlencode($msg));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Create Sub-Admin</h1>
    <a href="list.php" class="btn btn-secondary" style="background: var(--card-bg); color: var(--text-color); border: 1px solid var(--border-color); text-decoration: none; padding: 10px 20px; border-radius: 50px;">Back to List</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="create.php" method="POST" enctype="multipart/form-data" id="subAdminForm">
    <div class="widget-card">
        <h3>Section 1: Basic Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Full Name *</label>
                <input type="text" name="name" class="form-input" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required value="<?php echo htmlspecialchars($_POST['onboarding_date'] ?? date('Y-m-d')); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Address * (@innoventory.com only)</label>
                <input type="email" name="email" id="email" class="form-input" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-input" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">PAN Number</label>
                <input type="text" name="pan_number" class="form-input" value="<?php echo htmlspecialchars($_POST['pan_number'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Term of Work *</label>
                <select name="term_of_work" class="form-input" required>
                    <option value="" disabled <?php echo !isset($_POST['term_of_work']) ? 'selected' : ''; ?>>Select Term</option>
                    <?php foreach (['Full-time', 'Part-time', 'Contract', 'Internship'] as $term): ?>
                        <option value="<?php echo $term; ?>" <?php echo ($_POST['term_of_work'] ?? '') == $term ? 'selected' : ''; ?>><?php echo $term; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Address *</label>
            <textarea name="address" class="form-input" required rows="3"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
        </div>
        <?php echo render_location_selects($_POST['country'] ?? 'India', $_POST['state'] ?? '', $_POST['city'] ?? ''); ?>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section 2: Document Uploads</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">NDA *</label>
                <input type="file" name="nda" class="form-input" required>
            </div>
            <div class="form-group">
                <label class="form-label">Employment Agreement *</label>
                <input type="file" name="employment_agreement" class="form-input" required>
            </div>
            <div class="form-group">
                <label class="form-label">TDS Document</label>
                <input type="file" name="tds" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">PAN Card</label>
                <input type="file" name="pan_card" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Others</label>
                <input type="file" name="others" class="form-input">
            </div>
        </div>
    </div>

    <div style="margin: 30px 0;">
        <button type="submit" class="btn btn-primary" style="padding: 15px 60px;">Create Sub-Admin</button>
    </div>
</form>

<script>
document.getElementById('subAdminForm').addEventListener('submit', function(e) {
    const email = document.getElementById('email').value;
    if (!email.toLowerCase().endsWith('@innoventory.com')) {
        e.preventDefault();
        alert('Sub-admin must use Innoventory domain email (@innoventory.com)');
    }
});

// Uniqueness Checks
function checkUniqueness(input, fieldType) {
    const value = input.value;
    if (!value) return;

    let feedback = input.nextElementSibling;
    if (!feedback || !feedback.classList.contains('uniqueness-feedback')) {
        feedback = document.createElement('div');
        feedback.className = 'uniqueness-feedback';
        feedback.style.fontSize = '0.8rem';
        feedback.style.marginTop = '2px';
        input.parentNode.appendChild(feedback);
    }

    feedback.innerHTML = 'Checking...';
    
    // Using existing endpoints but specifying type=sub-admin if needed
    // Actually the endpoints check against the users table or sub_admins table correctly
    const endpoint = fieldType === 'email' ? '../clients/check-email.php' : '../clients/check-phone.php';
    // For sub-admins, we check email and username
    const checkUrl = fieldType === 'email' ? `../clients/check-email.php?email=${encodeURIComponent(value)}&type=sub-admin` : `../../check-username.php?username=${encodeURIComponent(value)}`;
    
    // Wait, let's just make it simple since I have check-email.php in clients
    fetch(checkUrl)
        .then(r => r.json())
        .then(data => {
            if (data.exists) {
                feedback.innerHTML = '<span style="color:red;">✗ Already registered</span>';
                input.setCustomValidity('Already in use.');
            } else {
                feedback.innerHTML = '<span style="color:green;">✓ Available</span>';
                input.setCustomValidity('');
            }
        });
}

document.getElementById('email').addEventListener('blur', function() {
    checkUniqueness(this, 'email');
});

document.getElementsByName('username')[0].addEventListener('blur', function() {
    // We need a check-username.php or use existing if any
    const input = this;
    const value = input.value;
    if (!value) return;
    
    fetch(`../../check-username.php?username=${encodeURIComponent(value)}`)
        .then(r => r.json())
        .then(data => {
            let feedback = input.nextElementSibling;
            if (!feedback || !feedback.classList.contains('uniqueness-feedback')) {
                feedback = document.createElement('div');
                feedback.className = 'uniqueness-feedback';
                feedback.style.fontSize = '0.8rem';
                feedback.style.marginTop = '2px';
                input.parentNode.appendChild(feedback);
            }
            if (data.exists) {
                feedback.innerHTML = '<span style="color:red;">✗ Username taken</span>';
                input.setCustomValidity('Username taken.');
            } else {
                feedback.innerHTML = '<span style="color:green;">✓ Available</span>';
                input.setCustomValidity('');
            }
        });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
