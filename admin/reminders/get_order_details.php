<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'No order selected.']);
    exit;
}

$stmt = $pdo->prepare("SELECT o.*, c.company_name as customer_name, v.company_name as vendor_name,
                              cc.name as customer_poc, vc.name as vendor_poc
                       FROM orders o 
                       JOIN clients c ON o.client_id = c.id 
                       LEFT JOIN client_contacts cc ON c.id = cc.client_id AND cc.is_deleted = 0
                       LEFT JOIN vendors v ON o.vendor_id = v.id 
                       LEFT JOIN vendor_contacts vc ON v.id = vc.vendor_id AND vc.is_deleted = 0
                       WHERE o.id = ? AND o.is_deleted = 0
                       GROUP BY o.id");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['success' => false, 'error' => 'Order not found.']);
    exit;
}

// Fetch status history for previous status checking
$stmt = $pdo->prepare("SELECT status FROM order_status_history WHERE order_id = ? ORDER BY status_date DESC, created_at DESC LIMIT 2");
$stmt->execute([$id]);
$status_rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
$current_status = $order['status'];
$previous_status = (count($status_rows) > 1) ? $status_rows[1] : 'N/A';

// Format client & vendor names (since they are stored encrypted)
$cust_name = sanitize(decrypt_data($order['customer_name']));
$cust_poc = $order['customer_poc'] ? sanitize(decrypt_data($order['customer_poc'])) : 'N/A';
$vend_name = $order['vendor_name'] ? sanitize(decrypt_data($order['vendor_name'])) : 'Not Assigned';
$vend_poc = $order['vendor_poc'] ? sanitize(decrypt_data($order['vendor_poc'])) : 'N/A';

// Build HTML preview
ob_start();
?>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; font-size: 13px; line-height: 1.5;">
    <div>
        <p><strong>Order Number/Ref:</strong><br><span style="color: var(--primary-blue); font-weight: 600;"><?php echo htmlspecialchars($order['order_ref']); ?></span></p>
        <p><strong>Company/Client Name:</strong><br><?php echo htmlspecialchars($cust_name); ?></p>
        <p><strong>Client PoC:</strong><br><?php echo htmlspecialchars($cust_poc); ?></p>
    </div>
    <div>
        <p><strong>Work Type:</strong><br><?php echo htmlspecialchars($order['work_type']); ?></p>
        <p><strong>Order Date (Onboarding):</strong><br><?php echo htmlspecialchars($order['order_onboarding_date'] ?: '-'); ?></p>
        <p><strong>Last Updated Date:</strong><br><?php echo htmlspecialchars(date('d-M-Y H:i', strtotime($order['updated_at']))); ?></p>
    </div>
    <div>
        <p><strong>Current Status:</strong><br>
            <span style="background: #3b82f622; color: #3b82f6; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;"><?php echo htmlspecialchars($current_status); ?></span>
        </p>
        <p><strong>Previous Status:</strong><br>
            <span style="background: #64748b22; color: #64748b; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;"><?php echo htmlspecialchars($previous_status); ?></span>
        </p>
        <p><strong>Country:</strong><br><?php echo htmlspecialchars($order['country'] ?: '-'); ?></p>
    </div>
    <div>
        <p><strong>Assigned Vendor:</strong><br><?php echo htmlspecialchars($vend_name); ?></p>
        <p><strong>Vendor PoC:</strong><br><?php echo htmlspecialchars($vend_poc); ?></p>
        <p><strong>Amount to pay Vendor:</strong><br>₹<?php echo number_format($order['amount_to_pay_vendor'], 2); ?></p>
    </div>
</div>

<div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color); font-size: 13px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px;">
        <p><strong>Total Invoice Value (Client):</strong><br>₹<?php echo number_format($order['total_invoice_value'], 2); ?></p>
        <p><strong>Govt Fees/GST:</strong><br>₹<?php echo number_format($order['gst_govt_fees'], 2); ?></p>
        <p><strong>Expected Completion:</strong><br><?php echo $order['expected_completion_date'] ? date('d-M-Y', strtotime($order['expected_completion_date'])) : '-'; ?></p>
    </div>
</div>

<?php if (!empty($order['description']) || !empty($order['notes'])): ?>
<div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color); font-size: 13px;">
    <?php if (!empty($order['description'])): ?>
        <p style="margin-bottom: 8px;"><strong>Description:</strong><br><span style="color: #475569;"><?php echo nl2br(htmlspecialchars($order['description'])); ?></span></p>
    <?php endif; ?>
    <?php if (!empty($order['notes'])): ?>
        <p style="margin-bottom: 0;"><strong>Notes:</strong><br><span style="color: #475569;"><?php echo nl2br(htmlspecialchars($order['notes'])); ?></span></p>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php
$html = ob_get_clean();

// Fetch Client Emails
$client_emails = [];
$stmt = $pdo->prepare("SELECT email, is_primary FROM client_emails WHERE client_id = ? AND is_deleted = 0");
$stmt->execute([$order['client_id']]);
while ($row = $stmt->fetch()) {
    $email_decoded = decode_email_value($row['email']);
    if (!empty($email_decoded)) {
        $client_emails[] = [
            'email' => $email_decoded,
            'is_primary' => (int)$row['is_primary']
        ];
    }
}

// Fetch Vendor Emails
$vendor_emails = [];
if ($order['vendor_id']) {
    $stmt = $pdo->prepare("SELECT email, is_primary FROM vendor_emails WHERE vendor_id = ? AND is_deleted = 0");
    $stmt->execute([$order['vendor_id']]);
    while ($row = $stmt->fetch()) {
        $email_decoded = decode_email_value($row['email']);
        if (!empty($email_decoded)) {
            $vendor_emails[] = [
                'email' => $email_decoded,
                'is_primary' => (int)$row['is_primary']
            ];
        }
    }
}

// Fetch Admin & Sub-Admin Emails
$admin_emails = [];
$stmt_admin = $pdo->query("SELECT username FROM users WHERE role = 'admin' AND is_deleted = 0");
while ($row = $stmt_admin->fetch()) {
    if (filter_var($row['username'], FILTER_VALIDATE_EMAIL)) {
        $admin_emails[] = [
            'email' => $row['username'],
            'role' => 'admin'
        ];
    }
}
$stmt_sa = $pdo->query("SELECT email, name FROM sub_admins WHERE is_deleted = 0");
while ($row = $stmt_sa->fetch()) {
    $admin_emails[] = [
        'email' => $row['email'],
        'role' => 'sub-admin',
        'name' => $row['name']
    ];
}

echo json_encode([
    'success' => true,
    'html' => $html,
    'client_emails' => $client_emails,
    'vendor_emails' => $vendor_emails,
    'admin_emails' => $admin_emails
]);
exit;
