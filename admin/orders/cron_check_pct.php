<?php
/**
 * Daily Automation Script for PCT Expiry Reminders
 * 
 * Set up a cron job to run this script daily:
 * 0 8 * * * php /path/to/admin/orders/cron_check_pct.php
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

// Fetch all active orders with future PCT expiry dates that are due for a monthly reminder
$sql = "SELECT o.*, c.user_id AS client_user_id, c.company_name AS client_company_name 
        FROM orders o 
        JOIN clients c ON o.client_id = c.id
        WHERE o.is_deleted = 0 
          AND o.pct_expiry_date IS NOT NULL 
          AND o.pct_expiry_date > ? 
          AND o.pct_reminder_preference IS NOT NULL 
          AND (o.pct_last_reminder_sent_date IS NULL OR o.pct_last_reminder_sent_date <= DATE_SUB(?, INTERVAL 1 MONTH))";

$stmt = $pdo->prepare($sql);
$stmt->execute([$today, $today]);
$to_remind = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sent_count = 0;
foreach ($to_remind as $order) {
    $to = null;
    $pref = $order['pct_reminder_preference'];
    
    if ($pref === 'Email reminders to admin') {
        $to = ADMIN_REMINDER_EMAIL;
    } elseif ($pref === 'Email reminders to client') {
        $to = get_primary_email_by_user($pdo, $order['client_user_id'], 'client');
    }
    
    if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $logs[] = "Skipped Order ID {$order['id']} ({$order['order_ref']}): No valid email address found for preference '$pref'.";
        continue;
    }
    
    $client_company = decrypt_data($order['client_company_name']);
    $subject = "PCT Expiry Reminder: Order {$order['order_ref']} - " . ($order['friendly_name'] ?: 'No Title');
    
    $days_left = ceil((strtotime($order['pct_expiry_date']) - strtotime($today)) / 86400);
    
    $message = "
    <html>
    <head><title>PCT Expiry Reminder</title></head>
    <body style='font-family: Arial, sans-serif;'>
        <h2 style='color: #1a3c6e;'>PCT Expiry Date Reminder</h2>
        <p>This is a reminder that the PCT expiry date for the following order is approaching.</p>
        <p><strong>Order Reference:</strong> {$order['order_ref']}<br>
        <strong>Order Title:</strong> " . htmlspecialchars($order['friendly_name'] ?: 'N/A') . "<br>
        <strong>Customer:</strong> " . htmlspecialchars($client_company) . "<br>
        <strong>PCT Expiry Date:</strong> " . date('d M Y', strtotime($order['pct_expiry_date'])) . " ($days_left days remaining)<br>
        <strong>Reminder Preference:</strong> $pref</p>
        <p><a href='" . BASE_URL . "/admin/orders/view.php?id={$order['id']}'>View Order Details</a></p>
    </body>
    </html>";
    
    if (send_email($to, $subject, $message)) {
        $update = $pdo->prepare("UPDATE orders SET pct_last_reminder_sent_date = ? WHERE id = ?");
        $update->execute([$today, $order['id']]);
        $sent_count++;
        $logs[] = "Sent reminder email to $to for Order {$order['order_ref']}.";
    } else {
        // Fallback: log locally to HTML file in uploads/logs/
        $log_dir = dirname(__DIR__, 2) . '/uploads/logs';
        if (!is_dir($log_dir)) mkdir($log_dir, 0777, true);
        $log_file = $log_dir . '/reminders_pct_cron_' . date('Y-m-d') . '.html';
        file_put_contents($log_file, "<h3>Subject: $subject</h3><p>To: $to</p>" . $message . "<hr>", FILE_APPEND);
        
        $update = $pdo->prepare("UPDATE orders SET pct_last_reminder_sent_date = ? WHERE id = ?");
        $update->execute([$today, $order['id']]);
        $sent_count++;
        $logs[] = "Simulated reminder email (logged to file) to $to for Order {$order['order_ref']}.";
    }
}

$logs[] = "Total reminders processed/sent: $sent_count.";
$result_message = implode("<br>", $logs);

if (isset($_GET['manual'])) {
    set_flash('success', $result_message);
    header("Location: list.php");
    exit;
} else {
    echo "[" . date('Y-m-d H:i:s') . "] CRON: " . strip_tags($result_message) . PHP_EOL;
}
?>
