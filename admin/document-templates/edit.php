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

$success = '';
$error = '';

$work_types = get_work_types($pdo);
$custom_suggestions = get_custom_suggestions($pdo, 'template_work_type');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $name = sanitize($_POST['name'] ?? '');
        $work_type = $_POST['work_type'] ?? '';
        $work_type_other = ($work_type === 'Others') ? sanitize($_POST['work_type_other'] ?? '') : null;

        if (empty($name)) throw new Exception("Name is required.");

        if ($work_type === 'Others' && !empty($work_type_other)) {
            save_custom_suggestion($pdo, 'template_work_type', $work_type_other);
        }

        // Handle File Upload (Optional during Edit)
        if (isset($_FILES['template_file']) && $_FILES['template_file']['error'] === 0) {
            $upload_dir = '../../uploads/templates/documents/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

            $orig_name = $_FILES['template_file']['name'];
            $filename = build_unique_filename($upload_dir, $orig_name, 'doc_tpl_');
            
            if (move_uploaded_file($_FILES['template_file']['tmp_name'], $upload_dir . $filename)) {
                $db_path = 'uploads/templates/documents/' . $filename;
                
                // Update with new file
                $stmt = $pdo->prepare("UPDATE document_templates SET name = ?, work_type = ?, work_type_other = ?, file_path = ?, original_name = ? WHERE id = ?");
                $stmt->execute([$name, $work_type, $work_type_other, $db_path, $orig_name, $id]);
            } else {
                throw new Exception("Failed to save the uploaded file.");
            }
        } else {
            // Update without changing file
            $stmt = $pdo->prepare("UPDATE document_templates SET name = ?, work_type = ?, work_type_other = ? WHERE id = ?");
            $stmt->execute([$name, $work_type, $work_type_other, $id]);
        }

        set_flash('success', 'Document template updated successfully.');
        redirect('admin/document-templates/list.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Edit Document Template</h1>
    <a href="list.php" class="btn btn-secondary" style="text-decoration: none;">Back to List</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #b91c1c; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <?php echo $error; ?>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="widget-card">
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label class="form-label">Template Name *</label>
            <input type="text" name="name" class="form-input" required value="<?php echo htmlspecialchars($template['name']); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Onboarding Date (Not Editable)</label>
            <input type="date" class="form-input" value="<?php echo $template['onboarding_date']; ?>" disabled style="background: #f1f5f9; cursor: not-allowed;">
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label class="form-label">Work Category</label>
            <select name="work_type" id="work_type" class="form-input" onchange="toggleOthers()">
                <option value="">Select Category</option>
                <?php foreach ($work_types as $wt): ?>
                    <option value="<?php echo $wt; ?>" <?php echo $template['work_type'] === $wt ? 'selected' : ''; ?>><?php echo $wt; ?></option>
                <?php endforeach; ?>
                <option value="Others" <?php echo $template['work_type'] === 'Others' ? 'selected' : ''; ?>>Others</option>
            </select>
        </div>
        <div class="form-group" id="others_group" style="display: <?php echo $template['work_type'] === 'Others' ? 'block' : 'none'; ?>;">
            <label class="form-label">Specify Other</label>
            <?php echo render_suggest_input('work_type_other', 'suggestion_list', $custom_suggestions, $template['work_type_other'] ?? '', 'Start typing custom value...'); ?>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label">Upload New Template File (Optional)</label>
        <div style="margin-bottom: 8px; font-size: 13px; color: gray;">
            Current file: <a href="<?php echo asset($template['file_path']); ?>" target="_blank" style="color: var(--primary-blue);"><?php echo $template['original_name']; ?></a>
        </div>
        <input type="file" name="template_file" class="form-input">
        <small style="color: gray;">Leave empty to keep existing file.</small>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 12px 40px;">Update Template</button>
    </div>
</form>

<script>
function toggleOthers() {
    const wt = document.getElementById('work_type').value;
    const group = document.getElementById('others_group');
    group.style.display = (wt === 'Others') ? 'block' : 'none';
}
</script>

<?php require_once '../../includes/footer.php'; ?>
