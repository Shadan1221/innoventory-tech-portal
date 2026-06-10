<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

if (!ensure_finance_schema($pdo)) {
    require_once '../../includes/header.php';
    echo '<div class="alert alert-danger" style="background-color:#f8d7da;color:#721c24;padding:14px 16px;border-radius:6px;margin-bottom:20px;">'
        . 'Commissions database setup is incomplete on this server. Please run <strong>migrate_payments.php</strong> once and reload this page.'
        . '</div>';
    require_once '../../includes/footer.php';
    exit;
}

// Pagination
$limit_options = [25, 50, 100];
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
if (!in_array($limit, $limit_options, true)) $limit = 25;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Filters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$work_type = isset($_GET['work_type']) ? sanitize($_GET['work_type']) : '';

$where = ["o.is_deleted = 0", "com.is_deleted = 0"];
$params = [];

if ($search !== '') {
    $where[] = "(o.order_ref LIKE ? OR c.company_name LIKE ? OR v.company_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($date_from !== '') {
    $where[] = "com.created_at >= ?";
    $params[] = $date_from . " 00:00:00";
}
if ($date_to !== '') {
    $where[] = "com.created_at <= ?";
    $params[] = $date_to . " 23:59:59";
}

if ($work_type !== '') {
    $where[] = "o.work_type = ?";
    $params[] = $work_type;
}

$where_sql = implode(" AND ", $where);

// Status filter needs to be applied carefully because it involves aggregates
$status_having = "";
if ($status_filter === 'paid') {
    $status_having = "HAVING all_fully_paid = 1";
} elseif ($status_filter === 'partial') {
    $status_having = "HAVING total_received > 0 AND all_fully_paid = 0";
} elseif ($status_filter === 'pending') {
    $status_having = "HAVING total_received = 0";
}

// Sorting
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'o.created_at';
$order = isset($_GET['order']) ? sanitize($_GET['order']) : 'DESC';
$allowed_sorts = ['order_ref', 'company_name', 'vendor_name', 'work_type', 'total_commission', 'total_received', 'total_pending', 'last_payment_date', 'next_expected_payment_date'];
if (!in_array($sort, $allowed_sorts)) $sort = 'o.created_at';
$order = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

// Base query for counting orders with commissions
$count_query = "SELECT COUNT(DISTINCT o.id) FROM orders o 
                JOIN clients c ON o.client_id = c.id
                LEFT JOIN vendors v ON o.vendor_id = v.id
                JOIN commissions com ON o.id = com.order_id 
                WHERE $where_sql";
// If status filter is applied, we might need a subquery for count or just count the results
if ($status_having !== "") {
    $count_query = "SELECT COUNT(*) FROM (
        SELECT MIN(com.is_fully_paid) as all_fully_paid, SUM(com.total_received) as total_received
        FROM orders o
        JOIN clients c ON o.client_id = c.id
        LEFT JOIN vendors v ON o.vendor_id = v.id
        JOIN commissions com ON o.id = com.order_id
        WHERE $where_sql
        GROUP BY o.id
        $status_having
    ) as sub";
}

$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($params);
$total_rows = (int)$count_stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total_rows / $limit));

// Data query
$query = "SELECT 
            o.id as order_id,
            o.order_ref,
            o.work_type,
            c.company_name,
            v.company_name as vendor_name,
            SUM(com.payment_amount) as total_commission,
            SUM(com.total_received) as total_received,
            SUM(com.payment_amount - com.total_received) as total_pending,
            (SELECT MAX(cp.payment_date) 
             FROM commission_payments cp 
             JOIN commissions com2 ON cp.commission_id = com2.id 
             WHERE com2.order_id = o.id AND cp.is_deleted = 0 AND com2.is_deleted = 0) as last_payment_date,
            (SELECT MIN(com3.expected_payment_date) 
             FROM commissions com3 
             WHERE com3.order_id = o.id AND com3.is_fully_paid = 0 AND com3.is_deleted = 0 
             AND (com3.expected_payment_date >= CURDATE() OR com3.expected_payment_date IS NULL)) as next_expected_payment_date,
            MIN(com.is_fully_paid) as all_fully_paid,
            MAX(o.created_at) as created_at
          FROM orders o
          JOIN clients c ON o.client_id = c.id
          LEFT JOIN vendors v ON o.vendor_id = v.id
          JOIN commissions com ON o.id = com.order_id
          WHERE $where_sql
          GROUP BY o.id, o.order_ref, o.work_type, c.company_name, v.company_name, o.created_at
          $status_having";

$actual_sort = ($sort === 'o.created_at') ? 'created_at' : $sort;
$query .= " ORDER BY $actual_sort $order LIMIT $limit OFFSET $offset";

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

// Get distinct work types for filter
$work_types = $pdo->query("SELECT DISTINCT work_type FROM orders WHERE is_deleted = 0")->fetchAll(PDO::FETCH_COLUMN);

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Commission Management</h1>
    <div style="display: flex; gap: 10px;">
        <button onclick="document.getElementById('export-modal').style.display='flex'" class="btn btn-secondary">
            <svg style="width: 18px; height: 18px; fill: currentColor;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
            Export
        </button>
        <a href="add.php" class="btn btn-primary" style="text-decoration: none; display: flex; align-items: center; gap: 8px;">
            <svg style="width: 18px; height: 18px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
            Add Commission
        </a>
    </div>
</div>

<div class="widget-card" style="margin-bottom: 20px;">
    <form method="GET" action="index.php" id="filter-form">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-input" placeholder="Order Ref, Customer, Vendor..." value="<?php echo sanitize($search); ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                    <option value="paid" <?php echo $status_filter === 'paid' ? 'selected' : ''; ?>>Fully Paid</option>
                    <option value="partial" <?php echo $status_filter === 'partial' ? 'selected' : ''; ?>>Partially Paid</option>
                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Work Type</label>
                <select name="work_type" class="form-input">
                    <option value="">All Types</option>
                    <?php foreach ($work_types as $wt): ?>
                        <option value="<?php echo $wt; ?>" <?php echo $work_type === $wt ? 'selected' : ''; ?>><?php echo $wt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">From Date</label>
                <input type="date" name="date_from" class="form-input" value="<?php echo $date_from; ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">To Date</label>
                <input type="date" name="date_to" class="form-input" value="<?php echo $date_to; ?>">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="index.php" class="btn btn-secondary" style="text-decoration: none; padding: 10px 20px; border: 1px solid var(--border-color); border-radius: 50px; background: var(--card-bg); color: var(--text-color);">Reset</a>
            </div>
        </div>
    </form>
</div>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
    <div style="display: flex; gap: 15px; align-items: center;">
        <label style="font-size: 14px; color: gray;">Show:
            <select onchange="window.location.href=updateQueryParam('limit', this.value)" style="padding: 5px; border-radius: 4px; border: 1px solid var(--border-color); background: var(--card-bg); color: var(--text-color);">
                <?php foreach ($limit_options as $opt): ?>
                    <option value="<?php echo $opt; ?>" <?php echo $limit == $opt ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <div style="font-size: 14px; color: gray;">
        <?php if ($total_rows > 0): ?>
            Showing <?php echo ($offset + 1); ?>–<?php echo min($offset + count($orders), $total_rows); ?> of <?php echo $total_rows; ?> total entries
        <?php else: ?>
            No entries found for the selected filters.
        <?php endif; ?>
    </div>
</div>

<div class="widget-card" style="padding: 0; overflow: hidden;">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th><a href="?<?php echo build_query(['sort' => 'order_ref', 'order' => ($sort === 'order_ref' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>" style="text-decoration: none; color: inherit; display: flex; align-items: center; gap: 5px;">Order Ref <?php echo $sort === 'order_ref' ? ($order === 'ASC' ? '↑' : '↓') : ''; ?></a></th>
                    <th><a href="?<?php echo build_query(['sort' => 'company_name', 'order' => ($sort === 'company_name' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>" style="text-decoration: none; color: inherit; display: flex; align-items: center; gap: 5px;">Customer <?php echo $sort === 'company_name' ? ($order === 'ASC' ? '↑' : '↓') : ''; ?></a></th>
                    <th>Vendor Name</th>
                    <th>Type of Work</th>
                    <th>Total Commission</th>
                    <th>Total Received</th>
                    <th>Total Pending</th>
                    <th>Last Payment</th>
                    <th>Next Expected</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="11" style="text-align: center; padding: 40px;">No commission records found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): 
                        $total_pending = $o['total_commission'] - $o['total_received'];
                        
                        $status_label = "Pending";
                        $status_color = "#ef4444";
                        
                        if ($o['all_fully_paid'] == 1) {
                            $status_label = "Fully Paid";
                            $status_color = "#10b981";
                        } elseif ($o['total_received'] > 0) {
                            $status_label = "Partially Paid";
                            $status_color = "#f59e0b";
                        }
                    ?>
                        <tr>
                            <td>
                                <a href="<?php echo asset('admin/orders/view.php?id=' . $o['order_id']); ?>" style="color: var(--primary-blue); font-weight: 600; text-decoration: none;">
                                    <?php echo $o['order_ref']; ?>
                                </a>
                            </td>
                            <td><?php echo $o['company_name'] ? sanitize(decrypt_data($o['company_name']) ?: $o['company_name']) : '—'; ?></td>
                            <td><?php echo $o['vendor_name'] ? sanitize(decrypt_data($o['vendor_name']) ?: $o['vendor_name']) : '<span style="color: gray;">Not Assigned</span>'; ?></td>
                            <td><?php echo $o['work_type']; ?></td>
                            <td>₹<?php echo number_format($o['total_commission'], 2); ?></td>
                            <td>₹<?php echo number_format($o['total_received'], 2); ?></td>
                            <td style="font-weight: 600; color: <?php echo $total_pending > 0 ? '#f59e0b' : '#10b981'; ?>;">₹<?php echo number_format($total_pending, 2); ?></td>
                            <td><?php echo $o['last_payment_date'] ? date('d M Y', strtotime($o['last_payment_date'])) : '—'; ?></td>
                            <td><?php echo $o['next_expected_payment_date'] ? date('d M Y', strtotime($o['next_expected_payment_date'])) : '—'; ?></td>
                            <td>
                                <span style="background: <?php echo $status_color; ?>22; color: <?php echo $status_color; ?>; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap;">
                                    <?php echo $status_label; ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                                    <a href="view.php?order_id=<?php echo $o['order_id']; ?>" title="View">
                                        <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                    </a>
                                    <a href="add.php?order_id=<?php echo $o['order_id']; ?>" title="Edit">
                                        <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                    </a>
                                    <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $o['order_id']; ?>)" title="Delete">
                                        <svg style="width: 18px; height: 18px; fill: #ef4444;" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($total_pages > 1): ?>
    <div style="display: flex; justify-content: center; gap: 8px; margin-top: 25px;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?<?php echo build_query(['page' => $i]); ?>" 
               class="btn <?php echo $page == $i ? 'btn-primary' : 'btn-secondary'; ?>" 
               style="padding: 5px 12px; text-decoration: none; border-radius: 4px;"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<!-- Export Modal -->
<div id="export-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 450px;">
        <h3 style="margin-top: 0;">Export Commissions</h3>
        <form action="export.php" method="POST">
            <input type="hidden" name="filter_params" value='<?php echo json_encode($_GET); ?>'>
            
            <div style="margin-bottom: 20px;">
                <p style="font-weight: 600; margin-bottom: 10px;">Select Format:</p>
                <div style="display: flex; gap: 20px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="radio" name="format" value="excel" checked> Excel (.xls)
                    </label>
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="radio" name="format" value="pdf"> PDF (Printable)
                    </label>
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <p style="font-weight: 600; margin-bottom: 10px;">Data Range:</p>
                <div style="display: flex; gap: 20px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="radio" name="range" value="filtered" checked> Current Filtered Data
                    </label>
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="radio" name="range" value="all"> All Records
                    </label>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="document.getElementById('export-modal').style.display='none'" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Download Report</button>
            </div>
        </form>
    </div>
</div>

<script>
function updateQueryParam(key, value) {
    const url = new URL(window.location.href);
    url.searchParams.set(key, value);
    url.searchParams.set('page', '1');
    return url.toString();
}

function confirmDelete(orderId) {
    if (confirm('This will remove all commission records for this order. Are you sure?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'action.php';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'soft_delete_order_commissions';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'order_id';
        idInput.value = orderId;
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>
