<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $reminder_date = $_POST['reminder_date'] ?? '';
        $reminder_time = $_POST['reminder_time'] ?? '';
        $delivery_type = $_POST['delivery_type'] ?? 'both';
        $recipients = $_POST['recipients'] ?? []; // Array of client, vendor, admin

        if ($order_id <= 0) throw new Exception("Order selection is required.");
        if (empty($title)) throw new Exception("Reminder Title is required.");
        if (empty($reminder_date) || empty($reminder_time)) throw new Exception("Reminder Date & Time are required.");
        if (empty($recipients)) throw new Exception("At least one recipient group must be selected.");

        // Check if order exists
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$order_id]);
        if (!$stmt->fetch()) {
            throw new Exception("Selected order does not exist.");
        }

        $pdo->beginTransaction();

        // 1. Insert Reminder
        $stmt = $pdo->prepare("INSERT INTO reminders (order_id, title, description, reminder_date, reminder_time, delivery_type) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$order_id, $title, $description, $reminder_date, $reminder_time, $delivery_type]);
        $reminder_id = $pdo->lastInsertId();

        // 2. Insert Recipient Configurations
        foreach ($recipients as $r_type) {
            $notif_title = $_POST["notif_title_$r_type"] ?? '';
            $notif_message = $_POST["notif_message_$r_type"] ?? '';
            $email_subject = $_POST["email_subject_$r_type"] ?? '';
            $email_body = $_POST["email_body_$r_type"] ?? '';
            
            // selected emails
            $emails_selected = $_POST["emails_$r_type"] ?? [];
            $selected_emails_str = json_encode($emails_selected);

            $stmt = $pdo->prepare("INSERT INTO reminder_recipient_configs (reminder_id, recipient_type, notification_title, notification_message, email_subject, email_body, selected_emails) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$reminder_id, $r_type, $notif_title, $notif_message, $email_subject, $email_body, $selected_emails_str]);
        }

        // 3. Process Custom File Attachments
        if (isset($_FILES['custom_attachments']) && !empty($_FILES['custom_attachments']['name'][0])) {
            $upload_dir = '../../uploads/reminders/' . $reminder_id . '/';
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
                        // Save relative path
                        $relative_path = 'uploads/reminders/' . $reminder_id . '/' . basename($target_path);
                        $stmt = $pdo->prepare("INSERT INTO reminder_attachments (reminder_id, file_path, original_name, is_template) VALUES (?, ?, ?, 0)");
                        $stmt->execute([$reminder_id, $relative_path, $original_name]);
                    }
                }
            }
        }

        // 4. Process Template File Attachments
        $doc_template_ids = $_POST['doc_template_ids'] ?? [];
        if (!empty($doc_template_ids)) {
            $stmt_tpl = $pdo->prepare("SELECT file_path, original_name FROM document_templates WHERE id = ? AND is_deleted = 0");
            $stmt_ins_att = $pdo->prepare("INSERT INTO reminder_attachments (reminder_id, file_path, original_name, is_template) VALUES (?, ?, ?, 1)");
            foreach ($doc_template_ids as $tpl_id) {
                $stmt_tpl->execute([(int)$tpl_id]);
                $tpl = $stmt_tpl->fetch();
                if ($tpl) {
                    $stmt_ins_att->execute([$reminder_id, $tpl['file_path'], $tpl['original_name']]);
                }
            }
        }

        $pdo->commit();
        set_flash('success', 'Reminder scheduled successfully.');
        redirect('admin/reminders/list.php');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

// Fetch all active orders
$orders_stmt = $pdo->query("SELECT o.id, o.order_ref, o.work_type, c.company_name 
                            FROM orders o 
                            JOIN clients c ON o.client_id = c.id 
                            WHERE o.is_deleted = 0 
                            ORDER BY o.order_ref ASC");
$orders = $orders_stmt->fetchAll();

// Fetch templates
$email_tpls = $pdo->query("SELECT id, name, body FROM email_templates WHERE is_deleted = 0 ORDER BY name ASC")->fetchAll();
$doc_tpls = $pdo->query("SELECT id, name, original_name FROM document_templates WHERE is_deleted = 0 ORDER BY name ASC")->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
    <h1>Create Reminder Alarm</h1>
    <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color); padding: 10px 20px; border-radius: 8px;">Back to List</a>
</div>

<?php if ($error): ?>
    <div style="background-color: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #fca5a5;">
        <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
    </div>
<?php endif; ?>

<form method="POST" action="create.php" enctype="multipart/form-data" id="reminder-form">
    <!-- Step 1: Order Selection -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3>1. Order Selection</h3>
        <div class="form-group" style="position: relative;">
            <label class="form-label">Search & Select Order <span class="text-danger">*</span></label>
            <input type="text" id="order-search-input" class="form-input" placeholder="Type Order Number, Company Name, or Work Type..." autocomplete="off">
            <input type="hidden" name="order_id" id="order_id_hidden" value="">
            
            <div id="order-dropdown-results" class="widget-card" style="display: none; position: absolute; left: 0; right: 0; z-index: 1000; max-height: 250px; overflow-y: auto; margin-top: 5px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.15); padding: 5px;">
                <?php foreach ($orders as $o): 
                    $company = sanitize(decrypt_data($o['company_name']));
                    $display_text = htmlspecialchars($o['order_ref'] . ' - ' . $company . ' - ' . $o['work_type']);
                ?>
                    <div class="order-select-item" data-id="<?php echo $o['id']; ?>" data-text="<?php echo $display_text; ?>" style="padding: 10px 15px; cursor: pointer; border-radius: 6px; transition: background 0.2s;">
                        <?php echo $display_text; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Step 2: Collapsible Order Information Preview -->
    <div class="widget-card" id="order-details-card" style="margin-bottom: 20px; display: none;">
        <div style="display: flex; justify-content: space-between; align-items: center; cursor: pointer;" onclick="toggleOrderPanel()">
            <h3 style="margin: 0;"><i class="fas fa-info-circle"></i> 2. Order Information Preview</h3>
            <button type="button" id="order-panel-toggle-btn" class="link-btn" style="font-size: 14px; font-weight: 600;">[ Collapse ]</button>
        </div>
        <div id="order-details-content" style="margin-top: 15px; border-top: 1px solid var(--border-color); padding-top: 15px;">
            <!-- Loaded dynamically via AJAX -->
        </div>
    </div>

    <!-- Step 3: Reminder Configuration -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3>3. Reminder Configuration</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 20px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Title <span class="text-danger">*</span></label>
                <input type="text" name="title" class="form-input" placeholder="e.g. Follow Up with Vendor" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Date <span class="text-danger">*</span></label>
                <input type="date" name="reminder_date" class="form-input" required value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Reminder Time <span class="text-danger">*</span></label>
                <input type="time" name="reminder_time" class="form-input" required value="<?php echo date('H:i'); ?>">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Reminder Description (Internal instructions)</label>
            <textarea name="description" class="form-input" rows="3" placeholder="Write detailed instructions here..."></textarea>
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Delivery Channel Type <span class="text-danger">*</span></label>
            <div style="display: flex; gap: 20px; margin-top: 5px;">
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="both" checked onchange="updateDeliveryFields()"> Both Email & Notification
                </label>
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="email" onchange="updateDeliveryFields()"> Email Only
                </label>
                <label style="cursor:pointer; display: flex; align-items:center; gap:8px;">
                    <input type="radio" name="delivery_type" value="notification" onchange="updateDeliveryFields()"> Notification Only
                </label>
            </div>
        </div>
    </div>

    <!-- Step 4: Recipient Groups Selection -->
    <div class="widget-card" style="margin-bottom: 20px;">
        <h3>4. Recipient Selection</h3>
        <label class="form-label">Select who should receive this reminder <span class="text-danger">*</span></label>
        <div style="display: flex; gap: 30px; margin-top: 5px;">
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="client" id="rcpt-client" onchange="toggleRecipientCard('client')"> Client
            </label>
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="vendor" id="rcpt-vendor" onchange="toggleRecipientCard('vendor')"> Vendor
            </label>
            <label style="cursor:pointer; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" name="recipients[]" value="admin" id="rcpt-admin" onchange="toggleRecipientCard('admin')"> Admin
            </label>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Client) -->
    <div class="widget-card recipient-card" id="recipient-card-client" style="margin-bottom: 20px; border-left: 4px solid #3b82f6; display: none;">
        <h3 style="color: #3b82f6;">Client Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Client)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_client" class="form-input" placeholder="Client notification title...">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_client" class="form-input" rows="2" placeholder="Client notification message..."></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Client)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_client" id="email_subject_client" class="form-input" placeholder="Client email subject...">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_client" id="email_body_client" class="form-input" rows="4" placeholder="Client email body..."></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Client Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-client" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <span style="color:gray; font-size:13px;">Please select an order first to fetch client email addresses.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Vendor) -->
    <div class="widget-card recipient-card" id="recipient-card-vendor" style="margin-bottom: 20px; border-left: 4px solid #10b981; display: none;">
        <h3 style="color: #10b981;">Vendor Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Vendor)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_vendor" class="form-input" placeholder="Vendor notification title...">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_vendor" class="form-input" rows="2" placeholder="Vendor notification message..."></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Vendor)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_vendor" id="email_subject_vendor" class="form-input" placeholder="Vendor email subject...">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_vendor" id="email_body_vendor" class="form-input" rows="4" placeholder="Vendor email body..."></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Vendor Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-vendor" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <span style="color:gray; font-size:13px;">Please select an order first to fetch vendor email addresses.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 5: Recipient Content Customization Card (Admin) -->
    <div class="widget-card recipient-card" id="recipient-card-admin" style="margin-bottom: 20px; border-left: 4px solid #f59e0b; display: none;">
        <h3 style="color: #f59e0b;">Admin Content Customization</h3>
        <div class="notif-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">🔔 In-App Notification (Admin)</h4>
            <div class="form-group">
                <label class="form-label">Notification Title</label>
                <input type="text" name="notif_title_admin" class="form-input" placeholder="Admin notification title...">
            </div>
            <div class="form-group">
                <label class="form-label">Notification Message</label>
                <textarea name="notif_message_admin" class="form-input" rows="2" placeholder="Admin notification message..."></textarea>
            </div>
        </div>
        <div class="email-fields">
            <h4 style="margin: 15px 0 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">✉ Email Configuration (Admin)</h4>
            <div class="form-group">
                <label class="form-label">Email Subject</label>
                <input type="text" name="email_subject_admin" id="email_subject_admin" class="form-input" placeholder="Admin email subject...">
            </div>
            <div class="form-group">
                <label class="form-label">Email Body</label>
                <textarea name="email_body_admin" id="email_body_admin" class="form-input" rows="4" placeholder="Admin email body..."></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Admin/Sub-Admin Email Addresses <span class="text-danger">*</span></label>
                <div id="emails-list-admin" style="background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 10px; max-height: 150px; overflow-y: auto;">
                    <span style="color:gray; font-size:13px;">Please select an order first to fetch admin email addresses.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 6: Templates & Attachments Integration -->
    <div class="widget-card" style="margin-bottom: 25px;">
        <h3>5. Templates &amp; Attachments</h3>
        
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
            <label class="form-label">Upload Custom Attachments</label>
            <input type="file" name="custom_attachments[]" class="form-input" multiple style="padding: 10px 14px; font-size: 14px;">
            <small style="color: gray; display: block; margin-top: 5px;">You can upload multiple files (PDFs, Images, Word documents, etc.).</small>
        </div>
    </div>

    <!-- Submit Section -->
    <div style="margin-bottom: 30px; display: flex; gap: 12px;">
        <button type="submit" class="btn btn-primary" style="padding: 12px 30px; border-radius: 8px; font-size: 15px;">Schedule Reminder Alarm</button>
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
.order-select-item:hover {
    background-color: var(--primary-blue);
    color: white;
}
</style>

<script>
// Searchable Order Select Logic
const searchInput = document.getElementById('order-search-input');
const resultsDiv = document.getElementById('order-dropdown-results');
const hiddenInput = document.getElementById('order_id_hidden');

searchInput.addEventListener('focus', function() {
    resultsDiv.style.display = 'block';
});

searchInput.addEventListener('input', function() {
    const val = searchInput.value.toLowerCase();
    const items = resultsDiv.getElementsByClassName('order-select-item');
    let hasMatch = false;
    
    for (let item of items) {
        const text = item.getAttribute('data-text').toLowerCase();
        if (text.includes(val)) {
            item.style.display = 'block';
            hasMatch = true;
        } else {
            item.style.display = 'none';
        }
    }
    resultsDiv.style.display = 'block';
});

// Use mousedown on items — fires BEFORE the input's blur event closes the dropdown
resultsDiv.addEventListener('mousedown', function(e) {
    const item = e.target.closest('.order-select-item');
    if (item) {
        e.preventDefault(); // prevent input from losing focus before we read the item
        const id = item.getAttribute('data-id');
        const text = item.getAttribute('data-text');
        hiddenInput.value = id;
        searchInput.value = text;
        resultsDiv.style.display = 'none';
        searchInput.blur();
        loadOrderContext(id);
    }
});

// Close dropdown when clicking anywhere outside the search widget
document.addEventListener('mousedown', function(e) {
    if (e.target !== searchInput && !resultsDiv.contains(e.target)) {
        resultsDiv.style.display = 'none';
    }
});

function loadOrderContext(orderId) {
    // Show order details card
    const card = document.getElementById('order-details-card');
    card.style.display = 'block';
    
    const content = document.getElementById('order-details-content');
    content.innerHTML = '<p style="color: gray;">Loading order information...</p>';
    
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
                    clientList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_client[]" value="${c.email}" ${c.is_primary ? 'checked' : ''}>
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
                    vendorList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_vendor[]" value="${v.email}" ${v.is_primary ? 'checked' : ''}>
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
                    adminList.innerHTML += `
                        <label style="cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="emails_admin[]" value="${a.email}" checked>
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
    
    // Strip HTML tags for clean textarea insertion (or keep if desired, strip tags is cleaner for raw textarea)
    const tempDiv = document.createElement("div");
    tempDiv.innerHTML = bodyTextHTML;
    const bodyClean = tempDiv.textContent || tempDiv.innerText || "";
    
    // Populate
    const subjectInput = document.getElementById('email_subject_' + recipientType);
    const bodyInput = document.getElementById('email_body_' + recipientType);
    const checkbox = document.getElementById('rcpt-' + recipientType);
    
    if (subjectInput && bodyInput) {
        // Automatically check the recipient checkbox if not checked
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
