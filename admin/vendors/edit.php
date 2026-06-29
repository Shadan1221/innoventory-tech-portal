<?php
/**
 * FILE STORAGE ARCHITECTURE — Innoventory Solutions Tech Portal
 *
 * All uploaded files are stored on the server filesystem under:
 *   /uploads/<entity>/<entity_id>/<timestamped_filename>
 *
 * Examples:
 *   Client files:  /uploads/clients/42/nda_20240415_143022.pdf
 *   Vendor files:  /uploads/vendors/7/logo_20240415_143055.png
 *   Order files:   /uploads/orders/18/invoice_20240415_144012.pdf
 *
 * Database Linkage:
 *   - client_files table: columns (id, client_id, file_type, file_path, original_name, is_deleted, created_at)
 *   - vendor_files table: same structure with vendor_id
 *   - The file_path stored is RELATIVE to the app root (e.g., "uploads/clients/42/nda_....pdf")
 *   - Use asset($file_path) helper to generate a public URL for download/display
 *
 * Security Notes:
 *   - MIME type is validated using finfo_open(FILEINFO_MIME_TYPE) before moving the file
 *   - Only PDF, images, and MS Office files are allowed (see $allowed_mimes array)
 *   - Filenames are sanitized and timestamped via build_unique_filename() in includes/functions.php
 *   - Max file size: 5MB enforced both client-side (JS) and server-side
 */
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0)
    redirect('admin/vendors/list.php');

$success = '';
$error = '';

/**
 * Server-side Uniqueness check helper for Vendors
 */
function check_uniqueness_vendor_edit($pdo, $emails, $phones, $exclude_id)
{
    // Check Emails
    if (!empty($emails)) {
        foreach ($emails as $email) {
            $email = normalize_email_value($email);
            if (empty($email))
                continue;
            if (is_email_registered($pdo, $email, 'vendor', $exclude_id)) {
                return "Email '$email' is already registered in the system.";
            }
        }
    }
    // Check Phones
    if (!empty($phones)) {
        foreach ($phones as $phone) {
            if (empty($phone))
                continue;
            if (is_phone_registered($pdo, $phone, 'vendor', $exclude_id)) {
                return "Phone number '$phone' is already registered in the system.";
            }
        }
    }
    return null;
}

// Get Vendor Data
$stmt = $pdo->prepare("SELECT v.*, u.username, u.login_disabled FROM vendors v JOIN users u ON v.user_id = u.id WHERE v.id = ? AND v.is_deleted = 0");
$stmt->execute([$id]);
$vendor = $stmt->fetch();
if (!$vendor)
    redirect('admin/vendors/list.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ensure_system_schema($pdo);
        $work_types_list = get_work_types($pdo);
        $pdo->beginTransaction();

        // 0. CHECK FOR SERVER LIMITS (Fix for data loss when uploading large files)
        if (empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
            $max_size = ini_get('post_max_size');
            throw new Exception("The uploaded files are too large for the server (Total size exceeds $max_size). Please compress your files or upload smaller ones.");
        }

        $emails_to_check = $_POST['emails'] ?? [];
        $phones_to_check = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones'] ?? []);

        $unique_error = check_uniqueness_vendor_edit($pdo, $emails_to_check, $phones_to_check, $id);
        if ($unique_error)
            throw new Exception($unique_error);

        // Update User
        $username = sanitize($_POST['username']);
        $login_disabled = isset($_POST['login_disabled']) ? 1 : 0;
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET username = ?, password_hash = ?, login_disabled = ? WHERE id = ?");
            $stmt->execute([$username, $password, $login_disabled, $vendor['user_id']]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ?, login_disabled = ? WHERE id = ?");
            $stmt->execute([$username, $login_disabled, $vendor['user_id']]);
        }

        // Update Vendor
        $onboarding_date = $_POST['onboarding_date'];
        $company_type = $_POST['company_type'];
        $company_name = encrypt_data($_POST['company_name']);
        $friendly_name = sanitize($_POST['friendly_name'] ?? '');
        $company_address = encrypt_data($_POST['company_address']);
        $postal_address = !empty($_POST['postal_address']) ? encrypt_data($_POST['postal_address']) : null;
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        $pin_code = sanitize($_POST['pin_code'] ?? '');
        $gst_number = sanitize($_POST['gst_number']);
        $startup_benefits = $_POST['startup_benefits'];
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
        $work_types = isset($_POST['work_types']) ? json_encode($_POST['work_types']) : json_encode([]);
        $work_types_other = isset($_POST['work_types_other']) ? sanitize($_POST['work_types_other']) : null;
        if (!empty($work_types_other)) {
            foreach (explode(',', $work_types_other) as $other_val) {
                save_custom_suggestion($pdo, 'vendor_work_type', trim($other_val));
            }
        }

        $stmt = $pdo->prepare("UPDATE vendors SET onboarding_date = ?, company_type = ?, company_name = ?, friendly_name = ?, company_address = ?, postal_address = ?, city = ?, state = ?, country = ?, pin_code = ?, gst_number = ?, startup_benefits = ?, website = ?, bank_details = ?, bank_account_name = ?, bank_account_number = ?, bank_ifsc_code = ?, bank_branch = ?, upi_id = ?, work_types = ?, work_types_other = ? WHERE id = ?");
        $stmt->execute([$onboarding_date, $company_type, $company_name, $friendly_name, $company_address, $postal_address, $city, $state, $country, $pin_code, $gst_number, $startup_benefits, $website, $bank_details, $bank_account_name, $bank_account_number, $bank_ifsc_code, $bank_branch, $upi_id, $work_types, $work_types_other, $id]);

        // Handle logo update
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $logo_upload = get_structured_upload_paths('vendor', (int) $vendor['user_id'], 'logos');
            $logo_dir = $logo_upload['absolute_dir'];
            $logo_filename = build_unique_filename($logo_dir, $_FILES['company_logo']['name'], 'logo_');
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $logo_dir . $logo_filename)) {
                $new_logo_path = $logo_upload['relative_dir'] . $logo_filename;
                $pdo->prepare("UPDATE vendors SET logo_path = ? WHERE id = ?")->execute([$new_logo_path, $id]);
            }
        }

        // Handle UPI QR Code update
        if (isset($_FILES['upi_qr']) && $_FILES['upi_qr']['error'] === 0) {
            $qr_upload = get_structured_upload_paths('vendor', (int) $vendor['user_id'], 'payments');
            $qr_dir = $qr_upload['absolute_dir'];
            $qr_filename = build_unique_filename($qr_dir, $_FILES['upi_qr']['name'], 'upi_qr_');
            if (move_uploaded_file($_FILES['upi_qr']['tmp_name'], $qr_dir . $qr_filename)) {
                $new_qr_path = $qr_upload['relative_dir'] . $qr_filename;
                $pdo->prepare("UPDATE vendors SET upi_qr_path = ? WHERE id = ?")->execute([$new_qr_path, $id]);
            }
        }

        // Update Emails
        $pdo->prepare("UPDATE vendor_emails SET is_deleted = 1 WHERE vendor_id = ?")->execute([$id]);
        if (isset($_POST['emails'])) {
            $otp_emails = $_POST['otp_emails'] ?? [];
            foreach ($_POST['emails'] as $index => $email) {
                $email = normalize_email_value($email);
                if (!empty($email)) {
                    $is_primary = ($index === 0) ? 1 : 0;
                    $is_otp = in_array($index, $otp_emails) ? 1 : 0;
                    if ($is_primary) $is_otp = 1; // Primary always gets OTP
                    $stmt = $pdo->prepare("INSERT INTO vendor_emails (vendor_id, email, is_primary, is_otp) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$id, $email, $is_primary, $is_otp]);
                }
            }
        }

        // Update Phones
        $pdo->prepare("UPDATE vendor_phones SET is_deleted = 1 WHERE vendor_id = ?")->execute([$id]);
        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones']);
            foreach ($processed_phones as $phone) {
                $stmt = $pdo->prepare("INSERT INTO vendor_phones (vendor_id, phone) VALUES (?, ?)");
                $stmt->execute([$id, encrypt_data($phone)]);
            }
        }

        // Update PoCs
        $pdo->prepare("UPDATE vendor_contacts SET is_deleted = 1 WHERE vendor_id = ?")->execute([$id]);
        if (isset($_POST['pocs'])) {
            $stmt = $pdo->prepare("INSERT INTO vendor_contacts (vendor_id, name, phone, email, area_of_expertise) VALUES (?, ?, ?, ?, ?)");
            foreach ($_POST['pocs'] as $i => $poc) {
                if (!empty($poc['name'])) {
                    $poc_phone_code = $_POST['poc_phone_codes'][$i] ?? '';
                    $poc_phone_num = $poc['phone'] ?? '';
                    $full_poc_phone = $poc_phone_code . $poc_phone_num;
                    $stmt->execute([$id, encrypt_data($poc['name']), encrypt_data($full_poc_phone), encrypt_data($poc['email']), sanitize($poc['area_of_expertise'] ?? '')]);
                }
            }
        }

        $pdo->commit();
        set_flash('success', 'Vendor updated successfully.');
        redirect('admin/vendors/view.php?id=' . $id);
    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        error_log("Vendor Update Error: " . $e->getMessage());
        $error = $e->getMessage();
    }
}

// Fetch related data
$stmt = $pdo->prepare("SELECT * FROM vendor_emails WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$emails = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM vendor_phones WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$phones = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM vendor_contacts WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$pocs = $stmt->fetchAll();
$work_types_list = get_work_types($pdo);

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Edit Vendor: <?php echo sanitize(decrypt_data($vendor['company_name'])); ?></h1>
    <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary"
        style="border: 1px solid var(--border-color); text-decoration: none; padding: 10px 20px; border-radius: 50px;">Cancel</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"
        style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
        <?php echo $error; ?></div>
<?php endif; ?>

<form action="edit.php?id=<?php echo $id; ?>" method="POST" id="vendorForm" enctype="multipart/form-data">
    <div class="widget-card">
        <h3>Basic Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Onboarding Date *</label>
                <input type="date" name="onboarding_date" class="form-input" required
                    value="<?php echo $vendor['onboarding_date']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Company Type *</label>
                <select name="company_type" class="form-input" required>
                    <option value="" disabled>Select</option>
                    <?php foreach (['Pvt. Company', 'MSME', 'Firm', 'Individual'] as $type): ?>
                        <option value="<?php echo $type; ?>" <?php echo $vendor['company_type'] === $type ? 'selected' : ''; ?>><?php echo $type; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Company Name *</label>
                <input type="text" name="company_name" class="form-input" required
                    value="<?php echo sanitize(decrypt_data($vendor['company_name'])); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Friendly Name <small style="color:gray;">(e.g. "DPIIT")</small></label>
                <input type="text" name="friendly_name" class="form-input"
                    value="<?php echo htmlspecialchars($vendor['friendly_name'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-input" required
                    value="<?php echo $vendor['username']; ?>">
                <small style="display: block; margin-top: 5px; color: #64748b; font-size: 13px;">
                    <em>Note: If credentials are reset, an auto-generated password is sent to the company email ID
                        provided above.</em>
                </small>
            </div>
            <div class="form-group">
                <label class="form-label">Password (Leave blank to keep current)</label>
                <input type="text" name="password" class="form-input">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Address *</label>
            <textarea name="company_address" class="form-input" required
                rows="3"><?php echo sanitize(decrypt_data($vendor['company_address'])); ?></textarea>
        </div>

        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label">Postal Address (Optional)</label>
            <textarea name="postal_address" class="form-input" rows="3" placeholder="Enter postal address if different from company address"><?php echo isset($vendor['postal_address']) ? sanitize(decrypt_data($vendor['postal_address'])) : ''; ?></textarea>
        </div>
        <?php echo render_location_selects($vendor['country'], $vendor['state'], $vendor['city']); ?>
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 5px;">
            <div class="form-group">
                <label class="form-label">PIN Code</label>
                <input type="text" name="pin_code" class="form-input"
                    value="<?php echo htmlspecialchars($vendor['pin_code'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Website</label>
                <input type="text" name="website" class="form-input"
                    value="<?php echo htmlspecialchars($vendor['website'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">UPI ID</label>
                <input type="text" name="upi_id" class="form-input"
                    value="<?php echo htmlspecialchars($vendor['upi_id'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">UPI QR Code</label>
                <?php if (!empty($vendor['upi_qr_path'])): ?>
                    <div style="margin-bottom: 10px;">
                        <img src="<?php echo asset($vendor['upi_qr_path']); ?>" alt="Current QR Code"
                            style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                    </div>
                <?php endif; ?>
                <input type="file" name="upi_qr" class="form-input" accept="image/*">
            </div>
        </div>
        <div class="form-group" style="margin-top: 15px;">
            <label class="form-label" style="font-weight: 600;">Bank Details</label>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Account Name</label>
                    <input type="text" name="bank_account_name" class="form-input" value="<?php echo htmlspecialchars($vendor['bank_account_name'] ?? ''); ?>" placeholder="Enter account name">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Account Number</label>
                    <input type="text" name="bank_account_number" class="form-input" value="<?php echo htmlspecialchars($vendor['bank_account_number'] ?? ''); ?>" placeholder="Enter account number">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">IFSC Code</label>
                    <input type="text" name="bank_ifsc_code" class="form-input" value="<?php echo htmlspecialchars($vendor['bank_ifsc_code'] ?? ''); ?>" placeholder="Enter IFSC code">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Branch</label>
                    <input type="text" name="bank_branch" class="form-input" value="<?php echo htmlspecialchars($vendor['bank_branch'] ?? ''); ?>" placeholder="Enter branch name">
                </div>
            </div>
            <?php 
            $has_split_bank = !empty($vendor['bank_account_name']) || !empty($vendor['bank_account_number']) || !empty($vendor['bank_ifsc_code']) || !empty($vendor['bank_branch']);
            if (!$has_split_bank && !empty($vendor['bank_details'])): 
            ?>
                <div class="form-group" style="margin-top: 15px; margin-bottom: 0;">
                    <label class="form-label">Legacy Bank Details (Read Only)</label>
                    <textarea class="form-input" rows="3" readonly style="background-color: var(--bg-color); cursor: not-allowed;"><?php echo htmlspecialchars($vendor['bank_details'] ?? ''); ?></textarea>
                    <small style="color: #ea580c; display: block; margin-top: 5px;">Legacy data detected. Please fill in the fields above to upgrade to the new format.</small>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Contacts</h3>
        <div id="email_container">
            <label class="form-label">Emails</label>
            <?php foreach ($emails as $index => $e): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;" class="email-entry">
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <input type="email" name="emails[]" class="form-input ajax-check-email"
                            pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Please enter a valid email address."
                            value="<?php echo sanitize(decode_email_value($e['email'])); ?>">
                        <label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;">
                            <input type="checkbox" name="otp_emails[]" value="<?php echo $index; ?>" <?php echo ($e['is_primary'] || $e['is_otp']) ? 'checked' : ''; ?> <?php echo $e['is_primary'] ? 'onclick="return false;" style="opacity:0.5;" title="Primary email must receive OTP"' : ''; ?>> Receive OTP
                        </label>
                        <button type="button"
                            class="btn btn-secondary <?php echo $index === 0 ? 'add-email' : 'remove-field'; ?>"><?php echo $index === 0 ? '+' : '-'; ?></button>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($emails)): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;" class="email-entry">
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <input type="email" name="emails[]" class="form-input ajax-check-email"
                            pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Please enter a valid email address.">
                        <label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;">
                            <input type="checkbox" name="otp_emails[]" value="0" checked> Receive OTP
                        </label>
                        <button type="button" class="btn btn-secondary add-email">+</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <div id="phone_container" style="margin-top: 15px;">
            <label class="form-label">Phones</label>
            <?php foreach ($phones as $i => $p): ?>
                <div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;">
                    <div style="display: flex; gap: 10px;">
                        <?php echo render_phone_input('phones[]', decrypt_data($p['phone']), true); ?>
                        <button type="button"
                            class="btn btn-secondary <?php echo $i === 0 ? 'add-phone' : 'remove-field'; ?>"
                            style="height:38px;"><?php echo $i === 0 ? '+' : '-'; ?></button>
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
                <div class="poc-entry"
                    style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 10px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                        <div class="form-group"><label class="form-label">Name</label><input type="text"
                                name="pocs[<?php echo $index; ?>][name]" class="form-input"
                                value="<?php echo decrypt_data($poc['name']); ?>"></div>
                        <div class="form-group"><label
                                class="form-label">Phone</label><?php echo render_phone_input_nested("pocs[$index][phone]", "poc_phone_codes[$index]", decrypt_data($poc['phone'])); ?>
                        </div>
                        <div class="form-group"><label class="form-label">Email</label><input type="email"
                                name="pocs[<?php echo $index; ?>][email]" class="form-input"
                                pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$"
                                value="<?php echo decrypt_data($poc['email']); ?>"></div>
                        <div class="form-group">
                            <label class="form-label">Area of Expertise</label>
                            <select name="pocs[<?php echo $index; ?>][area_of_expertise]" class="form-input">
                                <option value="">Select Expertise</option>
                                <?php foreach ($work_types_list as $exp): ?>
                                    <option value="<?php echo $exp; ?>" <?php echo $poc['area_of_expertise'] === $exp ? 'selected' : ''; ?>><?php echo $exp; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php if ($index > 0): ?>
                        <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px;">Remove
                            PoC</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-secondary add-poc">Add PoC</button>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Work & Benefits</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Company Logo</label>
                <?php if ($vendor['logo_path']): ?>
                    <div style="margin-bottom: 10px;">
                        <img src="<?php echo asset($vendor['logo_path']); ?>" alt="Current Logo"
                            style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                    </div>
                <?php endif; ?>
                <input type="file" name="company_logo" class="form-input" accept="image/*">
            </div>
            <div class="form-group">
                <label class="form-label">Startup Benefits *</label>
                <select name="startup_benefits" class="form-input" required>
                    <option value="" disabled>Select</option>
                    <option value="No" <?php echo $vendor['startup_benefits'] === 'No' ? 'selected' : ''; ?>>No</option>
                    <option value="Yes" <?php echo $vendor['startup_benefits'] === 'Yes' ? 'selected' : ''; ?>>Yes
                    </option>
                </select>
            </div>

            <div class="form-group" style="margin-top: 20px;">
                <label class="form-label" style="display: block; margin-bottom: 10px; font-weight: 600;">Type of Work
                    *</label>
                <div
                    style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                    <?php
                    $selected_wt = json_decode($vendor['work_types'] ?? '[]', true) ?: [];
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
                <?php echo render_suggest_input('work_types_other', 'vendor_work_type_suggestions', get_custom_suggestions($pdo, 'vendor_work_type'), $vendor['work_types_other'] ?? '', 'Enter other work types separated by comma'); ?>
                <small style="color:gray;">Start typing — previously used custom values are suggested.</small>
            </div>
        </div>

    <!-- Disable Login Checkbox -->
    <div class="widget-card" style="margin-top: 20px;">
        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 500; color: var(--text-color);">
            <input type="checkbox" name="login_disabled" value="1" style="width: 18px; height: 18px; cursor: pointer;" <?php echo (int)$vendor['login_disabled'] === 1 ? 'checked' : ''; ?>>
            Do you want to disable their login?
        </label>
    </div>

        <div style="margin-top: 30px; display: flex; gap: 15px; align-items: center;">
            <button type="submit" name="save_vendor" class="btn btn-primary" style="padding: 15px 50px;">Update
                Vendor</button>
            <button type="submit" name="save_draft" class="btn btn-secondary" style="padding: 15px 30px; border: 2px dashed var(--border-color); background: none; color: var(--text-color);" onclick="document.querySelectorAll('#vendorEditForm [required]').forEach(el => el.removeAttribute('required'));">
                Save as Draft
            </button>
        </div>
</form>

<?php 
$vendor_id = $id;
?>
<div class="widget-card" style="margin-top: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h3>File Management</h3>
        <div style="display: flex; gap: 10px;">
            <button type="button" onclick="document.getElementById('uploadSection').classList.toggle('hidden')" class="btn btn-secondary" style="padding: 5px 15px; font-size: 14px; background-color: var(--primary-blue); color: white; border: none; display: inline-flex; align-items: center; gap: 5px;">
                <svg style="width: 14px; height: 14px; fill: white;" viewBox="0 0 24 24"><path d="M9 16h6v-6h4l-7-7-7 7h4v6zm-4 2v2h14v-2H5z"/></svg>
                Upload New
            </button>
        </div>
    </div>

    <!-- Upload Section (Hidden by default) -->
    <div id="uploadSection" class="hidden" style="margin-bottom: 20px; padding: 20px; border: 1px dashed var(--border-color); border-radius: 12px; background: var(--bg-color);">
        <form action="file-action.php" method="POST" enctype="multipart/form-data" style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 15px; align-items: end;">
            <input type="hidden" name="action" value="upload">
            <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>">
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">File Type</label>
                <select name="file_type" class="form-input" required style="padding: 10px;">
                    <option value="GST File">GST File</option>
                    <option value="NDA">NDA</option>
                    <option value="Agreement">Agreement</option>
                    <option value="Other Files">Other Files</option>
                    <option value="Others">Others</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">Select Files (Max 5MB each)</label>
                <input type="file" name="files[]" class="form-input" required multiple style="padding: 8px;" accept=".pdf,image/*,.doc,.docx,.xls,.xlsx">
            </div>
            <button type="submit" class="btn btn-primary" style="padding: 12px 25px;">Upload</button>
        </form>
    </div>

    <!-- Active Files -->
    <h4>Active Files</h4>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Filename</th>
                    <th>Uploaded Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $files_active_stmt = $pdo->prepare("SELECT * FROM vendor_files WHERE vendor_id = ? AND (is_deleted = 0 OR is_deleted IS NULL)");
                $files_active_stmt->execute([$vendor_id]);
                $active_count = 0;
                while($f = $files_active_stmt->fetch()): 
                    $active_count++;
                ?>
                    <tr>
                        <td><span style="background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600;"><?php echo strtoupper($f['file_type']); ?></span></td>
                        <td><?php echo sanitize($f['original_name']); ?></td>
                        <td><?php echo date('d-M-Y', strtotime($f['created_at'])); ?></td>
                        <td>
                            <div style="display: flex; gap: 10px;">
                                <a href="<?php echo asset($f['file_path']); ?>" download class="btn" style="padding: 5px; background: none; border: none; cursor: pointer;" title="Download">
                                    <svg style="width: 18px; height: 18px; fill: var(--primary-blue);" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                </a>
                                <form action="file-action.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to remove this file? It can be restored later.')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="file_id" value="<?php echo $f['id']; ?>">
                                    <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>">
                                    <button type="submit" class="btn" style="padding: 5px; background: none; border: none; cursor: pointer;" title="Delete">
                                        <svg style="width: 18px; height: 18px; fill: #ef4444;" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <?php if ($active_count === 0): ?>
                    <tr><td colspan="4" style="text-align: center; color: gray; padding: 20px;">No active files found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Deleted Files -->
    <?php 
    $files_deleted_stmt = $pdo->prepare("SELECT * FROM vendor_files WHERE vendor_id = ? AND is_deleted = 1");
    $files_deleted_stmt->execute([$vendor_id]);
    $deleted_files = $files_deleted_stmt->fetchAll();
    $deleted_count = count($deleted_files);
    ?>
    <div style="margin-top: 20px;">
        <button type="button" onclick="document.getElementById('deletedFilesPanel').classList.toggle('hidden')" class="btn btn-secondary" style="padding: 5px 15px; font-size: 13px; background: none; border: 1px solid var(--border-color); color: var(--text-color);">
            Show Deleted Files (<?php echo $deleted_count; ?>)
        </button>
        
        <div id="deletedFilesPanel" class="hidden" style="margin-top: 15px;">
            <div class="table-container">
                <table style="opacity: 0.7;">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Filename</th>
                            <th>Deleted Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($deleted_files as $f): ?>
                            <tr style="text-decoration: line-through; color: gray;">
                                <td><?php echo strtoupper($f['file_type']); ?></td>
                                <td><?php echo sanitize($f['original_name']); ?></td>
                                <td><?php echo date('d-M-Y', strtotime($f['deleted_at'] ?? $f['created_at'])); ?></td>
                                <td style="text-decoration: none;">
                                    <form action="file-action.php" method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="file_id" value="<?php echo $f['id']; ?>">
                                        <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>">
                                        <button type="submit" class="btn" style="padding: 5px; background: none; border: none; cursor: pointer;" title="Restore">
                                            <svg style="width: 18px; height: 18px; fill: #28a745;" viewBox="0 0 24 24"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($deleted_count === 0): ?>
                            <tr><td colspan="4" style="text-align: center; color: gray; padding: 20px; text-decoration: none;">No deleted files.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const vendorId = <?php echo $id; ?>;
        const phoneRegex = /^[6-9]\d{9}$/;

        function addField(containerId, html) {
            const container = document.getElementById(containerId);
            const div = document.createElement('div');
            div.innerHTML = html;
            container.appendChild(div);

            // Wire up validation for new fields
            const lastInput = container.lastElementChild.querySelector('input');
            if (lastInput) attachValidation(lastInput);
        }

        document.querySelector('.add-email')?.addEventListener('click', () => {
            const count = document.querySelectorAll('.email-entry').length;
            addField('email_container', `<div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;" class="email-entry"><div style="display: flex; gap: 10px; align-items: center;"><input type="email" name="emails[]" class="form-input ajax-check-email" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\\.[a-z]{2,}$" title="Please enter a valid email address."><label style="display: flex; align-items: center; gap: 5px; font-size: 13px; white-space: nowrap; margin: 0;"><input type="checkbox" name="otp_emails[]" value="${count}"> Receive OTP</label><button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button></div></div>`);
        });

        document.getElementById('vendorForm')?.addEventListener('submit', function() {
            document.querySelectorAll('.email-entry').forEach((entry, index) => {
                const checkbox = entry.querySelector('input[type="checkbox"][name="otp_emails[]"]');
                if (checkbox) checkbox.value = index;
            });
        });

        document.querySelector('.add-phone')?.addEventListener('click', () => {
            const html = `<?php echo str_replace(["\n", "\r"], '', render_phone_input('phones[]', '', true)); ?>`;
            addField('phone_container', `<div style="display: flex; flex-direction: column; gap: 5px; margin-bottom: 5px;"><div style="display: flex; gap: 10px;">${html}<button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button></div></div>`);
        });

        let pocCount = <?php echo max(1, count($pocs)); ?>;
        document.querySelector('.add-poc')?.addEventListener('click', () => {
            const html = `
            <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 10px; border-radius: 4px;">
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
                        <input type="email" name="pocs[${pocCount}][email]" class="form-input" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Area of Expertise</label>
                        <select name="pocs[${pocCount}][area_of_expertise]" class="form-input">
                            <option value="">Select Expertise</option>
                            <?php foreach ($work_types_list as $exp): ?>
                                <option value="<?php echo $exp; ?>"><?php echo $exp; ?></option>
                            <?php endforeach; ?>
                        </select>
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
                const rowWrapper = e.target.closest('.poc-entry') ||
                    (e.target.closest('#email_container') || e.target.closest('#phone_container') ? e.target.closest('div').parentElement : e.target.parentElement);
                if (rowWrapper) rowWrapper.remove();
            }
        });

        // Uniqueness Checking Logic
        function attachValidation(input) {
            input.addEventListener('blur', function () {
                const val = this.value.trim();
                if (!val) return;

                const type = this.type === 'email' ? 'email' : 'phone';
                const endpoint = type === 'email' ? 'check-email.php' : 'check-phone.php';

                let feedback = this.parentNode.parentNode.querySelector('.uniqueness-feedback');
                if (!feedback) {
                    feedback = document.createElement('div');
                    feedback.className = 'uniqueness-feedback';
                    feedback.style.fontSize = '0.8rem';
                    feedback.style.marginTop = '2px';
                    this.parentNode.parentNode.appendChild(feedback);
                }

                feedback.innerHTML = '<span style="color:gray;">Checking...</span>';
                this.setCustomValidity("");

                fetch(`../clients/${endpoint}?${type}=${encodeURIComponent(val)}&type=vendor&exclude_parent_id=${vendorId}`)
                    .then(r => r.json())
                    .then(data => {
                        if (data.exists) {
                            feedback.innerHTML = `<span style="color:red;">This ${type} is already registered to another vendor.</span>`;
                            this.setCustomValidity(`Duplicate ${type} detected.`);
                        } else {
                            feedback.innerHTML = `<span style="color:green;">${type.charAt(0).toUpperCase() + type.slice(1)} is unique.</span>`;
                            this.setCustomValidity("");
                        }
                    })
                    .catch(() => {
                        feedback.innerHTML = '';
                    });
            });
        }

        document.querySelectorAll('.ajax-check-email, .phone-input').forEach(attachValidation);
    });
</script>

<?php require_once '../../includes/footer.php'; ?>