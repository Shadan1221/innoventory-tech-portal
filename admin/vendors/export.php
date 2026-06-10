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

$where = ["v.is_deleted = 0"];
$params = [];

if ($range_type === 'filtered') {
    if (!empty($current_params['company_type'])) {
        $where[] = "v.company_type = ?";
        $params[] = $current_params['company_type'];
    }
    if (!empty($current_params['startup_benefits'])) {
        $where[] = "v.startup_benefits = ?";
        $params[] = $current_params['startup_benefits'];
    }
    if (!empty($current_params['work_type'])) {
        $where[] = "v.work_types LIKE ?";
        $params[] = "%" . $current_params['work_type'] . "%";
    }
    if (!empty($current_params['search'])) {
        $search = $current_params['search'];
        $where[] = "(v.city LIKE ? OR v.state LIKE ? OR v.country LIKE ? OR u.username LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
}

$where_sql = implode(" AND ", $where);
$query = "SELECT v.*, u.username FROM vendors v JOIN users u ON v.user_id = u.id WHERE $where_sql ORDER BY v.onboarding_date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$vendors = $stmt->fetchAll();

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="vendors_export_' . date('Y-m-d') . '.xls"');
    
    echo '<table border="1">';
    echo '<tr>
            <th>Onboarding Date</th>
            <th>Company Name</th>
            <th>Type</th>
            <th>Username</th>
            <th>Address</th>
            <th>City</th>
            <th>State</th>
            <th>Country</th>
            <th>GST Number</th>
            <th>Startup Benefits</th>
            <th>Work Types</th>
          </tr>';
    
    foreach ($vendors as $v) {
        $work_types = json_decode((string)($v['work_types'] ?? ''), true) ?: [];
        $work_str = implode(', ', $work_types);
        if ($v['work_types_other']) $work_str .= ' (' . $v['work_types_other'] . ')';

        echo '<tr>';
        echo '<td>' . $v['onboarding_date'] . '</td>';
        echo '<td>' . decrypt_data($v['company_name']) . '</td>';
        echo '<td>' . $v['company_type'] . '</td>';
        echo '<td>' . $v['username'] . '</td>';
        echo '<td>' . decrypt_data($v['company_address']) . '</td>';
        echo '<td>' . $v['city'] . '</td>';
        echo '<td>' . $v['state'] . '</td>';
        echo '<td>' . $v['country'] . '</td>';
        echo '<td>' . $v['gst_number'] . '</td>';
        echo '<td>' . $v['startup_benefits'] . '</td>';
        echo '<td>' . $work_str . '</td>';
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
        <title>Vendor Export - <?php echo date('d-M-Y'); ?></title>
        <style>
            body { font-family: sans-serif; font-size: 12px; }
            table { width: 100%; border-collapse: collapse; margin-top: 20px; }
            th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
            th { background: #f4f4f4; }
            .header { text-align: center; margin-bottom: 20px; }
            @media print {
                .no-print { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="no-print" style="background: #333; color: white; padding: 10px; display: flex; justify-content: space-between; align-items: center;">
            <span>Printable Vendor Report</span>
            <button onclick="window.print()" style="padding: 5px 15px; cursor: pointer;">Print to PDF</button>
        </div>
        <div class="header">
            <h2>Innoventory Solutions</h2>
            <h3>Vendor List Export - <?php echo date('d-M-Y'); ?></h3>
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
                    <th>Work Types</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($vendors as $v): ?>
                    <tr>
                        <td><?php echo date('d-M-Y', strtotime($v['onboarding_date'])); ?></td>
                        <td><?php echo decrypt_data($v['company_name']); ?></td>
                        <td><?php echo $v['company_type']; ?></td>
                        <td><?php echo $v['username']; ?></td>
                        <td><?php echo $v['city']; ?></td>
                        <td><?php echo $v['country']; ?></td>
                        <td>
                            <?php 
                                $types = json_decode((string)($v['work_types'] ?? ''), true) ?: [];
                                echo implode(', ', $types);
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
}
?>
