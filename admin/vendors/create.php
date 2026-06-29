<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$success = '';
$error = '';

$work_types_list = get_work_types($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("🔵 POST request received for vendor creation");
    try {
        error_log("🔵 Starting vendor creation process...");
        ensure_users_password_change_column($pdo);
        ensure_system_schema($pdo);
        $pdo->beginTransaction();
        error_log("🔵 Transaction started");

        // 0. CHECK FOR SERVER LIMITS (Fix for "Username is required" bug when uploading large files)
        if (empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
            $max_size = ini_get('post_max_size');
            throw new Exception("The uploaded files are too large for the server (Total size exceeds $max_size). Please compress your files or upload smaller ones.");
        }

        $is_draft = isset($_POST['save_draft']) ? 1 : 0;

        // Clean duplicate check
        $email_to_check = normalize_email_value($_POST['emails'][0] ?? '');
        $phone_to_check = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones'] ?? [])[0] ?? '';

        if (!empty($email_to_check)) {
            if (is_email_registered($pdo, $email_to_check)) {
                throw new Exception("Email $email_to_check is already registered in the system.");
            }
        }
        if (!empty($phone_to_check)) {
            if (is_phone_registered($pdo, $phone_to_check)) {
                throw new Exception("Phone $phone_to_check is already registered in the system.");
            }
        }

        // SECTION C - Credentials: Create User
        $username = sanitize($_POST['username'] ?? '');
        if (empty($username)) {
            if ($is_draft) {
                $username = 'draft_vendor_' . uniqid() . '@innoventorysolutions.com';
            } else {
                throw new Exception("Username is required.");
            }
        }
        if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Username must be a valid email ID.");
        }
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            throw new Exception("Username / Email '$username' is already registered to another user.");
        }
        $plain_password = generate_random_password(12);
        $password_hash = password_hash($plain_password, PASSWORD_DEFAULT);
        
        $login_disabled = isset($_POST['login_disabled']) ? 1 : 0;
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, password_change_required, login_disabled) VALUES (?, ?, 'vendor', 1, ?)");
        $stmt->execute([$username, $password_hash, $login_disabled]);
        $user_id = $pdo->lastInsertId();

        // SECTION A - Basic Info: Create Vendor
        $onboarding_date = !empty($_POST['onboarding_date']) ? $_POST['onboarding_date'] : date('Y-m-d');
        $company_type = !empty($_POST['company_type']) ? $_POST['company_type'] : 'Firm';
        
        $raw_company_name = !empty($_POST['company_name']) ? $_POST['company_name'] : ('Draft Vendor ' . date('Y-m-d H:i'));
        $company_name = encrypt_data($raw_company_name);
        
        $friendly_name = sanitize($_POST['friendly_name'] ?? '');
        
        $raw_company_address = !empty($_POST['company_address']) ? $_POST['company_address'] : 'Draft Address';
        $company_address = encrypt_data($raw_company_address);
        
        $city = !empty($_POST['city']) ? sanitize($_POST['city']) : 'Draft City';
        $state = !empty($_POST['state']) ? sanitize($_POST['state']) : 'Draft State';
        $country = !empty($_POST['country']) ? sanitize($_POST['country']) : 'India';
        $pin_code = sanitize($_POST['pin_code'] ?? '');
        $gst_number = sanitize($_POST['gst_number'] ?? '');
        $startup_benefits = !empty($_POST['startup_benefits']) ? $_POST['startup_benefits'] : 'No';
        // Item 15: business / financial details
        $website = sanitize($_POST['website'] ?? '');
        $bank_account_name = sanitize($_POST['bank_account_name'] ?? '');
        $bank_account_number = sanitize($_POST['bank_account_number'] ?? '');
        $bank_ifsc_code = sanitize($_POST['bank_ifsc_code'] ?? '');
        $bank_branch = sanitize($_POST['bank_branch'] ?? '');

        // Concatenate for backward compatibility with bank_details
        $bank_details_parts = [];
        if (!empty($bank_account_name)) $bank_details_parts[] = "Account Name: " . $bank_account_name;
        if (!empty($bank_account_number)) $bank_details_parts[] = "Account Number: " . $bank_account_number;
        if (!empty($bank_ifsc_code)) $bank_details_parts[] = "IFSC Code: " . $bank_ifsc_code;
        if (!empty($bank_branch)) $bank_details_parts[] = "Branch: " . $bank_branch;
        $bank_details = implode("\n", $bank_details_parts);

        $upi_id = sanitize($_POST['upi_id'] ?? '');

        // SECTION D - Work & Benefits
        $work_types = isset($_POST['work_types']) ? json_encode($_POST['work_types']) : json_encode([]);
        $work_types_other = isset($_POST['work_types_other']) ? sanitize($_POST['work_types_other']) : null;
        // Item 3: remember custom "Others" work types for future suggestions
        if (!empty($work_types_other)) {
            foreach (explode(',', $work_types_other) as $other_val) {
                save_custom_suggestion($pdo, 'vendor_work_type', trim($other_val));
            }
        }

        $postal_address = !empty($_POST['postal_address']) ? encrypt_data($_POST['postal_address']) : null;

        $stmt = $pdo->prepare("INSERT INTO vendors (user_id, onboarding_date, company_type, company_name, friendly_name, company_address, postal_address, city, state, country, pin_code, gst_number, startup_benefits, website, bank_details, bank_account_name, bank_account_number, bank_ifsc_code, bank_branch, upi_id, work_types, work_types_other, is_draft) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $onboarding_date, $company_type, $company_name, $friendly_name, $company_address, $postal_address, $city, $state, $country, $pin_code, $gst_number, $startup_benefits, $website, $bank_details, $bank_account_name, $bank_account_number, $bank_ifsc_code, $bank_branch, $upi_id, $work_types, $work_types_other, $is_draft]);
        $vendor_id = $pdo->lastInsertId();

        // Handle UPI QR Code
        if (isset($_FILES['upi_qr']) && $_FILES['upi_qr']['error'] === 0) {
            $qr_upload = get_structured_upload_paths('vendor', (int)$user_id, 'payments');
            $upload_dir = $qr_upload['absolute_dir'];
            $filename = build_unique_filename($upload_dir, $_FILES['upi_qr']['name'], 'upi_qr_');
            if (move_uploaded_file($_FILES['upi_qr']['tmp_name'], $upload_dir . $filename)) {
                $upi_qr_path = $qr_upload['relative_dir'] . $filename;
                $stmt = $pdo->prepare("UPDATE vendors SET upi_qr_path = ? WHERE id = ?");
                $stmt->execute([$upi_qr_path, $vendor_id]);
            }
        }

        // Handle Company Logo
        $logo_path = null;
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $logo_upload = get_structured_upload_paths('vendor', (int)$user_id, 'logos');
            $upload_dir = $logo_upload['absolute_dir'];
            
            $filename = build_unique_filename($upload_dir, $_FILES['company_logo']['name'], 'logo_');
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $upload_dir . $filename)) {
                $logo_path = $logo_upload['relative_dir'] . $filename;
                $stmt = $pdo->prepare("UPDATE vendors SET logo_path = ? WHERE id = ?");
                $stmt->execute([$logo_path, $vendor_id]);
            }
        }

        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones']);
            $stmt = $pdo->prepare("INSERT INTO vendor_phones (vendor_id, phone) VALUES (?, ?)");
            foreach ($processed_phones as $phone) {
                $stmt->execute([$vendor_id, encrypt_data($phone)]);
            }
        }
        
        if (isset($_POST['emails'])) {
            $otp_emails = $_POST['otp_emails'] ?? [];
            $stmt = $pdo->prepare("INSERT INTO vendor_emails (vendor_id, email, is_primary, is_otp) VALUES (?, ?, ?, ?)");
            foreach ($_POST['emails'] as $index => $email) {
                $email = normalize_email_value($email);
                if (!empty($email)) {
                    $is_primary = ($index === 0) ? 1 : 0;
                    $is_otp = in_array($index, $otp_emails) ? 1 : 0;
                    if ($is_primary) $is_otp = 1; // Primary always gets OTP
                    $stmt->execute([$vendor_id, $email, $is_primary, $is_otp]);
                }
            }
        }

        // SECTION B - Points of Contact: Create PoCs
        if (isset($_POST['pocs'])) {
            $stmt = $pdo->prepare("INSERT INTO vendor_contacts (vendor_id, name, phone, email, area_of_expertise) VALUES (?, ?, ?, ?, ?)");
            foreach ($_POST['pocs'] as $i => $poc) {
                if (!empty($poc['name'])) {
                    $poc_phone_code = $_POST['poc_phone_codes'][$i] ?? '';
                    $poc_phone_num = $poc['phone'] ?? '';
                    $full_poc_phone = $poc_phone_code . $poc_phone_num;

                    $stmt->execute([$vendor_id, encrypt_data($poc['name']), encrypt_data($full_poc_phone), encrypt_data($poc['email']), sanitize($poc['area_of_expertise'] ?? '')]);
                }
            }
        }

        // Handle File Uploads
        $doc_upload = get_structured_upload_paths('vendor', (int)$user_id, 'documents');
        $upload_base = $doc_upload['absolute_dir'];
        $file_fields = ['gst_file' => 'GST File', 'nda' => 'NDA', 'agreement' => 'Agreement', 'other_files' => 'Other Files'];
        foreach ($file_fields as $field => $type_label) {
            if (isset($_FILES[$field]) && !empty($_FILES[$field]['name'][0])) {
                foreach ($_FILES[$field]['name'] as $i => $name) {
                    if ($_FILES[$field]['error'][$i] === 0) {
                        $tmp_name = $_FILES[$field]['tmp_name'][$i];
                        $filename = build_unique_filename($upload_base, $name);
                        $target_path = $upload_base . $filename;
                        $db_path = $doc_upload['relative_dir'] . $filename;
                        if (move_uploaded_file($tmp_name, $target_path)) {
                            $stmt = $pdo->prepare("INSERT INTO vendor_files (vendor_id, file_type, file_path, original_name) VALUES (?, ?, ?, ?)");
                            $stmt->execute([$vendor_id, $type_label, $db_path, $name]);
                        }
                    }
                }
            }
        }

        $pdo->commit();

        // Send Welcome Email
        $mail_sent = false;
        if (!$is_draft && isset($_POST['emails'][0]) && !empty($_POST['emails'][0])) {
            $primary_email = normalize_email_value($_POST['emails'][0]);
            $vendor_name = $_POST['company_name'] ?? 'Vendor';
            $mail_sent = send_welcome_email($primary_email, $vendor_name, $username, $plain_password, 'vendor');
        }

        if ($is_draft) {
            $msg = 'Vendor saved as draft successfully.';
        } elseif ($mail_sent) {
            $msg = 'The details and credentials have been sent to your mail ' . htmlspecialchars($primary_email) . ' please check your mail.';
        } else {
            $msg = 'Vendor onboarded successfully, but the email could not be sent. Username: ' . htmlspecialchars($username) . ' / Password: ' . htmlspecialchars($plain_password);
        }
        set_flash('success', $msg);
        redirect('admin/vendors/list.php?onboarded=1&msg=' . urlencode($msg));
    } catch (Exception $e) {
        error_log("❌ Exception caught: " . $e->getMessage());
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Vendor Creation Error: " . $e->getMessage());
        $error = "Something went wrong. Please try again. If the issue persists, contact support.";
    }
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Vendor Onboarding</h1>
    <a href="list.php" class="btn btn-secondary" style="background-color: var(--card-bg); color: var(--text-color); border: 1px solid var(--border-color); text-decoration: none; padding: 10px 20px; border-radius: 50px;">Back to List</a>
</div>

<?php if ($success): ?>
    <div class="alert alert-success" style="background-color: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px; border-left: 5px solid #28a745;">
        <?php echo $success; ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<form id="vendorForm" action="create.php" method="POST" enctype="multipart/form-data">
    <!-- SECTION A: Basic Info -->
    <div class="widget-card">
        <h3>Section A — Basic Info</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Full Company Name *</label>
                <input type="text" name="company_name" class="form-input" required value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Friendly Name <small style="color:gray;">(e.g. "DPIIT")</small></label>
                <input type="text" name="friendly_name" class="form-input" placeholder="Commonly used short name" value="<?php echo htmlspecialchars($_POST['friendly_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required value="<?php echo htmlspecialchars($_POST['onboarding_date'] ?? date('Y-m-d')); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Company Type *</label>
                <select name="company_type" class="form-input" required>
                    <option value="" disabled <?php echo !isset($_POST['company_type']) ? 'selected' : ''; ?>>Select Type</option>
                    <?php foreach (['Pvt. Company', 'MSME', 'Firm', 'Individual'] as $type): ?>
                        <option value="<?php echo $type; ?>" <?php echo ($_POST['company_type'] ?? '') == $type ? 'selected' : ''; ?>><?php echo $type; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">GST Number</label>
                <input type="text" name="gst_number" id="gst_number" class="form-input" placeholder="e.g. 22AAAAA0000A1Z5">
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

        <?php echo render_location_selects($_POST['country'] ?? '', $_POST['state'] ?? '', $_POST['city'] ?? ''); ?>

        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 5px;">
            <div class="form-group">
                <label class="form-label">PIN Code</label>
                <input type="text" name="pin_code" class="form-input" value="<?php echo htmlspecialchars($_POST['pin_code'] ?? ''); ?>" placeholder="e.g. 400001">
            </div>
            <div class="form-group">
                <label class="form-label">Website</label>
                <input type="text" name="website" class="form-input" value="<?php echo htmlspecialchars($_POST['website'] ?? ''); ?>" placeholder="https://...">
            </div>
            <div class="form-group">
                <label class="form-label">UPI ID</label>
                <input type="text" name="upi_id" class="form-input" value="<?php echo htmlspecialchars($_POST['upi_id'] ?? ''); ?>" placeholder="name@bank">
            </div>
            <div class="form-group">
                <label class="form-label">UPI QR Code</label>
                <input type="file" name="upi_qr" class="form-input" accept="image/*">
            </div>
        </div>
        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label" style="font-weight: 600;">Bank Details</label>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Account Name</label>
                    <input type="text" name="bank_account_name" class="form-input" value="<?php echo htmlspecialchars($_POST['bank_account_name'] ?? ''); ?>" placeholder="Enter account name">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Account Number</label>
                    <input type="text" name="bank_account_number" class="form-input" value="<?php echo htmlspecialchars($_POST['bank_account_number'] ?? ''); ?>" placeholder="Enter account number">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">IFSC Code</label>
                    <input type="text" name="bank_ifsc_code" class="form-input" value="<?php echo htmlspecialchars($_POST['bank_ifsc_code'] ?? ''); ?>" placeholder="Enter IFSC code">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Branch</label>
                    <input type="text" name="bank_branch" class="form-input" value="<?php echo htmlspecialchars($_POST['bank_branch'] ?? ''); ?>" placeholder="Enter branch name">
                </div>
            </div>
        </div>

        <div id="email_container">
            <div class="form-group">
                <label class="form-label">Company Email IDs *</label>
                <?php if (isset($_POST['emails'])): ?>
                    <?php foreach ($_POST['emails'] as $i => $email): ?>
                         <div style="display: flex; gap: 10px; margin-bottom: 5px; align-items: center;" class="email-entry">
                            <input type="email" name="emails[]" class="form-input" required value="<?php echo htmlspecialchars($email); ?>">
                            <label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;">
                                <input type="checkbox" name="otp_emails[]" value="<?php echo $i; ?>" <?php echo ($i === 0 || in_array($i, $_POST['otp_emails'] ?? [])) ? 'checked' : ''; ?> <?php echo $i === 0 ? 'onclick="return false;" style="opacity:0.5;" title="Primary email must receive OTP"' : ''; ?>> Receive OTP
                            </label>
                            <button type="button" class="btn btn-secondary <?php echo $i === 0 ? 'add-email' : 'remove-field'; ?>"><?php echo $i === 0 ? '+' : '-'; ?></button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 5px; align-items: center;" class="email-entry">
                        <input type="email" name="emails[]" class="form-input email-unique-check" required 
                               pattern="[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}" 
                               title="Please enter a valid email address">
                        <label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;">
                            <input type="checkbox" name="otp_emails[]" value="0" checked onclick="return false;" style="opacity:0.5;" title="Primary email must receive OTP"> Receive OTP
                        </label>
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

        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
            <div class="form-group"><label class="form-label">GST</label><input type="file" name="gst_file[]" class="form-input" multiple></div>
            <div class="form-group"><label class="form-label">NDA</label><input type="file" name="nda[]" class="form-input" multiple></div>
            <div class="form-group"><label class="form-label">Agreement</label><input type="file" name="agreement[]" class="form-input" multiple></div>
        </div>
    </div>

    <!-- SECTION B: PoC -->
    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section B — Points of Contact (PoC)</h3>
        <div id="poc_container">
            <?php 
            $pocs = $_POST['pocs'] ?? [['name' => '', 'phone' => '', 'email' => '', 'area_of_expertise' => '']];
            foreach ($pocs as $i => $poc): 
            ?>
                <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 15px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">Name</label>
                            <input type="text" name="pocs[<?php echo $i; ?>][name]" class="form-input" value="<?php echo htmlspecialchars($poc['name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone</label>
                            <?php 
                                $current_poc_full_phone = ($_POST['poc_phone_codes'][$i] ?? '') . ($poc['phone'] ?? '');
                                echo render_phone_input_nested("pocs[$i][phone]", "poc_phone_codes[$i]", $current_poc_full_phone);
                            ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="pocs[<?php echo $i; ?>][email]" class="form-input" value="<?php echo htmlspecialchars($poc['email'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Area of Expertise</label>
                            <select name="pocs[<?php echo $i; ?>][area_of_expertise]" class="form-input">
                                <option value="">Select Expertise</option>
                                <?php foreach ($work_types_list as $wt): ?>
                                    <option value="<?php echo $wt; ?>" <?php echo ($poc['area_of_expertise'] ?? '') == $wt ? 'selected' : ''; ?>><?php echo $wt; ?></option>
                                <?php endforeach; ?>
                            </select>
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

    <!-- SECTION C: Credentials -->
    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section C — Credentials</h3>
        <div style="display: grid; grid-template-columns: repeat(1, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Username * <span style="font-weight: normal; color: var(--text-muted);">(Username will be the primary email ID)</span></label>
                <input type="email" name="username" id="username" class="form-input" required pattern="[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}" title="Please enter a valid email address" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                <small style="display: block; margin-top: 5px; color: #64748b; font-size: 13px;">
                    <em>Note: An auto-generated password will be sent to the company email ID provided above.</em>
                </small>
            </div>
        </div>
    </div>

    <!-- SECTION D: Work & Benefits -->
    <div class="widget-card" style="margin-top: 20px;">
        <h3>Section D — Work & Benefits</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Startup Benefits *</label>
                <select name="startup_benefits" class="form-input" required>
                    <option value="" disabled <?php echo !isset($_POST['startup_benefits']) ? 'selected' : ''; ?>>Select</option>
                    <option value="No" <?php echo ($_POST['startup_benefits'] ?? '') == 'No' ? 'selected' : ''; ?>>No</option>
                    <option value="Yes" <?php echo ($_POST['startup_benefits'] ?? '') == 'Yes' ? 'selected' : ''; ?>>Yes</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Company Logo</label>
                <input type="file" name="company_logo" class="form-input" accept="image/*">
            </div>
        </div>

        <div class="form-group" style="margin-top: 20px;">
            <label class="form-label" style="display: block; margin-bottom: 10px; font-weight: 600;">Type of Work *</label>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                <?php 
                $selected_wt = $_POST['work_types'] ?? [];
                foreach ($work_types_list as $wt): 
                ?>
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 14px;">
                        <input type="checkbox" name="work_types[]" value="<?php echo $wt; ?>" <?php echo in_array($wt, $selected_wt) ? 'checked' : ''; ?>>
                        <?php echo $wt; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label">Others (Please specify if any)</label>
            <?php echo render_suggest_input('work_types_other', 'vendor_work_type_suggestions', get_custom_suggestions($pdo, 'vendor_work_type'), $_POST['work_types_other'] ?? '', 'Enter other work types separated by comma'); ?>
            <small style="color:gray;">Start typing — previously used custom values are suggested.</small>
        </div>
    </div>

    <!-- Disable Login Checkbox -->
    <div class="widget-card" style="margin-top: 20px;">
        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 500; color: var(--text-color);">
            <input type="checkbox" name="login_disabled" value="1" style="width: 18px; height: 18px; cursor: pointer;">
            Do you want to disable their login?
        </label>
    </div>

    <div style="margin: 30px 0; display: flex; gap: 15px; align-items: center;">
        <button type="submit" name="save_vendor" class="btn btn-primary" style="padding: 15px 60px;">Onboard Vendor</button>
        <button type="submit" name="save_draft" class="btn btn-secondary" style="padding: 15px 30px; border: 2px dashed var(--border-color); background: none; color: var(--text-color);" onclick="document.getElementById('vendorForm').querySelectorAll('[required]').forEach(el => el.removeAttribute('required'));">
            Save as Draft
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Add Dynamic Fields
    function addField(containerId, html) {
        const container = document.getElementById(containerId);
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div);
    }

    document.querySelector('.add-email').addEventListener('click', () => {
        const count = document.querySelectorAll('.email-entry').length;
        addField('email_container', `<div style="display: flex; gap: 10px; margin-bottom: 5px; align-items: center;" class="email-entry"><input type="email" name="emails[]" class="form-input" required><label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;"><input type="checkbox" name="otp_emails[]" value="${count}"> Receive OTP</label><button type="button" class="btn btn-secondary remove-field">-</button></div>`);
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
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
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
                    <div class="form-group">
                        <label class="form-label">Area of Expertise</label>
                        <select name="pocs[${pocCount}][area_of_expertise]" class="form-input">
                            <option value="">Select Expertise</option>
                            <?php foreach ($work_types_list as $wt): ?>
                                <option value="<?php echo $wt; ?>"><?php echo $wt; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px; background-color: #dc3545; color: white;">Remove PoC</button>
            </div>
        `.replace(/placeholder/g, pocCount);
        addField('poc_container', html);
        pocCount++;
    });

    document.getElementById('vendorForm')?.addEventListener('submit', function(e) {
        document.querySelectorAll('.email-entry').forEach((entry, index) => {
            const checkbox = entry.querySelector('input[type="checkbox"][name="otp_emails[]"]');
            if (checkbox) checkbox.value = index;
        });

        const phoneRegex = /^[6-9]\d{9}$/;

        const phoneInputs = document.querySelectorAll('.phone-field');
        for (let input of phoneInputs) {
            if (input.value) {
                const cleanPhone = input.value.replace(/[\s\-\+]/g, '');
                if (!phoneRegex.test(cleanPhone)) {
                    alert("Phone number must be exactly 10 digits and start with 6, 7, 8, or 9");
                    e.preventDefault(); return;
                }
            }
        }
        const pocPhoneInputs = document.querySelectorAll('input[name*="[phone]"]');
        for (let input of pocPhoneInputs) {
            if (input.value) {
                const cleanPhone = input.value.replace(/[\s\-\+]/g, '');
                if (!phoneRegex.test(cleanPhone) && !/^\d{10,15}$/.test(cleanPhone)) {
                    alert("Enter a valid phone number (e.g. 9876543210)");
                    e.preventDefault(); return;
                }
            }
        }
    });

    // Handle dynamic remove buttons
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-field')) {
            const rowWrapper = e.target.closest('.poc-entry') || 
                               (e.target.closest('#email_container') ? e.target.closest('div').parentElement : e.target.parentElement);
            if (rowWrapper) rowWrapper.remove();
        }
    });

    // Uniqueness Checks
    let debounceTimer;
    function checkUniqueness(input, fieldType) {
        let value = input.value;
        if (fieldType === 'phone') {
            const wrapper = input.closest('div');
            const codeSelect = wrapper ? wrapper.querySelector('select[name="phone_codes[]"]') : null;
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

        feedback.innerHTML = 'Checking...';
        
        const endpoint = fieldType === 'email' ? 'check-email.php' : 'check-phone.php';
        fetch(`${endpoint}?${fieldType}=${encodeURIComponent(value)}&type=vendor`)
            .then(r => r.json())
            .then(data => {
                if (data.exists) {
                    feedback.innerHTML = '<span style="color:red;">✗ Already registered</span>';
                    input.setCustomValidity('This ' + fieldType + ' is already in use.');
                } else {
                    feedback.innerHTML = '<span style="color:green;">✓ Available</span>';
                    input.setCustomValidity('');
                }
            });
    }

    function checkUsernameUniqueness(input) {
        const value = input.value.trim();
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
        feedback.innerHTML = 'Checking...';
        fetch(`check-username.php?username=${encodeURIComponent(value)}`)
            .then(r => r.json())
            .then(data => {
                if (data.exists) {
                    feedback.innerHTML = '<span style="color:red;">✗ Email/Username already registered</span>';
                    input.setCustomValidity('This email is already registered.');
                } else {
                    feedback.innerHTML = '<span style="color:green;">✓ Username/Email available</span>';
                    input.setCustomValidity('');
                }
            });
    }

    document.addEventListener('blur', function(e) {
        if (e.target.id === 'username') {
            checkUsernameUniqueness(e.target);
            return;
        }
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
