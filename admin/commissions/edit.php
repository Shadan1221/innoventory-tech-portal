<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/commissions/index.php');

// Fetch Commission Entry
$stmt = $pdo->prepare("SELECT * FROM commissions WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$entry = $stmt->fetch();
if (!$entry) redirect('admin/commissions/index.php');

$order_id = $entry['order_id'];

// Fetch Order Info
$stmt = $pdo->prepare("SELECT o.*, c.company_name, c.id as client_id, v.company_name as vendor_name 
                       FROM orders o 
                       JOIN clients c ON o.client_id = c.id 
                       LEFT JOIN vendors v ON o.vendor_id = v.id 
                       WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$entry['is_fully_paid']) {
    try {
        if (!ensure_commissions_gst_percentage_column($pdo)) {
            throw new Exception('Database update required: missing commissions.gst_percentage column. Please contact admin.');
        }

        $invoice_number = sanitize($_POST['invoice_number']);
        $payment_amount = (float)$_POST['payment_amount'];
        $amount_without_gst = (float)$_POST['amount_without_gst'];
        $gst_percentage = (float)$_POST['gst_percentage'];
        $amount_with_gst = (float)$_POST['amount_with_gst'];
        $mode_of_payment = sanitize($_POST['mode_of_payment']);
        $point_of_contact = sanitize($_POST['point_of_contact']);
        $expected_payment_date = !empty($_POST['expected_payment_date']) ? $_POST['expected_payment_date'] : null;
        $friendly_note = sanitize($_POST['friendly_note']);
        
        if (empty($mode_of_payment)) {
            throw new Exception("Please select a mode of payment.");
        }

        // Phone validation
        if (preg_match('/[0-9]{10}/', $point_of_contact, $matches)) {
            $phone = preg_replace('/[\s\-\+]/', '', $matches[0]);
            if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
                throw new Exception("Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.");
            }
        }

        // Handle File Upload Update
        $invoice_file_path = $entry['invoice_file_path'];
        $invoice_original_name = $entry['invoice_original_name'];
        
        if (isset($_FILES['invoice_file']) && $_FILES['invoice_file']['error'] === 0) {
            $upload_dir = '../../uploads/commissions/invoices/' . $order_id . '/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $filename = build_unique_filename($upload_dir, $_FILES['invoice_file']['name']);
            if (move_uploaded_file($_FILES['invoice_file']['tmp_name'], $upload_dir . $filename)) {
                $invoice_file_path = 'uploads/commissions/invoices/' . $order_id . '/' . $filename;
                $invoice_original_name = $_FILES['invoice_file']['name'];
            }
        }
        
        // Recalculate status
        $is_fully_paid = ($entry['total_received'] >= $payment_amount) ? 1 : 0;
        
        $stmt = $pdo->prepare("UPDATE commissions SET 
                                invoice_number = ?, 
                                invoice_file_path = ?, 
                                invoice_original_name = ?, 
                                amount_with_gst = ?, 
                                amount_without_gst = ?, 
                                gst_percentage = ?, 
                                payment_amount = ?, 
                                mode_of_payment = ?, 
                                point_of_contact = ?, 
                                expected_payment_date = ?, 
                                friendly_note = ?,
                                is_fully_paid = ?
                                WHERE id = ?");
        $stmt->execute([
            $invoice_number, 
            $invoice_file_path, 
            $invoice_original_name, 
            $amount_with_gst, 
            $amount_without_gst, 
            $gst_percentage, 
            $payment_amount, 
            $mode_of_payment, 
            $point_of_contact, 
            $expected_payment_date, 
            $friendly_note,
            $is_fully_paid,
            $id
        ]);
        
        set_flash('success', "Commission entry updated successfully.");
        redirect('admin/commissions/view.php?order_id=' . $order_id);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Commission Update Error: " . $e->getMessage());
        $error = "Something went wrong. Please try again. If the issue persists, contact support.";
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Edit Commission Entry</h1>
    <a href="view.php?order_id=<?php echo $order_id; ?>" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Cancel</a>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<?php if ($entry['is_fully_paid']): ?>
    <div class="alert alert-info" style="background-color: #d1ecf1; color: #0c5460; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
        This commission is fully paid and cannot be edited.
    </div>
<?php endif; ?>

<div class="widget-card" style="margin-bottom: 20px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
    <div>
        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Order Reference</p>
        <p style="font-weight: 600;"><?php echo $order['order_ref']; ?></p>
    </div>
    <div>
        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Customer</p>
        <p style="font-weight: 600;"><?php echo sanitize(decrypt_data($order['company_name'])); ?></p>
    </div>
    <div>
        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Type of Work</p>
        <p style="font-weight: 600;"><?php echo $order['work_type']; ?></p>
    </div>
</div>

<form action="edit.php?id=<?php echo $id; ?>" method="POST" enctype="multipart/form-data" id="editForm">
    <div class="widget-card">
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Invoice Number *</label>
                <input type="text" name="invoice_number" class="form-input" required value="<?php echo htmlspecialchars($_POST['invoice_number'] ?? $entry['invoice_number']); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Amount Without GST *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="amount_without_gst" id="amount_without_gst" class="form-input" required value="<?php echo htmlspecialchars($_POST['amount_without_gst'] ?? $entry['amount_without_gst']); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">GST % *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <input type="number" step="0.01" name="gst_percentage" id="gst_percentage" class="form-input" min="0" max="100" required value="<?php echo htmlspecialchars($_POST['gst_percentage'] ?? ($entry['gst_percentage'] ?: '18.00')); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
                    <span style="color: gray;">%</span>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Amount With GST</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="amount_with_gst" id="amount_with_gst" class="form-input" readonly value="<?php echo htmlspecialchars($_POST['amount_with_gst'] ?? $entry['amount_with_gst']); ?>" style="background-color: #f1f5f9;">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Payment Amount *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="payment_amount" id="payment_amount" class="form-input" required value="<?php echo htmlspecialchars($_POST['payment_amount'] ?? $entry['payment_amount']); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Mode of Payment *</label>
                <select name="mode_of_payment" class="form-input" <?php echo $entry['is_fully_paid'] ? 'disabled' : ''; ?> required>
                    <option value="" disabled <?php echo !isset($_POST['mode_of_payment']) && empty($entry['mode_of_payment']) ? 'selected' : ''; ?>>Select</option>
                    <?php foreach (['Bank Transfer', 'Cheque', 'Cash', 'UPI', 'NEFT', 'RTGS', 'Other'] as $m): ?>
                        <option value="<?php echo $m; ?>" <?php echo ($_POST['mode_of_payment'] ?? $entry['mode_of_payment']) === $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Point of Contact *</label>
                <input type="text" name="point_of_contact" class="form-input" required value="<?php echo htmlspecialchars($_POST['point_of_contact'] ?? $entry['point_of_contact']); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Expected Payment Date</label>
                <input type="date" name="expected_payment_date" class="form-input" value="<?php echo htmlspecialchars($_POST['expected_payment_date'] ?? $entry['expected_payment_date']); ?>" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Invoice File Upload</label>
                <?php if ($entry['invoice_file_path']): ?>
                    <div style="margin-bottom: 10px; font-size: 13px;">
                        Current: <a href="<?php echo asset($entry['invoice_file_path']); ?>" target="_blank"><?php echo $entry['invoice_original_name']; ?></a>
                    </div>
                <?php endif; ?>
                <?php if (!$entry['is_fully_paid']): ?>
                    <input type="file" name="invoice_file" class="form-input" accept="image/*,application/pdf">
                <?php endif; ?>
            </div>
        </div>
        <div class="form-group" style="margin-top: 20px;">
            <label class="form-label">Friendly Note</label>
            <textarea name="friendly_note" class="form-input" rows="3" <?php echo $entry['is_fully_paid'] ? 'readonly' : ''; ?>><?php echo htmlspecialchars($_POST['friendly_note'] ?? $entry['friendly_note']); ?></textarea>
        </div>

        <div style="margin-top: 30px; display: flex; justify-content: space-between; align-items: center;">
            <?php if (!$entry['is_fully_paid']): ?>
                <button type="submit" class="btn btn-primary" style="padding: 15px 50px;">Save Changes</button>
            <?php else: ?>
                <a href="view.php?order_id=<?php echo $order_id; ?>" class="btn btn-secondary" style="padding: 15px 50px; text-decoration: none; border: 1px solid var(--border-color); color: var(--text-color);">Back</a>
            <?php endif; ?>
            
            <div style="font-size: 12px; color: gray; text-align: right;">
                <strong>Total Received so far:</strong> ₹<?php echo number_format($entry['total_received'], 2); ?><br>
                <strong>Last Updated:</strong> <?php echo date('d-M-Y H:i', strtotime($entry['updated_at'])); ?>
            </div>
        </div>
    </div>
</form>

<script>
function autoCalc() {
    const withoutGst = parseFloat(document.getElementById('amount_without_gst').value) || 0;
    const gstPercent = parseFloat(document.getElementById('gst_percentage').value) || 0;
    const withGstField = document.getElementById('amount_with_gst');
    const paymentAmountField = document.getElementById('payment_amount');
    
    const withGst = withoutGst * (1 + gstPercent / 100);
    withGstField.value = withGst.toFixed(2);
    paymentAmountField.value = withGst.toFixed(2);
}

document.getElementById('amount_without_gst')?.addEventListener('input', autoCalc);
document.getElementById('gst_percentage')?.addEventListener('input', autoCalc);

document.getElementById('editForm')?.addEventListener('submit', function(e) {
    const poc = document.querySelector('input[name="point_of_contact"]').value;
    const mode = document.querySelector('select[name="mode_of_payment"]').value;
    const phoneRegex = /^[6-9]\d{9}$/;
    
    if (!mode) {
        alert('Please select a mode of payment.');
        e.preventDefault();
        return;
    }

    const phoneMatch = poc.match(/[0-9]{10}/);
    if (phoneMatch) {
        const phone = phoneMatch[0];
        if (!phoneRegex.test(phone)) {
            alert('Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.');
            e.preventDefault();
            return;
        }
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
