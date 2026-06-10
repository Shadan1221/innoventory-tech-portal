<?php
require_once '../includes/auth.php';
require_client();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$client_user_id = $_SESSION['user_id'];
$client_stmt = $pdo->prepare("SELECT id FROM clients WHERE user_id = ?");
$client_stmt->execute([$client_user_id]);
$client_id = $client_stmt->fetchColumn();

// Fetch Payments
$stmt = $pdo->prepare("SELECT p.*, o.order_ref FROM payments p JOIN orders o ON p.order_id = o.id WHERE p.client_id = ? AND p.is_deleted = 0 ORDER BY p.expected_date DESC");
$stmt->execute([$client_id]);
$payments = $stmt->fetchAll();

// Calculate Totals
$total_expected = 0;
$total_received = 0;
$total_pending = 0;

foreach ($payments as $p) {
    $total_expected += $p['amount_expected'];
    $total_received += $p['amount_received'];
}
$total_pending = $total_expected - $total_received;

require_once '../includes/header.php';
?>

<h1>My Payments</h1>

<div class="table-container widget-card">
    <table>
        <thead>
            <tr>
                <th>S.No</th>
                <th>Order Ref</th>
                <th>Payment Expected</th>
                <th>Payment Received</th>
                <th>Last Payment Date</th>
                <th>Payment Pending</th>
                <th>Payment Expected Date</th>
                <th>Days Left</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $i => $p): 
                $pending = $p['amount_expected'] - $p['amount_received'];
                $today = new DateTime();
                $expected_date = new DateTime($p['expected_date']);
                $diff = $today->diff($expected_date);
                $days_left = $diff->invert ? -$diff->days : $diff->days;

                $row_color = '';
                if ($pending <= 0) {
                    $row_color = 'green';
                } elseif ($days_left < 0) {
                    $row_color = 'red';
                } else {
                    $row_color = 'blue';
                }
            ?>
                <tr>
                    <td><?php echo $i + 1; ?></td>
                    <td><?php echo $p['order_ref']; ?></td>
                    <td><?php echo number_format($p['amount_expected'], 2); ?></td>
                    <td><?php echo number_format($p['amount_received'], 2); ?></td>
                    <td><?php echo $p['last_payment_date'] ?: '-'; ?></td>
                    <td><?php echo number_format($pending, 2); ?></td>
                    <td style="color: <?php echo $row_color; ?>; font-weight: bold;">
                        <?php echo $p['expected_date']; ?>
                    </td>
                    <td><?php echo $days_left >= 0 ? $days_left : 'Overdue'; ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot style="font-weight: bold; background: var(--light-gray);">
            <tr>
                <td colspan="2" style="text-align: right;">TOTALS:</td>
                <td><?php echo number_format($total_expected, 2); ?></td>
                <td><?php echo number_format($total_received, 2); ?></td>
                <td></td>
                <td><?php echo number_format($total_pending, 2); ?></td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>
</div>

<div style="display: flex; gap: 10px; margin-top: 20px;">
    <button class="btn btn-secondary">
        <svg style="width: 14px; height: 14px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
        Export PDF
    </button>
    <button class="btn btn-secondary">
        <svg style="width: 14px; height: 14px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
        Export Excel
    </button>
</div>

<?php require_once '../includes/footer.php'; ?>
