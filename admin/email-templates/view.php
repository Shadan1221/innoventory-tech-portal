<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT * FROM email_templates WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$template = $stmt->fetch();

if (!$template) redirect('admin/email-templates/list.php');

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>View Email Template</h1>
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
        <label style="display: block; color: gray; font-size: 12px; text-transform: uppercase; font-weight: 600; margin-bottom: 15px;">Email Body Preview</label>
        <div style="border: 1px solid var(--border-color); padding: 30px; border-radius: 8px; background: white; min-height: 300px;">
            <?php echo $template['body']; ?>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
