<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

ensure_system_schema($pdo);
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

// Handle POST actions for FERs and Hearings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'add_fer') {
            $stmt = $pdo->prepare("INSERT INTO order_fers (order_id, receipt_date, response_ready_date, due_date, status_id, invoice_number, amount_received, gst_amount, payment_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $_POST['receipt_date'] ?: null,
                $_POST['response_ready_date'] ?: null,
                $_POST['due_date'] ?: null,
                $_POST['status_id'] ?: null,
                $_POST['invoice_number'] ?: null,
                $_POST['amount_received'] ?: 0,
                $_POST['gst_amount'] ?: 0,
                $_POST['payment_date'] ?: null,
                $_POST['notes'] ?: null
            ]);
            set_flash('success', 'FER added successfully.');
            redirect('admin/orders/view.php?id=' . $id);
        } elseif ($_POST['action'] === 'delete_fer') {
            $fer_id = (int)$_POST['fer_id'];
            $pdo->prepare("DELETE FROM order_fers WHERE id = ? AND order_id = ?")->execute([$fer_id, $id]);
            set_flash('success', 'FER deleted successfully.');
            redirect('admin/orders/view.php?id=' . $id);
        } elseif ($_POST['action'] === 'add_hearing') {
            $stmt = $pdo->prepare("INSERT INTO order_hearings (order_id, notice_received_date, hearing_date, response_ready_date, status_id, invoice_number, amount_received, gst_amount, payment_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $_POST['notice_received_date'] ?: null,
                $_POST['hearing_date'] ?: null,
                $_POST['response_ready_date'] ?: null,
                $_POST['status_id'] ?: null,
                $_POST['invoice_number'] ?: null,
                $_POST['amount_received'] ?: 0,
                $_POST['gst_amount'] ?: 0,
                $_POST['payment_date'] ?: null,
                $_POST['notes'] ?: null
            ]);
            set_flash('success', 'Hearing added successfully.');
            redirect('admin/orders/view.php?id=' . $id);
        } elseif ($_POST['action'] === 'delete_hearing') {
            $hearing_id = (int)$_POST['hearing_id'];
            $pdo->prepare("DELETE FROM order_hearings WHERE id = ? AND order_id = ?")->execute([$hearing_id, $id]);
            set_flash('success', 'Hearing deleted successfully.');
            redirect('admin/orders/view.php?id=' . $id);
        }
    } catch (Exception $e) {
        set_flash('error', 'Error: ' . $e->getMessage());
        redirect('admin/orders/view.php?id=' . $id);
    }
}

// Fetch FERs
$stmt = $pdo->prepare("SELECT f.*, s.status_name FROM order_fers f LEFT JOIN fer_statuses s ON f.status_id = s.id WHERE f.order_id = ? ORDER BY f.created_at ASC");
$stmt->execute([$id]);
$fers = $stmt->fetchAll();

// Fetch Hearings
$stmt = $pdo->prepare("SELECT h.*, s.status_name FROM order_hearings h LEFT JOIN hearing_statuses s ON h.status_id = s.id WHERE h.order_id = ? ORDER BY h.created_at ASC");
$stmt->execute([$id]);
$hearings = $stmt->fetchAll();

// Fetch Options for forms
$fer_statuses = $pdo->query("SELECT * FROM fer_statuses ORDER BY id ASC")->fetchAll();
$hearing_statuses = $pdo->query("SELECT * FROM hearing_statuses ORDER BY id ASC")->fetchAll();

// Fetch Scopes
$stmt_scope = $pdo->prepare("SELECT s.scope_name FROM order_scopes os JOIN scope_options s ON os.scope_id = s.id WHERE os.order_id = ?");
$stmt_scope->execute([$id]);
$order_scopes = $stmt_scope->fetchAll(PDO::FETCH_COLUMN);

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <?php
    $display_title = '';
    if (!is_field_hidden('orders', 'order_ref')) {
        $display_title .= htmlspecialchars($order['order_ref']);
    }
    if (!is_field_hidden('orders', 'friendly_name') && $order['friendly_name']) {
        $display_title = htmlspecialchars($order['friendly_name']);
    }
    if (!is_field_hidden('orders', 'title') && $order['title']) {
        $display_title .= ($display_title ? ' — ' : '') . htmlspecialchars($order['title']);
    }
    if (!$display_title) {
        $display_title = 'Order Details';
    }
    ?>
    <h1>Order Detail: <?php echo $display_title; ?></h1>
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

                <?php if (!is_field_hidden('orders', 'friendly_name') && $order['friendly_name']): ?>
                <p><strong>Friendly Name:</strong><br><?php echo htmlspecialchars($order['friendly_name']); ?></p>
                <?php endif; ?>

                <?php if (!is_field_hidden('orders', 'title') && $order['title']): ?>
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

            <?php if (!empty($order_scopes)): ?>
            <div style="margin-top:15px; border-top: 1px solid var(--border-color); padding-top:10px;">
                <p><strong>Scope:</strong></p>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <?php foreach ($order_scopes as $scope): ?>
                        <span style="background: #e2e8f0; color: #475569; padding: 4px 10px; border-radius: 12px; font-size: 13px; font-weight: 500; border: 1px solid #cbd5e1;"><?php echo htmlspecialchars($scope); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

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
                <h3><i class="fas fa-tasks"></i> Section 2: Work Details <?php echo !is_field_hidden('orders', 'work_type') ? '(' . htmlspecialchars($order['work_type']) . ')' : ''; ?></h3>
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
        <?php 
        $show_desc = !is_field_hidden('orders', 'description') && $order['description'];
        $show_notes = !is_field_hidden('orders', 'notes') && $order['notes'];
        $show_inst_client = !is_field_hidden('orders', 'instructions_client');
        $show_inst_is = !is_field_hidden('orders', 'instructions_is');
        $show_inst_vendor = !is_field_hidden('orders', 'instructions_vendor');
        
        if ($show_desc || $show_notes || $show_inst_client || $show_inst_is || $show_inst_vendor): 
        ?>
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-align-left"></i> Description, Notes &amp; Instructions</h3>
            <?php if ($show_desc): ?><p><strong>Description:</strong><br><?php echo nl2br(htmlspecialchars($order['description'])); ?></p><?php endif; ?>
            <?php if ($show_notes): ?><p><strong>Notes:</strong><br><?php echo nl2br(htmlspecialchars($order['notes'])); ?></p><?php endif; ?>
            
            <?php if ($show_inst_client || $show_inst_is || $show_inst_vendor): ?>
            <div style="display: grid; grid-template-columns: repeat(<?php echo ($show_inst_client?1:0)+($show_inst_is?1:0)+($show_inst_vendor?1:0); ?>, 1fr); gap: 15px; margin-top: 10px;">
                <?php if ($show_inst_client): ?>
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From Client</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_client'] ? nl2br(htmlspecialchars($order['instructions_client'])) : '—'; ?></span></div>
                <?php endif; ?>
                <?php if ($show_inst_is): ?>
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From IS (Internal)</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_is'] ? nl2br(htmlspecialchars($order['instructions_is'])) : '—'; ?></span></div>
                <?php endif; ?>
                <?php if ($show_inst_vendor): ?>
                <div style="background:#f8fafc; padding:10px; border-radius:8px;"><strong>From Vendor</strong><br><span style="font-size:13px; color:#475569;"><?php echo $order['instructions_vendor'] ? nl2br(htmlspecialchars($order['instructions_vendor'])) : '—'; ?></span></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Lifecycle Tracking -->
        <?php 
        $show_filing = !is_field_hidden('orders', 'date_of_filing');
        $show_publish = !is_field_hidden('orders', 'date_of_publish');
        $show_granted = !is_field_hidden('orders', 'is_granted');
        $show_review = !is_field_hidden('orders', 'review_status');
        
        if ($show_filing || $show_publish || $show_granted || $show_review):
        ?>
        <div class="widget-card" style="margin-top: 20px;">
            <h3><i class="fas fa-stream"></i> Lifecycle &amp; Status Tracking</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <?php if ($show_filing): ?>
                <p><strong>Date of Filing:</strong><br><?php echo $order['date_of_filing'] ? date('d-M-Y', strtotime($order['date_of_filing'])) : '-'; ?></p>
                <?php endif; ?>
                <?php if ($show_publish): ?>
                <p><strong>Date of Publish:</strong><br><?php echo $order['date_of_publish'] ? date('d-M-Y', strtotime($order['date_of_publish'])) : '-'; ?></p>
                <?php endif; ?>
                <?php if ($show_granted): ?>
                <p><strong>Is Granted:</strong><br><?php echo htmlspecialchars($order['is_granted'] ?? 'Pending'); ?></p>
                <?php endif; ?>
                <?php if ($show_review): ?>
                <p><strong>Review Status:</strong><br><?php echo htmlspecialchars($order['review_status'] ?? 'Not Started'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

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

            <?php 
            $show_sf1 = !is_field_hidden('orders', 'signed_form1');
            $show_poa = !is_field_hidden('orders', 'poa');
            if ($show_sf1 || $show_poa): 
            ?>
            <div style="margin-top:15px; border-top:1px solid var(--border-color); padding-top:10px;">
                <?php if ($show_sf1): ?>
                <p><strong>Signed Form 1:</strong></p>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php if (isset($grouped_files['Signed Form 1'])): foreach ($grouped_files['Signed Form 1'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file-signature"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($show_poa): ?>
                <p style="margin-top:10px;"><strong>POA:</strong></p>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php if (isset($grouped_files['POA'])): foreach ($grouped_files['POA'] as $f): ?>
                        <a href="<?php echo asset($f['file_path']); ?>" target="_blank" class="document-badge"><i class="fas fa-file-contract"></i> <?php echo htmlspecialchars($f['original_name']); ?></a>
                    <?php endforeach; else: echo '<span style="color:gray;">None</span>'; endif; ?>
                </div>
                <?php endif; ?>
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

        <!-- Section: FERs -->
        <div class="widget-card" style="margin-top: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 15px;">
                <h3 style="margin: 0;"><i class="fas fa-file-alt"></i> Examination Responses (FER)</h3>
                <button type="button" class="btn btn-primary" style="padding: 6px 12px; font-size: 13px;" onclick="document.getElementById('modalAddFER').style.display='flex'">Add FER</button>
            </div>
            
            <?php if (empty($fers)): ?>
                <p style="color: gray; font-size: 13px; text-align: center; padding: 20px;">No FERs recorded yet.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 15px;">
                    <?php foreach ($fers as $i => $fer): ?>
                        <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 15px; background: #f8fafc; position: relative;">
                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this FER?');" style="position: absolute; right: 15px; top: 15px;">
                                <input type="hidden" name="action" value="delete_fer">
                                <input type="hidden" name="fer_id" value="<?php echo $fer['id']; ?>">
                                <button type="submit" style="background: none; border: none; color: #ef4444; cursor: pointer; font-size: 16px;" title="Delete FER"><i class="fas fa-trash"></i></button>
                            </form>
                            <h4 style="margin: 0 0 10px 0; color: var(--primary-blue);">FER #<?php echo $i + 1; ?> <?php if ($fer['status_name']): ?><span class="badge" style="font-size:11px; margin-left:10px;"><?php echo htmlspecialchars($fer['status_name']); ?></span><?php endif; ?></h4>
                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; font-size: 13px;">
                                <p style="margin: 0;"><strong>Receipt Date:</strong><br><?php echo $fer['receipt_date'] ? date('d-M-Y', strtotime($fer['receipt_date'])) : '-'; ?></p>
                                <p style="margin: 0;"><strong>Response Ready:</strong><br><?php echo $fer['response_ready_date'] ? date('d-M-Y', strtotime($fer['response_ready_date'])) : '-'; ?></p>
                                <p style="margin: 0;"><strong>Due Date:</strong><br><?php echo $fer['due_date'] ? date('d-M-Y', strtotime($fer['due_date'])) : '-'; ?></p>
                            </div>
                            <div style="margin-top: 10px; border-top: 1px dashed #cbd5e1; padding-top: 10px;">
                                <h5 style="margin: 0 0 5px 0; color: #475569;">Payment Info (Optional)</h5>
                                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; font-size: 13px;">
                                    <p style="margin: 0;"><strong>Invoice:</strong><br><?php echo htmlspecialchars($fer['invoice_number'] ?: '-'); ?></p>
                                    <p style="margin: 0;"><strong>Amount:</strong><br>₹<?php echo number_format($fer['amount_received'], 2); ?></p>
                                    <p style="margin: 0;"><strong>GST:</strong><br>₹<?php echo number_format($fer['gst_amount'], 2); ?></p>
                                    <p style="margin: 0;"><strong>Paid On:</strong><br><?php echo $fer['payment_date'] ? date('d-M-Y', strtotime($fer['payment_date'])) : '-'; ?></p>
                                </div>
                            </div>
                            <?php if ($fer['notes']): ?>
                                <div style="margin-top: 10px; background: white; padding: 10px; border-radius: 4px; font-size: 12px; border: 1px solid #e2e8f0; color: #334155;">
                                    <strong>Notes:</strong><br><?php echo nl2br(htmlspecialchars($fer['notes'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Section: Hearings -->
        <div class="widget-card" style="margin-top: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 15px;">
                <h3 style="margin: 0;"><i class="fas fa-gavel"></i> Hearings</h3>
                <button type="button" class="btn btn-primary" style="padding: 6px 12px; font-size: 13px;" onclick="document.getElementById('modalAddHearing').style.display='flex'">Add Hearing</button>
            </div>
            
            <?php if (empty($hearings)): ?>
                <p style="color: gray; font-size: 13px; text-align: center; padding: 20px;">No Hearings recorded yet.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 15px;">
                    <?php foreach ($hearings as $i => $hearing): ?>
                        <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 15px; background: #f8fafc; position: relative;">
                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this Hearing?');" style="position: absolute; right: 15px; top: 15px;">
                                <input type="hidden" name="action" value="delete_hearing">
                                <input type="hidden" name="hearing_id" value="<?php echo $hearing['id']; ?>">
                                <button type="submit" style="background: none; border: none; color: #ef4444; cursor: pointer; font-size: 16px;" title="Delete Hearing"><i class="fas fa-trash"></i></button>
                            </form>
                            <h4 style="margin: 0 0 10px 0; color: var(--primary-blue);">Hearing #<?php echo $i + 1; ?> <?php if ($hearing['status_name']): ?><span class="badge" style="font-size:11px; margin-left:10px;"><?php echo htmlspecialchars($hearing['status_name']); ?></span><?php endif; ?></h4>
                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; font-size: 13px;">
                                <p style="margin: 0;"><strong>Notice Received:</strong><br><?php echo $hearing['notice_received_date'] ? date('d-M-Y', strtotime($hearing['notice_received_date'])) : '-'; ?></p>
                                <p style="margin: 0;"><strong>Hearing Date:</strong><br><?php echo $hearing['hearing_date'] ? date('d-M-Y', strtotime($hearing['hearing_date'])) : '-'; ?></p>
                                <p style="margin: 0;"><strong>Response Ready:</strong><br><?php echo $hearing['response_ready_date'] ? date('d-M-Y', strtotime($hearing['response_ready_date'])) : '-'; ?></p>
                            </div>
                            <div style="margin-top: 10px; border-top: 1px dashed #cbd5e1; padding-top: 10px;">
                                <h5 style="margin: 0 0 5px 0; color: #475569;">Payment Info (Optional)</h5>
                                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; font-size: 13px;">
                                    <p style="margin: 0;"><strong>Invoice:</strong><br><?php echo htmlspecialchars($hearing['invoice_number'] ?: '-'); ?></p>
                                    <p style="margin: 0;"><strong>Amount:</strong><br>₹<?php echo number_format($hearing['amount_received'], 2); ?></p>
                                    <p style="margin: 0;"><strong>GST:</strong><br>₹<?php echo number_format($hearing['gst_amount'], 2); ?></p>
                                    <p style="margin: 0;"><strong>Paid On:</strong><br><?php echo $hearing['payment_date'] ? date('d-M-Y', strtotime($hearing['payment_date'])) : '-'; ?></p>
                                </div>
                            </div>
                            <?php if ($hearing['notes']): ?>
                                <div style="margin-top: 10px; background: white; padding: 10px; border-radius: 4px; font-size: 12px; border: 1px solid #e2e8f0; color: #334155;">
                                    <strong>Notes:</strong><br><?php echo nl2br(htmlspecialchars($hearing['notes'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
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
</div>

<!-- Modal: Add FER -->
<div id="modalAddFER" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--card-bg); width: 100%; max-width: 600px; border-radius: 8px; padding: 20px; max-height: 90vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">Add Examination Response (FER)</h3>
            <button type="button" onclick="document.getElementById('modalAddFER').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add_fer">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                <div class="form-group">
                    <label class="form-label">Receipt Date</label>
                    <input type="date" name="receipt_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Response Ready Date</label>
                    <input type="date" name="response_ready_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Due Date</label>
                    <input type="date" name="due_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status_id" class="form-input">
                        <option value="">Select Status</option>
                        <?php foreach ($fer_statuses as $s): ?>
                            <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['status_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h4 style="margin: 20px 0 10px; border-top: 1px solid var(--border-color); padding-top: 15px;">Payment Details (Optional)</h4>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                <div class="form-group">
                    <label class="form-label">Invoice Number</label>
                    <input type="text" name="invoice_number" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Date</label>
                    <input type="date" name="payment_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Amount Received</label>
                    <input type="number" step="0.01" name="amount_received" class="form-input" value="0">
                </div>
                <div class="form-group">
                    <label class="form-label">GST Amount</label>
                    <input type="number" step="0.01" name="gst_amount" class="form-input" value="0">
                </div>
            </div>

            <div class="form-group" style="margin-top: 15px;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="3"></textarea>
            </div>

            <div style="margin-top: 20px; text-align: right;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalAddFER').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary" style="margin-left: 10px;">Save FER</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Add Hearing -->
<div id="modalAddHearing" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--card-bg); width: 100%; max-width: 600px; border-radius: 8px; padding: 20px; max-height: 90vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">Add Hearing</h3>
            <button type="button" onclick="document.getElementById('modalAddHearing').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add_hearing">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                <div class="form-group">
                    <label class="form-label">Notice Received Date</label>
                    <input type="date" name="notice_received_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Hearing Date</label>
                    <input type="date" name="hearing_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Response Ready Date</label>
                    <input type="date" name="response_ready_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status_id" class="form-input">
                        <option value="">Select Status</option>
                        <?php foreach ($hearing_statuses as $s): ?>
                            <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['status_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h4 style="margin: 20px 0 10px; border-top: 1px solid var(--border-color); padding-top: 15px;">Payment Details (Optional)</h4>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                <div class="form-group">
                    <label class="form-label">Invoice Number</label>
                    <input type="text" name="invoice_number" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Payment Date</label>
                    <input type="date" name="payment_date" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Amount Received</label>
                    <input type="number" step="0.01" name="amount_received" class="form-input" value="0">
                </div>
                <div class="form-group">
                    <label class="form-label">GST Amount</label>
                    <input type="number" step="0.01" name="gst_amount" class="form-input" value="0">
                </div>
            </div>

            <div class="form-group" style="margin-top: 15px;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="3"></textarea>
            </div>

            <div style="margin-top: 20px; text-align: right;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalAddHearing').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary" style="margin-left: 10px;">Save Hearing</button>
            </div>
        </form>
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
