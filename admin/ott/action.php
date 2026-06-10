<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    // Validate record exists
    $stmt = $pdo->prepare("SELECT * FROM ott_customers WHERE id = ? AND is_deleted = 0");
    $stmt->execute([$id]);
    $sub = $stmt->fetch();

    if (!$sub) {
        set_flash('error', 'Record not found.');
        redirect('admin/ott/index.php');
    }

    if ($action === 'send_reminder') {
        $customer_name = $sub['customer_name'];
        $plan_name = $sub['plan_name'];
        $next_renewal_date = date('d M Y', strtotime($sub['next_renewal_date']));
        $amount = OTT_CURRENCY_SYMBOL . ' ' . number_format($sub['amount_monthly'], 2);

        $to = ADMIN_REMINDER_EMAIL;
        $subject = "Renewal Reminder: $customer_name - $plan_name";
        
        $message = "
        <html>
        <head>
            <title>Renewal Reminder</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6;'>
            <h2 style='color: #1a3c6e;'>OTT Renewal Reminder</h2>
            <p>This is an automated reminder for an upcoming OTT subscription renewal.</p>
            <table style='width: 100%; max-width: 600px; border-collapse: collapse;'>
                <tr><td style='padding: 10px; border: 1px solid #ddd;'><strong>Customer Name:</strong></td><td style='padding: 10px; border: 1px solid #ddd;'>$customer_name</td></tr>
                <tr><td style='padding: 10px; border: 1px solid #ddd;'><strong>Plan Name:</strong></td><td style='padding: 10px; border: 1px solid #ddd;'>$plan_name</td></tr>
                <tr><td style='padding: 10px; border: 1px solid #ddd;'><strong>Next Renewal Date:</strong></td><td style='padding: 10px; border: 1px solid #ddd;'>$next_renewal_date</td></tr>
                <tr><td style='padding: 10px; border: 1px solid #ddd;'><strong>Monthly Amount:</strong></td><td style='padding: 10px; border: 1px solid #ddd;'>$amount</td></tr>
                <tr><td style='padding: 10px; border: 1px solid #ddd;'><strong>Payment Frequency:</strong></td><td style='padding: 10px; border: 1px solid #ddd;'>{$sub['payment_frequency']}</td></tr>
            </table>
            <p>Please contact the customer for renewal processing.</p>
            <p><a href='" . BASE_URL . "/admin/ott/view.php?id=$id' style='background: #1a3c6e; color: #ffffff; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>View Plan Details</a></p>
        </body>
        </html>
        ";

        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= "From: " . SITE_NAME . " <noreply@innoventory.com>" . "\r\n";

        if (send_email($to, $subject, $message)) {
            $stmt = $pdo->prepare("UPDATE ott_customers SET last_reminder_sent_date = CURDATE(), reminder_status = 'Sent' WHERE id = ?");
            $stmt->execute([$id]);
            set_flash('success', 'Reminder logged and notification sent.');
        } else {
            // FALLBACK: Log to file for local testing if SMTP is not configured
            $log_dir = dirname(__DIR__, 2) . '/uploads/logs';
            if (!is_dir($log_dir)) mkdir($log_dir, 0777, true);
            $log_file = $log_dir . '/reminders_' . date('Y-m-d') . '.html';
            $log_entry = "<h3>Subject: $subject</h3><p>To: $to</p><hr>" . $message . "<br><br><hr>";
            file_put_contents($log_file, $log_entry, FILE_APPEND);
            
            $stmt = $pdo->prepare("UPDATE ott_customers SET last_reminder_sent_date = CURDATE(), reminder_status = 'Sent' WHERE id = ?");
            $stmt->execute([$id]);
            set_flash('success', 'Live SMTP not configured: Reminder logged to uploads/logs/ (Check config.php).');
        }

    } elseif ($action === 'deactivate') {
        $stmt = $pdo->prepare("UPDATE ott_customers SET status = 'Cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$id]);
        set_flash('success', 'Plan has been deactivated. Record is preserved.');

    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM ott_customers WHERE id = ?");
        $stmt->execute([$id]);
        set_flash('success', 'Plan permanently deleted.');
    }

    redirect('admin/ott/index.php');
} else {
    redirect('admin/ott/index.php');
}
?>
