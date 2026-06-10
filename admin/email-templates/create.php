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
        $body = $_POST['body'] ?? ''; // Body can contain HTML from editor

        if (empty($name)) throw new Exception("Name is required.");
        if (empty($body)) throw new Exception("Email body is required.");

        // Save custom suggestion if "Others" is used
        if ($work_type === 'Others' && !empty($work_type_other)) {
            save_custom_suggestion($pdo, 'template_work_type', $work_type_other);
        }

        $stmt = $pdo->prepare("INSERT INTO email_templates (name, onboarding_date, work_type, work_type_other, body) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $onboarding_date, $work_type, $work_type_other, $body]);

        set_flash('success', 'Email template created successfully.');
        redirect('admin/email-templates/list.php');
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Create Email Template</h1>
    <a href="list.php" class="btn btn-secondary" style="text-decoration: none;">Back to List</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #b91c1c; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <?php echo $error; ?>
    </div>
<?php endif; ?>

<form method="POST" class="widget-card">
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label class="form-label">Template Name *</label>
            <input type="text" name="name" class="form-input" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" placeholder="e.g. Welcome Email">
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

    <div class="form-group" style="margin-top: 10px;">
        <label class="form-label">Email Body *</label>
        <textarea name="body" id="template_editor" class="form-input" rows="15"><?php echo $_POST['body'] ?? ''; ?></textarea>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 12px 40px;">Create Template</button>
    </div>
</form>

<!-- CKEditor 5 CDN -->
<script src="https://cdn.ckeditor.com/ckeditor5/41.1.0/classic/ckeditor.js"></script>
<style>
    /* Ensure editor has decent height */
    .ck-editor__editable_inline {
        min-height: 400px;
    }
</style>
<script>
let editor;
ClassicEditor
    .create(document.querySelector('#template_editor'), {
        toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'insertTable', 'undo', 'redo'],
    })
    .then(newEditor => {
        editor = newEditor;
    })
    .catch(error => {
        console.error(error);
    });

function toggleOthers() {
    const wt = document.getElementById('work_type').value;
    const group = document.getElementById('others_group');
    group.style.display = (wt === 'Others') ? 'block' : 'none';
}
</script>

<?php require_once '../../includes/footer.php'; ?>
