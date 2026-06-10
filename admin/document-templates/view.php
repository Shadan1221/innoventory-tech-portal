<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT * FROM document_templates WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$template = $stmt->fetch();

if (!$template) redirect('admin/document-templates/list.php');

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>View Document Template</h1>
    <div style="display: flex; gap: 10px;">
        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-primary" style="text-decoration: none;">Edit Template</a>
        <a href="list.php" class="btn btn-secondary" style="text-decoration: none;">Back to List</a>
    </div>
</div>

<div class="widget-card">
    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px; margin-bottom: 20px;">
        <div>
            <label style="display: block; color: gray; font-size: 12px; text-transform: uppercase; font-weight: 600;">Template Name</label>
            <div style="font-weight: 500; font-size: 16px;"><?php echo htmlspecialchars($template['name']); ?></div>
        </div>
        <div>
            <label style="display: block; color: gray; font-size: 12px; text-transform: uppercase; font-weight: 600;">Onboarding Date</label>
            <div style="font-weight: 500; font-size: 16px;"><?php echo date('d-M-Y', strtotime($template['onboarding_date'])); ?></div>
        </div>
        <div>
            <label style="display: block; color: gray; font-size: 12px; text-transform: uppercase; font-weight: 600;">Work Category</label>
            <div style="font-weight: 500; font-size: 16px;">
                <?php 
                    $cat = ($template['work_type'] === 'Others') ? $template['work_type_other'] : $template['work_type'];
                    echo $cat ?: 'N/A';
                ?>
            </div>
        </div>
    </div>

    <div>
        <label style="display: block; color: gray; font-size: 12px; text-transform: uppercase; font-weight: 600; margin-bottom: 15px;">Attached Template File</label>
        <div style="display: flex; align-items: center; gap: 20px; background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid var(--border-color);">
            <div style="width: 50px; height: 50px; background: #e2e8f0; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                <svg style="width: 24px; height: 24px; fill: #64748b;" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
            </div>
            <div>
                <div style="font-weight: 600; margin-bottom: 4px;"><?php echo $template['original_name']; ?></div>
                <div style="font-size: 12px; color: gray; margin-bottom: 10px;">Uploaded: <?php echo date('d-M-Y H:i', strtotime($template['created_at'])); ?></div>
                <a href="<?php echo asset($template['file_path']); ?>" download class="btn btn-primary" style="padding: 6px 16px; font-size: 13px; text-decoration: none;">Download Template</a>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
