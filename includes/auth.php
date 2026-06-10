<?php
/**
 * MIGRATION [TASK 1.2]: Unified Authentication System
 * Run this SQL to update the users table and create sub-admins tables:
 * 
 * ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'client', 'vendor', 'sub-admin') NOT NULL DEFAULT 'client';
 * ALTER TABLE users ADD COLUMN password_change_required TINYINT(1) DEFAULT 1;
 * 
 * CREATE TABLE IF NOT EXISTS sub_admins (
 *     id INT AUTO_INCREMENT PRIMARY KEY,
 *     user_id INT NOT NULL,
 *     onboarding_date DATE NOT NULL,
 *     name VARCHAR(255) NOT NULL,
 *     email VARCHAR(255) NOT NULL,
 *     address TEXT,
 *     city VARCHAR(100),
 *     state VARCHAR(100),
 *     country VARCHAR(100),
 *     pan_number VARCHAR(50),
 *     term_of_work ENUM('Part-time', 'Full-time', 'Contract', 'Internship'),
 *     is_deleted TINYINT(1) DEFAULT 0,
 *     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 *     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 *     FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
 * );
 * 
 * CREATE TABLE IF NOT EXISTS sub_admin_files (
 *     id INT AUTO_INCREMENT PRIMARY KEY,
 *     sub_admin_id INT NOT NULL,
 *     file_type VARCHAR(50) NOT NULL,
 *     file_path VARCHAR(255) NOT NULL,
 *     original_name VARCHAR(255) NOT NULL,
 *     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 *     FOREIGN KEY (sub_admin_id) REFERENCES sub_admins(id) ON DELETE CASCADE
 * );
 */

require_once __DIR__ . '/functions.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
send_no_cache_headers();

function require_login() {
    if (!isset($_SESSION['user_id'])) {
        redirect('index.php');
    }

    // Task 1.3: Force Password Change logic
    if (isset($_SESSION['force_password_change']) && $_SESSION['force_password_change'] === true) {
        $current_page = basename($_SERVER['PHP_SELF']);
        if ($current_page !== 'change-password.php' && $current_page !== 'logout.php') {
            redirect('change-password.php');
        }
    }
}

function require_admin() {
    require_login();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'sub-admin') {
        redirect('client/dashboard.php');
    }
}

function require_client() {
    require_login();
    if ($_SESSION['role'] !== 'client') {
        if ($_SESSION['role'] === 'vendor') redirect('vendor/dashboard.php');
        redirect('admin/dashboard.php');
    }
}

function require_vendor() {
    require_login();
    if ($_SESSION['role'] !== 'vendor') {
        if ($_SESSION['role'] === 'client') redirect('client/dashboard.php');
        redirect('admin/dashboard.php');
    }
}

function require_subadmin() {
    require_login();
    if ($_SESSION['role'] !== 'sub-admin') {
        redirect('admin/dashboard.php');
    }
}
?>