<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

$params = [];
$where_clauses = ["is_deleted = 0"];

if ($search !== '') {
    $where_clauses[] = "(customer_name LIKE :search OR plan_name LIKE :search)";
    $params['search'] = "%$search%";
}

if ($filter !== 'all') {
    if ($filter === 'active') {
        $where_clauses[] = "status = 'Active' AND next_renewal_date > DATE_ADD(CURDATE(), INTERVAL reminder_days_before DAY)";
    } elseif ($filter === 'renewal_due') {
        $where_clauses[] = "status = 'Active' AND next_renewal_date <= DATE_ADD(CURDATE(), INTERVAL reminder_days_before DAY)";
    } elseif ($filter === 'expired') {
        $where_clauses[] = "status = 'Expired'";
    } elseif ($filter === 'paused') {
        $where_clauses[] = "status = 'Paused'";
    } elseif ($filter === 'cancelled') {
        $where_clauses[] = "status = 'Cancelled'";
    }
}

$where_sql = implode(" AND ", $where_clauses);

$sql = "SELECT * FROM ott_customers WHERE $where_sql ORDER BY next_renewal_date ASC";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$subscriptions = $stmt->fetchAll();

$filename = "OTT_Subscriptions_Report_" . date('Y-m-d') . ".xls";

header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo '<table border="1">';
echo '<tr>
        <th style="background-color: #1a3c6e; color: #ffffff;">Customer Name</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Plan Name</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Monthly Amount</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Payment Frequency</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Started At</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Next Renewal Date</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Scheme Valid Till</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Auto Renewal</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Reminder Days</th>
        <th style="background-color: #1a3c6e; color: #ffffff;">Status</th>
      </tr>';

foreach ($subscriptions as $sub) {
    echo '<tr>';
    echo '<td>' . $sub['customer_name'] . '</td>';
    echo '<td>' . $sub['plan_name'] . '</td>';
    echo '<td>' . $sub['amount_monthly'] . '</td>';
    echo '<td>' . $sub['payment_frequency'] . '</td>';
    echo '<td>' . date('d M Y', strtotime($sub['started_at'])) . '</td>';
    echo '<td>' . date('d M Y', strtotime($sub['next_renewal_date'])) . '</td>';
    echo '<td>' . date('d M Y', strtotime($sub['scheme_valid_till'])) . '</td>';
    echo '<td>' . $sub['auto_renewal'] . '</td>';
    echo '<td>' . $sub['reminder_days_before'] . '</td>';
    echo '<td>' . $sub['status'] . '</td>';
    echo '</tr>';
}
echo '</table>';
exit;
?>
