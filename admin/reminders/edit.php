<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/reminders/list.php');

$stmt = $pdo->prepare("SELECT * FROM reminders WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$reminder = $stmt->fetch();

if (!$reminder) {
    set_flash('error', 'Reminder not found.');
    redirect('admin/reminders/list.php');
}

if ($reminder['is_triggered']) {
    set_flash('error', 'Cannot edit a reminder that has already been triggered.');
    redirect('admin/reminders/list.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $reminder_date = $_POST['reminder_date'] ?? '';
        $reminder_time = $_POST['reminder_time'] ?? '';
        $delivery_type = $_POST['delivery_type'] ?? 'both';
        $recipients = $_POST['recipients'] ?? []; // Array of client, vendor, admin

        if (empty($title)) throw new Exception("Reminder Title is required.");
        if (empty($reminder_date) || empty($reminder_time)) throw new Exception("Reminder Date & Time are required.");
        if (empty($recipients)) throw new Exception("At least one recipient group must be selected.");

        $pdo->beginTransaction();

        // 1. Update Reminder
        $stmt = $pdo->prepare("UPDATE reminders SET title = ?, description = ?, reminder_date = ?, reminder_time = ?, delivery_type = ? WHERE id = ?");
        $stmt->execute([$title, $description, $reminder_date, $reminder_time, $delivery_type, $id]);

        // 2. Delete Existing Recipient Configurations
        $stmt = $pdo->prepare("DELETE FROM reminder_recipient_configs WHERE reminder_id = ?");
        $stmt->execute([$id]);

        // 3. Re-insert Recipient Configurations
        foreach ($recipients as $r_type) {
            $notif_title = $_POST["notif_title_$r_type"] ?? '';
            $notif_message = $_POST["notif_message_$r_type"] ?? '';
            $email_subject = $_POST["email_subject_$r_type"] ?? '';
            $email_body = $_POST["email_body_$r_type"] ?? '';
            
            // selected emails
            $emails_selected = $_POST["emails_$r_type"] ?? [];
            $selected_emails_str = json_encode($emails_selected);

            $stmt = $pdo->prepare("INSERT INTO reminder_recipient_configs (reminder_id, recipient_type, notification_title, notification_message, email_subject, email_body, selected_emails) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$id, $r_type, $notif_title, $notif_message, $email_subject, $email_body, $selected_emails_str]);
        }

        // 4. Handle Deleting Selected Attachments
        $delete_attachment_ids = $_POST['delete_attachment_ids'] ?? [];
        if (!empty($delete_attachment_ids)) {
            $stmt_del = $pdo->prepare("SELECT file_path FROM reminder_attachments WHERE id = ?");
            $stmt_del_row = $pdo->prepare("DELETE FROM reminder_attachments WHERE id = ?");
            foreach ($delete_attachment_ids as $att_id) {
                $stmt_del->execute([(int)$att_id]);
                $att_file = $stmt_del->fetchColumn();
                if ($att_file && file_exists('../../' . $att_file)) {
                    @unlink('../../' . $att_file);
                }
                $stmt_del_row->execute([(int)$att_id]);
            }
        }

        // 5. Process Custom File Attachments
        if (isset($_FILES['custom_attachments']) && !empty($_FILES['custom_attachments']['name'][0])) {
            $upload_dir = '../../uploads/reminders/' . $id . '/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $files_count = count($_FILES['custom_attachments']['name']);
            for ($i = 0; $i < $files_count; $i++) {
                if ($_FILES['custom_attachments']['error'][$i] === UPLOAD_ERR_OK) {
                    $original_name = $_FILES['custom_attachments']['name'][$i];
                    $sanitized_name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $original_name);
                    $target_path = $upload_dir . time() . '_' . $sanitized_name;
                    
                    if (move_uploaded_file($_FILES['custom_attachments']['tmp_name'][$i], $target_path)) {
                        $relative_path = 'uploads/reminders/' . $id . '/' . basename($target_path);
                        $stmt = $pdo->prepare("INSERT INTO reminder_attachments (reminder_id, file_path, original_name, is_template) VALUES (?, ?, ?, 0)");
                        $stmt->execute([$id, $relative_path, $original_name]);
                    }
                }
            }
        }

        // 6. Process Template File Attachments
        $doc_template_ids = $_POST['doc_template_ids'] ?? [];
        if (!empty($doc_template_ids)) {
            $stmt_tpl = $pdo->prepare("SELECT file_path, original_name FROM document_templates WHERE id = ? AND is_deleted = 0");
            $stmt_ins_att = $pdo->prepare("INSERT INTO reminder_attachments (reminder_id, file_path, original_name, is_template) VALUES (?, ?, ?, 1)");
            foreach ($doc_template_ids as $tpl_id) {
                $stmt_tpl->execute([(int)$tpl_id]);
                $tpl = $stmt_tpl->fetch();
                if ($tpl) {
                    // Check if already attached to prevent duplicates
                    $stmt_chk = $pdo->prepare("SELECT COUNT(*) FROM reminder_attachments WHERE reminder_id = ? AND file_path = ?");
                    $stmt_chk->execute([$id, $tpl['file_path']]);
                    if ($stmt_chk->fetchColumn() == 0) {
                        $stmt_ins_att->execute([$id, $tpl['file_path'], $tpl['original_name']]);
                    }
                }
            }
        }

        $pdo->commit();
        set_flash('success', 'Reminder updated successfully.');
        redirect('admin/reminders/list.php');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

// Fetch current recipient configs
$stmt = $pdo->prepare("SELECT * FROM reminder_recipient_configs WHERE reminder_id = ?");
$stmt->execute([$id]);
$configs_rows = $stmt->fetchAll();
$configs = [];
foreach ($configs_rows as $row) {
    $configs[$row['recipient_type']] = $row;
}

// Fetch current attachments
$stmt = $pdo->prepare("SELECT * FROM reminder_attachments WHERE reminder_id = ?");
$stmt->execute([$id]);
$attachments = $stmt->fetchAll();

// Fetch templates
$email_tpls = $pdo->query("SELECT id, name, body FROM email_templates WHERE is_deleted = 0 ORDER BY name ASC")->fetchAll();
$doc_tpls = $pdo->query("SELECT id, name, original_name FROM document_templates WHERE is_deleted = 0 ORDER BY name ASC")->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Edit Reminder Alarm</h1>
    <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color); padding: 10px 20px; border-radius: 8px;">Back to List</a>
</div>

<?php if ($error): ?>
    <div style="background-color: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #fca5a5;">
        <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
    </div>
<?php endif; ?>

<form method="POST" action="edit.php?id=<?php echo $id; ?>" enctype="multipart/form-data" id="reminder-form">
    <!-- Step 2: Collapsible Order Information Preview -->
    <div class="widget-card" id="order-details-card" style="margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; cursor: pointer;" onclick="toggleOrderPanel()">
            <h3 style="margin: 0;"><i class="fas fa-info-circle"></i> 1. Selected Order Context</h3>
            <button type="button" id="order-panel-toggle-btn" class="link-btn" style="font-size: 14px; font-weight: 600;">[ Collapse ]</button>
        </div>
        <div id="order-details-content" style="margin-top: 15px; border-top: 1px solid var(--border-color); padding-top: 15px;">
            <!-- Loaded dynamically via AJAX -->
        </div>
    </div>

    <!-- Step 3: Reminder Configuration -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3>2. Reminder Configuration</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 20px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Title <span class="text-danger">*</span></label>
                <input type="text" name="title" class="form-input" placeholder="e.g. Follow Up with Vendor" required value="<?php echo htmlspecialchars($reminder['title']); ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Date <span class="text-danger">*</span></label>
                <input type="date" name="reminder_date" class="form-input" required value="<?php echo htmlspecialchars($reminder['reminder_date']); ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Time <span class="text-danger">*</span></label>
                <input type="time" name="reminder_time" class="form-input" required value="<?php echo htmlspecialchars(date('H:i', strtotime($reminder['reminder_time']))); ?>">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Reminder Description (Internal instructions)</label>
            <textarea name="description" class="form-input" rows="3" placeholder="Write detailed instructions here..."><?php echo htmlspecialchars($reminder['description']); ?></textarea>
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Delivery Channel Type <span class="text-danger">*</span></label>
            <div style="display: flex; gap: 20px; margin-top: 5px;">
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="both" <?php echo $reminder['delivery_type'] === 'both' ? 'checked' : ''; ?> onchange="updateDeliveryFields()"> Both Email & Notification
                </label>
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="email" <?php echo $reminder['delivery_type'] === 'email' ? 'checked' : ''; ?> onchange="updateDeliveryFields()"> Email Only
                </label>
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="notification" <?php echo $reminder['delivery_type'] === 'notification' ? 'checked' : ''; ?> onchange="updateDeliveryFields()"> Notification Only
                </label>
            </div>
        </div>
    </div>

    <!-- Step 4: Recipient Groups Selection -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3>3. Recipient Selection</h3>
        <label class="form-label">Select who should receive this reminder <span class="text-danger">*</span></label>
        <div style="display: flex; gap: 30px; margin-top: 5px;">
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="client" id="rcpt-client" <?php echo isset($configs['client']) ? 'checked' : ''; ?> onchange="toggleRecipientCard('client')"> Client
            </label>
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="vendor" id="rcpt-vendor" <?php echo isset($configs['vendor']) ? 'checked' : ''; ?> onchange="toggleRecipientCard('vendor')"> Vendor
            </label>
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="admin" id="rcpt-admin" <?php echo isset($configs['admin']) ? 'checked' : ''; ?> onchange="toggleRecipientCard('admin')"> Admin
            </label>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Client) -->
    <div class="widget-card recipient-card" id="recipient-card-client" style="margin-bottom: 20px; border-left: 4px solid #3b82f6; display: <?php echo isset($configs['client']) ? 'block' : 'none'; ?>;">
        <h3 style="color: #3b82f6;">Client Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Client)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_client" class="form-input" placeholder="Client notification title..." value="<?php echo htmlspecialchars($configs['client']['notification_title'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_client" class="form-input" rows="2" placeholder="Client notification message..."><?php echo htmlspecialchars($configs['client']['notification_message'] ?? ''); ?></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Client)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_client" id="email_subject_client" class="form-input" placeholder="Client email subject..." value="<?php echo htmlspecialchars($configs['client']['email_subject'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_client" id="email_body_client" class="form-input" rows="4" placeholder="Client email body..."><?php echo htmlspecialchars($configs['client']['email_body'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Client Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-client" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <!-- Filled dynamically via JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Vendor) -->
    <div class="widget-card recipient-card" id="recipient-card-vendor" style="margin-bottom: 20px; border-left: 4px solid #10b981; display: <?php echo isset($configs['vendor']) ? 'block' : 'none'; ?>;">
        <h3 style="color: #10b981;">Vendor Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Vendor)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_vendor" class="form-input" placeholder="Vendor notification title..." value="<?php echo htmlspecialchars($configs['vendor']['notification_title'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_vendor" class="form-input" rows="2" placeholder="Vendor notification message..."><?php echo htmlspecialchars($configs['vendor']['notification_message'] ?? ''); ?></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Vendor)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_vendor" id="email_subject_vendor" class="form-input" placeholder="Vendor email subject..." value="<?php echo htmlspecialchars($configs['vendor']['email_subject'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_vendor" id="email_body_vendor" class="form-input" rows="4" placeholder="Vendor email body..."><?php echo htmlspecialchars($configs['vendor']['email_body'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Vendor Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-vendor" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <!-- Filled dynamically via JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Admin) -->
    <div class="widget-card recipient-card" id="recipient-card-admin" style="margin-bottom: 20px; border-left: 4px solid #f59e0b; display: <?php echo isset($configs['admin']) ? 'block' : 'none'; ?>;">
        <h3 style="color: #f59e0b;">Admin Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Admin)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_admin" class="form-input" placeholder="Admin notification title..." value="<?php echo htmlspecialchars($configs['admin']['notification_title'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_admin" class="form-input" rows="2" placeholder="Admin notification message..."><?php echo htmlspecialchars($configs['admin']['notification_message'] ?? ''); ?></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Admin)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_admin" id="email_subject_admin" class="form-input" placeholder="Admin email subject..." value="<?php echo htmlspecialchars($configs['admin']['email_subject'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_admin" id="email_body_admin" class="form-input" rows="4" placeholder="Admin email body..."><?php echo htmlspecialchars($configs['admin']['email_body'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Admin/Sub-Admin Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-admin" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <!-- Filled dynamically via JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Step 6: Templates & Attachments Integration -->
    <div class="widget-card" style="margin-bottom: 25px;">
        <h3>4. Templates &amp; Attachments</h3>
        
        <!-- Current Attachments -->
        <?php if (!empty($attachments)): ?>
            <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 15px; margin-bottom: 15px;">
                <label class="form-label">Current Attachments (Check to Delete)</label>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($attachments as $att): ?>
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px; background: #fff5f5; border: 1px solid #fed7d7; padding: 6px 12px; border-radius: 6px; width: fit-content; color: #c53030;">
                            <input type="checkbox" name="delete_attachment_ids[]" value="<?php echo $att['id']; ?>">
                            Delete: <?php echo htmlspecialchars($att['original_name']); ?> <?php echo $att['is_template'] ? '<span style="font-size:10px; color:gray;">(Template doc)</span>' : ''; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Email Template Selection -->
        <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 15px; margin-bottom: 15px;">
            <label class="form-label">Optional: Insert Existing Email Template</label>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <select id="email-template-select" class="form-input" style="flex: 1; min-width: 200px;">
                    <option value="">-- Choose Template --</option>
                    <?php foreach ($email_tpls as $t): ?>
                        <option value="<?php echo $t['id']; ?>" data-body="<?php echo htmlspecialchars($t['body']); ?>"><?php echo htmlspecialchars($t['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="applyEmailTemplate('client')" class="btn" style="padding: 10px 15px; font-size: 13px; background: #3b82f6; color: white; border: none; border-radius: 8px; cursor: pointer;">Apply to Client</button>
                <button type="button" onclick="applyEmailTemplate('vendor')" class="btn" style="padding: 10px 15px; font-size: 13px; background: #10b981; color: white; border: none; border-radius: 8px; cursor: pointer;">Apply to Vendor</button>
                <button type="button" onclick="applyEmailTemplate('admin')" class="btn" style="padding: 10px 15px; font-size: 13px; background: #f59e0b; color: white; border: none; border-radius: 8px; cursor: pointer;">Apply to Admin</button>
            </div>
        </div>

        <!-- Document Template Selection -->
        <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 15px; margin-bottom: 15px;">
            <label class="form-label">Optional: Attach Existing Document Templates</label>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 10px; max-height: 120px; overflow-y: auto; background: var(--bg-color); padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                <?php if (empty($doc_tpls)): ?>
                    <span style="color: gray; font-size: 13px;">No document templates available.</span>
                <?php else: ?>
                    <?php foreach ($doc_tpls as $t): ?>
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="doc_template_ids[]" value="<?php echo $t['id']; ?>">
                            <?php echo htmlspecialchars($t['name']); ?> <span style="color: gray; font-size: 11px;">(<?php echo htmlspecialchars($t['original_name']); ?>)</span>
                        </label>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Custom Uploads -->
        <div>
            <label class="form-label">Upload Additional Custom Attachments</label>
            <input type="file" name="custom_attachments[]" class="form-input" multiple style="padding: 10px 14px; font-size: 14px;">
            <small style="color: gray; display: block; margin-top: 5px;">You can upload multiple files (PDFs, Images, Word documents, etc.).</small>
        </div>
    </div>

    <!-- Submit Section -->
    <div style="margin-bottom: 30px; display: flex; gap: 12px;">
        <button type="submit" class="btn btn-primary" style="padding: 12px 30px; border-radius: 8px; font-size: 15px;">Update Scheduled Reminder</button>
        <a href="list.php" class="btn" style="padding: 12px 30px; border-radius: 8px; background: var(--bg-color); color: var(--text-color); border: 1px solid var(--border-color); text-decoration: none; text-align: center; font-size: 15px;">Cancel</a>
    </div>
</form>

<style>
.recipient-card h3 {
    margin-top: 0;
    margin-bottom: 15px;
    font-size: 16px;
    font-weight: 700;
}
</style>

<script>
// Load Order Context immediately on page load
document.addEventListener('DOMContentLoaded', function() {
    loadOrderContext(<?php echo $reminder['order_id']; ?>);
});

function loadOrderContext(orderId) {
    const content = document.getElementById('order-details-content');
    content.innerHTML = '<p style="color: gray;">Loading order information...</p>';
    
    // Existing checked emails from database configs
    const clientSavedEmails = <?php echo json_encode(json_decode($configs['client']['selected_emails'] ?? '[]', true)); ?>;
    const vendorSavedEmails = <?php echo json_encode(json_decode($configs['vendor']['selected_emails'] ?? '[]', true)); ?>;
    const adminSavedEmails = <?php echo json_encode(json_decode($configs['admin']['selected_emails'] ?? '[]', true)); ?>;

    fetch('get_order_details.php?id=' + orderId)
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            content.innerHTML = data.html;
            
            // Populate Client emails
            const clientList = document.getElementById('emails-list-client');
            if (data.client_emails.length === 0) {
                clientList.innerHTML = '<span style="color:gray; font-size:13px;">No emails found for this client.</span>';
            } else {
                clientList.innerHTML = '';
                data.client_emails.forEach(c => {
                    const checked = clientSavedEmails.includes(c.email) ? 'checked' : '';
                    clientList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_client[]" value="${c.email}" ${checked}>
                            ${c.email} ${c.is_primary ? '<strong style="color: var(--primary-blue);">(Primary)</strong>' : ''}
                        </label>
                    `;
                });
            }

            // Populate Vendor emails
            const vendorList = document.getElementById('emails-list-vendor');
            if (data.vendor_emails.length === 0) {
                vendorList.innerHTML = '<span style="color:gray; font-size:13px;">No emails found for this vendor (or vendor not assigned).</span>';
            } else {
                vendorList.innerHTML = '';
                data.vendor_emails.forEach(v => {
                    const checked = vendorSavedEmails.includes(v.email) ? 'checked' : '';
                    vendorList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_vendor[]" value="${v.email}" ${checked}>
                            ${v.email} ${v.is_primary ? '<strong style="color: #10b981;">(Primary)</strong>' : ''}
                        </label>
                    `;
                });
            }

            // Populate Admin emails
            const adminList = document.getElementById('emails-list-admin');
            if (data.admin_emails.length === 0) {
                adminList.innerHTML = '<span style="color:gray; font-size:13px;">No admin emails resolved.</span>';
            } else {
                adminList.innerHTML = '';
                data.admin_emails.forEach(a => {
                    const checked = adminSavedEmails.length === 0 || adminSavedEmails.includes(a.email) ? 'checked' : '';
                    adminList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_admin[]" value="${a.email}" ${checked}>
                            ${a.email} <span style="color: gray; font-size:11px;">(${a.role}${a.name ? ' - ' + a.name : ''})</span>
                        </label>
                    `;
                });
            }
        } else {
            content.innerHTML = '<p style="color: red;">Error: ' + data.error + '</p>';
        }
    });
}

// Collapsible Panel Toggling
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

// Recipient Card Visibilities
function toggleRecipientCard(type) {
    const card = document.getElementById('recipient-card-' + type);
    const checkbox = document.getElementById('rcpt-' + type);
    
    if (checkbox.checked) {
        card.style.display = 'block';
    } else {
        card.style.display = 'none';
    }
}

// Delivery Field Visibilities based on selected Delivery Type (Email / Notif / Both)
function updateDeliveryFields() {
    const deliveryType = document.querySelector('input[name="delivery_type"]:checked').value;
    
    const notifFields = document.querySelectorAll('.notif-fields');
    const emailFields = document.querySelectorAll('.email-fields');
    
    if (deliveryType === 'email') {
        notifFields.forEach(f => f.style.display = 'none');
        emailFields.forEach(f => f.style.display = 'block');
    } else if (deliveryType === 'notification') {
        notifFields.forEach(f => f.style.display = 'block');
        emailFields.forEach(f => f.style.display = 'none');
    } else {
        notifFields.forEach(f => f.style.display = 'block');
        emailFields.forEach(f => f.style.display = 'block');
    }
}

// Apply Selected Email Template
function applyEmailTemplate(recipientType) {
    const select = document.getElementById('email-template-select');
    const selectedOption = select.options[select.selectedIndex];
    
    if (!selectedOption || select.value === '') {
        alert('Please choose an email template first.');
        return;
    }
    
    const name = selectedOption.text;
    const bodyTextHTML = selectedOption.getAttribute('data-body');
    
    const tempDiv = document.createElement("div");
    tempDiv.innerHTML = bodyTextHTML;
    const bodyClean = tempDiv.textContent || tempDiv.innerText || "";
    
    const subjectInput = document.getElementById('email_subject_' + recipientType);
    const bodyInput = document.getElementById('email_body_' + recipientType);
    const checkbox = document.getElementById('rcpt-' + recipientType);
    
    if (subjectInput && bodyInput) {
        if (checkbox && !checkbox.checked) {
            checkbox.checked = true;
            toggleRecipientCard(recipientType);
        }
        
        subjectInput.value = name;
        bodyInput.value = bodyClean;
    }
}

// Initial Run
updateDeliveryFields();
</script>

<?php require_once '../../includes/footer.php'; ?>
