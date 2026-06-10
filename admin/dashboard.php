<?php
/**
 * admin/dashboard.php - Daily Operations Dashboard
 * Innoventory Solutions PHP portal
 */
require_once '../includes/auth.php';
require_admin();
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/header.php';

// Helper for formatting amounts (Rule 8: no decimals)
function format_money($amount) {
    return '₹' . number_format($amount, 0);
}

// Helper for days overdue (Rule 9)
function get_days_overdue($date) {
    if (!$date || $date == '0000-00-00') return 0;
    return max(0, (int)((strtotime('today') - strtotime($date)) / 86400));
}

// Helper for safe date formatting
function format_dashboard_date($date) {
    if (!$date || $date == '0000-00-00') return '-';
    return date('d-M-y', strtotime($date));
}

$today = date('Y-m-d');

// === SECTION 1: QUICK CASH POSITION ===
$total_pending_receivables = $pdo->query("SELECT SUM(amount_expected - amount_received) FROM payments_client WHERE is_deleted=0 AND amount_received < amount_expected")->fetchColumn() ?: 0;
$received_this_month = $pdo->query("SELECT SUM(amount_received) FROM payments_client WHERE is_deleted=0 AND MONTH(last_payment_date)=MONTH(CURDATE()) AND YEAR(last_payment_date)=YEAR(CURDATE())")->fetchColumn() ?: 0;
$total_overdue_amount = $pdo->query("SELECT SUM(amount_expected - amount_received) FROM payments_client WHERE is_deleted=0 AND amount_received < amount_expected AND expected_payment_date < CURDATE()")->fetchColumn() ?: 0;
$active_recurring = $pdo->query("SELECT SUM(amount_monthly) FROM ott_customers WHERE is_deleted=0 AND status='Active'")->fetchColumn() ?: 0;
$high_value_payments = $pdo->query("SELECT SUM(amount_expected) FROM payments_client WHERE is_deleted=0 AND amount_expected >= 10000")->fetchColumn() ?: 0;

// === SECTION 2: TODAY'S PRIORITY ===
$priority_query = "SELECT p.*, o.order_ref, c.company_name 
                   FROM payments_client p 
                   JOIN orders o ON p.order_id = o.id
                   JOIN clients c ON o.client_id = c.id
                   WHERE p.is_deleted=0 AND p.amount_received < p.amount_expected
                   ORDER BY p.expected_payment_date ASC";
$priority_payments = $pdo->query($priority_query)->fetchAll();

// === SECTION 3: OVERDUE TRACKER ===
$overdue_tracker_query = "SELECT p.*, o.order_ref, c.company_name 
                          FROM payments_client p 
                          JOIN orders o ON p.order_id = o.id
                          JOIN clients c ON o.client_id = c.id
                          WHERE p.expected_payment_date < CURDATE() 
                          AND p.amount_received < p.amount_expected 
                          AND p.is_deleted=0
                          ORDER BY p.expected_payment_date ASC";
$overdue_payments = $pdo->query($overdue_tracker_query)->fetchAll();

// === SECTION 4: RECURRING PAYMENTS WATCH ===
$recurring_payments = $pdo->query("SELECT * FROM ott_customers WHERE is_deleted=0 ORDER BY next_renewal_date ASC")->fetchAll();

// === SECTION 5: DAILY STATUS SUMMARY ===
$count_total = $pdo->query("SELECT COUNT(*) FROM payments_client WHERE is_deleted=0")->fetchColumn();
$count_paid = $pdo->query("SELECT COUNT(*) FROM payments_client WHERE is_deleted=0 AND amount_received >= amount_expected")->fetchColumn();
$count_pending = $pdo->query("SELECT COUNT(*) FROM payments_client WHERE is_deleted=0 AND amount_received = 0 AND expected_payment_date >= CURDATE()")->fetchColumn();
$count_overdue = $pdo->query("SELECT COUNT(*) FROM payments_client WHERE is_deleted=0 AND expected_payment_date < CURDATE() AND amount_received < amount_expected")->fetchColumn();
$count_partial = $pdo->query("SELECT COUNT(*) FROM payments_client WHERE is_deleted=0 AND amount_received > 0 AND amount_received < amount_expected")->fetchColumn();

// === SECTION 6: ALL PAYMENTS ===
$all_payments_query = "SELECT p.*, o.order_ref, c.company_name 
                       FROM payments_client p 
                       JOIN orders o ON p.order_id = o.id
                       JOIN clients c ON o.client_id = c.id
                       WHERE p.is_deleted=0
                       ORDER BY p.expected_payment_date ASC";
$all_payments = $pdo->query($all_payments_query)->fetchAll();
?>

<style>
    .dashboard-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 25px; }
    .dashboard-header h1 { margin: 0; }
    .dashboard-subtitle { font-size: 0.9em; color: gray; margin-top: 5px; }
    .legend-row { display: flex; gap: 15px; font-size: 12px; }
    .legend-item { display: flex; align-items: center; gap: 5px; }
    .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
    
    .stat-grid-5 { display: grid; grid-template-columns: repeat(5, 1fr); gap: 15px; margin-bottom: 30px; }
    .stat-card { background: var(--card-bg); padding: 15px; text-align: center; border-radius: 4px; }
    .stat-value { font-size: 2em; font-weight: bold; display: block; }
    .stat-label { font-size: 0.75em; color: gray; text-transform: uppercase; margin-top: 5px; }

    .section-heading { display: flex; align-items: center; gap: 10px; margin: 30px 0 15px 0; font-size: 1.2em; font-weight: 600; }
    .section-heading svg { width: 20px; height: 20px; fill: currentColor; }

    .table-container { background: var(--card-bg); border-radius: 4px; overflow-x: auto; margin-bottom: 30px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1a3c6e; color: white; padding: 10px 12px; font-size: 13px; font-weight: 600; text-align: left; }
    td { padding: 10px 12px; font-size: 13px; border-bottom: 1px solid var(--border-color); color: var(--text-color); }
    tr:hover { background: var(--bg-color); }
    .amount-cell { text-align: right; font-family: monospace; }
    
    .alert-dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; margin-right: 5px; }
    .alert-icon-box { display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px; border: 1px solid currentColor; border-radius: 2px; font-size: 10px; }
</style>

<!-- DASHBOARD HEADER -->
<div class="dashboard-header">
    <div>
        <h1>Daily Operations Dashboard</h1>
        <div class="dashboard-subtitle">As of: <?php echo date('d-M-Y'); ?> | Today's Action Dashboard</div>
    </div>
    <div class="legend-row">
        <div class="legend-item"><span class="dot" style="background: #dc3545;"></span> Overdue</div>
        <div class="legend-item"><span class="dot" style="background: #f59e0b;"></span> Pending</div>
        <div class="legend-item"><span class="dot" style="background: #10b981;"></span> Paid</div>
    </div>
</div>

<!-- SECTION 1: QUICK CASH POSITION -->
<div class="stat-grid-5">
    <div class="stat-card">
        <span class="stat-value" style="color: #dc3545;"><?php echo format_money($total_pending_receivables); ?></span>
        <span class="stat-label">TOTAL PENDING (Receivables)</span>
    </div>
    <div class="stat-card" style="background: rgba(16, 185, 129, 0.1);">
        <span class="stat-value" style="color: #10b981;"><?php echo format_money($received_this_month); ?></span>
        <span class="stat-label">RECEIVED THIS MONTH</span>
    </div>
    <div class="stat-card">
        <span class="stat-value" style="color: #f59e0b;"><?php echo format_money($total_overdue_amount); ?></span>
        <span class="stat-label">TOTAL OVERDUE AMOUNT</span>
    </div>
    <div class="stat-card">
        <span class="stat-value" style="color: #2563eb;"><?php echo format_money($active_recurring); ?></span>
        <span class="stat-label">ACTIVE RECURRING</span>
    </div>
    <div class="stat-card">
        <span class="stat-value" style="color: #f59e0b;"><?php echo format_money($high_value_payments); ?></span>
        <span class="stat-label">HIGH-VALUE</span>
    </div>
</div>

<!-- SECTION 2: TODAY'S PRIORITY -->
<div class="section-heading">
    <svg viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2zm-7 5h5v5h-5v-5z"/></svg>
    Today's Priority — Who to Follow Up With?
</div>
<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>Ref / App No</th>
                <th>Status</th>
                <th class="amount-cell">Pending Amt (₹)</th>
                <th class="amount-cell">Current Due (₹)</th>
                <th>Due Date</th>
                <th>Days Overdue</th>
                <th>Alert Tag</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($priority_payments)): ?>
                <tr><td colspan="7" style="text-align: center;">No data available</td></tr>
            <?php else: ?>
                <?php foreach ($priority_payments as $row): ?>
                    <?php
                    $pending_amt = $row['amount_expected'] - $row['amount_received'];
                    $days_overdue = get_days_overdue($row['expected_payment_date']);
                    
                    $status = 'Pending';
                    $status_color = '#f59e0b';
                    if ($row['expected_payment_date'] && $row['expected_payment_date'] < $today && $pending_amt > 0) {
                        $status = 'Overdue';
                        $status_color = '#dc3545';
                    } elseif ($row['amount_received'] > 0 && $row['amount_received'] < $row['amount_expected']) {
                        $status = 'Partial';
                        $status_color = '#e8a020';
                    }

                    $alert_tag = "";
                    $alert_color = "";
                    $dot_color = "";
                    if ($days_overdue > 15) {
                        $alert_tag = "CRITICAL DELAY";
                        $alert_color = "#dc3545";
                        $dot_color = "#dc3545";
                    } elseif ($days_overdue >= 1 && $status == 'Overdue') {
                        $alert_tag = "Follow-up Today";
                        $alert_color = "#f59e0b";
                        $dot_color = "#f59e0b";
                    } elseif ($status == 'Partial') {
                        $alert_tag = "Partial — Follow Up";
                        $alert_color = "#e8a020";
                        $dot_color = "gray";
                    } elseif ($status == 'Pending' && $days_overdue >= 0 && $days_overdue <= 30) {
                        $alert_tag = "Follow-up Today";
                        $alert_color = "#f59e0b";
                        $dot_color = "#f59e0b";
                    }
                    ?>
                    <tr>
                        <td><?php echo sanitize($row['order_ref']); ?></td>
                        <td style="color: <?php echo $status_color; ?>; font-weight: 600;"><?php echo $status; ?></td>
                        <td class="amount-cell"><?php echo number_format($pending_amt, 0); ?></td>
                        <td class="amount-cell"><?php echo number_format($row['amount_expected'], 0); ?></td>
                        <td><?php echo format_dashboard_date($row['expected_payment_date']); ?></td>
                        <td><?php echo $days_overdue; ?></td>
                        <td style="color: <?php echo $alert_color; ?>;">
                            <?php if ($alert_tag): ?>
                                <span class="alert-dot" style="background: <?php echo $dot_color; ?>;"></span><?php echo $alert_tag; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- SECTION 3: OVERDUE TRACKER -->
<div class="section-heading">
    <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
    Overdue Tracker — Strict Monitoring
</div>
<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>Ref / App No</th>
                <th>Client</th>
                <th>Status</th>
                <th class="amount-cell">Pending (₹)</th>
                <th>Due Date</th>
                <th>Days Overdue</th>
                <th>Severity</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($overdue_payments)): ?>
                <tr><td colspan="7" style="text-align: center;">No data available</td></tr>
            <?php else: ?>
                <?php foreach ($overdue_payments as $row): ?>
                    <?php
                    $pending = $row['amount_expected'] - $row['amount_received'];
                    $days_overdue = get_days_overdue($row['expected_payment_date']);
                    $severity = 'MODERATE';
                    $sev_color = '#f59e0b'; // Yellow/Orange
                    if ($days_overdue > 15) {
                        $severity = 'CRITICAL (15+ days)';
                        $sev_color = '#dc3545';
                    } elseif ($days_overdue >= 7) {
                        $severity = 'HIGH (7-15 days)';
                        $sev_color = '#f59e0b';
                    }
                    ?>
                    <tr>
                        <td><?php echo sanitize($row['order_ref']); ?></td>
                        <td><?php echo sanitize(decrypt_data($row['company_name'])); ?></td>
                        <td style="color: #dc3545; font-weight: 600;">Overdue</td>
                        <td class="amount-cell"><?php echo number_format($pending, 0); ?></td>
                        <td><?php echo format_dashboard_date($row['expected_payment_date']); ?></td>
                        <td><?php echo $days_overdue; ?></td>
                        <td style="color: <?php echo $sev_color; ?>; font-weight: 600;">
                            ● <?php echo $severity; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- SECTION 4: RECURRING PAYMENTS WATCH -->
<div class="section-heading">
    <svg viewBox="0 0 24 24"><path d="M12 4V1L8 5l4 4V6c3.31 0 6 2.69 6 6 0 1.01-.25 1.97-.7 2.8l1.46 1.46C19.54 15.03 20 13.57 20 12c0-4.42-3.58-8-8-8zm0 14c-3.31 0-6-2.69-6-6 0-1.01.25-1.97.7-2.8L5.24 7.74C4.46 8.97 4 10.43 4 12c0 4.42 3.58 8 8 8v3l4-4-4-4v3z"/></svg>
    Recurring Payments Watch
</div>
<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>Ref / App No</th>
                <th class="amount-cell">Recurring Amt (₹)</th>
                <th>Frequency</th>
                <th>Plan Valid Till</th>
                <th>Next Due Date</th>
                <th>Active</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($recurring_payments)): ?>
                <tr><td colspan="7" style="text-align: center;">No data available</td></tr>
            <?php else: ?>
                <?php foreach ($recurring_payments as $row): ?>
                    <?php
                    $is_active = $row['status'] == 'Active' ? 'Y' : 'N';
                    $ref_name = mb_strimwidth($row['customer_name'] ?: ('OTT-' . $row['id']), 0, 15, "...");
                    ?>
                    <tr>
                        <td><?php echo sanitize($ref_name); ?></td>
                        <td class="amount-cell"><?php echo number_format($row['amount_monthly'], 0); ?></td>
                        <td><?php echo sanitize($row['payment_frequency']); ?></td>
                        <td><?php echo format_dashboard_date($row['scheme_valid_till']); ?></td>
                        <td><?php echo format_dashboard_date($row['next_renewal_date']); ?></td>
                        <td style="color: <?php echo $is_active == 'Y' ? '#10b981' : '#dc3545'; ?>; font-weight: bold;"><?php echo $is_active; ?></td>
                        <td>
                            <?php if ($row['status'] == 'Active'): ?>
                                <span style="color: #2563eb; font-weight: 600;">● Active</span>
                            <?php else: ?>
                                <span style="color: #dc3545; font-weight: 600;">⊘ <?php echo sanitize($row['status']); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- SECTION 5: DAILY STATUS SUMMARY -->
<div class="section-heading">
    Daily Status Summary — At A Glance
</div>
<div class="stat-grid-5">
    <div class="stat-card" style="border: 1px solid var(--border-color);">
        <span class="stat-value" style="color: #2563eb; font-size: 2.5em;"><?php echo $count_total; ?></span>
        <span class="stat-label">Total Payments</span>
    </div>
    <div class="stat-card" style="border: 1px solid var(--border-color); background: rgba(16, 185, 129, 0.1);">
        <span class="stat-value" style="color: #10b981; font-size: 2.5em;"><?php echo $count_paid; ?></span>
        <span class="stat-label">Paid</span>
    </div>
    <div class="stat-card" style="border: 1px solid var(--border-color);">
        <span class="stat-value" style="color: #f59e0b; font-size: 2.5em;"><?php echo $count_pending; ?></span>
        <span class="stat-label">Pending</span>
    </div>
    <div class="stat-card" style="border: 1px solid var(--border-color);">
        <span class="stat-value" style="color: #dc3545; font-size: 2.5em;"><?php echo $count_overdue; ?></span>
        <span class="stat-label">Overdue</span>
    </div>
    <div class="stat-card" style="border: 1px solid var(--border-color);">
        <span class="stat-value" style="color: #e8a020; font-size: 2.5em;"><?php echo $count_partial; ?></span>
        <span class="stat-label">Partial</span>
    </div>
</div>

<!-- SECTION 6: ALL PAYMENTS -->
<div class="section-heading">
    <svg viewBox="0 0 24 24"><path d="M4 14h4v-4H4v4zm0 5h4v-4H4v4zM4 9h4V5H4v4zm5 5h12v-4H9v4zm0 5h12v-4H9v4zM9 5v4h12V5H9z"/></svg>
    All Payments — Full Reference Table
</div>
<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>Ref / App No</th>
                <th>Pay Status</th>
                <th class="amount-cell">Pending (₹)</th>
                <th class="amount-cell">Cur Due (₹)</th>
                <th>Recv?</th>
                <th class="amount-cell">Total Pend (₹)</th>
                <th>Due Date</th>
                <th>Next Pay Date</th>
                <th>Alert</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($all_payments)): ?>
                <tr><td colspan="9" style="text-align: center;">No data available</td></tr>
            <?php else: ?>
                <?php foreach ($all_payments as $row): ?>
                    <?php
                    $pending = $row['amount_expected'] - $row['amount_received'];
                    $cur_due = $row['amount_expected'];
                    $recv = $row['amount_received'] > 0 ? 'Y' : 'N';
                    
                    $pay_status = 'Pending';
                    $status_color = '#f59e0b';
                    if ($row['amount_received'] >= $row['amount_expected']) {
                        $pay_status = 'Paid';
                        $status_color = '#10b981';
                    } elseif ($row['expected_payment_date'] && $row['expected_payment_date'] < $today) {
                        $pay_status = 'Overdue';
                        $status_color = '#dc3545';
                    } elseif ($row['amount_received'] > 0) {
                        $pay_status = 'Partial';
                        $status_color = '#e8a020';
                    }

                    $days_overdue = get_days_overdue($row['expected_payment_date']);
                    $alert_text = "";
                    $alert_color = "";
                    $alert_icon = ""; // CSS styled

                    if ($pay_status == 'Paid') {
                        $alert_text = "Clear";
                        $alert_color = "#10b981";
                        $alert_icon = "check";
                    } elseif ($pay_status == 'Overdue' && $days_overdue > 7) {
                        $alert_text = "CRITICAL";
                        $alert_color = "#dc3545";
                        $alert_icon = "filled-dot";
                    } elseif ($pay_status == 'Partial') {
                        $alert_text = "Partial";
                        $alert_color = "#e8a020";
                        $alert_icon = "circle";
                    } else {
                        $alert_text = "Follow Up";
                        $alert_color = "#f59e0b";
                        $alert_icon = "circle";
                    }
                    
                    // Next pay date estimate (rule says +30 days if no pattern)
                    $next_pay_date = $row['expected_payment_date'];
                    if ($pay_status == 'Paid' && $row['expected_payment_date']) {
                        $next_pay_date = date('Y-m-d', strtotime($row['expected_payment_date'] . ' +30 days'));
                    }
                    ?>
                    <tr>
                        <td><?php echo sanitize($row['order_ref']); ?></td>
                        <td style="color: <?php echo $status_color; ?>; font-weight: 600;"><?php echo $pay_status; ?></td>
                        <td class="amount-cell"><?php echo number_format($pending, 0); ?></td>
                        <td class="amount-cell"><?php echo number_format($cur_due, 0); ?></td>
                        <td style="color: <?php echo $recv == 'Y' ? '#10b981' : 'gray'; ?>; font-weight: bold;"><?php echo $recv; ?></td>
                        <td class="amount-cell"><?php echo number_format($pending, 0); ?></td>
                        <td><?php echo format_dashboard_date($row['expected_payment_date']); ?></td>
                        <td><?php echo format_dashboard_date($next_pay_date); ?></td>
                        <td style="color: <?php echo $alert_color; ?>; font-weight: 600; display: flex; align-items: center; gap: 5px;">
                            <?php if ($alert_icon == 'check'): ?>
                                <span class="alert-icon-box" style="color: #10b981; border-color: #10b981;">✓</span>
                            <?php elseif ($alert_icon == 'filled-dot'): ?>
                                <span style="font-size: 14px;">●</span>
                            <?php else: ?>
                                <span style="font-size: 14px;">○</span>
                            <?php endif; ?>
                            <?php echo $alert_text; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- FOOTER LINE -->
<div style="font-size: 11px; color: gray; text-align: center; margin-top: 40px; padding-bottom: 20px; border-top: 1px solid var(--border-color); padding-top: 20px;">
    Innoventory Solutions | Dashboard auto-derived from live database | <?php echo date('d-M-Y H:i'); ?>
</div>

<?php require_once '../includes/footer.php'; ?>
