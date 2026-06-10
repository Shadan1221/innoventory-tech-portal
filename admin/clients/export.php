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

$where = ["c.is_deleted = 0"];
$params = [];

if ($range_type === 'filtered') {
    if (!empty($current_params['company_type'])) {
        $where[] = "c.company_type = ?";
        $params[] = $current_params['company_type'];
    }
    if (!empty($current_params['search'])) {
        $search = $current_params['search'];
        $where[] = "(c.city LIKE ? OR c.state LIKE ? OR c.country LIKE ? OR u.username LIKE ?)";
        $s = "%$search%";
        $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
    }
}

$where_sql = implode(" AND ", $where);
$query = "SELECT c.*, u.username FROM clients c JOIN users u ON c.user_id = u.id WHERE $where_sql ORDER BY c.onboarding_date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$clients = $stmt->fetchAll();

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="clients_export_' . date('Y-m-d') . '.xls"');
    
    echo '<table border="1">';
    echo '<tr>
            <th>Onboarding Date</th>
            <th>Company Name</th>
            <th>Type</th>
            <th>Username</th>
            <th>City</th>
            <th>Country</th>
            <th>GST Number</th>
            <th>DPIIT Registered</th>
          </tr>';
    
    foreach ($clients as $c) {
        echo '<tr>';
        echo '<td>' . $c['onboarding_date'] . '</td>';
        echo '<td>' . decrypt_data($c['company_name']) . '</td>';
        echo '<td>' . $c['company_type'] . '</td>';
        echo '<td>' . $c['username'] . '</td>';
        echo '<td>' . $c['city'] . '</td>';
        echo '<td>' . $c['country'] . '</td>';
        echo '<td>' . $c['gst_number'] . '</td>';
        echo '<td>' . $c['dpiit_registered'] . '</td>';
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
        <title>Client Export - <?php echo date('d-M-Y'); ?></title>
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
            <span>Printable Client Report</span>
            <button onclick="window.print()" style="padding: 5px 15px; cursor: pointer;">Print to PDF</button>
        </div>
        <div class="header">
            <h2>Innoventory Solutions</h2>
            <h3>Client List Export - <?php echo date('d-M-Y'); ?></h3>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Company Name</th>
                    <th>Type</th>
                    <th>Username</th>
                    <th>City</th>
                    <th>Country</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clients as $c): ?>
                    <tr>
                        <td><?php echo date('d-M-Y', strtotime($c['onboarding_date'])); ?></td>
                        <td><?php echo decrypt_data($c['company_name']); ?></td>
                        <td><?php echo $c['company_type']; ?></td>
                        <td><?php echo $c['username']; ?></td>
                        <td><?php echo $c['city']; ?></td>
                        <td><?php echo $c['country']; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
}
?>
