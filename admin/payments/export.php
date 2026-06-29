<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$type = $_POST['type'] ?? 'client';
$format = $_POST['format'] ?? 'excel';
$range_type = $_POST['range'] ?? 'filtered';
$filter_params = json_decode($_POST['filter_params'] ?? '{}', true) ?: [];

$where = ["p.is_deleted = 0"];
$params = [];

if ($type === 'client') {
    if ($range_type === 'filtered') {
        $search = isset($filter_params['search']) ? sanitize($filter_params['search']) : '';
        if ($search !== '') {
            $where[] = "(o.order_ref LIKE ? OR c.company_name LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $fy = isset($filter_params['fy']) ? sanitize($filter_params['fy']) : '';
        if ($fy !== '') {
            $fy_range = get_fy_date_range($fy);
            if ($fy_range) {
                $where[] = "p.payment_date BETWEEN ? AND ?";
                $params[] = $fy_range['from'];
                $params[] = $fy_range['to'];
            }
        }

        $status = isset($filter_params['status']) ? sanitize($filter_params['status']) : 'all';
        if ($status !== 'all') {
            if ($status === 'paid') $where[] = "(p.amount_expected - p.amount_received) <= 0";
            elseif ($status === 'pending') $where[] = "(p.amount_expected - p.amount_received) > 0";
            elseif ($status === 'overdue') $where[] = "(p.amount_expected - p.amount_received) > 0 AND p.expected_payment_date < CURDATE()";
        }

        $date_from = isset($filter_params['date_from']) ? sanitize($filter_params['date_from']) : '';
        if ($date_from !== '') {
            $where[] = "p.payment_date >= ?";
            $params[] = $date_from;
        }
        $date_to = isset($filter_params['date_to']) ? sanitize($filter_params['date_to']) : '';
        if ($date_to !== '') {
            $where[] = "p.payment_date <= ?";
            $params[] = $date_to;
        }

        $years = isset($filter_params['years']) ? (array)$filter_params['years'] : [];
        if (!empty($years)) {
            $year_placeholders = implode(',', array_fill(0, count($years), '?'));
            $where[] = "YEAR(p.payment_date) IN ($year_placeholders)";
            foreach ($years as $y) $params[] = (int)$y;
        }
    }

    $where_sql = implode(" AND ", $where);
    $query = "SELECT p.*, o.order_ref, o.total_invoice_value, o.gst_govt_fees, o.amount_paid_vendor, c.company_name 
              FROM payments_client p 
              JOIN orders o ON p.order_id = o.id 
              JOIN clients c ON o.client_id = c.id 
              WHERE $where_sql 
              ORDER BY p.payment_date DESC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    if ($format === 'excel') {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="client_payments_export_' . date('Y-m-d') . '.xls"');
        
        echo '<table border="1">';
        echo '<tr>
                <th>Payment Date</th>
                <th>Customer Name</th>
                <th>Order Ref</th>
                <th>Invoice Number</th>
                <th>Amount Expected</th>
                <th>Amount Received</th>
                <th>Pending Amount</th>
                <th>Expected Payment Date</th>
                <th>Total Invoice Value (Base)</th>
                <th>GST & Govt Fees</th>
                <th>Paid to Vendor</th>
                <th>Profit</th>
                <th>Notes</th>
              </tr>';
        
        foreach ($records as $r) {
            $pending = $r['amount_expected'] - $r['amount_received'];
            $profit = (float)$r['total_invoice_value'] - (float)$r['amount_paid_vendor'] - (float)$r['gst_govt_fees'];
            echo '<tr>';
            echo '<td>' . htmlspecialchars($r['payment_date']) . '</td>';
            echo '<td>' . htmlspecialchars(decrypt_data($r['company_name'])) . '</td>';
            echo '<td>' . htmlspecialchars($r['order_ref']) . '</td>';
            echo '<td>' . htmlspecialchars($r['invoice_number']) . '</td>';
            echo '<td>' . number_format($r['amount_expected'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['amount_received'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($pending, 2, '.', '') . '</td>';
            echo '<td>' . htmlspecialchars($r['expected_payment_date'] ?: '—') . '</td>';
            echo '<td>' . number_format($r['total_invoice_value'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['gst_govt_fees'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['amount_paid_vendor'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($profit, 2, '.', '') . '</td>';
            echo '<td>' . htmlspecialchars($r['notes']) . '</td>';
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
            <title>Client Payments Export - <?php echo date('d-M-Y'); ?></title>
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
                <span>Printable Client Payments Report</span>
                <button onclick="window.print()" style="padding: 5px 15px; cursor: pointer;">Print to PDF</button>
            </div>
            <div class="header">
                <h2>Innoventory Solutions</h2>
                <h3>Client Payments Report - <?php echo date('d-M-Y'); ?></h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Order</th>
                        <th>Invoice</th>
                        <th>Expected</th>
                        <th>Received</th>
                        <th>Pending</th>
                        <th>Base Value</th>
                        <th>GST/Fees</th>
                        <th>Vendor Paid</th>
                        <th>Profit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): 
                        $pending = $r['amount_expected'] - $r['amount_received'];
                        $profit = (float)$r['total_invoice_value'] - (float)$r['amount_paid_vendor'] - (float)$r['gst_govt_fees'];
                    ?>
                        <tr>
                            <td><?php echo date('d-M-Y', strtotime($r['payment_date'])); ?></td>
                            <td><?php echo decrypt_data($r['company_name']); ?></td>
                            <td><?php echo $r['order_ref']; ?></td>
                            <td><?php echo $r['invoice_number']; ?></td>
                            <td>₹<?php echo number_format($r['amount_expected'], 2); ?></td>
                            <td>₹<?php echo number_format($r['amount_received'], 2); ?></td>
                            <td>₹<?php echo number_format($pending, 2); ?></td>
                            <td>₹<?php echo number_format($r['total_invoice_value'], 2); ?></td>
                            <td>₹<?php echo number_format($r['gst_govt_fees'], 2); ?></td>
                            <td>₹<?php echo number_format($r['amount_paid_vendor'], 2); ?></td>
                            <td style="font-weight: bold; color: #10b981;">₹<?php echo number_format($profit, 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </body>
        </html>
        <?php
    }
} else {
    // VENDOR PAYMENTS EXPORT
    if ($range_type === 'filtered') {
        $search = isset($filter_params['search']) ? sanitize($filter_params['search']) : '';
        if ($search !== '') {
            $where[] = "(o.order_ref LIKE ? OR v.company_name LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $fy = isset($filter_params['fy']) ? sanitize($filter_params['fy']) : '';
        if ($fy !== '') {
            $fy_range = get_fy_date_range($fy);
            if ($fy_range) {
                $where[] = "p.payment_date BETWEEN ? AND ?";
                $params[] = $fy_range['from'];
                $params[] = $fy_range['to'];
            }
        }

        $status = isset($filter_params['status']) ? sanitize($filter_params['status']) : 'all';
        if ($status !== 'all') {
            if ($status === 'paid') $where[] = "(p.amount_decided - p.amount_paid) <= 0";
            elseif ($status === 'pending') $where[] = "(p.amount_decided - p.amount_paid) > 0";
            elseif ($status === 'overdue') $where[] = "(p.amount_decided - p.amount_paid) > 0 AND p.expected_payment_date < CURDATE()";
        }

        $date_from = isset($filter_params['date_from']) ? sanitize($filter_params['date_from']) : '';
        if ($date_from !== '') {
            $where[] = "p.payment_date >= ?";
            $params[] = $date_from;
        }
        $date_to = isset($filter_params['date_to']) ? sanitize($filter_params['date_to']) : '';
        if ($date_to !== '') {
            $where[] = "p.payment_date <= ?";
            $params[] = $date_to;
        }

        $years = isset($filter_params['years']) ? (array)$filter_params['years'] : [];
        if (!empty($years)) {
            $year_placeholders = implode(',', array_fill(0, count($years), '?'));
            $where[] = "YEAR(p.payment_date) IN ($year_placeholders)";
            foreach ($years as $y) $params[] = (int)$y;
        }
    }

    $where_sql = implode(" AND ", $where);
    $query = "SELECT p.*, o.order_ref, o.total_invoice_value, o.gst_govt_fees, o.amount_paid_vendor, v.company_name 
              FROM payments_vendor p 
              JOIN orders o ON p.order_id = o.id 
              JOIN vendors v ON p.vendor_id = v.id 
              WHERE $where_sql 
              ORDER BY p.payment_date DESC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    if ($format === 'excel') {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="vendor_payments_export_' . date('Y-m-d') . '.xls"');
        
        echo '<table border="1">';
        echo '<tr>
                <th>Payment Date</th>
                <th>Vendor Name</th>
                <th>Order Ref</th>
                <th>Vendor Ref No</th>
                <th>Invoice Number</th>
                <th>Amount Decided</th>
                <th>Amount Paid</th>
                <th>Pending Amount</th>
                <th>Expected Payment Date</th>
                <th>Total Invoice Value (Base)</th>
                <th>GST & Govt Fees</th>
                <th>Paid to Vendor</th>
                <th>Profit</th>
                <th>Notes</th>
              </tr>';
        
        foreach ($records as $r) {
            $pending = $r['amount_decided'] - $r['amount_paid'];
            $profit = (float)$r['total_invoice_value'] - (float)$r['amount_paid_vendor'] - (float)$r['gst_govt_fees'];
            echo '<tr>';
            echo '<td>' . htmlspecialchars($r['payment_date']) . '</td>';
            echo '<td>' . htmlspecialchars(decrypt_data($r['company_name'])) . '</td>';
            echo '<td>' . htmlspecialchars($r['order_ref']) . '</td>';
            echo '<td>' . htmlspecialchars($r['vendor_ref_number']) . '</td>';
            echo '<td>' . htmlspecialchars($r['invoice_number']) . '</td>';
            echo '<td>' . number_format($r['amount_decided'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['amount_paid'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($pending, 2, '.', '') . '</td>';
            echo '<td>' . htmlspecialchars($r['expected_payment_date'] ?: '—') . '</td>';
            echo '<td>' . number_format($r['total_invoice_value'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['gst_govt_fees'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($r['amount_paid_vendor'], 2, '.', '') . '</td>';
            echo '<td>' . number_format($profit, 2, '.', '') . '</td>';
            echo '<td>' . htmlspecialchars($r['notes']) . '</td>';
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
            <title>Vendor Payments Export - <?php echo date('d-M-Y'); ?></title>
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
                <span>Printable Vendor Payments Report</span>
                <button onclick="window.print()" style="padding: 5px 15px; cursor: pointer;">Print to PDF</button>
            </div>
            <div class="header">
                <h2>Innoventory Solutions</h2>
                <h3>Vendor Payments Report - <?php echo date('d-M-Y'); ?></h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Vendor</th>
                        <th>Order</th>
                        <th>Ref No</th>
                        <th>Invoice</th>
                        <th>Decided</th>
                        <th>Paid</th>
                        <th>Pending</th>
                        <th>Base Value</th>
                        <th>GST/Fees</th>
                        <th>Profit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): 
                        $pending = $r['amount_decided'] - $r['amount_paid'];
                        $profit = (float)$r['total_invoice_value'] - (float)$r['amount_paid_vendor'] - (float)$r['gst_govt_fees'];
                    ?>
                        <tr>
                            <td><?php echo date('d-M-Y', strtotime($r['payment_date'])); ?></td>
                            <td><?php echo decrypt_data($r['company_name']); ?></td>
                            <td><?php echo $r['order_ref']; ?></td>
                            <td><?php echo $r['vendor_ref_number']; ?></td>
                            <td><?php echo $r['invoice_number']; ?></td>
                            <td>₹<?php echo number_format($r['amount_decided'], 2); ?></td>
                            <td>₹<?php echo number_format($r['amount_paid'], 2); ?></td>
                            <td>₹<?php echo number_format($pending, 2); ?></td>
                            <td>₹<?php echo number_format($r['total_invoice_value'], 2); ?></td>
                            <td>₹<?php echo number_format($r['gst_govt_fees'], 2); ?></td>
                            <td style="font-weight: bold; color: #10b981;">₹<?php echo number_format($profit, 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </body>
        </html>
        <?php
    }
}
