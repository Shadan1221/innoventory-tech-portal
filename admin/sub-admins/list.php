<?php
/**
 * admin/sub-admins/list.php
 */
require_once '../../includes/auth.php';
require_admin();
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

try {
    // Schema check for sub_admins
    $pdo->exec("CREATE TABLE IF NOT EXISTS sub_admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        onboarding_date DATE NOT NULL,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        address TEXT,
        city VARCHAR(100),
        state VARCHAR(100),
        country VARCHAR(100),
        pan_number VARCHAR(50),
        term_of_work ENUM('Part-time', 'Full-time', 'Contract', 'Internship'),
        is_deleted TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    // Pagination & Search
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($page < 1) $page = 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;
    $search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
    $term_filter = isset($_GET['term']) ? sanitize($_GET['term']) : '';

    $where = "WHERE sa.is_deleted = 0";
    $params = [];

    if ($search) {
        $where .= " AND (sa.name LIKE ? OR sa.email LIKE ? OR u.username LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if ($term_filter) {
        $where .= " AND sa.term_of_work = ?";
        $params[] = $term_filter;
    }

    // Count for pagination
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM sub_admins sa JOIN users u ON sa.user_id = u.id $where");
    $count_stmt->execute($params);
    $total_records = $count_stmt->fetchColumn();
    $total_pages = ceil($total_records / $limit);

    // Fetch records
    $sql = "SELECT sa.*, u.username 
            FROM sub_admins sa 
            JOIN users u ON sa.user_id = u.id 
            $where 
            ORDER BY sa.created_at DESC 
            LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $admins = $stmt->fetchAll();
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

require_once '../../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Sub-Admins</h1>
    <a href="create.php" class="btn btn-primary" style="text-decoration: none; padding: 10px 20px; border-radius: 50px;">+ Create New</a>
</div>

<div class="widget-card" style="margin-bottom: 20px;">
    <form action="list.php" method="GET" style="display: flex; gap: 15px; align-items: flex-end;">
        <div style="flex: 1;">
            <label class="form-label">Search</label>
            <input type="text" name="search" class="form-input" placeholder="Name, Email, Username..." value="<?php echo $search; ?>">
        </div>
        <div style="width: 200px;">
            <label class="form-label">Term of Work</label>
            <select name="term" class="form-input">
                <option value="">All</option>
                <?php foreach (['Full-time', 'Part-time', 'Contract', 'Internship'] as $t): ?>
                    <option value="<?php echo $t; ?>" <?php echo $term_filter === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="height: 38px;">Filter</button>
        <a href="list.php" class="btn btn-secondary" style="height: 38px; line-height: 24px; text-decoration: none;">Reset</a>
    </form>
</div>

<div class="widget-card" style="padding: 0; overflow-x: auto;">
    <table class="data-table" style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="background: #f8fafc; border-bottom: 1px solid var(--border-color);">
                <th style="padding: 15px; text-align: left;">Name</th>
                <th style="padding: 15px; text-align: left;">Username</th>
                <th style="padding: 15px; text-align: left;">Email</th>
                <th style="padding: 15px; text-align: left;">Term</th>
                <th style="padding: 15px; text-align: left;">Onboarding</th>
                <th style="padding: 15px; text-align: right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($admins)): ?>
                <tr>
                    <td colspan="6" style="padding: 30px; text-align: center; color: gray;">No sub-admins found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($admins as $sa): ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <td style="padding: 15px;"><strong><?php echo sanitize($sa['name']); ?></strong></td>
                        <td style="padding: 15px;"><?php echo sanitize($sa['username']); ?></td>
                        <td style="padding: 15px;"><?php echo sanitize($sa['email']); ?></td>
                        <td style="padding: 15px;">
                            <span style="background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                <?php echo $sa['term_of_work']; ?>
                            </span>
                        </td>
                        <td style="padding: 15px;"><?php echo date('d-M-Y', strtotime($sa['onboarding_date'])); ?></td>
                        <td style="padding: 15px; text-align: right;">
                            <a href="view.php?id=<?php echo $sa['id']; ?>" class="btn btn-secondary" style="padding: 5px 10px; font-size: 12px; text-decoration: none;">View</a>
                            <a href="edit.php?id=<?php echo $sa['id']; ?>" class="btn btn-secondary" style="padding: 5px 10px; font-size: 12px; text-decoration: none; border-color: var(--primary-blue); color: var(--primary-blue);">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
    <div style="margin-top: 20px; display: flex; justify-content: center; gap: 5px;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="list.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&term=<?php echo urlencode($term_filter); ?>" 
               class="btn <?php echo $page === $i ? 'btn-primary' : 'btn-secondary'; ?>" 
               style="padding: 5px 12px; text-decoration: none;">
               <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php require_once '../../includes/footer.php'; ?>
