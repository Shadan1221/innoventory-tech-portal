<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/orders/list.php');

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

if (!$order) redirect('admin/orders/list.php');

$type_data = json_decode($order['type_specific_data'] ?? '{}', true);

// Fetch all order files
$stmt = $pdo->prepare("SELECT * FROM order_files WHERE order_id = ? ORDER BY created_at DESC");
$stmt->execute([$id]);
$files = $stmt->fetchAll();

// Group files by type
$grouped_files = [];
foreach ($files as $f) {
    $grouped_files[$f['file_type']][] = $f;
}

// Fetch status history
$stmt = $pdo->prepare("SELECT * FROM order_status_history WHERE order_id = ? ORDER BY status_date DESC, created_at DESC");
$stmt->execute([$id]);
$status_history = $stmt->fetchAll();

// Item 12: applicants & inventors
$stmt = $pdo->prepare("SELECT * FROM order_applicants WHERE order_id = ? AND is_deleted = 0 ORDER BY id ASC");
$stmt->execute([$id]);
$applicants = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM order_inventors WHERE order_id = ? AND is_deleted = 0 ORDER BY id ASC");
$stmt->execute([$id]);
$inventors = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Order Detail: <?php echo htmlspecialchars($order['friendly_name'] ?: $order['order_ref']); ?><?php echo $order['title'] ? ' — ' . htmlspecialchars($order['title']) : ''; ?></h1>
    <div style="display: flex; gap: 10px;">
        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-primary">Edit Order</a>
        <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
    <div>
        <!-- Section 1: Customer & Order -->
        <div class="widget-card">
            <h3><i class="fas fa-building"></i> Section 1: Customer & Order Info</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                <p><strong>Order Ref:</strong><br><?php echo $order['order_ref']; ?></p>
                <?php endif; ?>

                <?php if ($order['friendly_name']): ?>
                <p><strong>Friendly Name:</strong><br><?php echo htmlspecialchars($order['friendly_name']); ?></p>
                <?php endif; ?>

                <?php if ($order['title']): ?>
                <p><strong>Title:</strong><br><?php echo htmlspecialchars($order['title']); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
                <p><strong>Onboarding Date:</strong><br><?php echo $order['order_onboarding_date'] ?: '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'client_id')): ?>
                <p><strong>Customer:</strong><br>
                    <?php echo sanitize(decrypt_data($order['customer_name'])); ?>
                    <?php if ($order['customer_poc']): ?><br><small style="color:gray;">PoC: <?php echo sanitize(decrypt_data($order['customer_poc'])); ?></small><?php endif; ?>
                </p>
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

                <?php if (!is_field_hidden('orders', 'country')): ?>
                <p><strong>Country:</strong><br><?php echo $order['country']; ?></p>
                <?php endif; ?>
            </div>
            
            <div style="margin-top:15px; border-top: 1px solid var(--border-color); padding-top:10px;">
                <?php if (!is_field_hidden('orders', 'order_documents')): ?>
                <p><strong>Order Documents:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (isset($grouped_files['Order Document'])): foreach ($grouped_files['Order Document'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file-pdf"></i> <?php echo $f['original_name']; ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'customer_invoice')): ?>
                <p style="margin-top:10px;"><strong>Customer Invoices:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (isset($grouped_files['Customer Invoice'])): foreach ($grouped_files['Customer Invoice'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#e0f2fe; color:#0369a1;"><i class="fas fa-file-invoice"></i> <?php echo $f['original_name']; ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Section 2: Work & Specific Info -->
        <div class="widget-card" style="margin-top: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h3><i class="fas fa-tasks"></i> Section 2: Work Details (<?php echo $order['work_type']; ?>)</h3>
            </div>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div style="background: var(--card-bg); padding: 10px; border-radius: 8px;">
                     <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
                     <p><strong>Total Value:</strong><br><span style="font-size: 1.2rem; color: var(--primary-blue);">₹<?php echo number_format($order['total_invoice_value'], 2); ?></span></p>
                     <?php endif; ?>

                     <?php if (!is_field_hidden('orders', 'gst_govt_fees')): ?>
                     <p><strong>Govt Fees:</strong> ₹<?php echo number_format($order['gst_govt_fees'], 2); ?></p>
                     <?php endif; ?>
                </div>
                <div style="background: var(--card-bg); padding: 10px; border-radius: 8px;">
                     <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                     <p><strong>Expected Completion:</strong><br><?php echo $order['expected_completion_date'] ? date('d-M-Y', strtotime($order['expected_completion_date'])) : '-'; ?></p>
                     <?php endif; ?>

                     <?php if (!is_field_hidden('orders', 'expected_payment_date')): ?>
                     <p><strong>Expected Payment:</strong> <?php echo $order['expected_payment_date'] ? date('d-M-Y', strtotime($order['expected_payment_date'])) : '-'; ?></p>
                     <?php endif; ?>
                </div>
            </div>

            <!-- Type Specific Data -->
            <?php if (!empty($type_data)): ?>
            <div style="margin-top:20px; padding:15px; background: #f8fafc; border-radius: 8px;">
                <h4 style="margin-top:0;">Type-Specific Details</h4>
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                    <?php foreach ($type_data as $key => $val): if ($key === 'status') continue; ?>
                        <p><strong><?php echo ucwords(str_replace('_', ' ', $key)); ?>:</strong><br><?php echo nl2br(htmlspecialchars($val)); ?></p>
                    <?php endforeach; ?>
                    <?php if (isset($type_data['status'])): ?>
                        <p><strong>Internal Type Status:</strong><br><span class="badge"><?php echo $type_data['status']; ?></span></p>
                    <?php endif; ?>
                </div>
                <div style="margin-top:10px;">
                    <p><strong>Specific Files:</strong></p>
                    <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                        <?php if (isset($grouped_files['Type Specific'])): foreach ($grouped_files['Type Specific'] as $f): ?>
                            <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-paperclip"></i> <?php echo $f['original_name']; ?></a>
                        <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Section 3: Vendor Allocation -->
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-user-tie"></i> Section 3: Vendor Allocation</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if (!is_field_hidden('orders', 'vendor_id')): ?>
                <p><strong>Assigned Vendor:</strong><br>
                    <?php echo $order['vendor_name'] ? sanitize(decrypt_data($order['vendor_name'])) : 'Not Assigned'; ?>
                    <?php if ($order['vendor_poc']): ?><br><small style="color:gray;">PoC: <?php echo sanitize(decrypt_data($order['vendor_poc'])); ?></small><?php endif; ?>
                </p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'vendor_onboarding_date')): ?>
                <p><strong>Onboarding Date:</strong><br><?php echo $order['vendor_onboarding_date'] ?: '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
                <p><strong>Amount to pay Vendor:</strong><br>₹<?php echo number_format($order['amount_to_pay_vendor'], 2); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'amount_paid_vendor')): ?>
                <p><strong>Amount Paid:</strong><br>₹<?php echo number_format($order['amount_paid_vendor'], 2); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'vendor_expected_completion_date')): ?>
                <p><strong>Expected Completion:</strong><br><?php echo $order['vendor_expected_completion_date'] ? date('d-M-Y', strtotime($order['vendor_expected_completion_date'])) : '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'vendor_payment_expected_date')): ?>
                <p><strong>Expected Payment Date:</strong><br><?php echo $order['vendor_payment_expected_date'] ? date('d-M-Y', strtotime($order['vendor_payment_expected_date'])) : '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?>
                <p><strong>Commission Eligible:</strong><br><?php echo $order['is_commission_eligible'] ? 'Yes' : 'No'; ?></p>
                <?php endif; ?>
            </div>
            <div style="margin-top:15px; border-top: 1px solid var(--border-color); padding-top:10px;">
                <?php if (!is_field_hidden('orders', 'vendor_documents')): ?>
                <p><strong>Documents from Vendor:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (isset($grouped_files['Vendor Document'])): foreach ($grouped_files['Vendor Document'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file"></i> <?php echo $f['original_name']; ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'vendor_invoice')): ?>
                <p style="margin-top:10px;"><strong>Vendor Invoices:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (isset($grouped_files['Vendor Invoice'])): foreach ($grouped_files['Vendor Invoice'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#fef2f2; color:#b91c1c;"><i class="fas fa-file-invoice-dollar"></i> <?php echo $f['original_name']; ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Description, Notes & Instructions -->
        <?php if ($order['description'] || $order['notes'] || $order['instructions_client'] || $order['instructions_is'] || $order['instructions_vendor']): ?>
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-align-left"></i> Description, Notes &amp; Instructions</h3>
            <?php if ($order['description']): ?><p><strong>Description:</strong><br><?php echo nl2br(htmlspecialchars($order['description'])); ?></p><?php endif; ?>
            <?php if ($order['notes']): ?><p><strong>Notes:</strong><br><?php echo nl2br(htmlspecialchars($order['notes'])); ?></p><?php endif; ?>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-top: 10px;">
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From Client</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_client'] ? nl2br(htmlspecialchars($order['instructions_client'])) : '—'; ?></span></div>
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From IS (Internal)</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_is'] ? nl2br(htmlspecialchars($order['instructions_is'])) : '—'; ?></span></div>
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From Vendor</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_vendor'] ? nl2br(htmlspecialchars($order['instructions_vendor'])) : '—'; ?></span></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Lifecycle Tracking -->
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-stream"></i> Lifecycle &amp; Status Tracking</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <p><strong>Date of Filing:</strong><br><?php echo $order['date_of_filing'] ? date('d-M-Y', strtotime($order['date_of_filing'])) : '-'; ?></p>
                <p><strong>Date of Publish:</strong><br><?php echo $order['date_of_publish'] ? date('d-M-Y', strtotime($order['date_of_publish'])) : '-'; ?></p>
                <p><strong>Is Granted:</strong><br><?php echo htmlspecialchars($order['is_granted'] ?? 'Pending'); ?></p>
                <p><strong>Review Status:</strong><br><?php echo htmlspecialchars($order['review_status'] ?? 'Not Started'); ?></p>
            </div>
        </div>

        <!-- Applicants & Inventors -->
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-users"></i> Applicants &amp; Inventors</h3>
            <h4 style="margin-bottom:8px;">Applicants</h4>
            <?php if (empty($applicants)): ?>
                <p style="color:gray; font-size:13px;">None</p>
            <?php else: foreach ($applicants as $a): ?>
                <div style="border:1px solid var(--border-color); border-radius:8px; padding:10px; margin-bottom:8px; font-size:13px;">
                    <strong><?php echo htmlspecialchars($a['full_name']); ?></strong> <span class="badge"><?php echo htmlspecialchars($a['applicant_type']); ?></span><br>
                    <?php if ($a['full_address']): ?><?php echo nl2br(htmlspecialchars($a['full_address'])); ?><?php echo $a['pin_code'] ? ' - ' . htmlspecialchars($a['pin_code']) : ''; ?><br><?php endif; ?>
                    <?php if ($a['email']): ?>✉ <?php echo htmlspecialchars($a['email']); ?> <?php endif; ?>
                    <?php if ($a['phone']): ?>📞 <?php echo htmlspecialchars($a['phone']); ?><?php endif; ?>
                </div>
            <?php endforeach; endif; ?>

            <h4 style="margin:15px 0 8px;">Inventors</h4>
            <?php if (empty($inventors)): ?>
                <p style="color:gray; font-size:13px;">None</p>
            <?php else: foreach ($inventors as $a): ?>
                <div style="border:1px solid var(--border-color); border-radius:8px; padding:10px; margin-bottom:8px; font-size:13px;">
                    <strong><?php echo htmlspecialchars($a['full_name']); ?></strong><br>
                    <?php if ($a['full_address']): ?><?php echo nl2br(htmlspecialchars($a['full_address'])); ?><?php echo $a['pin_code'] ? ' - ' . htmlspecialchars($a['pin_code']) : ''; ?><br><?php endif; ?>
                    <?php if ($a['email']): ?>✉ <?php echo htmlspecialchars($a['email']); ?> <?php endif; ?>
                    <?php if ($a['phone']): ?>📞 <?php echo htmlspecialchars($a['phone']); ?><?php endif; ?>
                </div>
            <?php endforeach; endif; ?>

            <?php if (isset($grouped_files['Signed Form 1']) || isset($grouped_files['POA'])): ?>
            <div style="margin-top:15px; border-top:1px solid var(--border-color); padding-top:10px;">
                <p><strong>Signed Form 1:</strong></p>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php if (isset($grouped_files['Signed Form 1'])): foreach ($grouped_files['Signed Form 1'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file-signature"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <p style="margin-top:10px;"><strong>POA:</strong></p>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php if (isset($grouped_files['POA'])): foreach ($grouped_files['POA'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file-contract"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Section 4: Completion -->
        <div class="widget-card" style="margin-top: 20px; border-top: 4px solid #10b981;">
            <h3><i class="fas fa-check-circle"></i> Section 4: Completion Details</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if (!is_field_hidden('orders', 'date_of_completion')): ?>
                <p><strong>Completion Date:</strong><br><?php echo $order['date_of_completion'] ? date('d-M-Y', strtotime($order['date_of_completion'])) : '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'application_number')): ?>
                <p><strong>Application Number:</strong><br><?php echo $order['application_number'] ?: '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'diary_date')): ?>
                <p><strong>Diary Date:</strong><br><?php echo $order['diary_date'] ? date('d-M-Y', strtotime($order['diary_date'])) : '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'date_filing_po')): ?>
                <p><strong>Filing Date (PO):</strong><br><?php echo $order['date_filing_po'] ? date('d-M-Y', strtotime($order['date_filing_po'])) : '-'; ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'lawyer_ref_number')): ?>
                <p><strong>Lawyer Ref:</strong><br><?php echo $order['lawyer_ref_number'] ?: '-'; ?></p>
                <?php endif; ?>
            </div>
            <div style="margin-top:15px;">
                <?php if (!is_field_hidden('orders', 'work_documents')): ?>
                <p><strong>Work Documents:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <?php if (isset($grouped_files['Work Document'])): foreach ($grouped_files['Work Document'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge" style="background:#ecfdf5; color:#047857;"><i class="fas fa-file-contract"></i> <?php echo $f['original_name']; ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="widget-card">
            <h3>Order Image</h3>
            <?php if (!is_field_hidden('orders', 'order_image')): ?>
                <?php if ($order['friendly_image']): ?>
                    <img src="<?php echo asset($order['friendly_image']); ?>" alt="Order Image" style="width: 100%; border-radius: 8px; border: 1px solid var(--border-color);">
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; border: 1px dashed var(--border-color); border-radius: 8px; color: gray;">
                        <i class="fas fa-image fa-3x" style="margin-bottom:10px;"></i><br>No image uploaded
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <p style="color:gray; font-size:13px;">Hidden by policy</p>
            <?php endif; ?>
        </div>
        
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-history"></i> Status Timeline</h3>
            <div style="max-height: 400px; overflow-y: auto; padding-right: 10px;">
                <?php if (empty($status_history)): ?>
                    <p style="color: gray; font-size: 13px;">No status history recorded.</p>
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

        <div class="widget-card" style="margin-top: 20px;">
            <h3>Audit Info</h3>
            <p style="font-size: 13px;"><strong>Created:</strong><br><?php echo date('d-M-Y H:i', strtotime($order['created_at'])); ?></p>
            <p style="font-size: 13px;"><strong>Last Update:</strong><br><?php echo date('d-M-Y H:i', strtotime($order['updated_at'])); ?></p>
        </div>
    </div>
</div>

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
.badge {
    padding: 2px 8px;
    background: #eee;
    border-radius: 4px;
    font-size: 12px;
}
</style>

<?php require_once '../../includes/footer.php'; ?>
