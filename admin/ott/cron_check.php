<?php
/**
 * Daily Automation Script for OTT Subscriptions
 * 
 * Set up a cron job to run this script daily:
 * 0 8 * * * php /path/to/admin/ott/cron_check.php
 */

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';

// If run via web (manual trigger), require admin session
if (php_sapi_name() !== 'cli') {
    require_once dirname(__DIR__, 2) . '/includes/auth.php';
    require_admin();
}

$today = date('Y-m-d');
$logs = [];

// 1. Update status to 'Expired' if scheme_valid_till has passed
$stmt = $pdo->prepare("UPDATE ott_customers SET status = 'Expired' WHERE status = 'Active' AND scheme_valid_till < ? AND is_deleted = 0");
$stmt->execute([$today]);
$expired_count = $stmt->rowCount();
$logs[] = "Updated $expired_count expired plans.";

// 2. Update renewal_status to 'Overdue' if next_renewal_date has passed
$stmt = $pdo->prepare("UPDATE ott_customers SET renewal_status = 'Overdue' WHERE status = 'Active' AND next_renewal_date <= ? AND is_deleted = 0");
$stmt->execute([$today]);
$overdue_count = $stmt->rowCount();
$logs[] = "Updated $overdue_count plans to Overdue status.";

// 3. Send automated reminder emails
$sql = "SELECT * FROM ott_customers 
        WHERE status = 'Active' 
        AND reminder_status = 'Pending' 
        AND DATE_SUB(next_renewal_date, INTERVAL reminder_days_before DAY) <= ? 
        AND (last_reminder_sent_date IS NULL OR last_reminder_sent_date < ?)
        AND is_deleted = 0";
$stmt = $pdo->prepare($sql);
$stmt->execute([$today, $today]);
$to_remind = $stmt->fetchAll();

$sent_count = 0;
foreach ($to_remind as $sub) {
    $to = ADMIN_REMINDER_EMAIL;
    $subject = "Automated Renewal Reminder: {$sub['customer_name']} - {$sub['plan_name']}";
    
    $message = "
    <html>
    <head><title>Automated Renewal Reminder</title></head>
    <body style='font-family: Arial, sans-serif;'>
        <h2 style='color: #1a3c6e;'>Automated OTT Renewal Reminder</h2>
        <p>This plan is due for renewal soon.</p>
        <p><strong>Customer:</strong> {$sub['customer_name']}<br>
        <strong>Plan:</strong> {$sub['plan_name']}<br>
        <strong>Next Renewal:</strong> " . date('d M Y', strtotime($sub['next_renewal_date'])) . "<br>
        <strong>Amount:</strong> " . OTT_CURRENCY_SYMBOL . " " . number_format($sub['amount_monthly'], 2) . "</p>
        <p><a href='" . BASE_URL . "/admin/ott/view.php?id={$sub['id']}'>View Plan Details</a></p>
    </body>
    </html>";

    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . SITE_NAME . " <noreply@innoventory.com>" . "\r\n";

    if (send_email($to, $subject, $message)) {
        $update = $pdo->prepare("UPDATE ott_customers SET last_reminder_sent_date = CURDATE(), reminder_status = 'Sent' WHERE id = ?");
        $update->execute([$sub['id']]);
        $sent_count++;
    } else {
        // Log to file locally
        $log_dir = dirname(__DIR__, 2) . '/uploads/logs';
        if (!is_dir($log_dir)) mkdir($log_dir, 0777, true);
        $log_file = $log_dir . '/reminders_cron_' . date('Y-m-d') . '.html';
        file_put_contents($log_file, "<h3>Subject: $subject</h3>" . $message . "<hr>", FILE_APPEND);
        
        $update = $pdo->prepare("UPDATE ott_customers SET last_reminder_sent_date = CURDATE(), reminder_status = 'Sent' WHERE id = ?");
        $update->execute([$sub['id']]);
        $sent_count++;
    }
}
$logs[] = "Sent $sent_count automated reminder emails.";

$result_message = implode(" ", $logs);

if (isset($_GET['manual'])) {
    set_flash('success', $result_message);
    header("Location: index.php");
    exit;
} else {
    echo "[" . date('Y-m-d H:i:s') . "] CRON: " . $result_message . PHP_EOL;
}
?>
