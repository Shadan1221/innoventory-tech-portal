<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/reminders/list.php');

// Fetch reminder
$stmt = $pdo->prepare("SELECT r.*, o.order_ref, o.work_type, c.company_name as customer_name
                       FROM reminders r
                       JOIN orders o ON r.order_id = o.id
                       JOIN clients c ON o.client_id = c.id
                       WHERE r.id = ? AND r.is_deleted = 0");
$stmt->execute([$id]);
$reminder = $stmt->fetch();

if (!$reminder) {
    set_flash('error', 'Reminder not found.');
    redirect('admin/reminders/list.php');
}

// Fetch recipient configs
$stmt = $pdo->prepare("SELECT * FROM reminder_recipient_configs WHERE reminder_id = ?");
$stmt->execute([$id]);
$configs = $stmt->fetchAll();

// Fetch attachments
$stmt = $pdo->prepare("SELECT * FROM reminder_attachments WHERE reminder_id = ?");
$stmt->execute([$id]);
$attachments = $stmt->fetchAll();

// Fetch matching dispatched notifications (if triggered)
$notifications = [];
if ($reminder['is_triggered']) {
    $notif_titles = [];
    foreach ($configs as $cfg) {
        if (!empty($cfg['notification_title'])) {
            $notif_titles[] = $cfg['notification_title'];
        }
    }
    
    if (!empty($notif_titles)) {
        $placeholders = implode(',', array_fill(0, count($notif_titles), '?'));
        $stmt_notifs = $pdo->prepare("SELECT n.*, u.username, u.role 
                                      FROM notifications n 
                                      JOIN users u ON n.user_id = u.id 
                                      WHERE n.order_ref = ? AND n.title IN ($placeholders) 
                                      ORDER BY n.created_at DESC");
        $stmt_notifs->execute(array_merge([$reminder['order_ref']], $notif_titles));
        $notifications = $stmt_notifs->fetchAll();
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
    <div>
        <h1 style="margin: 0;">Reminder Inspector</h1>
        <p style="margin: 5px 0 0; color: gray; font-size: 14px;">Audit and review reminder parameters, recipients, and status logs.</p>
    </div>
    <div style="display: flex; gap: 10px;">
        <?php if (!$reminder['is_triggered']): ?>
            <a href="edit.php?id=<?php echo $id; ?>" class="btn" style="background: #d97706; color: white; text-decoration: none; border-radius: 8px; font-size: 14px; font-weight: 600; padding: 10px 18px;">Edit Reminder</a>
        <?php endif; ?>
        <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color); padding: 10px 18px; border-radius: 8px;">Back to List</a>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; align-items: start;">
    <div>
        <!-- Reminder Core Card -->
        <div class="widget-card" style="margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <h3 style="margin: 0; color: var(--primary-blue);"><?php echo htmlspecialchars($reminder['title']); ?></h3>
                <?php 
                    $status_text = $reminder['is_triggered'] ? 'Triggered (Sent)' : 'Pending (Scheduled)';
                    $status_bg = $reminder['is_triggered'] ? '#d1fae5' : '#fef3c7';
                    $status_color = $reminder['is_triggered'] ? '#065f46' : '#d97706';
                ?>
                <span style="background: <?php echo $status_bg; ?>; color: <?php echo $status_color; ?>; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                    <?php echo $status_text; ?>
                </span>
            </div>
            
            <p><strong>Internal Description:</strong></p>
            <div style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 14px; color: var(--text-color); white-space: pre-wrap; line-height: 1.5; margin-bottom: 15px;">
                <?php echo $reminder['description'] ? htmlspecialchars($reminder['description']) : '<span style="color:gray; font-style:italic;">No description provided.</span>'; ?>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;">
                <p><strong>Scheduled Date:</strong><br><?php echo date('d-M-Y', strtotime($reminder['reminder_date'])); ?></p>
                <p><strong>Scheduled Time:</strong><br><?php echo date('h:i A', strtotime($reminder['reminder_time'])); ?></p>
                <p><strong>Delivery Channel:</strong><br>
                    <?php 
                        if ($reminder['delivery_type'] === 'email') echo '✉ Email Only';
                        elseif ($reminder['delivery_type'] === 'notification') echo '🔔 Notification Only';
                        else echo '✉ + 🔔 Email and Notification';
                    ?>
                </p>
            </div>
        </div>

        <!-- Recipient Cards -->
        <?php foreach ($configs as $cfg): 
            $card_border = '#3b82f6';
            if ($cfg['recipient_type'] === 'vendor') $card_border = '#10b981';
            if ($cfg['recipient_type'] === 'admin') $card_border = '#f59e0b';
        ?>
            <div class="widget-card" style="margin-bottom: 20px; border-left: 4px solid <?php echo $card_border; ?>;">
                <h3 style="margin-top: 0; color: <?php echo $card_border; ?>;"><?php echo ucfirst($cfg['recipient_type']); ?> Delivery Settings</h3>
                
                <?php if ($reminder['delivery_type'] !== 'email'): ?>
                    <h4 style="margin: 15px 0 8px; color: var(--text-color); font-size: 14px;">🔔 Notification Payload</h4>
                    <p style="margin: 4px 0; font-size: 13px;"><strong>Title:</strong> <?php echo htmlspecialchars($cfg['notification_title'] ?: 'N/A'); ?></p>
                    <div style="background: var(--bg-color); padding: 10px; border-radius: 6px; border: 1px solid var(--border-color); font-size: 13px; color: var(--text-color); white-space: pre-wrap; margin-top: 5px;">
                        <?php echo htmlspecialchars($cfg['notification_message'] ?: 'N/A'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($reminder['delivery_type'] !== 'notification'): ?>
                    <h4 style="margin: 15px 0 8px; color: var(--text-color); font-size: 14px; border-top: 1px solid var(--border-color); padding-top: 10px;">✉ Email Payload</h4>
                    <p style="margin: 4px 0; font-size: 13px;"><strong>Subject:</strong> <?php echo htmlspecialchars($cfg['email_subject'] ?: 'N/A'); ?></p>
                    <div style="background: var(--bg-color); padding: 10px; border-radius: 6px; border: 1px solid var(--border-color); font-size: 13px; color: var(--text-color); white-space: pre-wrap; margin-top: 5px;">
                        <?php echo htmlspecialchars($cfg['email_body'] ?: 'N/A'); ?>
                    </div>
                    
                    <h4 style="margin: 15px 0 8px; color: var(--text-color); font-size: 14px;">Target Recipient Emails</h4>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <?php 
                            $emails = json_decode($cfg['selected_emails'] ?? '[]', true);
                            if (empty($emails)): 
                                echo '<span style="color:gray; font-size:12px;">No email addresses selected.</span>';
                            else:
                                foreach ($emails as $email):
                        ?>
                                    <span style="background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 4px; padding: 4px 10px; font-size: 12px; color: var(--text-color);">
                                        <?php echo htmlspecialchars($email); ?>
                                    </span>
                        <?php 
                                endforeach;
                            endif; 
                        ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div>
        <!-- Collapsible Order Context Card -->
        <div class="widget-card" id="order-details-card" style="margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; cursor: pointer;" onclick="toggleOrderPanel()">
                <h3 style="margin: 0; font-size: 15px;"><i class="fas fa-info-circle"></i> Related Order Context</h3>
                <button type="button" id="order-panel-toggle-btn" class="link-btn" style="font-size: 12px; font-weight: 600;">[ Collapse ]</button>
            </div>
            <div id="order-details-content" style="margin-top: 15px; border-top: 1px solid var(--border-color); padding-top: 15px;">
                <!-- Loaded dynamically via JS -->
            </div>
        </div>

        <!-- Attachments Card -->
        <div class="widget-card" style="margin-bottom: 20px;">
            <h3 style="margin-top: 0; font-size: 15px;">Reminder Attachments</h3>
            <?php if (empty($attachments)): ?>
                <p style="color: gray; font-size: 13px;">No files attached to this reminder.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($attachments as $att): ?>
                        <a href="<?php echo asset($att['file_path']); ?>" target="_blank" style="display: flex; align-items: center; gap: 8px; background: var(--bg-color); border: 1px solid var(--border-color); padding: 8px 12px; border-radius: 8px; text-decoration: none; color: var(--text-color); font-size: 13px; font-weight: 500; transition: background 0.2s;">
                            <svg style="width:16px; height:16px; fill:currentColor;" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
                            <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1;" title="<?php echo htmlspecialchars($att['original_name']); ?>">
                                <?php echo htmlspecialchars($att['original_name']); ?>
                            </span>
                            <?php if ($att['is_template']): ?>
                                <span style="font-size: 9px; background: var(--border-color); border-radius: 4px; padding: 2px 4px; color: gray;">Template</span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Trigger Logs Card -->
        <div class="widget-card">
            <h3 style="margin-top: 0; font-size: 15px;">Notification Log</h3>
            <?php if (!$reminder['is_triggered']): ?>
                <p style="color: gray; font-size: 13px;">Reminder is not triggered yet. Log will generate once dispatched.</p>
            <?php elseif (empty($notifications)): ?>
                <p style="color: gray; font-size: 13px;">No in-app notifications generated (e.g. Email Only selected).</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 10px; max-height: 250px; overflow-y: auto;">
                    <?php foreach ($notifications as $n): ?>
                        <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-bottom: 8px; font-size: 12px;">
                            <div style="display: flex; justify-content: space-between; font-weight: 600; color: var(--text-color);">
                                <span><?php echo htmlspecialchars($n['username']); ?> (<?php echo ucfirst($n['role']); ?>)</span>
                                <span style="color: <?php echo $n['is_read'] ? '#10b981' : '#f59e0b'; ?>; font-weight: bold;">
                                    <?php echo $n['is_read'] ? 'Read' : 'Unread'; ?>
                                </span>
                            </div>
                            <div style="color: gray; font-size: 11px; margin-top: 2px;"><?php echo date('d-M-Y H:i', strtotime($n['created_at'])); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    loadOrderContext(<?php echo $reminder['order_id']; ?>);
});

function loadOrderContext(orderId) {
    const content = document.getElementById('order-details-content');
    content.innerHTML = '<p style="color: gray;">Loading order information...</p>';
    
    fetch('get_order_details.php?id=' + orderId)
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            content.innerHTML = data.html;
        } else {
            content.innerHTML = '<p style="color: red;">Error: ' + data.error + '</p>';
        }
    });
}

function toggleOrderPanel() {
    const content = document.getElementById('order-details-content');
    const btn = document.getElementById('order-panel-toggle-btn');
    if (content.style.display === 'none') {
        content.style.display = 'block';
        btn.textContent = '[ Collapse ]';
    } else {
        content.style.display = 'none';
        btn.textContent = '[ Expand ]';
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>
