<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/header.php';

// Pagination
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Sorting logic
$sort_fields = [
    'customer_name' => 'customer_name',
    'plan_name' => 'plan_name',
    'amount_monthly' => 'amount_monthly',
    'payment_frequency' => 'payment_frequency',
    'started_at' => 'started_at',
    'next_renewal_date' => 'next_renewal_date',
    'scheme_valid_till' => 'scheme_valid_till',
    'status' => 'status'
];

$sort_col = isset($_GET['sort1']) && isset($sort_fields[$_GET['sort1']]) ? $_GET['sort1'] : 'next_renewal_date';
$sort_order = isset($_GET['order1']) && strtolower($_GET['order1']) === 'desc' ? 'DESC' : 'ASC';

// Helper functions for sorting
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

// Filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

$params = [];
$where_clauses = ["is_deleted = 0"];

if ($search !== '') {
    $where_clauses[] = "(customer_name LIKE :search1 OR plan_name LIKE :search2)";
    $params['search1'] = "%$search%";
    $params['search2'] = "%$search%";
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

// Count total for pagination
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM ott_customers WHERE $where_sql");
foreach ($params as $key => $val) {
    $count_stmt->bindValue($key, $val);
}
$count_stmt->execute();
$total_rows = $count_stmt->fetchColumn();
$total_pages = ceil($total_rows / $limit);

// Fetch data
$sql = "SELECT * FROM ott_customers WHERE $where_sql ORDER BY " . $sort_fields[$sort_col] . " $sort_order LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue('limit', $limit, PDO::PARAM_INT);
$stmt->bindValue('offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$subscriptions = $stmt->fetchAll();

// Date and Currency formatting
function format_date($date) {
    return date('d M Y', strtotime($date));
}

function format_currency($amount) {
    return OTT_CURRENCY_SYMBOL . ' ' . number_format($amount, 2);
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>OTT Subscriptions</h1>
    <div style="display: flex; gap: 10px;">
        <a href="cron_check.php?manual=1" class="btn btn-secondary" style="font-size: 14px;">Run Daily Check</a>
        <a href="create.php" class="btn btn-primary">+ Add New OTT Plan</a>
    </div>
</div>

<div class="widget-card" style="margin-bottom: 20px;">
    <form method="GET" style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
        <div style="flex: 1; min-width: 250px;">
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search by customer or plan name..." style="width: 100%; padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
        </div>
        <div>
            <select name="filter" onchange="this.form.submit()" style="padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Subscriptions</option>
                <option value="active" <?php echo $filter === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="renewal_due" <?php echo $filter === 'renewal_due' ? 'selected' : ''; ?>>Renewal Due</option>
                <option value="expired" <?php echo $filter === 'expired' ? 'selected' : ''; ?>>Expired</option>
                <option value="paused" <?php echo $filter === 'paused' ? 'selected' : ''; ?>>Paused</option>
                <option value="cancelled" <?php echo $filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
        </div>
        <div>
            <select name="limit" onchange="this.form.submit()" style="padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25 per page</option>
                <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50 per page</option>
                <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100 per page</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        <a href="export.php?<?php echo http_build_query($_GET); ?>" class="btn btn-secondary" style="text-decoration: none;">
            <svg style="width: 14px; height: 14px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
            Export Excel
        </a>
    </form>
</div>

<div class="widget-card" style="padding: 0; overflow-x: auto;">
    <table class="data-table" style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="background: var(--bg-color); text-align: left;">
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('customer_name', $sort_col, $sort_order); ?>'">
                    Customer Name <?php echo $sort_col === 'customer_name' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('plan_name', $sort_col, $sort_order); ?>'">
                    Plan Name <?php echo $sort_col === 'plan_name' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('amount_monthly', $sort_col, $sort_order); ?>'">
                    Amount <?php echo $sort_col === 'amount_monthly' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('payment_frequency', $sort_col, $sort_order); ?>'">
                    Frequency <?php echo $sort_col === 'payment_frequency' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('started_at', $sort_col, $sort_order); ?>'">
                    Started At <?php echo $sort_col === 'started_at' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('next_renewal_date', $sort_col, $sort_order); ?>'">
                    Next Renewal <?php echo $sort_col === 'next_renewal_date' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('scheme_valid_till', $sort_col, $sort_order); ?>'">
                    Valid Till <?php echo $sort_col === 'scheme_valid_till' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('status', $sort_col, $sort_order); ?>'">
                    Status <?php echo $sort_col === 'status' ? ($sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                </th>
                <th style="padding: 12px 15px; border-bottom: 2px solid var(--border-color); text-align: center;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($subscriptions)): ?>
                <tr>
                    <td colspan="9" style="padding: 20px; text-align: center; color: gray;">No subscriptions found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($subscriptions as $sub): 
                    $today = date('Y-m-d');
                    $renewal_date = $sub['next_renewal_date'];
                    $reminder_date = date('Y-m-d', strtotime($renewal_date . " - " . $sub['reminder_days_before'] . " days"));
                    
                    $renewal_color = 'var(--text-color)';
                    $is_renewal_due = false;
                    
                    if ($sub['status'] === 'Active') {
                        if ($renewal_date <= $today) {
                            $renewal_color = '#dc3545'; // Red
                            $is_renewal_due = true;
                        } elseif ($today >= $reminder_date) {
                            $renewal_color = '#f59e0b'; // Orange
                            $is_renewal_due = true;
                        } else {
                            $renewal_color = '#28a745'; // Green
                        }
                    }

                    $status_pill_style = "";
                    $display_status = $sub['status'];
                    if ($is_renewal_due && $sub['status'] === 'Active') {
                        $display_status = 'Renewal Due';
                    }

                    switch ($display_status) {
                        case 'Active': $status_pill_style = "background: #d1fae5; color: #065f46;"; break;
                        case 'Renewal Due': $status_pill_style = "background: #fef3c7; color: #92400e;"; break;
                        case 'Expired': $status_pill_style = "background: #fee2e2; color: #991b1b;"; break;
                        case 'Paused': $status_pill_style = "background: #f3f4f6; color: #374151;"; break;
                        case 'Cancelled': $status_pill_style = "background: #374151; color: #ffffff;"; break;
                    }
                ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <td style="padding: 12px 15px;"><?php echo sanitize($sub['customer_name']); ?></td>
                        <td style="padding: 12px 15px;"><?php echo sanitize($sub['plan_name']); ?></td>
                        <td style="padding: 12px 15px;"><?php echo format_currency($sub['amount_monthly']); ?></td>
                        <td style="padding: 12px 15px;"><?php echo $sub['payment_frequency']; ?></td>
                        <td style="padding: 12px 15px;"><?php echo format_date($sub['started_at']); ?></td>
                        <td style="padding: 12px 15px; font-weight: 600; color: <?php echo $renewal_color; ?>;"><?php echo format_date($sub['next_renewal_date']); ?></td>
                        <td style="padding: 12px 15px;"><?php echo format_date($sub['scheme_valid_till']); ?></td>
                        <td style="padding: 12px 15px;">
                            <span style="padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; <?php echo $status_pill_style; ?>">
                                <?php echo $display_status; ?>
                            </span>
                        </td>
                        <td style="padding: 12px 15px; text-align: center;">
                            <div style="display: flex; gap: 8px; justify-content: center;">
                                <a href="view.php?id=<?php echo $sub['id']; ?>" title="View" style="color: var(--primary-blue);">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </a>
                                <a href="edit.php?id=<?php echo $sub['id']; ?>" title="Edit" style="color: #f59e0b;">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                </a>
                                <form action="action.php" method="POST" onsubmit="return confirm('Send renewal reminder to admin?');" style="display: inline;">
                                    <input type="hidden" name="action" value="send_reminder">
                                    <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
                                    <button type="submit" style="background: none; border: none; padding: 0; cursor: pointer; color: #10b981;" title="Send Reminder">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                                    </button>
                                </form>
                                <form action="action.php" method="POST" onsubmit="return confirm('Are you sure you want to deactivate this plan?');" style="display: inline;">
                                    <input type="hidden" name="action" value="deactivate">
                                    <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
                                    <button type="submit" style="background: none; border: none; padding: 0; cursor: pointer; color: #6b7280;" title="Deactivate">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect></svg>
                                    </button>
                                </form>
                                <form action="action.php" method="POST" onsubmit="return confirm('This will permanently delete the record. Are you sure?');" style="display: inline;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
                                    <button type="submit" style="background: none; border: none; padding: 0; cursor: pointer; color: #dc3545;" title="Delete">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination Info & Controls -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px;">
    <div style="color: gray; font-size: 14px;">
        Showing <?php echo $total_rows > 0 ? $offset + 1 : 0; ?>–<?php echo min($offset + $limit, $total_rows); ?> of <?php echo $total_rows; ?> total entries
    </div>
    <?php if ($total_pages > 1): ?>
        <div style="display: flex; gap: 5px;">
            <?php if ($page > 1): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="btn btn-secondary" style="padding: 5px 12px;">Previous</a>
            <?php endif; ?>
            
            <?php if ($page < $total_pages): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="btn btn-secondary" style="padding: 5px 12px;">Next</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>
