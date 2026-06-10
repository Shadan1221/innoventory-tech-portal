<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/header.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM ott_customers WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$sub = $stmt->fetch();

if (!$sub) {
    set_flash('error', 'Plan not found.');
    redirect('admin/ott/index.php');
}

function format_date($date) {
    return $date ? date('d M Y', strtotime($date)) : 'N/A';
}

function format_currency($amount) {
    return OTT_CURRENCY_SYMBOL . ' ' . number_format($amount, 2);
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Subscription Details</h1>
    <a href="index.php" class="btn btn-secondary">Back to List</a>
</div>

<div class="widget-card">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 30px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
        <div>
            <h2 style="margin: 0; color: var(--primary-blue);"><?php echo sanitize($sub['customer_name']); ?></h2>
            <p style="margin: 5px 0 0 0; color: gray; font-size: 1.2em;"><?php echo sanitize($sub['plan_name']); ?></p>
        </div>
        <div style="text-align: right;">
            <span style="display: inline-block; padding: 6px 15px; border-radius: 20px; font-weight: 600; font-size: 14px; 
                <?php 
                switch($sub['status']) {
                    case 'Active': echo "background: #d1fae5; color: #065f46;"; break;
                    case 'Expired': echo "background: #fee2e2; color: #991b1b;"; break;
                    case 'Paused': echo "background: #f3f4f6; color: #374151;"; break;
                    case 'Cancelled': echo "background: #374151; color: #ffffff;"; break;
                }
                ?>">
                <?php echo $sub['status']; ?>
            </span>
            <p style="margin: 10px 0 0 0; font-weight: bold; font-size: 1.5em;"><?php echo format_currency($sub['amount_monthly']); ?> <span style="font-size: 14px; color: gray; font-weight: normal;">/ month</span></p>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px;">
        <div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Payment Frequency</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo $sub['payment_frequency']; ?></p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Started Date</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo format_date($sub['started_at']); ?></p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Next Renewal Date</label>
                <p style="margin: 5px 0; font-weight: 600; color: <?php echo strtotime($sub['next_renewal_date']) <= time() ? '#dc3545' : '#28a745'; ?>;">
                    <?php echo format_date($sub['next_renewal_date']); ?>
                </p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Scheme Valid Till</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo format_date($sub['scheme_valid_till']); ?></p>
            </div>
        </div>
        <div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Auto Renewal</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo $sub['auto_renewal']; ?></p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Reminder Configuration</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo $sub['reminder_days_before']; ?> days before renewal</p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Reminder Status</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo $sub['reminder_status']; ?></p>
            </div>
            <div style="margin-bottom: 20px;">
                <label style="color: gray; font-size: 12px; text-transform: uppercase;">Last Reminder Sent</label>
                <p style="margin: 5px 0; font-weight: 600;"><?php echo format_date($sub['last_reminder_sent_date']); ?></p>
            </div>
        </div>
    </div>

    <div style="margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 20px;">
        <label style="color: gray; font-size: 12px; text-transform: uppercase;">Notes</label>
        <p style="margin: 10px 0; line-height: 1.6;"><?php echo nl2br(sanitize($sub['notes'] ?: 'No notes available.')); ?></p>
    </div>

    <div style="margin-top: 30px; display: flex; gap: 15px; flex-wrap: wrap;">
        <a href="edit.php?id=<?php echo $sub['id']; ?>" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            Edit Plan
        </a>
        
        <form action="action.php" method="POST" onsubmit="return confirm('Send renewal reminder to admin?');">
            <input type="hidden" name="action" value="send_reminder">
            <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
            <button type="submit" class="btn btn-secondary" style="display: flex; align-items: center; gap: 8px; color: #10b981;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                Send Reminder
            </button>
        </form>

        <form action="action.php" method="POST" onsubmit="return confirm('Are you sure you want to deactivate this plan?');">
            <input type="hidden" name="action" value="deactivate">
            <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
            <button type="submit" class="btn btn-secondary" style="display: flex; align-items: center; gap: 8px; color: #6b7280;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect></svg>
                Deactivate Plan
            </button>
        </form>

        <form action="action.php" method="POST" onsubmit="return confirm('This permanently deletes the record and cannot be undone. Are you sure?');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?php echo $sub['id']; ?>">
            <button type="submit" class="btn btn-secondary" style="display: flex; align-items: center; gap: 8px; color: #dc3545;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                Delete Plan
            </button>
        </form>
    </div>

    <div style="margin-top: 30px; font-size: 12px; color: gray; border-top: 1px solid var(--border-color); padding-top: 15px;">
        Created: <?php echo date('d M Y H:i', strtotime($sub['created_at'])); ?> | 
        Last Updated: <?php echo date('d M Y H:i', strtotime($sub['updated_at'])); ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
