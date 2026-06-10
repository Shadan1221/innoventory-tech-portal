<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$success = '';
$error = '';

$work_types = get_work_types($pdo);
$custom_suggestions = get_custom_suggestions($pdo, 'template_work_type');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $name = sanitize($_POST['name'] ?? '');
        $onboarding_date = $_POST['onboarding_date'] ?? date('Y-m-d');
        $work_type = $_POST['work_type'] ?? '';
        $work_type_other = ($work_type === 'Others') ? sanitize($_POST['work_type_other'] ?? '') : null;

        if (empty($name)) throw new Exception("Name is required.");
        if (!isset($_FILES['template_file']) || $_FILES['template_file']['error'] !== 0) {
            throw new Exception("Please upload a document template file.");
        }

        if ($work_type === 'Others' && !empty($work_type_other)) {
            save_custom_suggestion($pdo, 'template_work_type', $work_type_other);
        }

        // Handle File Upload
        $upload_dir = '../../uploads/templates/documents/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $orig_name = $_FILES['template_file']['name'];
        $filename = build_unique_filename($upload_dir, $orig_name, 'doc_tpl_');
        
        if (move_uploaded_file($_FILES['template_file']['tmp_name'], $upload_dir . $filename)) {
            $db_path = 'uploads/templates/documents/' . $filename;
            
            $stmt = $pdo->prepare("INSERT INTO document_templates (name, onboarding_date, work_type, work_type_other, file_path, original_name) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $onboarding_date, $work_type, $work_type_other, $db_path, $orig_name]);

            set_flash('success', 'Document template created successfully.');
            redirect('admin/document-templates/list.php');
        } else {
            throw new Exception("Failed to save the uploaded file.");
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Create Document Template</h1>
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
            <input type="text" name="name" class="form-input" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" placeholder="e.g. Service Agreement">
        </div>
        <div class="form-group">
            <label class="form-label">Onboarding Date</label>
            <input type="date" name="onboarding_date" class="form-input" value="<?php echo date('Y-m-d'); ?>" readonly style="background: #f1f5f9; cursor: not-allowed;">
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label class="form-label">Work Category</label>
            <select name="work_type" id="work_type" class="form-input" onchange="toggleOthers()">
                <option value="">Select Category</option>
                <?php foreach ($work_types as $wt): ?>
                    <option value="<?php echo $wt; ?>" <?php echo ($_POST['work_type'] ?? '') === $wt ? 'selected' : ''; ?>><?php echo $wt; ?></option>
                <?php endforeach; ?>
                <option value="Others" <?php echo ($_POST['work_type'] ?? '') === 'Others' ? 'selected' : ''; ?>>Others</option>
            </select>
        </div>
        <div class="form-group" id="others_group" style="display: <?php echo ($_POST['work_type'] ?? '') === 'Others' ? 'block' : 'none'; ?>;">
            <label class="form-label">Specify Other</label>
            <?php echo render_suggest_input('work_type_other', 'suggestion_list', $custom_suggestions, $_POST['work_type_other'] ?? '', 'Start typing custom value...'); ?>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label">Upload Template File *</label>
        <input type="file" name="template_file" class="form-input" required>
        <small style="color: gray;">Upload .pdf, .docx, .doc or image files.</small>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 12px 40px;">Create Template</button>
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
