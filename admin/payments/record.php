<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$type = isset($_GET['type']) ? $_GET['type'] : 'client';
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

// Fetch all orders for dropdown
$orders_list = $pdo->query("SELECT o.id, o.order_ref, o.work_type, c.company_name 
    FROM orders o 
    JOIN clients c ON o.client_id = c.id 
    WHERE o.is_deleted = 0 
    ORDER BY o.created_at DESC")->fetchAll();

$selected_order_info = null;
$existing_payment_record = null;

if ($order_id > 0) {
    if ($type === 'client') {
        $stmt = $pdo->prepare("SELECT o.*, c.company_name, c.id as client_id 
            FROM orders o 
            JOIN clients c ON o.client_id = c.id 
            WHERE o.id = ?");
        $stmt->execute([$order_id]);
        $selected_order_info = $stmt->fetch();
        
        if ($selected_order_info) {
            // Get PoC
            $stmt = $pdo->prepare("SELECT name, phone FROM client_contacts WHERE client_id = ? LIMIT 1");
            $stmt->execute([$selected_order_info['client_id']]);
            $selected_order_info['poc'] = $stmt->fetch();
            
            // Get existing payment record
            $stmt = $pdo->prepare("SELECT * FROM payments_client WHERE order_id = ? AND is_deleted = 0");
            $stmt->execute([$order_id]);
            $existing_payment_record = $stmt->fetch();
        }
    } else {
        $stmt = $pdo->prepare("SELECT o.*, v.company_name, v.id as vendor_id 
            FROM orders o 
            LEFT JOIN vendors v ON o.vendor_id = v.id 
            WHERE o.id = ?");
        $stmt->execute([$order_id]);
        $selected_order_info = $stmt->fetch();
        
        if ($selected_order_info && $selected_order_info['vendor_id']) {
            // Get PoC
            $stmt = $pdo->prepare("SELECT name, phone FROM vendor_contacts WHERE vendor_id = ? LIMIT 1");
            $stmt->execute([$selected_order_info['vendor_id']]);
            $selected_order_info['poc'] = $stmt->fetch();
            
            // Get existing payment record
            $stmt = $pdo->prepare("SELECT * FROM payments_vendor WHERE order_id = ? AND is_deleted = 0");
            $stmt->execute([$order_id]);
            $existing_payment_record = $stmt->fetch();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_for = $_POST['payment_for']; // client or vendor
    $order_id = (int)$_POST['order_id'];
    $transaction_amount = (float)$_POST['transaction_amount'];
    $transaction_date = $_POST['transaction_date'];
    $mode_of_payment = sanitize($_POST['mode_of_payment']);
    $ref_num = sanitize($_POST['reference_number']);
    $notes = sanitize($_POST['notes']);
    
    if (empty($mode_of_payment)) {
        $error = "Please select a mode of payment.";
    } else {
        try {
            $pdo->beginTransaction();
            
            if ($payment_for === 'client') {
                $client_id = (int)$_POST['client_id'];
                $invoice_number = sanitize($_POST['invoice_number']);
                $amount_expected = (float)$_POST['amount_expected'];
                $expected_payment_date = !empty($_POST['expected_payment_date']) ? $_POST['expected_payment_date'] : null;
                $last_payment_date = !empty($_POST['last_payment_date']) ? $_POST['last_payment_date'] : $transaction_date;
                $final_received = $transaction_amount;
                
                // Check if record exists
                $stmt = $pdo->prepare("SELECT id, amount_received FROM payments_client WHERE order_id = ? AND is_deleted = 0");
                $stmt->execute([$order_id]);
                $record = $stmt->fetch();
                
                if ($record) {
                    $payment_record_id = $record['id'];
                    $new_received = $record['amount_received'] + $transaction_amount;
                    $final_received = $new_received;
                    $stmt = $pdo->prepare("UPDATE payments_client SET 
                        amount_expected = ?, 
                        amount_received = ?, 
                        payment_date = ?, 
                        expected_payment_date = ?, 
                        last_payment_date = ?, 
                        invoice_number = ?, 
                        notes = ? 
                        WHERE id = ?");
                    $stmt->execute([$amount_expected, $new_received, $transaction_date, $expected_payment_date, $last_payment_date, $invoice_number, $notes, $payment_record_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO payments_client 
                        (order_id, client_id, payment_date, amount_expected, amount_received, expected_payment_date, last_payment_date, invoice_number, notes) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$order_id, $client_id, $transaction_date, $amount_expected, $transaction_amount, $expected_payment_date, $last_payment_date, $invoice_number, $notes]);
                    $payment_record_id = $pdo->lastInsertId();
                }
                
                $redirect = 'clients.php';
            } else {
                $vendor_id = (int)$_POST['vendor_id'];
                $vendor_ref_number = sanitize($_POST['vendor_ref_number']);
                $invoice_number = sanitize($_POST['invoice_number']);
                $amount_decided = (float)$_POST['amount_decided'];
                $expected_payment_date = !empty($_POST['expected_payment_date']) ? $_POST['expected_payment_date'] : null;
                $last_payment_date = !empty($_POST['last_payment_date']) ? $_POST['last_payment_date'] : $transaction_date;
                $final_paid = $transaction_amount;
                
                // Check if record exists
                $stmt = $pdo->prepare("SELECT id, amount_paid FROM payments_vendor WHERE order_id = ? AND is_deleted = 0");
                $stmt->execute([$order_id]);
                $record = $stmt->fetch();
                
                if ($record) {
                    $payment_record_id = $record['id'];
                    $new_paid = $record['amount_paid'] + $transaction_amount;
                    $final_paid = $new_paid;
                    $stmt = $pdo->prepare("UPDATE payments_vendor SET 
                        amount_decided = ?, 
                        amount_paid = ?, 
                        payment_date = ?, 
                        expected_payment_date = ?, 
                        last_payment_date = ?, 
                        vendor_ref_number = ?, 
                        invoice_number = ?, 
                        notes = ? 
                        WHERE id = ?");
                    $stmt->execute([$amount_decided, $new_paid, $transaction_date, $expected_payment_date, $last_payment_date, $vendor_ref_number, $invoice_number, $notes, $payment_record_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO payments_vendor 
                        (order_id, vendor_id, payment_date, amount_decided, amount_paid, expected_payment_date, last_payment_date, vendor_ref_number, invoice_number, notes) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$order_id, $vendor_id, $transaction_date, $amount_decided, $transaction_amount, $expected_payment_date, $last_payment_date, $vendor_ref_number, $invoice_number, $notes]);
                    $payment_record_id = $pdo->lastInsertId();
                }
                
                $redirect = 'vendors.php';
            }
            
            // Insert Entry Log
            $stmt = $pdo->prepare("INSERT INTO payment_entries (payment_type, payment_record_id, amount, payment_date, mode_of_payment, reference_number, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$payment_for, $payment_record_id, $transaction_amount, $transaction_date, $mode_of_payment, $ref_num, $notes]);
            
            $pdo->commit();

            $party_name = isset($selected_order_info['company_name']) ? decrypt_data($selected_order_info['company_name']) : '';
            if ($payment_for === 'client') {
                send_payment_status_notifications($pdo, 'client', [
                    'entity_id' => (int)$client_id,
                    'order_ref' => (string)($selected_order_info['order_ref'] ?? ''),
                    'party_name' => (string)$party_name,
                    'transaction_amount' => (float)$transaction_amount,
                    'total_expected' => (float)$amount_expected,
                    'total_received' => (float)$final_received,
                    'total_pending' => (float)($amount_expected - $final_received),
                    'expected_payment_date' => $expected_payment_date,
                    'mode_of_payment' => $mode_of_payment,
                    'reference_number' => $ref_num
                ]);
            } else {
                send_payment_status_notifications($pdo, 'vendor', [
                    'entity_id' => (int)$vendor_id,
                    'order_ref' => (string)($selected_order_info['order_ref'] ?? ''),
                    'party_name' => (string)$party_name,
                    'transaction_amount' => (float)$transaction_amount,
                    'total_expected' => (float)$amount_decided,
                    'total_received' => (float)$final_paid,
                    'total_pending' => (float)($amount_decided - $final_paid),
                    'expected_payment_date' => $expected_payment_date,
                    'mode_of_payment' => $mode_of_payment,
                    'reference_number' => $ref_num
                ]);
            }

            if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
                send_admin_major_change_notification(
                    'sub-admin',
                    (int)$_SESSION['user_id'],
                    'Payment record created/updated',
                    '<p><strong>Payment Type:</strong> ' . sanitize($payment_for) . '</p><p><strong>Order Ref:</strong> ' . sanitize((string)($selected_order_info['order_ref'] ?? 'N/A')) . '</p><p><strong>Amount:</strong> INR ' . number_format($transaction_amount, 2) . '</p>'
                );
            }

            set_flash('success', "Payment recorded successfully.");
            redirect('admin/payments/' . $redirect);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Record a Payment</h1>
    <a href="index.php" class="btn btn-secondary" style="text-decoration: none; border: 1px solid var(--border-color); color: var(--text-color);">Back to Dashboard</a>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="record.php" method="POST" id="payment-form">
    <!-- SECTION 1: PAYMENT TYPE SELECTION -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3 style="margin-top: 0; margin-bottom: 15px;">Section 1: Payment For</h3>
        <div style="display: flex; gap: 30px;">
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
                <input type="radio" name="payment_for" value="client" <?php echo $type === 'client' ? 'checked' : ''; ?> onchange="updateType('client')"> 
                Client (Received FROM client)
            </label>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
                <input type="radio" name="payment_for" value="vendor" <?php echo $type === 'vendor' ? 'checked' : ''; ?> onchange="updateType('vendor')"> 
                Vendor (Paid TO vendor)
            </label>
        </div>
    </div>

    <!-- SECTION 2: ORDER SELECTION -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3 style="margin-top: 0; margin-bottom: 15px;">Section 2: Order Selection</h3>
        <div class="form-group">
            <label class="form-label">Select Order *</label>
            <select name="order_id" id="order_id" class="form-input" required onchange="updateOrder(this.value)">
                <option value="" disabled selected>Select</option>
                <?php foreach ($orders_list as $o): ?>
                    <option value="<?php echo $o['id']; ?>" <?php echo $order_id === (int)$o['id'] ? 'selected' : ''; ?>>
                        <?php echo $o['order_ref']; ?> — <?php echo sanitize(decrypt_data($o['company_name'])); ?> — <?php echo $o['work_type']; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($selected_order_info): ?>
            <div id="order-info-card" style="margin-top: 20px; padding: 20px; background: var(--bg-color); border-radius: 8px; border: 1px solid var(--border-color); display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <div>
                    <p style="color: gray; font-size: 12px; text-transform: uppercase; margin-bottom: 5px;">Order Reference</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo $selected_order_info['order_ref']; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; text-transform: uppercase; margin-bottom: 5px;"><?php echo $type === 'client' ? 'Client' : 'Vendor'; ?> Name</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo sanitize(decrypt_data($selected_order_info['company_name'])); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; text-transform: uppercase; margin-bottom: 5px;">Type of Work</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo $selected_order_info['work_type']; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; text-transform: uppercase; margin-bottom: 5px;">PoC Details</p>
                    <p style="font-weight: 600; margin: 0;">
                        <?php if (isset($selected_order_info['poc'])): ?>
                            <?php echo sanitize(decrypt_data($selected_order_info['poc']['name'])); ?> (<?php echo sanitize(decrypt_data($selected_order_info['poc']['phone'])); ?>)
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </p>
                </div>
                <?php if ($type === 'client'): 
                    $invoice_val = (float)$selected_order_info['total_invoice_value'];
                    $gst = (float)$selected_order_info['gst_govt_fees'];
                    $grand_total = $invoice_val + $gst;
                ?>
                    <div>
                        <p style="color: gray; font-size: 12px; text-transform: uppercase; margin-bottom: 5px;">Grand Total</p>
                        <p style="font-weight: 600; margin: 0; color: var(--primary-blue);">₹<?php echo number_format($grand_total, 2); ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if ($existing_payment_record): ?>
                    <div style="grid-column: 1 / -1; margin-top: 10px; padding-top: 15px; border-top: 1px solid var(--border-color); display: flex; gap: 40px;">
                        <div>
                            <p style="color: gray; font-size: 11px; text-transform: uppercase; margin-bottom: 2px;">Amount Expected/Decided</p>
                            <p style="font-weight: 700; margin: 0;">₹<?php echo number_format($type === 'client' ? $existing_payment_record['amount_expected'] : $existing_payment_record['amount_decided'], 2); ?></p>
                        </div>
                        <div>
                            <p style="color: gray; font-size: 11px; text-transform: uppercase; margin-bottom: 2px;">Already Received/Paid</p>
                            <p style="font-weight: 700; margin: 0; color: #10b981;">₹<?php echo number_format($type === 'client' ? $existing_payment_record['amount_received'] : $existing_payment_record['amount_paid'], 2); ?></p>
                        </div>
                        <div>
                            <p style="color: gray; font-size: 11px; text-transform: uppercase; margin-bottom: 2px;">Still Pending</p>
                            <p style="font-weight: 700; margin: 0; color: #f59e0b;">₹<?php echo number_format($type === 'client' ? ($existing_payment_record['amount_expected'] - $existing_payment_record['amount_received']) : ($existing_payment_record['amount_decided'] - $existing_payment_record['amount_paid']), 2); ?></p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($selected_order_info): ?>
        <div class="widget-card" style="margin-bottom: 25px;">
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <?php if ($type === 'client'): ?>
                    <input type="hidden" name="client_id" value="<?php echo $selected_order_info['client_id']; ?>">
                    <div class="form-group">
                        <label class="form-label">Invoice Number(s)</label>
                        <input type="text" name="invoice_number" class="form-input" placeholder="e.g. INV-001, INV-002, INV-003" value="<?php echo $existing_payment_record ? $existing_payment_record['invoice_number'] : ''; ?>">
                        <small style="color: gray;">Separate multiple invoice numbers with commas</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Pending Amount</label>
                        <div style="position: relative;">
                            <span style="position: absolute; left: 10px; top: 10px; color: gray;">₹</span>
                            <input type="number" step="0.01" name="amount_expected" class="form-input" style="padding-left: 25px; opacity: 0.65; cursor: not-allowed;" readonly value="<?php echo $existing_payment_record ? $existing_payment_record['amount_expected'] : $grand_total; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Amount Received *</label>
                        <div style="position: relative;">
                            <span style="position: absolute; left: 10px; top: 10px; color: gray;">₹</span>
                            <input type="number" step="0.01" name="transaction_amount" class="form-input" style="padding-left: 25px;" required>
                        </div>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="vendor_id" value="<?php echo $selected_order_info['vendor_id']; ?>">
                    <div class="form-group">
                        <label class="form-label">Vendor Reference Number</label>
                        <input type="text" name="vendor_ref_number" class="form-input" value="<?php echo $existing_payment_record ? $existing_payment_record['vendor_ref_number'] : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Invoice Number(s)</label>
                        <input type="text" name="invoice_number" class="form-input" placeholder="e.g. INV-001, INV-002, INV-003" value="<?php echo $existing_payment_record ? $existing_payment_record['invoice_number'] : ''; ?>">
                        <small style="color: gray;">Separate multiple invoice numbers with commas</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Pending Amount</label>
                        <div style="position: relative;">
                            <span style="position: absolute; left: 10px; top: 10px; color: gray;">₹</span>
                            <input type="number" step="0.01" name="amount_decided" class="form-input" style="padding-left: 25px; opacity: 0.65; cursor: not-allowed;" readonly value="<?php echo $existing_payment_record ? $existing_payment_record['amount_decided'] : $selected_order_info['amount_to_pay_vendor']; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Amount Paid *</label>
                        <div style="position: relative;">
                            <span style="position: absolute; left: 10px; top: 10px; color: gray;">₹</span>
                            <input type="number" step="0.01" name="transaction_amount" class="form-input" style="padding-left: 25px;" required>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Transaction Date *</label>
                    <input type="date" name="transaction_date" class="form-input" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Mode of Payment *</label>
                    <select name="mode_of_payment" class="form-input" required>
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
                    <label class="form-label">Reference Number</label>
                    <input type="text" name="reference_number" class="form-input" placeholder="UTR/cheque/UPI ref">
                </div>
                <div class="form-group">
                    <label class="form-label">Expected Payment Date</label>
                    <input type="date" name="expected_payment_date" class="form-input" value="<?php echo $existing_payment_record ? $existing_payment_record['expected_payment_date'] : ''; ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Last Payment Date</label>
                    <input type="date" name="last_payment_date" class="form-input" value="<?php echo $existing_payment_record ? $existing_payment_record['last_payment_date'] : ''; ?>">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-input" rows="3"><?php echo $existing_payment_record ? $existing_payment_record['notes'] : ''; ?></textarea>
                </div>
            </div>
        </div>

        <div style="display: flex; gap: 15px;">
            <button type="submit" class="btn btn-primary" style="padding: 12px 40px;">Save Payment Record</button>
            <a href="index.php" class="btn btn-secondary" style="text-decoration: none; padding: 12px 40px; border: 1px solid var(--border-color); color: var(--text-color); display: flex; align-items: center;">Cancel</a>
        </div>
    <?php endif; ?>
</form>

<script>
function updateType(type) {
    const orderId = document.getElementById('order_id').value;
    window.location.href = `record.php?type=${type}&order_id=${orderId}`;
}

function updateOrder(orderId) {
    const type = document.querySelector('input[name="payment_for"]:checked').value;
    window.location.href = `record.php?type=${type}&order_id=${orderId}`;
}

document.getElementById('payment-form')?.addEventListener('submit', function(e) {
    const amount = parseFloat(document.querySelector('input[name="transaction_amount"]').value);
    const mode = document.querySelector('select[name="mode_of_payment"]').value;
    
    if (isNaN(amount) || amount <= 0) {
        alert('Please enter a valid amount.');
        e.preventDefault();
        return;
    }
    
    if (!mode) {
        alert('Please select a mode of payment.');
        e.preventDefault();
        return;
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
