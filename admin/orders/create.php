<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

ensure_system_schema($pdo);
$success = '';
$error = '';

/**
 * Generate the next order reference in format IS-Year-Month-0000
 */
function get_next_order_reference($pdo) {
    $prefix = 'IS-' . date('Y') . '-' . date('m') . '-';
    // Get the maximum matching reference
    $stmt = $pdo->prepare("SELECT order_ref FROM orders WHERE order_ref LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last_ref = $stmt->fetchColumn();
    
    $next_num = 1;
    if ($last_ref) {
        $parts = explode('-', $last_ref);
        $last_num = end($parts);
        if (is_numeric($last_num)) {
            $next_num = (int)$last_num + 1;
        }
    }
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

/**
 * Helper to handle multi-file uploads for orders
 */
function handle_order_files($pdo, $order_id, $files_array, $file_type) {
    if (isset($files_array) && !empty($files_array['name'][0])) {
        $upload_dir = '../../uploads/orders/' . $order_id . '/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        
        foreach ($files_array['name'] as $i => $name) {
            if ($files_array['error'][$i] === 0) {
                $filename = build_unique_filename($upload_dir, $name);
                if (move_uploaded_file($files_array['tmp_name'][$i], $upload_dir . $filename)) {
                    $db_path = 'uploads/orders/' . $order_id . '/' . $filename;
                    $stmt = $pdo->prepare("INSERT INTO order_files (order_id, file_type, file_path, original_name) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$order_id, $file_type, $db_path, $name]);
                }
            }
        }
    }
}

// Fetch Clients & Vendors with PoC names for combined dropdowns (PDF Requirement Slide 12-13)
$clients = $pdo->query("SELECT c.id, c.company_name, cc.name AS poc_name FROM clients c LEFT JOIN client_contacts cc ON c.id = cc.client_id AND cc.is_deleted = 0 WHERE c.is_deleted = 0 GROUP BY c.id ORDER BY c.company_name ASC")->fetchAll();
$vendors = $pdo->query("SELECT v.id, v.company_name, vc.name AS poc_name, vc.area_of_expertise FROM vendors v LEFT JOIN vendor_contacts vc ON v.id = vc.vendor_id AND vc.is_deleted = 0 WHERE v.is_deleted = 0 GROUP BY v.id ORDER BY v.company_name ASC")->fetchAll();
$scope_options = $pdo->query("SELECT * FROM scope_options ORDER BY id ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        $client_id = (int)$_POST['client_id'];
        $order_onboarding_date = $_POST['order_onboarding_date'];
        $order_ref = !empty($_POST['order_ref']) ? sanitize($_POST['order_ref']) : get_next_order_reference($pdo);
        $work_type = $_POST['work_type'];

        // Draft handling
        $is_draft = isset($_POST['save_draft']) ? 1 : 0;
        $status = $is_draft ? 'Draft' : $_POST['status'];

        // Expedite checkboxes
        $expedite_examination  = isset($_POST['expedite_examination'])  ? 1 : 0;
        $expedite_publication  = isset($_POST['expedite_publication'])  ? 1 : 0;

        // Feedback items 1, 11, 10, 14: identifying + lifecycle + instruction fields
        $friendly_name = sanitize($_POST['friendly_name'] ?? '');
        $title = sanitize($_POST['title'] ?? '');
        $description = $_POST['description'] ?? '';
        $notes = $_POST['notes'] ?? '';
        $instructions_client = $_POST['instructions_client'] ?? '';
        $instructions_is = $_POST['instructions_is'] ?? '';
        $instructions_vendor = $_POST['instructions_vendor'] ?? '';
        $date_of_filing = $_POST['date_of_filing'] ?: null;
        $date_of_publish = $_POST['date_of_publish'] ?: null;
        $is_granted = in_array($_POST['is_granted'] ?? '', ['Yes','No','Pending'], true) ? $_POST['is_granted'] : 'Pending';
        $review_status = in_array($_POST['review_status'] ?? '', ['Not Started','Under Review','Completed'], true) ? $_POST['review_status'] : 'Not Started';
        $expected_completion_date = $_POST['expected_completion_date'] ?: null;
        $expected_payment_date = $_POST['expected_payment_date'] ?: null;
        $total_invoice_value = (float)$_POST['total_invoice_value'];
        $gst_govt_fees = (float)$_POST['gst_govt_fees'];
        $country = sanitize($_POST['country']);
        
        $vendor_id = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null;
        $vendor_onboarding_date = !empty($_POST['vendor_onboarding_date']) ? $_POST['vendor_onboarding_date'] : null;
        $is_commission_eligible = isset($_POST['is_commission_eligible']) ? 1 : 0;

        // Task 7.2 Vendor Financials
        $amount_to_pay_vendor = (float)($_POST['amount_to_pay_vendor'] ?? 0);
        $amount_paid_vendor = (float)($_POST['amount_paid_vendor'] ?? 0);
        $vendor_payment_expected_date = $_POST['vendor_payment_expected_date'] ?: null;
        $vendor_expected_completion_date = $_POST['vendor_expected_completion_date'] ?: null;

        // Task 7.3 Completion Details
        $date_of_completion = $_POST['date_of_completion'] ?: null;
        $application_number = sanitize($_POST['application_number'] ?? '');
        $diary_date = $_POST['diary_date'] ?: null;
        $date_filing_po = $_POST['date_filing_po'] ?: null;
        $lawyer_ref_number = sanitize($_POST['lawyer_ref_number'] ?? '');

        // Task 7.4 Type specific data
        $type_specific_data = json_encode($_POST['type_data'] ?? []);

        // Handle Order Image
        $friendly_image = null;
        if (isset($_FILES['order_image']) && $_FILES['order_image']['error'] === 0) {
            $upload_dir = '../../uploads/orders/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            $filename = build_unique_filename($upload_dir, $_FILES['order_image']['name'], 'img_');
            if (move_uploaded_file($_FILES['order_image']['tmp_name'], $upload_dir . $filename)) {
                $friendly_image = 'uploads/orders/' . $filename;
            }
        }

        $pct_expiry_date = !empty($_POST['pct_expiry_date']) ? $_POST['pct_expiry_date'] : null;
        $pct_reminder_preference = ($pct_expiry_date !== null && !empty($_POST['pct_reminder_preference'])) ? $_POST['pct_reminder_preference'] : null;

        $stmt = $pdo->prepare("INSERT INTO orders (client_id, order_ref, friendly_name, title, description, notes, instructions_client, instructions_is, instructions_vendor, date_of_filing, date_of_publish, is_granted, review_status, status, work_type, date_filed, country, order_onboarding_date, expected_completion_date, expected_payment_date, total_invoice_value, gst_govt_fees, friendly_image, vendor_id, vendor_onboarding_date, is_commission_eligible, amount_to_pay_vendor, amount_paid_vendor, vendor_payment_expected_date, vendor_expected_completion_date, date_of_completion, application_number, diary_date, date_filing_po, lawyer_ref_number, pct_expiry_date, pct_reminder_preference, type_specific_data, is_draft, expedite_examination, expedite_publication) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $client_id, $order_ref, $friendly_name, $title, $description, $notes, $instructions_client, $instructions_is, $instructions_vendor, $date_of_filing, $date_of_publish, $is_granted, $review_status,
            $status, $work_type, $country, $order_onboarding_date, $expected_completion_date, $expected_payment_date, $total_invoice_value, $gst_govt_fees, $friendly_image, $vendor_id, $vendor_onboarding_date, $is_commission_eligible,
            $amount_to_pay_vendor, $amount_paid_vendor, $vendor_payment_expected_date, $vendor_expected_completion_date, $date_of_completion, $application_number, $diary_date, $date_filing_po, $lawyer_ref_number, $pct_expiry_date, $pct_reminder_preference, $type_specific_data, $is_draft, $expedite_examination, $expedite_publication
        ]);
        $order_id = $pdo->lastInsertId();

        // Item 12: Applicants (multiple, with type) & Inventors (multiple, no type)
        save_order_applicants($pdo, $order_id, $_POST['applicants'] ?? []);
        save_order_inventors($pdo, $order_id, $_POST['inventors'] ?? []);

        // Save Scopes
        $selected_scopes = $_POST['scopes'] ?? [];
        if (!empty($selected_scopes)) {
            $stmt_scope = $pdo->prepare("INSERT INTO order_scopes (order_id, scope_id) VALUES (?, ?)");
            foreach ($selected_scopes as $s_id) {
                $stmt_scope->execute([$order_id, (int)$s_id]);
            }
        }

        // Item 17: Order amount must flow into pending receivable (client) & payable (vendor)
        sync_order_pending_payments($pdo, $order_id, $client_id, ($total_invoice_value + $gst_govt_fees), $expected_payment_date, $order_ref, $vendor_id, $amount_to_pay_vendor, $amount_paid_vendor, $vendor_payment_expected_date);

        // 7.5 Status History
        $status_date = $_POST['status_date'] ?: date('Y-m-d');
        $status_comment = sanitize($_POST['status_comment'] ?? '');
        if (!empty($status_comment)) {
            $stmt = $pdo->prepare("INSERT INTO order_status_history (order_id, status, status_date, comment) VALUES (?, ?, ?, ?)");
            $stmt->execute([$order_id, $status, $status_date, $status_comment]);
        }

        // Handle Multi-file Uploads (Task 7.1, 7.2, 7.3, 7.4)
        handle_order_files($pdo, $order_id, $_FILES['order_documents'] ?? null, 'Order Document');
        handle_order_files($pdo, $order_id, $_FILES['customer_invoice'] ?? null, 'Customer Invoice');
        handle_order_files($pdo, $order_id, $_FILES['vendor_documents'] ?? null, 'Vendor Document');
        handle_order_files($pdo, $order_id, $_FILES['vendor_invoice'] ?? null, 'Vendor Invoice');
        handle_order_files($pdo, $order_id, $_FILES['work_documents'] ?? null, 'Work Document');
        handle_order_files($pdo, $order_id, $_FILES['type_specific_files'] ?? null, 'Type Specific');
        handle_order_files($pdo, $order_id, $_FILES['signed_form1'] ?? null, 'Signed Form 1');
        handle_order_files($pdo, $order_id, $_FILES['poa'] ?? null, 'POA');

        $pdo->commit();
        set_flash('success', 'Order created successfully.');
        redirect('admin/orders/list.php');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Order Creation Error: " . $e->getMessage());
        $error = "Something went wrong: " . $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Create New Order</h1>
    <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form id="orderForm" action="create.php" method="POST" enctype="multipart/form-data">
    <div class="widget-card">
        <h3>Section 1: Customer & Order Info</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
            <div class="form-group">
                <label class="form-label">Order Onboarding Date *</label>
                <input type="date" name="order_onboarding_date" class="form-input" required value="<?php echo htmlspecialchars($_POST['order_onboarding_date'] ?? date('Y-m-d')); ?>" <?php echo is_field_readonly('orders', 'order_onboarding_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'order_ref')): ?>
            <div class="form-group">
                <label class="form-label">Order Reference Number * (Auto generated with IS-)</label>
                <input type="text" name="order_ref" class="form-input" required value="<?php echo htmlspecialchars($_POST['order_ref'] ?? get_next_order_reference($pdo)); ?>" <?php echo is_field_readonly('orders', 'order_ref') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'friendly_name')): ?>
            <div class="form-group">
                <label class="form-label">Friendly Name <small style="color:gray;">(e.g. "DPIIT" for easy recognition)</small></label>
                <input type="text" name="friendly_name" class="form-input" value="<?php echo htmlspecialchars($_POST['friendly_name'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'friendly_name') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'title')): ?>
            <div class="form-group">
                <label class="form-label">Order Title</label>
                <input type="text" name="title" class="form-input" placeholder="Short title shown in lists" value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'title') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'client_id')): ?>
            <div class="form-group">
                <label class="form-label">Customer (Company-PoC) *</label>
                <select name="client_id" class="form-input" required <?php echo is_field_readonly('orders', 'client_id') ? 'disabled' : ''; ?>>
                    <option value="">Select Customer</option>
                    <?php foreach ($clients as $c): ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo ($_POST['client_id'] ?? '') == $c['id'] ? 'selected' : ''; ?>>
                            <?php echo decrypt_data($c['company_name']); ?> - <?php echo $c['poc_name'] ? decrypt_data($c['poc_name']) : 'No PoC'; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'order_documents')): ?>
            <div class="form-group">
                <label class="form-label">Documents Provided (Part of order)</label>
                <input type="file" name="order_documents[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'order_documents') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'customer_invoice')): ?>
            <div class="form-group">
                <label class="form-label">Invoice for the Customer</label>
                <input type="file" name="customer_invoice[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'customer_invoice') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Scope</h3>
        <div style="display: flex; gap: 20px; flex-wrap: wrap;">
            <?php foreach ($scope_options as $scope): ?>
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="scopes[]" value="<?php echo $scope['id']; ?>" <?php echo (isset($_POST['scopes']) && in_array($scope['id'], $_POST['scopes'])) ? 'checked' : ''; ?>>
                    <?php echo htmlspecialchars($scope['scope_name']); ?>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section 2: Work Details</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'work_type')): ?>
            <div class="form-group">
                <label class="form-label">Type of Work *</label>
                <select name="work_type" id="work_type" class="form-input" required <?php echo is_field_readonly('orders', 'work_type') ? 'disabled' : ''; ?>>
                    <option value="">Select Type</option>
                    <?php foreach (['Patents', 'Trademarks', 'Copyrights', 'Designs', 'Consultancy', 'Audit Service', 'Agreement drafting', 'Others'] as $wt): ?>
                        <option value="<?php echo $wt; ?>" <?php echo ($_POST['work_type'] ?? '') == $wt ? 'selected' : ''; ?>><?php echo $wt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'status')): ?>
            <div class="form-group">
                <label class="form-label">Status *</label>
                <select name="status" id="status" class="form-input" required <?php echo is_field_readonly('orders', 'status') ? 'disabled' : ''; ?>>
                    <?php foreach (['Yet to start', 'Pending with client', 'Pending with Vendor', 'Blocked', 'Completed'] as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo ($_POST['status'] ?? '') == $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'status_date')): ?>
            <div class="form-group">
                <label class="form-label">Date of Change of Status</label>
                <input type="date" name="status_date" class="form-input" value="<?php echo htmlspecialchars($_POST['status_date'] ?? date('Y-m-d')); ?>" <?php echo is_field_readonly('orders', 'status_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'status_comment')): ?>
            <div class="form-group">
                <label class="form-label">Status Comment</label>
                <textarea name="status_comment" class="form-input" rows="1" <?php echo is_field_readonly('orders', 'status_comment') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['status_comment'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
            <div class="form-group">
                <label class="form-label">Expected Completion Date (Customer)</label>
                <input type="date" name="expected_completion_date" class="form-input" value="<?php echo htmlspecialchars($_POST['expected_completion_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'expected_completion_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'expected_payment_date')): ?>
            <div class="form-group">
                <label class="form-label">Expected Payment Date</label>
                <input type="date" name="expected_payment_date" class="form-input" value="<?php echo htmlspecialchars($_POST['expected_payment_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'expected_payment_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
            <div class="form-group">
                <label class="form-label">Total Invoice Value</label>
                <input type="number" step="0.01" name="total_invoice_value" class="form-input" value="<?php echo htmlspecialchars($_POST['total_invoice_value'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'total_invoice_value') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'gst_govt_fees')): ?>
            <div class="form-group">
                <label class="form-label">GST + Govt Fees</label>
                <input type="number" step="0.01" name="gst_govt_fees" class="form-input" value="<?php echo htmlspecialchars($_POST['gst_govt_fees'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'gst_govt_fees') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'country')): ?>
            <div class="form-group">
                <label class="form-label">Country to be Implemented in *</label>
                <?php echo render_country_select('country', $_POST['country'] ?? '', 'required ' . (is_field_readonly('orders', 'country') ? 'disabled' : '')); ?>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'order_image')): ?>
            <div class="form-group">
                <label class="form-label">Order Friendly Image <small style="color:gray;">(optional)</small></label>
                <input type="file" name="order_image" class="form-input" accept="image/*" <?php echo is_field_readonly('orders', 'order_image') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Task 7.4: Dynamic Template Section -->
        <div id="type_data_container" style="margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 20px; display: none;">
            <h4 id="type_title">Type-Specific Details</h4>
            <div id="type_fields" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;"></div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Order Description &amp; Notes</h3>
        <div style="display: grid; grid-template-columns: 1fr; gap: 20px;">
            <?php if (!is_field_hidden('orders', 'description')): ?>
            <div class="form-group">
                <label class="form-label">Order Description</label>
                <textarea name="description" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'description') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'notes')): ?>
            <div class="form-group">
                <label class="form-label">Order Notes</label>
                <textarea name="notes" class="form-input" rows="2" <?php echo is_field_readonly('orders', 'notes') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Instructions</h3>
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'instructions_client')): ?>
            <div class="form-group">
                <label class="form-label">Instructions from Client</label>
                <textarea name="instructions_client" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_client') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['instructions_client'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'instructions_is')): ?>
            <div class="form-group">
                <label class="form-label">Instructions from IS (Internal)</label>
                <textarea name="instructions_is" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_is') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['instructions_is'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'instructions_vendor')): ?>
            <div class="form-group">
                <label class="form-label">Instructions from Vendor</label>
                <textarea name="instructions_vendor" class="form-input" rows="3" <?php echo is_field_readonly('orders', 'instructions_vendor') ? 'disabled' : ''; ?>><?php echo htmlspecialchars($_POST['instructions_vendor'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Lifecycle &amp; Status Tracking</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'date_of_filing')): ?>
            <div class="form-group">
                <label class="form-label">Date of Filing</label>
                <input type="date" name="date_of_filing" class="form-input" value="<?php echo htmlspecialchars($_POST['date_of_filing'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_of_filing') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'date_of_publish')): ?>
            <div class="form-group">
                <label class="form-label">Date of Publish</label>
                <input type="date" name="date_of_publish" class="form-input" value="<?php echo htmlspecialchars($_POST['date_of_publish'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_of_publish') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'is_granted')): ?>
            <div class="form-group">
                <label class="form-label">Is Granted?</label>
                <select name="is_granted" class="form-input" <?php echo is_field_readonly('orders', 'is_granted') ? 'disabled' : ''; ?>>
                    <?php foreach (['Pending','Yes','No'] as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo ($_POST['is_granted'] ?? 'Pending') === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'review_status')): ?>
            <div class="form-group">
                <label class="form-label">Review Status</label>
                <select name="review_status" class="form-input" <?php echo is_field_readonly('orders', 'review_status') ? 'disabled' : ''; ?>>
                    <?php foreach (['Not Started','Under Review','Completed'] as $r): ?>
                        <option value="<?php echo $r; ?>" <?php echo ($_POST['review_status'] ?? 'Not Started') === $r ? 'selected' : ''; ?>><?php echo $r; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- PCT Information & Reminders -->
    <div class="widget-card" style="margin-top: 20px;">
        <h3>PCT Information &amp; Reminders</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'pct_expiry_date')): ?>
            <div class="form-group">
                <label class="form-label">PCT Expiry Date</label>
                <input type="date" name="pct_expiry_date" id="pct_expiry_date" class="form-input" value="<?php echo htmlspecialchars($_POST['pct_expiry_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'pct_expiry_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'pct_reminder_preference')): ?>
            <div class="form-group">
                <label class="form-label">Reminder Preference</label>
                <select name="pct_reminder_preference" id="pct_reminder_preference" class="form-input" <?php echo is_field_readonly('orders', 'pct_reminder_preference') ? 'disabled' : ''; ?>>
                    <option value="">No reminders</option>
                    <option value="Email reminders to admin" <?php echo ($_POST['pct_reminder_preference'] ?? '') === 'Email reminders to admin' ? 'selected' : ''; ?>>Email reminders to admin</option>
                    <option value="Email reminders to client" <?php echo ($_POST['pct_reminder_preference'] ?? '') === 'Email reminders to client' ? 'selected' : ''; ?>>Email reminders to client</option>
                </select>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php echo render_order_parties_section([], []); ?>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Additional Documents</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'signed_form1')): ?>
            <div class="form-group">
                <label class="form-label">Signed Form 1</label>
                <input type="file" name="signed_form1[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'signed_form1') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
            <?php if (!is_field_hidden('orders', 'poa')): ?>
            <div class="form-group">
                <label class="form-label">POA (Power of Attorney)</label>
                <input type="file" name="poa[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'poa') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section 3: Vendor Allocation</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'vendor_id')): ?>
            <div class="form-group">
                <label class="form-label">Assigned Vendor (Company-PoC)</label>
                <select name="vendor_id" class="form-input" <?php echo is_field_readonly('orders', 'vendor_id') ? 'disabled' : ''; ?>>
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $v): ?>
                        <option value="<?php echo $v['id']; ?>" <?php echo ($_POST['vendor_id'] ?? '') == $v['id'] ? 'selected' : ''; ?>>
                            <?php echo decrypt_data($v['company_name']); ?> - <?php echo $v['poc_name'] ? decrypt_data($v['poc_name']) : 'No PoC'; ?> (<?php echo $v['area_of_expertise'] ?? 'N/A'; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'vendor_onboarding_date')): ?>
            <div class="form-group">
                <label class="form-label">Vendor Onboarding Date</label>
                <input type="date" name="vendor_onboarding_date" class="form-input" value="<?php echo htmlspecialchars($_POST['vendor_onboarding_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_onboarding_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'vendor_documents')): ?>
            <div class="form-group">
                <label class="form-label">Documents Provided by Vendor</label>
                <input type="file" name="vendor_documents[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'vendor_documents') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'vendor_invoice')): ?>
            <div class="form-group">
                <label class="form-label">Invoice from Vendor</label>
                <input type="file" name="vendor_invoice[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'vendor_invoice') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
            <div class="form-group">
                <label class="form-label">Amount to be Paid to Vendor</label>
                <input type="number" step="0.01" name="amount_to_pay_vendor" class="form-input" value="<?php echo htmlspecialchars($_POST['amount_to_pay_vendor'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'amount_to_pay_vendor') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'amount_paid_vendor')): ?>
            <div class="form-group">
                <label class="form-label">Amount Paid to Vendor</label>
                <input type="number" step="0.01" name="amount_paid_vendor" class="form-input" value="<?php echo htmlspecialchars($_POST['amount_paid_vendor'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'amount_paid_vendor') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'vendor_payment_expected_date')): ?>
            <div class="form-group">
                <label class="form-label">Expected Date of Payment to Vendor</label>
                <input type="date" name="vendor_payment_expected_date" class="form-input" value="<?php echo htmlspecialchars($_POST['vendor_payment_expected_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_payment_expected_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'vendor_expected_completion_date')): ?>
            <div class="form-group">
                <label class="form-label">Expected Completion Date (from Vendor)</label>
                <input type="date" name="vendor_expected_completion_date" class="form-input" value="<?php echo htmlspecialchars($_POST['vendor_expected_completion_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'vendor_expected_completion_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?>
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                    <input type="checkbox" name="is_commission_eligible" value="1" <?php echo isset($_POST['is_commission_eligible']) ? 'checked' : ''; ?> <?php echo is_field_readonly('orders', 'is_commission_eligible') ? 'disabled' : ''; ?>>
                    Is this order eligible for commission?
                </label>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section 4: Order Completion Details</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <?php if (!is_field_hidden('orders', 'date_of_completion')): ?>
            <div class="form-group">
                <label class="form-label">Date of Completion</label>
                <input type="date" name="date_of_completion" class="form-input" <?php echo is_field_readonly('orders', 'date_of_completion') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'application_number')): ?>
            <div class="form-group">
                <label class="form-label">Application / Diary Number</label>
                <input type="text" name="application_number" class="form-input" <?php echo is_field_readonly('orders', 'application_number') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'date_filing_po')): ?>
            <div class="form-group">
                <label class="form-label">Date of Filing at PO</label>
                <input type="date" name="date_filing_po" class="form-input" value="<?php echo htmlspecialchars($_POST['date_filing_po'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'date_filing_po') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'diary_date')): ?>
            <div class="form-group">
                <label class="form-label">Diary Date</label>
                <input type="date" name="diary_date" class="form-input" value="<?php echo htmlspecialchars($_POST['diary_date'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'diary_date') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'lawyer_ref_number')): ?>
            <div class="form-group">
                <label class="form-label">Lawyer Reference Number</label>
                <input type="text" name="lawyer_ref_number" class="form-input" value="<?php echo htmlspecialchars($_POST['lawyer_ref_number'] ?? ''); ?>" <?php echo is_field_readonly('orders', 'lawyer_ref_number') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>

            <?php if (!is_field_hidden('orders', 'work_documents')): ?>
            <div class="form-group">
                <label class="form-label">Work Documents</label>
                <input type="file" name="work_documents[]" class="form-input" multiple <?php echo is_field_readonly('orders', 'work_documents') ? 'disabled' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Expedite Options -->
    <div class="widget-card" style="margin-top: 20px;">
        <h3>Expedite Options</h3>
        <div style="display: flex; gap: 30px; flex-wrap: wrap;">
            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 15px; font-weight: 500;">
                <input type="checkbox" name="expedite_examination" value="1" id="expedite_examination" <?php echo isset($_POST['expedite_examination']) ? 'checked' : ''; ?> style="width:18px;height:18px;">
                Expedite Examination
            </label>
            <label id="expedite_publication_row" style="display: none; align-items: center; gap: 10px; cursor: pointer; font-size: 15px; font-weight: 500;">
                <input type="checkbox" name="expedite_publication" value="1" id="expedite_publication" <?php echo isset($_POST['expedite_publication']) ? 'checked' : ''; ?> style="width:18px;height:18px;">
                Expedite Publication
            </label>
        </div>
    </div>

    <div style="margin-top: 30px; display: flex; gap: 15px; align-items: center;">
        <button type="submit" name="save_order" class="btn btn-primary" style="padding: 15px 50px;">Create Order</button>
        <button type="submit" name="save_draft" class="btn btn-secondary" style="padding: 15px 30px; border: 2px dashed var(--border-color); background: none; color: var(--text-color);" onclick="document.getElementById('orderForm').querySelectorAll('[required]').forEach(el => el.removeAttribute('required'));">
            Save as Draft
        </button>
    </div>
</form>

<script>
// Optional client->PoC cascade (only if those elements exist on the page)
const _clientSelect = document.getElementById('client_select');
if (_clientSelect) {
    _clientSelect.addEventListener('change', function() {
        const clientId = this.value;
        const pocSelect = document.getElementById('poc_select');
        if (!pocSelect) return;
        pocSelect.innerHTML = '<option value="">Loading...</option>';
        if (clientId) {
            fetch('get-client-pocs.php?client_id=' + clientId)
                .then(r => r.json())
                .then(data => {
                    pocSelect.innerHTML = '<option value="">Select PoC</option>';
                    data.forEach(poc => {
                        pocSelect.innerHTML += `<option value="${poc.id}">${poc.name}</option>`;
                    });
                });
        } else {
            pocSelect.innerHTML = '<option value="">Select PoC (Choose client first)</option>';
        }
    });
}

const workTypeSelect = document.getElementById('work_type');
const typeDataContainer = document.getElementById('type_data_container');
const typeFields = document.getElementById('type_fields');
const typeTitle = document.getElementById('type_title');

const typeTemplates = {
    'Patents': {
        title: 'Patent Details',
        fields: `
            <div class="form-group">
                <label class="form-label">Application Number</label>
                <input type="text" name="type_data[application_number]" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Status</label>
                <select name="type_data[status]" class="form-input">
                    <option>Filed</option><option>FER–released</option><option>FER–responded</option>
                    <option>Hearing</option><option>Accepted</option><option>Rejected</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">ZIP Files</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    },
    'Trademarks': {
        title: 'Trademark Details',
        fields: `
            <div class="form-group">
                <label class="form-label">Application Number</label>
                <input type="text" name="type_data[application_number]" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Status</label>
                <select name="type_data[status]" class="form-input">
                    <option>Filed</option><option>Objected</option><option>Heard</option>
                    <option>Accepted</option><option>Registered</option><option>Abandoned</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Supporting Documents</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    },
    'Copyrights': {
        title: 'Copyright Details',
        fields: `
            <div class="form-group">
                <label class="form-label">Diary Number</label>
                <input type="text" name="type_data[diary_number]" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Status</label>
                <select name="type_data[status]" class="form-input">
                    <option>Filed</option><option>Examined</option><option>Registered</option><option>Rejected</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Documents</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    },
    'Designs': {
        title: 'Design Details',
        fields: `
            <div class="form-group">
                <label class="form-label">Application Number</label>
                <input type="text" name="type_data[application_number]" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Status</label>
                <select name="type_data[status]" class="form-input">
                    <option>Filed</option><option>Objected</option><option>Registered</option><option>Rejected</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Documents</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    },
    'Consultancy': {
        title: 'Consultancy Details',
        fields: `
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label">Notes / Description</label>
                <textarea name="type_data[notes]" class="form-input" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Attachments</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    },
    'Others': {
        title: 'Other Details',
        fields: `
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label">Notes / Description</label>
                <textarea name="type_data[notes]" class="form-input" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Attachments</label>
                <input type="file" name="type_specific_files[]" class="form-input" multiple>
            </div>`
    }
};

workTypeSelect.addEventListener('change', function() {
    const template = typeTemplates[this.value];
    if (template) {
        typeDataContainer.style.display = 'block';
        typeTitle.innerText = template.title;
        typeFields.innerHTML = template.fields;
    } else {
        typeDataContainer.style.display = 'none';
        typeFields.innerHTML = '';
    }
    // Show Expedite Publication only for Patents
    const pubRow = document.getElementById('expedite_publication_row');
    if (pubRow) pubRow.style.display = this.value === 'Patents' ? 'flex' : 'none';
});
</script>

<!-- PCT Info Modal -->
<div id="pctModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 10000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 450px; padding: 25px; border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,0.3); background: var(--card-bg, #ffffff); color: var(--text-color, #333333); border: 1px solid var(--border-color, #e2e8f0);">
        <h3 style="margin-top: 0; display: flex; align-items: center; gap: 10px; color: var(--primary-blue, #1e3a8a); font-size: 1.3rem;">
            <svg style="width: 24px; height: 24px; fill: currentColor;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
            PCT Information
        </h3>
        <p style="margin-bottom: 20px; line-height: 1.5; font-size: 14px;">Do you want to add PCT information for this order?</p>
        
        <div id="pctFieldsContainer" style="display: none; border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 15px; margin-bottom: 20px;">
            <div class="form-group" style="margin-bottom: 15px;">
                <label class="form-label" style="font-weight: 600; display: block; margin-bottom: 5px;">PCT Expiry Date</label>
                <input type="date" id="modal_pct_expiry_date" class="form-input" style="width: 100%; padding: 8px; border: 1px solid var(--border-color, #e2e8f0); border-radius: 6px;">
            </div>
            <div class="form-group" id="modal_preference_container" style="display: none; margin-bottom: 15px;">
                <label class="form-label" style="font-weight: 600; display: block; margin-bottom: 5px;">Reminder Preference</label>
                <select id="modal_pct_reminder_preference" class="form-input" style="width: 100%; padding: 8px; border: 1px solid var(--border-color, #e2e8f0); border-radius: 6px;">
                    <option value="Email reminders to admin">Email reminders to admin</option>
                    <option value="Email reminders to client">Email reminders to client</option>
                </select>
            </div>
        </div>
        
        <div id="pctInitialButtons" style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" id="pctBtnNo" class="btn btn-secondary" style="padding: 8px 20px; border-radius: 6px;">No</button>
            <button type="button" id="pctBtnYes" class="btn btn-primary" style="padding: 8px 20px; border-radius: 6px; background-color: var(--primary-blue, #1e3a8a); color: #fff;">Yes</button>
        </div>
        <div id="pctActionButtons" style="display: none; justify-content: flex-end; gap: 10px;">
            <button type="button" id="pctBtnCancel" class="btn btn-secondary" style="padding: 8px 20px; border-radius: 6px;">Cancel</button>
            <button type="button" id="pctBtnSave" class="btn btn-primary" style="padding: 8px 20px; border-radius: 6px; background-color: var(--primary-blue, #1e3a8a); color: #fff;">Save &amp; Continue</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const statusSelect = document.getElementById('status');
    if (!statusSelect) return;
    
    const initialStatus = statusSelect.value;
    
    const pctModal = document.getElementById('pctModal');
    const pctFieldsContainer = document.getElementById('pctFieldsContainer');
    const pctInitialButtons = document.getElementById('pctInitialButtons');
    const pctActionButtons = document.getElementById('pctActionButtons');
    const modalPreferenceContainer = document.getElementById('modal_preference_container');
    
    const modalExpiryDate = document.getElementById('modal_pct_expiry_date');
    const modalPreference = document.getElementById('modal_pct_reminder_preference');
    
    const pctExpiryInput = document.getElementById('pct_expiry_date');
    const pctPreferenceSelect = document.getElementById('pct_reminder_preference');
    
    statusSelect.addEventListener('change', function() {
        if (statusSelect.value !== initialStatus) {
            pctModal.style.display = 'flex';
            resetModal();
        }
    });
    
    function resetModal() {
        pctFieldsContainer.style.display = 'none';
        pctInitialButtons.style.display = 'flex';
        pctActionButtons.style.display = 'none';
        modalPreferenceContainer.style.display = 'none';
        modalExpiryDate.value = pctExpiryInput.value;
        modalPreference.value = pctPreferenceSelect.value || 'Email reminders to admin';
        if (modalExpiryDate.value) {
            showFields();
        }
    }
    
    function showFields() {
        pctFieldsContainer.style.display = 'block';
        pctInitialButtons.style.display = 'none';
        pctActionButtons.style.display = 'flex';
        if (modalExpiryDate.value) {
            modalPreferenceContainer.style.display = 'block';
        } else {
            modalPreferenceContainer.style.display = 'none';
        }
    }
    
    document.getElementById('pctBtnYes').addEventListener('click', showFields);
    
    modalExpiryDate.addEventListener('input', function() {
        if (modalExpiryDate.value) {
            modalPreferenceContainer.style.display = 'block';
        } else {
            modalPreferenceContainer.style.display = 'none';
        }
    });
    
    document.getElementById('pctBtnNo').addEventListener('click', function() {
        pctExpiryInput.value = '';
        pctPreferenceSelect.value = '';
        pctModal.style.display = 'none';
    });
    
    document.getElementById('pctBtnCancel').addEventListener('click', function() {
        pctModal.style.display = 'none';
    });
    
    document.getElementById('pctBtnSave').addEventListener('click', function() {
        if (modalExpiryDate.value) {
            pctExpiryInput.value = modalExpiryDate.value;
            pctPreferenceSelect.value = modalPreference.value;
            pctModal.style.display = 'none';
        } else {
            alert('Please select a PCT Expiry Date, or click Cancel if you do not want to add PCT information.');
        }
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
