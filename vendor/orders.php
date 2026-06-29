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

// Flag to check if there are any fields the vendor is allowed to write
$has_writeable_fields = false;
$fields_to_check = [
    'order_onboarding_date', 'order_ref', 'friendly_name', 'title', 'client_id',
    'order_documents', 'customer_invoice', 'work_type', 'status', 'expected_completion_date',
    'expected_payment_date', 'total_invoice_value', 'gst_govt_fees', 'country', 'order_image',
    'description', 'notes', 'instructions_client', 'instructions_is', 'instructions_vendor',
    'date_of_filing', 'date_of_publish', 'is_granted', 'review_status', 'pct_expiry_date',
    'pct_reminder_preference', 'signed_form1', 'poa', 'vendor_id', 'vendor_onboarding_date',
    'is_commission_eligible', 'amount_to_pay_vendor', 'amount_paid_vendor', 'vendor_payment_expected_date',
    'vendor_expected_completion_date', 'date_of_completion', 'application_number', 'diary_date',
    'date_filing_po', 'lawyer_ref_number'
];
foreach ($fields_to_check as $f) {
    if (!is_field_hidden('orders', $f) && !is_field_readonly('orders', $f)) {
        $has_writeable_fields = true;
        break;
    }
}

// Fetch Clients & Vendors with PoC names for dropdowns
$clients = $pdo->query("SELECT c.id, c.company_name, cc.name AS poc_name FROM clients c LEFT JOIN client_contacts cc ON c.id = cc.client_id AND cc.is_deleted = 0 WHERE c.is_deleted = 0 GROUP BY c.id ORDER BY c.company_name ASC")->fetchAll();
$vendors = $pdo->query("SELECT v.id, v.company_name, vc.name AS poc_name, vc.area_of_expertise FROM vendors v LEFT JOIN vendor_contacts vc ON v.id = vc.vendor_id AND vc.is_deleted = 0 WHERE v.is_deleted = 0 GROUP BY v.id ORDER BY v.company_name ASC")->fetchAll();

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

    $page_title = "Order Details: " . htmlspecialchars($ref);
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

function render_existing_files_local($grouped_files, $type, $disabled = false) {
    if (empty($grouped_files[$type])) return '';
    $html = '<div style="margin-bottom:8px;font-size:13px;">';
    foreach ($grouped_files[$type] as $f) {
        $html .= '<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">'
            . '<a href="' . asset($f['file_path']) . '" target="_blank" style="color:var(--primary-blue);text-decoration:none;">📎 ' . htmlspecialchars($f['original_name']) . '</a>';
        if (!$disabled) {
            $html .= '<label style="color:#dc3545;font-size:12px;cursor:pointer;margin-left:8px;"><input type="checkbox" name="delete_files[]" value="' . (int)$f['id'] . '"> remove</label>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    return $html;
}

$is_view_mode = (isset($_GET['mode']) && $_GET['mode'] === 'view');

// POST handler for saving edits
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ref && isset($order) && !$is_view_mode) {
    try {
        $pdo->beginTransaction();
        
        $client_id_val = is_field_readonly('orders', 'client_id') || is_field_hidden('orders', 'client_id') ? (int)$order['client_id'] : (int)$_POST['client_id'];
        $order_onboarding_date = is_field_readonly('orders', 'order_onboarding_date') || is_field_hidden('orders', 'order_onboarding_date') ? $order['order_onboarding_date'] : $_POST['order_onboarding_date'];
        $order_ref = is_field_readonly('orders', 'order_ref') || is_field_hidden('orders', 'order_ref') ? $order['order_ref'] : sanitize($_POST['order_ref']);
        $work_type = is_field_readonly('orders', 'work_type') || is_field_hidden('orders', 'work_type') ? $order['work_type'] : $_POST['work_type'];
        $status = is_field_readonly('orders', 'status') || is_field_hidden('orders', 'status') ? $order['status'] : $_POST['status'];

        $friendly_name = is_field_readonly('orders', 'friendly_name') || is_field_hidden('orders', 'friendly_name') ? $order['friendly_name'] : sanitize($_POST['friendly_name'] ?? '');
        $title = is_field_readonly('orders', 'title') || is_field_hidden('orders', 'title') ? $order['title'] : sanitize($_POST['title'] ?? '');
        $description = is_field_readonly('orders', 'description') || is_field_hidden('orders', 'description') ? $order['description'] : ($_POST['description'] ?? '');
        $notes = is_field_readonly('orders', 'notes') || is_field_hidden('orders', 'notes') ? $order['notes'] : ($_POST['notes'] ?? '');
        $instructions_client = is_field_readonly('orders', 'instructions_client') || is_field_hidden('orders', 'instructions_client') ? $order['instructions_client'] : ($_POST['instructions_client'] ?? '');
        $instructions_is = is_field_readonly('orders', 'instructions_is') || is_field_hidden('orders', 'instructions_is') ? $order['instructions_is'] : ($_POST['instructions_is'] ?? '');
        $instructions_vendor = is_field_readonly('orders', 'instructions_vendor') || is_field_hidden('orders', 'instructions_vendor') ? $order['instructions_vendor'] : ($_POST['instructions_vendor'] ?? '');
        $date_of_filing = is_field_readonly('orders', 'date_of_filing') || is_field_hidden('orders', 'date_of_filing') ? $order['date_of_filing'] : ($_POST['date_of_filing'] ?: null);
        $date_of_publish = is_field_readonly('orders', 'date_of_publish') || is_field_hidden('orders', 'date_of_publish') ? $order['date_of_publish'] : ($_POST['date_of_publish'] ?: null);
        $is_granted = is_field_readonly('orders', 'is_granted') || is_field_hidden('orders', 'is_granted') ? $order['is_granted'] : (in_array($_POST['is_granted'] ?? '', ['Yes','No','Pending'], true) ? $_POST['is_granted'] : 'Pending');
        $review_status = is_field_readonly('orders', 'review_status') || is_field_hidden('orders', 'review_status') ? $order['review_status'] : (in_array($_POST['review_status'] ?? '', ['Not Started','Under Review','Completed'], true) ? $_POST['review_status'] : 'Not Started');

        $expected_completion_date = is_field_readonly('orders', 'expected_completion_date') || is_field_hidden('orders', 'expected_completion_date') ? $order['expected_completion_date'] : ($_POST['expected_completion_date'] ?: null);
        $expected_payment_date = is_field_readonly('orders', 'expected_payment_date') || is_field_hidden('orders', 'expected_payment_date') ? $order['expected_payment_date'] : ($_POST['expected_payment_date'] ?: null);
        $total_invoice_value = is_field_readonly('orders', 'total_invoice_value') || is_field_hidden('orders', 'total_invoice_value') ? (float)$order['total_invoice_value'] : (float)$_POST['total_invoice_value'];
        $gst_govt_fees = is_field_readonly('orders', 'gst_govt_fees') || is_field_hidden('orders', 'gst_govt_fees') ? (float)$order['gst_govt_fees'] : (float)$_POST['gst_govt_fees'];
        $country = is_field_readonly('orders', 'country') || is_field_hidden('orders', 'country') ? $order['country'] : sanitize($_POST['country']);
        
        $vendor_id_val = is_field_readonly('orders', 'vendor_id') || is_field_hidden('orders', 'vendor_id') ? (!empty($order['vendor_id']) ? (int)$order['vendor_id'] : null) : (!empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null);
        $vendor_onboarding_date = is_field_readonly('orders', 'vendor_onboarding_date') || is_field_hidden('orders', 'vendor_onboarding_date') ? $order['vendor_onboarding_date'] : (!empty($_POST['vendor_onboarding_date']) ? $_POST['vendor_onboarding_date'] : null);
        $is_commission_eligible = is_field_readonly('orders', 'is_commission_eligible') || is_field_hidden('orders', 'is_commission_eligible') ? $order['is_commission_eligible'] : (isset($_POST['is_commission_eligible']) ? 1 : 0);

        $amount_to_pay_vendor = is_field_readonly('orders', 'amount_to_pay_vendor') || is_field_hidden('orders', 'amount_to_pay_vendor') ? (float)$order['amount_to_pay_vendor'] : (float)($_POST['amount_to_pay_vendor'] ?? 0);
        $amount_paid_vendor = is_field_readonly('orders', 'amount_paid_vendor') || is_field_hidden('orders', 'amount_paid_vendor') ? (float)$order['amount_paid_vendor'] : (float)($_POST['amount_paid_vendor'] ?? 0);
        $vendor_payment_expected_date = is_field_readonly('orders', 'vendor_payment_expected_date') || is_field_hidden('orders', 'vendor_payment_expected_date') ? $order['vendor_payment_expected_date'] : ($_POST['vendor_payment_expected_date'] ?: null);
        $vendor_expected_completion_date = is_field_readonly('orders', 'vendor_expected_completion_date') || is_field_hidden('orders', 'vendor_expected_completion_date') ? $order['vendor_expected_completion_date'] : ($_POST['vendor_expected_completion_date'] ?: null);

        $date_of_completion = is_field_readonly('orders', 'date_of_completion') || is_field_hidden('orders', 'date_of_completion') ? $order['date_of_completion'] : ($_POST['date_of_completion'] ?: null);
        $application_number = is_field_readonly('orders', 'application_number') || is_field_hidden('orders', 'application_number') ? $order['application_number'] : sanitize($_POST['application_number'] ?? '');
        $diary_date = is_field_readonly('orders', 'diary_date') || is_field_hidden('orders', 'diary_date') ? $order['diary_date'] : ($_POST['diary_date'] ?: null);
        $date_filing_po = is_field_readonly('orders', 'date_filing_po') || is_field_hidden('orders', 'date_filing_po') ? $order['date_filing_po'] : ($_POST['date_filing_po'] ?: null);
        $lawyer_ref_number = is_field_readonly('orders', 'lawyer_ref_number') || is_field_hidden('orders', 'lawyer_ref_number') ? $order['lawyer_ref_number'] : sanitize($_POST['lawyer_ref_number'] ?? '');

        $pct_expiry_date = is_field_readonly('orders', 'pct_expiry_date') || is_field_hidden('orders', 'pct_expiry_date') ? $order['pct_expiry_date'] : ($_POST['pct_expiry_date'] ?: null);
        $pct_reminder_preference = is_field_readonly('orders', 'pct_reminder_preference') || is_field_hidden('orders', 'pct_reminder_preference') ? $order['pct_reminder_preference'] : (($pct_expiry_date !== null && !empty($_POST['pct_reminder_preference'])) ? $_POST['pct_reminder_preference'] : null);

        $friendly_image = $order['friendly_image'];
        if (!is_field_readonly('orders', 'order_image') && !is_field_hidden('orders', 'order_image')) {
            if (isset($_FILES['order_image']) && $_FILES['order_image']['error'] === 0) {
                $upload_dir = '../uploads/orders/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                $filename = build_unique_filename($upload_dir, $_FILES['order_image']['name'], 'img_');
                if (move_uploaded_file($_FILES['order_image']['tmp_name'], $upload_dir . $filename)) {
                    $friendly_image = 'uploads/orders/' . $filename;
                }
            }
        }

        $stmt = $pdo->prepare("UPDATE orders SET client_id = ?, order_ref = ?, friendly_name = ?, title = ?, description = ?, notes = ?, instructions_client = ?, instructions_is = ?, instructions_vendor = ?, date_of_filing = ?, date_of_publish = ?, is_granted = ?, review_status = ?, status = ?, work_type = ?, country = ?, order_onboarding_date = ?, expected_completion_date = ?, expected_payment_date = ?, total_invoice_value = ?, gst_govt_fees = ?, friendly_image = ?, vendor_id = ?, vendor_onboarding_date = ?, is_commission_eligible = ?, amount_to_pay_vendor = ?, amount_paid_vendor = ?, vendor_payment_expected_date = ?, vendor_expected_completion_date = ?, date_of_completion = ?, application_number = ?, diary_date = ?, date_filing_po = ?, lawyer_ref_number = ?, pct_expiry_date = ?, pct_reminder_preference = ? WHERE id = ?");
        $stmt->execute([
            $client_id_val, $order_ref, $friendly_name, $title, $description, $notes, $instructions_client, $instructions_is, $instructions_vendor, $date_of_filing, $date_of_publish, $is_granted, $review_status,
            $status, $work_type, $country, $order_onboarding_date, $expected_completion_date, $expected_payment_date, $total_invoice_value, $gst_govt_fees, $friendly_image, $vendor_id_val, $vendor_onboarding_date, $is_commission_eligible,
            $amount_to_pay_vendor, $amount_paid_vendor, $vendor_payment_expected_date, $vendor_expected_completion_date, $date_of_completion, $application_number, $diary_date, $date_filing_po, $lawyer_ref_number, $pct_expiry_date, $pct_reminder_preference, $order['id']
        ]);

        // Handle file removals
        if (!empty($_POST['delete_files']) && is_array($_POST['delete_files'])) {
            $del = $pdo->prepare("UPDATE order_files SET is_deleted = 1 WHERE id = ? AND order_id = ?");
            foreach ($_POST['delete_files'] as $fid) {
                $del->execute([(int)$fid, $order['id']]);
            }
        }

        // Handle File Uploads
        function handle_order_files_local($pdo, $order_id, $files, $type) {
            if (!$files || empty($files['name'][0])) return;
            $upload_dir = '../uploads/orders/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            foreach ($files['name'] as $i => $name) {
                if ($files['error'][$i] === 0) {
                    $filename = build_unique_filename($upload_dir, $name, 'doc_');
                    if (move_uploaded_file($files['tmp_name'][$i], $upload_dir . $filename)) {
                        $db_path = 'uploads/orders/' . $filename;
                        $stmt = $pdo->prepare("INSERT INTO order_files (order_id, file_type, file_path, original_name) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$order_id, $type, $db_path, $name]);
                    }
                }
            }
        }

        if (!is_field_readonly('orders', 'order_documents')) handle_order_files_local($pdo, $order['id'], $_FILES['order_documents'] ?? null, 'Order Document');
        if (!is_field_readonly('orders', 'customer_invoice')) handle_order_files_local($pdo, $order['id'], $_FILES['customer_invoice'] ?? null, 'Customer Invoice');
        if (!is_field_readonly('orders', 'work_documents')) handle_order_files_local($pdo, $order['id'], $_FILES['work_documents'] ?? null, 'Work Document');
        if (!is_field_readonly('orders', 'signed_form1')) handle_order_files_local($pdo, $order['id'], $_FILES['signed_form1'] ?? null, 'Signed Form 1');
        if (!is_field_readonly('orders', 'poa')) handle_order_files_local($pdo, $order['id'], $_FILES['poa'] ?? null, 'POA');

        // Status Timeline Change
        if (!is_field_readonly('orders', 'status') && !is_field_hidden('orders', 'status')) {
            $status_date = $_POST['status_date'] ?: date('Y-m-d');
            $status_comment = sanitize($_POST['status_comment'] ?? '');
            if (!empty($status_comment)) {
                $stmt = $pdo->prepare("INSERT INTO order_status_history (order_id, status, status_date, comment) VALUES (?, ?, ?, ?)");
                $stmt->execute([$order['id'], $status, $status_date, $status_comment]);
            }
        }

        $pdo->commit();
        set_flash('success', 'Order updated successfully.');
        redirect('vendor/orders.php?ref=' . $ref);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = "Update Error: " . $e->getMessage();
    }
}

require_once '../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1><?php echo $page_title; ?></h1>
    <?php if ($ref): ?>
        <a href="orders.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
    <?php endif; ?>
</div>

<?php if (isset($error) && $error): ?>
    <div style="background:#fee2e2; color:#991b1b; padding:15px; border-radius:8px; border:1px solid #fca5a5; margin-bottom:20px;"><?php echo $error; ?></div>
<?php endif; ?>

<?php if ($ref && isset($order)): ?>
    <!-- Single Order Edit / View Form -->
    <form method="POST" enctype="multipart/form-data">
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
            <div style="display: flex; flex-direction: column; gap: 20px;">
                
                <!-- Section 1: Customer & Order Info -->
                <?php 
                $s1_fields = ['order_onboarding_date', 'order_ref', 'friendly_name', 'title', 'client_id', 'order_documents', 'customer_invoice'];
                $s1_visible = false;
                foreach ($s1_fields as $f) { if (!is_field_hidden('orders', $f)) $s1_visible = true; }
                if ($s1_visible):
                ?>
                <div class="widget-card">
                    <h3>Section 1: Customer & Order Info</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Order Onboarding Date</label>
                            <input type="date" name="order_onboarding_date" class="form-input" value="<?php echo htmlspecialchars($order['order_onboarding_date']); ?>" <?php echo is_field_readonly('orders', 'order_onboarding_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                        <div class="form-group">
                            <label class="form-label">Order Reference Number</label>
                            <input type="text" name="order_ref" class="form-input" value="<?php echo htmlspecialchars($order['order_ref']); ?>" <?php echo is_field_readonly('orders', 'order_ref') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'friendly_name')): ?>
                        <div class="form-group">
                            <label class="form-label">Friendly Name</label>
                            <input type="text" name="friendly_name" class="form-input" value="<?php echo htmlspecialchars($order['friendly_name'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'friendly_name') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'title')): ?>
                        <div class="form-group">
                            <label class="form-label">Order Title</label>
                            <input type="text" name="title" class="form-input" value="<?php echo htmlspecialchars($order['title'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'title') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'client_id')): ?>
                        <div class="form-group">
                            <label class="form-label">Customer (Company-PoC)</label>
                            <select name="client_id" class="form-input" <?php echo is_field_readonly('orders', 'client_id') ? 'disabled' : ''; ?>>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo $order['client_id'] == $c['id'] ? 'selected' : ''; ?>>
                                        <?php echo decrypt_data($c['company_name']); ?> - <?php echo $c['poc_name'] ? decrypt_data($c['poc_name']) : 'No PoC'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'order_documents')): ?>
                        <div class="form-group">
                            <label class="form-label">Documents Provided</label>
                            <?php echo render_existing_files_local($grouped_files, 'Order Document', is_field_readonly('orders', 'order_documents')); ?>
                            <?php if (!is_field_readonly('orders', 'order_documents')): ?>
                                <input type="file" name="order_documents[]" class="form-input" multiple>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'customer_invoice')): ?>
                        <div class="form-group">
                            <label class="form-label">Invoice for the Customer</label>
                            <?php echo render_existing_files_local($grouped_files, 'Customer Invoice', is_field_readonly('orders', 'customer_invoice')); ?>
                            <?php if (!is_field_readonly('orders', 'customer_invoice')): ?>
                                <input type="file" name="customer_invoice[]" class="form-input" multiple>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 2: Work Details, Description & Notes -->
                <?php 
                $s2_fields = ['work_type', 'status', 'expected_completion_date', 'expected_payment_date', 'total_invoice_value', 'gst_govt_fees', 'country', 'description', 'notes'];
                $s2_visible = false;
                foreach ($s2_fields as $f) { if (!is_field_hidden('orders', $f)) $s2_visible = true; }
                if ($s2_visible):
                ?>
                <div class="widget-card">
                    <h3>Section 2: Work Details, Description & Notes</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'work_type')): ?>
                        <div class="form-group">
                            <label class="form-label">Type of Work</label>
                            <select name="work_type" class="form-input" <?php echo is_field_readonly('orders', 'work_type') ? 'disabled' : ''; ?>>
                                <?php foreach (['Patents', 'Trademarks', 'Copyrights', 'Designs', 'Consultancy', 'Audit Service', 'Agreement drafting', 'Others'] as $w): ?>
                                    <option value="<?php echo $w; ?>" <?php echo $order['work_type'] == $w ? 'selected' : ''; ?>><?php echo $w; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'status')): ?>
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-input" <?php echo is_field_readonly('orders', 'status') ? 'disabled' : ''; ?>>
                                <?php foreach (['Yet to start', 'Pending with client', 'Pending with Vendor', 'Blocked', 'Completed'] as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo $order['status'] == $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <?php if (!is_field_readonly('orders', 'status')): ?>
                        <div class="form-group">
                            <label class="form-label">Date of Change of Status</label>
                            <input type="date" name="status_date" class="form-input" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Status Comment (Required if status changed)</label>
                            <textarea name="status_comment" class="form-input" rows="1"></textarea>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Expected Completion Date</label>
                            <input type="date" name="expected_completion_date" class="form-input" value="<?php echo htmlspecialchars($order['expected_completion_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'expected_completion_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'expected_payment_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Expected Payment Date</label>
                            <input type="date" name="expected_payment_date" class="form-input" value="<?php echo htmlspecialchars($order['expected_payment_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'expected_payment_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
                        <div class="form-group">
                            <label class="form-label">Total Invoice Value (w/o GST)</label>
                            <input type="number" step="0.01" name="total_invoice_value" class="form-input" value="<?php echo htmlspecialchars($order['total_invoice_value']); ?>" <?php echo is_field_readonly('orders', 'total_invoice_value') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'gst_govt_fees')): ?>
                        <div class="form-group">
                            <label class="form-label">GST / Govt Fees</label>
                            <input type="number" step="0.01" name="gst_govt_fees" class="form-input" value="<?php echo htmlspecialchars($order['gst_govt_fees']); ?>" <?php echo is_field_readonly('orders', 'gst_govt_fees') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'country')): ?>
                        <div class="form-group">
                            <label class="form-label">Country</label>
                            <input type="text" name="country" class="form-input" value="<?php echo htmlspecialchars($order['country']); ?>" <?php echo is_field_readonly('orders', 'country') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'description')): ?>
                        <div class="form-group" style="grid-column: span 2;">
                            <label class="form-label">Order Description</label>
                            <textarea name="description" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'description') ? 'readonly' : ''; ?>><?php echo htmlspecialchars($order['description'] ?? ''); ?></textarea>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'notes')): ?>
                        <div class="form-group" style="grid-column: span 2;">
                            <label class="form-label">Order Notes</label>
                            <textarea name="notes" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'notes') ? 'readonly' : ''; ?>><?php echo htmlspecialchars($order['notes'] ?? ''); ?></textarea>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 3: Instructions -->
                <?php 
                $s3_fields = ['instructions_client', 'instructions_is', 'instructions_vendor'];
                $s3_visible = false;
                foreach ($s3_fields as $f) { if (!is_field_hidden('orders', $f)) $s3_visible = true; }
                if ($s3_visible):
                ?>
                <div class="widget-card">
                    <h3>Instructions</h3>
                    <div style="display: flex; flex-direction: column; gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'instructions_client')): ?>
                        <div class="form-group">
                            <label class="form-label">Instructions from Client</label>
                            <textarea name="instructions_client" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_client') ? 'readonly' : ''; ?>><?php echo htmlspecialchars($order['instructions_client'] ?? ''); ?></textarea>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'instructions_is')): ?>
                        <div class="form-group">
                            <label class="form-label">Instructions from IS (Internal)</label>
                            <textarea name="instructions_is" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_is') ? 'readonly' : ''; ?>><?php echo htmlspecialchars($order['instructions_is'] ?? ''); ?></textarea>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'instructions_vendor')): ?>
                        <div class="form-group">
                            <label class="form-label">Instructions from Vendor</label>
                            <textarea name="instructions_vendor" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_vendor') ? 'readonly' : ''; ?>><?php echo htmlspecialchars($order['instructions_vendor'] ?? ''); ?></textarea>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 4: Lifecycle & Status Tracking -->
                <?php 
                $s4_fields = ['date_of_filing', 'date_of_publish', 'is_granted', 'review_status'];
                $s4_visible = false;
                foreach ($s4_fields as $f) { if (!is_field_hidden('orders', $f)) $s4_visible = true; }
                if ($s4_visible):
                ?>
                <div class="widget-card">
                    <h3>Lifecycle & Status Tracking</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'date_of_filing')): ?>
                        <div class="form-group">
                            <label class="form-label">Date of Filing</label>
                            <input type="date" name="date_of_filing" class="form-input" value="<?php echo htmlspecialchars($order['date_of_filing'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_of_filing') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'date_of_publish')): ?>
                        <div class="form-group">
                            <label class="form-label">Date of Publish</label>
                            <input type="date" name="date_of_publish" class="form-input" value="<?php echo htmlspecialchars($order['date_of_publish'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_of_publish') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'is_granted')): ?>
                        <div class="form-group">
                            <label class="form-label">Is Granted?</label>
                            <select name="is_granted" class="form-input" <?php echo is_field_readonly('orders', 'is_granted') ? 'disabled' : ''; ?>>
                                <option value="Pending" <?php echo $order['is_granted'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="Yes" <?php echo $order['is_granted'] === 'Yes' ? 'selected' : ''; ?>>Yes</option>
                                <option value="No" <?php echo $order['is_granted'] === 'No' ? 'selected' : ''; ?>>No</option>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'review_status')): ?>
                        <div class="form-group">
                            <label class="form-label">Review Status</label>
                            <select name="review_status" class="form-input" <?php echo is_field_readonly('orders', 'review_status') ? 'disabled' : ''; ?>>
                                <option value="Not Started" <?php echo $order['review_status'] === 'Not Started' ? 'selected' : ''; ?>>Not Started</option>
                                <option value="Under Review" <?php echo $order['review_status'] === 'Under Review' ? 'selected' : ''; ?>>Under Review</option>
                                <option value="Completed" <?php echo $order['review_status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 5: PCT Information & Reminders -->
                <?php 
                $s5_fields = ['pct_expiry_date', 'pct_reminder_preference'];
                $s5_visible = false;
                foreach ($s5_fields as $f) { if (!is_field_hidden('orders', $f)) $s5_visible = true; }
                if ($s5_visible):
                ?>
                <div class="widget-card">
                    <h3>PCT Information & Reminders</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'pct_expiry_date')): ?>
                        <div class="form-group">
                            <label class="form-label">PCT Expiry Date</label>
                            <input type="date" name="pct_expiry_date" class="form-input" value="<?php echo htmlspecialchars($order['pct_expiry_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'pct_expiry_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'pct_reminder_preference')): ?>
                        <div class="form-group">
                            <label class="form-label">Reminder Preference</label>
                            <select name="pct_reminder_preference" class="form-input" <?php echo is_field_readonly('orders', 'pct_reminder_preference') ? 'disabled' : ''; ?>>
                                <option value="">Select Option</option>
                                <option value="1 month before" <?php echo $order['pct_reminder_preference'] === '1 month before' ? 'selected' : ''; ?>>1 month before</option>
                                <option value="2 months before" <?php echo $order['pct_reminder_preference'] === '2 months before' ? 'selected' : ''; ?>>2 months before</option>
                                <option value="3 months before" <?php echo $order['pct_reminder_preference'] === '3 months before' ? 'selected' : ''; ?>>3 months before</option>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 6: Additional Documents -->
                <?php 
                $s6_fields = ['signed_form1', 'poa'];
                $s6_visible = false;
                foreach ($s6_fields as $f) { if (!is_field_hidden('orders', $f)) $s6_visible = true; }
                if ($s6_visible):
                ?>
                <div class="widget-card">
                    <h3>Additional Documents</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'signed_form1')): ?>
                        <div class="form-group">
                            <label class="form-label">Signed Form 1</label>
                            <?php echo render_existing_files_local($grouped_files, 'Signed Form 1', is_field_readonly('orders', 'signed_form1')); ?>
                            <?php if (!is_field_readonly('orders', 'signed_form1')): ?>
                                <input type="file" name="signed_form1[]" class="form-input" multiple>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'poa')): ?>
                        <div class="form-group">
                            <label class="form-label">POA (Power of Attorney)</label>
                            <?php echo render_existing_files_local($grouped_files, 'POA', is_field_readonly('orders', 'poa')); ?>
                            <?php if (!is_field_readonly('orders', 'poa')): ?>
                                <input type="file" name="poa[]" class="form-input" multiple>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 7: Vendor Allocation & Financials -->
                <?php 
                $s7_fields = ['vendor_id', 'vendor_onboarding_date', 'is_commission_eligible', 'amount_to_pay_vendor', 'amount_paid_vendor', 'vendor_payment_expected_date', 'vendor_expected_completion_date'];
                $s7_visible = false;
                foreach ($s7_fields as $f) { if (!is_field_hidden('orders', $f)) $s7_visible = true; }
                if ($s7_visible):
                ?>
                <div class="widget-card">
                    <h3>Vendor Allocation & Financials</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'vendor_id')): ?>
                        <div class="form-group">
                            <label class="form-label">Assigned Vendor</label>
                            <select name="vendor_id" class="form-input" <?php echo is_field_readonly('orders', 'vendor_id') ? 'disabled' : ''; ?>>
                                <option value="">Unassigned</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?php echo $v['id']; ?>" <?php echo $order['vendor_id'] == $v['id'] ? 'selected' : ''; ?>><?php echo decrypt_data($v['company_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'vendor_onboarding_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Vendor Onboarding Date</label>
                            <input type="date" name="vendor_onboarding_date" class="form-input" value="<?php echo htmlspecialchars($order['vendor_onboarding_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_onboarding_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?>
                        <div class="form-group" style="align-self: center;">
                            <label style="cursor: pointer; font-weight: 500;">
                                <input type="checkbox" name="is_commission_eligible" value="1" <?php echo $order['is_commission_eligible'] ? 'checked' : ''; ?> <?php echo is_field_readonly('orders', 'is_commission_eligible') ? 'disabled' : ''; ?>>
                                Is Commission Eligible
                            </label>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
                        <div class="form-group">
                            <label class="form-label">Amount Payable to Vendor</label>
                            <input type="number" step="0.01" name="amount_to_pay_vendor" class="form-input" value="<?php echo htmlspecialchars($order['amount_to_pay_vendor']); ?>" <?php echo is_field_readonly('orders', 'amount_to_pay_vendor') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'amount_paid_vendor')): ?>
                        <div class="form-group">
                            <label class="form-label">Amount Paid to Vendor</label>
                            <input type="number" step="0.01" name="amount_paid_vendor" class="form-input" value="<?php echo htmlspecialchars($order['amount_paid_vendor']); ?>" <?php echo is_field_readonly('orders', 'amount_paid_vendor') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'vendor_payment_expected_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Vendor Payment Expected Date</label>
                            <input type="date" name="vendor_payment_expected_date" class="form-input" value="<?php echo htmlspecialchars($order['vendor_payment_expected_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_payment_expected_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'vendor_expected_completion_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Vendor Expected Completion Date</label>
                            <input type="date" name="vendor_expected_completion_date" class="form-input" value="<?php echo htmlspecialchars($order['vendor_expected_completion_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_expected_completion_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section 8: Completion Details -->
                <?php 
                $s8_fields = ['date_of_completion', 'application_number', 'diary_date', 'date_filing_po', 'lawyer_ref_number'];
                $s8_visible = false;
                foreach ($s8_fields as $f) { if (!is_field_hidden('orders', $f)) $s8_visible = true; }
                if ($s8_visible):
                ?>
                <div class="widget-card">
                    <h3>Completion Details</h3>
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <?php if (!is_field_hidden('orders', 'date_of_completion')): ?>
                        <div class="form-group">
                            <label class="form-label">Date of Completion</label>
                            <input type="date" name="date_of_completion" class="form-input" value="<?php echo htmlspecialchars($order['date_of_completion'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_of_completion') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'application_number')): ?>
                        <div class="form-group">
                            <label class="form-label">Application Number</label>
                            <input type="text" name="application_number" class="form-input" value="<?php echo htmlspecialchars($order['application_number'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'application_number') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'diary_date')): ?>
                        <div class="form-group">
                            <label class="form-label">Diary Date</label>
                            <input type="date" name="diary_date" class="form-input" value="<?php echo htmlspecialchars($order['diary_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'diary_date') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'date_filing_po')): ?>
                        <div class="form-group">
                            <label class="form-label">Date of Filing PO</label>
                            <input type="date" name="date_filing_po" class="form-input" value="<?php echo htmlspecialchars($order['date_filing_po'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_filing_po') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>

                        <?php if (!is_field_hidden('orders', 'lawyer_ref_number')): ?>
                        <div class="form-group">
                            <label class="form-label">Lawyer Ref Number</label>
                            <input type="text" name="lawyer_ref_number" class="form-input" value="<?php echo htmlspecialchars($order['lawyer_ref_number'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'lawyer_ref_number') ? 'disabled' : ''; ?>>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($has_writeable_fields && !$is_view_mode): ?>
                <div style="margin-top: 10px; display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary" style="padding: 12px 30px; font-size:16px;">Save Changes</button>
                </div>
                <?php endif; ?>

            </div>

            <div>
                <!-- Image Panel -->
                <div class="widget-card">
                    <h3>Order Visual</h3>
                    <?php if (!is_field_hidden('orders', 'order_image')): ?>
                        <?php if ($order['friendly_image']): ?>
                            <img src="<?php echo asset($order['friendly_image']); ?>" alt="Order Image" style="width: 100%; border-radius: 8px; border: 1px solid var(--border-color); margin-bottom: 15px;">
                        <?php else: ?>
                            <div style="text-align: center; padding: 40px; border: 1px dashed var(--border-color); border-radius: 8px; color: gray; margin-bottom: 15px;">
                                <i class="fas fa-image fa-3x" style="margin-bottom:10px;"></i><br>No image
                            </div>
                        <?php endif; ?>
                        <?php if (!is_field_readonly('orders', 'order_image')): ?>
                            <div class="form-group">
                                <label class="form-label">Upload New Image</label>
                                <input type="file" name="order_image" class="form-input">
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
    </form>
<?php else: ?>
    <!-- List all orders view -->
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

                            <td>
                                <div style="display: flex; gap: 10px; align-items: center;">
                                    <a href="orders.php?ref=<?php echo $o['order_ref']; ?>&mode=view" title="View">
                                        <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                    </a>
                                    <?php if ($has_writeable_fields): ?>
                                    <a href="orders.php?ref=<?php echo $o['order_ref']; ?>&mode=edit" title="Edit">
                                        <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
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
    transition: all 0.2s;
    border: 1px solid #e2e8f0;
}
.document-badge:hover {
    background: #e2e8f0;
    transform: translateY(-1px);
}
</style>

<?php require_once '../includes/footer.php'; ?>
