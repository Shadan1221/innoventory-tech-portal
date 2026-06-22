<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$client_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT c.*, u.username FROM clients c JOIN users u ON c.user_id = u.id WHERE c.id = ? AND c.is_deleted = 0");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

if (!$client) {
    die("Client not found.");
}

$emails = $pdo->prepare("SELECT * FROM client_emails WHERE client_id = ?"); $emails->execute([$client_id]);
$phones = $pdo->prepare("SELECT * FROM client_phones WHERE client_id = ?"); $phones->execute([$client_id]);
$contacts = $pdo->prepare("SELECT * FROM client_contacts WHERE client_id = ?"); $contacts->execute([$client_id]);

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1 style="display:flex; align-items:center; gap:12px;">
        <?php if (!empty($client['logo_path'])): ?>
            <img src="<?php echo asset($client['logo_path']); ?>" alt="" style="height:40px; border-radius:6px; border:1px solid var(--border-color);">
        <?php endif; ?>
        <span>
            <?php echo ($client['company_type'] === 'Individual' && !empty($client['title'])) ? htmlspecialchars($client['title']) . ' ' : ''; ?><?php echo sanitize(decrypt_data($client['company_name'])); ?>
            <?php if (!empty($client['friendly_name'])): ?>
                <small style="color:gray; font-size:60%;"> (<?php echo htmlspecialchars($client['friendly_name']); ?>)</small>
            <?php endif; ?>
        </span>
    </h1>
    <a href="list.php" class="btn btn-secondary" style="border: 1px solid var(--border-color); text-decoration: none; color: var(--text-color);">Back to List</a>
</div>

<div class="widget-card">
    <h3>Basic Info</h3>
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px; margin-bottom: 20px;">
        <p><strong>Onboarding Date:</strong><br><?php echo !empty($client['onboarding_date']) ? $client['onboarding_date'] : 'NA'; ?></p>
        <p><strong>Type:</strong><br><?php echo !empty($client['company_type']) ? $client['company_type'] : 'NA'; ?></p>
        <p><strong>Username:</strong><br><?php echo !empty($client['username']) ? $client['username'] : 'NA'; ?></p>
        <p><strong>Friendly Name:</strong><br><?php echo !empty($client['friendly_name']) ? htmlspecialchars($client['friendly_name']) : 'NA'; ?></p>
        <p><strong>City:</strong><br><?php echo !empty($client['city']) ? $client['city'] : 'NA'; ?></p>
        <p><strong>State:</strong><br><?php echo !empty($client['state']) ? $client['state'] : 'NA'; ?></p>
        <p><strong>Country:</strong><br><?php echo !empty($client['country']) ? $client['country'] : 'NA'; ?></p>
        <p><strong>PIN Code:</strong><br><?php echo !empty($client['pin_code']) ? htmlspecialchars($client['pin_code']) : 'NA'; ?></p>
        <p><strong>GST Number:</strong><br><?php echo !empty($client['gst_number']) ? $client['gst_number'] : 'NA'; ?></p>
        <p><strong>DPIIT Registered:</strong><br><?php echo !empty($client['dpiit_registered']) ? $client['dpiit_registered'] : 'NA'; ?></p>
        <p><strong>Valid Till:</strong><br><?php echo !empty($client['dpiit_valid_till']) ? $client['dpiit_valid_till'] : 'NA'; ?></p>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
        <div style="width: 100%; overflow: hidden; display: grid;">
            <p style="margin-bottom: 4px;"><strong>Company Address:</strong></p>
            <?php 
            $full_address = decrypt_data($client['company_address']); 
            $display_address = !empty($full_address) ? sanitize($full_address) : 'NA';
            ?>
            <div class="truncated-address" title="<?php echo htmlspecialchars($display_address); ?>" style="display: block; width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: help; font-size: 14px;">
                <?php echo $display_address; ?>
            </div>
        </div>
        <div style="width: 100%; overflow: hidden; display: grid;">
            <p style="margin-bottom: 4px;"><strong>Postal Address:</strong></p>
            <?php 
            $postal_addr_dec = !empty($client['postal_address']) ? decrypt_data($client['postal_address']) : ''; 
            $display_postal = !empty($postal_addr_dec) ? sanitize($postal_addr_dec) : 'Same as Company Address';
            ?>
            <div class="truncated-address" title="<?php echo htmlspecialchars($display_postal); ?>" style="display: block; width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: help; font-size: 14px;">
                <?php echo $display_postal; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($client['notes']) || !empty($client['description'])): ?>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; border-top: 1px solid var(--border-color); padding-top: 20px; margin-top: 20px;">
            <?php if (!empty($client['notes'])): ?>
                <div>
                    <p style="margin-bottom: 4px;"><strong>Notes:</strong></p>
                    <div style="font-size: 14px; color: var(--text-color); opacity: 0.9;"><?php echo nl2br(htmlspecialchars($client['notes'])); ?></div>
                </div>
            <?php endif; ?>
            <?php if (!empty($client['description'])): ?>
                <div>
                    <p style="margin-bottom: 4px;"><strong>Description:</strong></p>
                    <div style="font-size: 14px; color: var(--text-color); opacity: 0.9;"><?php echo nl2br(htmlspecialchars($client['description'])); ?></div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-top: 20px;">
    <div class="widget-card">
        <h3>Contact Info</h3>
        <strong>Emails:</strong><br>
        <?php 
        $email_count = 0;
        while($e = $emails->fetch()): 
            $email_val = decode_email_value($e['email']);
            echo !empty($email_val) ? sanitize($email_val) . '<br>' : ''; 
            $email_count++;
        endwhile; 
        if ($email_count === 0) echo 'NA<br>';
        ?>
        <br>
        <strong>Phones:</strong><br>
        <?php 
        $phone_count = 0;
        while($p = $phones->fetch()): 
            $phone_val = decrypt_data($p['phone']);
            echo !empty($phone_val) ? sanitize($phone_val) . '<br>' : ''; 
            $phone_count++;
        endwhile; 
        if ($phone_count === 0) echo 'NA<br>';
        ?>
    </div>
    <div class="widget-card">
        <h3>Point of Contacts (PoCs)</h3>
        <?php 
        $poc_count_disp = 0;
        while($c = $contacts->fetch()): 
            $poc_count_disp++;
            $poc_name = decrypt_data($c['name']);
            $poc_phone = decrypt_data($c['phone']);
            $poc_email = decrypt_data($c['email']);
        ?>
            <div style="margin-bottom: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 5px;">
                <strong>Name:</strong> <?php echo !empty($poc_name) ? sanitize($poc_name) : 'NA'; ?><br>
                <strong>Phone:</strong> <?php echo !empty($poc_phone) ? sanitize($poc_phone) : 'NA'; ?><br>
                <strong>Email:</strong> <?php echo !empty($poc_email) ? sanitize($poc_email) : 'NA'; ?>
            </div>
        <?php endwhile; ?>
        <?php if ($poc_count_disp === 0) echo '<p>NA</p>'; ?>
    </div>
</div>

<div class="widget-card" style="margin-top: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h3>File Management</h3>
        <div style="display: flex; gap: 10px;">
            <button onclick="document.getElementById('uploadSection').classList.toggle('hidden')" class="btn btn-secondary" style="padding: 5px 15px; font-size: 14px; background-color: var(--primary-blue); color: white; border: none; display: inline-flex; align-items: center; gap: 5px;">
                <svg style="width: 14px; height: 14px; fill: white;" viewBox="0 0 24 24"><path d="M9 16h6v-6h4l-7-7-7 7h4v6zm-4 2v2h14v-2H5z"/></svg>
                Upload New
            </button>
        </div>
    </div>

    <!-- Upload Section (Hidden by default) -->
    <div id="uploadSection" class="hidden" style="margin-bottom: 20px; padding: 20px; border: 1px dashed var(--border-color); border-radius: 12px; background: var(--bg-color);">
        <form action="file-action.php" method="POST" enctype="multipart/form-data" style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 15px; align-items: end;">
            <input type="hidden" name="action" value="upload">
            <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">File Type</label>
                <select name="file_type" class="form-input" required style="padding: 10px;">
                    <option value="TDS File">TDS File</option>
                    <option value="GST File">GST File</option>
                    <option value="NDA">NDA</option>
                    <option value="Agreement">Agreement</option>
                    <option value="Quotation">Quotation</option>
                    <option value="PAN Card">PAN Card</option>
                    <option value="Udhyam Registration">Udhyam Registration</option>
                    <option value="POA-Patent">POA-Patent</option>
                    <option value="POA-Trademark">POA-Trademark</option>
                    <option value="POA-Design">POA-Design</option>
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
                $files_active_stmt = $pdo->prepare("SELECT * FROM client_files WHERE client_id = ? AND (is_deleted = 0 OR is_deleted IS NULL)");
                $files_active_stmt->execute([$client_id]);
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
                                    <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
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
    $files_deleted_stmt = $pdo->prepare("SELECT * FROM client_files WHERE client_id = ? AND is_deleted = 1");
    $files_deleted_stmt->execute([$client_id]);
    $deleted_files = $files_deleted_stmt->fetchAll();
    $deleted_count = count($deleted_files);
    ?>
    <div style="margin-top: 20px;">
        <button onclick="document.getElementById('deletedFilesPanel').classList.toggle('hidden')" class="btn btn-secondary" style="padding: 5px 15px; font-size: 13px; background: none; border: 1px solid var(--border-color); color: var(--text-color);">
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
                                        <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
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

<?php require_once '../../includes/footer.php'; ?>
