<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0)
    redirect('admin/vendors/list.php');

// Get Vendor Data
$stmt = $pdo->prepare("SELECT v.*, u.username FROM vendors v JOIN users u ON v.user_id = u.id WHERE v.id = ? AND v.is_deleted = 0");
$stmt->execute([$id]);
$vendor = $stmt->fetch();

if (!$vendor)
    redirect('admin/vendors/list.php');

// Get Emails
$stmt = $pdo->prepare("SELECT * FROM vendor_emails WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$emails = $stmt->fetchAll();

// Get Phones
$stmt = $pdo->prepare("SELECT * FROM vendor_phones WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$phones = $stmt->fetchAll();

// Get PoCs
$stmt = $pdo->prepare("SELECT * FROM vendor_contacts WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$pocs = $stmt->fetchAll();

// Get Files
$stmt = $pdo->prepare("SELECT * FROM vendor_files WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$files = $stmt->fetchAll();

require_once '../../includes/header.php';
?>

<div
    style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 30px; background: var(--card-bg); padding: 25px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: var(--shadow-sm);">
    <div style="display: flex; align-items: center; gap: 20px;">
        <?php if ($vendor['logo_path']): ?>
            <img src="<?php echo asset($vendor['logo_path']); ?>" alt="Logo"
                style="width: 80px; height: 80px; border-radius: 12px; object-fit: cover; border: 1px solid var(--border-color); background: white;">
        <?php else: ?>
            <div
                style="width: 80px; height: 80px; border-radius: 12px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; border: 1px solid var(--border-color);">
                <span
                    style="font-size: 24px; font-weight: bold; color: #94a3b8;"><?php echo strtoupper(substr(decrypt_data($vendor['company_name']), 0, 1)); ?></span>
            </div>
        <?php endif; ?>
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 5px;">
                <h1 style="margin: 0; font-size: 24px;">
                    <?php echo sanitize(decrypt_data($vendor['company_name'])); ?><?php if (!empty($vendor['friendly_name'])): ?>
                        <small
                            style="font-size:15px;color:#64748b;font-weight:500;">(<?php echo htmlspecialchars($vendor['friendly_name']); ?>)</small><?php endif; ?>
                </h1>
                <a href="list.php?company_type=<?php echo urlencode($vendor['company_type']); ?>"
                    style="text-decoration: none;">
                    <span
                        style="padding: 4px 12px; background: var(--primary-blue); color: white; border-radius: 50px; font-size: 12px; font-weight: 600; cursor: pointer;"
                        title="Filter by <?php echo $vendor['company_type']; ?>">
                        <?php echo $vendor['company_type']; ?>
                    </span>
                </a>
                <?php if ($vendor['startup_benefits'] === 'Yes'): ?>
                    <a href="list.php?startup_benefits=Yes" style="text-decoration: none;">
                        <span
                            style="padding: 4px 12px; background: #10b981; color: white; border-radius: 50px; font-size: 12px; font-weight: 600; cursor: pointer;"
                            title="Filter by DPIIT Enabled">
                            DPIIT Enabled
                        </span>
                    </a>
                <?php endif; ?>
            </div>
            <div style="display: flex; align-items: center; gap: 15px; color: #64748b; font-size: 14px;">
                <span>Username: <strong><?php echo $vendor['username']; ?></strong></span>
                <span>•</span>
                <span>ID: #V<?php echo str_pad($id, 4, '0', STR_PAD_LEFT); ?></span>
            </div>
        </div>
    </div>
    <div style="display: flex; gap: 10px;">
        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-primary"
            style="text-decoration: none; display: flex; align-items: center; gap: 8px; border-radius: 50px; padding: 10px 25px;">
            <svg style="width: 18px; height: 18px; fill: white;" viewBox="0 0 24 24">
                <path
                    d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z" />
            </svg>
            Edit Profile
        </a>
        <a href="list.php" class="btn btn-secondary"
            style="border: 1px solid var(--border-color); text-decoration: none; padding: 10px 20px; border-radius: 50px; color: var(--text-color);">Back</a>
    </div>
</div>

<div class="widget-card">
    <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 40px; padding: 10px;">
        <!-- Left Column: Company & Address -->
        <div>
            <h3 style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-top: 0;">Company
                Information</h3>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                <div>
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">Onboarding
                        Date</label>
                    <div style="font-weight: 500;"><?php echo date('d-M-Y', strtotime($vendor['onboarding_date'])); ?>
                    </div>
                </div>
                <div>
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">GST
                        Number</label>
                    <div style="font-weight: 500;"><?php echo $vendor['gst_number'] ?: 'N/A'; ?></div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 25px;">
                <div style="width: 100%; overflow: hidden; display: grid;">
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">Address</label>
                    <?php 
                    $full_address = decrypt_data($vendor['company_address']); 
                    $display_address = !empty($full_address) ? sanitize($full_address) : 'NA';
                    ?>
                    <div class="truncated-address" title="<?php echo htmlspecialchars($display_address); ?>" style="display: block; width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: help; font-size: 14px; font-weight: 500;">
                        <?php echo $display_address; ?>
                    </div>
                    <div style="margin-top: 5px; font-weight: bold; font-size: 13px;">
                        <?php echo $vendor['city'] . ', ' . $vendor['state'] . ', ' . $vendor['country']; ?><?php echo !empty($vendor['pin_code']) ? ' - ' . htmlspecialchars($vendor['pin_code']) : ''; ?>
                    </div>
                </div>
                <div style="width: 100%; overflow: hidden; display: grid;">
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">Postal Address</label>
                    <?php 
                    $postal_addr_dec = !empty($vendor['postal_address']) ? decrypt_data($vendor['postal_address']) : ''; 
                    $display_postal = !empty($postal_addr_dec) ? sanitize($postal_addr_dec) : 'Same as Company Address';
                    ?>
                    <div class="truncated-address" title="<?php echo htmlspecialchars($display_postal); ?>" style="display: block; width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: help; font-size: 14px; font-weight: 500;">
                        <?php echo $display_postal; ?>
                    </div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 25px;">
                <div>
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">Website</label>
                    <div style="font-weight: 500;">
                        <?php echo !empty($vendor['website']) ? '<a href="' . htmlspecialchars($vendor['website']) . '" target="_blank" style="color:var(--primary-blue);">' . htmlspecialchars($vendor['website']) . '</a>' : 'N/A'; ?>
                    </div>
                </div>
                <div>
                    <label
                        style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">UPI
                        ID</label>
                    <div style="font-weight: 500; display: flex; align-items: center; gap: 15px;">
                        <?php echo !empty($vendor['upi_id']) ? htmlspecialchars($vendor['upi_id']) : 'N/A'; ?>
                        <?php if (!empty($vendor['upi_qr_path'])): ?>
                            <a href="<?php echo asset($vendor['upi_qr_path']); ?>" target="_blank" title="View QR Code">
                                <img src="<?php echo asset($vendor['upi_qr_path']); ?>" alt="UPI QR" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px; border: 1px solid var(--border-color); cursor: zoom-in;">
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="grid-column: 1 / -1;">
                    <label style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; font-weight: 600;">Bank Details</label>
                    <?php 
                    $has_split_bank = !empty($vendor['bank_account_name']) || !empty($vendor['bank_account_number']) || !empty($vendor['bank_ifsc_code']) || !empty($vendor['bank_branch']);
                    if ($has_split_bank): 
                    ?>
                        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                            <div>
                                <span style="display: block; font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: 600;">Account Name</span>
                                <span style="font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($vendor['bank_account_name'] ?: 'N/A'); ?></span>
                            </div>
                            <div>
                                <span style="display: block; font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: 600;">Account Number</span>
                                <span style="font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($vendor['bank_account_number'] ?: 'N/A'); ?></span>
                            </div>
                            <div>
                                <span style="display: block; font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: 600;">IFSC Code</span>
                                <span style="font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($vendor['bank_ifsc_code'] ?: 'N/A'); ?></span>
                            </div>
                            <div>
                                <span style="display: block; font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: 600;">Branch</span>
                                <span style="font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($vendor['bank_branch'] ?: 'N/A'); ?></span>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="font-weight: 500; white-space: pre-wrap; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                            <?php echo !empty($vendor['bank_details']) ? nl2br(htmlspecialchars($vendor['bank_details'])) : 'N/A'; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column: Contacts -->
        <div style="border-left: 1px solid var(--border-color); padding-left: 40px;">
            <h3 style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-top: 0;">Contact
                Details</h3>

            <div style="margin-top: 20px;">
                <label
                    style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 8px; font-weight: 600;">Email
                    Addresses</label>
                <?php foreach ($emails as $e): ?>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <svg style="width: 14px; height: 14px; fill: #64748b;" viewBox="0 0 24 24">
                            <path
                                d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z" />
                        </svg>
                        <span style="font-size: 14px;"><?php echo sanitize(decode_email_value($e['email'])); ?></span>
                        <?php if ($e['is_primary']): ?><span
                                style="font-size: 10px; background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 4px; font-weight: 600;">Primary</span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div style="margin-top: 25px;">
                <label
                    style="display: block; color: #64748b; font-size: 12px; text-transform: uppercase; margin-bottom: 8px; font-weight: 600;">Phone
                    Numbers</label>
                <?php foreach ($phones as $p): ?>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <svg style="width: 14px; height: 14px; fill: #64748b;" viewBox="0 0 24 24">
                            <path
                                d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z" />
                        </svg>
                        <span style="font-size: 14px;"><?php echo decrypt_data($p['phone']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="widget-card" style="margin-top: 20px;">
    <h3>Work Expertise</h3>
    <div style="display: flex; flex-wrap: wrap; gap: 10px;">
        <?php
        $types = json_decode((string) ($vendor['work_types'] ?? ''), true) ?: [];
        foreach ($types as $t):
            if ($t === 'Others')
                continue;
            ?>
            <a href="list.php?work_type=<?php echo urlencode($t); ?>" style="text-decoration: none;">
                <span
                    style="background: #e0f2fe; color: #0369a1; padding: 6px 16px; border-radius: 50px; font-size: 13px; font-weight: 600; border: 1px solid #bae6fd; cursor: pointer;"
                    title="Click to filter by <?php echo $t; ?>">
                    <?php echo $t; ?>
                </span>
            </a>
        <?php endforeach; ?>

        <?php if (!empty($vendor['work_types_other'])): ?>
            <?php
            $others = explode(',', $vendor['work_types_other']);
            foreach ($others as $ot):
                if (empty(trim($ot)))
                    continue;
                ?>
                <a href="list.php?work_type=Others" style="text-decoration: none;">
                    <span
                        style="background: #fef3c7; color: #92400e; padding: 6px 16px; border-radius: 50px; font-size: 13px; font-weight: 600; border: 1px solid #fde68a; cursor: pointer;"
                        title="Click to filter by Others">
                        <?php echo trim($ot); ?>
                    </span>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (empty($types) && empty($vendor['work_types_other'])): ?>
            <span style="color: gray; font-style: italic;">No work expertise specified.</span>
        <?php endif; ?>
    </div>
</div>

<div class="widget-card" style="margin-top: 20px;">
    <h3>Points of Contact</h3>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 15px;">
        <?php foreach ($pocs as $poc): ?>
            <div style="border: 1px solid var(--border-color); padding: 15px; border-radius: 12px;">
                <h4 style="margin: 0 0 10px 0;"><?php echo decrypt_data($poc['name']); ?></h4>
                <p style="margin: 5px 0; font-size: 14px;"><strong>Expertise:</strong>
                    <?php echo $poc['area_of_expertise']; ?></p>
                <p style="margin: 5px 0; font-size: 14px;"><strong>Phone:</strong>
                    <?php echo decrypt_data($poc['phone']); ?></p>
                <p style="margin: 5px 0; font-size: 14px;"><strong>Email:</strong>
                    <?php echo decrypt_data($poc['email']); ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="widget-card" style="margin-top: 20px;">
    <h3>Uploaded Files</h3>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>File Type</th>
                    <th>Filename</th>
                    <th>Uploaded At</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($files as $f): ?>
                    <tr>
                        <td><span
                                style="background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600;"><?php echo $f['file_type']; ?></span>
                        </td>
                        <td><?php echo $f['original_name']; ?></td>
                        <td><?php echo date('d-M-Y H:i', strtotime($f['created_at'])); ?></td>
                        <td>
                            <a href="<?php echo asset($f['file_path']); ?>" download class="btn"
                                style="padding: 5px 10px; background: var(--primary-blue); color: white; text-decoration: none; font-size: 12px; border-radius: 4px; display: inline-flex; align-items: center; gap: 5px;">
                                <svg style="width: 14px; height: 14px; fill: white;" viewBox="0 0 24 24">
                                    <path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z" />
                                </svg>
                                Download
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div style="margin-top: 30px; font-size: 12px; color: gray; text-align: center;">
    Created: <?php echo date('d-M-Y H:i', strtotime($vendor['created_at'])); ?> |
    Last Updated: <?php echo date('d-M-Y H:i', strtotime($vendor['updated_at'])); ?>
</div>

<?php require_once '../../includes/footer.php'; ?>