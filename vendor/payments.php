<?php
require_once '../includes/auth.php';
require_vendor();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$page_title = "Payments";
require_once '../includes/header.php';
?>
<div class="dashboard-header">
    <h1>Payments</h1>
    <p style="color: var(--text-muted);">Track your earnings and payment history.</p>
</div>
<div class="widget-card" style="text-align: center; padding: 100px 0;">
    <p>No payment history found.</p>
</div>
<?php require_once '../includes/footer.php'; ?>
