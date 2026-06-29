-- Innoventory Solutions Tech Portal Schema

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'client', 'vendor', 'sub-admin') NOT NULL DEFAULT 'client',
    `password_change_required` TINYINT(1) DEFAULT 0,
    `otp_secret` VARCHAR(255) DEFAULT NULL, -- Encrypted OTP secret if needed
    `login_disabled` TINYINT(1) DEFAULT 0,
    `is_deleted` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS `clients` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `onboarding_date` DATE NOT NULL,
    `company_type` ENUM('Startup', 'DPIIT', 'MSME', 'Small Entity', 'Large Entity', 'Individual', 'Foreign Company', 'Foreign MSME') NOT NULL,
    `company_name` TEXT NOT NULL, -- Encrypted
    `company_address` TEXT NOT NULL, -- Encrypted
    `postal_address` TEXT DEFAULT NULL, -- Encrypted
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `country` VARCHAR(100) NOT NULL,
    `gst_number` VARCHAR(50) DEFAULT NULL,
    `dpiit_registered` ENUM('Yes', 'No') NOT NULL,
    `dpiit_valid_till` DATE DEFAULT NULL,
    `dpiit_certificate_path` VARCHAR(255) DEFAULT NULL,
    `is_deleted` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `client_emails` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `email` TEXT NOT NULL, -- Encrypted
    `is_primary` TINYINT(1) DEFAULT 0,
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `client_phones` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `phone` TEXT NOT NULL, -- Encrypted
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `client_contacts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `name` TEXT NOT NULL, -- Encrypted
    `phone` TEXT NOT NULL, -- Encrypted
    `email` TEXT NOT NULL, -- Encrypted
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `client_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `file_type` VARCHAR(50) NOT NULL, -- TDS, GST, NDA, etc.
    `file_path` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `order_ref` VARCHAR(100) NOT NULL UNIQUE,
    `status` VARCHAR(50) NOT NULL,
    `work_type` ENUM('Patents', 'Trademarks', 'Copyrights', 'Designs', 'Consultancy', 'Others') NOT NULL,
    `date_filed` DATE NOT NULL,
    `days_left` INT DEFAULT NULL,
    `country` VARCHAR(100) NOT NULL,
    `is_deleted` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `payments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `order_id` INT NOT NULL,
    `invoice_no` VARCHAR(100) NOT NULL,
    `amount_expected` DECIMAL(15, 2) DEFAULT 0.00,
    `amount_received` DECIMAL(15, 2) DEFAULT 0.00,
    `expected_date` DATE DEFAULT NULL,
    `last_payment_date` DATE DEFAULT NULL,
    `is_deleted` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
);

-- --- VENDOR TABLES ---

CREATE TABLE IF NOT EXISTS `vendors` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `onboarding_date` DATE NOT NULL,
  `company_type` ENUM('Pvt. Company','MSME','Firm','Individual') NOT NULL,
  `company_name` TEXT NOT NULL,         -- encrypted
  `friendly_name` VARCHAR(255) DEFAULT NULL,
  `company_address` TEXT NOT NULL,      -- encrypted
  `postal_address` TEXT DEFAULT NULL,       -- encrypted
  `city` VARCHAR(100) NOT NULL,
  `state` VARCHAR(100) NOT NULL,
  `country` VARCHAR(100) NOT NULL,
  `pin_code` VARCHAR(20) DEFAULT NULL,
  `website` VARCHAR(255) DEFAULT NULL,
  `bank_details` TEXT DEFAULT NULL,
  `bank_account_name` VARCHAR(255) DEFAULT NULL,
  `bank_account_number` VARCHAR(100) DEFAULT NULL,
  `bank_ifsc_code` VARCHAR(50) DEFAULT NULL,
  `bank_branch` VARCHAR(255) DEFAULT NULL,
  `upi_id` VARCHAR(255) DEFAULT NULL,
  `upi_qr_path` VARCHAR(255) DEFAULT NULL,
  `gst_number` VARCHAR(50) DEFAULT NULL,
  `startup_benefits` ENUM('Yes','No') NOT NULL,
  `logo_path` VARCHAR(255) DEFAULT NULL,
  `work_types` TEXT DEFAULT NULL,       -- JSON array of selected work types
  `work_types_other` TEXT DEFAULT NULL, -- comma separated custom values
  `is_deleted` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `vendor_emails` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `vendor_id` INT NOT NULL,
  `email` TEXT NOT NULL,   -- encrypted
  `is_primary` TINYINT(1) DEFAULT 0,
  `is_deleted` TINYINT(1) DEFAULT 0,
  FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `vendor_phones` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `vendor_id` INT NOT NULL,
  `phone` TEXT NOT NULL,   -- encrypted
  `is_deleted` TINYINT(1) DEFAULT 0,
  FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `vendor_contacts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `vendor_id` INT NOT NULL,
  `name` TEXT NOT NULL,           -- encrypted
  `phone` TEXT NOT NULL,          -- encrypted
  `email` TEXT NOT NULL,          -- encrypted
  `area_of_expertise` VARCHAR(100) DEFAULT NULL,
  `is_deleted` TINYINT(1) DEFAULT 0,
  FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `vendor_files` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `vendor_id` INT NOT NULL,
  `file_type` VARCHAR(50) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `is_deleted` TINYINT(1) DEFAULT 0,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
);

-- --- MIGRATIONS ---

-- Migration [2026-03-20]: OTT Subscription Management
CREATE TABLE IF NOT EXISTS `ott_customers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer_name` VARCHAR(255) NOT NULL,
  `plan_name` VARCHAR(255) NOT NULL,
  `amount_monthly` DECIMAL(10,2) NOT NULL,
  `payment_frequency` ENUM('Monthly','Quarterly','Half-Yearly','Yearly') NOT NULL,
  `started_at` DATE NOT NULL,
  `scheme_valid_till` DATE NOT NULL,
  `next_renewal_date` DATE NOT NULL,
  `auto_renewal` ENUM('Yes','No') NOT NULL DEFAULT 'No',
  `renewal_status` ENUM('Pending','Renewed','Overdue') NOT NULL DEFAULT 'Pending',
  `reminder_days_before` INT NOT NULL DEFAULT 7,
  `last_reminder_sent_date` DATE DEFAULT NULL,
  `reminder_status` ENUM('Pending','Sent','Completed') NOT NULL DEFAULT 'Pending',
  `status` ENUM('Active','Expired','Paused','Cancelled') NOT NULL DEFAULT 'Active',
  `notes` TEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Migration [2026-03-15]: Enhanced Client File Management
-- ALTER TABLE `client_files` ADD `is_deleted` TINYINT(1) DEFAULT 0;
-- ALTER TABLE `client_files` ADD `deleted_at` TIMESTAMP NULL DEFAULT NULL;
-- ALTER TABLE `client_files` ADD `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Migration [2026-03-26]: Commission Management Module
ALTER TABLE `orders` ADD COLUMN `is_commission_eligible` TINYINT(1) NOT NULL DEFAULT 0 AFTER `vendor_onboarding_date`;

-- Table: commissions
-- One row per commission entry under an order
CREATE TABLE IF NOT EXISTS `commissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `invoice_number` VARCHAR(100) NOT NULL,
  `invoice_file_path` VARCHAR(255) DEFAULT NULL,
  `invoice_original_name` VARCHAR(255) DEFAULT NULL,
  `amount_with_gst` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_without_gst` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `gst_percentage` DECIMAL(5,2) NOT NULL DEFAULT 18.00,
  `payment_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `mode_of_payment` VARCHAR(100) DEFAULT NULL,
  `point_of_contact` VARCHAR(255) DEFAULT NULL,
  `expected_payment_date` DATE DEFAULT NULL,
  `friendly_note` TEXT DEFAULT NULL,
  `total_received` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_pending` DECIMAL(12,2) GENERATED ALWAYS AS 
    (`payment_amount` - `total_received`) STORED,
  `is_fully_paid` TINYINT(1) NOT NULL DEFAULT 0,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
);

-- Table: commission_payments
-- One row per individual payment registered against a commission entry
CREATE TABLE IF NOT EXISTS `commission_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `commission_id` INT NOT NULL,
  `amount_paid` DECIMAL(12,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `mode_of_payment` VARCHAR(100) NOT NULL,
  `receipt_file_path` VARCHAR(255) DEFAULT NULL,
  `receipt_original_name` VARCHAR(255) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`commission_id`) REFERENCES `commissions`(`id`) ON DELETE CASCADE
);

-- Migration [2026-03-26]: Payments Module
-- CLIENT PAYMENTS TABLE
CREATE TABLE IF NOT EXISTS `payments_client` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `client_id` INT NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount_expected` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_received` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_pending` DECIMAL(12,2) GENERATED ALWAYS AS 
    (`amount_expected` - `amount_received`) STORED,
  `expected_payment_date` DATE DEFAULT NULL,
  `last_payment_date` DATE DEFAULT NULL,
  `invoice_number` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
);

-- VENDOR PAYMENTS TABLE
CREATE TABLE IF NOT EXISTS `payments_vendor` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `vendor_id` INT NOT NULL,
  `vendor_ref_number` VARCHAR(100) DEFAULT NULL,
  `payment_date` DATE NOT NULL,
  `amount_decided` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_pending` DECIMAL(12,2) GENERATED ALWAYS AS 
    (`amount_decided` - `amount_paid`) STORED,
  `expected_payment_date` DATE DEFAULT NULL,
  `last_payment_date` DATE DEFAULT NULL,
  `invoice_number` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
);

-- PAYMENT ENTRIES TABLE
CREATE TABLE IF NOT EXISTS `payment_entries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_type` ENUM('client','vendor') NOT NULL,
  `payment_record_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `mode_of_payment` VARCHAR(100) DEFAULT NULL,
  `reference_number` VARCHAR(255) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- --- MOCK DATA [2026-03-20] ---

-- Mock Vendors (Note: company_name and address are stored as encrypted text in this system)
-- For mock purposes, we insert strings that look like base64 encrypted data
INSERT INTO `vendors` (`user_id`, `onboarding_date`, `company_type`, `company_name`, `company_address`, `city`, `state`, `country`, `gst_number`, `startup_benefits`, `work_types`) VALUES 
(1, '2026-01-10', 'Pvt. Company', 'U2FsdGVkX19WVu+8z5...', 'U2FsdGVkX19WVu+8z5...', 'Mumbai', 'Maharashtra', 'India', '27AAACN1234Z1Z1', 'Yes', '["Patents", "Trademarks"]'),
(1, '2026-02-15', 'Individual', 'U2FsdGVkX19WVu+8z5...', 'U2FsdGVkX19WVu+8z5...', 'Bangalore', 'Karnataka', 'India', NULL, 'No', '["Consultancy"]');

-- Mock OTT Subscriptions
INSERT INTO `ott_customers` (`customer_name`, `plan_name`, `amount_monthly`, `payment_frequency`, `started_at`, `scheme_valid_till`, `next_renewal_date`, `reminder_days_before`, `status`, `notes`) VALUES 
('Rahul Sharma', 'Netflix Premium', 649.00, 'Monthly', '2025-12-01', '2026-12-01', '2026-04-01', 5, 'Active', 'Primary account'),
('Priya Patel', 'Amazon Prime', 1499.00, 'Yearly', '2025-03-15', '2027-03-15', '2026-03-15', 7, 'Active', 'Annual plan'),
('Amit Verma', 'Disney+ Hotstar', 299.00, 'Quarterly', '2026-01-10', '2026-07-10', '2026-04-10', 3, 'Active', 'Sports pack'),
('Sneha Reddy', 'SonyLIV', 199.00, 'Monthly', '2026-02-01', '2026-08-01', '2026-03-01', 2, 'Active', NULL),
('Vikram Singh', 'Netflix Basic', 199.00, 'Monthly', '2025-10-01', '2026-03-01', '2026-03-01', 5, 'Expired', 'Plan expired, customer needs reminder'),
('Anjali Gupta', 'YouTube Premium', 129.00, 'Monthly', '2026-01-20', '2027-01-20', '2026-03-20', 3, 'Paused', 'Customer requested temporary pause');

-- Initial Admin User (password: Admin@123)
-- Generated hash using password_hash('Admin@123', PASSWORD_DEFAULT)
INSERT INTO `users` (`username`, `password_hash`, `role`) VALUES ('admin', '$2y$10$l.91VfARj9p/Ur/nFGfp2..8QOmfbiLusVzCJdT6SYkBWUkp0lSLS', 'admin');
INSERT INTO `users` (`username`, `password_hash`, `role`) VALUES ('Operations.Innoventorysolutions@gmail.com', '$2y$10$fD0hy5BXP6t65M/HdzppN.pO7KpWCMGXPcYddFbIIY.Y39ioEPFm6', 'admin');

-- --- SUB-ADMIN TABLES ---

CREATE TABLE IF NOT EXISTS `sub_admins` (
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
);

CREATE TABLE IF NOT EXISTS `sub_admin_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sub_admin_id` INT NOT NULL,
    `file_type` VARCHAR(50) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`sub_admin_id`) REFERENCES `sub_admins`(`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `email_templates` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(255) NOT NULL,
    `onboarding_date` DATE NOT NULL,
    `work_type` VARCHAR(100) DEFAULT NULL,
    `work_type_other` VARCHAR(255) DEFAULT NULL,
    `body` LONGTEXT NOT NULL,
    `is_deleted` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `document_templates` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
