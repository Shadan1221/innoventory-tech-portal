<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ensure_users_password_change_column($pdo);
        ensure_system_schema($pdo);
        $pdo->beginTransaction();

        // 0. CHECK FOR SERVER LIMITS (Fix for "Username is required" bug when uploading large files)
        if (empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
            $max_size = ini_get('post_max_size');
            throw new Exception("The uploaded files are too large for the server (Total size exceeds $max_size). Please compress your files or upload smaller ones.");
        }

        // Clean duplicate check
        $email_to_check = normalize_email_value($_POST['emails'][0] ?? '');
        $phone_to_check = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones'] ?? [])[0] ?? '';

        if (!empty($email_to_check)) {
            $stmt = $pdo->prepare("SELECT id FROM client_emails WHERE (email = ? OR email = ?) AND is_deleted = 0");
            $stmt->execute([$email_to_check, encrypt_data($email_to_check)]);
            if ($stmt->fetch()) {
                throw new Exception("Email $email_to_check already registered to another client.");
            }
        }
        if (!empty($phone_to_check)) {
            $stmt = $pdo->prepare("SELECT id FROM client_phones WHERE phone = ? AND is_deleted = 0");
            $stmt->execute([encrypt_data($phone_to_check)]);
            if ($stmt->fetch()) {
                throw new Exception("Phone $phone_to_check already registered to another client.");
            }
        }

        // 1. Create User
        $username = isset($_POST['username']) ? sanitize($_POST['username']) : '';
        if (empty($username)) throw new Exception("Username is required.");
        
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            throw new Exception("Username '$username' is already taken.");
        }
        
        $plain_password = generate_random_password();
        $password_hash = password_hash($plain_password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, password_change_required, is_deleted) VALUES (?, ?, 'client', 1, 0)");
        $stmt->execute([$username, $password_hash]);
        $user_id = $pdo->lastInsertId();

        // 2. Create Client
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

        $stmt = $pdo->prepare("INSERT INTO clients (user_id, onboarding_date, company_type, title, company_name, friendly_name, company_address, postal_address, city, state, country, pin_code, gst_number, dpiit_registered, dpiit_valid_till, notes, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $onboarding_date, $company_type, $title, $company_name, $friendly_name, $company_address, $postal_address, $city, $state, $country, $pin_code, $gst_number, $dpiit_registered, $dpiit_valid_till, $notes, $description]);
        $client_id = $pdo->lastInsertId();

        // 2.5 Logo upload (optional)
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $logo_paths = get_structured_upload_paths('client', (int)$user_id, 'logos');
            $logo_dir = $logo_paths['absolute_dir'];
            $logo_db_base = $logo_paths['relative_dir'];
            $logo_name = build_unique_filename($logo_dir, $_FILES['company_logo']['name']);
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $logo_dir . $logo_name)) {
                $logo_db_path = $logo_db_base . $logo_name;
                $pdo->prepare("UPDATE clients SET logo_path = ? WHERE id = ?")->execute([$logo_db_path, $client_id]);
            }
        }

        // 3. Insert Emails
        if (isset($_POST['emails'])) {
            $stmt = $pdo->prepare("INSERT INTO client_emails (client_id, email, is_primary) VALUES (?, ?, ?)");
            foreach ($_POST['emails'] as $index => $email) {
                $email = normalize_email_value($email);
                if (!empty($email)) {
                    $stmt->execute([$client_id, $email, ($index === 0 ? 1 : 0)]);
                }
            }
        }

        // 4. Insert Phones (with validation)
        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones']);
            $stmt = $pdo->prepare("INSERT INTO client_phones (client_id, phone) VALUES (?, ?)");
            foreach ($processed_phones as $phone) {
                $stmt->execute([$client_id, encrypt_data($phone)]);
            }
        }

        // 5. Insert PoCs (with validation)
        if (isset($_POST['pocs'])) {
            $stmt = $pdo->prepare("INSERT INTO client_contacts (client_id, name, phone, email) VALUES (?, ?, ?, ?)");
            foreach ($_POST['pocs'] as $i => $poc) {
                if (!empty($poc['name'])) {
                    $poc_phone_code = $_POST['poc_phone_codes'][$i] ?? '';
                    $poc_phone_num = $poc['phone'] ?? '';
                    $full_poc_phone = $poc_phone_code . $poc_phone_num;
                    
                    $stmt->execute([$client_id, encrypt_data($poc['name']), encrypt_data($full_poc_phone), encrypt_data($poc['email'])]);
                }
            }
        }

        // 6. Handle File Uploads
        $upload_paths = get_structured_upload_paths('client', (int)$user_id, 'documents');
        $upload_dir = $upload_paths['absolute_dir'];
        $db_base_path = $upload_paths['relative_dir'];
        
        $file_types_map = [
            'tds_file' => 'TDS File',
            'gst_file' => 'GST File',
            'nda' => 'NDA',
            'agreement' => 'Agreement',
            'quotation' => 'Quotation',
            'pan_card' => 'PAN Card',
            'udhyam_reg' => 'Udhyam Registration',
            'poa_patent' => 'POA-Patent',
            'poa_trademark' => 'POA-Trademark',
            'poa_design' => 'POA-Design',
            'others' => 'Others'
        ];
        
        foreach ($file_types_map as $input_name => $pretty_type) {
            if (isset($_FILES[$input_name]) && !empty($_FILES[$input_name]['name'][0])) {
                foreach ($_FILES[$input_name]['name'] as $i => $name) {
                    if ($_FILES[$input_name]['error'][$i] === 0) {
                        $tmp_name = $_FILES[$input_name]['tmp_name'][$i];
                        $filename = build_unique_filename($upload_dir, $name);
                        $target_path = $upload_dir . $filename;
                        
                        if (move_uploaded_file($tmp_name, $target_path)) {
                            $db_path = $db_base_path . $filename;
                            $stmt = $pdo->prepare("INSERT INTO client_files (client_id, file_type, file_path, original_name) VALUES (?, ?, ?, ?)");
                            $stmt->execute([$client_id, $pretty_type, $db_path, $name]);
                        }
                    }
                }
            }
        }

        $pdo->commit();
        
        // 7. Send Welcome Email
        $mail_sent = false;
        if (isset($_POST['emails'][0]) && !empty($_POST['emails'][0])) {
            $primary_email = normalize_email_value($_POST['emails'][0]);
            $subject = "Welcome to Innoventory Solutions - Your Account is Ready";
            $login_link = BASE_URL . '/index.php';
            $message = "
                <h2>Welcome to Innoventory Solutions</h2>
                <p>Your account has been created successfully. Below are your login credentials:</p>
                <p><strong>Username:</strong> $username</p>
                <p><strong>Password:</strong> $plain_password</p>
                <p>Please login here: <a href='$login_link'>$login_link</a></p>
                <p><strong>IMPORTANT:</strong> For security reasons, you are required to change your password immediately upon your first login.</p>
                <p>Best Regards,<br>Innoventory Solutions Team</p>
            ";
            $mail_sent = send_email($primary_email, $subject, $message);
        }

        if ($mail_sent) {
            $msg = 'The details and credentials have been sent to your mail ' . htmlspecialchars($primary_email) . ' please check your mail.';
        } else {
            $msg = 'Client onboarded successfully, but the email could not be sent. Username: ' . htmlspecialchars($username) . ' / Password: ' . htmlspecialchars($plain_password);
        }
        set_flash('success', $msg);
        redirect('admin/clients/list.php?onboarded=1&msg=' . urlencode($msg));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Client Creation Error: " . $e->getMessage());
        $error = $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<h1>Create New Client</h1>

<?php if ($success): ?>
    <div class="alert alert-success" style="background-color: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $success; ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form action="create.php" method="POST" enctype="multipart/form-data" id="clientForm">
    <div class="widget-card">
        <h3>Basic Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required value="<?php echo htmlspecialchars($_POST['onboarding_date'] ?? date('Y-m-d')); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Type of Company *</label>
                <select name="company_type" id="company_type" class="form-input" required>
                    <option value="" disabled <?php echo !isset($_POST['company_type']) ? 'selected' : ''; ?>>Select</option>
                    <?php foreach (['Startup', 'DPIIT', 'MSME', 'Small Entity', 'Large Entity', 'Individual', 'Foreign Company', 'Foreign MSME'] as $type): ?>
                        <option value="<?php echo $type; ?>" <?php echo ($_POST['company_type'] ?? '') == $type ? 'selected' : ''; ?>><?php echo $type; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="title_group" style="display: none;">
                <label class="form-label">Title *</label>
                <select name="title" id="title" class="form-input">
                    <option value="" disabled <?php echo !isset($_POST['title']) ? 'selected' : ''; ?>>Select</option>
                    <?php foreach (['Mr.', 'Mrs.', 'Ms.', 'Miss.'] as $titleOption): ?>
                        <option value="<?php echo $titleOption; ?>" <?php echo ($_POST['title'] ?? '') == $titleOption ? 'selected' : ''; ?>><?php echo $titleOption; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Company / Individual Name *</label>
                <input type="text" name="company_name" class="form-input" required value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Friendly Name</label>
                <input type="text" name="friendly_name" class="form-input" placeholder="Short / display name" value="<?php echo htmlspecialchars($_POST['friendly_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Company Logo</label>
                <input type="file" name="company_logo" class="form-input" accept="image/*">
            </div>
            <div class="form-group">
                <label class="form-label">Username (Provide a valid email Id) *</label>
                <input type="text" name="username" id="username" class="form-input" required placeholder="Enter username" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Company Address *</label>
            <textarea name="company_address" class="form-input" required rows="3"><?php echo htmlspecialchars($_POST['company_address'] ?? ''); ?></textarea>
        </div>

        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label">Postal Address (Optional)</label>
            <textarea name="postal_address" class="form-input" rows="3" placeholder="Enter postal address if different from company address"><?php echo htmlspecialchars($_POST['postal_address'] ?? ''); ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Notes (Optional)</label>
                <textarea name="notes" class="form-input" rows="3" placeholder="Additional notes about the client..."><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Description (Optional)</label>
                <textarea name="description" class="form-input" rows="3" placeholder="Brief description..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
            </div>
        </div>

        <?php echo render_location_selects($_POST['country'] ?? '', $_POST['state'] ?? '', $_POST['city'] ?? ''); ?>

        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">PIN Code</label>
                <input type="text" name="pin_code" class="form-input" maxlength="20" value="<?php echo htmlspecialchars($_POST['pin_code'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">GST Number</label>
                <input type="text" name="gst_number" class="form-input" value="<?php echo htmlspecialchars($_POST['gst_number'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">DPIIT Registered? *</label>
                <select name="dpiit_registered" class="form-input" required id="dpiit_toggle">
                    <option value="" disabled <?php echo !isset($_POST['dpiit_registered']) ? 'selected' : ''; ?>>Select</option>
                    <option value="No" <?php echo ($_POST['dpiit_registered'] ?? '') == 'No' ? 'selected' : ''; ?>>No</option>
                    <option value="Yes" <?php echo ($_POST['dpiit_registered'] ?? '') == 'Yes' ? 'selected' : ''; ?>>Yes</option>
                </select>
            </div>
        </div>

        <div id="dpiit_fields" class="hidden">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div class="form-group">
                    <label class="form-label">DPIIT Valid Till *</label>
                    <input type="date" name="dpiit_valid_till" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">DPIIT Certificate *</label>
                    <input type="file" name="dpiit_certificate" class="form-input" accept=".pdf,image/*">
                </div>
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Company Contacts</h3>
        <div id="email_container">
            <div class="form-group">
                <label class="form-label">Company Email IDs *</label>
                <?php if (isset($_POST['emails'])): ?>
                    <?php foreach ($_POST['emails'] as $i => $email): ?>
                        <div style="display: flex; gap: 10px; margin-bottom: 5px;">
                            <input type="email" name="emails[]" class="form-input" required value="<?php echo htmlspecialchars($email); ?>">
                            <button type="button" class="btn btn-secondary <?php echo $i === 0 ? 'add-email' : 'remove-field'; ?>"><?php echo $i === 0 ? '+' : '-'; ?></button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 5px;">
                        <input type="email" name="emails[]" class="form-input email-unique-check" required 
                               pattern="[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}" 
                               title="Please enter a valid email address">
                        <button type="button" class="btn btn-secondary add-email">+</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div id="phone_container">
            <div class="form-group">
                <label class="form-label">Company Phone Numbers *</label>
                <?php if (isset($_POST['phones'])): ?>
                    <?php foreach ($_POST['phones'] as $i => $phone): ?>
                        <?php echo render_phone_input('phones[]', $phone, true); ?>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-secondary add-phone">+</button>
                <?php else: ?>
                    <?php echo render_phone_input('phones[]', '', true); ?>
                    <button type="button" class="btn btn-secondary add-phone">+</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Points of Contact (PoC)</h3>
        <div id="poc_container">
            <?php 
            $pocs = $_POST['pocs'] ?? [['name' => '', 'phone' => '', 'email' => '']];
            foreach ($pocs as $i => $poc): 
            ?>
                <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 15px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">Name</label>
                            <input type="text" name="pocs[<?php echo $i; ?>][name]" class="form-input" value="<?php echo htmlspecialchars($poc['name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone</label>
                            <?php 
                                // For PoC, we need a special way to handle the name since it's nested
                                // I'll just manually render it here to ensure the name logic works with pocs[i][phone]
                                $current_poc_full_phone = ($_POST['poc_phone_codes'][$i] ?? '') . ($poc['phone'] ?? '');
                                echo render_phone_input_nested("pocs[$i][phone]", "poc_phone_codes[$i]", $current_poc_full_phone);
                            ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="pocs[<?php echo $i; ?>][email]" class="form-input" value="<?php echo htmlspecialchars($poc['email'] ?? ''); ?>">
                        </div>
                    </div>
                    <?php if ($i > 0): ?>
                        <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px;">Remove PoC</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-secondary add-poc">Add Another PoC</button>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>File Uploads</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">TDS File</label>
                <input type="file" name="tds_file[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">GST File</label>
                <input type="file" name="gst_file[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">NDA *</label>
                <input type="file" name="nda[]" class="form-input" required multiple>
            </div>
            <div class="form-group">
                <label class="form-label">Agreement *</label>
                <input type="file" name="agreement[]" class="form-input" required multiple>
            </div>
            <div class="form-group">
                <label class="form-label">Quotation *</label>
                <input type="file" name="quotation[]" class="form-input" required multiple>
            </div>
            <div class="form-group">
                <label class="form-label">PAN Card *</label>
                <input type="file" name="pan_card[]" class="form-input" required multiple>
            </div>
            <div class="form-group">
                <label class="form-label">Udhyam Registration</label>
                <input type="file" name="udhyam_reg[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">POA-Patent</label>
                <input type="file" name="poa_patent[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">POA-Trademark</label>
                <input type="file" name="poa_trademark[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">POA-Design</label>
                <input type="file" name="poa_design[]" class="form-input" multiple>
            </div>
            <div class="form-group">
                <label class="form-label">Others</label>
                <input type="file" name="others[]" class="form-input" multiple>
            </div>
        </div>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 15px 40px;">Onboard Client</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // DPIIT Toggle
    const dpiitToggle = document.getElementById('dpiit_toggle');
    const dpiitFields = document.getElementById('dpiit_fields');
    function updateDpiit() {
        if (dpiitToggle.value === 'Yes') {
            dpiitFields.classList.remove('hidden');
            dpiitFields.querySelectorAll('input').forEach(i => i.required = true);
        } else {
            dpiitFields.classList.add('hidden');
            dpiitFields.querySelectorAll('input').forEach(i => i.required = false);
        }
    }
    dpiitToggle.addEventListener('change', updateDpiit);
    updateDpiit(); // Initial check

    // Company Type Toggle for Title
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

    // Add Dynamic Fields
    function addField(containerId, html) {
        const container = document.getElementById(containerId);
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div);
    }

    document.querySelector('.add-email').addEventListener('click', () => {
        addField('email_container', `<div style="display: flex; gap: 10px; margin-bottom: 5px;"><input type="email" name="emails[]" class="form-input" required><button type="button" class="btn btn-secondary remove-field">-</button></div>`);
    });

    document.querySelector('.add-phone').addEventListener('click', (e) => {
        const btn = e.target;
        const html = `<?php echo str_replace(["\n", "\r"], '', render_phone_input('phones[]', '', true)); ?>`;
        const div = document.createElement('div');
        div.style.display = 'flex';
        div.style.gap = '10px';
        div.innerHTML = html + `<button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button>`;
        btn.parentNode.insertBefore(div, btn);
    });

    let pocCount = <?php echo count($pocs); ?>;
    document.querySelector('.add-poc').addEventListener('click', () => {
        const html = `
            <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 15px; border-radius: 4px;">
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
                        <input type="email" name="pocs[${pocCount}][email]" class="form-input">
                    </div>
                </div>
                <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px;">Remove PoC</button>
            </div>
        `.replace(/placeholder/g, pocCount);
        addField('poc_container', html);
        pocCount++;
    });

    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-field')) {
            e.target.closest('.poc-entry') ? e.target.closest('.poc-entry').remove() : e.target.closest('div').remove();
        }
    });

    // Uniqueness Checks
    function checkUniqueness(input, fieldType) {
        let value = input.value;
        if (fieldType === 'phone') {
            const wrapper = input.closest('div');
            const codeSelect = wrapper ? wrapper.querySelector('select[name$="phone_codes[]"]') || wrapper.querySelector('select[name^="poc_phone_codes"]') : null;
            const code = codeSelect ? codeSelect.value : '';
            value = (code + (input.value || '')).trim();
        }
        if (!value) {
            const feedback = input.parentNode.querySelector('.uniqueness-feedback');
            if (feedback) feedback.innerHTML = '';
            return;
        }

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
        
        const endpoint = fieldType === 'email' ? 'check-email.php' : 'check-phone.php';
        fetch(`${endpoint}?${fieldType}=${encodeURIComponent(value)}&type=client`)
            .then(r => r.json())
            .then(data => {
                if (data.exists) {
                    feedback.innerHTML = '<span style="color:red;">✗ Already registered</span>';
                    input.setCustomValidity('This ' + fieldType + ' is already in use.');
                } else {
                    feedback.innerHTML = '<span style="color:green;">✓ Available</span>';
                    input.setCustomValidity('');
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
