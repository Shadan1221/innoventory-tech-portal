<?php
require_once '../includes/auth.php';
require_admin();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Handle AJAX Order Status Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_order_status') {
    header('Content-Type: application/json');
    try {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $new_status = sanitize($_POST['status'] ?? '');
        
        $stmt_stat = $pdo->query("SELECT status_name FROM custom_order_statuses ORDER BY id ASC");
        $valid_statuses = $stmt_stat->fetchAll(PDO::FETCH_COLUMN);
        if (empty($valid_statuses)) {
            $valid_statuses = ['Yet to start', 'Pending with client', 'Pending with Vendor', 'Blocked', 'Completed'];
        }
        if (!in_array($new_status, $valid_statuses, true)) {
            echo json_encode(['success' => false, 'error' => 'Invalid status value.']);
            exit;
        }
        
        // Fetch current status to see if it changed
        $stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
        $current_status = $stmt->fetchColumn();
        
        if ($current_status !== $new_status) {
            $pdo->beginTransaction();
            
            // Update order status
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $order_id]);
            
            // Insert into history
            $stmt = $pdo->prepare("INSERT INTO order_status_history (order_id, status, status_date, comment) VALUES (?, ?, ?, ?)");
            $stmt->execute([$order_id, $new_status, date('Y-m-d'), 'Status updated directly from Auth Control by Admin.']);
            
            $pdo->commit();
        }
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Initialize Table if not exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `authorization_controls` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `role` ENUM('vendor', 'client', 'sub-admin') NOT NULL,
        `section` VARCHAR(50) NOT NULL,
        `field_name` VARCHAR(100) NOT NULL,
        `label` VARCHAR(255) NOT NULL,
        `can_read` TINYINT(1) DEFAULT 1,
        `can_write` TINYINT(1) DEFAULT 1,
        `is_hidden` TINYINT(1) DEFAULT 0,
        UNIQUE KEY `role_section_field` (`role`, `section`, `field_name`)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `custom_order_statuses` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `status_name` VARCHAR(100) NOT NULL UNIQUE
    )");
    
    // Seed default statuses if table is empty
    $stmt = $pdo->query("SELECT COUNT(*) FROM custom_order_statuses");
    if ($stmt->fetchColumn() == 0) {
        $defaults = ['Yet to start', 'Pending with client', 'Pending with Vendor', 'Blocked', 'Completed'];
        $insert = $pdo->prepare("INSERT INTO custom_order_statuses (status_name) VALUES (?)");
        foreach ($defaults as $status) {
            $insert->execute([$status]);
        }
    }
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$success = '';
$error = '';

// Handle Status Management Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_status', 'edit_status', 'delete_status'])) {
    try {
        if ($_POST['action'] === 'add_status') {
            $new_status = trim($_POST['status_name'] ?? '');
            if ($new_status) {
                $stmt = $pdo->prepare("INSERT IGNORE INTO custom_order_statuses (status_name) VALUES (?)");
                $stmt->execute([$new_status]);
                $success = 'Status added successfully.';
            }
        } elseif ($_POST['action'] === 'edit_status') {
            $status_id = (int)($_POST['status_id'] ?? 0);
            $status_name = trim($_POST['status_name'] ?? '');
            if ($status_id && $status_name) {
                $stmt = $pdo->prepare("UPDATE custom_order_statuses SET status_name = ? WHERE id = ?");
                $stmt->execute([$status_name, $status_id]);
                $success = 'Status updated successfully.';
            }
        } elseif ($_POST['action'] === 'delete_status') {
            $status_id = (int)($_POST['status_id'] ?? 0);
            if ($status_id) {
                $stmt = $pdo->prepare("DELETE FROM custom_order_statuses WHERE id = ?");
                $stmt->execute([$status_id]);
                $success = 'Status removed successfully.';
            }
        }
    } catch (Exception $e) {
        $error = 'Error managing status: ' . $e->getMessage();
    }
}

// Define the order fields and labels
$order_fields = [
    'Section 1: Customer & Order Info' => [
        'order_onboarding_date' => 'Order Onboarding Date',
        'order_ref' => 'Order Reference Number',
        'friendly_name' => 'Friendly Name',
        'title' => 'Order Title',
        'client_id' => 'Customer (Client)',
        'order_documents' => 'Order Documents',
        'customer_invoice' => 'Customer Invoice',
    ],
    'Section 2: Work Details' => [
        'work_type' => 'Type of Work',
        'status' => 'Status',
        'status_date' => 'Status Date',
        'status_comment' => 'Status Comment',
        'expected_completion_date' => 'Expected Completion Date (Customer)',
        'expected_payment_date' => 'Expected Payment Date',
        'total_invoice_value' => 'Total Invoice Value',
        'gst_govt_fees' => 'GST + Govt Fees',
        'country' => 'Country',
        'order_image' => 'Order Image',
    ],
    'Order Description & Notes' => [
        'description' => 'Order Description',
        'notes' => 'Order Notes',
    ],
    'Instructions' => [
        'instructions_client' => 'Instructions from Client',
        'instructions_is' => 'Instructions from IS (Internal)',
        'instructions_vendor' => 'Instructions from Vendor',
    ],
    'Lifecycle & Status Tracking' => [
        'date_of_filing' => 'Date of Filing',
        'date_of_publish' => 'Date of Publish',
        'is_granted' => 'Is Granted?',
        'review_status' => 'Review Status',
    ],
    'PCT Information & Reminders' => [
        'pct_expiry_date' => 'PCT Expiry Date',
        'pct_reminder_preference' => 'Reminder Preference',
    ],
    'Additional Documents' => [
        'signed_form1' => 'Signed Form 1',
        'poa' => 'POA (Power of Attorney)',
    ],
    'Section 3: Vendor Allocation' => [
        'vendor_id' => 'Assigned Vendor',
        'vendor_onboarding_date' => 'Vendor Onboarding Date',
        'vendor_documents' => 'Vendor Documents',
        'vendor_invoice' => 'Vendor Invoice',
        'amount_to_pay_vendor' => 'Amount to be Paid to Vendor',
        'amount_paid_vendor' => 'Amount Paid to Vendor',
        'vendor_payment_expected_date' => 'Expected Date of Payment to Vendor',
        'vendor_expected_completion_date' => 'Expected Completion Date (Vendor)',
        'is_commission_eligible' => 'Commission Eligibility',
    ],
    'Section 4: Order Completion Details' => [
        'date_of_completion' => 'Date of Completion',
        'application_number' => 'Application / Diary Number',
        'date_filing_po' => 'Date of Filing at PO',
        'diary_date' => 'Diary Date',
        'lawyer_ref_number' => 'Lawyer Reference Number',
        'work_documents' => 'Work Documents',
    ]
];

$roles = [
    'vendor' => 'Vendor',
    'client' => 'Client',
    'sub-admin' => 'Sub-admin'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    try {
        $pdo->beginTransaction();
        
        // Reset all permissions for the sections we are handling
        // $pdo->exec("UPDATE authorization_controls SET can_read = 0, can_write = 0, is_hidden = 0 WHERE section = 'orders'");
        
        // Actually, it's better to process the submitted data
        $permissions = $_POST['perms'] ?? [];
        
        foreach ($roles as $role_key => $role_name) {
            foreach ($order_fields as $section_name => $fields) {
                foreach ($fields as $field_key => $field_label) {
                    $can_read = isset($permissions[$role_key][$field_key]['read']) ? 1 : 0;
                    $can_write = isset($permissions[$role_key][$field_key]['write']) ? 1 : 0;
                    $is_hidden = isset($permissions[$role_key][$field_key]['hide']) ? 1 : 0;
                    
                    $stmt = $pdo->prepare("INSERT INTO authorization_controls (role, section, field_name, label, can_read, can_write, is_hidden) 
                                           VALUES (?, 'orders', ?, ?, ?, ?, ?)
                                           ON DUPLICATE KEY UPDATE can_read = VALUES(can_read), can_write = VALUES(can_write), is_hidden = VALUES(is_hidden)");
                    $stmt->execute([$role_key, $field_key, $field_label, $can_read, $can_write, $is_hidden]);
                }
            }
        }
        
        $pdo->commit();
        $success = 'Permissions updated successfully.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Error saving permissions: ' . $e->getMessage();
    }
}

// Fetch current permissions
$current_perms = [];
$stmt = $pdo->query("SELECT * FROM authorization_controls WHERE section = 'orders'");
while ($row = $stmt->fetch()) {
    $current_perms[$row['role']][$row['field_name']] = [
        'read' => $row['can_read'],
        'write' => $row['can_write'],
        'hide' => $row['is_hidden']
    ];
}

// Fetch all custom statuses for the tabs
$stmt_stat = $pdo->query("SELECT id, status_name FROM custom_order_statuses ORDER BY id ASC");
$custom_statuses = $stmt_stat->fetchAll(PDO::FETCH_ASSOC);
if (empty($custom_statuses)) {
    // Fallback if somehow empty
    $custom_statuses = [
        ['id' => 1, 'status_name' => 'Yet to start'],
        ['id' => 2, 'status_name' => 'Pending with client'],
        ['id' => 3, 'status_name' => 'Pending with Vendor'],
        ['id' => 4, 'status_name' => 'Blocked'],
        ['id' => 5, 'status_name' => 'Completed']
    ];
}
$status_options_array = array_column($custom_statuses, 'status_name');

// Fetch all active orders for Order Status tab
$stmt = $pdo->query("SELECT o.id, o.order_ref, o.title, o.status, c.company_name as client_name 
                     FROM orders o 
                     LEFT JOIN clients c ON o.client_id = c.id 
                     WHERE o.is_deleted = 0 
                     ORDER BY o.created_at DESC");
$all_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once '../includes/header.php';
?>

<style>
    .auth-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; background: var(--card-bg); border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
    .auth-table th, .auth-table td { padding: 12px 15px; border-bottom: 1px solid var(--border-color); text-align: left; }
    .auth-table th { background: #1a3c6e; color: white; font-weight: 600; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; }
    .auth-table tr:last-child td { border-bottom: none; }
    .section-header { background: #f8fafc; font-weight: bold; color: #1e293b; }
    [data-theme="dark"] .section-header { background: #1e293b; color: #f8fafc; }
    
    .checkbox-group { display: flex; gap: 15px; }
    .checkbox-item { display: flex; align-items: center; gap: 5px; cursor: pointer; font-size: 13px; }
    .checkbox-item input { width: 16px; height: 16px; cursor: pointer; }
    
    .role-header { display: flex; align-items: center; gap: 10px; margin: 40px 0 20px 0; padding-bottom: 10px; border-bottom: 2px solid var(--primary-blue); color: var(--primary-blue); }
    .role-header h2 { margin: 0; font-size: 1.5em; }
    
    .btn-save { background: #2563eb; color: white; padding: 12px 30px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; transition: background 0.2s; }
    .btn-save:hover { background: #1d4ed8; }
</style>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
    <div>
        <h1>Authorization Control &amp; Order Status</h1>
        <div style="font-size: 0.9em; color: gray;">Control what each role can see/do or manage order statuses directly</div>
    </div>
    <button type="button" id="btnRestoreDefaults" class="btn btn-secondary" style="border: 1px solid var(--primary-blue); color: var(--primary-blue); padding: 10px 20px; font-size: 14px; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; background: transparent; border-radius: 4px; font-weight: 600; transition: all 0.2s;">
        <svg style="width: 16px; height: 16px; fill: currentColor;" viewBox="0 0 24 24"><path d="M12 6v3l4-4-4-4v3c-4.42 0-8 3.58-8 8 0 1.57.46 3.03 1.24 4.26L6.7 14.8c-.45-.83-.7-1.79-.7-2.8 0-3.31 2.69-6 6-6zm6.76 1.74L17.3 9.2c.44.84.7 1.79.7 2.8 0 3.31-2.69 6-6 6v-3l-4 4 4 4v-3c4.42 0 8-3.58 8-8 0-1.57-.46-3.03-1.24-4.26z"/></svg>
        Reset to Defaults
    </button>
</div>

<?php if ($success): ?>
    <div class="alert alert-success" style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $success; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<div class="tabs-wrapper" style="display: flex; gap: 10px; margin-bottom: 25px; border-bottom: 1px solid var(--border-color); padding-bottom: 1px;">
    <button type="button" class="tab-btn active" data-tab="permissions" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--primary-blue); border-bottom: 3px solid var(--primary-blue); cursor: pointer; transition: all 0.2s;">
        Role Permissions
    </button>
    <button type="button" class="tab-btn" data-tab="order-status" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--text-color); border-bottom: 3px solid transparent; cursor: pointer; transition: all 0.2s; opacity: 0.7;">
        Order Status Management
    </button>
    <button type="button" class="tab-btn" data-tab="status-options" style="background: none; border: none; padding: 12px 24px; font-size: 15px; font-weight: 600; color: var(--text-color); border-bottom: 3px solid transparent; cursor: pointer; transition: all 0.2s; opacity: 0.7;">
        Status Dropdown Options
    </button>
</div>

<!-- Toast Notification -->
<div id="toastNotification" style="position: fixed; top: 20px; right: 20px; z-index: 9999; transform: translateY(-50px); opacity: 0; transition: all 0.3s cubic-bezier(0.68, -0.55, 0.27, 1.55); background: #10b981; color: white; padding: 12px 24px; border-radius: 8px; font-weight: 600; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -2px rgba(0,0,0,0.05); display: flex; align-items: center; gap: 10px;">
    <svg style="width: 20px; height: 20px; fill: currentColor;" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
    <span id="toastMsg">Status updated successfully!</span>
</div>

<div id="tab-permissions" class="tab-content-panel">
    <form method="POST">
        <?php foreach ($roles as $role_key => $role_name): ?>
            <div class="role-header">
                <svg style="width: 24px; height: 24px; fill: currentColor;" viewBox="0 0 24 24">
                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.33-8 4v2h16v-2c0-2.67-5.33-4-8-4z"/>
                </svg>
                <h2><?php echo $role_name; ?> Permissions</h2>
            </div>
            
            <div class="table-container">
                <table class="auth-table">
                    <thead>
                        <tr>
                            <th style="width: 40%;">Field Name</th>
                            <th>Permissions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order_fields as $section_name => $fields): ?>
                            <tr>
                                <td colspan="2" class="section-header"><?php echo $section_name; ?></td>
                            </tr>
                            <?php foreach ($fields as $field_key => $field_label): ?>
                                <?php 
                                    $p = $current_perms[$role_key][$field_key] ?? ['read' => 1, 'write' => 1, 'hide' => 0];
                                ?>
                                <tr>
                                    <td><?php echo $field_label; ?></td>
                                    <td>
                                        <div class="checkbox-group">
                                            <label class="checkbox-item">
                                                <input type="checkbox" name="perms[<?php echo $role_key; ?>][<?php echo $field_key; ?>][read]" value="1" <?php echo $p['read'] ? 'checked' : ''; ?>>
                                                Read
                                            </label>
                                            <label class="checkbox-item">
                                                <input type="checkbox" name="perms[<?php echo $role_key; ?>][<?php echo $field_key; ?>][write]" value="1" <?php echo $p['write'] ? 'checked' : ''; ?>>
                                                Write
                                            </label>
                                            <label class="checkbox-item">
                                                <input type="checkbox" name="perms[<?php echo $role_key; ?>][<?php echo $field_key; ?>][hide]" value="1" <?php echo $p['hide'] ? 'checked' : ''; ?>>
                                                Hide
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>

        <div style="position: sticky; bottom: 20px; background: var(--bg-color); padding: 20px; border-top: 1px solid var(--border-color); text-align: right; box-shadow: 0 -4px 6px rgba(0,0,0,0.05);">
            <button type="submit" class="btn-save">Save All Permissions</button>
        </div>
    </form>
</div>

<div id="tab-order-status" class="tab-content-panel" style="display: none;">
    <div style="margin-bottom: 20px; display: flex; gap: 15px; align-items: center; background: var(--card-bg); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
        <input type="text" id="orderSearch" class="form-input" placeholder="Search by Order Ref, Title, Customer..." style="max-width: 400px; margin-bottom: 0;">
        <span style="font-size: 14px; font-weight: 500; color: var(--text-color);" id="searchCount">Showing <?php echo count($all_orders); ?> orders</span>
    </div>

    <div class="table-container">
        <table class="auth-table" id="ordersStatusTable">
            <thead>
                <tr>
                    <th style="width: 15%;">Order Ref</th>
                    <th style="width: 25%;">Customer</th>
                    <th style="width: 35%;">Order Title</th>
                    <th style="width: 25%;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($all_orders)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 30px;">No active orders found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($all_orders as $ord): ?>
                        <tr class="order-status-row" data-search="<?php echo htmlspecialchars(strtolower(($ord['order_ref'] ?? '') . ' ' . ($ord['title'] ?? '') . ' ' . (!empty($ord['client_name']) ? decrypt_data($ord['client_name']) : ''))); ?>">
                            <td style="font-weight: 600; color: var(--primary-blue);"><?php echo htmlspecialchars($ord['order_ref'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars(!empty($ord['client_name']) ? decrypt_data($ord['client_name']) : 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($ord['title'] ?? 'N/A'); ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <select class="form-input select-order-status" data-order-id="<?php echo $ord['id']; ?>" style="padding: 6px 12px; margin-bottom: 0; min-width: 180px;">
                                        <?php foreach ($status_options_array as $s_opt): ?>
                                            <option value="<?php echo htmlspecialchars($s_opt); ?>" <?php echo $ord['status'] === $s_opt ? 'selected' : ''; ?>><?php echo htmlspecialchars($s_opt); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="status-indicator" style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background-color: <?php 
                                        if ($ord['status'] === 'Completed') echo '#10b981';
                                        elseif ($ord['status'] === 'Blocked') echo '#ef4444';
                                        elseif ($ord['status'] === 'Yet to start') echo '#6b7280';
                                        else echo '#fbbf24';
                                    ?>;"></span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="tab-status-options" class="tab-content-panel" style="display: none;">
    <div style="background: var(--card-bg); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color); margin-bottom: 20px;">
        <h3 style="margin-top: 0; margin-bottom: 15px; color: var(--text-color);">Add New Status</h3>
        <form method="POST" style="display: flex; gap: 15px; align-items: flex-end;">
            <input type="hidden" name="action" value="add_status">
            <div style="flex: 1; max-width: 300px;">
                <label class="form-label" style="display: block; margin-bottom: 5px;">Status Name</label>
                <input type="text" name="status_name" class="form-input" required style="margin-bottom: 0;">
            </div>
            <button type="submit" class="btn btn-primary" style="background: #10b981; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: 600;">Add Status</button>
        </form>
    </div>

    <div class="table-container">
        <table class="auth-table">
            <thead>
                <tr>
                    <th style="width: 10%;">ID</th>
                    <th style="width: 60%;">Status Name</th>
                    <th style="width: 30%;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($custom_statuses as $st): ?>
                    <tr>
                        <td style="font-weight: bold;"><?php echo $st['id']; ?></td>
                        <td>
                            <form method="POST" style="display: flex; gap: 10px;">
                                <input type="hidden" name="action" value="edit_status">
                                <input type="hidden" name="status_id" value="<?php echo $st['id']; ?>">
                                <input type="text" name="status_name" class="form-input" value="<?php echo htmlspecialchars($st['status_name']); ?>" required style="margin-bottom: 0; padding: 8px 12px;">
                        </td>
                        <td>
                                <button type="submit" class="btn" style="background: #2563eb; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Save</button>
                            </form>
                            <form method="POST" style="display: inline-block; margin-left: 5px;" onsubmit="return confirm('Are you sure you want to delete this status?');">
                                <input type="hidden" name="action" value="delete_status">
                                <input type="hidden" name="status_id" value="<?php echo $st['id']; ?>">
                                <button type="submit" class="btn" style="background: #ef4444; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Logic to handle mutual exclusivity if needed, although user asked for checkboxes.
// Usually Hide = !Read && !Write
// If Hide is checked, Read and Write should be unchecked.
// If Read or Write is checked, Hide should be unchecked.

document.querySelectorAll('.checkbox-group').forEach(group => {
    const read = group.querySelector('input[name*="[read]"]');
    const write = group.querySelector('input[name*="[write]"]');
    const hide = group.querySelector('input[name*="[hide]"]');
    
    hide.addEventListener('change', function() {
        if (this.checked) {
            read.checked = false;
            write.checked = false;
        }
    });
    
    read.addEventListener('change', function() {
        if (this.checked) {
            hide.checked = false;
        }
    });
    
    write.addEventListener('change', function() {
        if (this.checked) {
            hide.checked = false;
            read.checked = true; // Write implies Read
        }
    });
});

const defaultPermissions = {
    'vendor': {
        'customer_invoice': { read: false, write: false, hide: true },
        'work_type': { read: false, write: false, hide: true }
    },
    'client': {
        'client_id': { read: false, write: false, hide: true },
        'work_type': { read: true, write: false, hide: false }
    },
    'sub-admin': {}
};

document.getElementById('btnRestoreDefaults').addEventListener('click', function() {
    if (confirm("Are you sure you want to reset all permissions to default settings?")) {
        // Iterate through all checkboxes
        document.querySelectorAll('.checkbox-group').forEach(group => {
            const read = group.querySelector('input[name*="[read]"]');
            const write = group.querySelector('input[name*="[write]"]');
            const hide = group.querySelector('input[name*="[hide]"]');
            
            // Extract role and field name from input name, e.g. perms[vendor][field_name][read]
            const match = read.name.match(/perms\[([^\]]+)\]\[([^\]]+)\]/);
            if (match) {
                const role = match[1];
                const field = match[2];
                
                // Get defaults or fall back to Read & Write enabled, Hide disabled
                let fieldDefault = { read: true, write: true, hide: false };
                if (defaultPermissions[role] && defaultPermissions[role][field] !== undefined) {
                    fieldDefault = defaultPermissions[role][field];
                }
                
                read.checked = fieldDefault.read;
                write.checked = fieldDefault.write;
                hide.checked = fieldDefault.hide;
            }
        });
    }
});

// Tab Switching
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
        
        const btnRestore = document.getElementById('btnRestoreDefaults');
        if (btnRestore) {
            btnRestore.style.display = target === 'permissions' ? 'inline-flex' : 'none';
        }
    });
});

// Toast Notification
function showToast(message, isError = false) {
    const toast = document.getElementById('toastNotification');
    const toastMsg = document.getElementById('toastMsg');
    if (!toast) return;
    
    toast.style.background = isError ? '#ef4444' : '#10b981';
    toastMsg.textContent = message;
    
    toast.style.transform = 'translateY(0)';
    toast.style.opacity = '1';
    
    setTimeout(() => {
        toast.style.transform = 'translateY(-50px)';
        toast.style.opacity = '0';
    }, 3000);
}

// Order Status AJAX Update
document.querySelectorAll('.select-order-status').forEach(select => {
    select.addEventListener('change', function() {
        const orderId = this.getAttribute('data-order-id');
        const newStatus = this.value;
        const selectEl = this;
        const row = selectEl.closest('tr');
        const indicator = row.querySelector('.status-indicator');
        
        if (indicator) {
            indicator.style.backgroundColor = '#fbbf24'; // yellow
        }
        
        const formData = new FormData();
        formData.append('action', 'update_order_status');
        formData.append('order_id', orderId);
        formData.append('status', newStatus);
        
        fetch('auth-control.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast('Order status updated successfully.');
                if (indicator) {
                    if (newStatus === 'Completed') indicator.style.backgroundColor = '#10b981';
                    else if (newStatus === 'Blocked') indicator.style.backgroundColor = '#ef4444';
                    else if (newStatus === 'Yet to start') indicator.style.backgroundColor = '#6b7280';
                    else indicator.style.backgroundColor = '#fbbf24';
                }
            } else {
                showToast(data.error || 'Failed to update order status.', true);
                if (indicator) {
                    indicator.style.backgroundColor = '#ef4444'; // red
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showToast('Network error while updating status.', true);
            if (indicator) {
                indicator.style.backgroundColor = '#ef4444'; // red
            }
        });
    });
});

// Order Search Filter
const orderSearch = document.getElementById('orderSearch');
if (orderSearch) {
    orderSearch.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.order-status-row');
        let visibleCount = 0;
        
        rows.forEach(row => {
            const searchText = row.getAttribute('data-search') || '';
            if (searchText.includes(query)) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });
        
        const countEl = document.getElementById('searchCount');
        if (countEl) {
            countEl.textContent = `Showing ${visibleCount} orders`;
        }
    });
}
</script>

<?php require_once '../includes/footer.php'; ?>
