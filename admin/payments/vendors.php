<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Pagination & Limits
$limit_options = [100, 200, 500];
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
if (!in_array($limit, $limit_options, true)) $limit = 100;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Filters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$fy = isset($_GET['fy']) ? sanitize($_GET['fy']) : '';
$status = isset($_GET['status']) ? sanitize($_GET['status']) : 'all';
$date_from = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : '';
$years = isset($_GET['years']) ? (array)$_GET['years'] : [];

$where = ["p.is_deleted = 0"];
$params = [];

if ($search !== '') {
    $where[] = "(o.order_ref LIKE ? OR v.company_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($fy !== '') {
    $fy_range = get_fy_date_range($fy);
    if ($fy_range) {
        $where[] = "p.payment_date BETWEEN ? AND ?";
        $params[] = $fy_range['from'];
        $params[] = $fy_range['to'];
    }
}

if ($status !== 'all') {
    if ($status === 'paid') $where[] = "(p.amount_decided - p.amount_paid) <= 0";
    elseif ($status === 'pending') $where[] = "(p.amount_decided - p.amount_paid) > 0";
    elseif ($status === 'overdue') $where[] = "(p.amount_decided - p.amount_paid) > 0 AND p.expected_payment_date < CURDATE()";
}

if ($date_from !== '') {
    $where[] = "p.payment_date >= ?";
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where[] = "p.payment_date <= ?";
    $params[] = $date_to;
}

if (!empty($years)) {
    $year_placeholders = implode(',', array_fill(0, count($years), '?'));
    $where[] = "YEAR(p.payment_date) IN ($year_placeholders)";
    foreach ($years as $y) $params[] = (int)$y;
}

$where_sql = implode(" AND ", $where);

// Sorting
$sort = isset($_GET['sort']) ? sanitize($_GET['sort']) : 'p.payment_date';
$order = isset($_GET['order']) ? sanitize($_GET['order']) : 'DESC';
$allowed_sorts = ['payment_date', 'company_name', 'order_ref', 'amount_decided', 'amount_paid', 'pending', 'expected_payment_date'];
if (!in_array($sort, $allowed_sorts)) $sort = 'p.payment_date';
$order = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

$sort_sql = $sort;
if ($sort === 'company_name') $sort_sql = 'v.company_name';
elseif ($sort === 'order_ref') $sort_sql = 'o.order_ref';
elseif ($sort === 'pending') $sort_sql = '(p.amount_decided - p.amount_paid)';

// Total count
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM payments_vendor p JOIN orders o ON p.order_id = o.id JOIN vendors v ON p.vendor_id = v.id WHERE $where_sql");
$count_stmt->execute($params);
$total_rows = (int)$count_stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total_rows / $limit));

// Totals for the whole set
$stmt_totals = $pdo->prepare("SELECT SUM(p.amount_decided) as total_decided, SUM(p.amount_paid) as total_paid, SUM(p.amount_decided - p.amount_paid) as total_pending FROM payments_vendor p JOIN orders o ON p.order_id = o.id JOIN vendors v ON p.vendor_id = v.id WHERE $where_sql");
$stmt_totals->execute($params);
$totals_row = $stmt_totals->fetch();

// Main Data
$query = "SELECT p.*, o.order_ref, o.total_invoice_value, o.gst_govt_fees, o.amount_paid_vendor, v.company_name 
          FROM payments_vendor p
          JOIN orders o ON p.order_id = o.id
          JOIN vendors v ON p.vendor_id = v.id
          WHERE $where_sql
          ORDER BY $sort_sql $order
          LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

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

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Vendor Payments</h1>
    <div style="display: flex; gap: 10px;">
        <button onclick="document.getElementById('export-modal').style.display='flex'" class="btn btn-secondary">
            <svg style="width: 18px; height: 18px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
            Export
        </button>
        <a href="record.php?type=vendor" class="btn btn-primary" style="text-decoration: none;">+ Record New Payment</a>
    </div>
</div>

<div class="widget-card" style="margin-bottom: 25px;">
    <form method="GET" action="vendors.php" id="filter-form">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-input" placeholder="Vendor or Order Ref..." value="<?php echo sanitize($search); ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Financial Year</label>
                <select name="fy" class="form-input">
                    <option value="">All FYs</option>
                    <?php foreach (get_last_n_fys(5) as $fystr): ?>
                        <option value="<?php echo $fystr; ?>" <?php echo $fy === $fystr ? 'selected' : ''; ?>><?php echo "FY $fystr"; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                    <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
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
                <button type="submit" class="btn btn-primary">Apply Filters</button>
                <a href="vendors.php" class="btn btn-secondary" style="border-radius: 50px;">Reset</a>
            </div>
        </div>
        
        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color);">
            <label class="form-label" style="margin-bottom: 8px; display: block;">Filter by Year(s):</label>
            <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                <?php 
                $current_year = (int)date('Y');
                for ($y = $current_year; $y >= $current_year - 4; $y--): ?>
                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 14px;">
                        <input type="checkbox" name="years[]" value="<?php echo $y; ?>" <?php echo in_array((string)$y, $years) ? 'checked' : ''; ?>> <?php echo $y; ?>
                    </label>
                <?php endfor; ?>
            </div>
        </div>
    </form>
</div>

<div class="summary-pill-row" style="display: flex; gap: 10px; margin-bottom: 20px;">
    <div style="background: var(--primary-blue); color: white; padding: 10px 20px; border-radius: 50px; font-weight: 600;">Total Decided: ₹<?php echo number_format($totals_row['total_decided'] ?: 0, 2); ?></div>
    <div style="background: #10b981; color: white; padding: 10px 20px; border-radius: 50px; font-weight: 600;">Total Paid: ₹<?php echo number_format($totals_row['total_paid'] ?: 0, 2); ?></div>
    <div style="background: #f59e0b; color: white; padding: 10px 20px; border-radius: 50px; font-weight: 600;">Total Pending: ₹<?php echo number_format($totals_row['total_pending'] ?: 0, 2); ?></div>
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
        
        <div style="display: flex; gap: 10px; border-left: 1px solid var(--border-color); padding-left: 15px;">
            <?php 
            $cols = ["S.No", "Vendor", "Order", "Ref No", "Invoice", "Decided", "Paid", "Last Payment", "Pending", "Exp. Date", "Days Left", "Profit"];
            foreach ($cols as $idx => $col_name): ?>
                <label style="display: flex; align-items: center; gap: 5px; font-size: 12px; cursor: pointer;">
                    <input type="checkbox" checked onchange="toggleColumn(<?php echo $idx; ?>, this.checked)"> <?php echo $col_name; ?>
                </label>
            <?php endforeach; ?>
        </div>
    </div>
    <div style="font-size: 14px; color: gray;">
        Showing <?php echo ($offset + 1); ?>–<?php echo min($offset + count($records), $total_rows); ?> of <?php echo $total_rows; ?> entries
    </div>
</div>

<div class="widget-card" style="padding: 0; overflow: hidden;">
    <div class="table-container">
        <table id="payments-table">
            <thead>
                <tr>
                    <th>S.No</th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'company_name', 'order' => ($sort === 'company_name' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Vendor Name <?php echo $sort === 'company_name' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'order_ref', 'order' => ($sort === 'order_ref' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Order Ref <?php echo $sort === 'order_ref' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="color: white;">Vendor Ref No.</th>
                    <th style="color: white;">Invoice No.</th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'amount_decided', 'order' => ($sort === 'amount_decided' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Decided (₹) <?php echo $sort === 'amount_decided' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'amount_paid', 'order' => ($sort === 'amount_paid' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Paid (₹) <?php echo $sort === 'amount_paid' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'payment_date', 'order' => ($sort === 'payment_date' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Last Payment <?php echo $sort === 'payment_date' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'pending', 'order' => ($sort === 'pending' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Pending (₹) <?php echo $sort === 'pending' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer; color: white;" onclick="location.href='?<?php echo build_query(['sort' => 'expected_payment_date', 'order' => ($sort === 'expected_payment_date' && $order === 'ASC') ? 'DESC' : 'ASC']); ?>'">
                        Expected Date <?php echo $sort === 'expected_payment_date' ? ($order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="color: white;">Days Left</th>
                    <th style="color: white;">Profit (₹)</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr><td colspan="12" style="text-align: center; padding: 30px;">No vendor payment records match your filters.</td></tr>
                <?php else: ?>
                    <?php 
                    $sno = $offset + 1;
                    foreach ($records as $r): 
                        $pending = $r['amount_decided'] - $r['amount_paid'];
                        
                        $date_style = "";
                        if ($pending <= 0) {
                            $date_style = "color: #10b981; font-weight: 600;";
                        } elseif ($r['expected_payment_date']) {
                            if ($r['expected_payment_date'] < date('Y-m-d')) {
                                $date_style = "color: #dc3545; font-weight: 600;";
                            } else {
                                $date_style = "color: #2563eb; font-weight: 600;";
                            }
                        }

                        $days_left = "—";
                        if ($r['expected_payment_date']) {
                            $diff = (strtotime($r['expected_payment_date']) - strtotime(date('Y-m-d'))) / 86400;
                            if ($diff < 0) $days_left = "<span style='color: #dc3545; font-weight: 600;'>Overdue</span>";
                            else $days_left = round($diff) . " days";
                        }
                        $profit = (float)$r['total_invoice_value'] - (float)$r['amount_paid_vendor'] - (float)$r['gst_govt_fees'];
                    ?>
                        <tr>
                            <td><?php echo $sno++; ?></td>
                            <td><?php echo sanitize(decrypt_data($r['company_name'])); ?></td>
                            <td><a href="<?php echo asset('admin/orders/view.php?id='.$r['order_id']); ?>" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><?php echo $r['order_ref']; ?></a></td>
                            <td><?php echo $r['vendor_ref_number'] ?: '—'; ?></td>
                            <td><?php echo render_badges($r['invoice_number']); ?></td>
                            <td>₹<?php echo number_format($r['amount_decided'], 2); ?></td>
                            <td>₹<?php echo number_format($r['amount_paid'], 2); ?></td>
                            <td><?php echo $r['payment_date'] ? date('d M Y', strtotime($r['payment_date'])) : '—'; ?></td>
                            <td style="font-weight: 600; color: <?php echo $pending > 0 ? '#f59e0b' : '#10b981'; ?>;">₹<?php echo number_format($pending, 2); ?></td>
                            <td style="<?php echo $date_style; ?>"><?php echo $r['expected_payment_date'] ? date('d M Y', strtotime($r['expected_payment_date'])) : '—'; ?></td>
                            <td><?php echo $days_left; ?></td>
                            <td style="font-weight: 600; color: #10b981;">₹<?php echo number_format($profit, 2); ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                    <a href="edit-vendor.php?id=<?php echo $r['id']; ?>" title="View Record">
                                        <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                    </a>
                                    <a href="edit-vendor.php?id=<?php echo $r['id']; ?>" title="Edit Record">
                                        <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                    </a>
                                    <a href="register-entry.php?type=vendor&id=<?php echo $r['id']; ?>" title="Register Payment Entry">
                                        <svg style="width: 18px; height: 18px; fill: #10b981;" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/><path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>
                                    </a>
                                    <a href="javascript:void(0);" onclick="confirmDelete('vendor', <?php echo $r['id']; ?>)" title="Delete Record">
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
            <a href="?<?php echo build_query(['page' => $i]); ?>" class="btn <?php echo $page == $i ? 'btn-primary' : 'btn-secondary'; ?>" style="padding: 5px 12px; text-decoration: none; border-radius: 4px;"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<!-- Export Modal -->
<div id="export-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 450px;">
        <h3 style="margin-top: 0;">Export Vendor Payments</h3>
        <form action="export.php" method="POST">
            <input type="hidden" name="type" value="vendor">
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

function toggleColumn(index, show) {
    const table = document.getElementById('payments-table');
    const rows = table.rows;
    for (let i = 0; i < rows.length; i++) {
        rows[i].cells[index].style.display = show ? '' : 'none';
    }
}

function confirmDelete(type, id) {
    if (confirm(`Are you sure you want to delete this ${type} payment record?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'action.php';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_' + type;
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'id';
        idInput.value = id;
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>
