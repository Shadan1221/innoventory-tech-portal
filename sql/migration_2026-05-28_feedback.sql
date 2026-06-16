-- Migration [2026-05-28]: Audio Feedback Round 1
-- Adds friendly names, address pin codes, logos, vendor financial fields,
-- order lifecycle/instruction/title fields, applicant/inventor tables,
-- custom suggestions, and seeds structured work types.
-- Safe to re-run (uses IF NOT EXISTS - MariaDB).

-- ===== Item 1: Friendly Names =====
ALTER TABLE `vendors` ADD COLUMN IF NOT EXISTS `friendly_name` VARCHAR(255) DEFAULT NULL AFTER `company_name`;
ALTER TABLE `clients` ADD COLUMN IF NOT EXISTS `friendly_name` VARCHAR(255) DEFAULT NULL AFTER `company_name`;
ALTER TABLE `orders`  ADD COLUMN IF NOT EXISTS `friendly_name` VARCHAR(255) DEFAULT NULL AFTER `order_ref`;

-- ===== Item 5: PIN code in addresses =====
ALTER TABLE `vendors` ADD COLUMN IF NOT EXISTS `pin_code` VARCHAR(20) DEFAULT NULL AFTER `country`;
ALTER TABLE `clients` ADD COLUMN IF NOT EXISTS `pin_code` VARCHAR(20) DEFAULT NULL AFTER `country`;

-- ===== Item 6: Client logo =====
ALTER TABLE `clients` ADD COLUMN IF NOT EXISTS `logo_path` VARCHAR(255) DEFAULT NULL AFTER `dpiit_certificate_path`;

-- ===== Item 15: Vendor financial / business details =====
ALTER TABLE `vendors` ADD COLUMN IF NOT EXISTS `website` VARCHAR(255) DEFAULT NULL AFTER `pin_code`;
ALTER TABLE `vendors` ADD COLUMN IF NOT EXISTS `bank_details` TEXT DEFAULT NULL AFTER `website`;
ALTER TABLE `vendors` ADD COLUMN IF NOT EXISTS `upi_id` VARCHAR(255) DEFAULT NULL AFTER `bank_details`;

-- ===== Item 11: Order core identifying fields =====
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `title` VARCHAR(255) DEFAULT NULL AFTER `friendly_name`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `description` TEXT DEFAULT NULL AFTER `title`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `notes` TEXT DEFAULT NULL AFTER `description`;

-- ===== Item 10: Instructions =====
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `instructions_client` TEXT DEFAULT NULL AFTER `notes`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `instructions_is` TEXT DEFAULT NULL AFTER `instructions_client`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `instructions_vendor` TEXT DEFAULT NULL AFTER `instructions_is`;

-- ===== Item 14: Order lifecycle / status tracking =====
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `date_of_filing` DATE DEFAULT NULL AFTER `instructions_vendor`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `date_of_publish` DATE DEFAULT NULL AFTER `date_of_filing`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `is_granted` ENUM('Yes','No','Pending') NOT NULL DEFAULT 'Pending' AFTER `date_of_publish`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `review_status` ENUM('Not Started','Under Review','Completed') NOT NULL DEFAULT 'Not Started' AFTER `is_granted`;

-- ===== Item 12: Applicants (multiple, with type) =====
CREATE TABLE IF NOT EXISTS `order_applicants` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Item 12: Inventors (multiple, no type) =====
CREATE TABLE IF NOT EXISTS `order_inventors` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Item 3: Custom "Others" suggestions =====
CREATE TABLE IF NOT EXISTS `custom_suggestions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category` VARCHAR(50) NOT NULL,
  `value` VARCHAR(255) NOT NULL,
  `usage_count` INT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `category_value` (`category`,`value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Item 2: Seed structured work types =====
INSERT IGNORE INTO `settings_work_types` (`name`) VALUES
('DPIIT'),
('Financial Services'),
('HR Services'),
('Company Registration'),
('Co-working Space');
