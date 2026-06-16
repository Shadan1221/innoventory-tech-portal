<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Handle manual trigger execution request
if (isset($_GET['trigger_check'])) {
    trigger_pending_reminders($pdo);
    set_flash('success', 'Trigger check completed successfully. Any due reminders have been processed.');
    redirect('admin/reminders/list.php');
}

// Filters
$search = trim($_GET['search'] ?? '');
$delivery_type = trim($_GET['delivery_type'] ?? '');
$status = trim($_GET['status'] ?? '');

$where_clauses = ['r.is_deleted = 0'];
$params = [];

if ($search !== '') {
    $where_clauses[] = '(r.title LIKE ? OR r.description LIKE ? OR o.order_ref LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($delivery_type !== '') {
    $where_clauses[] = 'r.delivery_type = ?';
    $params[] = $delivery_type;
}

if ($status !== '') {
    if ($status === 'triggered') {
        $where_clauses[] = 'r.is_triggered = 1';
    } elseif ($status === 'pending') {
        $where_clauses[] = 'r.is_triggered = 0';
    }
}

$where_sql = implode(' AND ', $where_clauses);

$query = "SELECT r.*, o.order_ref, o.work_type, c.company_name as customer_name
          FROM reminders r
          JOIN orders o ON r.order_id = o.id
          JOIN clients c ON o.client_id = c.id
          WHERE $where_sql
          ORDER BY r.reminder_date DESC, r.reminder_time DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$reminders = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
    <div>
        <h1 style="margin: 0;">Reminder Management</h1>
        <p style="margin: 5px 0 0; color: gray; font-size: 14px;">Create and monitor scheduled notification/email alarms.</p>
    </div>
    <div style="display: flex; gap: 10px;">
        <a href="list.php?trigger_check=1" class="btn" style="background: #10b981; color: white; text-decoration: none; border-radius: 8px; font-size: 14px; font-weight: 600; padding: 10px 18px; display: inline-flex; align-items: center; gap: 8px;">
            <svg style="width:16px; height:16px; fill:currentColor;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 14.5v-9l6 4.5-6 4.5z"/></svg>
            Run Trigger Check Now
        </a>
        <a href="create.php" class="btn btn-primary" style="text-decoration: none; border-radius: 8px; font-size: 14px; padding: 10px 18px;">+ Add Reminder</a>
    </div>
</div>

<!-- Search & Filters Card -->
<div class="widget-card" style="margin-bottom: 25px;">
    <form method="GET" action="list.php" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: flex-end;">
        <div>
            <label class="form-label">Search Reminders</label>
            <input type="text" name="search" class="form-input" placeholder="Title, desc or order ref..." value="<?php echo htmlspecialchars($search); ?>" style="padding: 10px 14px; font-size: 14px;">
        </div>
        <div>
            <label class="form-label">Delivery Type</label>
            <select name="delivery_type" class="form-input" style="padding: 10px 14px; font-size: 14px;">
                <option value="">All Types</option>
                <option value="email" <?php echo $delivery_type === 'email' ? 'selected' : ''; ?>>Email Only</option>
                <option value="notification" <?php echo $delivery_type === 'notification' ? 'selected' : ''; ?>>Notification Only</option>
                <option value="both" <?php echo $delivery_type === 'both' ? 'selected' : ''; ?>>Email + Notification</option>
            </select>
        </div>
        <div>
            <label class="form-label">Trigger Status</label>
            <select name="status" class="form-input" style="padding: 10px 14px; font-size: 14px;">
                <option value="">All Statuses</option>
                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending (Scheduled)</option>
                <option value="triggered" <?php echo $status === 'triggered' ? 'selected' : ''; ?>>Triggered (Sent)</option>
            </select>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1; padding: 10px; font-size: 14px; border-radius: 8px;">Filter</button>
            <a href="list.php" class="btn" style="padding: 10px; font-size: 14px; border-radius: 8px; background: var(--bg-color); color: var(--text-color); border: 1px solid var(--border-color); text-decoration: none; text-align: center;">Reset</a>
        </div>
    </form>
</div>

<!-- Listing Table -->
<div class="widget-card">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Reminder Details</th>
                    <th>Related Order</th>
                    <th>Scheduled Alarm</th>
                    <th>Delivery Type</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reminders)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 30px; color: gray;">No reminders found matching the criteria.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reminders as $r): 
                        $status_text = $r['is_triggered'] ? 'Triggered' : 'Pending';
                        $status_bg = $r['is_triggered'] ? '#d1fae5' : '#fef3c7';
                        $status_color = $r['is_triggered'] ? '#065f46' : '#d97706';
                        
                        $delivery_label = '';
                        if ($r['delivery_type'] === 'email') $delivery_label = '✉ Email Only';
                        elseif ($r['delivery_type'] === 'notification') $delivery_label = '🔔 Notification Only';
                        else $delivery_label = '✉ + 🔔 Both';
                    ?>
                        <tr>
                            <td>
                                <div style="font-weight: 600; font-size: 14px; color: var(--text-color);"><?php echo htmlspecialchars($r['title']); ?></div>
                                <div style="font-size: 12px; color: gray; max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 3px;">
                                    <?php echo htmlspecialchars($r['description']); ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 500; font-size: 13px; color: var(--text-color);"><?php echo htmlspecialchars($r['order_ref']); ?></div>
                                <div style="font-size: 11px; color: gray;"><?php echo sanitize(decrypt_data($r['customer_name'])) . ' (' . $r['work_type'] . ')'; ?></div>
                            </td>
                            <td>
                                <div style="font-weight: 500; font-size: 13px;"><?php echo date('d-M-Y', strtotime($r['reminder_date'])); ?></div>
                                <div style="font-size: 11px; color: gray;"><?php echo date('h:i A', strtotime($r['reminder_time'])); ?></div>
                            </td>
                            <td style="font-size: 13px; font-weight: 500;"><?php echo $delivery_label; ?></td>
                            <td>
                                <span style="background: <?php echo $status_bg; ?>; color: <?php echo $status_color; ?>; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; display: inline-block;">
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: inline-flex; gap: 8px;">
                                    <a href="view.php?id=<?php echo $r['id']; ?>" class="link-btn" style="font-size: 13px;">View Details</a>
                                    <?php if (!$r['is_triggered']): ?>
                                        <a href="edit.php?id=<?php echo $r['id']; ?>" class="link-btn" style="font-size: 13px; color: #d97706;">Edit</a>
                                    <?php endif; ?>
                                    <a href="delete.php?id=<?php echo $r['id']; ?>" class="link-btn" style="font-size: 13px; color: #ef4444;" onclick="return confirm('Are you sure you want to delete this reminder?');">Delete</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
