<?php
require_once '../includes/auth.php';
require_vendor();
require_once '../includes/db.php';
require_once '../includes/functions.php';
ensure_system_schema($pdo);

// Prepare Dashboard Data
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM vendors WHERE user_id = ? AND is_deleted = 0");
$stmt->execute([$user_id]);
$vendor = $stmt->fetch();

if (!$vendor) {
    die("Vendor profile not found. Please contact administrator.");
}

$vendor_id = $vendor['id'];

// Get active orders count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE vendor_id = ? AND status != 'Completed' AND is_deleted = 0");
$stmt->execute([$vendor_id]);
$active_orders_count = $stmt->fetchColumn();

// Get total earnings (amount paid)
$stmt = $pdo->prepare("SELECT SUM(amount_paid_vendor) FROM orders WHERE vendor_id = ? AND is_deleted = 0");
$stmt->execute([$vendor_id]);
$total_earnings = $stmt->fetchColumn() ?: 0;

// Get pending tasks count (e.g. pending filing)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE vendor_id = ? AND status LIKE 'Pending%' AND is_deleted = 0");
$stmt->execute([$vendor_id]);
$pending_tasks_count = $stmt->fetchColumn();

// Fetch 5 recent orders
$stmt = $pdo->prepare("SELECT * FROM orders WHERE vendor_id = ? AND is_deleted = 0 ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$vendor_id]);
$recent_orders = $stmt->fetchAll();

$page_title = "Vendor Dashboard";
require_once '../includes/header.php';
?>

<div class="dashboard-header" style="margin-bottom: 30px; display:flex; align-items:center; gap:18px;">
    <?php if (!empty($vendor['logo_path'])): ?>
        <img src="<?php echo asset($vendor['logo_path']); ?>" alt="Logo" style="width:72px; height:72px; object-fit:cover; border-radius:12px; border:1px solid var(--border-color);">
    <?php endif; ?>
    <div>
        <h1 style="margin:0;">Welcome back, <?php echo htmlspecialchars(decrypt_data($vendor['company_name'])); ?>
            <?php if (!empty($vendor['friendly_name'])): ?>
                <small style="color:var(--text-muted); font-size:60%;"> (<?php echo htmlspecialchars($vendor['friendly_name']); ?>)</small>
            <?php endif; ?>
        </h1>
        <p style="color: var(--text-muted); margin:6px 0 0;">Manage your orders, payments, and portfolio from here.</p>
    </div>
</div>

<!-- Stats Overview -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px;">
    <div class="widget-card" style="border-left: 4px solid var(--primary-blue);">
        <h4 style="margin: 0; color: var(--text-muted); font-size: 14px;">Active Orders</h4>
        <div style="font-size: 28px; font-weight: 800; margin: 10px 0;"><?php echo $active_orders_count; ?></div>
        <div style="font-size: 12px; color: #10b981;">↑ 0% from last month</div>
    </div>
    <div class="widget-card" style="border-left: 4px solid #8b5cf6;">
        <h4 style="margin: 0; color: var(--text-muted); font-size: 14px;">Total Earnings</h4>
        <div style="font-size: 28px; font-weight: 800; margin: 10px 0;">₹<?php echo number_format($total_earnings, 2); ?></div>
        <div style="font-size: 12px; color: var(--text-muted);">Paid to date</div>
    </div>
    <div class="widget-card" style="border-left: 4px solid #f59e0b;">
        <h4 style="margin: 0; color: var(--text-muted); font-size: 14px;">Pending Tasks</h4>
        <div style="font-size: 28px; font-weight: 800; margin: 10px 0;"><?php echo $pending_tasks_count; ?></div>
        <div style="font-size: 12px; color: #ef4444;">Requires attention</div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
    <!-- Recent Orders -->
    <div class="widget-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">Recent Orders</h3>
            <a href="orders.php" style="color: var(--primary-blue); text-decoration: none; font-size: 14px;">View All</a>
        </div>
        <?php if (empty($recent_orders)): ?>
            <div style="text-align: center; padding: 40px 0; color: var(--text-muted);">
                <svg style="width: 48px; height: 48px; margin-bottom: 10px; opacity: 0.5;" viewBox="0 0 24 24"><path fill="currentColor" d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5V5h14v14zM12 17H7v-2h5v2zm5-4H7v-2h10v2zm0-4H7V7h10v2z"/></svg>
                <p>No active orders found.</p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Work Type</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_orders as $o): ?>
                        <tr>
                            <td><?php echo $o['order_ref']; ?></td>
                            <td><?php echo $o['work_type']; ?></td>
                            <td><?php echo $o['status']; ?></td>
                            <td><a href="orders.php?ref=<?php echo $o['order_ref']; ?>" class="btn btn-primary" style="padding: 2px 8px; font-size: 11px;">View</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Actions -->
    <div class="widget-card">
        <h3 style="margin-top: 0; margin-bottom: 20px;">Quick Actions</h3>
        <div style="display: flex; flex-direction: column; gap: 10px;">
            <a href="portfolio.php" class="btn btn-primary" style="text-decoration: none; text-align: center; display: block;">Update Portfolio</a>
            <a href="profile/index.php" class="btn btn-secondary" style="text-decoration: none; text-align: center; display: block; background: var(--bg-color); border: 1px solid var(--border-color); color: var(--text-color);">Edit Profile</a>
            <a href="payments.php" class="btn btn-secondary" style="text-decoration: none; text-align: center; display: block; background: var(--bg-color); border: 1px solid var(--border-color); color: var(--text-color);">View Payments</a>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
