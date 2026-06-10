<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$selected_order = null;
$error = null;

if ($order_id > 0) {
    $stmt = $pdo->prepare("SELECT o.*, c.company_name, c.id as client_id, v.company_name as vendor_name 
                           FROM orders o 
                           JOIN clients c ON o.client_id = c.id 
                           LEFT JOIN vendors v ON o.vendor_id = v.id 
                           WHERE o.id = ? AND o.is_deleted = 0");
    $stmt->execute([$order_id]);
    $selected_order = $stmt->fetch();
    
    if ($selected_order) {
        // Fetch client PoC
        $stmt = $pdo->prepare("SELECT name, phone FROM client_contacts WHERE client_id = ? LIMIT 1");
        $stmt->execute([$selected_order['client_id']]);
        $selected_order['poc'] = $stmt->fetch();
    } else {
        $error = 'Selected order was not found. Please choose another order.';
    }
}

// Fetch all orders for dropdown
$eligible_orders = $pdo->query("SELECT o.id, o.order_ref, o.work_type, c.company_name 
                                FROM orders o 
                                JOIN clients c ON o.client_id = c.id 
                                WHERE o.is_deleted = 0 
                                ORDER BY o.created_at DESC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!ensure_commissions_gst_percentage_column($pdo)) {
            throw new Exception('Database update required: missing commissions.gst_percentage column. Please contact admin.');
        }

        $pdo->beginTransaction();
        
        $order_id = (int)$_POST['order_id'];
        $friendly_note = sanitize($_POST['friendly_note']);
        
        if ($order_id <= 0) throw new Exception("Please select a valid order.");
        
        $entries = $_POST['entries'];
        $count = 0;
        
        foreach ($entries as $index => $entry) {
            $invoice_number = sanitize($entry['invoice_number']);
            $payment_amount = (float)$entry['payment_amount'];
            $amount_without_gst = (float)$entry['amount_without_gst'];
            $gst_percentage = (float)$entry['gst_percentage'];
            $amount_with_gst = (float)$entry['amount_with_gst'];
            $mode_of_payment = sanitize($entry['mode_of_payment']);
            $point_of_contact = sanitize($entry['point_of_contact']);
            $expected_payment_date = !empty($entry['expected_payment_date']) ? $entry['expected_payment_date'] : null;
            
            // Backend validation for phone number in point_of_contact
            if (preg_match('/[0-9]{10}/', $point_of_contact, $matches)) {
                $phone = preg_replace('/[\s\-\+]/', '', $matches[0]);
                if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
                    throw new Exception("Invalid phone number in Point of Contact for row " . ($index + 1));
                }
            }

            if (empty($mode_of_payment)) {
                throw new Exception("Please select a mode of payment for row " . ($index + 1));
            }
            
            // Handle File Upload
            $invoice_file_path = null;
            $invoice_original_name = null;
            
            if (isset($_FILES['entries']['name'][$index]['invoice_file']) && $_FILES['entries']['error'][$index]['invoice_file'] === 0) {
                $file = [
                    'name' => $_FILES['entries']['name'][$index]['invoice_file'],
                    'type' => $_FILES['entries']['type'][$index]['invoice_file'],
                    'tmp_name' => $_FILES['entries']['tmp_name'][$index]['invoice_file'],
                    'error' => $_FILES['entries']['error'][$index]['invoice_file'],
                    'size' => $_FILES['entries']['size'][$index]['invoice_file']
                ];
                
                $upload_dir = '../../uploads/commissions/invoices/' . $order_id . '/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                
                // Validate file
                $allowed_types = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                
                if (!in_array($mime_type, $allowed_types)) {
                    throw new Exception("Invalid file type for invoice in row " . ($index + 1));
                }
                
                if ($file['size'] > 5 * 1024 * 1024) {
                    throw new Exception("File too large for invoice in row " . ($index + 1) . " (Max 5MB)");
                }
                
                $filename = build_unique_filename($upload_dir, $file['name']);
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                    $invoice_file_path = 'uploads/commissions/invoices/' . $order_id . '/' . $filename;
                    $invoice_original_name = $file['name'];
                }
            }
            
            $stmt = $pdo->prepare("INSERT INTO commissions (order_id, invoice_number, invoice_file_path, invoice_original_name, amount_with_gst, amount_without_gst, gst_percentage, payment_amount, mode_of_payment, point_of_contact, expected_payment_date, friendly_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$order_id, $invoice_number, $invoice_file_path, $invoice_original_name, $amount_with_gst, $amount_without_gst, $gst_percentage, $payment_amount, $mode_of_payment, $point_of_contact, $expected_payment_date, $friendly_note]);
            $count++;
        }
        
        $pdo->commit();
        set_flash('success', "$count commission entries added successfully.");
        redirect('admin/commissions/view.php?order_id=' . $order_id);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Add Commissions</h1>
    <a href="index.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="add.php" method="POST" enctype="multipart/form-data" id="commissionForm">
    <div class="widget-card">
        <?php if (!$selected_order): ?>
            <h3>Section A: Order Selection</h3>
            <div class="form-group">
                <label class="form-label">Select Order *</label>
                <select name="order_id" id="order_select" class="form-input" required onchange="updateOrder(this.value)">
                    <option value="" disabled selected>Select</option>
                    <?php foreach ($eligible_orders as $o): ?>
                        <option value="<?php echo $o['id']; ?>" <?php echo ($order_id == $o['id']) ? 'selected' : ''; ?>>
                            <?php echo $o['order_ref']; ?> — <?php echo sanitize(decrypt_data($o['company_name'])); ?> — <?php echo $o['work_type']; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else: ?>
            <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
        <?php endif; ?>

        <?php if ($selected_order): ?>
            <div id="order_info" class="info-card" style="margin-top: 20px; padding: 20px; background: var(--bg-color); border-radius: 8px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Order Reference</p>
                    <p style="font-weight: 600;"><?php echo $selected_order['order_ref']; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Customer</p>
                    <p style="font-weight: 600;"><?php echo sanitize(decrypt_data($selected_order['company_name'])); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Customer PoC</p>
                    <p style="font-weight: 600;">
                        <?php if ($selected_order['poc']): ?>
                            <?php echo sanitize(decrypt_data($selected_order['poc']['name'])); ?> (<?php echo sanitize(decrypt_data($selected_order['poc']['phone'])); ?>)
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Vendor</p>
                    <p style="font-weight: 600;"><?php echo $selected_order['vendor_name'] ? sanitize(decrypt_data($selected_order['vendor_name'])) : 'Not Assigned'; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Type of Work</p>
                    <p style="font-weight: 600;"><?php echo $selected_order['work_type']; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Order Status</p>
                    <p style="font-weight: 600;"><?php echo $selected_order['status']; ?></p>
                </div>
            </div>

            <div class="form-group" style="margin-top: 20px;">
                <label class="form-label">Friendly Note</label>
                <textarea name="friendly_note" class="form-input" rows="2" placeholder="Add a general note about this commission batch..."></textarea>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($selected_order): ?>
        <div class="widget-card" style="margin-top: 20px;">
            <h3>Section B: Commission Entries</h3>
            <div id="entries_container">
                <!-- Entry Row Template -->
                <div class="commission-entry-row" style="padding: 20px; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 20px; position: relative;">
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">Invoice Number *</label>
                            <input type="text" name="entries[0][invoice_number]" class="form-input" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Amount Without GST *</label>
                            <div style="display: flex; align-items: center; gap: 5px;">
                                <span style="color: gray;">₹</span>
                                <input type="number" step="0.01" name="entries[0][amount_without_gst]" class="form-input entry-without-gst" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">GST % *</label>
                            <div style="display: flex; align-items: center; gap: 5px;">
                                <input type="number" step="0.01" name="entries[0][gst_percentage]" class="form-input entry-gst-percent" min="0" max="100" value="18.00" required>
                                <span style="color: gray;">%</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Amount With GST</label>
                            <div style="display: flex; align-items: center; gap: 5px;">
                                <span style="color: gray;">₹</span>
                                <input type="number" step="0.01" name="entries[0][amount_with_gst]" class="form-input entry-with-gst" readonly style="background-color: #f1f5f9;">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Payment Amount *</label>
                            <div style="display: flex; align-items: center; gap: 5px;">
                                <span style="color: gray;">₹</span>
                                <input type="number" step="0.01" name="entries[0][payment_amount]" class="form-input entry-amount" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Mode of Payment *</label>
                            <select name="entries[0][mode_of_payment]" class="form-input" required>
                                <option value="" disabled selected>Select</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Cash">Cash</option>
                                <option value="UPI">UPI</option>
                                <option value="NEFT">NEFT</option>
                                <option value="RTGS">RTGS</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Point of Contact *</label>
                            <input type="text" name="entries[0][point_of_contact]" class="form-input" required placeholder="Name or Name (Phone)">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Expected Payment Date</label>
                            <input type="date" name="entries[0][expected_payment_date]" class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Invoice File Upload</label>
                            <input type="file" name="entries[0][invoice_file]" class="form-input" accept="image/*,application/pdf">
                        </div>
                    </div>
                </div>
            </div>

            <button type="button" id="add_row_btn" class="btn btn-secondary" style="margin-top: 10px; display: flex; align-items: center; gap: 8px;">
                <svg style="width: 18px; height: 18px; fill: var(--text-color);" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                Add Another Commission
            </button>

            <!-- Live Summary -->
            <div id="live_summary" style="margin-top: 30px; padding: 20px; background: var(--bg-color); border-radius: 8px; border: 1px solid var(--border-color);">
                <h4 style="margin-top: 0; margin-bottom: 15px;">Live Summary</h4>
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px;">
                    <div>
                        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Entries</p>
                        <p id="sum_entries" style="font-weight: 700; font-size: 18px;">1</p>
                    </div>
                    <div>
                        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Amount</p>
                        <p id="sum_amount" style="font-weight: 700; font-size: 18px; color: var(--primary-blue);">₹0.00</p>
                    </div>
                    <div>
                        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Without GST</p>
                        <p id="sum_without_gst" style="font-weight: 700; font-size: 18px;">₹0.00</p>
                    </div>
                    <div>
                        <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total With GST</p>
                        <p id="sum_with_gst" style="font-weight: 700; font-size: 18px;">₹0.00</p>
                    </div>
                </div>
            </div>

            <div style="margin-top: 30px; display: flex; gap: 15px;">
                <button type="submit" class="btn btn-primary" style="padding: 15px 50px;">Save Commissions</button>
                <a href="index.php" class="btn btn-secondary" style="padding: 15px 50px; border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color); display: flex; align-items: center; justify-content: center;">Cancel</a>
            </div>
        </div>
    <?php endif; ?>
</form>

<script>
let rowCount = 1;

function updateOrder(orderId) {
    if (orderId) {
        window.location.href = `add.php?order_id=${orderId}`;
    }
}

document.getElementById('add_row_btn')?.addEventListener('click', function() {
    const container = document.getElementById('entries_container');
    const newRow = document.createElement('div');
    newRow.className = 'commission-entry-row';
    newRow.style = 'padding: 20px; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 20px; position: relative;';
    
    newRow.innerHTML = `
        <button type="button" class="remove-row-btn" style="position: absolute; top: -10px; right: -10px; background: #ef4444; color: white; border: none; width: 24px; height: 24px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center;">&times;</button>
        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px;">
            <div class="form-group">
                <label class="form-label">Invoice Number *</label>
                <input type="text" name="entries[${rowCount}][invoice_number]" class="form-input" required>
            </div>
            <div class="form-group">
                <label class="form-label">Amount Without GST *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="entries[${rowCount}][amount_without_gst]" class="form-input entry-without-gst" required>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">GST % *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <input type="number" step="0.01" name="entries[${rowCount}][gst_percentage]" class="form-input entry-gst-percent" min="0" max="100" value="18.00" required>
                    <span style="color: gray;">%</span>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Amount With GST</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="entries[${rowCount}][amount_with_gst]" class="form-input entry-with-gst" readonly style="background-color: #f1f5f9;">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Payment Amount *</label>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: gray;">₹</span>
                    <input type="number" step="0.01" name="entries[${rowCount}][payment_amount]" class="form-input entry-amount" required>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Mode of Payment *</label>
                <select name="entries[${rowCount}][mode_of_payment]" class="form-input" required>
                    <option value="" disabled selected>Select</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Cheque">Cheque</option>
                    <option value="Cash">Cash</option>
                    <option value="UPI">UPI</option>
                    <option value="NEFT">NEFT</option>
                    <option value="RTGS">RTGS</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Point of Contact *</label>
                <input type="text" name="entries[${rowCount}][point_of_contact]" class="form-input" required placeholder="Name or Name (Phone)">
            </div>
            <div class="form-group">
                <label class="form-label">Expected Payment Date</label>
                <input type="date" name="entries[${rowCount}][expected_payment_date]" class="form-input">
            </div>
            <div class="form-group">
                <label class="form-label">Invoice File Upload</label>
                <input type="file" name="entries[${rowCount}][invoice_file]" class="form-input" accept="image/*,application/pdf">
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
    rowCount++;
    updateSummary();
    
    newRow.querySelector('.remove-row-btn').addEventListener('click', function() {
        newRow.remove();
        updateSummary();
    });
});

function autoCalc(row) {
    const withoutGst = parseFloat(row.querySelector('.entry-without-gst').value) || 0;
    const gstPercent = parseFloat(row.querySelector('.entry-gst-percent').value) || 0;
    const withGstField = row.querySelector('.entry-with-gst');
    const paymentAmountField = row.querySelector('.entry-amount');
    
    const withGst = withoutGst * (1 + gstPercent / 100);
    withGstField.value = withGst.toFixed(2);
    
    // If user hasn't manually typed payment amount, or it was auto-populated before
    paymentAmountField.value = withGst.toFixed(2);
    
    updateSummary();
}

function updateSummary() {
    const rows = document.querySelectorAll('.commission-entry-row');
    let totalAmount = 0;
    let totalWithoutGst = 0;
    let totalWithGst = 0;
    
    rows.forEach(row => {
        const amount = parseFloat(row.querySelector('.entry-amount').value) || 0;
        const withoutGst = parseFloat(row.querySelector('.entry-without-gst').value) || 0;
        const withGst = parseFloat(row.querySelector('.entry-with-gst').value) || 0;
        
        totalAmount += amount;
        totalWithoutGst += withoutGst;
        totalWithGst += withGst;
    });
    
    document.getElementById('sum_entries').innerText = rows.length;
    document.getElementById('sum_amount').innerText = '₹' + totalAmount.toLocaleString('en-IN', {minimumFractionDigits: 2});
    document.getElementById('sum_without_gst').innerText = '₹' + totalWithoutGst.toLocaleString('en-IN', {minimumFractionDigits: 2});
    document.getElementById('sum_with_gst').innerText = '₹' + totalWithGst.toLocaleString('en-IN', {minimumFractionDigits: 2});
}

document.addEventListener('input', function(e) {
    const row = e.target.closest('.commission-entry-row');
    if (!row) return;

    if (e.target.classList.contains('entry-without-gst') || e.target.classList.contains('entry-gst-percent')) {
        autoCalc(row);
    } else if (e.target.classList.contains('entry-amount') || e.target.classList.contains('entry-with-gst')) {
        updateSummary();
    }
});

document.getElementById('commissionForm')?.addEventListener('submit', function(e) {
    const rows = document.querySelectorAll('.commission-entry-row');
    const phoneRegex = /^[6-9]\d{9}$/;
    
    for (let i = 0; i < rows.length; i++) {
        const row = rows[i];
        const poc = row.querySelector('input[name*="[point_of_contact]"]').value;
        const mode = row.querySelector('select[name*="[mode_of_payment]"]').value;
        
        if (!mode) {
            alert(`Row ${i+1}: Please select a mode of payment.`);
            e.preventDefault();
            return;
        }

        // Phone validation if phone is present in PoC
        const phoneMatch = poc.match(/[0-9]{10}/);
        if (phoneMatch) {
            const phone = phoneMatch[0];
            if (!phoneRegex.test(phone)) {
                alert(`Row ${i+1}: Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.`);
                e.preventDefault();
                return;
            }
        }
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
