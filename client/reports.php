<?php
require_once '../includes/auth.php';
require_client();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$client_user_id = $_SESSION['user_id'];
$client_stmt = $pdo->prepare("SELECT id FROM clients WHERE user_id = ?");
$client_stmt->execute([$client_user_id]);
$client_id = $client_stmt->fetchColumn();

// Can either view a specific order or list all reports
$ref = isset($_GET['ref']) ? sanitize($_GET['ref']) : '';

if ($ref) {
    // Single Report (Order View)
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_ref = ? AND client_id = ? AND is_deleted = 0");
    $stmt->execute([$ref, $client_id]);
    $order = $stmt->fetch();

    if (!$order) redirect('client/reports.php');

    // Fetch files specific to customer
    $stmt = $pdo->prepare("SELECT * FROM order_files WHERE order_id = ? AND file_type IN ('Order Document', 'Customer Invoice', 'Work Document', 'Type Specific') ORDER BY created_at DESC");
    $stmt->execute([$order['id']]);
    $files = $stmt->fetchAll();

    $grouped_files = [];
    foreach ($files as $f) {
        $grouped_files[$f['file_type']][] = $f;
    }

    $type_data = json_decode($order['type_specific_data'] ?? '{}', true);

    // Fetch status history
    $stmt = $pdo->prepare("SELECT * FROM order_status_history WHERE order_id = ? ORDER BY status_date DESC, created_at DESC");
    $stmt->execute([$order['id']]);
    $status_history = $stmt->fetchAll();

    $page_title = "Report: " . htmlspecialchars($ref);
} else {
    // List all
    $stmt = $pdo->prepare("SELECT order_ref, work_type, status, expected_completion_date, total_invoice_value FROM orders WHERE client_id = ? AND is_deleted = 0 ORDER BY created_at DESC");
    $stmt->execute([$client_id]);
    $orders = $stmt->fetchAll();

    $page_title = "My Reports";
}

require_once '../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1><?php echo $page_title; ?></h1>
    <?php if ($ref): ?>
        <a href="reports.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to Reports</a>
    <?php endif; ?>
</div>

<?php if ($ref && isset($order)): ?>
    <!-- Single Order View -->
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
        <div class="widget-card">
            <h3><i class="fas fa-file-contract"></i> Order Details</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                <p><strong>Order Reference:</strong><br><?php echo $order['order_ref']; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'status')): ?>
                <p><strong>Status:</strong><br>
                    <?php 
                        $status_color = '#475569';
                        if ($order['status'] === 'Completed') $status_color = '#10b981';
                        if ($order['status'] === 'Blocked') $status_color = '#ef4444';
                        if (strpos($order['status'], 'Pending') !== false) $status_color = '#f59e0b';
                    ?>
                    <span style="background: <?php echo $status_color; ?>22; color: <?php echo $status_color; ?>; padding: 2px 10px; border-radius: 12px; font-size: 14px; font-weight: 600;">
                        <?php echo $order['status']; ?>
                    </span>
                </p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'work_type')): ?>
                <p><strong>Type of Work:</strong><br><?php echo $order['work_type']; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'country')): ?>
                <p><strong>Country:</strong><br><?php echo $order['country']; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                <p><strong>Expected Completion:</strong><br><?php echo $order['expected_completion_date'] ? date('d-M-Y', strtotime($order['expected_completion_date'])) : 'Not Assigned'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
                <p><strong>Invoice Value:</strong><br>₹<?php echo number_format($order['total_invoice_value'], 2); ?></p>
                <?php endif; ?>
            </div>

            <!-- Type Specific Data -->
            <?php if (!empty($type_data)): ?>
            <div style="margin-top:20px; padding:15px; background: #f8fafc; border-radius: 8px;">
                <h4 style="margin-top:0;">Type-Specific Overview</h4>
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                    <?php foreach ($type_data as $key => $val): ?>
                        <p><strong><?php echo ucwords(str_replace('_', ' ', $key)); ?>:</strong><br><?php echo nl2br(htmlspecialchars($val)); ?></p>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div style="margin-top:20px; border-top: 1px solid var(--border-color); padding-top:20px;">
                <h4><i class="fas fa-folder-open"></i> Documents & Invoices</h4>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (!is_field_hidden('orders', 'order_documents')): ?>
                        <?php if (isset($grouped_files['Order Document'])): foreach ($grouped_files['Order Document'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                        <?php endforeach; endif; ?>
                    <?php endif; ?>
                    
                    <?php if (!is_field_hidden('orders', 'work_documents')): ?>
                        <?php if (isset($grouped_files['Work Document'])): foreach ($grouped_files['Work Document'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#ecfdf5; color:#047857;"><i class="fas fa-file-contract"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                        <?php endforeach; endif; ?>
                    <?php endif; ?>
                    
                    <?php if (!is_field_hidden('orders', 'customer_invoice')): ?>
                        <?php if (isset($grouped_files['Customer Invoice'])): foreach ($grouped_files['Customer Invoice'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#e0f2fe; color:#0369a1;"><i class="fas fa-file-invoice"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                        <?php endforeach; endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div>
            <!-- Image Panel -->
            <div class="widget-card">
                <h3>Order Visual</h3>
                <?php if (!is_field_hidden('orders', 'order_image')): ?>
                    <?php if ($order['friendly_image']): ?>
                        <img src="<?php echo asset($order['friendly_image']); ?>" alt="Order Image" style="width: 100%; border-radius: 8px; border: 1px solid var(--border-color);">
                    <?php else: ?>
                        <div style="text-align: center; padding: 40px; border: 1px dashed var(--border-color); border-radius: 8px; color: gray;">
                            <i class="fas fa-image fa-3x" style="margin-bottom:10px;"></i><br>No image
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p style="color:gray; font-size:13px;">Hidden by policy</p>
                <?php endif; ?>
            </div>

            <!-- Status Timeline -->
            <div class="widget-card" style="margin-top: 20px;">
                <h3><i class="fas fa-history"></i> Status Timeline</h3>
                <div style="max-height: 400px; overflow-y: auto; padding-right: 10px;">
                    <?php if (empty($status_history)): ?>
                        <p style="color: gray; font-size: 13px;">No status history recorded yet.</p>
                    <?php else: ?>
                        <div style="border-left: 2px solid var(--border-color); padding-left: 15px; margin-left: 10px;">
                            <?php foreach ($status_history as $history): ?>
                                <div style="position: relative; margin-bottom: 20px;">
                                    <div style="position: absolute; left: -22px; top: 0; width: 12px; height: 12px; border-radius: 50%; background: var(--primary-blue); border: 2px solid white;"></div>
                                    <div style="font-size: 13px; color: gray; margin-bottom: 4px;">
                                        <?php echo date('d-M-Y', strtotime($history['status_date'])); ?>
                                    </div>
                                    <div style="font-weight: 600; margin-bottom: 4px; color: #334155;">
                                        <?php echo $history['status']; ?>
                                    </div>
                                    <?php if ($history['comment']): ?>
                                        <div style="background: #f8fafc; padding: 10px; border-radius: 6px; font-size: 13px; border: 1px solid #e2e8f0; color: #475569;">
                                            <?php echo nl2br(htmlspecialchars($history['comment'])); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- List all orders view -->
    <div class="widget-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <?php if (!is_field_hidden('orders', 'order_ref')): ?><th>Reference</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'work_type')): ?><th>Work Type</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'status')): ?><th>Status</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?><th>Expected Date</th><?php endif; ?>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($orders) > 0): ?>
                        <?php foreach ($orders as $o): ?>
                        <tr>
                            <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                            <td><a href="reports.php?ref=<?php echo $o['order_ref']; ?>" style="color: var(--primary-blue); text-decoration: none; font-weight:600;"><?php echo $o['order_ref']; ?></a></td>
                            <?php endif; ?>
                            
                            <?php if (!is_field_hidden('orders', 'work_type')): ?>
                            <td><?php echo $o['work_type']; ?></td>
                            <?php endif; ?>
                            
                            <?php if (!is_field_hidden('orders', 'status')): ?>
                            <td><?php echo $o['status']; ?></td>
                            <?php endif; ?>
                            
                            <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                            <td><?php echo $o['expected_completion_date'] ? date('d-M-Y', strtotime($o['expected_completion_date'])) : '-'; ?></td>
                            <?php endif; ?>
                            
                            <td>
                                <a href="reports.php?ref=<?php echo $o['order_ref']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px;">View Report</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align:center;">No reports found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<style>
.document-badge {
    display: inline-block;
    padding: 6px 12px;
    background: #f1f5f9;
    border-radius: 20px;
    text-decoration: none;
    color: #475569;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.2s;
    border: 1px solid #e2e8f0;
}
.document-badge:hover {
    background: #e2e8f0;
    transform: translateY(-1px);
}
</style>

<?php require_once '../includes/footer.php'; ?>
