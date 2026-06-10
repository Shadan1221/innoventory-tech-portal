<?php
require_once '../../includes/auth.php';
require_client();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$client_user_id = $_SESSION['user_id'];

// Fetch Client Info
$stmt = $pdo->prepare("SELECT c.*, u.username FROM clients c JOIN users u ON c.user_id = u.id WHERE c.user_id = ?");
$stmt->execute([$client_user_id]);
$client = $stmt->fetch();
$client_id = $client['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        
        // 1. Update Basic Info (Allowed fields)
        $address = encrypt_data($_POST['company_address']);
        $city = sanitize($_POST['city']);
        $state = sanitize($_POST['state']);
        $country = sanitize($_POST['country']);
        
        $pdo->prepare("UPDATE clients SET company_address = ?, city = ?, state = ?, country = ? WHERE id = ?")
            ->execute([$address, $city, $state, $country, $client_id]);
            
        // 2. Update Phones
        if (isset($_POST['phones'])) {
            $processed_phones = process_phone_input($_POST['phone_codes'] ?? [], $_POST['phones']);
            $pdo->prepare("DELETE FROM client_phones WHERE client_id = ?")->execute([$client_id]);
            $stmt = $pdo->prepare("INSERT INTO client_phones (client_id, phone) VALUES (?, ?)");
            foreach ($processed_phones as $phone) {
                $stmt->execute([$client_id, encrypt_data($phone)]);
            }
        }
        
        // 3. Update PoCs
        if (isset($_POST['pocs'])) {
            $pdo->prepare("DELETE FROM client_contacts WHERE client_id = ?")->execute([$client_id]);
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
        
        $pdo->commit();

        send_admin_major_change_notification(
            'client',
            (int)$client_user_id,
            'Client profile updated',
            '<p><strong>Client ID:</strong> ' . (int)$client_id . '</p><p><strong>Updated fields:</strong> address, location, phones, and PoCs.</p>'
        );

        set_flash('success', 'Profile updated successfully.');
        redirect('client/profile/index.php');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Profile Update Error: " . $e->getMessage());
        $error = "Something went wrong. Please try again. If the issue persists, contact support.";
    }
}

// Fetch Emails/Phones/PoCs for Display
$emails_stmt = $pdo->prepare("SELECT * FROM client_emails WHERE client_id = ?"); $emails_stmt->execute([$client_id]);
$emails = $emails_stmt->fetchAll();

$phones_stmt = $pdo->prepare("SELECT * FROM client_phones WHERE client_id = ?"); $phones_stmt->execute([$client_id]);
$phones = $phones_stmt->fetchAll();

$pocs_stmt = $pdo->prepare("SELECT * FROM client_contacts WHERE client_id = ?"); $pocs_stmt->execute([$client_id]);
$pocs = $pocs_stmt->fetchAll();

require_once '../../includes/header.php';
?>

<h1>My Profile</h1>

<form action="index.php" method="POST">
    <div class="widget-card">
        <h3>Company Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">Company Name</label>
                <input type="text" class="form-input" value="<?php echo ($client['company_type'] === 'Individual' && !empty($client['title'])) ? htmlspecialchars($client['title']) . ' ' . decrypt_data($client['company_name']) : decrypt_data($client['company_name']); ?>" readonly disabled>
            </div>
            <div class="form-group">
                <label class="form-label">Username</label>
                <input type="text" class="form-input" value="<?php echo $client['username']; ?>" readonly disabled>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Company Address *</label>
            <textarea name="company_address" class="form-input" required rows="3"><?php echo decrypt_data($client['company_address']); ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
            <div class="form-group">
                <label class="form-label">City *</label>
                <input type="text" name="city" class="form-input" required value="<?php echo $client['city']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">State *</label>
                <input type="text" name="state" class="form-input" required value="<?php echo $client['state']; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Country *</label>
                <input type="text" name="country" class="form-input" required value="<?php echo $client['country']; ?>">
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
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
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
