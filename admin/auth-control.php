<?php
require_once '../includes/auth.php';
require_admin();
require_once '../includes/db.php';
require_once '../includes/functions.php';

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
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$success = '';
$error = '';

// Define the order fields and labels
$order_fields = [
    'Section 1: Customer & Order Info' => [
        'order_onboarding_date' => 'Order Onboarding Date',
        'order_ref' => 'Order Reference Number',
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    <h1>Authorization Control</h1>
    <div style="font-size: 0.9em; color: gray;">Control what each role can see and do in the Orders section</div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success" style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $success; ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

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
</script>

<?php require_once '../includes/footer.php'; ?>
