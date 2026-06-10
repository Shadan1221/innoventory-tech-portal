<?php
/**
 * admin/sub-admins/edit.php
 */
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/sub-admins/list.php');

$success = '';
$error = '';

/**
 * Server-side Uniqueness check helper for Sub-Admins
 */
function check_uniqueness_subadmin_edit($pdo, $email, $username, $exclude_subadmin_id, $exclude_user_id) {
    if (!empty($email)) {
        $stmt = $pdo->prepare("SELECT id FROM sub_admins WHERE email = ? AND id != ? AND is_deleted = 0");
        $stmt->execute([$email, $exclude_subadmin_id]);
        if ($stmt->fetch()) return "Email '$email' is already registered to another sub-admin.";
    }
    if (!empty($username)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $exclude_user_id]);
        if ($stmt->fetch()) return "Username '$username' is already taken.";
    }
    return null;
}

// Get Sub-Admin Data
$stmt = $pdo->prepare("SELECT sa.*, u.username FROM sub_admins sa JOIN users u ON sa.user_id = u.id WHERE sa.id = ? AND sa.is_deleted = 0");
$stmt->execute([$id]);
$sa = $stmt->fetch();
if (!$sa) redirect('admin/sub-admins/list.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        $email = sanitize($_POST['email']);
        $username = sanitize($_POST['username']);
        
        // Task 10 Polish: Domain Validation
        if (!preg_match('/@innoventory\.com$/i', $email)) {
            throw new Exception("Sub-admin email must be on the @innoventory.com domain.");
        }
        
        $unique_error = check_uniqueness_subadmin_edit($pdo, $email, $username, $id, $sa['user_id']);
        if ($unique_error) throw new Exception($unique_error);

        // Update User
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET username = ?, password_hash = ? WHERE id = ?");
            $stmt->execute([$username, $password, $sa['user_id']]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$username, $sa['user_id']]);
        }

        // Update Sub-Admin
        $name = sanitize($_POST['name']);
        $onboarding_date = $_POST['onboarding_date'];
        $address = sanitize($_POST['address']);
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        $pan_number = sanitize($_POST['pan_number']);
        $term_of_work = $_POST['term_of_work'];

        $stmt = $pdo->prepare("UPDATE sub_admins SET onboarding_date = ?, name = ?, email = ?, address = ?, city = ?, state = ?, country = ?, pan_number = ?, term_of_work = ? WHERE id = ?");
        $stmt->execute([$onboarding_date, $name, $email, $address, $city, $state, $country, $pan_number, $term_of_work, $id]);

        // Handle additional file uploads
        $file_fields = ['tds', 'nda', 'employment_agreement', 'pan_card', 'others'];
        $upload_paths = get_structured_upload_paths('sub-admin', (int)$sa['user_id'], 'documents');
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
                    $stmt->execute([$id, $type_label, $db_path, $name_orig]);
                }
            }
        }

        $pdo->commit();
        set_flash('success', 'Sub-Admin updated successfully.');
        redirect('admin/sub-admins/view.php?id=' . $id);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Fetch existing files
$stmt = $pdo->prepare("SELECT * FROM sub_admin_files WHERE sub_admin_id = ? ORDER BY created_at DESC");
$stmt->execute([$id]);
$existing_files = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Edit Sub-Admin: <?php echo sanitize($sa['name']); ?></h1>
    <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Cancel</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="edit.php?id=<?php echo $id; ?>" method="POST" enctype="multipart/form-data" id="subAdminForm">
    <div class="widget-card">
        <h3>Account Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-input" required value="<?php echo $sa['username']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Password (Leave blank to keep current)</label>
                <input type="password" name="password" class="form-input" placeholder="Enter new password">
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Personal Details</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Full Name *</label>
                <input type="text" name="name" class="form-input" required value="<?php echo sanitize($sa['name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Address * (@innoventory.com only)</label>
                <input type="email" name="email" id="email" class="form-input" required value="<?php echo sanitize($sa['email']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required value="<?php echo $sa['onboarding_date']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">PAN Number</label>
                <input type="text" name="pan_number" class="form-input" value="<?php echo $sa['pan_number']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Term of Work *</label>
                <select name="term_of_work" class="form-input" required>
                    <?php foreach (['Full-time', 'Part-time', 'Contract', 'Internship'] as $term): ?>
                        <option value="<?php echo $term; ?>" <?php echo $sa['term_of_work'] === $term ? 'selected' : ''; ?>><?php echo $term; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Address *</label>
            <textarea name="address" class="form-input" required rows="3"><?php echo sanitize($sa['address']); ?></textarea>
        </div>
        <?php echo render_location_selects($sa['country'], $sa['state'], $sa['city']); ?>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Document Management</h3>
        <p style="font-size: 13px; color: gray; margin-bottom: 15px;">Upload new versions of documents below. Existing files will be preserved.</p>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group"><label class="form-label">NDA</label><input type="file" name="nda" class="form-input"></div>
            <div class="form-group"><label class="form-label">Employment Agreement</label><input type="file" name="employment_agreement" class="form-input"></div>
            <div class="form-group"><label class="form-label">TDS Document</label><input type="file" name="tds" class="form-input"></div>
            <div class="form-group"><label class="form-label">PAN Card</label><input type="file" name="pan_card" class="form-input"></div>
            <div class="form-group"><label class="form-label">Others</label><input type="file" name="others" class="form-input"></div>
        </div>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 15px 60px;">Update Sub-Admin</button>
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
</script>

<?php require_once '../../includes/footer.php'; ?>
