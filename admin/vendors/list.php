<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Pagination
$limit_options = [50, 100, 200, 500];
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
if (!in_array($limit, $limit_options, true)) {
    $limit = 100;
}
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

// Filter options (dropdowns)
$company_type_options = ['Pvt. Company', 'MSME', 'Firm', 'Individual'];
$startup_benefit_options = ['Yes', 'No'];
$work_type_options = ['Patents', 'Trademarks', 'Copyrights', 'Designs', 'Consultancy', 'Others'];
$date_options = $pdo->query("SELECT DISTINCT onboarding_date FROM vendors WHERE is_deleted = 0 ORDER BY onboarding_date DESC")->fetchAll(PDO::FETCH_COLUMN);
$city_options = $pdo->query("SELECT DISTINCT city FROM vendors WHERE is_deleted = 0 AND city <> '' ORDER BY city ASC")->fetchAll(PDO::FETCH_COLUMN);
$state_options = $pdo->query("SELECT DISTINCT state FROM vendors WHERE is_deleted = 0 AND state <> '' ORDER BY state ASC")->fetchAll(PDO::FETCH_COLUMN);
$country_options = $pdo->query("SELECT DISTINCT country FROM vendors WHERE is_deleted = 0 AND country <> '' ORDER BY country ASC")->fetchAll(PDO::FETCH_COLUMN);
$username_options = $pdo->query("SELECT DISTINCT u.username FROM vendors v JOIN users u ON v.user_id = u.id WHERE v.is_deleted = 0 ORDER BY u.username ASC")->fetchAll(PDO::FETCH_COLUMN);

// Multi-column sorting
$sort_fields = [
    'onboarding_date' => ['label' => 'Onboarding Date', 'sql' => 'v.onboarding_date'],
    'company_type' => ['label' => 'Company Type', 'sql' => 'v.company_type'],
    'startup_benefits' => ['label' => 'Startup Benefits', 'sql' => 'v.startup_benefits'],
    'username' => ['label' => 'Username', 'sql' => 'u.username'],
    'city' => ['label' => 'City', 'sql' => 'v.city'],
    'state' => ['label' => 'State', 'sql' => 'v.state'],
    'country' => ['label' => 'Country', 'sql' => 'v.country'],
    'created_at' => ['label' => 'Created At', 'sql' => 'v.created_at'],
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
    $sorts[] = ['field' => 'onboarding_date', 'order' => 'DESC'];
}

$primary_sort_col = $sorts[0]['field'];
$primary_sort_order = $sorts[0]['order'];

$order_by_parts = [];
foreach ($sorts as $sort) {
    $order_by_parts[] = $sort_fields[$sort['field']]['sql'] . ' ' . $sort['order'];
}
$order_by_sql = implode(', ', $order_by_parts);

// Multi-column filtering (dropdowns)
$where = ["v.is_deleted = 0"];
$params = [];

$filter_map = [
    'onboarding_date' => 'v.onboarding_date',
    'company_type' => 'v.company_type',
    'startup_benefits' => 'v.startup_benefits',
    'username' => 'u.username',
    'city' => 'v.city',
    'state' => 'v.state',
    'country' => 'v.country',
];

foreach ($filter_map as $param_key => $column_sql) {
    if (isset($_GET[$param_key]) && $_GET[$param_key] !== '') {
        $where[] = "$column_sql = ?";
        $params[] = $_GET[$param_key];
    }
}

if (isset($_GET['work_type']) && $_GET['work_type'] !== '') {
    $where[] = "v.work_types LIKE ?";
    $params[] = '%"' . $_GET['work_type'] . '"%';
}

$where_sql = implode(" AND ", $where);

// Get Total Count
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM vendors v JOIN users u ON v.user_id = u.id WHERE $where_sql");
$count_stmt->execute($params);
$total_rows = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_rows / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $limit;

// Get Data
$query = "SELECT v.*, u.username
          FROM vendors v
          JOIN users u ON v.user_id = u.id
          WHERE $where_sql
          ORDER BY $order_by_sql
          LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$vendors = $stmt->fetchAll();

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
    'onboarding_date' => 'Date',
    'company_type' => 'Type',
    'startup_benefits' => 'DPIIT',
    'work_type' => 'Work',
    'username' => 'User',
    'city' => 'City',
    'state' => 'State',
    'country' => 'Country',
];

$active_filters = [];
foreach ($filter_active_labels as $key => $label) {
    if (!empty($_GET[$key])) {
        $active_filters[$key] = [
            'label' => $label,
            'value' => $_GET[$key]
        ];
    }
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Vendors</h1>
    <a href="create.php" class="btn btn-primary" style="text-decoration: none; display: flex; align-items: center; gap: 8px;">
        <svg style="width: 20px; height: 20px; fill: white;" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
        Onboard New Vendor
    </a>
</div>

<!-- Collapsible Filter Button -->
<div style="margin-bottom: 15px;">
    <button id="toggleFilterBox" class="btn btn-secondary" style="display: flex; align-items: center; gap: 8px; border-radius: 8px; padding: 10px 20px;">
        <svg style="width: 18px; height: 18px;" viewBox="0 0 24 24"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
        <span><?php echo !empty($active_filters) ? 'Filters Applied (' . count($active_filters) . ')' : 'Click to Apply Filters'; ?></span>
        <svg id="filterCaret" style="width: 18px; height: 18px; transition: transform 0.3s; transform: <?php echo !empty($active_filters) ? 'rotate(180deg)' : 'rotate(0deg)'; ?>;" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
    </button>
</div>

<!-- Filters & Sorting -->
<div id="filterBox" class="widget-card" style="margin-bottom: 20px; display: <?php echo !empty($active_filters) ? 'block' : 'none'; ?>;">
    <form method="GET" action="list.php" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; align-items: end;">
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Onboarding Date</label>
            <select name="onboarding_date" class="form-input">
                <option value="">All Dates</option>
                <?php foreach ($date_options as $date): ?>
                    <option value="<?php echo $date; ?>" <?php echo (($_GET['onboarding_date'] ?? '') === $date) ? 'selected' : ''; ?>><?php echo $date; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Company Type</label>
            <select name="company_type" class="form-input">
                <option value="">All Types</option>
                <?php foreach ($company_type_options as $type): ?>
                    <option value="<?php echo $type; ?>" <?php echo (($_GET['company_type'] ?? '') === $type) ? 'selected' : ''; ?>><?php echo $type; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Startup Benefits</label>
            <select name="startup_benefits" class="form-input">
                <option value="">All</option>
                <?php foreach ($startup_benefit_options as $opt): ?>
                    <option value="<?php echo $opt; ?>" <?php echo (($_GET['startup_benefits'] ?? '') === $opt) ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Work Type</label>
            <select name="work_type" class="form-input">
                <option value="">All Work</option>
                <?php foreach ($work_type_options as $w): ?>
                    <option value="<?php echo $w; ?>" <?php echo (($_GET['work_type'] ?? '') === $w) ? 'selected' : ''; ?>><?php echo $w; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Username</label>
            <select name="username" class="form-input">
                <option value="">All Users</option>
                <?php foreach ($username_options as $username): ?>
                    <option value="<?php echo sanitize($username); ?>" <?php echo (($_GET['username'] ?? '') === $username) ? 'selected' : ''; ?>><?php echo sanitize($username); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">City</label>
            <select name="city" class="form-input">
                <option value="">All Cities</option>
                <?php foreach ($city_options as $city): ?>
                    <option value="<?php echo sanitize($city); ?>" <?php echo (($_GET['city'] ?? '') === $city) ? 'selected' : ''; ?>><?php echo sanitize($city); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">State</label>
            <select name="state" class="form-input">
                <option value="">All States</option>
                <?php foreach ($state_options as $state): ?>
                    <option value="<?php echo sanitize($state); ?>" <?php echo (($_GET['state'] ?? '') === $state) ? 'selected' : ''; ?>><?php echo sanitize($state); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label">Country</label>
            <select name="country" class="form-input">
                <option value="">All Countries</option>
                <?php foreach ($country_options as $country): ?>
                    <option value="<?php echo sanitize($country); ?>" <?php echo (($_GET['country'] ?? '') === $country) ? 'selected' : ''; ?>><?php echo sanitize($country); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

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

<!-- Table Controls & Active Tags -->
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
            <svg style="width: 14px; height: 14px;" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
            Export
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
        Showing <?php echo number_format(min($total_rows, $offset + 1)); ?>–<?php echo number_format(min($total_rows, $offset + $limit)); ?> of <?php echo number_format($total_rows); ?> vendors
    </div>
</div>

<!-- Column Toggle Panel -->
<div id="columnPanel" class="widget-card hidden" style="margin-bottom: 15px; padding: 10px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px;">
        <label><input type="checkbox" class="col-toggle" data-col="0" checked> Onboarding Date</label>
        <label><input type="checkbox" class="col-toggle" data-col="1" checked> Company Name</label>
        <label><input type="checkbox" class="col-toggle" data-col="2" checked> Type</label>
        <label><input type="checkbox" class="col-toggle" data-col="3" checked> Username</label>
        <label><input type="checkbox" class="col-toggle" data-col="4" checked> City</label>
        <label><input type="checkbox" class="col-toggle" data-col="5" checked> Country</label>
        <label><input type="checkbox" class="col-toggle" data-col="6" checked> Work Types</label>
    </div>
</div>

<div class="widget-card" style="padding: 0; overflow: hidden;">
    <div class="table-container">
        <table id="vendorTable">
            <thead>
                <tr>
                    <th style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('onboarding_date', $primary_sort_col, $primary_sort_order); ?>'">
                        Onboarding Date <?php echo $primary_sort_col === 'onboarding_date' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th>Company Name</th>
                    <th style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('company_type', $primary_sort_col, $primary_sort_order); ?>'">
                        Type <?php echo $primary_sort_col === 'company_type' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('username', $primary_sort_col, $primary_sort_order); ?>'">
                        Username <?php echo $primary_sort_col === 'username' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('city', $primary_sort_col, $primary_sort_order); ?>'">
                        City <?php echo $primary_sort_col === 'city' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th style="cursor: pointer;" onclick="location.href='?<?php echo build_sort_query('country', $primary_sort_col, $primary_sort_order); ?>'">
                        Country <?php echo $primary_sort_col === 'country' ? ($primary_sort_order === 'ASC' ? '↑' : '↓') : '↕'; ?>
                    </th>
                    <th>Work Types</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($vendors)): ?>
                    <tr><td colspan="8" style="text-align: center; padding: 20px;">No vendors found.</td></tr>
                <?php endif; ?>
                <?php foreach ($vendors as $v): ?>
                    <tr>
                        <td class="col-0"><?php echo date('d-M-Y', strtotime($v['onboarding_date'])); ?></td>
                        <td class="col-1">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <?php if (!empty($v['logo_path'])): ?>
                                    <img src="<?php echo asset($v['logo_path']); ?>" alt="" style="width:28px; height:28px; border-radius:6px; object-fit:cover; border:1px solid var(--border-color);">
                                <?php endif; ?>
                                <span>
                                    <?php echo sanitize(decrypt_data($v['company_name'])); ?>
                                    <?php if (!empty($v['friendly_name'])): ?>
                                        <br><small style="color:gray;"><?php echo htmlspecialchars($v['friendly_name']); ?></small>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </td>
                        <td class="col-2"><?php echo $v['company_type']; ?></td>
                        <td class="col-3"><?php echo $v['username']; ?></td>
                        <td class="col-4"><?php echo $v['city']; ?></td>
                        <td class="col-5"><?php echo $v['country']; ?></td>
                        <td class="col-6">
                            <?php 
                                $types = json_decode((string)($v['work_types'] ?? ''), true) ?: [];
                                foreach ($types as $t) {
                                    if ($t === 'Others') continue;
                                    $filter_url = '?' . build_query(['work_type' => $t, 'page' => 1]);
                                    echo '<a href="' . $filter_url . '" style="text-decoration: none;"><span style="background: var(--primary-blue); color: white; padding: 2px 8px; border-radius: 10px; font-size: 11px; margin-right: 5px; cursor: pointer;" title="Click to filter by ' . $t . '">' . $t . '</span></a>';
                                }
                                if (!empty($v['work_types_other'])) {
                                    foreach (explode(',', $v['work_types_other']) as $ot) {
                                        $ot = trim($ot);
                                        if (empty($ot)) continue;
                                        $filter_url = '?' . build_query(['work_type' => 'Others', 'page' => 1]);
                                        echo '<a href="' . $filter_url . '" style="text-decoration: none;"><span style="background: #fef3c7; color: #92400e; padding: 2px 8px; border-radius: 10px; font-size: 11px; margin-right: 5px; border: 1px solid #fde68a; cursor: pointer;" title="Click to filter by ' . $ot . '">' . $ot . '</span></a>';
                                    }
                                }
                            ?>
                        </td>
                        <td>
                            <div style="display: flex; gap: 8px;">
                                <a href="view.php?id=<?php echo $v['id']; ?>" title="View">
                                    <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                                </a>
                                <a href="edit.php?id=<?php echo $v['id']; ?>" title="Edit">
                                    <svg style="width: 18px; height: 18px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                                </a>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                    <a href="#" onclick="confirmDelete(<?php echo $v['id']; ?>)" title="Delete">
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

<!-- Entry Count Footer -->
<div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; background: var(--card-bg); border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); margin: 20px 0; border-radius: 4px; font-size: 14px; color: var(--text-color);">
    <div>
        <strong>Total database entries:</strong> <?php echo number_format($total_rows); ?> | 
        <strong>Showing on this page:</strong> <?php echo count($vendors); ?> 
        <?php if ($total_rows > 0): ?>
            (Page <?php echo $page; ?> of <?php echo $total_pages; ?>)
        <?php endif; ?>
    </div>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
    <div style="display: flex; justify-content: center; gap: 10px; margin-top: 20px;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?<?php echo build_query(['page' => $i]); ?>" class="btn" style="background: <?php echo $page == $i ? 'var(--primary-blue)' : 'var(--card-bg)'; ?>; color: <?php echo $page == $i ? 'white' : 'var(--text-color)'; ?>; padding: 5px 12px; border: 1px solid var(--border-color); text-decoration: none; border-radius: 4px;">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<!-- Export Modal -->
<div id="exportModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; display: none; justify-content: center; align-items: center;">
    <div class="widget-card" style="width: 400px;">
        <h3>Export Options</h3>
        <form action="export.php" method="POST">
            <input type="hidden" name="current_params" value="<?php echo sanitize(http_build_query($_GET)); ?>">
            <div class="form-group">
                <label class="form-label">Columns</label>
                <select name="export_cols" class="form-input">
                    <option value="all">Export all columns</option>
                    <option value="visible">Export visible columns only</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Data Range</label>
                <select name="export_range" class="form-input">
                    <option value="filtered">Include current filters</option>
                    <option value="all">Export all data</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Format</label>
                <select name="export_format" class="form-input">
                    <option value="excel">Excel (.xlsx style CSV)</option>
                    <option value="pdf">PDF (Printable HTML)</option>
                </select>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="document.getElementById('exportModal').style.display='none'" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Download</button>
            </div>
        </form>
    </div>
</div>

<script>
function confirmDelete(id) {
    if (confirm("Are you sure you want to delete this vendor? This action is reversible.")) {
        location.href = 'delete.php?id=' + id;
    }
}

document.getElementById('toggleFilterBox').addEventListener('click', () => {
    const box = document.getElementById('filterBox');
    const caret = document.getElementById('filterCaret');
    if (box.style.display === 'none') {
        box.style.display = 'block';
        caret.style.transform = 'rotate(180deg)';
    } else {
        box.style.display = 'none';
        caret.style.transform = 'rotate(0deg)';
    }
});

document.getElementById('toggleColumns').addEventListener('click', () => {
    document.getElementById('columnPanel').classList.toggle('hidden');
});

document.getElementById('exportBtn').addEventListener('click', () => {
    document.getElementById('exportModal').style.display = 'flex';
});

document.querySelectorAll('.col-toggle').forEach(checkbox => {
    checkbox.addEventListener('change', function() {
        const col = this.getAttribute('data-col');
        const display = this.checked ? '' : 'none';
        document.querySelectorAll('.col-' + col).forEach(td => td.style.display = display);
        // Header needs special handling or I can add class to th
        const th = document.querySelector('#vendorTable thead tr th:nth-child(' + (parseInt(col)+1) + ')');
        if (th) th.style.display = display;
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
