<?php
require_once 'config.php';

/**
 * Encrypt sensitive data using AES-256-CBC
 */
function encrypt_data($data) {
    if (empty($data)) return $data;
    $method = 'AES-256-CBC';
    $key = hash('sha256', ENCRYPTION_KEY);
    $iv = substr(hash('sha256', ENCRYPTION_IV), 0, 16);
    return base64_encode(openssl_encrypt($data, $method, $key, 0, $iv));
}

/**
 * Decrypt data using AES-256-CBC
 */
function decrypt_data($data) {
    if (empty($data)) return $data;
    $method = 'AES-256-CBC';
    $key = hash('sha256', ENCRYPTION_KEY);
    $iv = substr(hash('sha256', ENCRYPTION_IV), 0, 16);
    return openssl_decrypt(base64_decode($data), $method, $key, 0, $iv);
}

/**
 * Get asset URL with base path
 */
function asset($path) {
    return BASE_PATH . '/' . ltrim($path, '/');
}

/**
 * Redirect to a given URL
 */
function redirect($url) {
    // If URL doesn't start with http, add base path
    if (!preg_match('/^https?:\/\//', $url)) {
        $url = BASE_PATH . '/' . ltrim($url, '/');
    }
    error_log("📍 redirect() called with URL: " . $url);
    error_log("📍 Session status: " . session_status() . " (PHP_SESSION_ACTIVE=" . PHP_SESSION_ACTIVE . ")");
    
    // Save session data before redirecting to ensure flash messages are persisted
    if (session_status() === PHP_SESSION_ACTIVE) {
        error_log("✓ Calling session_write_close()...");
        session_write_close();
        error_log("✓ session_write_close() completed");
    } else {
        error_log("⚠️ Session not active, skipping session_write_close()");
    }
    
    error_log("📍 Sending Location header to: " . $url);
    header("Location: " . $url);
    exit();
}

/**
 * Send headers to prevent browsers from caching authenticated pages.
 */
function send_no_cache_headers() {
    if (headers_sent()) {
        return;
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: 0');
}

/**
 * Fully destroy the active session and invalidate the session cookie.
 */
function destroy_user_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Sanitize input
 */
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Normalize email for storage/comparison.
 */
function normalize_email_value($email) {
    return strtolower(trim((string)$email));
}

/**
 * Decode stored email value; supports both plaintext and legacy encrypted values.
 */
function decode_email_value($stored_email) {
    $stored_email = trim((string)$stored_email);
    if ($stored_email === '') {
        return '';
    }

    if (filter_var($stored_email, FILTER_VALIDATE_EMAIL)) {
        return $stored_email;
    }

    $decrypted = decrypt_data($stored_email);
    if (is_string($decrypted)) {
        $decrypted = trim($decrypted);
        if (filter_var($decrypted, FILTER_VALIDATE_EMAIL)) {
            return $decrypted;
        }
    }

    return $stored_email;
}

/**
 * Ensure commissions.gst_percentage exists for deployments where migration was missed.
 */
function ensure_commissions_gst_percentage_column($pdo) {
    static $checked = false;
    if ($checked) {
        return true;
    }

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM commissions LIKE 'gst_percentage'");
        $exists = $stmt && $stmt->fetch();

        if (!$exists) {
            $pdo->exec("ALTER TABLE commissions ADD COLUMN gst_percentage DECIMAL(5,2) NOT NULL DEFAULT 18.00 AFTER amount_without_gst");
            $stmt = $pdo->query("SHOW COLUMNS FROM commissions LIKE 'gst_percentage'");
            $exists = $stmt && $stmt->fetch();
        }

        $checked = true;
        return (bool)$exists;
    } catch (Throwable $e) {
        error_log('Failed ensuring commissions.gst_percentage column: ' . $e->getMessage());
        return false;
    }
}

/**
 * Ensure users.password_change_required exists for deployments where migration was missed.
 */
function ensure_users_password_change_column($pdo) {
    static $checked = false;
    if ($checked) return true;

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_change_required'");
        if (!($stmt && $stmt->fetch())) {
            $pdo->exec("ALTER TABLE users ADD COLUMN password_change_required TINYINT(1) DEFAULT 0 AFTER role");
        }

        // Ensure role enum includes vendor and sub-admin
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'");
        $roleInfo = $stmt->fetch();
        if ($roleInfo && strpos($roleInfo['Type'], 'vendor') === false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'client', 'vendor', 'sub-admin') NOT NULL DEFAULT 'client'");
        }

        $checked = true;
        return true;
    } catch (Throwable $e) {
        error_log('Failed ensuring users.password_change_required column: ' . $e->getMessage());
        return false;
    }
}

/**
 * Ensure the core system schema (is_deleted columns, settings tables, etc) exists.
 */
function ensure_system_schema($pdo) {
    static $checked = false;
    if ($checked) return true;

    try {
        // Create order_files table if not exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS order_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            file_type VARCHAR(50) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            is_deleted TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        )");

        // Create order_status_history table if not exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS order_status_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            status VARCHAR(50) NOT NULL,
            status_date DATE,
            comment TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        )");

        // Create sub_admins table if not exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS `sub_admins` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `onboarding_date` DATE NOT NULL,
            `name` VARCHAR(255) NOT NULL,
            `email` VARCHAR(255) NOT NULL UNIQUE,
            `address` TEXT,
            `city` VARCHAR(100),
            `state` VARCHAR(100),
            `country` VARCHAR(100),
            `pan_number` VARCHAR(20),
            `term_of_work` ENUM('Full-time', 'Part-time', 'Contract', 'Internship') NOT NULL,
            `is_deleted` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        )");

        // Create sub_admin_files table if not exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS `sub_admin_files` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `sub_admin_id` INT NOT NULL,
            `file_type` VARCHAR(50) NOT NULL,
            `file_path` VARCHAR(255) NOT NULL,
            `original_name` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`sub_admin_id`) REFERENCES `sub_admins`(`id`) ON DELETE CASCADE
        )");

        $tables = [
            'users', 'clients', 'vendors',
            'client_emails', 'client_phones', 'client_contacts',
            'vendor_emails', 'vendor_phones', 'vendor_contacts',
            'settings_work_types'
        ];
        foreach ($tables as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if (!$stmt->fetch()) {
                if ($table === 'settings_work_types') {
                    $pdo->exec("CREATE TABLE `settings_work_types` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `name` VARCHAR(100) NOT NULL UNIQUE,
                        `is_deleted` TINYINT(1) DEFAULT 0,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )");
                    $pdo->exec("INSERT IGNORE INTO settings_work_types (name) VALUES ('Patents'), ('Trademarks'), ('Copyrights'), ('Designs'), ('Consultancy'), ('Others')");
                } else {
                    $pdo->exec("CREATE TABLE `$table` (id int primary key auto_increment)"); // Dummy creation if missing, but we expect columns to be added
                }
            }

            $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'is_deleted'");
            if (!($stmt && $stmt->fetch())) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `is_deleted` TINYINT(1) DEFAULT 0");
            }
        }

        // Ensure work types are seeded even if table already exists
        $stmt = $pdo->query("SELECT COUNT(*) FROM settings_work_types");
        if ($stmt->fetchColumn() == 0) {
            $pdo->exec("INSERT IGNORE INTO settings_work_types (name) VALUES ('Patents'), ('Trademarks'), ('Copyrights'), ('Designs'), ('Consultancy'), ('Others')");
        }

        // Ensure work_type ENUM includes the new values: 'Audit Service', 'Agreement drafting'
        $stmt = $pdo->query("SHOW COLUMNS FROM orders LIKE 'work_type'");
        $workTypeInfo = $stmt->fetch();
        if ($workTypeInfo && strpos($workTypeInfo['Type'], 'Audit Service') === false) {
            $pdo->exec("ALTER TABLE orders MODIFY COLUMN work_type ENUM('Patents','Trademarks','Copyrights','Designs','Consultancy','Audit Service','Agreement drafting','Others') NOT NULL");
        }

        // Ensure clients.company_type ENUM includes the new values: 'Foreign Company', 'Foreign MSME'
        $stmt = $pdo->query("SHOW COLUMNS FROM clients LIKE 'company_type'");
        $companyTypeInfo = $stmt->fetch();
        if ($companyTypeInfo && strpos($companyTypeInfo['Type'], 'Foreign Company') === false) {
            $pdo->exec("ALTER TABLE clients MODIFY COLUMN company_type ENUM('Startup','DPIIT','MSME','Small Entity','Large Entity','Individual','Foreign Company','Foreign MSME') NOT NULL");
        }

        // Auto-heal orders table columns (v3 migration)
        $columns_to_add = [
            'amount_to_pay_vendor' => "DECIMAL(15,2) DEFAULT 0.00 AFTER is_commission_eligible",
            'amount_paid_vendor' => "DECIMAL(15,2) DEFAULT 0.00 AFTER amount_to_pay_vendor",
            'vendor_payment_expected_date' => "DATE AFTER amount_paid_vendor",
            'vendor_expected_completion_date' => "DATE DEFAULT NULL AFTER vendor_payment_expected_date",
            'date_of_completion' => "DATE AFTER vendor_expected_completion_date",
            'application_number' => "VARCHAR(100) AFTER date_of_completion",
            'diary_date' => "DATE AFTER application_number",
            'date_filing_po' => "DATE AFTER diary_date",
            'lawyer_ref_number' => "VARCHAR(100) AFTER date_filing_po",
            'type_specific_data' => "JSON AFTER lawyer_ref_number"
        ];
        foreach ($columns_to_add as $col => $definition) {
            $stmt = $pdo->query("SHOW COLUMNS FROM orders LIKE '$col'");
            if (!($stmt && $stmt->fetch())) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN $col $definition");
            }
        }

        // Audio-feedback round 1 migration (2026-05-28): self-healing column/table adds.
        // Mirrors sql/migration_2026-05-28_feedback.sql so deployments don't need to run SQL manually.
        $feedback_columns = [
            'vendors' => [
                'friendly_name' => "VARCHAR(255) DEFAULT NULL AFTER company_name",
                'postal_address' => "TEXT DEFAULT NULL AFTER company_address",
                'pin_code'      => "VARCHAR(20)  DEFAULT NULL AFTER country",
                'website'       => "VARCHAR(255) DEFAULT NULL AFTER pin_code",
                'bank_details'  => "TEXT         DEFAULT NULL AFTER website",
                'bank_account_name'   => "VARCHAR(255) DEFAULT NULL AFTER bank_details",
                'bank_account_number' => "VARCHAR(100) DEFAULT NULL AFTER bank_account_name",
                'bank_ifsc_code'      => "VARCHAR(50)  DEFAULT NULL AFTER bank_account_number",
                'bank_branch'         => "VARCHAR(255) DEFAULT NULL AFTER bank_ifsc_code",
                'upi_id'        => "VARCHAR(255) DEFAULT NULL AFTER bank_branch",
            ],
            'clients' => [
                'friendly_name' => "VARCHAR(255) DEFAULT NULL AFTER company_name",
                'postal_address' => "TEXT DEFAULT NULL AFTER company_address",
                'pin_code'      => "VARCHAR(20)  DEFAULT NULL AFTER country",
                'logo_path'     => "VARCHAR(255) DEFAULT NULL",
            ],
            'orders' => [
                'friendly_name'        => "VARCHAR(255) DEFAULT NULL AFTER order_ref",
                'title'                => "VARCHAR(255) DEFAULT NULL",
                'description'          => "TEXT DEFAULT NULL",
                'notes'                => "TEXT DEFAULT NULL",
                'instructions_client'  => "TEXT DEFAULT NULL",
                'instructions_is'      => "TEXT DEFAULT NULL",
                'instructions_vendor'  => "TEXT DEFAULT NULL",
                'date_of_filing'       => "DATE DEFAULT NULL",
                'date_of_publish'      => "DATE DEFAULT NULL",
                'is_granted'           => "ENUM('Yes','No','Pending') NOT NULL DEFAULT 'Pending'",
                'review_status'        => "ENUM('Not Started','Under Review','Completed') NOT NULL DEFAULT 'Not Started'",
            ],
        ];
        foreach ($feedback_columns as $tbl => $cols) {
            foreach ($cols as $col => $definition) {
                $check = $pdo->query("SHOW COLUMNS FROM `$tbl` LIKE '$col'");
                if (!($check && $check->fetch())) {
                    $pdo->exec("ALTER TABLE `$tbl` ADD COLUMN `$col` $definition");
                }
            }
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS `order_applicants` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `order_id` INT NOT NULL,
            `applicant_type` ENUM('Company','Individual') NOT NULL DEFAULT 'Company',
            `full_name` VARCHAR(255) NOT NULL,
            `full_address` TEXT DEFAULT NULL,
            `pin_code` VARCHAR(20) DEFAULT NULL,
            `email` VARCHAR(255) DEFAULT NULL,
            `phone` VARCHAR(50) DEFAULT NULL,
            `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `order_id` (`order_id`),
            CONSTRAINT `order_applicants_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `order_inventors` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `order_id` INT NOT NULL,
            `full_name` VARCHAR(255) NOT NULL,
            `full_address` TEXT DEFAULT NULL,
            `pin_code` VARCHAR(20) DEFAULT NULL,
            `email` VARCHAR(255) DEFAULT NULL,
            `phone` VARCHAR(50) DEFAULT NULL,
            `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `order_id` (`order_id`),
            CONSTRAINT `order_inventors_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `custom_suggestions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `category` VARCHAR(50) NOT NULL,
            `value` VARCHAR(255) NOT NULL,
            `usage_count` INT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `category_value` (`category`,`value`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Seed new structured work types (idempotent)
        $pdo->exec("INSERT IGNORE INTO `settings_work_types` (`name`) VALUES
            ('DPIIT'),('Financial Services'),('HR Services'),('Company Registration'),('Co-working Space')");

        // Create reminders table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `reminders` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `order_id` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `description` TEXT,
            `reminder_date` DATE NOT NULL,
            `reminder_time` TIME NOT NULL,
            `delivery_type` ENUM('email', 'notification', 'both') NOT NULL DEFAULT 'both',
            `is_triggered` TINYINT(1) DEFAULT 0,
            `is_deleted` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Create reminder_recipient_configs table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `reminder_recipient_configs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `reminder_id` INT NOT NULL,
            `recipient_type` ENUM('client', 'vendor', 'admin') NOT NULL,
            `notification_title` VARCHAR(255) DEFAULT NULL,
            `notification_message` TEXT DEFAULT NULL,
            `email_subject` VARCHAR(255) DEFAULT NULL,
            `email_body` TEXT DEFAULT NULL,
            `selected_emails` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`reminder_id`) REFERENCES `reminders`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Create reminder_attachments table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `reminder_attachments` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `reminder_id` INT NOT NULL,
            `file_path` VARCHAR(255) NOT NULL,
            `original_name` VARCHAR(255) NOT NULL,
            `is_template` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`reminder_id`) REFERENCES `reminders`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Create notifications table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `notifications` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `message` TEXT NOT NULL,
            `order_ref` VARCHAR(100) DEFAULT NULL,
            `reminder_id` INT DEFAULT NULL,
            `is_read` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`reminder_id`) REFERENCES `reminders`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Create email_templates table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `email_templates` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(255) NOT NULL,
            `onboarding_date` DATE NOT NULL,
            `work_type` VARCHAR(100) DEFAULT NULL,
            `work_type_other` VARCHAR(255) DEFAULT NULL,
            `body` LONGTEXT NOT NULL,
            `is_deleted` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Create document_templates table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `document_templates` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(255) NOT NULL,
            `onboarding_date` DATE NOT NULL,
            `work_type` VARCHAR(100) DEFAULT NULL,
            `work_type_other` VARCHAR(255) DEFAULT NULL,
            `file_path` VARCHAR(255) NOT NULL,
            `original_name` VARCHAR(255) NOT NULL,
            `is_deleted` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $checked = true;
        return true;
    } catch (Throwable $e) {
        error_log('Failed ensuring system schema: ' . $e->getMessage());
        return false;
    }
}

/**
 * Fetch all active work types from settings
 */
function get_work_types($pdo) {
    ensure_system_schema($pdo);
    $stmt = $pdo->query("SELECT name FROM settings_work_types WHERE is_deleted = 0 ORDER BY id ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Canonical list of countries used by dropdowns across the app.
 */
function get_countries() {
    return [
        'India', 'Afghanistan', 'Australia', 'Bangladesh', 'Brazil', 'Canada', 'China', 'Egypt',
        'France', 'Germany', 'Indonesia', 'Iran', 'Iraq', 'Italy', 'Japan', 'Malaysia',
        'Mexico', 'Nepal', 'Netherlands', 'Pakistan', 'Philippines', 'Russia', 'Saudi Arabia',
        'Singapore', 'South Africa', 'South Korea', 'Spain', 'Sri Lanka', 'Thailand',
        'Turkey', 'United Arab Emirates', 'United Kingdom', 'United States'
    ];
}

/**
 * Render a <select> of countries. $extra adds attributes (e.g. required).
 */
function render_country_select($name, $selected = '', $extra = '', $include_blank = true) {
    $html = '<select name="' . htmlspecialchars($name) . '" class="form-input" ' . $extra . '>';
    if ($include_blank) {
        $html .= '<option value="">Select Country</option>';
    }
    foreach (get_countries() as $c) {
        $sel = ($selected === $c) ? 'selected' : '';
        $html .= '<option value="' . htmlspecialchars($c) . '" ' . $sel . '>' . htmlspecialchars($c) . '</option>';
    }
    $html .= '</select>';
    return $html;
}

/**
 * Item 3: Smart "Others" suggestions.
 * Fetch previously-entered custom values for a category (e.g. 'work_type'),
 * most-used first, for use in autosuggest <datalist> inputs.
 */
function get_custom_suggestions($pdo, $category, $limit = 50) {
    try {
        $stmt = $pdo->prepare("SELECT value FROM custom_suggestions WHERE category = ? ORDER BY usage_count DESC, value ASC LIMIT " . (int)$limit);
        $stmt->execute([$category]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Item 3: Remember a custom "Others" value so future users get it suggested.
 * Increments usage_count on repeat submissions.
 */
function save_custom_suggestion($pdo, $category, $value) {
    $value = trim((string)$value);
    if ($value === '') return;
    try {
        $stmt = $pdo->prepare("INSERT INTO custom_suggestions (category, value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE usage_count = usage_count + 1");
        $stmt->execute([$category, $value]);
    } catch (Throwable $e) {
        error_log('save_custom_suggestion failed: ' . $e->getMessage());
    }
}

/**
 * Render a <datalist>-backed text input for "Others" custom values with smart suggestions.
 */
function render_suggest_input($name, $list_id, $suggestions, $value = '', $placeholder = '', $extra = '') {
    $html = '<input type="text" name="' . htmlspecialchars($name) . '" list="' . htmlspecialchars($list_id) . '" autocomplete="off" class="form-input multi-suggest-input" value="' . htmlspecialchars($value) . '" placeholder="' . htmlspecialchars($placeholder) . '" ' . $extra . '>';
    $html .= '<datalist id="' . htmlspecialchars($list_id) . '" data-original-suggestions="' . htmlspecialchars(json_encode($suggestions)) . '">';
    foreach ($suggestions as $s) {
        $html .= '<option value="' . htmlspecialchars($s) . '"></option>';
    }
    $html .= '</datalist>';
    return $html;
}

/**
 * Backward compatibility alias for renamed schema function
 */
function ensure_contact_is_deleted_columns($pdo) {
    return ensure_system_schema($pdo);
}

/**
 * Item 12: Persist applicants (multiple, each with a type) for an order.
 * Pass $replace = true (edit flow) to clear the existing set first.
 */
function save_order_applicants($pdo, $order_id, $applicants, $replace = false) {
    if ($replace) {
        $pdo->prepare("DELETE FROM order_applicants WHERE order_id = ?")->execute([$order_id]);
    }
    if (!is_array($applicants)) return;
    $stmt = $pdo->prepare("INSERT INTO order_applicants (order_id, applicant_type, full_name, full_address, pin_code, email, phone) VALUES (?,?,?,?,?,?,?)");
    foreach ($applicants as $a) {
        if (!is_array($a)) continue;
        $name = trim($a['full_name'] ?? '');
        if ($name === '') continue; // skip blank rows
        $type = in_array($a['applicant_type'] ?? '', ['Company','Individual'], true) ? $a['applicant_type'] : 'Company';
        $stmt->execute([
            $order_id, $type, $name,
            trim($a['full_address'] ?? ''), trim($a['pin_code'] ?? ''),
            trim($a['email'] ?? ''), trim($a['phone'] ?? '')
        ]);
    }
}

/**
 * Item 12: Persist inventors (multiple, no type) for an order.
 */
function save_order_inventors($pdo, $order_id, $inventors, $replace = false) {
    if ($replace) {
        $pdo->prepare("DELETE FROM order_inventors WHERE order_id = ?")->execute([$order_id]);
    }
    if (!is_array($inventors)) return;
    $stmt = $pdo->prepare("INSERT INTO order_inventors (order_id, full_name, full_address, pin_code, email, phone) VALUES (?,?,?,?,?,?)");
    foreach ($inventors as $a) {
        if (!is_array($a)) continue;
        $name = trim($a['full_name'] ?? '');
        if ($name === '') continue;
        $stmt->execute([
            $order_id, $name,
            trim($a['full_address'] ?? ''), trim($a['pin_code'] ?? ''),
            trim($a['email'] ?? ''), trim($a['phone'] ?? '')
        ]);
    }
}

/**
 * Item 17: Seed/refresh the pending receivable (client) and payable (vendor)
 * payment records when an order is placed/updated, so pending amounts are tracked.
 * Keeps existing amount_received/amount_paid intact (only updates expected/decided).
 * Uses one row per order, matching admin/payments/record.php behaviour.
 */
function sync_order_pending_payments($pdo, $order_id, $client_id, $client_expected, $client_expected_date, $order_ref, $vendor_id, $vendor_decided, $vendor_paid_initial, $vendor_expected_date) {
    // CLIENT -> Pending Receivable
    if ($client_id && (float)$client_expected > 0) {
        $stmt = $pdo->prepare("SELECT id FROM payments_client WHERE order_id = ? AND is_deleted = 0");
        $stmt->execute([$order_id]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare("UPDATE payments_client SET amount_expected = ?, expected_payment_date = COALESCE(expected_payment_date, ?) WHERE id = ?")
                ->execute([$client_expected, $client_expected_date, $row['id']]);
        } else {
            $pdo->prepare("INSERT INTO payments_client (order_id, client_id, payment_date, amount_expected, amount_received, expected_payment_date, notes) VALUES (?,?,?,?,0,?,?)")
                ->execute([$order_id, $client_id, date('Y-m-d'), $client_expected, $client_expected_date, 'Auto-created on order placement']);
        }
    }
    // VENDOR -> Pending Payable
    if ($vendor_id && (float)$vendor_decided > 0) {
        $stmt = $pdo->prepare("SELECT id FROM payments_vendor WHERE order_id = ? AND is_deleted = 0");
        $stmt->execute([$order_id]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare("UPDATE payments_vendor SET amount_decided = ?, expected_payment_date = COALESCE(expected_payment_date, ?) WHERE id = ?")
                ->execute([$vendor_decided, $vendor_expected_date, $row['id']]);
        } else {
            $pdo->prepare("INSERT INTO payments_vendor (order_id, vendor_id, payment_date, amount_decided, amount_paid, expected_payment_date, notes) VALUES (?,?,?,?,?,?,?)")
                ->execute([$order_id, $vendor_id, date('Y-m-d'), $vendor_decided, (float)($vendor_paid_initial ?: 0), $vendor_expected_date, 'Auto-created on order placement']);
        }
    }
}

/**
 * Render the Applicants/Inventors dynamic repeater UI for order create/edit.
 * $applicants/$inventors are arrays of associative rows (from DB) for prefill.
 */
function render_order_parties_section($applicants = [], $inventors = []) {
    ob_start();
    ?>
    <div class="widget-card" style="margin-top: 20px;">
        <h3>Applicants &amp; Inventors</h3>

        <h4 style="margin-bottom:10px;">Applicants</h4>
        <div id="applicants_container"></div>
        <button type="button" class="btn btn-secondary" onclick="addApplicant()" style="margin-top:10px;border:1px solid var(--border-color);">+ Add Applicant</button>

        <h4 style="margin:25px 0 10px;">Inventors</h4>
        <div id="inventors_container"></div>
        <button type="button" class="btn btn-secondary" onclick="addInventor()" style="margin-top:10px;border:1px solid var(--border-color);">+ Add Inventor</button>
    </div>
    <script>
    function partyRow(kind, idx, data) {
        data = data || {};
        const typeField = kind === 'applicants' ? `
            <div class="form-group">
                <label class="form-label">Type *</label>
                <select name="${kind}[${idx}][applicant_type]" class="form-input">
                    <option value="Company" ${data.applicant_type==='Company'?'selected':''}>Company</option>
                    <option value="Individual" ${data.applicant_type==='Individual'?'selected':''}>Individual</option>
                </select>
            </div>` : '';
        return `
        <div class="party-row" style="border:1px solid var(--border-color);border-radius:8px;padding:15px;margin-bottom:12px;position:relative;">
            <button type="button" onclick="this.closest('.party-row').remove()" style="position:absolute;top:8px;right:8px;background:none;border:none;color:#dc3545;font-size:20px;cursor:pointer;" title="Remove">×</button>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:15px;">
                ${typeField}
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="${kind}[${idx}][full_name]" class="form-input" value="${(data.full_name||'').replace(/"/g,'&quot;')}">
                </div>
                <div class="form-group" style="grid-column:1/-1;">
                    <label class="form-label">Full Address${kind==='applicants'?' *':''}</label>
                    <textarea name="${kind}[${idx}][full_address]" class="form-input" rows="2">${data.full_address||''}</textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">PIN Code</label>
                    <input type="text" name="${kind}[${idx}][pin_code]" class="form-input" value="${(data.pin_code||'').replace(/"/g,'&quot;')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Email ID</label>
                    <input type="email" name="${kind}[${idx}][email]" class="form-input" value="${(data.email||'').replace(/"/g,'&quot;')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="${kind}[${idx}][phone]" class="form-input" value="${(data.phone||'').replace(/"/g,'&quot;')}">
                </div>
            </div>
        </div>`;
    }
    let applicantIdx = 0, inventorIdx = 0;
    function addApplicant(data) {
        document.getElementById('applicants_container').insertAdjacentHTML('beforeend', partyRow('applicants', applicantIdx++, data));
    }
    function addInventor(data) {
        document.getElementById('inventors_container').insertAdjacentHTML('beforeend', partyRow('inventors', inventorIdx++, data));
    }
    (function(){
        const apps = <?php echo json_encode(array_values($applicants)); ?>;
        const invs = <?php echo json_encode(array_values($inventors)); ?>;
        if (apps.length) { apps.forEach(a => addApplicant(a)); } else { addApplicant(); }
        if (invs.length) { invs.forEach(a => addInventor(a)); } else { addInventor(); }
    })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * Build a unique filename in a directory by appending timestamp.
 * If a collision still occurs, append an incrementing numeric suffix.
 */
function build_unique_filename($directory, $original_name, $prefix = '') {
    $base_name = pathinfo($original_name, PATHINFO_FILENAME);
    $extension = pathinfo($original_name, PATHINFO_EXTENSION);

    $safe_base = preg_replace('/[^a-zA-Z0-9._-]/', '_', $base_name);
    if ($safe_base === '' || $safe_base === null) {
        $safe_base = 'file';
    }

    $timestamp = date('Ymd_His');
    $candidate = $prefix . $safe_base . '_' . $timestamp;
    if ($extension !== '') {
        $candidate .= '.' . $extension;
    }

    $directory = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR;
    $counter = 1;
    while (file_exists($directory . $candidate)) {
        $candidate = $prefix . $safe_base . '_' . $timestamp . '_' . $counter;
        if ($extension !== '') {
            $candidate .= '.' . $extension;
        }
        $counter++;
    }

    return $candidate;
}

/**
 * Build a standardized upload directory for a user role and user id.
 * Result example: uploads/vendors/documents/uid_12/
 */
function get_structured_upload_paths($role, $user_id, $bucket = 'documents') {
    $role_map = [
        'admin' => 'admins',
        'client' => 'clients',
        'vendor' => 'vendors',
        'sub-admin' => 'sub-admins'
    ];

    $role_key = isset($role_map[$role]) ? $role_map[$role] : 'misc';
    $safe_bucket = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)$bucket);
    if ($safe_bucket === '' || $safe_bucket === null) {
        $safe_bucket = 'documents';
    }

    $uid_segment = 'uid_' . (int)$user_id;
    $relative_dir = 'uploads/' . $role_key . '/' . $safe_bucket . '/' . $uid_segment . '/';
    $absolute_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_dir);

    if (!is_dir($absolute_dir)) {
        mkdir($absolute_dir, 0777, true);
    }

    return [
        'relative_dir' => $relative_dir,
        'absolute_dir' => rtrim($absolute_dir, '/\\') . DIRECTORY_SEPARATOR,
    ];
}

/**
 * Generate a random OTP
 */
function generate_otp($length = 6) {
    return str_pad(rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
}

/**
 * Generate a random secure password
 */
function generate_random_password($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^*()-_=+';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

/**
 * Render Phone Input with Country Code Dropdown
 */
function render_phone_input($name = 'phones[]', $current_value = '', $required = false) {
    $common_codes = [
        '+91' => '🇮🇳 +91', '+1' => '🇺🇸 +1', '+44' => '🇬🇧 +44', '+61' => '🇦🇺 +61', '+971' => '🇦🇪 +971',
        '+1 ' => '🇨🇦 +1', '+49' => '🇩🇪 +49', '+33' => '🇫🇷 +33', '+81' => '🇯🇵 +81', '+86' => '🇨🇳 +86',
        '+34' => '🇪🇸 +34', '+39' => '🇮🇹 +39', '+7' => '🇷🇺 +7', '+55' => '🇧🇷 +55', '+27' => '🇿🇦 +27',
        '+65' => '🇸🇬 +65', '+60' => '🇲🇾 +60', '+66' => '🇹🇭 +66', '+62' => '🇮🇩 +62', '+82' => '🇰🇷 +82'
    ];
    
    // Extract country code from current value
    $selected_code = '+91';
    $number = $current_value;
    foreach ($common_codes as $code => $label) {
        if (strpos($current_value, $code) === 0) {
            $selected_code = $code;
            $number = substr($current_value, strlen($code));
            break;
        }
    }
    
    $req = $required ? 'required' : '';
    
    $html = '<div style="display:flex;gap:8px;margin-bottom:10px;">';
    $html .= '<select name="phone_codes[]" class="form-input" style="width:120px;" ' . $req . '>';
    foreach ($common_codes as $code => $label) {
        $sel = ($code == $selected_code) ? 'selected' : '';
        $html .= "<option value=\"$code\" $sel>$label</option>";
    }
    $html .= '</select>';
    $html .= '<input type="text" name="'.$name.'" class="form-input" value="'.htmlspecialchars($number).'" placeholder="Phone number" inputmode="numeric" pattern="[0-9\-]{7,20}" title="Enter 7-20 characters using only numbers and hyphen (-)" oninput="this.value=this.value.replace(/[^0-9-]/g,\'\');" ' . $req . '>';
    $html .= '</div>';
    
    return $html;
}

/**
 * Process Phone Input from POST
 */
function process_phone_input($codes, $numbers) {
    $processed = [];
    if (is_array($numbers)) {
        foreach ($numbers as $i => $num) {
            if (!empty($num)) {
                $code = isset($codes[$i]) ? $codes[$i] : '';
                $processed[] = $code . $num;
            }
        }
    }
    return $processed;
}

/**
 * Renders cascading location dropdowns (Country, State, City)
 */
function render_location_selects($country = '', $state = '', $city = '') {
    $countries = [
        'India', 'Afghanistan', 'Australia', 'Bangladesh', 'Brazil', 'Canada', 'China', 'Egypt', 
        'France', 'Germany', 'Indonesia', 'Iran', 'Iraq', 'Italy', 'Japan', 'Malaysia', 
        'Mexico', 'Nepal', 'Netherlands', 'Pakistan', 'Philippines', 'Russia', 'Saudi Arabia', 
        'Singapore', 'South Africa', 'South Korea', 'Spain', 'Sri Lanka', 'Thailand', 
        'Turkey', 'United Arab Emirates', 'United Kingdom', 'United States'
    ];
    
    ob_start();
    ?>
    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
        <div class="form-group">
            <label class="form-label">Country *</label>
            <select name="country" class="form-input country-select" required>
                <option value="">Select Country</option>
                <?php foreach ($countries as $c): ?>
                    <option value="<?php echo $c; ?>" <?php echo $country === $c ? 'selected' : ''; ?>><?php echo $c; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">State *</label>
            <select name="state" class="form-input state-select" required data-selected="<?php echo htmlspecialchars($state); ?>" <?php echo empty($state) ? 'disabled' : ''; ?>>
                <?php if ($state): ?>
                    <option value="<?php echo htmlspecialchars($state); ?>" selected><?php echo htmlspecialchars($state); ?></option>
                <?php else: ?>
                    <option value="">Select State</option>
                <?php endif; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">City *</label>
            <select name="city" class="form-input city-select" required data-selected="<?php echo htmlspecialchars($city); ?>" <?php echo empty($city) ? 'disabled' : ''; ?>>
                <?php if ($city): ?>
                    <option value="<?php echo htmlspecialchars($city); ?>" selected><?php echo htmlspecialchars($city); ?></option>
                <?php else: ?>
                    <option value="">Select City</option>
                <?php endif; ?>
            </select>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render Phone Input for nested fields (like PoCs)
 */
function render_phone_input_nested($name, $code_name, $current_value = '', $required = false) {
    $common_codes = [
        '+91' => '🇮🇳 +91', '+1' => '🇺🇸 +1', '+44' => '🇬🇧 +44', '+61' => '🇦🇺 +61', '+971' => '🇦🇪 +971',
        '+1 ' => '🇨🇦 +1', '+49' => '🇩🇪 +49', '+33' => '🇫🇷 +33', '+81' => '🇯🇵 +81', '+86' => '🇨🇳 +86',
        '+34' => '🇪🇸 +34', '+39' => '🇮🇹 +39', '+7' => '🇷🇺 +7', '+55' => '🇧🇷 +55', '+27' => '🇿🇦 +27',
        '+65' => '🇸🇬 +65', '+60' => '🇲🇾 +60', '+66' => '🇹🇭 +66', '+62' => '🇮🇩 +62', '+82' => '🇰🇷 +82'
    ];
    
    $selected_code = '+91';
    $number = $current_value;
    foreach ($common_codes as $code => $label) {
        if (!empty($current_value) && strpos($current_value, $code) === 0) {
            $selected_code = $code;
            $number = substr($current_value, strlen($code));
            break;
        }
    }
    
    $req = $required ? 'required' : '';
    
    $html = '<div style="display:flex;gap:8px;margin-bottom:10px;">';
    $html .= '<select name="'.$code_name.'" class="form-input" style="width:120px;" ' . $req . '>';
    foreach ($common_codes as $code => $label) {
        $sel = ($code == $selected_code) ? 'selected' : '';
        $html .= "<option value=\"$code\" $sel>$label</option>";
    }
    $html .= '</select>';
    $html .= '<input type="text" name="'.$name.'" class="form-input" value="'.htmlspecialchars($number).'" placeholder="Phone number" inputmode="numeric" pattern="[0-9\-]{7,20}" title="Enter 7-20 characters using only numbers and hyphen (-)" oninput="this.value=this.value.replace(/[^0-9-]/g,\'\');" ' . $req . '>';
    $html .= '</div>';
    
    return $html;
}

/**
 * Mock function to send OTP email
 */
function send_otp_email($email, $otp) {
    $subject = 'Your OTP for ' . SITE_NAME;
    $message = '<p>Your OTP is: <strong>' . sanitize((string) $otp) . '</strong></p>'
        . '<p>This OTP is valid for 10 minutes.</p>';

    $sent = send_email($email, $subject, $message, true);
    if (!$sent) {
        // Keep a server-side trace for troubleshooting if SMTP fails.
        error_log("OTP send failed for $email. OTP: $otp");
    }

    return $sent;
}

/**
 * Send email using live SMTP server
 */
function load_phpmailer() {
    static $is_loaded = null;

    if ($is_loaded !== null) {
        return $is_loaded;
    }

    // Preferred path: Composer autoloader at project root.
    $composer_autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (file_exists($composer_autoload)) {
        require_once $composer_autoload;
    }

    // Optional fallback if PHPMailer is manually copied under includes/vendor/phpmailer/src.
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        $manual_base = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'phpmailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        if (file_exists($manual_base . 'Exception.php') && file_exists($manual_base . 'PHPMailer.php')) {
            require_once $manual_base . 'Exception.php';
            require_once $manual_base . 'PHPMailer.php';
            if (file_exists($manual_base . 'SMTP.php')) {
                require_once $manual_base . 'SMTP.php';
            }
        }
    }

    $is_loaded = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
    if (!$is_loaded) {
        error_log('PHPMailer not found. Run: composer require phpmailer/phpmailer');
    }

    return $is_loaded;
}

function send_email($to, $subject, $message, $is_html = true) {
    // Keep behavior explicit: when defaults are unchanged, skip live send.
    if (SMTP_HOST === 'smtp.gmail.com' && SMTP_PASS === 'your-app-password') {
        return false;
    }

    if (load_phpmailer()) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            // Keep transactional flows responsive even when SMTP is slow/unreachable.
            $mail->Timeout = 12;
            $mail->SMTPKeepAlive = false;
            $mail->SMTPSecure = ((int) SMTP_PORT === 465)
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) SMTP_PORT;

            $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
            $mail->addAddress($to);
            $mail->isHTML($is_html);
            $mail->Subject = $subject;
            $mail->Body = $message;
            if ($is_html) {
                $mail->AltBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $message)));
            }

            return $mail->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log("PHPMailer Error: " . $e->getMessage() . " (Target: $to, Subject: $subject)");
            return false;
        } catch (\Throwable $e) {
            error_log("General Mail Error: " . $e->getMessage() . " (Target: $to, Subject: $subject)");
            return false;
        }
    }

    // Last fallback for environments with local mail transport configured.
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= ($is_html ? "Content-type:text/html;charset=UTF-8" : "Content-type:text/plain;charset=UTF-8") . "\r\n";
    $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">" . "\r\n";
    return @mail($to, $subject, $message, $headers);
}

/**
 * Resolve the primary email for a given app user/role.
 */
function get_primary_email_by_user($pdo, $user_id, $role) {
    try {
        if ($role === 'client') {
            $stmt = $pdo->prepare("SELECT ce.email
                FROM clients c
                JOIN client_emails ce ON ce.client_id = c.id
                WHERE c.user_id = ? AND c.is_deleted = 0 AND ce.is_deleted = 0
                ORDER BY ce.is_primary DESC, ce.id ASC
                LIMIT 1");
            $stmt->execute([(int)$user_id]);
            $row = $stmt->fetch();
            return $row ? decode_email_value($row['email']) : null;
        }

        if ($role === 'vendor') {
            $stmt = $pdo->prepare("SELECT ve.email
                FROM vendors v
                JOIN vendor_emails ve ON ve.vendor_id = v.id
                WHERE v.user_id = ? AND v.is_deleted = 0 AND ve.is_deleted = 0
                ORDER BY ve.is_primary DESC, ve.id ASC
                LIMIT 1");
            $stmt->execute([(int)$user_id]);
            $row = $stmt->fetch();
            return $row ? decode_email_value($row['email']) : null;
        }

        if ($role === 'sub-admin') {
            $stmt = $pdo->prepare("SELECT email FROM sub_admins WHERE user_id = ? AND is_deleted = 0 LIMIT 1");
            $stmt->execute([(int)$user_id]);
            $row = $stmt->fetch();
            return $row ? $row['email'] : null;
        }

        if ($role === 'admin') {
            $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$user_id]);
            $username = (string)$stmt->fetchColumn();
            if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
                return $username;
            }
            // Fallback to global admin email if username is not an email
            return defined('ADMIN_REMINDER_EMAIL') ? ADMIN_REMINDER_EMAIL : null;
        }

        return null;
    } catch (Throwable $e) {
        error_log("Failed resolving primary email by user ($user_id, $role): " . $e->getMessage());
        return null;
    }
}

/**
 * Resolve the primary email for a client/vendor record id.
 */
function get_primary_email_by_entity($pdo, $entity_type, $entity_id) {
    try {
        if ($entity_type === 'client') {
            $stmt = $pdo->prepare("SELECT email FROM client_emails WHERE client_id = ? AND is_deleted = 0 ORDER BY is_primary DESC, id ASC LIMIT 1");
            $stmt->execute([(int)$entity_id]);
            $enc = $stmt->fetchColumn();
            return $enc ? decode_email_value($enc) : null;
        }

        if ($entity_type === 'vendor') {
            $stmt = $pdo->prepare("SELECT email FROM vendor_emails WHERE vendor_id = ? AND is_deleted = 0 ORDER BY is_primary DESC, id ASC LIMIT 1");
            $stmt->execute([(int)$entity_id]);
            $enc = $stmt->fetchColumn();
            return $enc ? decode_email_value($enc) : null;
        }

        return null;
    } catch (Throwable $e) {
        error_log('Failed resolving primary email by entity: ' . $e->getMessage());
        return null;
    }
}

/**
 * Send a password-changed confirmation mail to the currently affected user.
 */
function send_password_changed_email_for_user($pdo, $user_id, $role) {
    try {
        $to = get_primary_email_by_user($pdo, $user_id, $role);
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $subject = 'Password Changed Successfully - ' . SITE_NAME;
        $message = '<p>Your account password was changed successfully.</p>'
            . '<p>If you did not perform this action, please contact support immediately.</p>'
            . '<p>Time: ' . date('Y-m-d H:i:s') . '</p>';
        return send_email($to, $subject, $message, true);
    } catch (Throwable $e) {
        error_log('Failed sending password changed email: ' . $e->getMessage());
        return false;
    }
}

/**
 * Notify admin when a non-admin actor performs a major change.
 */
function send_admin_major_change_notification($actor_role, $actor_user_id, $change_title, $change_details_html = '') {
    try {
        $to = ADMIN_REMINDER_EMAIL;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $subject = 'Major Change Alert: ' . $change_title;
        $message = '<h3>Major Change Notification</h3>'
            . '<p><strong>Actor Role:</strong> ' . sanitize((string)$actor_role) . '</p>'
            . '<p><strong>Actor User ID:</strong> ' . (int)$actor_user_id . '</p>'
            . '<p><strong>Change:</strong> ' . sanitize((string)$change_title) . '</p>'
            . '<p><strong>Time:</strong> ' . date('Y-m-d H:i:s') . '</p>';

        if (!empty($change_details_html)) {
            $message .= '<div>' . $change_details_html . '</div>';
        }

        return send_email($to, $subject, $message, true);
    } catch (Throwable $e) {
        error_log('Failed sending admin major change notification: ' . $e->getMessage());
        return false;
    }
}

/**
 * Send payment status mail to involved party and admin.
 */
function send_payment_status_notifications($pdo, $payment_type, array $payload) {
    try {
        if (!in_array($payment_type, ['client', 'vendor'], true)) {
            return false;
        }

        $entity_id = isset($payload['entity_id']) ? (int)$payload['entity_id'] : 0;
        $party_email = get_primary_email_by_entity($pdo, $payment_type, $entity_id);
        $admin_email = ADMIN_REMINDER_EMAIL;

        $order_ref = sanitize((string)($payload['order_ref'] ?? 'N/A'));
        $party_name = sanitize((string)($payload['party_name'] ?? ''));
        $transaction_amount = number_format((float)($payload['transaction_amount'] ?? 0), 2);
        $total_expected = number_format((float)($payload['total_expected'] ?? 0), 2);
        $total_received = number_format((float)($payload['total_received'] ?? 0), 2);
        $total_pending = number_format((float)($payload['total_pending'] ?? 0), 2);
        $expected_payment_date = sanitize((string)($payload['expected_payment_date'] ?? ''));
        $mode = sanitize((string)($payload['mode_of_payment'] ?? ''));
        $reference = sanitize((string)($payload['reference_number'] ?? ''));

        $is_due = (!empty($expected_payment_date) && $expected_payment_date < date('Y-m-d') && ((float)($payload['total_pending'] ?? 0) > 0));

        $subject = ucfirst($payment_type) . ' Payment Update - Order ' . $order_ref;
        $message = '<h3>Payment Status Update</h3>'
            . '<p><strong>Order Ref:</strong> ' . $order_ref . '</p>'
            . '<p><strong>' . ucfirst($payment_type) . ':</strong> ' . $party_name . '</p>'
            . '<p><strong>Transaction Amount:</strong> INR ' . $transaction_amount . '</p>'
            . '<p><strong>Total Expected/Decided:</strong> INR ' . $total_expected . '</p>'
            . '<p><strong>Total Received/Paid:</strong> INR ' . $total_received . '</p>'
            . '<p><strong>Total Pending:</strong> INR ' . $total_pending . '</p>'
            . '<p><strong>Expected Payment Date:</strong> ' . ($expected_payment_date ?: 'N/A') . '</p>'
            . '<p><strong>Mode:</strong> ' . ($mode ?: 'N/A') . '</p>'
            . '<p><strong>Reference:</strong> ' . ($reference ?: 'N/A') . '</p>';

        if ($is_due) {
            $message .= '<p style="color:#dc3545;"><strong>Status:</strong> Due (pending beyond expected date)</p>';
        } elseif ((float)($payload['total_pending'] ?? 0) <= 0) {
            $message .= '<p style="color:#10b981;"><strong>Status:</strong> Fully settled</p>';
        } else {
            $message .= '<p style="color:#f59e0b;"><strong>Status:</strong> Pending</p>';
        }

        $sent_any = false;
        if ($party_email && filter_var($party_email, FILTER_VALIDATE_EMAIL)) {
            $sent_any = send_email($party_email, $subject, $message, true) || $sent_any;
        }
        if ($admin_email && filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
            $sent_any = send_email($admin_email, '[Admin Copy] ' . $subject, $message, true) || $sent_any;
        }

        return $sent_any;
    } catch (Throwable $e) {
        error_log('Failed sending payment status notifications: ' . $e->getMessage());
        return false;
    }
}

/**
 * Check if user is logged in
 */
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

/**
 * Check if user is admin
 */
function is_admin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Set a flash message
 */
function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
    error_log("✓ set_flash called: type=" . $type . ", message=" . $message);
    error_log("✓ Session flash data set: " . json_encode($_SESSION['flash']));
}

/**
 * Get and clear flash message
 */
function get_flash() {
    error_log("🔍 get_flash called. Session flash isset: " . (isset($_SESSION['flash']) ? 'YES' : 'NO'));
    error_log("📋 Full session array: " . json_encode($_SESSION));
    
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        error_log("✓ Flash message found: " . json_encode($flash));
        unset($_SESSION['flash']);
        error_log("✓ Flash message unset from session");
        return $flash;
    }
    error_log("⚠️ No flash message in session");
    return null;
}
/**
 * Get Financial Year date range
 * FY 2024-25 = April 1, 2024 to March 31, 2025
 */
function get_fy_date_range($fy_string) {
    $parts = explode('-', $fy_string);
    if (count($parts) !== 2) return null;
    
    $start_year = (int)$parts[0];
    // Short year to full year (e.g. 25 -> 2025)
    $end_year = (int)(substr($start_year, 0, 2) . $parts[1]);
    
    return [
        'from' => "$start_year-04-01",
        'to' => "$end_year-03-31"
    ];
}

/**
 * Get permission for a field in a section for a role
 */
function get_field_permission($role, $section, $field_name) {
    global $pdo;
    static $permissions_cache = [];
    
    if ($role === 'admin') {
        return ['read' => 1, 'write' => 1, 'hide' => 0];
    }
    
    // Cache all permissions for this role and section at once if not already done
    $group_cache_key = "{$role}_{$section}";
    if (!isset($permissions_cache[$group_cache_key])) {
        try {
            $stmt = $pdo->prepare("SELECT field_name, can_read, can_write, is_hidden FROM authorization_controls WHERE role = ? AND section = ?");
            $stmt->execute([$role, $section]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $permissions_cache[$group_cache_key] = [];
            foreach ($results as $row) {
                $permissions_cache[$group_cache_key][$row['field_name']] = [
                    'read' => (int)$row['can_read'],
                    'write' => (int)$row['can_write'],
                    'hide' => (int)$row['is_hidden']
                ];
            }
        } catch (PDOException $e) {
            $permissions_cache[$group_cache_key] = [];
        }
    }
    
    if (isset($permissions_cache[$group_cache_key][$field_name])) {
        return $permissions_cache[$group_cache_key][$field_name];
    }
    
    // Default permissions if not set in DB
    return ['read' => 1, 'write' => 1, 'hide' => 0];
}

/**
 * Check if a field should be hidden for the current user
 */
function is_field_hidden($section, $field_name) {
    if (!isset($_SESSION['role'])) return true;
    if ($_SESSION['role'] === 'admin') return false;
    $p = get_field_permission($_SESSION['role'], $section, $field_name);
    return $p['hide'] === 1 || $p['read'] === 0;
}

/**
 * Check if a field should be read-only for the current user
 */
function is_field_readonly($section, $field_name) {
    if (!isset($_SESSION['role'])) return true;
    if ($_SESSION['role'] === 'admin') return false;
    $p = get_field_permission($_SESSION['role'], $section, $field_name);
    return $p['write'] === 0;
}


/**
 * Get current Financial Year string
 */
function get_current_fy() {
    $year = (int)date('Y');
    $month = (int)date('n');
    
    if ($month >= 4) {
        return $year . '-' . substr($year + 1, 2);
    } else {
        return ($year - 1) . '-' . substr($year, 2);
    }
}

/**
 * Get last N Financial Year strings
 */
function get_last_n_fys($n = 5) {
    $fys = [];
    $current_fy = get_current_fy();
    $start_year = (int)explode('-', $current_fy)[0];
    
    for ($i = 0; $i < $n; $i++) {
        $year = $start_year - $i;
        $fys[] = $year . '-' . substr($year + 1, 2);
    }
    
    return $fys;
}

/**
 * Render comma-separated strings as small badges
 */
function render_badges($string, $color = 'var(--primary-blue)') {
    if (empty($string)) return '—';
    $items = explode(',', $string);
    $html = '<div style="display: flex; flex-wrap: wrap; gap: 5px;">';
    foreach ($items as $item) {
        $item = trim($item);
        if ($item === '') continue;
        $html .= '<span style="display: inline-block; padding: 2px 8px; background: ' . $color . '15; color: ' . $color . '; border: 1px solid ' . $color . '30; border-radius: 4px; font-size: 11px; font-weight: 600; white-space: nowrap;">' . sanitize($item) . '</span>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Ensure payments + commissions schema exists to avoid runtime 500 on production drift.
 */
function ensure_finance_schema($pdo) {
    static $checked = false;
    static $result = false;

    if ($checked) {
        return $result;
    }

    $checked = true;

    try {
        $column_exists = function ($table, $column) use ($pdo) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $stmt->execute([$table, $column]);
            return (int)$stmt->fetchColumn() > 0;
        };

        if (!$column_exists('orders', 'is_commission_eligible')) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN is_commission_eligible TINYINT(1) NOT NULL DEFAULT 0 AFTER vendor_onboarding_date");
        }

        // Use non-generated pending columns for broad MySQL compatibility.
        $pdo->exec("CREATE TABLE IF NOT EXISTS payments_client (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            client_id INT NOT NULL,
            payment_date DATE NOT NULL,
            amount_expected DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_pending DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            expected_payment_date DATE DEFAULT NULL,
            last_payment_date DATE DEFAULT NULL,
            invoice_number VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS payments_vendor (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            vendor_id INT NOT NULL,
            vendor_ref_number VARCHAR(100) DEFAULT NULL,
            payment_date DATE NOT NULL,
            amount_decided DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_pending DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            expected_payment_date DATE DEFAULT NULL,
            last_payment_date DATE DEFAULT NULL,
            invoice_number VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS payment_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_type ENUM('client','vendor') NOT NULL,
            payment_record_id INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            payment_date DATE NOT NULL,
            mode_of_payment VARCHAR(100) DEFAULT NULL,
            reference_number VARCHAR(255) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS commissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            invoice_number VARCHAR(100) NOT NULL,
            invoice_file_path VARCHAR(255) DEFAULT NULL,
            invoice_original_name VARCHAR(255) DEFAULT NULL,
            amount_with_gst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_without_gst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            gst_percentage DECIMAL(5,2) NOT NULL DEFAULT 18.00,
            payment_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            mode_of_payment VARCHAR(100) DEFAULT NULL,
            point_of_contact VARCHAR(255) DEFAULT NULL,
            expected_payment_date DATE DEFAULT NULL,
            friendly_note TEXT DEFAULT NULL,
            total_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total_pending DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            is_fully_paid TINYINT(1) NOT NULL DEFAULT 0,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS commission_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            commission_id INT NOT NULL,
            amount_paid DECIMAL(12,2) NOT NULL,
            payment_date DATE NOT NULL,
            mode_of_payment VARCHAR(100) NOT NULL,
            receipt_file_path VARCHAR(255) DEFAULT NULL,
            receipt_original_name VARCHAR(255) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (commission_id) REFERENCES commissions(id) ON DELETE CASCADE
        )");

        if (!$column_exists('commissions', 'gst_percentage')) {
            $pdo->exec("ALTER TABLE commissions ADD COLUMN gst_percentage DECIMAL(5,2) NOT NULL DEFAULT 18.00 AFTER amount_without_gst");
        }

        $result = true;
        return true;
    } catch (Throwable $e) {
        error_log('ensure_finance_schema failed: ' . $e->getMessage());
        $result = false;
        return false;
    }
}

/**
 * Send an email using PHPMailer (supporting attachments).
 */
function send_email_with_attachments($to, $subject, $message, $attachments = [], $is_html = true) {
    if (SMTP_HOST === 'smtp.gmail.com' && SMTP_PASS === 'your-app-password') {
        // If SMTP is not set up, we write a copy to the filesystem as a fallback reminder log
        $log_dir = dirname(__DIR__) . '/uploads/logs/reminders/';
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0777, true);
        }
        $filename = 'email_reminder_' . date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $to) . '.html';
        $log_content = "<h3>Email to: " . htmlspecialchars($to) . "</h3>";
        $log_content .= "<h4>Subject: " . htmlspecialchars($subject) . "</h4>";
        $log_content .= "<hr><div style='padding: 10px; border: 1px solid #ddd; background: #fafafa;'>" . $message . "</div>";
        if (!empty($attachments)) {
            $log_content .= "<hr><h5>Attachments:</h5><ul>";
            foreach ($attachments as $att) {
                $log_content .= "<li>" . htmlspecialchars($att['name'] ?? basename($att['path'] ?? $att)) . "</li>";
            }
            $log_content .= "</ul>";
        }
        file_put_contents($log_dir . $filename, $log_content);
        error_log("SMTP defaults active. Email log saved to: " . $filename);
        return true;
    }

    if (load_phpmailer()) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            $mail->Timeout = 12;
            $mail->SMTPKeepAlive = false;
            $mail->SMTPSecure = ((int) SMTP_PORT === 465)
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) SMTP_PORT;

            $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
            $mail->addAddress($to);

            // Add attachments
            if (is_array($attachments)) {
                foreach ($attachments as $att) {
                    if (is_array($att) && isset($att['path'])) {
                        $mail->addAttachment($att['path'], $att['name'] ?? '');
                    } elseif (is_string($att) && file_exists($att)) {
                        $mail->addAttachment($att);
                    }
                }
            }

            $mail->isHTML($is_html);
            $mail->Subject = $subject;
            $mail->Body = $message;
            if ($is_html) {
                $mail->AltBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $message)));
            }

            return $mail->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log("PHPMailer Attachment Error: " . $e->getMessage() . " (Target: $to, Subject: $subject)");
            return false;
        } catch (\Throwable $e) {
            error_log("General Mail Attachment Error: " . $e->getMessage() . " (Target: $to, Subject: $subject)");
            return false;
        }
    }

    // Last fallback
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= ($is_html ? "Content-type:text/html;charset=UTF-8" : "Content-type:text/plain;charset=UTF-8") . "\r\n";
    $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">" . "\r\n";
    return @mail($to, $subject, $message, $headers);
}

/**
 * Run trigger check for all active, scheduled reminders that are not yet triggered.
 */
function trigger_pending_reminders($pdo) {
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("SELECT r.*, o.order_ref, o.client_id, o.vendor_id 
                               FROM reminders r
                               JOIN orders o ON r.order_id = o.id
                               WHERE r.is_triggered = 0 
                                 AND r.is_deleted = 0
                                 AND CONCAT(r.reminder_date, ' ', r.reminder_time) <= ?");
        $stmt->execute([$now]);
        $pending = $stmt->fetchAll();

        foreach ($pending as $r) {
            $reminder_id = $r['id'];
            $order_id = $r['order_id'];
            $order_ref = $r['order_ref'];
            $delivery_type = $r['delivery_type'];

            // Fetch recipient configurations
            $stmt = $pdo->prepare("SELECT * FROM reminder_recipient_configs WHERE reminder_id = ?");
            $stmt->execute([$reminder_id]);
            $configs = $stmt->fetchAll();

            // Fetch attachments
            $stmt = $pdo->prepare("SELECT file_path, original_name FROM reminder_attachments WHERE reminder_id = ?");
            $stmt->execute([$reminder_id]);
            $db_attachments = $stmt->fetchAll();

            $attachments = [];
            foreach ($db_attachments as $att) {
                $abs_path = dirname(__DIR__) . '/' . $att['file_path'];
                if (file_exists($abs_path)) {
                    $attachments[] = [
                        'path' => $abs_path,
                        'name' => $att['original_name']
                    ];
                }
            }

            foreach ($configs as $config) {
                $recipient_type = $config['recipient_type'];
                $notif_title = $config['notification_title'];
                $notif_msg = $config['notification_message'];
                $email_subj = $config['email_subject'];
                $email_body = $config['email_body'];
                $selected_emails_str = $config['selected_emails'];
                
                $emails = [];
                if (!empty($selected_emails_str)) {
                    $decoded = json_decode($selected_emails_str, true);
                    $emails = is_array($decoded) ? $decoded : array_map('trim', explode(',', $selected_emails_str));
                }

                // Get matching user accounts
                $user_ids = [];
                if ($recipient_type === 'client') {
                    $stmt_client = $pdo->prepare("SELECT user_id FROM clients WHERE id = ? AND is_deleted = 0");
                    $stmt_client->execute([$r['client_id']]);
                    $uid = $stmt_client->fetchColumn();
                    if ($uid) $user_ids[] = $uid;
                } elseif ($recipient_type === 'vendor') {
                    if ($r['vendor_id']) {
                        $stmt_vendor = $pdo->prepare("SELECT user_id FROM vendors WHERE id = ? AND is_deleted = 0");
                        $stmt_vendor->execute([$r['vendor_id']]);
                        $uid = $stmt_vendor->fetchColumn();
                        if ($uid) $user_ids[] = $uid;
                    }
                } elseif ($recipient_type === 'admin') {
                    if (!empty($emails)) {
                        foreach ($emails as $email) {
                            // Sub-admins
                            $stmt_sa = $pdo->prepare("SELECT user_id FROM sub_admins WHERE email = ? AND is_deleted = 0");
                            $stmt_sa->execute([$email]);
                            $uid = $stmt_sa->fetchColumn();
                            if ($uid) {
                                $user_ids[] = $uid;
                            } else {
                                // Admins (from username)
                                $stmt_a = $pdo->prepare("SELECT id FROM users WHERE username = ? AND role = 'admin' AND is_deleted = 0");
                                $stmt_a->execute([$email]);
                                $uid = $stmt_a->fetchColumn();
                                if ($uid) $user_ids[] = $uid;
                            }
                        }
                    } else {
                        // Fallback all admins/sub-admins
                        $stmt_all = $pdo->query("SELECT id FROM users WHERE role IN ('admin', 'sub-admin') AND is_deleted = 0");
                        $user_ids = $stmt_all->fetchAll(PDO::FETCH_COLUMN);
                    }
                }

                // Deliver In-App Notification
                if (($delivery_type === 'notification' || $delivery_type === 'both') && !empty($notif_title) && !empty($notif_msg)) {
                    $stmt_ins = $pdo->prepare("INSERT INTO notifications (user_id, title, message, order_ref, reminder_id) VALUES (?, ?, ?, ?, ?)");
                    foreach (array_unique($user_ids) as $uid) {
                        $stmt_ins->execute([$uid, $notif_title, $notif_msg, $order_ref, $reminder_id]);
                    }
                }

                // Deliver Email
                if (($delivery_type === 'email' || $delivery_type === 'both') && !empty($emails) && !empty($email_subj) && !empty($email_body)) {
                    foreach ($emails as $email) {
                        send_email_with_attachments($email, $email_subj, $email_body, $attachments);
                    }
                }
            }

            // Mark triggered
            $pdo->prepare("UPDATE reminders SET is_triggered = 1 WHERE id = ?")->execute([$reminder_id]);
        }
    } catch (Throwable $e) {
        error_log("Failed to trigger reminders: " . $e->getMessage());
    }
}
?>