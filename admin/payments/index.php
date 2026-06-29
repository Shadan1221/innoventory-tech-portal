<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

if (!ensure_finance_schema($pdo)) {
    require_once '../../includes/header.php';
    echo '<div class="alert alert-danger" style="background-color:#f8d7da;color:#721c24;padding:14px 16px;border-radius:6px;margin-bottom:20px;">'
        . 'Payments/Commissions database setup is incomplete on this server. Please run <strong>migrate_payments.php</strong> once and reload this page.'
        . '</div>';
    require_once '../../includes/footer.php';
    exit;
}

// Filters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Client Queries
$client_where = ["p.is_deleted = 0"];
$client_params = [];
if ($search !== '') {
    $client_where[] = "(o.order_ref LIKE ? OR c.company_name LIKE ?)";
    $client_params[] = "%$search%"; $client_params[] = "%$search%";
}
if ($date_from !== '') { $client_where[] = "p.updated_at >= ?"; $client_params[] = $date_from . " 00:00:00"; }
if ($date_to !== '') { $client_where[] = "p.updated_at <= ?"; $client_params[] = $date_to . " 23:59:59"; }
$client_where_sql = implode(" AND ", $client_where);

// Vendor Queries
$vendor_where = ["p.is_deleted = 0"];
$vendor_params = [];
if ($search !== '') {
    $vendor_where[] = "(o.order_ref LIKE ? OR v.company_name LIKE ?)";
    $vendor_params[] = "%$search%"; $vendor_params[] = "%$search%";
}
if ($date_from !== '') { $vendor_where[] = "p.updated_at >= ?"; $vendor_params[] = $date_from . " 00:00:00"; }
if ($date_to !== '') { $vendor_where[] = "p.updated_at <= ?"; $vendor_params[] = $date_to . " 23:59:59"; }
$vendor_where_sql = implode(" AND ", $vendor_where);

// Stats
$client_stats = $pdo->prepare("SELECT SUM(p.amount_expected) as total_expected, SUM(p.amount_received) as total_received, SUM(p.amount_expected - p.amount_received) as total_pending, COUNT(CASE WHEN (p.amount_expected - p.amount_received) > 0 AND p.expected_payment_date < CURDATE() THEN 1 END) as overdue_count FROM payments_client p JOIN orders o ON p.order_id = o.id JOIN clients c ON o.client_id = c.id WHERE $client_where_sql");
$client_stats->execute($client_params);
$client_row = $client_stats->fetch();

$vendor_stats = $pdo->prepare("SELECT SUM(p.amount_decided) as total_decided, SUM(p.amount_paid) as total_paid, SUM(p.amount_decided - p.amount_paid) as total_pending, COUNT(CASE WHEN (p.amount_decided - p.amount_paid) > 0 AND p.expected_payment_date < CURDATE() THEN 1 END) as overdue_count FROM payments_vendor p JOIN orders o ON p.order_id = o.id JOIN vendors v ON p.vendor_id = v.id WHERE $vendor_where_sql");
$vendor_stats->execute($vendor_params);
$vendor_row = $vendor_stats->fetch();

// Profit stats
$profit_where = ["o.is_deleted = 0", "o.is_draft = 0"];
$profit_params = [];
if ($search !== '') {
    $profit_where[] = "(o.order_ref LIKE ? OR c.company_name LIKE ? OR v.company_name LIKE ?)";
    $profit_params[] = "%$search%";
    $profit_params[] = "%$search%";
    $profit_params[] = "%$search%";
}
if ($date_from !== '') { $profit_where[] = "o.created_at >= ?"; $profit_params[] = $date_from . " 00:00:00"; }
if ($date_to !== '') { $profit_where[] = "o.created_at <= ?"; $profit_params[] = $date_to . " 23:59:59"; }
$profit_where_sql = implode(" AND ", $profit_where);

$profit_stats_stmt = $pdo->prepare("
    SELECT 
        SUM(COALESCE(o.total_invoice_value, 0)) as total_business,
        SUM(COALESCE(o.amount_paid_vendor, 0)) as total_vendor_paid,
        SUM(COALESCE(o.gst_govt_fees, 0)) as total_gst_govt_fees,
        SUM(COALESCE(o.total_invoice_value, 0) - COALESCE(o.amount_paid_vendor, 0) - COALESCE(o.gst_govt_fees, 0)) as net_profit
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    LEFT JOIN vendors v ON o.vendor_id = v.id
    WHERE $profit_where_sql
");
$profit_stats_stmt->execute($profit_params);
$profit_stats = $profit_stats_stmt->fetch();

// Sorting for Dashboard
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'updated_at';
$order = isset($_GET['order']) ? sanitize($_GET['order']) : 'DESC';
$allowed_sorts = ['updated_at', 'company_name', 'order_ref', 'amount_expected', 'amount_received', 'amount_decided', 'amount_paid', 'expected_payment_date'];
if (!in_array($sort, $allowed_sorts)) $sort = 'updated_at';
$order = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

// Map sorts to actual SQL columns
$client_sort_sql = "p.updated_at";
if ($sort === 'company_name') $client_sort_sql = "c.company_name";
elseif ($sort === 'order_ref') $client_sort_sql = "o.order_ref";
elseif ($sort === 'amount_expected') $client_sort_sql = "p.amount_expected";
elseif ($sort === 'amount_received') $client_sort_sql = "p.amount_received";

$vendor_sort_sql = "p.updated_at";
if ($sort === 'company_name') $vendor_sort_sql = "v.company_name";
elseif ($sort === 'order_ref') $vendor_sort_sql = "o.order_ref";
elseif ($sort === 'amount_decided') $vendor_sort_sql = "p.amount_decided";
elseif ($sort === 'amount_paid') $vendor_sort_sql = "p.amount_paid";

// Data
$recent_clients = $pdo->prepare("SELECT p.*, o.order_ref, c.company_name FROM payments_client p JOIN orders o ON p.order_id = o.id JOIN clients c ON o.client_id = c.id WHERE $client_where_sql ORDER BY $client_sort_sql $order LIMIT 10");
$recent_clients->execute($client_params);
$recent_clients = $recent_clients->fetchAll();

$recent_vendors = $pdo->prepare("SELECT p.*, o.order_ref, v.company_name FROM payments_vendor p JOIN orders o ON p.order_id = o.id JOIN vendors v ON p.vendor_id = v.id WHERE $vendor_where_sql ORDER BY $vendor_sort_sql $order LIMIT 10");
$recent_vendors->execute($vendor_params);
$recent_vendors = $recent_vendors->fetchAll();

if (!function_exists('build_query')) {
    function build_query(array $overrides = []) {
        $query = $_GET;
        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        return http_build_query($query);
    }
}

if (!function_exists('get_sort_icon')) {
    function get_sort_icon($column, $current_sort, $current_order) {
        if ($current_sort !== $column) return '<svg style="width:12px;height:12px;fill:rgba(255,255,255,0.4);margin-left:5px;" viewBox="0 0 24 24"><path d="M12 18l-6-6h12l-6 6zm0-12l6 6H6l6-6z"/></svg>';
        if ($current_order === 'ASC') return '<svg style="width:12px;height:12px;fill:white;margin-left:5px;" viewBox="0 0 24 24"><path d="M7 14l5-5 5 5H7z"/></svg>';
        return '<svg style="width:12px;height:12px;fill:white;margin-left:5px;" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5H7z"/></svg>';
    }
}

$active_tab = isset($_GET['tab']) ? sanitize($_GET['tab']) : 'client';
if (!in_array($active_tab, ['client', 'vendor'])) $active_tab = 'client';

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Payments Dashboard</h1>
    <a href="record.php" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px; text-decoration: none;">
        <svg style="width: 20px; height: 20px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
        Record New Payment
    </a>
</div>

<!-- Filters Section -->
<div class="widget-card" style="margin-bottom: 25px;">
    <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
        <input type="hidden" name="tab" id="current_tab_input" value="<?php echo $active_tab; ?>">
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Search</label>
            <input type="text" name="search" class="form-input" placeholder="Customer or Order Ref..." value="<?php echo sanitize($search); ?>">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Updated From</label>
            <input type="date" name="date_from" class="form-input" value="<?php echo $date_from; ?>">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Updated To</label>
            <input type="date" name="date_to" class="form-input" value="<?php echo $date_to; ?>">
        </div>
        <div style="display: flex; gap: 10px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php" class="btn btn-secondary" style="border-radius: 50px;">Reset</a>
        </div>
    </form>
</div>

<!-- Net Profit & Financial Summary -->
<div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px;">
    <div class="widget-card" style="text-align: center; background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: white; border: none; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
        <h3 style="color: rgba(255,255,255,0.8); font-size: 11px; text-transform: uppercase; margin-top: 5px; margin-bottom: 10px; font-weight: 600; letter-spacing: 0.5px;">Total Business Value</h3>
        <p style="font-size: 1.8em; margin: 0; font-weight: 800;">₹<?php echo number_format($profit_stats['total_business'] ?: 0, 2); ?></p>
        <small style="color: rgba(255,255,255,0.6); font-size: 11px;">(Base Invoice Value)</small>
    </div>
    <div class="widget-card" style="text-align: center; background: linear-gradient(135deg, #4b5563, #6b7280); color: white; border: none; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
        <h3 style="color: rgba(255,255,255,0.8); font-size: 11px; text-transform: uppercase; margin-top: 5px; margin-bottom: 10px; font-weight: 600; letter-spacing: 0.5px;">Total GST + Govt Fees</h3>
        <p style="font-size: 1.8em; margin: 0; font-weight: 800;">₹<?php echo number_format($profit_stats['total_gst_govt_fees'] ?: 0, 2); ?></p>
        <small style="color: rgba(255,255,255,0.6); font-size: 11px;">(Not included in profit)</small>
    </div>
    <div class="widget-card" style="text-align: center; background: linear-gradient(135deg, #dc2626, #f87171); color: white; border: none; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
        <h3 style="color: rgba(255,255,255,0.8); font-size: 11px; text-transform: uppercase; margin-top: 5px; margin-bottom: 10px; font-weight: 600; letter-spacing: 0.5px;">Paid to Vendor</h3>
        <p style="font-size: 1.8em; margin: 0; font-weight: 800;">₹<?php echo number_format($profit_stats['total_vendor_paid'] ?: 0, 2); ?></p>
        <small style="color: rgba(255,255,255,0.6); font-size: 11px;">(Actual Vendor Expense)</small>
    </div>
    <div class="widget-card" style="text-align: center; background: linear-gradient(135deg, #059669, #34d399); color: white; border: none; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
        <h3 style="color: rgba(255,255,255,0.9); font-size: 11px; text-transform: uppercase; margin-top: 5px; margin-bottom: 10px; font-weight: 700; letter-spacing: 0.5px;">Net Profit</h3>
        <p style="font-size: 1.8em; margin: 0; font-weight: 800;">₹<?php echo number_format($profit_stats['net_profit'] ?: 0, 2); ?></p>
        <small style="color: rgba(255,255,255,0.7); font-size: 11px;">(Business Value - Vendor Paid - GST - Govt Fees)</small>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container" style="margin-bottom: 20px;">
    <div style="display: flex; gap: 10px; border-bottom: 1px solid var(--border-color);">
        <button onclick="switchTab('client')" id="btn-client" class="tab-btn <?php echo $active_tab === 'client' ? 'active' : ''; ?>" style="padding: 10px 25px; border: none; background: none; color: var(--text-color); cursor: pointer; font-weight: 600; position: relative;">Client Payments</button>
        <button onclick="switchTab('vendor')" id="btn-vendor" class="tab-btn <?php echo $active_tab === 'vendor' ? 'active' : ''; ?>" style="padding: 10px 25px; border: none; background: none; color: var(--text-color); cursor: pointer; font-weight: 600; position: relative;">Vendor Payments</button>
    </div>
</div>

<!-- Client Payments Tab Content -->
<div id="tab-client" class="tab-content" style="<?php echo $active_tab === 'client' ? '' : 'display: none;'; ?>">
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px;">
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid var(--primary-blue);">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Expected</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($client_row['total_expected'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #10b981;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Received</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($client_row['total_received'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #f59e0b;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Pending</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($client_row['total_pending'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #ef4444;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Overdue Payments</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold; color: #ef4444;"><?php echo $client_row['overdue_count'] ?: 0; ?></p>
        </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h2 style="font-size: 1.2em;">Recent Client Records</h2>
        <a href="clients.php" style="color: var(--primary-blue); font-weight: 600; text-decoration: none; font-size: 14px;">View Full Table &rarr;</a>
    </div>

    <div class="widget-card" style="padding: 0; overflow: hidden;">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'client', 'sort' => 'company_name', 'order' => ($sort === 'company_name' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Customer <?php echo $sort === 'company_name' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'client', 'sort' => 'order_ref', 'order' => ($sort === 'order_ref' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Order Ref <?php echo $sort === 'order_ref' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'client', 'sort' => 'amount_expected', 'order' => ($sort === 'amount_expected' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Expected <?php echo $sort === 'amount_expected' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'client', 'sort' => 'amount_received', 'order' => ($sort === 'amount_received' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Received <?php echo $sort === 'amount_received' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="color: white;">Pending</th>
                        <th style="color: white;">Last Payment</th>
                        <th style="color: white;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_clients)): ?>
                        <tr><td colspan="7" style="text-align: center; padding: 20px;">No records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_clients as $rc): 
                            $pending = $rc['amount_expected'] - $rc['amount_received'];
                            $status = "Paid";
                            $status_bg = "#d1fae5"; $status_text = "#065f46";
                            if ($pending > 0) {
                                if ($rc['expected_payment_date'] && $rc['expected_payment_date'] < date('Y-m-d')) {
                                    $status = "Overdue";
                                    $status_bg = "#fee2e2"; $status_text = "#991b1b";
                                } else {
                                    $status = "Pending";
                                    $status_bg = "#dbeafe"; $status_text = "#1e40af";
                                }
                            }
                        ?>
                            <tr>
                                <td><?php echo sanitize(decrypt_data($rc['company_name'])); ?></td>
                                <td><a href="<?php echo asset('admin/orders/view.php?id='.$rc['order_id']); ?>" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><?php echo $rc['order_ref']; ?></a></td>
                                <td>₹<?php echo number_format($rc['amount_expected'], 2); ?></td>
                                <td>₹<?php echo number_format($rc['amount_received'], 2); ?></td>
                                <td>₹<?php echo number_format($pending, 2); ?></td>
                                <td><?php echo $rc['last_payment_date'] ? date('d M Y', strtotime($rc['last_payment_date'])) : '—'; ?></td>
                                <td><span style="background: <?php echo $status_bg; ?>; color: <?php echo $status_text; ?>; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600;"><?php echo $status; ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Vendor Payments Tab Content -->
<div id="tab-vendor" class="tab-content" style="<?php echo $active_tab === 'vendor' ? '' : 'display: none;'; ?>">
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px;">
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid var(--primary-blue);">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Decided</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($vendor_row['total_decided'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #10b981;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Paid</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($vendor_row['total_paid'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #f59e0b;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Total Pending</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold;">₹<?php echo number_format($vendor_row['total_pending'] ?: 0, 2); ?></p>
        </div>
        <div class="widget-card" style="text-align: center; border-bottom: 4px solid #ef4444;">
            <h3 style="color: gray; font-size: 13px; text-transform: uppercase; margin-bottom: 10px;">Overdue Payments</h3>
            <p style="font-size: 1.8em; margin: 0; font-weight: bold; color: #ef4444;"><?php echo $vendor_row['overdue_count'] ?: 0; ?></p>
        </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h2 style="font-size: 1.2em;">Recent Vendor Records</h2>
        <a href="vendors.php" style="color: var(--primary-blue); font-weight: 600; text-decoration: none; font-size: 14px;">View Full Table &rarr;</a>
    </div>

    <div class="widget-card" style="padding: 0; overflow: hidden;">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'vendor', 'sort' => 'company_name', 'order' => ($sort === 'company_name' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Vendor <?php echo $sort === 'company_name' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'vendor', 'sort' => 'order_ref', 'order' => ($sort === 'order_ref' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Order Ref <?php echo $sort === 'order_ref' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'vendor', 'sort' => 'amount_decided', 'order' => ($sort === 'amount_decided' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Decided <?php echo $sort === 'amount_decided' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['tab' => 'vendor', 'sort' => 'amount_paid', 'order' => ($sort === 'amount_paid' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                            Paid <?php echo $sort === 'amount_paid' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                        </th>
                        <th style="color: white;">Pending</th>
                        <th style="color: white;">Last Payment</th>
                        <th style="color: white;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_vendors)): ?>
                        <tr><td colspan="7" style="text-align: center; padding: 20px;">No records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_vendors as $rv): 
                            $pending = $rv['amount_decided'] - $rv['amount_paid'];
                            $status = "Paid";
                            $status_bg = "#d1fae5"; $status_text = "#065f46";
                            if ($pending > 0) {
                                if ($rv['expected_payment_date'] && $rv['expected_payment_date'] < date('Y-m-d')) {
                                    $status = "Overdue";
                                    $status_bg = "#fee2e2"; $status_text = "#991b1b";
                                } else {
                                    $status = "Pending";
                                    $status_bg = "#dbeafe"; $status_text = "#1e40af";
                                }
                            }
                        ?>
                            <tr>
                                <td><?php echo sanitize(decrypt_data($rv['company_name'])); ?></td>
                                <td><a href="<?php echo asset('admin/orders/view.php?id='.$rv['order_id']); ?>" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><?php echo $rv['order_ref']; ?></a></td>
                                <td>₹<?php echo number_format($rv['amount_decided'], 2); ?></td>
                                <td>₹<?php echo number_format($rv['amount_paid'], 2); ?></td>
                                <td>₹<?php echo number_format($pending, 2); ?></td>
                                <td><?php echo $rv['last_payment_date'] ? date('d M Y', strtotime($rv['last_payment_date'])) : '—'; ?></td>
                                <td><span style="background: <?php echo $status_bg; ?>; color: <?php echo $status_text; ?>; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600;"><?php echo $status; ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.tab-btn.active::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 3px;
    background-color: var(--primary-blue);
}
</style>

<script>
function switchTab(type) {
    document.querySelectorAll('.tab-content').forEach(tc => tc.style.display = 'none');
    document.querySelectorAll('.tab-btn').forEach(tb => tb.classList.remove('active'));
    
    document.getElementById('tab-' + type).style.display = 'block';
    document.getElementById('btn-' + type).classList.add('active');
    
    // Update the hidden tab input if it exists
    const tabInput = document.getElementById('current_tab_input');
    if (tabInput) tabInput.value = type;

    // Optional: update URL hash for history/back button
    window.location.hash = type;
}

// Persist tab via hash
document.addEventListener('DOMContentLoaded', () => {
    const hash = window.location.hash.replace('#', '');
    if (hash === 'vendor') {
        switchTab('vendor');
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
