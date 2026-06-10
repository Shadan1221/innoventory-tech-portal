<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$type = isset($_GET['type']) ? sanitize($_GET['type']) : '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!in_array($type, ['client', 'vendor']) || $id <= 0) {
    redirect('admin/payments/index.php');
}

$table = ($type === 'client') ? 'payments_client' : 'payments_vendor';
$join_table = ($type === 'client') ? 'clients' : 'vendors';
$join_id_col = ($type === 'client') ? 'client_id' : 'vendor_id';

// Pagination for history
$limit = 25;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$query = "SELECT p.*, o.order_ref, j.company_name 
          FROM $table p 
          JOIN orders o ON p.order_id = o.id 
          JOIN $join_table j ON p.$join_id_col = j.id 
          WHERE p.id = ? AND p.is_deleted = 0";
$stmt = $pdo->prepare($query);
$stmt->execute([$id]);
$record = $stmt->fetch();

if (!$record) {
    set_flash('error', 'Payment record not found.');
    redirect("admin/payments/{$type}s.php");
}

$amount_total = ($type === 'client') ? $record['amount_expected'] : $record['amount_decided'];
$amount_done = ($type === 'client') ? $record['amount_received'] : $record['amount_paid'];
$pending = $amount_total - $amount_done;

// Count entries for pagination
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM payment_entries WHERE payment_type = ? AND payment_record_id = ? AND is_deleted = 0");
$count_stmt->execute([$type, $id]);
$total_rows = (int)$count_stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total_rows / $limit));

// Fetch transaction history
$stmt = $pdo->prepare("SELECT * FROM payment_entries 
                       WHERE payment_type = ? AND payment_record_id = ? AND is_deleted = 0 
                       ORDER BY payment_date DESC, created_at DESC
                       LIMIT $limit OFFSET $offset");
$stmt->execute([$type, $id]);
$entries = $stmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = (float)$_POST['amount'];
    $payment_date = $_POST['payment_date'];
    $mode = $_POST['mode'];
    $ref = sanitize($_POST['reference_number']);
    $notes = sanitize($_POST['notes']);

    $errors = [];
    if (empty($mode)) {
        $errors[] = 'Please select a mode of payment.';
    }
    if ($amount <= 0) {
        $errors[] = 'Amount must be greater than zero.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO payment_entries (payment_type, payment_record_id, amount, payment_date, mode_of_payment, reference_number, notes) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$type, $id, $amount, $payment_date, $mode, $ref, $notes]);

            if ($type === 'client') {
                $stmt = $pdo->prepare("UPDATE payments_client SET amount_received = amount_received + ?, last_payment_date = ? WHERE id = ?");
            } else {
                $stmt = $pdo->prepare("UPDATE payments_vendor SET amount_paid = amount_paid + ?, last_payment_date = ? WHERE id = ?");
            }
            $stmt->execute([$amount, $payment_date, $id]);

            $pdo->commit();

            $updated_stmt = $pdo->prepare("SELECT p.*, o.order_ref, j.company_name
                FROM $table p
                JOIN orders o ON p.order_id = o.id
                JOIN $join_table j ON p.$join_id_col = j.id
                WHERE p.id = ? LIMIT 1");
            $updated_stmt->execute([$id]);
            $updated = $updated_stmt->fetch();

            if ($updated) {
                $total_expected = ($type === 'client') ? (float)$updated['amount_expected'] : (float)$updated['amount_decided'];
                $total_received = ($type === 'client') ? (float)$updated['amount_received'] : (float)$updated['amount_paid'];
                $entity_id = ($type === 'client') ? (int)$updated['client_id'] : (int)$updated['vendor_id'];

                send_payment_status_notifications($pdo, $type, [
                    'entity_id' => $entity_id,
                    'order_ref' => (string)$updated['order_ref'],
                    'party_name' => (string)decrypt_data($updated['company_name']),
                    'transaction_amount' => (float)$amount,
                    'total_expected' => $total_expected,
                    'total_received' => $total_received,
                    'total_pending' => ($total_expected - $total_received),
                    'expected_payment_date' => $updated['expected_payment_date'],
                    'mode_of_payment' => $mode,
                    'reference_number' => $ref
                ]);
            }

            if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub-admin') {
                send_admin_major_change_notification(
                    'sub-admin',
                    (int)$_SESSION['user_id'],
                    'Payment transaction registered',
                    '<p><strong>Type:</strong> ' . sanitize($type) . '</p><p><strong>Record ID:</strong> ' . (int)$id . '</p><p><strong>Amount:</strong> INR ' . number_format($amount, 2) . '</p>'
                );
            }

            set_flash('success', "Transaction of ₹" . number_format($amount, 2) . " registered successfully.");
            redirect("admin/payments/register-entry.php?type=$type&id=$id");
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Payment Entry Error: " . $e->getMessage());
            $errors[] = "Something went wrong. Please try again. If the issue persists, contact support.";
        }
    }
}

require_once '../../includes/header.php';
?>

<div style="margin-bottom: 25px;">
    <a href="<?php echo "{$type}s.php"; ?>" style="text-decoration: none; color: gray; font-size: 14px; display: flex; align-items: center; gap: 5px; margin-bottom: 10px;">
        <svg style="width: 16px; height: 16px; fill: gray;" viewBox="0 0 24 24"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>
        Back to <?php echo ucfirst($type); ?> Payments
    </a>
    <h1>Register <?php echo ucfirst($type); ?> Payment Entry</h1>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
        <ul style="margin: 0;">
            <?php foreach ($errors as $err): ?>
                <li><?php echo $err; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; align-items: start;">
    <div class="widget-card">
        <h3 style="margin-top: 0; border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">Payment Summary</h3>
        <div style="font-size: 14px; line-height: 1.8;">
            <p><strong>Order Ref:</strong><br><?php echo $record['order_ref']; ?></p>
            <p><strong><?php echo ucfirst($type); ?> Name:</strong><br><?php echo sanitize(decrypt_data($record['company_name'])); ?></p>
            <p><strong>Invoice Number:</strong><br><?php echo $record['invoice_number'] ?: '—'; ?></p>
            
            <div style="margin-top: 15px; padding: 15px; background: var(--bg-color); border-radius: 6px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                    <span>Total <?php echo ($type === 'client') ? 'Expected' : 'Decided'; ?>:</span>
                    <span style="font-weight: 600;">₹<?php echo number_format($amount_total, 2); ?></span>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                    <span>Already <?php echo ($type === 'client') ? 'Received' : 'Paid'; ?>:</span>
                    <span style="font-weight: 600; color: #10b981;">₹<?php echo number_format($amount_done, 2); ?></span>
                </div>
                <div style="display: flex; justify-content: space-between; padding-top: 5px; border-top: 1px solid var(--border-color); margin-top: 5px; font-weight: bold; font-size: 16px;">
                    <span>Still Pending:</span>
                    <span style="color: #f59e0b;">₹<?php echo number_format($pending, 2); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div>
        <form method="POST" class="widget-card" id="entryForm">
            <h3 style="margin-top: 0; margin-bottom: 20px;">New Transaction</h3>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div class="form-group">
                    <label class="form-label">Transaction Amount *</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 12px; top: 10px; color: gray;">₹</span>
                        <input type="number" step="0.01" name="amount" class="form-input" style="padding-left: 25px;" max="<?php echo $pending; ?>" value="<?php echo htmlspecialchars($_POST['amount'] ?? ($pending > 0 ? $pending : '')); ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Transaction Date *</label>
                    <input type="date" name="payment_date" class="form-input" value="<?php echo htmlspecialchars($_POST['payment_date'] ?? date('Y-m-d')); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Mode of Payment *</label>
                    <select name="mode" class="form-input" required>
                        <option value="" disabled <?php echo !isset($_POST['mode']) ? 'selected' : ''; ?>>Select</option>
                        <?php foreach (['Bank Transfer', 'Cheque', 'Cash', 'UPI', 'NEFT', 'RTGS', 'Other'] as $m): ?>
                            <option value="<?php echo $m; ?>" <?php echo ($_POST['mode'] ?? '') == $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Reference Number</label>
                    <input type="text" name="reference_number" class="form-input" placeholder="UTR, Cheque No, etc." value="<?php echo htmlspecialchars($_POST['reference_number'] ?? ''); ?>">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
            </div>
            <div style="margin-top: 20px; display: flex; gap: 15px;">
                <button type="submit" class="btn btn-primary" <?php echo $pending <= 0 ? 'disabled' : ''; ?>>Register Transaction</button>
                <a href="<?php echo "{$type}s.php"; ?>" class="btn btn-secondary" style="text-decoration: none; border: 1px solid var(--border-color); color: var(--text-color);">Cancel</a>
            </div>
        </form>

        <div class="widget-card" style="margin-top: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 20px;">Transaction History</h3>
            <div class="table-container">
                <table>
                    <thead><tr><th>Date</th><th>Amount (₹)</th><th>Mode</th><th>Reference</th><th>Notes</th></tr></thead>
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
            <?php if ($total_pages > 1): ?>
                <div style="display: flex; justify-content: center; gap: 5px; margin-top: 15px;">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?type=<?php echo $type; ?>&id=<?php echo $id; ?>&page=<?php echo $i; ?>" class="btn <?php echo $page == $i ? 'btn-primary' : 'btn-secondary'; ?>" style="padding: 4px 10px; font-size: 12px;"><?php echo $i; ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.getElementById('entryForm').addEventListener('submit', function(e) {
    if (!this.mode.value) {
        alert("Please select a mode of payment.");
        e.preventDefault();
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
