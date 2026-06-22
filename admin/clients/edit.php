<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) redirect('admin/clients/list.php');

$success = '';
$error = '';

/**
 * Server-side Uniqueness check helper
 */
function check_uniqueness_client_edit($pdo, $emails, $phones, $exclude_id) {
    // Check Emails
    if (!empty($emails)) {
        $stmt = $pdo->prepare("SELECT id FROM client_emails WHERE (email = ? OR email = ?) AND client_id != ? AND is_deleted = 0");
        foreach ($emails as $email) {
            $email = normalize_email_value($email);
            if (empty($email)) continue;
            $stmt->execute([$email, encrypt_data($email), $exclude_id]);
            if ($stmt->fetch()) return "Email '$email' is already registered to another client.";
        }
    }
    // Check Phones
    if (!empty($phones)) {
        $stmt = $pdo->prepare("SELECT id FROM client_phones WHERE phone = ? AND client_id != ? AND is_deleted = 0");
        foreach ($phones as $phone) {
            if (empty($phone)) continue;
            $stmt->execute([encrypt_data($phone), $exclude_id]);
            if ($stmt->fetch()) return "Phone number '$phone' is already registered to another client.";
        }
    }
    return null;
}

// Get Client Data
$stmt = $pdo->prepare("SELECT c.*, u.username FROM clients c JOIN users u ON c.user_id = u.id WHERE c.id = ? AND c.is_deleted = 0");
$stmt->execute([$id]);
$client = $stmt->fetch();
if (!$client) redirect('admin/clients/list.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ensure_system_schema($pdo);
        $pdo->beginTransaction();

        // 0. CHECK FOR SERVER LIMITS (Fix for data loss when uploading large files)
        if (empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
            $max_size = ini_get('post_max_size');
            throw new Exception("The uploaded files are too large for the server (Total size exceeds $max_size). Please compress your files or upload smaller ones.");
        }

        $emails_to_check = $_POST['emails'] ?? [];
        $phones_to_check = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones'] ?? []);
        
        $unique_error = check_uniqueness_client_edit($pdo, $emails_to_check, $phones_to_check, $id);
        if ($unique_error) throw new Exception($unique_error);

        // Update User
        $username = sanitize($_POST['username']);
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET username = ?, password_hash = ? WHERE id = ?");
            $stmt->execute([$username, $password, $client['user_id']]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$username, $client['user_id']]);
        }

        // Update Client
        $onboarding_date = $_POST['onboarding_date'];
        $company_type = $_POST['company_type'];
        $title = ($company_type === 'Individual' && isset($_POST['title'])) ? $_POST['title'] : null;
        $company_name = encrypt_data($_POST['company_name']);
        $friendly_name = !empty($_POST['friendly_name']) ? sanitize($_POST['friendly_name']) : null;
        $company_address = encrypt_data($_POST['company_address']);
        $postal_address = !empty($_POST['postal_address']) ? encrypt_data($_POST['postal_address']) : null;
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        $pin_code = !empty($_POST['pin_code']) ? sanitize($_POST['pin_code']) : null;
        $gst_number = sanitize($_POST['gst_number']);
        $dpiit_registered = $_POST['dpiit_registered'];
        $dpiit_valid_till = !empty($_POST['dpiit_valid_till']) ? $_POST['dpiit_valid_till'] : null;
        $notes = !empty($_POST['notes']) ? sanitize($_POST['notes']) : null;
        $description = !empty($_POST['description']) ? sanitize($_POST['description']) : null;

        $stmt = $pdo->prepare("UPDATE clients SET onboarding_date = ?, company_type = ?, title = ?, company_name = ?, friendly_name = ?, company_address = ?, postal_address = ?, city = ?, state = ?, country = ?, pin_code = ?, gst_number = ?, dpiit_registered = ?, dpiit_valid_till = ?, notes = ?, description = ? WHERE id = ?");
        $stmt->execute([$onboarding_date, $company_type, $title, $company_name, $friendly_name, $company_address, $postal_address, $city, $state, $country, $pin_code, $gst_number, $dpiit_registered, $dpiit_valid_till, $notes, $description, $id]);

        // Handle logo upload (optional)
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $logo_paths = get_structured_upload_paths('client', (int)$client['user_id'], 'logos');
            $logo_dir = $logo_paths['absolute_dir'];
            $logo_db_base = $logo_paths['relative_dir'];
            $logo_name = build_unique_filename($logo_dir, $_FILES['company_logo']['name']);
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $logo_dir . $logo_name)) {
                $logo_db_path = $logo_db_base . $logo_name;
                $pdo->prepare("UPDATE clients SET logo_path = ? WHERE id = ?")->execute([$logo_db_path, $id]);
            }
        }

        // Update Emails
        $pdo->prepare("UPDATE client_emails SET is_deleted = 1 WHERE client_id = ?")->execute([$id]);
        if (isset($_POST['emails'])) {
            $stmt = $pdo->prepare("INSERT INTO client_emails (client_id, email, is_primary) VALUES (?, ?, ?)");
            foreach ($_POST['emails'] as $index => $email) {
                $email = normalize_email_value($email);
                if (!empty($email)) {
                    $stmt->execute([$id, $email, ($index === 0 ? 1 : 0)]);
                }
            }
        }

        // Update Phones
        $pdo->prepare("UPDATE client_phones SET is_deleted = 1 WHERE client_id = ?")->execute([$id]);
        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones'] ?? []);
            $stmt = $pdo->prepare("INSERT INTO client_phones (client_id, phone) VALUES (?, ?)");
            foreach ($processed_phones as $phone) {
                $stmt->execute([$id, encrypt_data($phone)]);
            }
        }

        // Update PoCs
        $pdo->prepare("UPDATE client_contacts SET is_deleted = 1 WHERE client_id = ?")->execute([$id]);
        if (isset($_POST['pocs'])) {
            $stmt = $pdo->prepare("INSERT INTO client_contacts (client_id, name, phone, email) VALUES (?, ?, ?, ?)");
            foreach ($_POST['pocs'] as $i => $poc) {
                if (!empty($poc['name'])) {
                    $poc_phone_code = $_POST['poc_phone_codes'][$i] ?? '';
                    $poc_phone_num = $poc['phone'] ?? '';
                    $full_poc_phone = $poc_phone_code . $poc_phone_num;
                    $stmt->execute([$id, encrypt_data($poc['name']), encrypt_data($full_poc_phone), encrypt_data($poc['email'])]);
                }
            }
        }

        $pdo->commit();
        set_flash('success', 'Client updated successfully.');
        redirect('admin/clients/view.php?id=' . $id);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Client Update Error: " . $e->getMessage());
        $error = $e->getMessage();
    }
}

// Fetch current related data
$stmt = $pdo->prepare("SELECT * FROM client_emails WHERE client_id = ? AND is_deleted = 0"); $stmt->execute([$id]); $emails = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM client_phones WHERE client_id = ? AND is_deleted = 0"); $stmt->execute([$id]); $phones = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM client_contacts WHERE client_id = ? AND is_deleted = 0"); $stmt->execute([$id]); $pocs = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Edit Client: <?php echo sanitize(decrypt_data($client['company_name'])); ?></h1>
    <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Cancel</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="edit.php?id=<?php echo $id; ?>" method="POST" enctype="multipart/form-data" id="clientForm">
    <div class="widget-card">
        <h3>Basic Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required value="<?php echo $client['onboarding_date']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Type of Company *</label>
                <select name="company_type" id="company_type" class="form-input" required>
                    <option value="" disabled>Select</option>
                    <?php foreach (['Startup', 'DPIIT', 'MSME', 'Small Entity', 'Large Entity', 'Individual', 'Foreign Company', 'Foreign MSME'] as $type): ?>
                        <option value="<?php echo $type; ?>" <?php echo $client['company_type'] === $type ? 'selected' : ''; ?>><?php echo $type; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="title_group" style="display: <?php echo $client['company_type'] === 'Individual' ? 'block' : 'none'; ?>;">
                <label class="form-label">Title *</label>
                <select name="title" id="title" class="form-input">
                    <option value="" disabled <?php echo empty($client['title']) ? 'selected' : ''; ?>>Select</option>
                    <?php foreach (['Mr.', 'Mrs.', 'Ms.', 'Miss.'] as $titleOption): ?>
                        <option value="<?php echo $titleOption; ?>" <?php echo $client['title'] === $titleOption ? 'selected' : ''; ?>><?php echo $titleOption; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Company / Individual Name *</label>
                <input type="text" name="company_name" class="form-input" required value="<?php echo sanitize(decrypt_data($client['company_name'])); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Friendly Name</label>
                <input type="text" name="friendly_name" class="form-input" placeholder="Short / display name" value="<?php echo htmlspecialchars($client['friendly_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Company Logo</label>
                <?php if (!empty($client['logo_path'])): ?>
                    <div style="margin-bottom: 6px;"><img src="<?php echo asset($client['logo_path']); ?>" style="max-height:60px; border:1px solid var(--border-color); border-radius:6px;"></div>
                <?php endif; ?>
                <input type="file" name="company_logo" class="form-input" accept="image/*">
            </div>
            <div class="form-group">
                <label class="form-label">Username (Provide a valid email Id) *</label>
                <input type="text" name="username" class="form-input" required value="<?php echo $client['username']; ?>">
                <small style="display: block; margin-top: 5px; color: #64748b; font-size: 13px;">
                    <em>Note: If credentials are reset, an auto-generated password is sent to the company email ID provided above.</em>
                </small>
            </div>
            <div class="form-group">
                <label class="form-label">Password (Leave blank to keep current)</label>
                <input type="text" name="password" class="form-input">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Company Address *</label>
            <textarea name="company_address" class="form-input" required rows="3"><?php echo sanitize(decrypt_data($client['company_address'])); ?></textarea>
        </div>

        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label">Postal Address (Optional)</label>
            <textarea name="postal_address" class="form-input" rows="3" placeholder="Enter postal address if different from company address"><?php echo isset($client['postal_address']) ? sanitize(decrypt_data($client['postal_address'])) : ''; ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Notes (Optional)</label>
                <textarea name="notes" class="form-input" rows="3" placeholder="Additional notes about the client..."><?php echo htmlspecialchars($client['notes'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Description (Optional)</label>
                <textarea name="description" class="form-input" rows="3" placeholder="Brief description..."><?php echo htmlspecialchars($client['description'] ?? ''); ?></textarea>
            </div>
        </div>

        <?php echo render_location_selects($client['country'], $client['state'], $client['city']); ?>

        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group"><label class="form-label">PIN Code</label><input type="text" name="pin_code" class="form-input" maxlength="20" value="<?php echo htmlspecialchars($client['pin_code'] ?? ''); ?>"></div>
            <div class="form-group"><label class="form-label">GST Number</label><input type="text" name="gst_number" class="form-input" value="<?php echo $client['gst_number']; ?>"></div>
            <div class="form-group">
                <label class="form-label">DPIIT Registered? *</label>
                <select name="dpiit_registered" class="form-input" required id="dpiit_toggle">
                    <option value="" disabled>Select</option>
                    <option value="No" <?php echo $client['dpiit_registered'] === 'No' ? 'selected' : ''; ?>>No</option>
                    <option value="Yes" <?php echo $client['dpiit_registered'] === 'Yes' ? 'selected' : ''; ?>>Yes</option>
                </select>
            </div>
        </div>

        <div id="dpiit_fields" class="<?php echo $client['dpiit_registered'] === 'Yes' ? '' : 'hidden'; ?>">
            <div class="form-group">
                <label class="form-label">DPIIT Valid Till</label>
                <input type="date" name="dpiit_valid_till" class="form-input" value="<?php echo $client['dpiit_valid_till']; ?>">
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Contacts</h3>
        <div id="email_container">
            <label class="form-label">Emails</label>
            <?php if (empty($emails)): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;">
                    <div style="display: flex; gap: 10px;">
                        <input type="email" name="emails[]" class="form-input ajax-check-email" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Please enter a valid email address.">
                        <button type="button" class="btn btn-secondary add-email">+</button>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($emails as $index => $e): ?>
                    <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;">
                        <div style="display: flex; gap: 10px;">
                            <input type="email" name="emails[]" class="form-input ajax-check-email" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Please enter a valid email address." value="<?php echo sanitize(decode_email_value($e['email'])); ?>">
                            <?php if ($index === 0): ?>
                                <button type="button" class="btn btn-secondary add-email">+</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary remove-field">-</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div id="phone_container" style="margin-top: 15px;">
            <label class="form-label">Phones</label>
            <?php foreach ($phones as $i => $p): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;">
                    <div style="display: flex; gap: 10px;">
                        <?php echo render_phone_input('phones[]', decrypt_data($p['phone']), true); ?>
                        <?php if ($i === 0): ?>
                            <button type="button" class="btn btn-secondary add-phone" style="height:38px;">+</button>
                        <?php else: ?>
                            <button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($phones)): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;">
                    <div style="display: flex; gap: 10px;">
                        <?php echo render_phone_input('phones[]', '', true); ?>
                        <button type="button" class="btn btn-secondary add-phone" style="height:38px;">+</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Points of Contact</h3>
        <div id="poc_container">
            <?php foreach ($pocs as $index => $poc): ?>
                <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 10px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
                        <div class="form-group"><label class="form-label">Name</label><input type="text" name="pocs[<?php echo $index; ?>][name]" class="form-input" value="<?php echo decrypt_data($poc['name']); ?>"></div>
                        <div class="form-group"><label class="form-label">Phone</label><?php echo render_phone_input_nested("pocs[$index][phone]", "poc_phone_codes[$index]", decrypt_data($poc['phone'])); ?></div>
                        <div class="form-group"><label class="form-label">Email</label><input type="email" name="pocs[<?php echo $index; ?>][email]" class="form-input" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" value="<?php echo decrypt_data($poc['email']); ?>"></div>
                    </div>
                    <?php if ($index > 0): ?>
                        <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px;">Remove PoC</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (empty($pocs)): ?>
                <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 10px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
                        <div class="form-group"><label class="form-label">Name</label><input type="text" name="pocs[0][name]" class="form-input"></div>
                        <div class="form-group"><label class="form-label">Phone</label><?php echo render_phone_input_nested("pocs[0][phone]", "poc_phone_codes[0]", ""); ?></div>
                        <div class="form-group"><label class="form-label">Email</label><input type="email" name="pocs[0][email]" class="form-input" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$"></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-secondary add-poc">Add Another PoC</button>
    </div>

    <div style="margin-top: 30px; display: flex; justify-content: space-between; align-items: center;">
        <button type="submit" class="btn btn-primary" style="padding: 15px 50px;">Update Client</button>
        <div style="font-size: 12px; color: gray; text-align: right;">
            <strong>Record Audit:</strong><br>
            Created: <?php echo date('d-M-Y H:i', strtotime($client['created_at'])); ?><br>
            Last Updated: <?php echo date('d-M-Y H:i', strtotime($client['updated_at'])); ?>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const clientId = <?php echo $id; ?>;
    const dpiitToggle = document.getElementById('dpiit_toggle');
    const dpiitFields = document.getElementById('dpiit_fields');
    dpiitToggle.addEventListener('change', () => {
        if (dpiitToggle.value === 'Yes') dpiitFields.classList.remove('hidden');
        else dpiitFields.classList.add('hidden');
    });

    const companyTypeSelect = document.getElementById('company_type');
    const titleGroup = document.getElementById('title_group');
    const titleSelect = document.getElementById('title');
    function updateCompanyType() {
        if (companyTypeSelect.value === 'Individual') {
            titleGroup.style.display = 'block';
            titleSelect.required = true;
        } else {
            titleGroup.style.display = 'none';
            titleSelect.required = false;
        }
    }
    companyTypeSelect.addEventListener('change', updateCompanyType);
    updateCompanyType(); // Initial check

    function addField(containerId, html) {
        const container = document.getElementById(containerId);
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div);
    }

    document.querySelector('.add-email').addEventListener('click', () => addField('email_container', '<div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;"><div style="display: flex; gap: 10px;"><input type="email" name="emails[]" class="form-input" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Please enter a valid email address."><button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button></div></div>'));
    
    document.querySelector('.add-phone').addEventListener('click', () => {
        const html = `<?php echo str_replace(["\n", "\r"], '', render_phone_input('phones[]', '', true)); ?>`;
        addField('phone_container', `<div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;"><div style="display: flex; gap: 10px;">${html}<button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button></div></div>`);
    });
    
    let pocCount = <?php echo max(1, count($pocs)); ?>;
    document.querySelector('.add-poc').addEventListener('click', () => {
        const html = `
            <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 10px; border-radius: 4px;">
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
                    <div class="form-group">
                        <label class="form-label">Name</label>
                        <input type="text" name="pocs[${pocCount}][name]" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone</label>
                        <?php echo str_replace(["\n", "\r"], '', render_phone_input_nested("pocs[placeholder][phone]", "poc_phone_codes[placeholder]", "")); ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="pocs[${pocCount}][email]" class="form-input" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$">
                    </div>
                </div>
                <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px;">Remove PoC</button>
            </div>
        `.replace(/placeholder/g, pocCount);
        addField('poc_container', html);
        pocCount++;
    });

    document.addEventListener('click', e => { 
        if (e.target.classList.contains('remove-field')) {
            e.target.closest('.poc-entry') ? e.target.closest('.poc-entry').remove() : e.target.closest('div').parentElement.remove();
        }
    });

    // Uniqueness Checking Logic
    function checkUniqueness(input, fieldType) {
        let value = input.value.trim();
        if (fieldType === 'phone') {
            const wrapper = input.closest('div');
            const codeSelect = wrapper ? wrapper.querySelector('select[name$="phone_codes[]"]') || wrapper.querySelector('select[name^="poc_phone_codes"]') : null;
            const code = codeSelect ? codeSelect.value : '';
            value = (code + value).trim();
        }

        if (!value) {
            const feedback = input.parentNode.querySelector('.uniqueness-feedback');
            if (feedback) feedback.innerHTML = '';
            return;
        }

        const type = fieldType;
        const endpoint = type === 'email' ? 'check-email.php' : 'check-phone.php';
        
        let feedback = input.parentNode.querySelector('.uniqueness-feedback');
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'uniqueness-feedback';
            feedback.style.fontSize = '0.8rem';
            feedback.style.marginTop = '2px';
            feedback.style.display = 'block';
            feedback.style.width = '100%';
            input.parentNode.appendChild(feedback);
        }

        feedback.innerHTML = '<span style="color:gray;">Checking...</span>';
        input.setCustomValidity("");

        fetch(`${endpoint}?${type}=${encodeURIComponent(value)}&type=client&exclude_parent_id=${clientId}`)
            .then(r => r.json())
            .then(data => {
                if (data.exists) {
                    feedback.innerHTML = `<span style="color:red;">✗ Already registered to another client</span>`;
                    input.setCustomValidity(`Duplicate ${type} detected.`);
                } else {
                    feedback.innerHTML = `<span style="color:green;">✓ Unique</span>`;
                    input.setCustomValidity("");
                }
            })
            .catch(() => {
                feedback.innerHTML = '';
            });
    }

    document.addEventListener('blur', function(e) {
        if (e.target.type === 'email') {
            checkUniqueness(e.target, 'email');
        }
        if (e.target.name === 'phones[]' || (e.target.name && e.target.name.includes('[phone]'))) {
            checkUniqueness(e.target, 'phone');
        }
    }, true);
});
</script>

<?php require_once '../../includes/footer.php'; ?>
