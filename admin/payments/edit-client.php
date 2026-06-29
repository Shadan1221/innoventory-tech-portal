<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/payments/clients.php');

// Fetch the client payment record
$stmt = $pdo->prepare("SELECT p.*, o.order_ref, o.work_type, o.total_invoice_value, o.gst_govt_fees, c.company_name 
                       FROM payments_client p 
                       JOIN orders o ON p.order_id = o.id 
                       JOIN clients c ON p.client_id = c.id 
                       WHERE p.id = ? AND p.is_deleted = 0");
$stmt->execute([$id]);
$record = $stmt->fetch();

if (!$record) {
    set_flash('error', 'Client payment record not found.');
    redirect('admin/payments/clients.php');
}

// Fetch transaction history
$stmt = $pdo->prepare("SELECT * FROM payment_entries 
                       WHERE payment_type = 'client' AND payment_record_id = ? AND is_deleted = 0 
                       ORDER BY payment_date DESC, created_at DESC");
$stmt->execute([$id]);
$entries = $stmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $invoice_number = sanitize($_POST['invoice_number']);
    $amount_expected = (float)$_POST['amount_expected'];
    $amount_received = (float)$_POST['amount_received'];
    $payment_date = $_POST['transaction_date'];
    $expected_payment_date = $_POST['expected_payment_date'] ?: null;
    $last_payment_date = $_POST['last_payment_date'] ?: null;
    $notes = sanitize($_POST['notes']);

    // Sub-transaction entry fields
    $t_amount = (float)$_POST['t_amount'];
    $t_date = $_POST['transaction_date'];
    $t_mode = $_POST['mode_of_payment'];
    $t_ref = sanitize($_POST['reference_number']);

    try {
        $pdo->beginTransaction();

        if ($t_amount > 0 && empty($t_mode)) {
            throw new Exception("Please select a mode of payment for the new transaction.");
        }

        // Update main record
        $stmt = $pdo->prepare("UPDATE payments_client SET 
                                invoice_number = ?, 
                                amount_expected = ?, 
                                amount_received = ?, 
                                payment_date = ?, 
                                expected_payment_date = ?, 
                                last_payment_date = ?, 
                                notes = ? 
                                WHERE id = ?");
        $stmt->execute([$invoice_number, $amount_expected, $amount_received, $payment_date, $expected_payment_date, $last_payment_date, $notes, $id]);

        // Insert transaction entry if amount > 0
        if ($t_amount > 0) {
            $stmt = $pdo->prepare("INSERT INTO payment_entries (payment_type, payment_record_id, amount, payment_date, mode_of_payment, reference_number, notes) 
                                   VALUES ('client', ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$id, $t_amount, $t_date, $t_mode, $t_ref, $notes]);

            // Increment the amount_received in the main record
            $stmt = $pdo->prepare("UPDATE payments_client SET amount_received = amount_received + ?, last_payment_date = ? WHERE id = ?");
            $stmt->execute([$t_amount, $t_date, $id]);
        }

        $pdo->commit();

        $final_received = $amount_received + ($t_amount > 0 ? $t_amount : 0);
        $party_name = decrypt_data($record['company_name']);
        send_payment_status_notifications($pdo, 'client', [
            'entity_id' => (int)$record['client_id'],
            'order_ref' => (string)$record['order_ref'],
            'party_name' => (string)$party_name,
            'transaction_amount' => (float)$t_amount,
            'total_expected' => (float)$amount_expected,
            'total_received' => (float)$final_received,
            'total_pending' => (float)($amount_expected - $final_received),
            'expected_payment_date' => $expected_payment_date,
            'mode_of_payment' => $t_mode,
            'reference_number' => $t_ref
        ]);

        if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
            send_admin_major_change_notification(
                'sub-admin',
                (int)$_SESSION['user_id'],
                'Client payment updated',
                '<p><strong>Order Ref:</strong> ' . sanitize($record['order_ref']) . '</p><p><strong>New expected:</strong> INR ' . number_format($amount_expected, 2) . '</p><p><strong>Total received:</strong> INR ' . number_format($final_received, 2) . '</p>'
            );
        }

        set_flash('success', 'Client payment record updated successfully.');
        redirect('admin/payments/clients.php');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error', $e->getMessage());
    }
}

require_once '../../includes/header.php';
?>

<div style="margin-bottom: 25px;">
    <a href="clients.php" style="text-decoration: none; color: gray; font-size: 14px; display: flex; align-items: center; gap: 5px; margin-bottom: 10px;">
        <svg style="width: 16px; height: 16px; fill: gray;" viewBox="0 0 24 24"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>
        Back to Client Payments
    </a>
    <h1>Edit Client Payment</h1>
</div>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; align-items: start;">
    <!-- Order Info Card -->
    <div class="widget-card" style="position: sticky; top: 20px;">
        <h3 style="margin-top: 0; border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">Order Details</h3>
        <div style="font-size: 14px; line-height: 1.6;">
            <p><strong>Order Ref:</strong><br><?php echo $record['order_ref']; ?></p>
            <p><strong>Customer:</strong><br><?php echo sanitize(decrypt_data($record['company_name'])); ?></p>
            <p><strong>Work Type:</strong><br><?php echo $record['work_type']; ?></p>
            <div style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed var(--border-color);">
                <p><strong>Invoice Value:</strong> ₹<?php echo number_format($record['total_invoice_value'], 2); ?></p>
                <p><strong>GST + Govt Fees:</strong> ₹<?php echo number_format($record['gst_govt_fees'], 2); ?></p>
                <p style="font-weight: bold; font-size: 16px; color: var(--primary-blue);">Grand Total: ₹<?php echo number_format($record['total_invoice_value'] + $record['gst_govt_fees'], 2); ?></p>
            </div>
            <div style="margin-top: 15px; padding: 10px; background: var(--bg-color); border-radius: 4px;">
                <p style="margin: 0;"><strong>Previously Expected:</strong> ₹<?php echo number_format($record['amount_expected'], 2); ?></p>
                <p style="margin: 5px 0 0 0;"><strong>Already Received:</strong> ₹<?php echo number_format($record['amount_received'], 2); ?></p>
                <p style="margin: 5px 0 0 0; color: #f59e0b; font-weight: bold;">Still Pending: ₹<?php echo number_format($record['amount_expected'] - $record['amount_received'], 2); ?></p>
            </div>
        </div>
    </div>

    <div>
        <form method="POST" class="widget-card" id="payment-form">
            <h3 style="margin-top: 0; margin-bottom: 20px;">Payment Information</h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div class="form-group">
                    <label class="form-label">Invoice Number(s)</label>
                    <input type="text" name="invoice_number" class="form-input" placeholder="e.g. INV-001, INV-002, INV-003" value="<?php echo sanitize($record['invoice_number']); ?>">
                    <small style="color: gray;">Separate multiple invoice numbers with commas</small>
                </div>
                <div class="form-group">
                    <label class="form-label">Pending Amount</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 12px; top: 10px; color: gray;">₹</span>
                        <input type="number" step="0.01" name="amount_expected" class="form-input" style="padding-left: 25px; opacity: 0.65; cursor: not-allowed;" value="<?php echo $record['amount_expected']; ?>" readonly>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Amount Received *</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 12px; top: 10px; color: gray;">₹</span>
                        <input type="number" step="0.01" name="amount_received" class="form-input" style="padding-left: 25px;" value="<?php echo $record['amount_received']; ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Transaction Date *</label>
                    <input type="date" name="transaction_date" class="form-input" value="<?php echo $record['payment_date']; ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Mode of Payment *</label>
                    <select name="mode_of_payment" class="form-input">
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
                    <input type="date" name="expected_payment_date" class="form-input" value="<?php echo $record['expected_payment_date']; ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Last Payment Date</label>
                    <input type="date" name="last_payment_date" class="form-input" value="<?php echo $record['last_payment_date']; ?>">
                </div>

                <div style="grid-column: 1 / -1; margin-top: 10px; padding: 20px; border: 1px dashed var(--primary-blue); border-radius: 8px; background: var(--primary-blue)05;">
                    <h4 style="margin-top: 0; color: var(--primary-blue); display: flex; align-items: center; gap: 8px;">
                        <svg style="width: 20px; height: 20px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/><path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>
                        Register New Transaction (Optional)
                    </h4>
                    <p style="font-size: 13px; color: gray; margin-bottom: 15px;">Add an individual payment entry. This will automatically increment the "Amount Received" total.</p>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label">New Amount</label>
                            <div style="position: relative;">
                                <span style="position: absolute; left: 12px; top: 10px; color: gray;">₹</span>
                                <input type="number" step="0.01" name="t_amount" class="form-input" style="padding-left: 25px;" placeholder="0.00">
                            </div>
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <p style="font-size: 12px; color: gray; margin-top: 25px;">The transaction will use the "Transaction Date" and "Mode of Payment" selected above.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-group" style="margin-top: 20px;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="3"><?php echo sanitize($record['notes']); ?></textarea>
            </div>

            <div style="margin-top: 30px; display: flex; gap: 15px;">
                <button type="submit" class="btn btn-primary">Save All Changes</button>
                <a href="clients.php" class="btn btn-secondary" style="text-decoration: none; border: 1px solid var(--border-color); color: var(--text-color);">Cancel</a>
            </div>
        </form>

        <!-- Transaction History -->
        <div class="widget-card" style="margin-top: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 20px;">Transaction History</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Amount (₹)</th>
                            <th>Mode</th>
                            <th>Reference</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($entries)): ?>
                            <tr><td colspan="5" style="text-align: center; color: gray; padding: 20px;">No transaction entries found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($entries as $e): ?>
                                <tr>
                                    <td><?php echo date('d M Y', strtotime($e['payment_date'])); ?></td>
                                    <td style="font-weight: 600;">₹<?php echo number_format($e['amount'], 2); ?></td>
                                    <td><?php echo $e['mode_of_payment']; ?></td>
                                    <td><?php echo $e['reference_number'] ?: '—'; ?></td>
                                    <td style="font-size: 13px;"><?php echo sanitize($e['notes']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
