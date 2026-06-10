<?php
require_once '../includes/auth.php';
require_client();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$client_user_id = $_SESSION['user_id'];
$client_stmt = $pdo->prepare("SELECT * FROM clients WHERE user_id = ?");
$client_stmt->execute([$client_user_id]);
$client_row = $client_stmt->fetch();
$client_id = $client_row['id'] ?? 0;

// IP Statistics for Charts
$ip_stats = $pdo->prepare("SELECT status, COUNT(*) as count FROM orders WHERE client_id = ? AND is_deleted = 0 GROUP BY status");
$ip_stats->execute([$client_id]);
$stats_data = $ip_stats->fetchAll();

$labels = [];
$counts = [];
foreach ($stats_data as $row) {
    $labels[] = $row['status'];
    $counts[] = $row['count'];
}

// Top 10 Pending Work
$pending_work = $pdo->prepare("SELECT order_ref, days_left, status FROM orders WHERE client_id = ? AND status != 'Registered' AND status != 'Closed' AND is_deleted = 0 ORDER BY days_left ASC LIMIT 10");
$pending_work->execute([$client_id]);
$work_items = $pending_work->fetchAll();

// Top 10 Pending Payments
$pending_payments = $pdo->prepare("SELECT p.invoice_no, o.order_ref, p.expected_date, (p.amount_expected - p.amount_received) as pending_amount 
    FROM payments p JOIN orders o ON p.order_id = o.id 
    WHERE p.client_id = ? AND (p.amount_expected - p.amount_received) > 0 AND p.is_deleted = 0 
    ORDER BY p.expected_date ASC LIMIT 10");
$pending_payments->execute([$client_id]);
$payment_items = $pending_payments->fetchAll();

// Prepare work status breakdown for chart
$work_status_breakdown = $pdo->prepare("SELECT status, COUNT(*) as count FROM orders WHERE client_id = ? AND is_deleted = 0 GROUP BY status");
$work_status_breakdown->execute([$client_id]);
$work_statuses = $work_status_breakdown->fetchAll();

// Prepare payment status breakdown for chart
$payment_summary = [];
$total_pending = 0;
$total_expected = 0;
foreach ($payment_items as $item) {
    $total_pending += $item['pending_amount'];
    $total_expected += $item['pending_amount'];
}

require_once '../includes/header.php';
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>

<div style="display:flex; align-items:center; gap:16px; margin-bottom: 20px;">
    <?php if (!empty($client_row['logo_path'])): ?>
        <img src="<?php echo asset($client_row['logo_path']); ?>" alt="Logo" style="width:64px; height:64px; object-fit:cover; border-radius:10px; border:1px solid var(--border-color);">
    <?php endif; ?>
    <h1 style="margin:0;">Welcome, <?php echo $_SESSION['username']; ?>
        <?php if (!empty($client_row['friendly_name'])): ?>
            <small style="color:var(--text-muted); font-size:60%;"> (<?php echo htmlspecialchars($client_row['friendly_name']); ?>)</small>
        <?php endif; ?>
    </h1>
</div>

<div class="dashboard-grid">
    <!-- Chart Widget -->
    <div class="widget-card">
        <h3>IP Status Overview</h3>
        <canvas id="ipStatusChart" style="max-height: 300px;"></canvas>
    </div>

    <!-- Pending Work Status Chart Widget -->
    <div class="widget-card">
        <h3>Work Items by Status</h3>
        <div style="height: 300px; display: flex; justify-content: center;">
            <canvas id="workStatusChart"></canvas>
        </div>
        <p style="text-align: center; margin-top: 10px; font-size: 12px; color: gray;">Click to view pending work details</p>
    </div>

    <!-- Pending Payments Summary Widget -->
    <div class="widget-card">
        <h3>Pending Payments Overview</h3>
        <div style="height: 300px; display: flex; justify-content: center;">
            <canvas id="paymentChart"></canvas>
        </div>
        <p style="text-align: center; margin-top: 10px; font-size: 12px; color: gray;">Click to view payment details</p>
    </div>
</div>

<!-- Modal for Pending Work Details -->
<div id="workDetailsModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 600px; max-height: 70vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3>Top 10 Pending Work Items</h3>
            <button onclick="document.getElementById('workDetailsModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-color);">&times;</button>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Order Ref</th>
                        <th>Days Left</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($work_items as $item): ?>
                        <tr>
                            <td><a href="<?php echo asset('client/reports.php?ref=' . $item['order_ref']); ?>" style="color: var(--primary-blue); text-decoration: none;"><?php echo $item['order_ref']; ?></a></td>
                            <td style="color: <?php echo $item['days_left'] < 7 ? 'red' : 'inherit'; ?>; font-weight: bold;"><?php echo $item['days_left']; ?></td>
                            <td><?php echo $item['status']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal for Payment Details -->
<div id="paymentDetailsModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 600px; max-height: 70vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3>Top 10 Pending Payments</h3>
            <button onclick="document.getElementById('paymentDetailsModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer; color: var(--text-color);">&times;</button>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Order Ref</th>
                        <th>Due Date</th>
                        <th>Pending Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payment_items as $item): ?>
                        <tr>
                            <td><?php echo $item['invoice_no']; ?></td>
                            <td><a href="<?php echo asset('client/reports.php?ref=' . $item['order_ref']); ?>" style="color: var(--primary-blue); text-decoration: none;"><?php echo $item['order_ref']; ?></a></td>
                            <td><?php echo date('d-M-Y', strtotime($item['expected_date'])); ?></td>
                            <td style="color: #ef4444; font-weight: bold;">₹<?php echo number_format($item['pending_amount'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // IP Status Chart
    const ctx = document.getElementById('ipStatusChart').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($labels); ?>,
            datasets: [{
                data: <?php echo json_encode($counts); ?>,
                backgroundColor: ['#1a3c6e', '#2a528e', '#4a72ae', '#cccccc', '#333333'],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });

    // Work Status Chart
    const workCtx = document.getElementById('workStatusChart').getContext('2d');
    const workStatusData = {
        labels: <?php echo json_encode(array_column($work_statuses, 'status')); ?>,
        datasets: [{
            label: 'Work Items',
            data: <?php echo json_encode(array_column($work_statuses, 'count')); ?>,
            backgroundColor: ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'],
            borderRadius: 8,
            borderWidth: 0
        }]
    };
    const workChart = new Chart(workCtx, {
        type: 'bar',
        data: workStatusData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, grid: { display: false } },
                x: { grid: { display: false } }
            },
            plugins: {
                legend: { display: false }
            },
            onClick: (evt, elements) => {
                document.getElementById('workDetailsModal').style.display = 'flex';
            }
        }
    });

    // Payment Summary Chart
    const paymentCtx = document.getElementById('paymentChart').getContext('2d');
    const paymentData = {
        labels: ['Total Pending Amount'],
        datasets: [{
            label: 'Pending Payments (₹)',
            data: [<?php echo $total_pending; ?>],
            backgroundColor: '#ef4444',
            borderRadius: 8,
            borderWidth: 0
        }]
    };
    const paymentChart = new Chart(paymentCtx, {
        type: 'bar',
        data: paymentData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            scales: {
                x: { beginAtZero: true, grid: { display: false }, ticks: { callback: function(value) { return '₹' + value.toLocaleString(); } } },
                y: { grid: { display: false } }
            },
            plugins: {
                legend: { display: false }
            },
            onClick: (evt, elements) => {
                document.getElementById('paymentDetailsModal').style.display = 'flex';
            }
        }
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>
