<?php
require_once '../includes/auth.php';
require_vendor();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$user_id = $_SESSION['user_id'];
$vendor_stmt = $pdo->prepare("SELECT id FROM vendors WHERE user_id = ? AND is_deleted = 0");
$vendor_stmt->execute([$user_id]);
$vendor_id = $vendor_stmt->fetchColumn();

if (!$vendor_id) {
    die("Vendor profile not found.");
}

$ref = isset($_GET['ref']) ? sanitize($_GET['ref']) : '';

if ($ref) {
    // Single Order View
    $stmt = $pdo->prepare("SELECT o.*, c.company_name as customer_name 
                           FROM orders o 
                           JOIN clients c ON o.client_id = c.id
                           WHERE o.order_ref = ? AND o.vendor_id = ? AND o.is_deleted = 0");
    $stmt->execute([$ref, $vendor_id]);
    $order = $stmt->fetch();

    if (!$order) redirect('vendor/orders.php');

    // Fetch files
    $stmt = $pdo->prepare("SELECT * FROM order_files WHERE order_id = ? AND is_deleted = 0 ORDER BY created_at DESC");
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

    $page_title = "Order Detail: " . htmlspecialchars($ref);
} else {
    // List all
    $stmt = $pdo->prepare("SELECT o.*, c.company_name as customer_name 
                           FROM orders o 
                           JOIN clients c ON o.client_id = c.id
                           WHERE o.vendor_id = ? AND o.is_deleted = 0 
                           ORDER BY o.created_at DESC");
    $stmt->execute([$vendor_id]);
    $orders = $stmt->fetchAll();

    $page_title = "My Orders";
}

require_once '../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1><?php echo $page_title; ?></h1>
    <?php if ($ref): ?>
        <a href="orders.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
    <?php endif; ?>
</div>

<?php if ($ref && isset($order)): ?>
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
        <div class="widget-card">
            <h3><i class="fas fa-info-circle"></i> Order Information</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                <p><strong>Order Reference:</strong><br><?php echo $order['order_ref']; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'client_id')): ?>
                <p><strong>Customer:</strong><br><?php echo sanitize(decrypt_data($order['customer_name'])); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'status')): ?>
                <p><strong>Status:</strong><br>
                    <span class="badge" style="background: #e0f2fe; color: #0369a1;"><?php echo $order['status']; ?></span>
                </p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'work_type')): ?>
                <p><strong>Work Type:</strong><br><?php echo $order['work_type']; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
                <p><strong>Amount Payable:</strong><br>₹<?php echo number_format($order['amount_to_pay_vendor'], 2); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'vendor_expected_completion_date')): ?>
                <p><strong>Target Completion:</strong><br><?php echo $order['vendor_expected_completion_date'] ? date('d-M-Y', strtotime($order['vendor_expected_completion_date'])) : '-'; ?></p>
                <?php endif; ?>
            </div>

            <!-- Documents -->
            <div style="margin-top:20px; border-top: 1px solid var(--border-color); padding-top:20px;">
                <h4>Documents</h4>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (!is_field_hidden('orders', 'vendor_documents')): ?>
                        <?php if (isset($grouped_files['Vendor Document'])): foreach ($grouped_files['Vendor Document'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                        <?php endforeach; endif; ?>
                    <?php endif; ?>
                    
                    <?php if (!is_field_hidden('orders', 'work_documents')): ?>
                        <?php if (isset($grouped_files['Work Document'])): foreach ($grouped_files['Work Document'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#ecfdf5; color:#047857;"><i class="fas fa-file-contract"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                        <?php endforeach; endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div>
            <!-- Status Timeline -->
            <div class="widget-card">
                <h3><i class="fas fa-history"></i> History</h3>
                <div style="max-height: 400px; overflow-y: auto;">
                    <?php if (empty($status_history)): ?>
                        <p style="color: gray; font-size: 13px;">No updates yet.</p>
                    <?php else: ?>
                        <div style="border-left: 2px solid var(--border-color); padding-left: 15px; margin-left: 10px;">
                            <?php foreach ($status_history as $history): ?>
                                <div style="margin-bottom: 20px;">
                                    <div style="font-size: 12px; color: gray;"><?php echo date('d-M-Y', strtotime($history['status_date'])); ?></div>
                                    <div style="font-weight: 600;"><?php echo $history['status']; ?></div>
                                    <?php if ($history['comment']): ?>
                                        <div style="font-size: 13px; color: #475569;"><?php echo htmlspecialchars($history['comment']); ?></div>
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
    <div class="widget-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <?php if (!is_field_hidden('orders', 'order_ref')): ?><th>Ref</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'client_id')): ?><th>Customer</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'work_type')): ?><th>Type</th><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'status')): ?><th>Status</th><?php endif; ?>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($orders) > 0): ?>
                        <?php foreach ($orders as $o): ?>
                        <tr>
                            <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                            <td><a href="orders.php?ref=<?php echo $o['order_ref']; ?>" style="font-weight:600; text-decoration:none; color:var(--primary-blue);"><?php echo $o['order_ref']; ?></a></td>
                            <?php endif; ?>

                            <?php if (!is_field_hidden('orders', 'client_id')): ?>
                            <td><?php echo sanitize(decrypt_data($o['customer_name'])); ?></td>
                            <?php endif; ?>

                            <?php if (!is_field_hidden('orders', 'work_type')): ?>
                            <td><?php echo $o['work_type']; ?></td>
                            <?php endif; ?>

                            <?php if (!is_field_hidden('orders', 'status')): ?>
                            <td><span class="badge"><?php echo $o['status']; ?></span></td>
                            <?php endif; ?>

                            <td><a href="orders.php?ref=<?php echo $o['order_ref']; ?>" class="btn btn-primary" style="padding: 4px 10px; font-size: 12px;">View</a></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align:center;">No orders assigned yet.</td></tr>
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
    border: 1px solid #e2e8f0;
}
.badge {
    padding: 2px 8px;
    background: #eee;
    border-radius: 4px;
    font-size: 12px;
}
</style>

<?php require_once '../includes/footer.php'; ?>
