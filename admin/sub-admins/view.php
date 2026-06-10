<?php
/**
 * admin/sub-admins/view.php
 */
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/sub-admins/list.php');

$stmt = $pdo->prepare("SELECT sa.*, u.username, u.created_at as user_created_at 
                       FROM sub_admins sa 
                       JOIN users u ON sa.user_id = u.id 
                       WHERE sa.id = ? AND sa.is_deleted = 0");
$stmt->execute([$id]);
$sa = $stmt->fetch();

if (!$sa) redirect('admin/sub-admins/list.php');

// Fetch files
$stmt = $pdo->prepare("SELECT * FROM sub_admin_files WHERE sub_admin_id = ? ORDER BY created_at DESC");
$stmt->execute([$id]);
$files = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Sub-Admin Detail: <?php echo sanitize($sa['name']); ?></h1>
    <div style="display: flex; gap: 10px;">
        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-primary" style="text-decoration: none;">Edit Profile</a>
        <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
    <div>
        <div class="widget-card">
            <h3><i class="fas fa-user"></i> Personal Information</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <p><strong>Full Name:</strong><br><?php echo sanitize($sa['name']); ?></p>
                <p><strong>Email Address:</strong><br><?php echo sanitize($sa['email']); ?></p>
                <p><strong>Onboarding Date:</strong><br><?php echo date('d-M-Y', strtotime($sa['onboarding_date'])); ?></p>
                <p><strong>Term of Work:</strong><br><?php echo $sa['term_of_work']; ?></p>
                <p><strong>PAN Number:</strong><br><?php echo $sa['pan_number'] ?: '-'; ?></p>
                <p><strong>Username:</strong><br><?php echo sanitize($sa['username']); ?></p>
            </div>
            <div style="margin-top: 15px;">
                <p><strong>Address:</strong><br>
                    <span class="truncated-address" title="Hover to see full address">
                        <?php echo nl2br(sanitize($sa['address'])); ?>
                    </span>
                </p>
                <p><strong>Location:</strong><br><?php echo sanitize($sa['city'] . ', ' . $sa['state'] . ', ' . $sa['country']); ?></p>
            </div>
        </div>

        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-file-alt"></i> Documents & Files</h3>
            <div style="display: grid; grid-template-columns: 1fr; gap: 10px;">
                <?php if (empty($files)): ?>
                    <p style="color: gray;">No documents uploaded.</p>
                <?php else: ?>
                    <?php foreach ($files as $f): ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px; background: #f8fafc; border-radius: 8px;">
                            <div>
                                <span style="font-weight: 600; font-size: 14px;"><?php echo $f['file_type']; ?></span><br>
                                <span style="font-size: 13px; color: #64748b;"><?php echo $f['original_name']; ?></span>
                            </div>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="btn btn-secondary" style="padding: 5px 15px; font-size: 12px; text-decoration: none;">Download</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="widget-card">
            <h3>Account Statistics</h3>
            <p><strong>Created On:</strong><br><?php echo date('d-M-Y H:i', strtotime($sa['user_created_at'])); ?></p>
        </div>
        
        <div class="widget-card" style="margin-top: 20px; border-left: 4px solid #ef4444;">
            <h3 style="color: #ef4444;">Danger Zone</h3>
            <p style="font-size: 13px; color: #64748b; margin-bottom: 15px;">Deleting a sub-admin will revoke their access immediately. Their data will be archived.</p>
            <button class="btn btn-secondary" style="width: 100%; border-color: #ef4444; color: #ef4444;" onclick="if(confirm('Are you sure you want to delete this sub-admin?')) window.location.href='delete.php?id=<?php echo $id; ?>'">Delete Sub-Admin</button>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
