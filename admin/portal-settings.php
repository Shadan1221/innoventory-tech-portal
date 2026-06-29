<?php
require_once '../includes/auth.php';
require_admin();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Initialize tables if they don't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `fer_statuses` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `status_name` VARCHAR(100) NOT NULL UNIQUE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `hearing_statuses` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `status_name` VARCHAR(100) NOT NULL UNIQUE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `scope_options` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `scope_name` VARCHAR(100) NOT NULL UNIQUE
    )");

    // Seed default FER statuses
    if ($pdo->query("SELECT COUNT(*) FROM fer_statuses")->fetchColumn() == 0) {
        $default_fers = ['FER Received', 'FER Response Ready', 'FER Sent to Client', 'FER Sent to Vendor', 'FER Filed'];
        $stmt = $pdo->prepare("INSERT INTO fer_statuses (status_name) VALUES (?)");
        foreach ($default_fers as $s) $stmt->execute([$s]);
    }

    // Seed default Hearing statuses
    if ($pdo->query("SELECT COUNT(*) FROM hearing_statuses")->fetchColumn() == 0) {
        $default_hearings = ['Hearing Notice Received', 'Hearing Scheduled', 'Hearing Sent to Client', 'Hearing Sent to Vendor', 'Hearing Completed'];
        $stmt = $pdo->prepare("INSERT INTO hearing_statuses (status_name) VALUES (?)");
        foreach ($default_hearings as $s) $stmt->execute([$s]);
    }

    // Seed default Scopes
    if ($pdo->query("SELECT COUNT(*) FROM scope_options")->fetchColumn() == 0) {
        $default_scopes = ['Patent Filing', 'FER Response', 'Hearing', 'Drafting', 'Prior Art Search', 'Consultation'];
        $stmt = $pdo->prepare("INSERT INTO scope_options (scope_name) VALUES (?)");
        foreach ($default_scopes as $s) $stmt->execute([$s]);
    }

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $action = $_POST['action'];
        $type = $_POST['type'] ?? '';
        
        $table_map = [
            'fer' => 'fer_statuses',
            'hearing' => 'hearing_statuses',
            'scope' => 'scope_options'
        ];
        
        $col_map = [
            'fer' => 'status_name',
            'hearing' => 'status_name',
            'scope' => 'scope_name'
        ];

        if (array_key_exists($type, $table_map)) {
            $table = $table_map[$type];
            $col = $col_map[$type];

            if ($action === 'add') {
                $val = trim($_POST['item_name'] ?? '');
                if ($val) {
                    $stmt = $pdo->prepare("INSERT IGNORE INTO $table ($col) VALUES (?)");
                    $stmt->execute([$val]);
                    $success = "Item added successfully.";
                }
            } elseif ($action === 'edit') {
                $id = (int)($_POST['item_id'] ?? 0);
                $val = trim($_POST['item_name'] ?? '');
                if ($id && $val) {
                    $stmt = $pdo->prepare("UPDATE $table SET $col = ? WHERE id = ?");
                    $stmt->execute([$val, $id]);
                    $success = "Item updated successfully.";
                }
            } elseif ($action === 'delete') {
                $id = (int)($_POST['item_id'] ?? 0);
                if ($id) {
                    $stmt = $pdo->prepare("DELETE FROM $table WHERE id = ?");
                    $stmt->execute([$id]);
                    $success = "Item deleted successfully.";
                }
            }
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

// Fetch lists
$fer_list = $pdo->query("SELECT * FROM fer_statuses ORDER BY id ASC")->fetchAll();
$hearing_list = $pdo->query("SELECT * FROM hearing_statuses ORDER BY id ASC")->fetchAll();
$scope_list = $pdo->query("SELECT * FROM scope_options ORDER BY id ASC")->fetchAll();

require_once '../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
    <div>
        <h1>Portal Settings</h1>
        <div style="font-size: 0.9em; color: gray;">Manage global configuration values like FER statuses, Hearing statuses, and Scope options.</div>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success" style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $success; ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<div class="tabs-wrapper" style="display: flex; gap: 10px; margin-bottom: 25px; border-bottom: 1px solid var(--border-color); padding-bottom: 1px;">
    <button type="button" class="tab-btn active" data-tab="scope" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--primary-blue); border-bottom: 3px solid var(--primary-blue); cursor: pointer; transition: all 0.2s;">
        Scope Options
    </button>
    <button type="button" class="tab-btn" data-tab="fer" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--text-color); border-bottom: 3px solid transparent; cursor: pointer; transition: all 0.2s; opacity: 0.7;">
        FER Statuses
    </button>
    <button type="button" class="tab-btn" data-tab="hearing" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--text-color); border-bottom: 3px solid transparent; cursor: pointer; transition: all 0.2s; opacity: 0.7;">
        Hearing Statuses
    </button>
</div>

<style>
    .settings-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; background: var(--card-bg); border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
    .settings-table th, .settings-table td { padding: 12px 15px; border-bottom: 1px solid var(--border-color); text-align: left; }
    .settings-table th { background: #1a3c6e; color: white; font-weight: 600; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; }
    .settings-table tr:last-child td { border-bottom: none; }
</style>

<?php 
function render_settings_tab($id, $type, $title, $items, $col_name) { 
    $display = ($type === 'scope') ? 'block' : 'none';
?>
<div id="tab-<?php echo $id; ?>" class="tab-content-panel" style="display: <?php echo $display; ?>;">
    <div style="background: var(--card-bg); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color); margin-bottom: 20px;">
        <h3 style="margin-top: 0; margin-bottom: 15px; color: var(--text-color);">Add New <?php echo $title; ?></h3>
        <form method="POST" style="display: flex; gap: 15px; align-items: flex-end;">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="type" value="<?php echo $type; ?>">
            <div style="flex: 1; max-width: 300px;">
                <label class="form-label" style="display: block; margin-bottom: 5px;">Name</label>
                <input type="text" name="item_name" class="form-input" required style="margin-bottom: 0;">
            </div>
            <button type="submit" class="btn btn-primary" style="background: #10b981; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: 600;">Add</button>
        </form>
    </div>

    <div class="table-container">
        <table class="settings-table">
            <thead>
                <tr>
                    <th style="width: 10%;">ID</th>
                    <th style="width: 60%;">Name</th>
                    <th style="width: 30%;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="3" style="text-align: center;">No items found.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td style="font-weight: bold;"><?php echo $item['id']; ?></td>
                            <td>
                                <form method="POST" style="display: flex; gap: 10px;">
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="type" value="<?php echo $type; ?>">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="text" name="item_name" class="form-input" value="<?php echo htmlspecialchars($item[$col_name]); ?>" required style="margin-bottom: 0; padding: 8px 12px;">
                            </td>
                            <td>
                                    <button type="submit" class="btn" style="background: #2563eb; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Save</button>
                                </form>
                                <form method="POST" style="display: inline-block; margin-left: 5px;" onsubmit="return confirm('Are you sure you want to delete this item?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="<?php echo $type; ?>">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <button type="submit" class="btn" style="background: #ef4444; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php } ?>

<?php render_settings_tab('scope', 'scope', 'Scope Option', $scope_list, 'scope_name'); ?>
<?php render_settings_tab('fer', 'fer', 'FER Status', $fer_list, 'status_name'); ?>
<?php render_settings_tab('hearing', 'hearing', 'Hearing Status', $hearing_list, 'status_name'); ?>

<script>
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.tab-btn').forEach(b => {
            b.classList.remove('active');
            b.style.borderBottomColor = 'transparent';
            b.style.opacity = '0.7';
        });
        
        this.classList.add('active');
        this.style.borderBottomColor = 'var(--primary-blue)';
        this.style.opacity = '1';
        
        document.querySelectorAll('.tab-content-panel').forEach(panel => {
            panel.style.display = 'none';
        });
        
        const target = this.getAttribute('data-tab');
        document.getElementById(`tab-${target}`).style.display = 'block';
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>
