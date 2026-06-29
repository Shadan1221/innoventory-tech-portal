<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

ensure_system_schema($pdo);
if (!ensure_finance_schema($pdo)) {
    require_once '../../includes/header.php';
    echo '<div class="alert alert-danger" style="background-color:#f8d7da;color:#721c24;padding:14px 16px;border-radius:6px;margin-bottom:20px;">'
        . 'Orders page needs payments/commissions database setup. Please run <strong>migrate_payments.php</strong> once and reload.'
        . '</div>';
    require_once '../../includes/footer.php';
    exit;
}

// Pagination
$limit_options = [50, 100, 200, 500];
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
if (!in_array($limit, $limit_options, true)) {
    $limit = 100;
}
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

// Filter options (dropdowns)
$status_options = $pdo->query("SELECT DISTINCT status FROM orders WHERE is_deleted = 0 AND status <> '' ORDER BY status ASC")->fetchAll(PDO::FETCH_COLUMN);
$work_type_options = $pdo->query("SELECT DISTINCT work_type FROM orders WHERE is_deleted = 0 AND work_type <> '' ORDER BY work_type ASC")->fetchAll(PDO::FETCH_COLUMN);
$date_filed_options = $pdo->query("SELECT DISTINCT date_filed FROM orders WHERE is_deleted = 0 ORDER BY date_filed DESC")->fetchAll(PDO::FETCH_COLUMN);
$country_options = $pdo->query("SELECT DISTINCT country FROM orders WHERE is_deleted = 0 AND country <> '' ORDER BY country ASC")->fetchAll(PDO::FETCH_COLUMN);
$days_left_options = $pdo->query("SELECT DISTINCT days_left FROM orders WHERE is_deleted = 0 AND days_left IS NOT NULL ORDER BY days_left ASC")->fetchAll(PDO::FETCH_COLUMN);
$order_ref_options = $pdo->query("SELECT DISTINCT order_ref FROM orders WHERE is_deleted = 0 AND order_ref <> '' ORDER BY order_ref ASC")->fetchAll(PDO::FETCH_COLUMN);
$customer_options = $pdo->query("SELECT DISTINCT c.id, c.company_name FROM orders o JOIN clients c ON o.client_id = c.id WHERE o.is_deleted = 0 ORDER BY c.id ASC")->fetchAll();

// Multi-column sorting
$sort_fields = [
    'order_ref' => ['label' => 'Order Ref', 'sql' => 'o.order_ref'],
    'client_id' => ['label' => 'Customer', 'sql' => 'o.client_id'],
    'work_type' => ['label' => 'Work Type', 'sql' => 'o.work_type'],
    'date_filed' => ['label' => 'Date Filed', 'sql' => 'o.date_filed'],
    'status' => ['label' => 'Status', 'sql' => 'o.status'],
    'days_left' => ['label' => 'Days Left', 'sql' => 'o.days_left'],
    'country' => ['label' => 'Country', 'sql' => 'o.country'],
    'created_at' => ['label' => 'Created At', 'sql' => 'o.created_at'],
];

$sorts = [];
$seen_sort_fields = [];
for ($i = 1; $i <= 3; $i++) {
    $sort_key = $_GET["sort$i"] ?? '';
    $order_key = strtolower($_GET["order$i"] ?? 'asc');
    $order_sql = $order_key === 'desc' ? 'DESC' : 'ASC';

    if ($sort_key !== '' && isset($sort_fields[$sort_key]) && !in_array($sort_key, $seen_sort_fields, true)) {
        $sorts[] = ['field' => $sort_key, 'order' => $order_sql];
        $seen_sort_fields[] = $sort_key;
    }
}
if (empty($sorts)) {
    $sorts[] = ['field' => 'created_at', 'order' => 'DESC'];
}

$primary_sort_col = $sorts[0]['field'];
$primary_sort_order = $sorts[0]['order'];

$order_by_parts = [];
foreach ($sorts as $sort) {
    $order_by_parts[] = $sort_fields[$sort['field']]['sql'] . ' ' . $sort['order'];
}
$order_by_sql = implode(', ', $order_by_parts);

// Multi-column filtering (dropdowns)
$where = ["o.is_deleted = 0"];
$params = [];

$filter_map = [
    'status' => 'o.status',
    'work_type' => 'o.work_type',
    'date_filed' => 'o.date_filed',
    'country' => 'o.country',
    'days_left' => 'o.days_left',
    'order_ref' => 'o.order_ref',
    'client_id' => 'o.client_id',
];

foreach ($filter_map as $param_key => $column_sql) {
    if (isset($_GET[$param_key]) && $_GET[$param_key] !== '') {
        $where[] = "$column_sql = ?";
        $params[] = $_GET[$param_key];
    }
}

$where_sql = implode(" AND ", $where);

// Get Total Count
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $where_sql");
$count_stmt->execute($params);
$total_rows = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_rows / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $limit;

// Get Data
$query = "SELECT o.*, c.company_name,
                 cp.id as cp_id, cp.amount_expected as cp_exp, cp.amount_received as cp_recv, cp.expected_payment_date as cp_date,
                 vp.id as vp_id, vp.amount_decided as vp_dec, vp.amount_paid as vp_paid, vp.expected_payment_date as vp_date
          FROM orders o
          JOIN clients c ON o.client_id = c.id
          LEFT JOIN payments_client cp ON o.id = cp.order_id AND cp.is_deleted = 0
          LEFT JOIN payments_vendor vp ON o.id = vp.order_id AND vp.is_deleted = 0
          WHERE $where_sql
          ORDER BY $order_by_sql
          LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();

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

function build_sort_query($column, $current_col, $current_order) {
    $next_order = ($current_col === $column && strtoupper($current_order) === 'ASC') ? 'desc' : 'asc';
    return build_query([
        'sort1' => $column,
        'order1' => $next_order,
        'page' => 1,
    ]);
}

require_once '../../includes/header.php';

// Filter labels for tags
$filter_active_labels = [
    'order_ref' => 'Ref',
    'client_id' => 'Customer',
    'work_type' => 'Type',
    'date_filed' => 'Filed',
    'status' => 'Status',
    'country' => 'Country',
    'days_left' => 'Days',
];

$active_filters = [];
foreach ($filter_active_labels as $key => $label) {
    if (!empty($_GET[$key])) {
        $val = $_GET[$key];
        if ($key === 'client_id') {
            foreach ($customer_options as $cust) {
                if ((string)$cust['id'] === (string)$val) {
                    $val = decrypt_data($cust['company_name']);
                    break;
                }
            }
        }
        $active_filters[$key] = ['label' => $label, 'value' => $val];
    }
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Orders</h1>
    <div style="display: flex; gap: 10px;">
        <a href="cron_check_pct.php?manual=1" class="btn btn-secondary" style="text-decoration: none; display: flex; align-items: center; gap: 8px; border: 1px solid var(--border-color); color: var(--text-color);">
            <svg style="width: 20px; height: 20px; fill: currentColor;" viewBox="0 0 24 24"><path d="M12 22c5.52 0 10-4.48 10-10S17.52 2 12 2 2 6.48 2 12s4.48 10 10 10zm1-15h-2v6h2V7zm0 8h-2v2h2v-2z"/></svg>
            Trigger PCT Reminders
        </a>
        <a href="create.php" class="btn btn-primary" style="text-decoration: none; display: flex; align-items: center; gap: 8px;">
            <svg style="width: 20px; height: 20px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
            New Order
        </a>
    </div>
</div>

<div style="margin-bottom: 15px;">
    <button id="toggleFilterBox" class="btn btn-secondary" style="display: flex; align-items: center; gap: 8px; border-radius: 8px; padding: 10px 20px;">
        <svg style="width: 18px; height: 18px;" viewBox="0 0 24 24"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
        <span><?php echo !empty($active_filters) ? 'Filters Applied (' . count($active_filters) . ')' : 'Click to Apply Filters'; ?></span>
        <svg id="filterCaret" style="width: 18px; height: 18px; transition: transform 0.3s; transform: <?php echo !empty($active_filters) ? 'rotate(180deg)' : 'rotate(0deg)'; ?>;" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
    </button>
</div>

<div id="filterBox" class="widget-card" style="margin-bottom: 20px; display: <?php echo !empty($active_filters) ? 'block' : 'none'; ?>;">
    <form method="GET" action="list.php" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; align-items: end;">
        <?php if (!is_field_hidden('orders', 'order_ref')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Order Ref</label>
            <select name="order_ref" class="form-input">
                <option value="">All Refs</option>
                <?php foreach ($order_ref_options as $ref): ?>
                    <option value="<?php echo sanitize($ref); ?>" <?php echo (($_GET['order_ref'] ?? '') === $ref) ? 'selected' : ''; ?>><?php echo sanitize($ref); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'client_id')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Customer</label>
            <select name="client_id" class="form-input">
                <option value="">All Customers</option>
                <?php foreach ($customer_options as $cust): ?>
                    <option value="<?php echo $cust['id']; ?>" <?php echo (($_GET['client_id'] ?? '') == $cust['id']) ? 'selected' : ''; ?>><?php echo sanitize(decrypt_data($cust['company_name'])); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'work_type')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Work Type</label>
            <select name="work_type" class="form-input">
                <option value="">All Types</option>
                <?php foreach ($work_type_options as $w): ?>
                    <option value="<?php echo $w; ?>" <?php echo (($_GET['work_type'] ?? '') === $w) ? 'selected' : ''; ?>><?php echo $w; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Date Filed</label>
            <select name="date_filed" class="form-input">
                <option value="">All Dates</option>
                <?php foreach ($date_filed_options as $dateFiled): ?>
                    <option value="<?php echo $dateFiled; ?>" <?php echo (($_GET['date_filed'] ?? '') === $dateFiled) ? 'selected' : ''; ?>><?php echo $dateFiled; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'status')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Status</label>
            <select name="status" class="form-input">
                <option value="">All Statuses</option>
                <?php foreach ($status_options as $status): ?>
                    <option value="<?php echo sanitize($status); ?>" <?php echo (($_GET['status'] ?? '') === $status) ? 'selected' : ''; ?>><?php echo sanitize($status); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'country')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Country</label>
            <select name="country" class="form-input">
                <option value="">All Countries</option>
                <?php foreach ($country_options as $country): ?>
                    <option value="<?php echo sanitize($country); ?>" <?php echo (($_GET['country'] ?? '') === $country) ? 'selected' : ''; ?>><?php echo sanitize($country); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Days Left</label>
            <select name="days_left" class="form-input">
                <option value="">All</option>
                <?php foreach ($days_left_options as $daysLeft): ?>
                    <option value="<?php echo $daysLeft; ?>" <?php echo (($_GET['days_left'] ?? '') == $daysLeft) ? 'selected' : ''; ?>><?php echo $daysLeft; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>

        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Sort By</label>
            <select name="sort1" class="form-input">
                <option value="">Default</option>
                <?php foreach ($sort_fields as $key => $meta): ?>
                    <option value="<?php echo $key; ?>" <?php echo (($_GET['sort1'] ?? '') === $key) ? 'selected' : ''; ?>><?php echo $meta['label']; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Order</label>
            <select name="order1" class="form-input">
                <option value="asc" <?php echo (($_GET['order1'] ?? 'asc') === 'asc') ? 'selected' : ''; ?>>ASC</option>
                <option value="desc" <?php echo (($_GET['order1'] ?? '') === 'desc') ? 'selected' : ''; ?>>DESC</option>
            </select>
        </div>

        <div style="display: flex; gap: 10px; grid-column: 1 / -1; margin-top: 10px;">
            <button type="submit" class="btn btn-primary">Apply Filters</button>
            <a href="list.php" class="btn btn-secondary" style="border-radius: 50px;">Clear All</a>
        </div>
    </form>
</div>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 15px;">
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <form method="GET" style="display: inline-flex; align-items: center; gap: 8px; margin: 0;">
            <?php foreach ($_GET as $key => $value): ?>
                <?php if (in_array($key, ['limit', 'page'], true)) continue; ?>
                <input type="hidden" name="<?php echo sanitize($key); ?>" value="<?php echo sanitize((string) $value); ?>">
            <?php endforeach; ?>
            <label style="font-size: 14px; font-weight: 600;">Show:</label>
            <select name="limit" onchange="this.form.submit()" style="padding: 6px 10px; border-radius: 6px; border: 1px solid var(--border-color); background: var(--card-bg); color: var(--text-color); font-size: 14px;">
                <?php foreach ($limit_options as $opt): ?>
                    <option value="<?php echo $opt; ?>" <?php echo $limit == $opt ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="height: 24px; width: 1px; background: var(--border-color); margin: 0 5px;"></div>
        <button id="toggleColumns" class="btn btn-secondary btn-toolbar" style="padding: 7px 15px; font-size: 13px;">Toggle Columns</button>
        <button id="exportBtn" class="btn btn-secondary btn-toolbar" style="padding: 7px 15px; font-size: 13px; display: flex; align-items: center; gap: 6px;">
            <svg style="width: 14px; height: 14px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg> Export
        </button>

        <?php if (!empty($active_filters)): ?>
            <div style="height: 24px; width: 1px; background: var(--border-color); margin: 0 5px;"></div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <?php foreach ($active_filters as $key => $filter): ?>
                    <div style="display: flex; align-items: center; background: #e0f2fe; color: #0369a1; padding: 4px 10px; border-radius: 50px; font-size: 12px; font-weight: 600; border: 1px solid #bae6fd;">
                        <span><?php echo $filter['label']; ?>: <?php echo htmlspecialchars($filter['value']); ?></span>
                        <a href="?<?php echo build_query([$key => null, 'page' => 1]); ?>" style="margin-left: 6px; color: #ef4444; text-decoration: none; display: flex; align-items: center;" title="Remove filter">
                            <svg style="width: 14px; height: 14px; fill: currentColor;" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div style="font-size: 14px; color: #64748b; font-weight: 500;">
        Showing <?php echo number_format(count($orders)); ?> of <?php echo number_format($total_rows); ?> orders
    </div>
</div>

<div id="columnPanel" class="widget-card hidden" style="margin-bottom: 15px; padding: 10px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px;">
        <?php if (!is_field_hidden('orders', 'order_ref')): ?><label><input type="checkbox" class="col-toggle" data-col="0" checked> Order Ref</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'client_id')): ?><label><input type="checkbox" class="col-toggle" data-col="1" checked> Customer</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'work_type')): ?><label><input type="checkbox" class="col-toggle" data-col="2" checked> Work Type</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?><label><input type="checkbox" class="col-toggle" data-col="3" checked> Date Filed</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'status')): ?><label><input type="checkbox" class="col-toggle" data-col="4" checked> Status</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?><label><input type="checkbox" class="col-toggle" data-col="5" checked> Days Left</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?><label><input type="checkbox" class="col-toggle" data-col="7" checked> Client Payment</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?><label><input type="checkbox" class="col-toggle" data-col="8" checked> Vendor Payment</label><?php endif; ?>
        <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?><label><input type="checkbox" class="col-toggle" data-col="6" checked> Commissions</label><?php endif; ?>
    </div>
</div>

<div class="widget-card" style="padding: 0; overflow: hidden;">
    <div class="table-container">
        <table id="orderTable">
            <thead>
                <tr>
                    <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                    <th class="col-0" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('order_ref', $primary_sort_col, $primary_sort_order); ?>'">
                        Order Ref <?php echo $primary_sort_col === 'order_ref' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'client_id')): ?>
                    <th class="col-1" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('client_id', $primary_sort_col, $primary_sort_order); ?>'">
                        Customer <?php echo $primary_sort_col === 'client_id' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'work_type')): ?>
                    <th class="col-2" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('work_type', $primary_sort_col, $primary_sort_order); ?>'">
                        Work Type <?php echo $primary_sort_col === 'work_type' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
                    <th class="col-3" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('date_filed', $primary_sort_col, $primary_sort_order); ?>'">
                        Date Filed <?php echo $primary_sort_col === 'date_filed' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'status')): ?>
                    <th class="col-4" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('status', $primary_sort_col, $primary_sort_order); ?>'">
                        Status <?php echo $primary_sort_col === 'status' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                    <th class="col-5" style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('days_left', $primary_sort_col, $primary_sort_order); ?>'">
                        Days Left <?php echo $primary_sort_col === 'days_left' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
                    <th class="col-7">Client Payment</th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
                    <th class="col-8">Vendor Payment</th>
                    <?php endif; ?>
                    <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?>
                    <th class="col-6">Commissions</th>
                    <?php endif; ?>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="10" style="text-align: center; padding: 20px;">No orders found.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <?php if (!is_field_hidden('orders', 'order_ref')): ?>
                        <td class="col-0"><strong><?php echo $o['order_ref']; ?></strong>
                            <?php if (!empty($o['friendly_name']) || !empty($o['title'])): ?>
                            <br><small style="color:gray;"><?php echo htmlspecialchars($o['friendly_name'] ?: ''); ?><?php echo (!empty($o['friendly_name']) && !empty($o['title'])) ? ' · ' : ''; ?><?php echo htmlspecialchars($o['title'] ?: ''); ?></small>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'client_id')): ?>
                        <td class="col-1"><?php echo sanitize(decrypt_data($o['company_name'])); ?></td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'work_type')): ?>
                        <td class="col-2"><?php echo $o['work_type']; ?></td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'order_onboarding_date')): ?>
                        <td class="col-3"><?php echo date('d-M-Y', strtotime($o['date_filed'])); ?></td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'status')): ?>
                        <td class="col-4">
                            <?php 
                                $status_color = '#475569';
                                if ($o['status'] === 'Completed') $status_color = '#10b981';
                                if ($o['status'] === 'Blocked') $status_color = '#ef4444';
                                if (strpos($o['status'], 'Pending') !== false) $status_color = '#f59e0b';
                            ?>
                            <span style="background: <?php echo $status_color; ?>22; color: <?php echo $status_color; ?>; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                <?php echo $o['status']; ?>
                            </span>
                        </td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'expected_completion_date')): ?>
                        <td class="col-5">
                            <?php 
                                $days = $o['days_left'];
                                $color = 'var(--text-color)';
                                if ($days !== null) {
                                    if ($days < 0) $color = '#ef4444';
                                    elseif ($days <= 7) $color = '#f59e0b';
                                    echo "<span style='color: $color; font-weight: bold;'>$days days</span>";
                                } else { echo "-"; }
                            ?>
                        </td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'total_invoice_value')): ?>
                        <td class="col-7">
                            <?php if ($o['cp_id']): 
                                $pend = $o['cp_exp'] - $o['cp_recv'];
                                $lbl = 'Paid'; $bg='#d1fae5'; $tc='#065f46'; $url = '../payments/edit-client.php?id='.$o['cp_id'];
                                if ($pend > 0) {
                                    if ($o['cp_date'] && $o['cp_date'] < date('Y-m-d')) { $lbl='Overdue'; $bg='#fee2e2'; $tc='#991b1b'; }
                                    else { $lbl='Pending'; $bg='#dbeafe'; $tc='#1e40af'; }
                                }
                            ?>
                                <a href="<?php echo $url; ?>" style="background: <?php echo $bg; ?>; color: <?php echo $tc; ?>; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; text-decoration: none;"><?php echo $lbl; ?></a>
                            <?php else: ?>
                                <a href="../payments/record.php?type=client&order_id=<?php echo $o['id']; ?>" style="background: #f3f4f6; color: #374151; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; text-decoration: none;">Not Set</a>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'amount_to_pay_vendor')): ?>
                        <td class="col-8">
                            <?php if ($o['vp_id']): 
                                $pend = $o['vp_dec'] - $o['vp_paid'];
                                $lbl = 'Paid'; $bg='#d1fae5'; $tc='#065f46'; $url = '../payments/edit-vendor.php?id='.$o['vp_id'];
                                if ($pend > 0) {
                                    if ($o['vp_date'] && $o['vp_date'] < date('Y-m-d')) { $lbl='Overdue'; $bg='#fee2e2'; $tc='#991b1b'; }
                                    else { $lbl='Pending'; $bg='#dbeafe'; $tc='#1e40af'; }
                                }
                            ?>
                                <a href="<?php echo $url; ?>" style="background: <?php echo $bg; ?>; color: <?php echo $tc; ?>; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; text-decoration: none;"><?php echo $lbl; ?></a>
                            <?php else: ?>
                                <a href="../payments/record.php?type=vendor&order_id=<?php echo $o['id']; ?>" style="background: #f3f4f6; color: #374151; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; text-decoration: none;">Not Set</a>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <?php if (!is_field_hidden('orders', 'is_commission_eligible')): ?>
                        <td class="col-6">
                            <?php if ($o['is_commission_eligible']): ?>
                                <a href="<?php echo asset('admin/commissions/view.php?order_id=' . $o['id']); ?>" style="color: var(--primary-blue); text-decoration: none; font-weight: 600; font-size: 12px; display: inline-flex; align-items: center; gap: 4px;">
                                    <svg style="width: 14px; height: 14px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg> View
                                </a>
                            <?php else: ?> <span style="color: gray;">—</span> <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <td>
                            <div style="display: flex; gap: 10px;">
                                <a href="view.php?id=<?php echo $o['id']; ?>" title="View">
                                    <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                </a>
                                <?php if (!is_field_readonly('orders', 'order_ref')): ?>
                                <a href="edit.php?id=<?php echo $o['id']; ?>" title="Edit">
                                    <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                </a>
                                <?php endif; ?>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                    <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $o['id']; ?>)" title="Delete">
                                        <svg style="width: 18px; height: 18px; fill: #ef4444;" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; background: var(--card-bg); border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); margin: 20px 0; border-radius: 4px; font-size: 14px; color: var(--text-color);">
    <div><strong>Total entries:</strong> <?php echo number_format($total_rows); ?> | <strong>Page <?php echo $page; ?> of <?php echo $total_pages; ?></strong></div>
</div>

<?php if ($total_pages > 1): ?>
    <div style="display: flex; justify-content: center; gap: 10px; margin-top: 20px;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?<?php echo build_query(['page' => $i]); ?>" class="btn" style="background: <?php echo $page == $i ? 'var(--primary-blue)' : 'var(--card-bg)'; ?>; color: <?php echo $page == $i ? 'white' : 'var(--text-color)'; ?>; padding: 5px 12px; border: 1px solid var(--border-color); text-decoration: none; border-radius: 4px;"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<div id="exportModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 400px;">
        <h3>Export Options</h3>
        <form action="export.php" method="POST">
            <input type="hidden" name="current_params" value="<?php echo sanitize(http_build_query($_GET)); ?>">
            <div class="form-group"><label class="form-label">Columns</label><select name="export_cols" class="form-input"><option value="all">Export all columns</option><option value="visible">Export visible columns only</option></select></div>
            <div class="form-group"><label class="form-label">Data Range</label><select name="export_range" class="form-input"><option value="filtered">Include current filters</option><option value="all">Export all data</option></select></div>
            <div class="form-group"><label class="form-label">Format</label><select name="export_format" class="form-input"><option value="excel">Excel (.xlsx)</option><option value="pdf">PDF</option></select></div>
            <div style="display: flex; justify-content: flex-end; gap: 10px;"><button type="button" onclick="document.getElementById('exportModal').style.display='none'" class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Download</button></div>
        </form>
    </div>
</div>

<script>
function confirmDelete(id) { if (confirm("Are you sure?")) { location.href = 'delete.php?id=' + id; } }
document.getElementById('toggleFilterBox').addEventListener('click', () => {
    const box = document.getElementById('filterBox');
    const caret = document.getElementById('filterCaret');
    const isHidden = box.style.display === 'none';
    box.style.display = isHidden ? 'block' : 'none';
    caret.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
});
document.getElementById('toggleColumns').addEventListener('click', () => { document.getElementById('columnPanel').classList.toggle('hidden'); });
document.getElementById('exportBtn').addEventListener('click', () => { document.getElementById('exportModal').style.display = 'flex'; });
document.querySelectorAll('.col-toggle').forEach(checkbox => {
    checkbox.addEventListener('change', function() {
        const col = this.getAttribute('data-col');
        const display = this.checked ? '' : 'none';
        document.querySelectorAll('.col-' + col).forEach(td => td.style.display = display);
        const th = document.querySelector('#orderTable thead tr th.col-' + col);
        if (th) th.style.display = display;
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
