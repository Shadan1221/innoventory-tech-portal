<?php
require_once '../../includes/auth.php';
require_vendor();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$vendor_user_id = $_SESSION['user_id'];

// Fetch Vendor Info
$stmt = $pdo->prepare("SELECT v.*, u.username FROM vendors v JOIN users u ON v.user_id = u.id WHERE v.user_id = ?");
$stmt->execute([$vendor_user_id]);
$vendor = $stmt->fetch();
$vendor_id = $vendor['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        
        // 1. Update Basic Info (Allowed fields)
        $address = encrypt_data($_POST['company_address']);
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        
        $pdo->prepare("UPDATE vendors SET company_address = ?, city = ?, state = ?, country = ? WHERE id = ?")
            ->execute([$address, $city, $state, $country, $vendor_id]);
            
        // 2. Update Logo
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $logo_upload = get_structured_upload_paths('vendor', (int)$vendor_user_id, 'logos');
            $upload_dir = $logo_upload['absolute_dir'];
            
            $filename = build_unique_filename($upload_dir, $_FILES['company_logo']['name'], 'logo_');
            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $upload_dir . $filename)) {
                $logo_path = $logo_upload['relative_dir'] . $filename;
                $stmt = $pdo->prepare("UPDATE vendors SET logo_path = ? WHERE id = ?");
                $stmt->execute([$logo_path, $vendor_id]);
            }
        }

        // 3. Update Phones
        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones']);
            $pdo->prepare("DELETE FROM vendor_phones WHERE vendor_id = ?")->execute([$vendor_id]);
            $stmt = $pdo->prepare("INSERT INTO vendor_phones (vendor_id, phone) VALUES (?, ?)");
            foreach ($processed_phones as $phone) {
                $stmt->execute([$vendor_id, encrypt_data($phone)]);
            }
        }
        
        // 4. Update PoCs
        if (isset($_POST['pocs'])) {
            $pdo->prepare("DELETE FROM vendor_contacts WHERE vendor_id = ?")->execute([$vendor_id]);
            $stmt = $pdo->prepare("INSERT INTO vendor_contacts (vendor_id, name, phone, email, area_of_expertise) VALUES (?, ?, ?, ?, ?)");
            foreach ($_POST['pocs'] as $i => $poc) {
                if (!empty($poc['name'])) {
                    $poc_phone_code = $_POST['poc_phone_codes'][$i] ?? '';
                    $poc_phone_num = $poc['phone'] ?? '';
                    $full_poc_phone = $poc_phone_code . $poc_phone_num;
                    $stmt->execute([$vendor_id, encrypt_data($poc['name']), encrypt_data($full_poc_phone), encrypt_data($poc['email']), sanitize($poc['expertise'])]);
                }
            }
        }
        
        $pdo->commit();

        send_admin_major_change_notification(
            'vendor',
            (int)$vendor_user_id,
            'Vendor profile updated',
            '<p><strong>Vendor ID:</strong> ' . (int)$vendor_id . '</p><p><strong>Updated fields:</strong> address, location, logo, phones, and PoCs.</p>'
        );

        set_flash('success', 'Profile updated successfully.');
        redirect('vendor/profile/index.php');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Vendor Profile Update Error: " . $e->getMessage());
        $error = "Something went wrong. Please try again. If the issue persists, contact support.";
    }
}

// Fetch Emails/Phones/PoCs for Display
$emails_stmt = $pdo->prepare("SELECT * FROM vendor_emails WHERE vendor_id = ?"); $emails_stmt->execute([$vendor_id]);
$emails = $emails_stmt->fetchAll();

$phones_stmt = $pdo->prepare("SELECT * FROM vendor_phones WHERE vendor_id = ?"); $phones_stmt->execute([$vendor_id]);
$phones = $phones_stmt->fetchAll();

$pocs_stmt = $pdo->prepare("SELECT * FROM vendor_contacts WHERE vendor_id = ?"); $pocs_stmt->execute([$vendor_id]);
$pocs = $pocs_stmt->fetchAll();

require_once '../../includes/header.php';
?>

<h1>My Vendor Profile</h1>

<form action="index.php" method="POST" enctype="multipart/form-data">
    <div class="widget-card">
        <h3>Company Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Company Name</label>
                <input type="text" class="form-input" value="<?php echo decrypt_data($vendor['company_name']); ?>" readonly disabled>
            </div>
            <div class="form-group">
                <label class="form-label">Username</label>
                <input type="text" class="form-input" value="<?php echo $vendor['username']; ?>" readonly disabled>
            </div>
            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label">Company Logo</label>
                <?php if ($vendor['logo_path']): ?>
                    <img src="<?php echo asset($vendor['logo_path']); ?>" alt="Logo" style="max-width: 150px; display: block; margin-bottom: 10px; border-radius: 8px;">
                <?php endif; ?>
                <input type="file" name="company_logo" class="form-input" accept="image/*">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Company Address *</label>
            <textarea name="company_address" class="form-input" required rows="3"><?php echo decrypt_data($vendor['company_address']); ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">City *</label>
                <input type="text" name="city" class="form-input" required value="<?php echo $vendor['city']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">State *</label>
                <input type="text" name="state" class="form-input" required value="<?php echo $vendor['state']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Country *</label>
                <input type="text" name="country" class="form-input" required value="<?php echo $vendor['country']; ?>">
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Company Contacts</h3>
        <div class="form-group">
            <label class="form-label">Company Email IDs (Read-Only)</label>
            <?php foreach ($emails as $e): ?>
                <input type="email" class="form-input" value="<?php echo sanitize(decode_email_value($e['email'])); ?>" readonly disabled style="margin-bottom: 10px;">
            <?php endforeach; ?>
        </div>

        <div id="phone_container">
            <div class="form-group">
                <label class="form-label">Company Phone Numbers *</label>
                <?php foreach ($phones as $i => $p): ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 5px;">
                        <?php echo render_phone_input('phones[]', decrypt_data($p['phone']), true); ?>
                        <button type="button" class="btn btn-secondary remove-field" style="height:38px;">-</button>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($phones)): ?>
                    <?php echo render_phone_input('phones[]', '', true); ?>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary add-phone" style="background-color: var(--primary-blue); color: white;">+</button>
            </div>
        </div>
    </div>

    <div class="widget-card" style="margin-top: 20px;">
        <h3>Points of Contact (PoC)</h3>
        <div id="poc_container">
            <?php foreach ($pocs as $i => $poc): ?>
                <div class="poc-entry" style="border: 1px solid var(--border-color); padding: 15px; margin-bottom: 15px; border-radius: 4px;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">Name</label>
                            <input type="text" name="pocs[<?php echo $i; ?>][name]" class="form-input" value="<?php echo decrypt_data($poc['name']); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone</label>
                            <?php echo render_phone_input_nested("pocs[$i][phone]", "poc_phone_codes[$i]", decrypt_data($poc['phone'])); ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="pocs[<?php echo $i; ?>][email]" class="form-input" value="<?php echo decrypt_data($poc['email']); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Expertise</label>
                            <input type="text" name="pocs[<?php echo $i; ?>][expertise]" class="form-input" value="<?php echo $poc['area_of_expertise']; ?>">
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px; background-color: #dc3545; color: white;">Remove PoC</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-secondary add-poc" style="background-color: var(--primary-blue); color: white;">Add Another PoC</button>
    </div>

    <div style="margin-top: 30px;">
        <button type="submit" class="btn btn-primary" style="padding: 15px 40px;">Update Profile</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function addField(containerId, html) {
        const container = document.getElementById(containerId);
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div);
    }

    document.querySelector('.add-phone')?.addEventListener('click', (e) => {
        const btn = e.target;
        const html = `<?php echo str_replace(["\n", "\r"], '', render_phone_input('phones[]', '', true)); ?>`;
        const div = document.createElement('div');
        div.style.display = 'flex';
        div.style.gap = '10px';
        div.style.marginBottom = '5px';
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
                         <label class="form-label">Expertise</label>
                         <input type="text" name="pocs[${pocCount}][expertise]" class="form-input">
                    </div>
                </div>
                <button type="button" class="btn btn-secondary remove-field" style="margin-top: 10px; background-color: #dc3545; color: white;">Remove PoC</button>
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
});
</script>

<?php require_once '../../includes/footer.php'; ?>
