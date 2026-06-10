<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$commission_id = isset($_GET['commission_id']) ? (int)$_GET['commission_id'] : 0;
if ($commission_id <= 0) redirect('admin/commissions/index.php');

// Fetch Commission Entry
$stmt = $pdo->prepare("SELECT c.*, o.order_ref, o.client_id, cl.company_name as customer_name 
                       FROM commissions c 
                       JOIN orders o ON c.order_id = o.id 
                       JOIN clients cl ON o.client_id = cl.id 
                       WHERE c.id = ? AND c.is_deleted = 0");
$stmt->execute([$commission_id]);
$commission = $stmt->fetch();
if (!$commission) redirect('admin/commissions/index.php');

$total_pending = $commission['payment_amount'] - $commission['total_received'];

// Fetch Payment History
$stmt = $pdo->prepare("SELECT * FROM commission_payments WHERE commission_id = ? AND is_deleted = 0 ORDER BY payment_date DESC");
$stmt->execute([$commission_id]);
$payments = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$commission['is_fully_paid']) {
    try {
        $amount_paid = (float)$_POST['amount_paid'];
        $payment_date = $_POST['payment_date'];
        $mode_of_payment = sanitize($_POST['mode_of_payment']);
        $notes = sanitize($_POST['notes']);
        
        if ($amount_paid <= 0) throw new Exception("Payment amount must be greater than zero.");
        if ($amount_paid > $total_pending + 0.01) throw new Exception("Payment amount cannot exceed pending amount (₹" . number_format($total_pending, 2) . ")");
        
        $pdo->beginTransaction();
        
        // Handle Receipt Upload
        $receipt_file_path = null;
        $receipt_original_name = null;
        
        if (isset($_FILES['receipt_file']) && $_FILES['receipt_file']['error'] === 0) {
            $upload_dir = '../../uploads/commissions/receipts/' . $commission_id . '/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $filename = build_unique_filename($upload_dir, $_FILES['receipt_file']['name']);
            if (move_uploaded_file($_FILES['receipt_file']['tmp_name'], $upload_dir . $filename)) {
                $receipt_file_path = 'uploads/commissions/receipts/' . $commission_id . '/' . $filename;
                $receipt_original_name = $_FILES['receipt_file']['name'];
            }
        }
        
        // Insert Payment Record
        $stmt = $pdo->prepare("INSERT INTO commission_payments (commission_id, amount_paid, payment_date, mode_of_payment, receipt_file_path, receipt_original_name, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$commission_id, $amount_paid, $payment_date, $mode_of_payment, $receipt_file_path, $receipt_original_name, $notes]);
        
        // Update Commission Entry
        $new_total_received = $commission['total_received'] + $amount_paid;
        $is_fully_paid = ($new_total_received >= $commission['payment_amount'] - 0.01) ? 1 : 0;
        
        $stmt = $pdo->prepare("UPDATE commissions SET total_received = ?, is_fully_paid = ? WHERE id = ?");
        $stmt->execute([$new_total_received, $is_fully_paid, $commission_id]);
        
        $pdo->commit();

        send_payment_status_notifications($pdo, 'client', [
            'entity_id' => (int)$commission['client_id'],
            'order_ref' => (string)$commission['order_ref'],
            'party_name' => (string)decrypt_data($commission['customer_name']),
            'transaction_amount' => (float)$amount_paid,
            'total_expected' => (float)$commission['payment_amount'],
            'total_received' => (float)$new_total_received,
            'total_pending' => (float)($commission['payment_amount'] - $new_total_received),
            'expected_payment_date' => null,
            'mode_of_payment' => $mode_of_payment,
            'reference_number' => ''
        ]);

        if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
            send_admin_major_change_notification(
                'sub-admin',
                (int)$_SESSION['user_id'],
                'Commission payment registered',
                '<p><strong>Commission ID:</strong> ' . (int)$commission_id . '</p><p><strong>Order Ref:</strong> ' . sanitize($commission['order_ref']) . '</p><p><strong>Amount:</strong> INR ' . number_format($amount_paid, 2) . '</p>'
            );
        }

        set_flash('success', "Payment of ₹" . number_format($amount_paid, 2) . " registered successfully.");
        redirect('register-payment.php?commission_id=' . $commission_id);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Register Commission Payment</h1>
    <a href="view.php?order_id=<?php echo $commission['order_id']; ?>" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to Order Commissions</a>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px;">
    <div>
        <div class="widget-card">
            <h3>Commission Summary</h3>
            <div style="display: flex; flex-direction: column; gap: 15px;">
                <p><strong>Order Ref:</strong><br><?php echo $commission['order_ref']; ?></p>
                <p><strong>Customer:</strong><br><?php echo sanitize(decrypt_data($commission['customer_name'])); ?></p>
                <p><strong>Invoice Number:</strong><br><?php echo $commission['invoice_number']; ?></p>
                <hr style="border: 0; border-top: 1px solid var(--border-color);">
                <p><strong>Total Commission:</strong><br>₹<?php echo number_format($commission['payment_amount'], 2); ?></p>
                <p style="color: #10b981;"><strong>Total Received:</strong><br>₹<?php echo number_format($commission['total_received'], 2); ?></p>
                <p style="color: #f59e0b;"><strong>Total Pending:</strong><br><span style="font-size: 20px; font-weight: 700;">₹<?php echo number_format($total_pending, 2); ?></span></p>
                
                <?php if ($commission['is_fully_paid']): ?>
                    <div style="background: #10b98122; color: #10b981; padding: 10px; border-radius: 4px; text-align: center; font-weight: 700;">
                        FULLY PAID
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <?php if (!$commission['is_fully_paid']): ?>
            <div class="widget-card" style="margin-bottom: 20px;">
                <h3>Register New Payment</h3>
                <form action="register-payment.php?commission_id=<?php echo $commission_id; ?>" method="POST" enctype="multipart/form-data">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group">
                            <label class="form-label">Amount Paid *</label>
                            <div style="display: flex; align-items: center; gap: 5px;">
                                <span style="color: gray;">₹</span>
                                <input type="number" step="0.01" name="amount_paid" class="form-input" required max="<?php echo $total_pending; ?>" value="<?php echo $total_pending; ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Payment Date *</label>
                            <input type="date" name="payment_date" class="form-input" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Mode of Payment *</label>
                            <select name="mode_of_payment" class="form-input" required>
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
                            <label class="form-label">Upload Receipt (Optional)</label>
                            <input type="file" name="receipt_file" class="form-input" accept="image/*,application/pdf">
                        </div>
                    </div>
                    <div class="form-group" style="margin-top: 20px;">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-input" rows="2" placeholder="Any specific details about this payment..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top: 10px; padding: 10px 30px;">Register Payment</button>
                </form>
            </div>
        <?php else: ?>
            <div class="alert alert-info" style="background-color: #d1ecf1; color: #0c5460; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                This commission has been fully paid. No further payments can be registered.
            </div>
        <?php endif; ?>

        <div class="widget-card">
            <h3>Payment History</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Mode</th>
                            <th>Receipt</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payments)): ?>
                            <tr><td colspan="5" style="text-align: center; padding: 20px;">No payments registered yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($p['payment_date'])); ?></td>
                                <td style="font-weight: 600;">₹<?php echo number_format($p['amount_paid'], 2); ?></td>
                                <td><?php echo $p['mode_of_payment']; ?></td>
                                <td>
                                    <?php if ($p['receipt_file_path']): ?>
                                        <a href="<?php echo asset($p['receipt_file_path']); ?>" target="_blank" title="Download Receipt">
                                            <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                        </a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td style="font-size: 13px; color: gray;"><?php echo $p['notes'] ?: '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
