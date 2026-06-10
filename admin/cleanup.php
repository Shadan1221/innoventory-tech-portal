<?php
require_once '../includes/auth.php';
require_admin();

// Extra safety: only full admin role is allowed to run cleanup
if ($_SESSION['role'] !== 'admin') {
    die("Access Denied: Only full administrators can perform system cleanup.");
}

require_once '../includes/db.php';
require_once '../includes/functions.php';

$success_data = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm_checkbox = isset($_POST['confirm_checkbox']) ? true : false;
    $confirm_text = isset($_POST['confirm_text']) ? trim($_POST['confirm_text']) : '';
    $delete_files = isset($_POST['delete_files']) ? true : false;

    if (!$confirm_checkbox) {
        $error = "You must check the confirmation checkbox.";
    } elseif ($confirm_text !== 'DELETE ALL DATA') {
        $error = "Please type 'DELETE ALL DATA' exactly to confirm.";
    } else {
        try {
            $pdo->beginTransaction();

            // Tables to truncate completely
            $tables_to_truncate = [
                'client_contacts',
                'client_emails',
                'client_files',
                'client_phones',
                'clients',
                'commission_payments',
                'commissions',
                'order_files',
                'order_status_history',
                'orders',
                'ott_customers',
                'payment_entries',
                'payments',
                'payments_client',
                'payments_vendor',
                'sub_admin_files',
                'sub_admins',
                'vendor_contacts',
                'vendor_emails',
                'vendor_files',
                'vendor_phones',
                'vendors'
            ];

            // Turn off foreign key checks to allow truncating parent tables
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

            $db_cleanup_stats = [];

            // Delete users who are not admins
            $stmt = $pdo->prepare("DELETE FROM users WHERE role != 'admin'");
            $stmt->execute();
            $deleted_users = $stmt->rowCount();
            if ($deleted_users > 0) {
                $db_cleanup_stats['users (non-admin accounts)'] = $deleted_users;
            }

            // Fetch list of tables that actually exist in the database to prevent "table not found" errors
            $existing_tables_stmt = $pdo->query("SHOW TABLES");
            $existing_tables = $existing_tables_stmt->fetchAll(PDO::FETCH_COLUMN);
            $existing_tables_lower = array_map('strtolower', $existing_tables);

            // Truncate operational tables if they exist
            foreach ($tables_to_truncate as $table) {
                if (in_array(strtolower($table), $existing_tables_lower)) {
                    $count = $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
                    if ($count > 0) {
                        $pdo->exec("TRUNCATE TABLE `$table`;");
                        $db_cleanup_stats[$table] = $count;
                    }
                }
            }

            // Re-enable foreign key checks
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            
            $pdo->commit();

            // Handle file deletion
            $files_deleted = 0;
            $dirs_deleted = 0;
            if ($delete_files) {
                $uploads_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
                
                function recursive_empty_dir($dir, $is_root = false) {
                    $f_count = 0;
                    $d_count = 0;
                    if (!is_dir($dir)) {
                        return ['files' => 0, 'dirs' => 0];
                    }
                    $items = scandir($dir);
                    foreach ($items as $item) {
                        if ($item === '.' || $item === '..') {
                            continue;
                        }
                        $path = $dir . DIRECTORY_SEPARATOR . $item;
                        if (is_dir($path)) {
                            $is_main_subfolder = ($is_root && in_array(strtolower($item), ['clients', 'vendors', 'sub-admins', 'orders', 'commissions', 'logs']));
                            
                            $sub = recursive_empty_dir($path, false);
                            $f_count += $sub['files'];
                            $d_count += $sub['dirs'];
                            
                            if (!$is_main_subfolder) {
                                if (@rmdir($path)) {
                                    $d_count++;
                                }
                            }
                        } else {
                            if ($item === '.gitignore' || $item === '.gitkeep') {
                                continue;
                            }
                            if (@unlink($path)) {
                                $f_count++;
                            }
                        }
                    }
                    return ['files' => $f_count, 'dirs' => $d_count];
                }

                $file_stats = recursive_empty_dir($uploads_dir, true);
                $files_deleted = $file_stats['files'];
                $dirs_deleted = $file_stats['dirs'];
            }

            $success_data = [
                'db_stats' => $db_cleanup_stats,
                'files_deleted' => $files_deleted,
                'dirs_deleted' => $dirs_deleted
            ];

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Cleanup Failed: " . $e->getMessage();
        }
    }
}

require_once '../includes/header.php';
?>

<style>
    .danger-card {
        background: var(--card-bg);
        border: 1px solid #fca5a5;
        border-radius: 8px;
        padding: 24px;
        margin-bottom: 30px;
        box-shadow: 0 4px 6px rgba(220, 38, 38, 0.05);
    }
    .danger-header {
        display: flex;
        align-items: center;
        gap: 12px;
        color: #dc2626;
        margin-bottom: 16px;
    }
    .danger-header h2 {
        margin: 0;
        font-size: 1.5rem;
    }
    .warning-text {
        color: var(--text-color);
        line-height: 1.6;
        margin-bottom: 20px;
        font-size: 14px;
    }
    .data-list {
        background: rgba(220, 38, 38, 0.05);
        border-radius: 6px;
        padding: 16px;
        margin-bottom: 20px;
        border-left: 4px solid #dc2626;
    }
    .data-list ul {
        margin: 0;
        padding-left: 20px;
    }
    .data-list li {
        margin-bottom: 8px;
        font-size: 14px;
        color: var(--text-color);
    }
    .form-group {
        margin-bottom: 20px;
    }
    .checkbox-label {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        font-weight: 500;
        margin-bottom: 15px;
    }
    .checkbox-label input[type="checkbox"] {
        width: 18px;
        height: 18px;
        cursor: pointer;
    }
    .text-input-confirm {
        width: 100%;
        max-width: 400px;
        padding: 10px 12px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-color);
        color: var(--text-color);
        font-size: 14px;
        margin-top: 6px;
    }
    .btn-danger-submit {
        background: #dc2626;
        color: white;
        padding: 12px 30px;
        border: none;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .btn-danger-submit:hover {
        background: #b91c1c;
    }
    .success-card {
        background: var(--card-bg);
        border: 1px solid #6ee7b7;
        border-radius: 8px;
        padding: 24px;
        margin-bottom: 30px;
        box-shadow: 0 4px 6px rgba(16, 185, 129, 0.05);
    }
    .success-header {
        display: flex;
        align-items: center;
        gap: 12px;
        color: #10b981;
        margin-bottom: 16px;
    }
    .success-header h2 {
        margin: 0;
        font-size: 1.5rem;
    }
    .stats-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 15px;
    }
    .stats-table th, .stats-table td {
        padding: 10px 12px;
        text-align: left;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .stats-table th {
        font-weight: 600;
        background: rgba(16, 185, 129, 0.05);
    }
</style>

<div style="margin-bottom: 30px;">
    <h1>System Cleanup</h1>
    <div style="font-size: 0.9em; color: gray;">Reset database operational data and delete uploaded files</div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px;"><?php echo $error; ?></div>
<?php endif; ?>

<?php if ($success_data): ?>
    <div class="success-card">
        <div class="success-header">
            <svg style="width: 28px; height: 28px; fill: currentColor;" viewBox="0 0 24 24">
                <path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z"/>
            </svg>
            <h2>System Cleanup Completed Successfully</h2>
        </div>
        <p class="warning-text" style="color: var(--text-color);">
            All database tables listed below have been truncated and auto-increments reset. Non-admin users have been deleted. Filesystem uploads have been cleared.
        </p>

        <h3>Database Cleanup Log:</h3>
        <table class="stats-table">
            <thead>
                <tr>
                    <th>Table Name / Description</th>
                    <th>Records Deleted</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($success_data['db_stats'])): ?>
                    <tr>
                        <td colspan="2" style="color: gray; text-align: center;">No records needed to be deleted from database.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($success_data['db_stats'] as $table => $count): ?>
                        <tr>
                            <td><code><?php echo htmlspecialchars($table); ?></code></td>
                            <td style="font-weight: bold; color: #dc2626;"><?php echo $count; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <h3 style="margin-top: 25px;">Filesystem Cleanup Log:</h3>
        <table class="stats-table">
            <thead>
                <tr>
                    <th>Asset Type</th>
                    <th>Count Deleted</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Uploaded Files (Images, PDF Certificates, Agreements, Invoices, Receipts, etc.)</td>
                    <td style="font-weight: bold; color: #dc2626;"><?php echo $success_data['files_deleted']; ?></td>
                </tr>
                <tr>
                    <td>File Directories (uid_XX, orders_XX, etc.)</td>
                    <td style="font-weight: bold; color: #dc2626;"><?php echo $success_data['dirs_deleted']; ?></td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top: 25px;">
            <a href="dashboard.php" class="btn-save" style="text-decoration: none; display: inline-block;">Return to Dashboard</a>
        </div>
    </div>
<?php else: ?>
    <div class="danger-card">
        <div class="danger-header">
            <svg style="width: 28px; height: 28px; fill: currentColor;" viewBox="0 0 24 24">
                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
            </svg>
            <h2>Warning: Irreversible Action</h2>
        </div>
        
        <p class="warning-text">
            You are about to permanently delete all operational data from this application. This action cannot be undone. Please make a full database backup before proceeding if you wish to keep any records.
        </p>

        <div class="data-list">
            <strong>The following data will be completely deleted:</strong>
            <ul style="margin-top: 10px;">
                <li>All Clients, Client Emails, Client Phones, Contacts & Client Files.</li>
                <li>All Vendors, Vendor Emails, Vendor Phones, Contacts, files & logos.</li>
                <li>All Sub-admin profiles, files & permissions.</li>
                <li>All Client and Vendor Users (Logins).</li>
                <li>All Orders, Order Files, and Status History.</li>
                <li>All Payments, Client Payments, Vendor Payments, and Transaction Records.</li>
                <li>All Commissions and Commission Payment Receipts.</li>
                <li>All OTT Subscription Customers.</li>
                <li>All uploaded documents, certificates, receipts, and client/vendor files from the server uploads directory.</li>
            </ul>
        </div>

        <div class="data-list" style="background: rgba(16, 185, 129, 0.05); border-left: 4px solid #10b981;">
            <strong style="color: #065f46;">The following data will be PRESERVED:</strong>
            <ul style="margin-top: 10px;">
                <li>All Admin User login accounts (including your account).</li>
                <li>System Lookup Data (Settings: Work Types).</li>
                <li>Authorization Control Configurations (Role/Section permissions).</li>
            </ul>
        </div>

        <form method="POST" style="margin-top: 25px;">
            <div class="form-group">
                <label class="checkbox-label">
                    <input type="checkbox" name="delete_files" value="1" checked>
                    <span>Also delete all uploaded files and empty folder structures under <code>uploads/</code></span>
                </label>
            </div>

            <div class="form-group">
                <label class="checkbox-label">
                    <input type="checkbox" name="confirm_checkbox" value="1" required>
                    <span style="color: #dc2626;">I understand that this action is permanent and irreversible.</span>
                </label>
            </div>

            <div class="form-group">
                <label class="form-label" style="display: block; font-weight: bold; margin-bottom: 6px;">
                    Type "DELETE ALL DATA" to confirm:
                </label>
                <input type="text" name="confirm_text" class="text-input-confirm" autocomplete="off" required placeholder="Type DELETE ALL DATA here">
            </div>

            <div style="margin-top: 30px;">
                <button type="submit" class="btn-danger-submit" onclick="return confirm('ARE YOU ABSOLUTELY SURE? This will wipe the database and all uploaded files!');">
                    <svg style="width: 20px; height: 20px; fill: currentColor;" viewBox="0 0 24 24">
                        <path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/>
                    </svg>
                    Confirm & Wipe All System Data
                </button>
                <a href="dashboard.php" class="btn-save" style="background: gray; text-decoration: none; display: inline-block; margin-left: 10px;">Cancel</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
