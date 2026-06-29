<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$format = $_POST['export_format'] ?? 'excel';
$cols_type = $_POST['export_cols'] ?? 'all';
$range_type = $_POST['export_range'] ?? 'filtered';
$current_params = [];
parse_str($_POST['current_params'] ?? '', $current_params);

$where = ["o.is_deleted = 0"];
$params = [];

if ($range_type === 'filtered') {
    if (!empty($current_params['status'])) {
        $where[] = "o.status = ?";
        $params[] = $current_params['status'];
    }
    if (!empty($current_params['work_type'])) {
        $where[] = "o.work_type = ?";
        $params[] = $current_params['work_type'];
    }
    if (!empty($current_params['search'])) {
        $search = $current_params['search'];
        $where[] = "(o.order_ref LIKE ? OR o.country LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
}

$where_sql = implode(" AND ", $where);
$query = "SELECT o.*, c.company_name FROM orders o JOIN clients c ON o.client_id = c.id WHERE $where_sql ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="orders_export_' . date('Y-m-d') . '.xls"');
    
    echo '<table border="1">';
    echo '<tr>';
    if (!is_field_hidden('orders', 'order_ref')) echo '<th>Order Ref</th>';
    if (!is_field_hidden('orders', 'client_id')) echo '<th>Customer</th>';
    if (!is_field_hidden('orders', 'work_type')) echo '<th>Work Type</th>';
    if (!is_field_hidden('orders', 'order_onboarding_date')) echo '<th>Date Filed</th>';
    if (!is_field_hidden('orders', 'status')) echo '<th>Status</th>';
    if (!is_field_hidden('orders', 'expected_completion_date')) echo '<th>Days Left</th>';
    if (!is_field_hidden('orders', 'country')) echo '<th>Country</th>';
    if (!is_field_hidden('orders', 'expected_completion_date')) echo '<th>Expected Completion</th>';
    if (!is_field_hidden('orders', 'total_invoice_value')) echo '<th>Total Value</th>';
    echo '</tr>';
    
    foreach ($orders as $o) {
        echo '<tr>';
        if (!is_field_hidden('orders', 'order_ref')) echo '<td>' . htmlspecialchars($o['order_ref']) . '</td>';
        if (!is_field_hidden('orders', 'client_id')) echo '<td>' . htmlspecialchars(decrypt_data($o['company_name'])) . '</td>';
        if (!is_field_hidden('orders', 'work_type')) echo '<td>' . htmlspecialchars($o['work_type']) . '</td>';
        if (!is_field_hidden('orders', 'order_onboarding_date')) echo '<td>' . htmlspecialchars($o['date_filed']) . '</td>';
        if (!is_field_hidden('orders', 'status')) echo '<td>' . htmlspecialchars($o['status']) . '</td>';
        if (!is_field_hidden('orders', 'expected_completion_date')) echo '<td>' . htmlspecialchars($o['days_left']) . '</td>';
        if (!is_field_hidden('orders', 'country')) echo '<td>' . htmlspecialchars($o['country']) . '</td>';
        if (!is_field_hidden('orders', 'expected_completion_date')) echo '<td>' . htmlspecialchars($o['expected_completion_date']) . '</td>';
        if (!is_field_hidden('orders', 'total_invoice_value')) echo '<td>' . htmlspecialchars($o['total_invoice_value']) . '</td>';
        echo '</tr>';
    }
    echo '</table>';
    exit;
} else {
    // PDF (Printable HTML)
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Order Export - <?php echo date('d-M-Y'); ?></title>
        <style>
            body { font-family: sans-serif; font-size: 12px; }
            table { width: 100%; border-collapse: collapse; margin-top: 20px; }
            th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
            th { background: #f4f4f4; }
            .header { text-align: center; margin-bottom: 20px; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print" style="background: #333; color: white; padding: 10px; display: flex; justify-content: space-between; align-items: center;">
            <span>Printable Order Report</span>
            <button onclick="window.print()" style="padding: 5px 15px; cursor: pointer;">Print to PDF</button>
        </div>
        <div class="header">
            <h2>Innoventory Solutions</h2>
            <h3>Order List Export - <?php echo date('d-M-Y'); ?></h3>
        </div>
        <table>
            <thead>
                <tr>
                    <?php if (!is_field_hidden('orders', 'order_ref')): ?><th>Ref</th><?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'client_id')): ?><th>Customer</th><?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'work_type')): ?><th>Work Type</th><?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?><th>Date Filed</th><?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'status')): ?><th>Status</th><?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?><th>Days Left</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <?php if (!is_field_hidden('orders', 'order_ref')): ?><td><?php echo $o['order_ref']; ?></td><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'client_id')): ?><td><?php echo decrypt_data($o['company_name']); ?></td><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'work_type')): ?><td><?php echo $o['work_type']; ?></td><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?><td><?php echo date('d-M-Y', strtotime($o['date_filed'])); ?></td><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'status')): ?><td><?php echo $o['status']; ?></td><?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?><td><?php echo $o['days_left']; ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
}
?>
