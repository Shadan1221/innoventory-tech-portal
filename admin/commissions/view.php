<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($order_id <= 0) redirect('admin/commissions/index.php');

// Fetch Order Info
$stmt = $pdo->prepare("SELECT o.*, c.company_name, c.id as client_id, v.company_name as vendor_name 
                       FROM orders o 
                       JOIN clients c ON o.client_id = c.id 
                       LEFT JOIN vendors v ON o.vendor_id = v.id 
                       WHERE o.id = ? AND o.is_deleted = 0");
$stmt->execute([$order_id]);
$order = $stmt->fetch();
if (!$order) redirect('admin/commissions/index.php');

// Fetch Client PoC
$stmt = $pdo->prepare("SELECT name, phone FROM client_contacts WHERE client_id = ? LIMIT 1");
$stmt->execute([$order['client_id']]);
$order['poc'] = $stmt->fetch();

// Fetch Commission Entries
$stmt = $pdo->prepare("SELECT * FROM commissions WHERE order_id = ? AND is_deleted = 0 ORDER BY created_at DESC");
$stmt->execute([$order_id]);
$commissions = $stmt->fetchAll();

// Fetch all payments for this order's commissions
$stmt = $pdo->prepare("SELECT cp.*, c.invoice_number 
                       FROM commission_payments cp 
                       JOIN commissions c ON cp.commission_id = c.id 
                       WHERE c.order_id = ? AND cp.is_deleted = 0 AND c.is_deleted = 0 
                       ORDER BY cp.payment_date DESC");
$stmt->execute([$order_id]);
$all_payments = $stmt->fetchAll();

// Group payments by commission_id for easy display
$grouped_payments = [];
foreach ($all_payments as $p) {
    $grouped_payments[$p['commission_id']][] = $p;
}

// Calculate Summary Statistics
$total_expected = 0;
$total_received = 0;
foreach ($commissions as $c) {
    $total_expected += $c['payment_amount'];
    $total_received += $c['total_received'];
}
$total_pending = $total_expected - $total_received;

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Order Commissions: <?php echo htmlspecialchars($order['order_ref']); ?></h1>
    <div style="display: flex; gap: 10px;">
        <a href="add.php?order_id=<?php echo $order_id; ?>" class="btn btn-primary" style="text-decoration: none; display: flex; align-items: center; gap: 8px;">
            <svg style="width: 18px; height: 18px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
            Add Commission
        </a>
        <a href="index.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
    </div>
</div>

<!-- Section A: Order Details & Statistics -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
    <div class="widget-card">
        <h3>Order Info</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px;">
            <p><strong>Order Ref:</strong><br><?php echo htmlspecialchars($order['order_ref']); ?></p>
            <p><strong>Customer:</strong><br><?php echo sanitize(decrypt_data($order['company_name'])); ?></p>
            <p><strong>Type of Work:</strong><br><?php echo htmlspecialchars($order['work_type']); ?></p>
            <p><strong>Vendor:</strong><br><?php echo $order['vendor_name'] ? sanitize(decrypt_data($order['vendor_name'])) : '<span style="color: gray;">Not Assigned</span>'; ?></p>
            <p><strong>Customer PoC:</strong><br>
                <?php if ($order['poc']): ?>
                    <?php echo sanitize(decrypt_data($order['poc']['name'])); ?> (<?php echo sanitize(decrypt_data($order['poc']['phone'])); ?>)
                <?php else: ?>
                    —
                <?php endif; ?>
            </p>
            <p><strong>Order Status:</strong><br>
                <?php 
                    $status_color = '#475569';
                    if ($order['status'] === 'Completed') $status_color = '#10b981';
                    if ($order['status'] === 'Blocked') $status_color = '#ef4444';
                    if (strpos($order['status'], 'Pending') !== false) $status_color = '#f59e0b';
                ?>
                <span style="background: <?php echo $status_color; ?>22; color: <?php echo $status_color; ?>; padding: 2px 10px; border-radius: 12px; font-size: 13px; font-weight: 600;">
                    <?php echo $order['status']; ?>
                </span>
            </p>
        </div>
    </div>

    <div class="widget-card">
        <h3>Financial Summary</h3>
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-top: 15px; text-align: center;">
            <div style="background: var(--bg-color); padding: 15px; border-radius: 8px;">
                <p style="color: gray; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Commission</p>
                <p style="font-weight: 700; font-size: 18px; margin: 0;">₹<?php echo number_format($total_expected, 2); ?></p>
            </div>
            <div style="background: #10b98115; padding: 15px; border-radius: 8px;">
                <p style="color: #10b981; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Received</p>
                <p style="font-weight: 700; font-size: 18px; color: #10b981; margin: 0;">₹<?php echo number_format($total_received, 2); ?></p>
            </div>
            <div style="background: #f59e0b15; padding: 15px; border-radius: 8px;">
                <p style="color: #f59e0b; font-size: 12px; margin-bottom: 5px; text-transform: uppercase;">Total Pending</p>
                <p style="font-weight: 700; font-size: 18px; color: #f59e0b; margin: 0;">₹<?php echo number_format($total_pending, 2); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Section B: Commission List -->
<h2>Commission Entries</h2>

<?php if (empty($commissions)): ?>
    <div class="widget-card" style="text-align: center; padding: 40px; color: gray;">
        No commission entries registered for this order yet.
    </div>
<?php else: ?>
    <?php foreach ($commissions as $c): 
        $pending = $c['payment_amount'] - $c['total_received'];
        $status_label = "Pending";
        $status_color = "#ef4444";
        
        if ($c['is_fully_paid'] == 1) {
            $status_label = "Fully Paid";
            $status_color = "#10b981";
        } elseif ($c['total_received'] > 0) {
            $status_label = "Partially Paid";
            $status_color = "#f59e0b";
        }
    ?>
        <div class="widget-card" style="margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 15px; margin-bottom: 15px;">
                <h3 style="margin: 0; display: flex; align-items: center; gap: 10px;">
                    Invoice: <?php echo htmlspecialchars($c['invoice_number']); ?>
                    <span style="background: <?php echo $status_color; ?>22; color: <?php echo $status_color; ?>; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                        <?php echo $status_label; ?>
                    </span>
                </h3>
                <div style="display: flex; gap: 10px;">
                    <?php if (!$c['is_fully_paid']): ?>
                        <a href="register-payment.php?commission_id=<?php echo $c['id']; ?>" class="btn btn-primary" style="font-size: 13px; padding: 8px 16px; text-decoration: none;">Register Payment</a>
                        <a href="edit.php?id=<?php echo $c['id']; ?>" class="btn btn-secondary" style="font-size: 13px; padding: 8px 16px; border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Edit</a>
                    <?php else: ?>
                        <span style="color: gray; font-size: 13px;">Fully Paid</span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px;">
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">AMOUNT (WITHOUT GST)</p>
                    <p style="font-weight: 600; margin: 0;">₹<?php echo number_format($c['amount_without_gst'], 2); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">GST DETAILS</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo number_format($c['gst_percentage'], 2); ?>% (₹<?php echo number_format($c['amount_with_gst'] - $c['amount_without_gst'], 2); ?>)</p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">TOTAL COMMISSION AMOUNT</p>
                    <p style="font-weight: 600; margin: 0; color: var(--primary-blue);">₹<?php echo number_format($c['payment_amount'], 2); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">EXPECTED PAYMENT DATE</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo $c['expected_payment_date'] ? date('d M Y', strtotime($c['expected_payment_date'])) : '—'; ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">TOTAL RECEIVED</p>
                    <p style="font-weight: 600; margin: 0; color: #10b981;">₹<?php echo number_format($c['total_received'], 2); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">TOTAL PENDING</p>
                    <p style="font-weight: 600; margin: 0; color: #f59e0b;">₹<?php echo number_format($pending, 2); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">MODE OF PAYMENT EXPECTED</p>
                    <p style="font-weight: 600; margin: 0;"><?php echo htmlspecialchars($c['mode_of_payment']); ?></p>
                </div>
                <div>
                    <p style="color: gray; font-size: 12px; margin-bottom: 5px;">INVOICE FILE</p>
                    <p style="font-weight: 600; margin: 0;">
                        <?php if ($c['invoice_file_path']): ?>
                            <a href="<?php echo asset($c['invoice_file_path']); ?>" target="_blank" style="color: var(--primary-blue); text-decoration: none;">Download File</a>
                        <?php else: ?>
                            <span style="color: gray;">No invoice uploaded</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <?php if ($c['friendly_note']): ?>
                <div style="background: var(--bg-color); padding: 12px; border-radius: 6px; font-size: 13px; margin-bottom: 15px;">
                    <strong>Note:</strong> <?php echo htmlspecialchars($c['friendly_note']); ?>
                </div>
            <?php endif; ?>

            <!-- Payment History Sub-table -->
            <h4 style="margin-top: 15px; margin-bottom: 10px;">Payment History</h4>
            <div class="table-container" style="border: 1px solid var(--border-color); border-radius: 6px; overflow: hidden;">
                <table>
                    <thead>
                        <tr style="background-color: var(--bg-color); color: var(--text-color);">
                            <th style="background-color: transparent; color: inherit; font-size: 13px; padding: 8px 12px;">Payment Date</th>
                            <th style="background-color: transparent; color: inherit; font-size: 13px; padding: 8px 12px;">Amount Paid</th>
                            <th style="background-color: transparent; color: inherit; font-size: 13px; padding: 8px 12px;">Mode of Payment</th>
                            <th style="background-color: transparent; color: inherit; font-size: 13px; padding: 8px 12px;">Receipt</th>
                            <th style="background-color: transparent; color: inherit; font-size: 13px; padding: 8px 12px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $payments = $grouped_payments[$c['id']] ?? [];
                        if (empty($payments)): 
                        ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 15px; color: gray; font-size: 13px;">No payments registered for this invoice yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payments as $p): ?>
                                <tr>
                                    <td style="font-size: 13px; padding: 8px 12px;"><?php echo date('d M Y', strtotime($p['payment_date'])); ?></td>
                                    <td style="font-size: 13px; padding: 8px 12px; font-weight: 600; color: #10b981;">₹<?php echo number_format($p['amount_paid'], 2); ?></td>
                                    <td style="font-size: 13px; padding: 8px 12px;"><?php echo htmlspecialchars($p['mode_of_payment']); ?></td>
                                    <td style="font-size: 13px; padding: 8px 12px;">
                                        <?php if ($p['receipt_file_path']): ?>
                                            <a href="<?php echo asset($p['receipt_file_path']); ?>" target="_blank" title="Download Receipt">
                                                <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                            </a>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 13px; padding: 8px 12px; color: gray;"><?php echo htmlspecialchars($p['notes'] ?: '—'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once '../../includes/footer.php'; ?>
