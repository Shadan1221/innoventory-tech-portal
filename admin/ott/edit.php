<?php
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

function calculate_next_renewal($started_at, $frequency) {
    $start_date = new DateTime($started_at);
    $today = new DateTime();
    
    $interval_spec = '';
    switch ($frequency) {
        case 'Monthly': $interval_spec = 'P1M'; break;
        case 'Quarterly': $interval_spec = 'P3M'; break;
        case 'Half-Yearly': $interval_spec = 'P6M'; break;
        case 'Yearly': $interval_spec = 'P1Y'; break;
    }
    
    $interval = new DateInterval($interval_spec);
    $next_renewal = clone $start_date;
    
    while ($next_renewal <= $today) {
        $next_renewal->add($interval);
    }
    
    return $next_renewal->format('Y-m-d');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT * FROM ott_customers WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$sub = $stmt->fetch();

if (!$sub) {
    set_flash('error', 'Plan not found.');
    redirect('admin/ott/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_name = sanitize($_POST['customer_name']);
    $plan_name = sanitize($_POST['plan_name']);
    $amount_monthly = (float)$_POST['amount_monthly'];
    $payment_frequency = $_POST['payment_frequency'];
    $started_at = $_POST['started_at'];
    $scheme_valid_till = $_POST['scheme_valid_till'];
    $auto_renewal = $_POST['auto_renewal'];
    $reminder_days_before = (int)$_POST['reminder_days_before'];
    $status = $_POST['status'];
    $notes = sanitize($_POST['notes']);

    $errors = [];
    if (strlen($customer_name) < 2) $errors[] = "Customer name must be at least 2 characters.";
    if (empty($plan_name)) $errors[] = "Plan name is required.";
    if ($amount_monthly < 0) $errors[] = "Amount must be positive.";
    if (empty($started_at)) $errors[] = "Started At date is required.";
    if (empty($scheme_valid_till)) $errors[] = "Scheme Valid Till date is required.";
    if ($scheme_valid_till <= $started_at) $errors[] = "Scheme Valid Till must be after Started At.";
    if ($reminder_days_before < 1 || $reminder_days_before > 90) $errors[] = "Reminder days must be between 1 and 90.";
    if (empty($errors)) {
        try {
            $next_renewal_date = calculate_next_renewal($started_at, $payment_frequency);
            
            $sql = "UPDATE ott_customers SET 
                    customer_name = ?, plan_name = ?, amount_monthly = ?, payment_frequency = ?, 
                    started_at = ?, scheme_valid_till = ?, next_renewal_date = ?, 
                    auto_renewal = ?, reminder_days_before = ?, status = ?, notes = ?, updated_at = CURRENT_TIMESTAMP 
                    WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$customer_name, $plan_name, $amount_monthly, $payment_frequency, $started_at, $scheme_valid_till, $next_renewal_date, $auto_renewal, $reminder_days_before, $status, $notes, $id]);
            
            set_flash('success', 'Plan updated successfully.');
            redirect('admin/ott/view.php?id=' . $id);
        } catch (Exception $e) {
            error_log("OTT Update Error: " . $e->getMessage());
            $errors[] = "Something went wrong. Please try again. If the issue persists, contact support.";
        }
    }
}

require_once '../../includes/header.php';
?>

<div style="max-width: 800px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h1>Edit OTT Plan</h1>
        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary">Cancel</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="flash-message flash-error" style="border-left: 5px solid #dc3545; background: var(--card-bg); padding: 15px; margin-bottom: 20px;">
            <ul style="margin: 0; padding-left: 20px;">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="widget-card">
        <form id="ottForm" method="POST">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Customer Name *</label>
                    <input type="text" name="customer_name" id="customer_name" required minlength="2" value="<?php echo htmlspecialchars($_POST['customer_name'] ?? $sub['customer_name']); ?>" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Plan Name *</label>
                    <input type="text" name="plan_name" id="plan_name" required value="<?php echo htmlspecialchars($_POST['plan_name'] ?? $sub['plan_name']); ?>" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Amount (Monthly) *</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 10px; top: 8px; color: gray;">₹</span>
                        <input type="number" name="amount_monthly" id="amount_monthly" step="0.01" min="0" required value="<?php echo htmlspecialchars($_POST['amount_monthly'] ?? $sub['amount_monthly']); ?>" style="width: 100%; padding: 8px 8px 8px 25px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                    </div>
                </div>
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Payment Frequency *</label>
                    <select name="payment_frequency" id="payment_frequency" required style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                        <?php foreach (['Monthly', 'Quarterly', 'Half-Yearly', 'Yearly'] as $freq): ?>
                            <option value="<?php echo $freq; ?>" <?php echo ($_POST['payment_frequency'] ?? $sub['payment_frequency']) == $freq ? 'selected' : ''; ?>><?php echo $freq; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Started At *</label>
                    <input type="date" name="started_at" id="started_at" required value="<?php echo htmlspecialchars($_POST['started_at'] ?? $sub['started_at']); ?>" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Scheme Valid Till *</label>
                    <input type="date" name="scheme_valid_till" id="scheme_valid_till" required value="<?php echo htmlspecialchars($_POST['scheme_valid_till'] ?? $sub['scheme_valid_till']); ?>" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Auto Renewal</label>
                    <select name="auto_renewal" id="auto_renewal" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                        <option value="No" <?php echo $sub['auto_renewal'] === 'No' ? 'selected' : ''; ?>>No</option>
                        <option value="Yes" <?php echo $sub['auto_renewal'] === 'Yes' ? 'selected' : ''; ?>>Yes</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Reminder Days Before</label>
                    <input type="number" name="reminder_days_before" id="reminder_days_before" min="1" max="90" value="<?php echo $sub['reminder_days_before']; ?>" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Status *</label>
                <select name="status" id="status" required style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);">
                    <?php foreach (['Active', 'Expired', 'Paused', 'Cancelled'] as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo ($_POST['status'] ?? $sub['status']) == $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Notes</label>
                <textarea name="notes" rows="4" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 4px; background: var(--bg-color); color: var(--text-color);"><?php echo htmlspecialchars($_POST['notes'] ?? $sub['notes']); ?></textarea>
            </div>

            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;">Update Plan</button>
                <a href="view.php?id=<?php echo $id; ?>" class="btn btn-secondary" style="flex: 1; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('ottForm').addEventListener('submit', function(e) {
    const customerName = document.getElementById('customer_name').value;
    const planName = document.getElementById('plan_name').value;
    const amount = document.getElementById('amount_monthly').value;
    const startedAt = document.getElementById('started_at').value;
    const validTill = document.getElementById('scheme_valid_till').value;
    const reminderDays = document.getElementById('reminder_days_before').value;

    let errors = [];

    if (customerName.length < 2) errors.push("Customer name must be at least 2 characters.");
    if (!planName) errors.push("Plan name is required.");
    if (amount <= 0) errors.push("Amount must be a positive number.");
    if (!startedAt) errors.push("Started At date is required.");
    if (!validTill) errors.push("Scheme Valid Till date is required.");
    if (validTill && startedAt && new Date(validTill) <= new Date(startedAt)) {
        errors.push("Scheme Valid Till must be after Started At.");
    }
    if (reminderDays < 1 || reminderDays > 90) errors.push("Reminder days must be between 1 and 90.");

    if (errors.length > 0) {
        e.preventDefault();
        alert(errors.join("\n"));
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
